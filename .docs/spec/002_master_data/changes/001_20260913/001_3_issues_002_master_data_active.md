## active

### Q2 在庫のロット管理の要否
- 状態: 004で検討（002の実装は妨げない／004のdesign.html作成時に判断）
- 関連仕様: S5
- 確認事項: 在庫をロット単位で管理する必要があるか。必要な場合、どの機能グループで導入するか。
- 背景: 現行のDB設計にロットの概念は**一切存在しない**（`docs/db/` / `docs/spec/` を全文検索して0件）。`inventories` は `product_id` × `warehouse_id` の1行で数量を持ち（`id` / `company_id` / `product_id` / `warehouse_id` / `actual_quantity` / `allocated_quantity` / `deleted_at`）、`inventory_allocations` も `inventory_id` を参照するのみでロットを持たない。000で全10グループ分のテーブルを先行設計した際にも含まれていない。
  - この論点は RQ-4（削除済み在庫レコードを再登録できない）の議論中に「ロット管理にすれば解消するか」として出たもの。**解消しない**。RQ-4の原因は「ソフトデリートで行が残る」＋「その列を含むユニーク制約」の組み合わせであり、ユニークキーの構成とは独立している。キーが `(product_id, warehouse_id)` から `(product_id, warehouse_id, lot_no)` に変わっても、同じロット番号を削除後に再登録すれば同じ問題が起きる。ロット番号は入荷ごとに新しい値が振られるため衝突の**頻度は下がる**が、仕組みとしては直らない。
  - RQ-4自体は復活方式（done D11）で解決済み・実データ検証済みのため、**ロット管理はRQ-4とは切り離し、純粋に業務要件として判断する**。
  - 導入する場合の影響範囲: 002（ロットマスタ、商品ごとのロット管理有無）、**004（どのロットから引き当てるか＝FIFO／先入先出／有効期限順。`inventory_allocations` へのロット追加、`inventory_transactions` へのロット追加）**、006（納品書へのロット番号印字）、010（ロット単位の在庫推移）。004の在庫引当ロジックが最も大きく変わる。
  - 必要になる典型的な業務要件: 食品・医薬品等のトレーサビリティ（どのロットを誰に売ったか追跡）、有効期限・賞味期限の管理、リコール時の出荷先特定。
- 結論: 未定。**004（出荷・在庫引当）のdesign.html作成時に要否を判断する**。引当ロジックが最も影響を受けるため、そこで決めるのが自然。見送る場合も「現行設計（商品×倉庫の数量管理）で確定」と記録する。なお仮に将来導入しても、D11の復活方式はキーが1本増えるだけでそのまま使えるため無駄にならない。
  - **2026-11-16 追記（004a で対応）**: 商品ごとに「ロット管理する・しない」を選べる形で**導入する**と決定した（004 を 004a 在庫管理・004b 出荷・在庫引当に分け、ロットは 004a が担当）。結論と理由は `docs/spec/004a_inventory_management/design.html` S5・D2。どのロットから引き当てるかは 004b で決める。

---

