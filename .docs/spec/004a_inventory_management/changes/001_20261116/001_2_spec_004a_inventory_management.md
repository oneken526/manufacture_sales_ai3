## ステータス
- 作成: Claude
- レビュー: 未
- 確定: 未

## 元データ
- raw（正本）: `docs/spec/004a_inventory_management/design.html`
  - **004a の正本は6ファイル構成**。本specは全ファイルを正本として指す。仕様本文は転記せず、節を指すポインタに徹する。
    - `design.html`（総覧：対象範囲S0・画面一覧S1・共通ルールS2〜S12・横断注意・引き継ぎメモ・付録の決定記録D1〜D14）
    - `design_inventory.html`（在庫一覧・在庫詳細・ロット一覧と詳細・商品マスタと倉庫マスタに足す項目）
    - `design_receipt.html`（入庫）
    - `design_adjustment.html`（在庫調整）
    - `design_transfer.html`（倉庫間移動）
    - `design_stocktake.html`（実地棚卸）
- 参照情報:
  - `docs/spec/003_quotation_order/design.html`（S2 採番 / S6 排他制御 / S9 参照制限の共通化。004a はこれらの仕組みを再利用する）
  - `docs/spec/002_master_data/design.html`（在庫の画面・D11 復活方式）
  - `docs/db/` の4テーブル（inventories, inventory_transactions, products, warehouses）。004a で列・テーブルを足す（design.html S12）
  - `docs/spec/004a_inventory_management/coverage_check.md`（学習資料との照合結果。specへ転記しない）
  - `docs/spec/004a_inventory_management/decisions_draft.md`（相談の経緯。正本は design.html）

## 先行グループからの申し送り
`docs/spec/handover/004a_inventory_management/` の3件を確認し、すべて取り込んだ（状態を「取込済み（2026-11-16 / 004a design.html …）」へ更新済み。元issue（002 issues_active Q1・Q2、issues_done D1）の結論にも対応先を追記済み）。004 を 004a・004b に分けたため、2026-11-16 に旧フォルダ `004_shipment_allocation/` から移した。

- **在庫のロット管理の要否**（出元: 002 issues_active Q2）: 商品ごとに「ロット管理する・しない」を選べる形で導入する。
  - 反映先: **S1・S2・S3・S5**（design.html S5・S10①・D2〜D4）
- **在庫数量の更新と悲観ロック**（出元: 002 spec S5・issues_done D1）: 在庫の数を変える唯一の経路として「在庫を動かす共通のサービス」を作り、悲観ロックと在庫の履歴の記録をそこに集める。引当・出庫・返品入庫（004b の担当分）は 004b へ申し送り済み。
  - 反映先: **S1**（design.html S2・S3・S10②）
- **伝票から参照されているマスタの削除・コード変更の制限**（出元: 002 issues_active Q1。004a 分）: 入庫・在庫調整・移動・棚卸から参照される倉庫・商品の削除を拒否して「無効にする」へ誘導し、コードは参照時のみ変更を禁止する。003 の共通の仕組みを使う。
  - 反映先: **S2**（design.html S9・S10③）

## 方向性確認サマリ
- 結論: この方向で進めてよい
- 変更方向: 在庫の数を動かす共通のサービス（悲観ロック・在庫の履歴・棚卸中の停止）を作り、その上に入庫・在庫調整・倉庫間移動・実地棚卸の4伝票とロット管理・不良品倉庫を実装する。
- 主な対象: 在庫の基盤（新テーブル11・既存4テーブルの列）、在庫とロットの画面、4伝票の画面、商品・倉庫マスタの列、在庫の権限とサイドメニュー、002 の在庫画面の作り直し、開発データの直し。
- 主な非対象: 在庫引当・出荷・返品・受注の状況（004b）、仕入れ、在庫調整の承認（007）、帳票（006）、在庫推移（010）。
- 判断に必要な未確定: なし（業務の決まりはすべてユーザー確認済み）。
- 次工程: coding_planへ進める

## 非対象
- 在庫引当（受注明細への引当・一括引当バッチ・引当解除）、出荷（出荷指示・出荷確定・取り消し）、返品、受注の引当状況・出荷状況・打ち切り、得意先の既定の出荷倉庫（**004b**。決定は `docs/spec/004b_shipment_allocation/decisions_draft.md`）。
- 在庫を動かすサービスの 004b 用の入口（引当・引当解除・出庫・返品入庫）。004a は区分・関連元の値だけを決め、入口は作らない。
- 仕入れ（発注・仕入れ先）。入庫は発注とつながない（design.html D6）。
- 在庫調整・棚卸の承認（007 へ申し送り済み）。
- 帳票（棚卸表・ロット番号の印字。006 へ申し送り済み）。
- 在庫推移・理由別の集計（010）。
- 引当でどのロットから取るか・期限切れと不良品倉庫を引当から除く処理（004b へ申し送り済み）。004a は期限の判定の処理と倉庫の区分を用意するところまで。
- ロットの削除・ロット番号の変更（design.html S5）。
- 確認用パターン（`database/seeders/CheckPattern/QuotationOrderPatternSeeder.php`）の在庫（003 の確認用のため触らない。design.html S12）。

## 変更仕様

### S1. 在庫の基盤（定義・テーブル・在庫を動かす共通のサービス）
#### 対象
- データ: `lots` / `h_lots`（新規）、`inventories`（`lot_id`・生成列 `lot_key`・UNIQUE の付け替え）、`inventory_transactions`（`reversal_of_id`）
- 処理: 在庫を動かす共通のサービス（新規）、バックエナム（履歴の区分・関連元の値の追加、4伝票の状態、在庫調整の理由、倉庫の区分、入庫の区分）、ロットの期限の判定
- 既存ファイル: `app/Models/Inventory.php`、`app/Models/InventoryTransaction.php`、`app/Enums/InventoryTransactionType.php`（1〜4のみ）、`app/Enums/InventoryReferenceType.php`（1〜3のみ。3 のラベルは「棚卸調整」）

#### 変更内容
- 変更前: 在庫の数を変えるコードは無い（`lockForUpdate` / `sharedLock` の使用は app/ に0件）。在庫の行は「商品×倉庫」で UNIQUE(`product_id`, `warehouse_id`)。履歴の区分は入庫・出庫・引当・引当解除の4つ。`Inventory::availableQuantity` は `(float)` で引き算している。
- 変更後: 在庫の数はサービスだけが動かし、倉庫の共有ロック → 在庫の行の用意（自動作成・削除済みの復活）→ IDの昇順の悲観ロック → ロック後の値で数の確認 → 更新 → 符号付きの履歴の追記を1回の呼び出しで行う。在庫の行は「商品×倉庫×ロット」で、ロット無しは生成列で一意を守る。

#### 仕様
- **design.html の S2（在庫を動かす共通のサービス）・S3（在庫の履歴）・S4（在庫の行）・S5（ロット）・S6（倉庫の区分の値）・S8（棚卸中の停止のロック）、付録 D12〜D14 を正とする。** 本specでは転記しない。
- トランザクションは呼び出す側（伝票の保存）が開き、サービスはコミットしない。伝票の新規登録は `saveWithDocumentNumber()` を一番外にし、在庫の更新は `$afterSave` の中で行う（design.html S2）。
- 業務エラー（在庫不足・棚卸中など）は専用の例外でサービスから返し、コントローラーがエラーメッセージ付きのリダイレクトにする（design.html S2）。
- 数は BCMath で扱う。`Inventory::availableQuantity` も BCMath に直す（design.html S2）。

#### 保存・反映
- 更新対象: `inventories` の UNIQUE(`product_id`, `warehouse_id`) を外し、`lot_key`（`IFNULL(lot_id, 0)` の STORED 生成列）を含む UNIQUE(`product_id`, `warehouse_id`, `lot_key`) に替える（design.html S4・D14）。
- 既存データへの影響: 既存の在庫の行は `lot_id` が NULL（＝ロット無し）のまま有効。002 で削除された行は残り、同じ組み合わせを動かすときにサービスが生き返らせる（design.html S4・D12）。既存の履歴の行は書き換えない（design.html S3）。

#### 実装メモ
- 002 の `InventoryController::store` にある復活の処理（`onlyTrashed()` で探して `restore()`）は、サービスへ移す（design.html D12）。
- サービスは 004b が入口を足す前提で作る（入口ごとに区分・関連元を決め、中の処理は共通。design.html S2）。
- Feature テストで、同時に2つの処理が同じ在庫を減らす場合・ロックの順番・巻き戻りを確かめる（design.html 引き継ぎメモ1）。