### Q1 伝票から参照されているマスタの削除・コード変更の制限
- 状態: 003以降で対応（002の実装は妨げない／実装時の注意点として残す）
- 関連仕様: S1, S2, S3, S4
- 確認事項: 「過去の伝票が参照しているマスタは物理削除できない／コードを変更できない」という制限を、どのグループで実装するか。
- 背景: 学習資料（master_data）は「商品マスタを廃止する場合も過去の伝票が参照しているため物理削除はできない」「コードの体系変更は影響範囲が非常に広いため安易に行わない」としている。002の時点では伝票テーブル（quotations / orders / shipments / invoices）が存在しないため、参照元が無く制限を実装できない。
- 結論: 002ではマスタ間の参照制限（拠点→ユーザー・倉庫、倉庫→在庫、在庫→数量）のみを実装する。伝票からの参照制限は、各伝票を実装するグループ（003以降）で追加する。002ではコード変更時に注意文を表示するに留める。

  以下、003以降への申し送り（2026-09-19 具体化）。

  **この申し送りが読まれる経路**: 担当グループごとに分解した申し送りを `docs/spec/handover/{受け取りグループ}/002_Q1_master_reference_restriction.md` として配置済み。`.work/roadmap.html` の進行ルール9と `create-spec-package-55` の必須節 `先行グループからの申し送り` により、各グループのspec作成時に確認される。取り込みが済んだグループは、handover側のファイルの `状態` を更新したうえで、下表の該当行にも「対応済み（グループ番号 / 日付）」を追記すること。

  **(1) 参照元の一覧**（`docs/db/` 配下のDB設計書で確認済み）

  | 対象マスタ | 参照する伝票側テーブル |
  |---|---|
  | `customers` | `quotations` / `orders` / `invoices` / `payments` / `sales_summary_monthly` |
  | `products` | `quotation_details` / `order_details` / `purchase_requests` / `sales_summary_monthly` |
  | `warehouses` | `shipments` |
  | `offices` | 伝票側からの参照は無い（`users` / `warehouses` のみで、いずれも002で実装済み） |
  | `companies` | ほぼ全テーブルが `company_id` を持つが、会社削除は `company.manage_all` 保持者のみ。002で `users` / `offices` / `warehouses` のチェックを実装済み |

  補足: `shipment_details` は `order_detail_id`、`invoice_details` は `shipment_id` を持ち、`product_id` / `customer_id` を直接持たない。親を辿れば `order_details` に行き着くため、この2テーブルへの直接の参照チェックは不要。

  **(2) 担当グループの割り当て**（自分が作った伝票テーブル分を、その伝票を作るグループが追加する。002へ戻って一括実装しない）

  | グループ | 追加する参照制限 |
  |---|---|
  | 003 見積・受注 | `quotations` / `orders` / `quotation_details` / `order_details` からの `customers` / `products` 参照制限 ／ **design取込済み（003 / 2026-09-20。`docs/spec/003_quotation_order/design.html` S9）。削除は拒否＋無効化を案内、コード変更は参照時のみ禁止、参照件数チェックは共通化して002の4箇所も書き換える** |
  | 004a 在庫管理 | `inventory_receipts` / `inventory_adjustments` / `inventory_transfers` / `stocktakes` と各明細からの `warehouses` / `products` 参照制限 ／ **design取込済み（004a / 2026-11-16。`docs/spec/004a_inventory_management/design.html` S9）。004 を 004a・004b に分けたため担当分を分解した** |
  | 004b 出荷・在庫引当 | `shipments`（と返品）からの `warehouses` 参照制限 |
  | 005 請求・入金 | `invoices` / `payments` からの `customers` 参照制限 |
  | 009 周辺システム連携スタブ | `purchase_requests` からの `products` 参照制限 |
  | 010 レポート・集計 | `sales_summary_monthly` からの `customers` / `products` 参照制限 |

  **(3) 実装方式**（002が確立したパターンを踏襲する）
  - 削除制限は Controller の `destroy()` で参照元の `exists()` を確認し、該当すれば例外ではなくリダイレクト＋ `with('error', ...)` で拒否する（002の `OfficeController::destroy()` / `WarehouseController::destroy()` と同じ形）。
  - コード変更の制限は Update系FormRequest 側で扱う。
  - 002時点で全5マスタ（会社・拠点・倉庫・得意先・商品）の編集画面にコード変更の注意文を表示済み（`resources/views/{companies,offices,warehouses,customers,products}/form.blade.php` の、編集時のみ表示される注意文）。003以降でシステム的な制限を入れる際は、この注意文と整合させる。

  **(4) 共通化の指針**
  - 002の時点で「参照件数を数えて拒否する」処理が `OfficeController` / `WarehouseController` / `CompanyController` / `InventoryController` の4箇所にある。003で伝票側からの参照チェックを追加する際、**5箇所目を書く前に共通化を検討する**（CLAUDE.mdの重複コード防止方針）。

  **(5) 003で最終判断が必要な論点**（002では決めない。推奨案を併記する）
  - 参照されているマスタを「削除不可」とするか「無効化（`is_active` = false）へ誘導する」か。**推奨は後者**。002の商品フォームに既に「販売を終了する場合は削除ではなく『無効にする』を使ってください」と表示しており、その線で揃えるのが自然なため。
  - コード変更を完全禁止にするか、現行の注意文のみに留めるか。**推奨は「参照されている場合のみ変更禁止」**。参照が無いうちは自由に直せるほうが運用しやすいため。