#### 根拠
- 変更設計書: design.html S2・S3・S4・S5・S6・S8・横断注意、付録 D12〜D14
- 実在確認: `lockForUpdate` の使用が0件、`inventories` の UNIQUE が (`product_id`, `warehouse_id`)、`availableQuantity` が `(float)` の引き算、`InventoryTransaction` が追記専用（`UPDATED_AT = null`）で company_id を持たないことを確認済み

#### 未確定
- 推測: MySQL の STORED 生成列を UNIQUE に含める形（D14）は、開発環境の MySQL の版で使える前提。実装の最初に、マイグレーションで作れることを確かめる。

---

### S2. 商品マスタ・倉庫マスタの列と参照制限
#### 対象
- データ: `products` / `h_products`（`is_lot_managed`・`expiry_required`・`expiry_warning_days`）、`warehouses` / `h_warehouses`（`warehouse_type`）
- UI/表示: 商品・倉庫の入力フォーム・詳細・一覧
- 処理: 倉庫・商品の削除・コード変更・無効化の制限
- 既存ファイル: `app/Models/Product.php`、`app/Models/Warehouse.php`（`ReferencedByDocuments` を使っていない）、`app/Http/Controllers/ProductController.php`・`WarehouseController.php`、`app/Http/Requests/Product/*`・`Warehouse/*`、`resources/views/products/form.blade.php`・`warehouses/form.blade.php`

#### 変更内容
- 変更前: 商品・倉庫にロット・区分の列が無い。倉庫の削除は在庫の行があれば「先に在庫レコードを削除してください。」で拒否し、商品も同じ誘導。倉庫の無効化は残存在庫だけを確かめる。
- 変更後: 商品にロット管理の3列、倉庫に区分を持つ（在庫の記録があると切り替えられない）。4伝票から参照される倉庫・商品は削除を拒否して「無効にする」へ誘導し、参照時はコードを変えられない。倉庫は移動中・棚卸中でも無効にできない。

#### 仕様
- **design.html S5（商品ごとの設定）・S6（倉庫の区分）・S9（マスタの参照制限）、design_inventory.html「商品マスタ・倉庫マスタに足す項目」を正とする。**
- 003 の `ReferencedByDocuments`（モデル）と `RejectsDeletionWhenReferenced`（コントローラー）を使う。`Warehouse` には `ReferencedByDocuments` を新たに使わせ、`documentReferences()` に4伝票を足す。`Product::documentReferences()` に4伝票の明細を足す（design.html S9）。

#### 根拠
- 変更設計書: design.html S5・S6・S9・S10③、design_inventory.html #master-changes
- 実在確認: `WarehouseController::destroy` の誘導文「先に在庫レコードを削除してください。」・`update` の残存在庫の無効化拒否、`ProductController::destroy` の判定順（伝票の参照 → 在庫の行）を確認済み

#### 未確定
- なし

---

### S3. 在庫一覧・在庫詳細・ロットの画面（002 の在庫画面の作り直し）
#### 対象
- UI/表示: 在庫一覧・在庫詳細（作り直し）、ロット一覧・ロット詳細・期限の訂正（新規）
- 処理: 在庫レコードの手動作成・削除の廃止、移動中の数の集計
- 既存ファイル: `app/Http/Controllers/InventoryController.php`（`create` / `store` / `destroy` を持つ）、`app/Http/Requests/Inventory/StoreInventoryRequest.php`、`resources/views/inventories/index.blade.php`・`show.blade.php`・`form.blade.php`、`routes/web.php`（`inventories` は `only(['index','create','store','show','destroy'])`）

#### 変更内容
- 変更前: 在庫の行を画面から作る・消す。一覧は商品・倉庫・有効在庫の3条件。詳細の履歴は最新50件。
- 変更後: 作る・消すをやめ（ルート・画面・FormRequest を外す）、一覧はロット・期限・倉庫の区分・移動中・在庫0を表示しない（初期 ON）を持つ。詳細の履歴は全件をページ送りで出し、関連伝票へリンクする。ロットの一覧・詳細・期限の訂正（`h_lots` に記録）を足す。

#### 仕様
- **design_inventory.html（在庫一覧・在庫詳細・ロット一覧・ロット詳細）、design.html S1・S4・S5・D12 を正とする。**

#### 根拠
- 変更設計書: design_inventory.html #inventory-index・#inventory-show・#lot-index・#lot-show、design.html S1・D12
- 実在確認: `routes/web.php` の `inventories` のルート、`InventoryController` の各アクション、一覧の検索条件・表示列、詳細の「最新50件」を確認済み

#### 未確定
- なし

---

### S4. 在庫の権限・サイドメニュー
#### 対象
- 処理: 権限コード、ロールの初期データ、ロール編集画面のグループ、サイドメニュー
- 既存ファイル: `app/Enums/PermissionCode.php`（`inventory.view/create/delete`。`inventory.update` は意図的に未定義）、`database/seeders/PermissionSeeder.php`、`database/seeders/RoleSeeder.php`、`app/Support/SideMenu.php`

#### 変更内容
- 変更前: 在庫の権限は参照・作成・削除の3つ。在庫は「マスタ管理」グループの1項目。
- 変更後: `inventory.update`（在庫の数の変更）を足し、`inventory.create` / `inventory.delete` を消す。「在庫管理」グループ（在庫一覧・ロット・入庫・在庫調整・倉庫間移動・棚卸）を「販売管理」の後に足す。

#### 仕様
- **design.html S11 を正とする。**
- `PermissionSeeder` は値を足すだけで消さないため、消す2つの権限の `permissions` の行と、それを指す `role_permissions` の行は**マイグレーションで消す**（前後の件数を報告。design.html S11）。

#### 保存・反映
- 既存データへの影響: 開発データの倉庫担当のロールから `inventory.create` / `inventory.delete` が消え、`inventory.update` が付く（ロールの初期データ投入の流し直しで付く）。

#### 根拠
- 変更設計書: design.html S11・D11
- 実在確認: `PermissionSeeder` が `PermissionCode::cases()` を upsert するだけであること、`RoleSeeder` の倉庫担当の権限、`SideMenu::definitions()` の構成を確認済み

#### 未確定
- なし

---

### S5. 入庫
#### 対象
- データ: `inventory_receipts` / `inventory_receipt_details`（新規）
- UI/表示: 入庫一覧・詳細・登録（編集画面は無い）
- 処理: 登録（ロットの決定・自動の番号・在庫の増加）・取り消し
- UI部品: 在庫伝票用の明細入力（入庫・在庫調整・移動で共用。新規）

#### 変更内容
- 変更前: 入庫の手段が無い（開発データはシーダーが数を直接入れている）。
- 変更後: 届いた商品を伝票1枚で登録すると在庫が増える1段階の入庫を持つ。ロット管理する商品はここでロットを付ける。

#### 仕様
- **design_receipt.html、design.html S5・S7・S8・D6 を正とする。**
- 在庫伝票用の明細入力は、販売明細の部品（`document-detail-rows`・`documentForm`）を使わず新しく1つ作り、3画面で共用する（design.html S1）。

#### 根拠
- 変更設計書: design_receipt.html 全体、design.html S1・S5・S7
- 実在確認: 販売明細の部品が単価・税の列を前提にしていること（`DocumentDetailBuilder`・`IsDocumentDetail` の許可列）を確認済み

#### 未確定
- なし

---

### S6. 在庫調整
#### 対象
- データ: `inventory_adjustments` / `inventory_adjustment_details`（新規）
- UI/表示: 在庫調整一覧・詳細・登録
- 処理: 登録（理由の区分・増減）・取り消し

#### 変更内容
- 変更前: 在庫を理由付きで増減する手段が無い。
- 変更後: 理由を決まった区分から選ぶ1段階の在庫調整を持つ。移動差異の調整（S7 が作る）も同じテーブルに入る。

#### 仕様
- **design_adjustment.html、design.html S7・D7 を正とする。**

#### 根拠
- 変更設計書: design_adjustment.html 全体

#### 未確定
- なし

---

### S7. 倉庫間移動
#### 対象
- データ: `inventory_transfers` / `inventory_transfer_details`（新規）
- UI/表示: 移動一覧・詳細・出庫（登録）・着荷確定
- 処理: 出庫・着荷確定（移動差異の在庫調整の自動作成）・取り消し、移動中の数の集計

#### 変更内容
- 変更前: 倉庫間で在庫を移す手段が無い。
- 変更後: 出庫で移動元が減り、着荷確定で移動先が増える2段階の移動を持つ。着いた数が少なければ、差を理由付きの在庫調整として残す。

#### 仕様
- **design_transfer.html、design.html S7・S8・D8 を正とする。**
- 着荷確定は移動の状態の更新と同じトランザクションの中で在庫調整の番号を採番するため、採番の重複時は全体を巻き戻して再操作を案内する（design_transfer.html 着荷確定の注記・003 S2）。

#### 根拠
- 変更設計書: design_transfer.html 全体
- 実在確認: `HasDocumentNumber::saveWithDocumentNumber()` が外側のトランザクションの内側ではリトライが効かないこと（同ファイルの注意コメント）を確認済み

#### 未確定
- なし

---

### S8. 実地棚卸
#### 対象
- データ: `stocktakes` / `stocktake_details`（新規）
- UI/表示: 棚卸一覧・開始・詳細（棚卸表）・実数の入力・差の確認と確定
- 処理: 開始（倉庫の排他ロック・帳簿の数の写し）・実数の保存・行の追加・確定（棚卸調整）・取りやめ、棚卸中の停止

#### 変更内容
- 変更前: 実地棚卸の手段が無い。
- 変更後: 開始 → 実数の入力 → 差の確認 → 確定の棚卸を持ち、棚卸中はその倉庫の実物が動く操作を止める。入力の画面に帳簿の数を出さない。

#### 仕様
- **design_stocktake.html、design.html S7（最後に確定した棚卸と日付・取り消し）・S8・D9 を正とする。**

#### 根拠
- 変更設計書: design_stocktake.html 全体、design.html S8

#### 未確定
- なし

---

### S9. 開発データの直しと 002 のテストの直し
#### 対象
- データ: 開発データ（`inventories.allocated_quantity`・ロット管理の商品・不良品の倉庫・期限の確認用ロット）
- 処理: 1回だけ実行するスクリプト（スクラッチパッドに置き、リポジトリに入れない）、`DevSampleDataSeeder`
- テスト: `tests/Browser/MasterDataTest.php`
- 既存ファイル: `database/seeders/DevSampleDataSeeder.php`（在庫と履歴を直接作っている。L313-322・L351-380）

#### 変更内容
- 変更前: 引当の行が無いのに引当残数が入っている（本社倉庫の P0001 120・P0003 80・P0005 15・P0010 5、大阪倉庫の P0007 24）。ロット管理の商品・不良品の倉庫が無い。002 の Dusk テストが在庫レコードの作成・削除を前提にしている。
- 変更後: 引当残数を0にして履歴に引当解除を追記し、飲料3商品をロット管理にし（P0007 の在庫はロット付きの行へ付け替え）、不良品の倉庫（WH0004）を足し、コーヒー豆の期限の確認用ロットを入庫のサービスで入れる。シーダーも同じ状態になるよう直す。Dusk テストを 004a の作りに合わせて直す。

#### 仕様
- **design.html S12「開発データの直し」と引き継ぎメモ「002 のテストへの影響」を正とする。**
- 既存のデータは入れ直さずに直す。前後の値を報告する（メモリ learning-sample-data）。

#### 保存・反映
- 既存データへの影響: 上の「変更後」のとおり。引当残数を前提にした Dusk テスト a13（有効在庫 −3.00 の表示）は前提が変わる。
- ロールバック困難性: スクリプトの実行前に、対象の行の前の値を報告に残す（戻すときの手がかり）。

#### 根拠
- 変更設計書: design.html S12・引き継ぎメモ
- 実在確認: シーダーの在庫の値と、ダミーの履歴（関連元 ID 1）の作り方、影響する Dusk テスト（a4・a8・a11・a12・a13・a14・a15・b4）を確認済み

#### 未確定
- なし

---

### S10. 仕様書同期
#### 対象
- 文書: `docs/db/`（index・inventories・inventory_transactions・products・warehouses と新しいテーブルのページ）、`docs/spec/000_common_design_base/design.html` S6、`docs/spec/002_master_data/design.html`

#### 変更内容
- 変更前: DB設計書に 004a の列・テーブルが無い。000 S6 の変更履歴の対象は12テーブル。002 の設計書は在庫レコードの手動作成を前提にしている。
- 変更後: design.html S12 の「列・テーブルの追加・変更」「記述の修正」を各ページへ反映する（新しいテーブルはページを作る）。

#### 仕様
- **design.html S12 を正とする。** ロードマップ・申し送りのフォルダ・`docs/spec/index.html` は 2026-11-16 に実施済み（design.html S12 の「実施済み」の印）。

#### 根拠
- 変更設計書: design.html S12

#### 未確定
- なし

## 横断注意
- **在庫の数の列を直接更新しない**：`actual_quantity` / `allocated_quantity` を書いてよいのは S1 のサービスだけ（シーダーと S9 のスクリプトを除く）。S5〜S8 はすべてサービスを通す（design.html S2・横断注意）。
- **会社の絞り込みが効かないテーブル**（伝票の明細・`stocktake_details`・`inventory_transactions`・`h_lots`）は、必ず親を経由して取得する。画面から送られた商品・ロット・倉庫のIDは自社のもの・選んだ商品のロットであることを確かめる（design.html 横断注意）。
- **001〜003 のパターンを踏襲する**：`company_id` を fillable に含めない・1項目ずつ明示代入・index/create/show は `Gate::authorize`、保存は FormRequest の `authorize()`・業務的な拒否はリダイレクト＋`with('error', ...)`・数値コードはバックエナムに集約。
- **画面の決まり**（`.claude/design-standards.md`）：ボタンの色（保存＝赤、着荷確定・棚卸の確定＝青、取り消し・取りやめ＝グレー塗り）、入力欄のある表のセルの1行目をそろえる、ブラウザの吹き出しで送信を止めない（メモリ no-browser-validation-bubble）、一覧は `RememberListQuery`（design.html S1）。
- **004b が使う前提を壊さない**：サービスの入口の分け方、履歴の区分2〜4・9 と関連元1・2・7 の値、期限の判定の処理、倉庫の区分（design.html 横断注意）。
- **棚卸中の停止**は S5〜S7 のすべての「実物が動く操作」に効く。S8 の確認は S5〜S7 がそろってから行う（design.html 引き継ぎメモ）。

## 実装計画への引き継ぎメモ
- フェーズ分割は design.html「実装計画への引き継ぎメモ」の8フェーズ案（基盤 → 在庫・ロット画面と権限 → 入庫 → 在庫調整 → 移動 → 棚卸 → 既存コードへの波及と開発データ → 仕様書同期）を基本にする。本specの S1〜S10 との対応は、S1＋S2 の列（基盤）→ S3＋S4 → S5 → S6 → S7 → S8 → S2 の参照制限＋S9 → S10。
- **先に決めないと危ない論点**：サービスの入口の形（004b が足す前提）と業務エラーの例外の形は、S5〜S8 のすべてが依存するため最初のフェーズで固める。
- **reviewで見落としたくない点**：
  - ロックの順番（在庫の行のIDの昇順）と、倉庫の共有ロック／排他ロック（棚卸の開始）の組み合わせ。
  - 取り消しの行が `reversal_of_id` を持ち、元の行を書き換えていないこと。
  - 移動の着荷確定で、移動入庫は出した数・差は在庫調整という形になっていること（design_transfer.html「移動の流れ」）。
  - 棚卸の実数の入力が `version` を上げないこと、確定は上げること。
  - 伝票の日付の決まり（最後に確定した棚卸の棚卸日以降）と取り消しの決まり（棚卸を開始する前に登録した伝票は取り消せない）。
  - 消した権限が `permissions` / `role_permissions` から消えていること。
- **テスト**：S1 のサービスは Feature テスト（同時実行・巻き戻り・在庫不足・棚卸中）。画面は Dusk で「今回の変更で動作が変わる部分（A群）」と「デグレ（B群）」を分ける。B群には 002 の商品・倉庫マスタの CRUD と、003 の受注・見積が在庫の変更で壊れていないことを含める。

## 不明点 / 確認事項
- issue化した論点: なし（業務の決まりは 2026-11-15〜16 にすべてユーザー確認済み）。
- spec内に残す確認事項: S1 の生成列を含む UNIQUE が開発環境の MySQL で作れることを、実装の最初に確かめる（作れない場合は代わりの形をレビュー側へ相談する）。
