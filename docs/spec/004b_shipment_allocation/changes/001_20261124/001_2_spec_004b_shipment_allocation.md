## ステータス
- 作成: Claude
- レビュー: 未
- 確定: 未

## 元データ
- raw（正本）: `docs/spec/004b_shipment_allocation/design.html`
  - **004b の正本は5ファイル構成**。本specは全ファイルを正本として指す。仕様本文は転記せず、節を指すポインタに徹する。
    - `design.html`（総覧：対象範囲S0・画面一覧S1・共通ルールS2〜S15・横断注意・引き継ぎメモ・付録の決定記録D1〜D16）
    - `design_order.html`（受注一覧・受注の入力・受注詳細の引当／引当解除・打ち切り・作成中へ戻す／キャンセルの変更・得意先マスタ・在庫一覧／在庫詳細／ロット詳細の変更）
    - `design_allocation_batch.html`（一括引当：実行・実行履歴・処理の流れ）
    - `design_shipment.html`（出荷一覧・詳細・出荷指示の登録と修正・一括作成・出荷確定・まとめて確定・取り消し）
    - `design_return.html`（返品一覧・詳細・登録・取り消し・値の一覧）
- 参照情報:
  - `docs/spec/004a_inventory_management/design.html`（S2 在庫を動かす共通のサービス / S3 在庫の履歴 / S7 伝票の共通の決まり / S8 棚卸中の停止。004b はこれに入口を足す）
  - `docs/spec/003_quotation_order/design.html`（S2 採番 / S4 ステータス管理 / S6 排他制御。004b で `OrderStatus` を作り直す）
  - `docs/db/` の orders・order_details・inventory_allocations・shipments・shipment_details・batch_execution_logs・customers・inventory_transactions（004b で列・テーブルを足し・直す。design.html S15）
  - `docs/spec/004b_shipment_allocation/coverage_check.md`（学習資料との照合結果。specへ転記しない）
  - `docs/spec/004b_shipment_allocation/decisions_draft.md`（相談の経緯。正本は design.html）

## 先行グループからの申し送り
`docs/spec/handover/004b_shipment_allocation/` の10件を確認し、すべて design.html S13 に取り込んだ（状態を「取込済み（2026-11-23 / 004b design.html …）」へ更新済み）。

- **伝票から参照されているマスタの削除・コード変更の制限（004b 分）**（出元: 002 issues_active Q1）: 出荷・返品明細・受注の出荷倉庫から参照される倉庫を、003・004a と同じ形で制限する。
  - 反映先: **S11**（design.html S12）
- **値引き行・備考行は引当・出荷の対象外**（出元: 003 D13）: 引当・出荷・返品・完了の判定は `detail_type = 1` の行だけ。
  - 反映先: **S2・S5・横断注意**（design.html S2・S4）
- **受注の納期・納品先を出荷が引き継ぐ**（出元: 003 S1・S11）: 届け先は受注の納品先 → 得意先の既定の納品先を初期値にし、出荷側で変えられる。納期は目安として表示する。
  - 反映先: **S6**（design.html S7・design_shipment.html 出荷指示の登録）
- **受注ステータスの遷移表と履歴記録は003の仕組みを使う**（出元: 003 S4）: `OrderStatus` の遷移表を書き直し、状態の変更は `OrderStatusService` を通す。引当後の作成中へ戻す・キャンセルは出荷が始まる前だけ（引当を自動で外す）、出荷確定の取り消しで 5→2。
  - 反映先: **S2・S8**（design.html S2・S8）
- **受注明細の参照前提と引当済以降の編集制限**（出元: 003 S1・S6）: 差分更新は 003 のまま。安全のための拒否（出荷済数・引当数が0でない明細の削除・数量減少）を残し、引当数の条件を足す。
  - 反映先: **S8**（design.html S8）
- **受注明細の出荷予定数量の再確認**（出元: 003 coverage_check）: 受注明細に引当数（`allocated_quantity`）を持つ。coverage_check.md に記録済み。
  - 反映先: **S1・S5**（design.html S2・S5）
- **引当・引当解除・出庫・返品入庫は在庫を動かすサービスの入口として足す**（出元: 004a S2・S3）: 出荷確定は出庫＋引当解除の2行。
  - 反映先: **S4**（design.html S6・D12）
- **引当でどのロットから取るか**（出元: 004a S5）: 期限の近い順・ロットをまたぐ・期限切れと不良品倉庫を除く。出荷・返品の明細がロット（在庫の行）を持つ。
  - 反映先: **S4・S5・S6・S9**（design.html S4・S7・S9）
- **ロット詳細に出荷先を足す**（出元: 004a S5）:
  - 反映先: **S10**（design_order.html 在庫の画面）
- **棚卸の確定で実在庫が引当残数を下回った在庫の直し方**（出元: 004a S8）: 担当者が外す受注を選ぶ（在庫一覧の「有効在庫：マイナス」・在庫詳細の「引当中の受注」）。
  - 反映先: **S10**（design.html S8・D13）

## 方向性確認サマリ
- 結論: この方向で進めてよい
- 変更方向: 004a の在庫を動かすサービスに入口を足し、その上に在庫引当（受注詳細・一括）・出荷（指示→確定の2段階、1件とまとめて）・返品を作り、003 の受注の状態をステータス／引当状況／出荷状況に分けて作り直す。
- 主な対象: 受注の状態と画面（一覧・入力・詳細）、得意先の既定の出荷倉庫、在庫を動かすサービスの入口、引当・出荷・返品・一括引当の画面と処理、打ち切り、在庫とロットの画面の追加、権限とサイドメニュー、開発データ。
- 主な非対象: 売上・請求・返品の赤伝・請求済みの判定（005）、出荷指示書・納品書（006）、定時の自動実行、同梱・ロット差し替え・1/3ルール。
- 判断に必要な未確定: なし（業務の決まりはすべてユーザー確認済み）。
- 次工程: coding_planへ進める

## 非対象
- 売上の計上・請求・返品の赤伝（マイナスの売上）、「請求済みの出荷は確定を取り消せない」判定（**005**。004b は判定の差し込み口だけ作る。申し送り `handover/005_invoice_payment/004b_S7_*`・`004b_S9_*`）。
- 出荷指示書（ピッキングリスト）・納品書・送り状（**006**。申し送り `handover/006_report_output/004b_S7_*`）。
- 一括引当の定時の自動実行（コマンド・スケジューラ）とキュー化（005。申し送り `004b_S10_*`）。
- 複数の受注を1つの出荷にまとめる同梱、確定のときのロットの差し替え、得意先ごとの出荷許容期限（1/3ルール）、引当の保留、打ち切りの取り消し、優先得意先の順番（design.html S0）。
- 引当の自動の付け替え（期限切れ・棚卸で下回った在庫。design.html D8・D13）。
- 返品の2段階（返品の予定 → 入庫）、返品による受注の出荷済数の減算（design.html D10）。
- 見積・見積→受注の変換の画面の項目（変換の処理で出荷倉庫の初期値を入れるだけ。design_order.html）。
- 確認用パターン（`database/seeders/CheckPattern/QuotationOrderPattern*Seeder.php`）の受注（003 の確認用。ステータスの番号 1・2・6 を変えないため触らない。design.html D14）。

## 変更仕様

### S1. DB・値の定義・権限の基盤
#### 対象
- データ: `orders`・`order_details`・`customers`／`h_customers`・`inventory_allocations`（新規）・`shipments`（新規）・`shipment_details`（新規）・`returns`（新規）・`return_details`（新規）・`order_detail_closings`（新規）・`batch_execution_logs`（新規）・`inventory_transactions`（`created_by`）
- 処理: バックエナム（受注の引当状況・出荷状況、出荷の状態、返品の理由・良品と不良品・状態、バッチ名）、`PermissionCode`・`RoleSeeder`・`PermissionCode::resourceGroups()`・`app/Support/SideMenu.php`
- 既存ファイル: `app/Enums/PermissionCode.php`（003 の `order.*` まで）、`database/seeders/RoleSeeder.php`、`app/Support/SideMenu.php`

#### 変更内容
- 変更前: 引当・出荷・返品・バッチのテーブルは無い（DB設計書だけ）。受注明細は `shipped_quantity`・`invoiced_quantity` だけを持ち、出荷倉庫・引当数・打切数は無い。権限は `order.*` まで。
- 変更後: design.html S15 の表のテーブル・列を足し、7つの権限（`allocation.execute`・`allocation.batch`・`shipment.view`・`shipment.instruct`・`shipment.confirm`・`return.view`・`return.create`）とサイドメニューの「出荷」グループを足す。

#### 仕様
- **design.html S15（テーブルと列）・S5（引当の行の形）・S14（権限・ロールへの付け方・サイドメニュー）、design_return.html「値の一覧」を正とする。**
- `inventory_allocations` は DB設計書の形ではなく design.html S5 の形（「受注明細×在庫の行」ごとの `quantity`・`instructed_quantity`、UNIQUE(`order_detail_id`, `inventory_id`)、`status` 列なし）で作る（D15）。
- `orders.status` の値は振り直さない（1・2・5・6。3・4 は欠番。D14）。既存の行・`order_status_histories` の移行は不要。列コメントは新しいマイグレーションで直す（既存のマイグレーションは触らない）。
- ロール編集画面のグループは「参照」以外のチェックを複数置ける形に広げる（形は coding_plan で決める。design.html S14）。

#### 保存・反映
- 既存データへの影響: 足す列はすべて空可または既定値あり。既存の受注・得意先は出荷倉庫が空のまま（開発DBは S12 の1回だけのスクリプトで入れる）。

#### 根拠
- raw: design.html S1・S5・S14・S15、D11・D14・D15
- 補強した事実: `PermissionCode::resourceGroups()` は1グループに `view`（1つ）と `manage`（配列）・`manage_all` を持つ形（004a の在庫は `manage_label` で表示名を変えている）。`batch_execution_logs` のマイグレーション・モデルはまだ無い。

#### 未確定
- なし

### S2. 受注の状態の作り直し（ステータス・引当状況・出荷状況）
#### 対象
- 機能: 受注一覧の検索・列、受注詳細のバッジ、与信の数え方、状態の遷移
- 処理: `app/Enums/OrderStatus.php`（case・ラベル・遷移表）、`app/Services/OrderStatusService.php`、`app/Services/CreditChecker.php`（`creditConsumingStatuses()`）、`app/Http/Controllers/OrderController.php`（`index` の検索・`defaultStatuses()`）、`app/Http/Controllers/OrderStatusController.php`・`app/Http/Requests/Order/UpdateOrderStatusRequest.php`（コメントと文言）、`app/Models/Order.php`（cast・`updatableWithVersion()`）、受注の進み具合の決め直し（新規。例：`OrderProgress`）
- UI/表示: `resources/views/orders/index.blade.php`・`show.blade.php`・`components/order-status-badge.blade.php`、引当状況・出荷状況のバッジ（新規）

#### 変更内容
- 変更前: `OrderStatus` は 1作成中・2受注確定・3引当済・4一部出荷・5出荷完了・6キャンセルの1本で、003 が動かせるのは 1→2・1→6・2→1・2→6。与信は 2〜5、受注一覧の既定は 1〜5。
- 変更後: ステータスは 1作成中・2受注確定・5完了・6キャンセル（3・4 は case ごと消す）。遷移表は design.html S2 の6本（2→5・5→2 は自動）。引当状況・出荷状況は orders の列で持ち、明細の数から決め直す。与信は 2・5、受注一覧の既定は 1・2・5。

#### 仕様
- **design.html S2（段階ごとの数・ステータス・遷移表・引当状況と出荷状況の決め方）・S11（決め直しを1つのクラスに・状態の変更は `OrderStatusService` を通す）、design_order.html「受注一覧」を正とする。**
- 「出荷が始まった」の定義は design.html S2 のとおり（取り消していない出荷が1件以上、または出荷済数が0でない区分1の行）。
- 受注一覧の検索は、今の enum に無いステータスの値（セッションに残った 3・4）を無視する（design.html S1・design_order.html）。
- 決め直しは、S4 の入口を呼ぶ操作（引当・引当解除・出荷確定・その取り消し・打ち切り・作成中へ戻す・キャンセル）と作成中の受注の保存の最後に、同じトランザクションで呼ぶ。

#### 保存・反映
- 更新対象: `orders.allocation_status`・`shipment_status`。`Order::updatableWithVersion()` に足すかは、決め直しが楽観ロックの更新を通すかで決める（coding_plan）。
- 既存データへの影響: 既存の受注は既定値（1 未引当・1 未出荷）のまま正しい（引当・出荷が0のため）。

#### 実装メモ
- 旧 case を名前で参照しているのは `OrderStatus.php`・`CreditChecker.php`・`OrderController.php`・`order-status-badge.blade.php` の4つ。数値 3〜5 をじかに書いている箇所は無い。
- `OrderStatusService::change()` は `expectedVersion` を取る。自動の遷移はロック済みの受注の今の `version` で呼ぶ（design.html S11）。

#### 根拠
- raw: design.html S2・S11、D3・D14、design_order.html 受注一覧・受注詳細
- 補強した事実: `OrderStatus::allowedTransitions()` の今の定義、`CreditChecker::creditConsumingStatuses()`（2〜5）、`OrderController::defaultStatuses()`（1〜5）

#### 未確定
- なし

### S3. 出荷倉庫（得意先・受注の入力・受注確定の検証）
#### 対象
- 機能: 得意先マスタの既定の出荷倉庫、受注ヘッダ・明細の出荷倉庫、見積→受注の変換、受注確定のときの必須の確認、出荷できる倉庫のスコープ
- UI/表示: `resources/views/customers/form.blade.php`・`show.blade.php`、`resources/views/orders/form.blade.php`（明細の部品 `document-detail-rows`・`documentForm` に受注のときだけの列）
- 処理: `app/Http/Controllers/CustomerController.php` と得意先の FormRequest、`app/Models/Customer.php`（履歴の写し）、受注の FormRequest、`app/Services/QuotationConverter.php`（`buildOrder()`・`copyDetails()`）、`app/Services/DocumentDetailSync.php`、`app/Models/Warehouse.php`（共通のスコープ）、`app/Http/Requests/InventoryReceipt/StoreInventoryReceiptRequest.php`（直書きの置き換え）

#### 変更内容
- 変更前: 得意先・受注に出荷倉庫が無い。不良品の倉庫を除く条件は入庫の FormRequest に直書き。
- 変更後: 得意先の既定 → 受注ヘッダ → 区分1の行の順に初期値が入る出荷倉庫を持ち、受注確定で区分1の全行に必須。不良品を除く条件は `Warehouse` の共通のスコープ1つ。

#### 仕様
- **design.html S3、design_order.html「受注の入力」「得意先マスタ」・受注詳細の「受注確定（003）」の行を正とする。**
- 選択肢は有効な通常の倉庫（保存済みの値が無効ならそれも残す。002 の `scopeSelectableIncluding` と同じ考え方）。区分2・3 の行は保存のときに空にする。

#### 根拠
- raw: design.html S3・D4、design_order.html
- 補強した事実: 不良品を除く条件は `StoreInventoryReceiptRequest::selectableWarehouses()` の直書きだけ（共通のスコープは無い）。

#### 未確定
- なし

### S4. 在庫を動かすサービスの入口と在庫の履歴
#### 対象
- 処理: `app/Services/Inventory/StockMovementService.php`（`allocate`・`release`・`ship`・`returnReceive`・`lockAllocatable` を足す、`reverse` を広げる、重複の確認の扱い）、`app/Services/Inventory/StockMovementKind.php`（case を足す）、`app/Exceptions/StockOperationException.php`（理由を足す）、`app/Enums/InventoryReferenceType.php`（`documentModel()`・`documentRouteName()` に受注・出荷・返品）、`inventory_transactions.created_by`
- UI/表示: `resources/views/components/inventory-transactions-table.blade.php`（関連元が出荷の区分4を「出荷による引当の消し込み」）

#### 変更内容
- 変更前: Kind は入庫・在庫調整・移動出庫・移動入庫・棚卸の5つ。同じ在庫の行が1回の呼び出しに2行あると拒否する。`reverse` は関連元の取り消していない行をすべて戻し、常に棚卸中に止まる。引当残数・実在庫がマイナスになる確認は無い（有効在庫の確認だけ）。
- 変更後: design.html S6 の表の入口を足す。出荷確定は1つの在庫の行に区分2と区分4の2行を書き、数の確認と更新を合わせた結果で1回行う。引当解除は `reverse` を使わない専用の入口。`reverse` は出荷（区分の違う2行が同じ在庫の行にある）を扱える。

#### 仕様
- **design.html S6（入口の表・2行で書く理由・`ship` と `reverse` の重複の扱い・`lockAllocatable`・受注明細の行ごとに呼ぶ・`created_by`・関連元のリンク・表示の文言・業務エラー）・D12 を正とする。**
- 棚卸中：引当・引当解除は止めない。出荷確定・その取り消し・返品入庫・その取り消しは止める（004a S8）。
- 004a D13 の「実在庫は区分1・2・5〜9の合計、引当残数は区分3・4の合計で再現できる」を崩さない。

#### 実装メモ
- 引当解除と出庫を別々の呼び出しに分けると、途中の状態で有効在庫の確認が働く（または確認を外すことになる）ため、`ship` の1回にまとめる（design.html D12）。
- `cancelWouldGoNegative` の文は `InventoryReferenceType::label()` を入れるため、出荷・返品もそのまま出る。

#### 根拠
- raw: design.html S6・D12
- 補強した事実: `assertNoDuplicateLines`（同じ倉庫×商品×ロットが2行で LogicException）、`reverse()` の `stopsDuringStocktake: true` 固定、有効在庫の確認は「有効在庫が減るとき」だけ。

#### 未確定
- なし

### S5. 在庫引当・引当解除（受注詳細）と引当の行
#### 対象
- 機能: 受注詳細の「在庫引当」「引当解除」（受注まとめて・行ごと）
- UI/表示: `resources/views/orders/show.blade.php`（明細の数の列・引当の内訳・出荷・返品・打ち切りの履歴のカード・ボタン）
- 処理: 引当のサービス（新規。1受注の引当を受注詳細と一括引当で共用）、ルート、Policy／Gate（`allocation.execute`）

#### 変更内容
- 変更前: 受注詳細は 003 の操作（確定・作成中へ戻す・編集・キャンセル・削除）だけ。明細の出荷済数・請求済数は表示だけ（常に0）。
- 変更後: 受注確定の受注で、行の出荷倉庫の在庫から足りる分だけ引き当て、指示していない引当を外せる。

#### 仕様
- **design.html S4（対象・順番・ロット・一部引当・結果の知らせ）・S5（引当の行の形と各操作での動き・3つの数を同じトランザクションで合わせる）・S11（受注のロック・version）、design_order.html「受注詳細」を正とする。**
- 1受注の引当は1トランザクション。在庫が足りないことは例外ではなく、足りる分だけ引き当てて正常に終わる。
- 引当解除できるのは指示していない分（`quantity − instructed_quantity`）だけ。

#### 根拠
- raw: design.html S4・S5・D1・D2・D5・D15、design_order.html 受注詳細
#### 未確定
- なし

### S6. 出荷（出荷指示・出荷確定・取り消し。1件ずつ）
#### 対象
- 機能: 出荷一覧・出荷詳細・出荷指示の登録（受注から）と修正・出荷確定・出荷指示の取り消し・出荷確定の取り消し
- UI/表示: `resources/views/shipments/`（新規。index・show・form・confirm）、受注詳細の「＋ 出荷指示」
- 処理: 出荷のサービス（新規）・コントローラー・FormRequest・Policy、`Shipment`・`ShipmentDetail` モデル（`HasDocumentNumber` 接頭辞 `SH`・SoftDeletes・楽観ロック）

#### 変更内容
- 変更前: 出荷の機能は無い。
- 変更後: 引当の行から出荷指示を作り、確定で在庫・引当数・出荷済数を同じトランザクションで更新する。確定前の指示は論理削除で取り消し、確定は取り消せる（005 の請求済みの判定の差し込み口付き）。

#### 仕様
- **design.html S7（状態と数・1受注×1倉庫・指示数と確定数・予定日と出荷日・届け先・少なく確定したとき・ロットと期限切れ・止める条件・005 の差し込み口）・S8（出荷指示の取り消し・出荷確定の取り消し）・S11、design_shipment.html の一覧・詳細・登録と修正・出荷確定・取り消しを正とする。**
- 採番は `saveWithDocumentNumber()` を一番外にし、受注のロック・引当の行・在庫の更新は `$afterSave` の中（design.html S11）。
- 出荷確定の取り消しは、確定数を指示数とする出荷指示済に戻す（design.html S5 の表・design_shipment.html）。

#### 条件・分岐
- 例外: 期限切れのロットの行に0より大きい数がある指示・確定は拒否。棚卸中の倉庫は確定・確定の取り消しが止まる（指示は止めない）。取り消していない返品がある出荷は確定を取り消せない。

#### 根拠
- raw: design.html S7・S8・D6・D8・D16、design_shipment.html
#### 未確定
- なし

### S7. まとめて行う処理（一括引当・出荷指示の一括作成・まとめて確定）
#### 対象
- 機能: 一括引当（実行・実行履歴・実行結果の詳細）、出荷指示の一括作成、出荷一覧からのまとめて確定
- UI/表示: `resources/views/allocation-batches/`（新規）、`resources/views/shipment-instructions/bulk.blade.php`（新規）、出荷一覧のチェックボックスと出荷日の欄
- 処理: 一括引当の本体（新規。例：`AllocationBatchRunner`）、`BatchExecutionLog` モデル（`BelongsToCompany`）、一括作成・まとめて確定の処理

#### 変更内容
- 変更前: まとめて行う処理・バッチの実行履歴は無い。
- 変更後: どれも1件（1受注・1出荷）ごとのトランザクションで処理し、失敗した1件を記録して次へ進む。一括引当は多重起動を防ぎ、実行履歴に条件・件数・受注ごとの結果を残す。

#### 仕様
- **design.html S10・D1・D7、design_allocation_batch.html（実行の条件・実行履歴・実行結果の詳細・処理の流れ・多重起動の防止と60分の扱い）、design_shipment.html「出荷指示の一括作成」「まとめて確定」を正とする。**
- 1受注の引当は S5 と同じサービスのメソッドを使う（倉庫の条件を引数で渡す）。2つ目の引当の処理を書かない。
- 画面のボタンで同期に実行する（design.html S10）。

#### 根拠
- raw: design.html S10、design_allocation_batch.html、design_shipment.html
- 補強した事実: `batch_execution_logs` のマイグレーション・モデル・`app/Console/Commands` は今は無い。
#### 未確定
- なし

### S8. 戻し方（打ち切り・作成中へ戻す・キャンセルの変更・編集制限）
#### 対象
- 機能: 打ち切りの画面（新規）、受注詳細の作成中へ戻す・キャンセル（003）の条件と引当の自動の解除、打ち切りの履歴
- UI/表示: `resources/views/orders/closing.blade.php`（新規）、`resources/views/orders/show.blade.php`（ボタンの条件・案内文）
- 処理: 状態の変更と引当の解除をまとめたサービス、`OrderStatusController`（受け付ける値は 作成中・受注確定・キャンセルのまま）、`app/Http/Requests/Order/UpdateOrderRequest.php`（`validateShippedDetails` に引当数の条件）、`app/Models/OrderDetail.php`

#### 変更内容
- 変更前: 作成中へ戻す・キャンセルは状態の変更だけ。打ち切りは無い。
- 変更後: 作成中へ戻す・キャンセルは出荷が始まる前だけで、引当を自動で外す。出荷が始まった受注は打ち切りで受注残を閉じる（理由必須・取り消しなし・全部打ち切りは拒否してキャンセルへ案内）。

#### 仕様
- **design.html S8（戻し方の表・打ち切りの記録と拒否・受注の金額は変えない・受注を直したいときの案内・003 の拒否を残す）、design_order.html「打ち切り」「作成中へ戻す・キャンセル」を正とする。**
- 打ち切りで外す引当は、指示していない引当のうち打ち切ったあとの受注残を超える分（ロットの期限の遠い順に外す）。

#### 根拠
- raw: design.html S8・D9、design_order.html
- 補強した事実: 003 の出荷済の明細の拒否は `UpdateOrderRequest::validateShippedDetails`（`OrderDetail::hasShipped()`）。
#### 未確定
- なし

### S9. 返品
#### 対象
- 機能: 返品一覧・返品詳細・返品の登録（出荷から）・返品の取り消し
- UI/表示: `resources/views/returns/`（新規）、出荷詳細の「＋ 返品」と返品のカード、受注詳細の返品のカード
- 処理: 返品のサービス・コントローラー・FormRequest・Policy、`ReturnSlip` 等のモデル（`HasDocumentNumber` 接頭辞 `RT`。PHP の予約語 `return` を避けたクラス名にする）

#### 変更内容
- 変更前: 返品の機能は無い。
- 変更後: 出荷済の出荷に対して、良品は通常の倉庫・不良品は不良品の倉庫へ、元のロットで在庫に入れる。元の受注は変えない。

#### 仕様
- **design.html S9・D10、design_return.html を正とする。**
- 返品できる数は出荷明細の確定数 − 取り消していない返品の合計（出荷をロックしてロック後の値で確かめる。受注はロックしない。design.html S11）。
- 同じ倉庫×商品×ロットの行が2つになるときは1行にまとめてサービスへ渡す（design_return.html）。

#### 根拠
- raw: design.html S9、design_return.html
#### 未確定
- 推測: 返品のモデル名は `return` が PHP の予約語のため `ReturnSlip`（テーブル名 `returns` は変えない）などにする想定。名前は実装で決めてよい（実装名の決定）。

### S10. 在庫の画面の追加（有効在庫マイナス・引当中の受注・出荷先）
#### 対象
- UI/表示: `resources/views/inventories/index.blade.php`（「有効在庫」に「マイナス」）、`resources/views/inventories/show.blade.php`（帯・引当中の受注のカード）、`resources/views/lots/show.blade.php`（出荷先のカード）
- 処理: `app/Http/Controllers/InventoryController.php`（`index` の `stock=negative`・`show` の引当中の受注）、`app/Http/Controllers/LotController.php`（`show` の出荷明細）

#### 変更内容
- 変更前: 有効在庫の条件は「あり（＞0）・なし（≦0）」だけ。在庫詳細に引当の内訳は無い。ロット詳細に出荷先のカードは無い（設計書でだけ空けてある）。
- 変更後: design_order.html「在庫一覧・在庫詳細・ロット詳細」の表のとおり足す。

#### 仕様
- **design.html S8（棚卸で引当を下回った在庫）・D13、design_order.html「在庫一覧・在庫詳細・ロット詳細」を正とする。**
#### 根拠
- raw: design.html S8、design_order.html
- 補強した事実: `InventoryController::index` の `stock` は `in_stock`／`out_of_stock` の2つ。
#### 未確定
- なし

### S11. マスタの参照制限（002 Q1 の 004b 分）
#### 対象
- 処理: `app/Models/Warehouse.php`（`documentReferences()` に出荷・返品明細・受注明細の出荷倉庫・受注ヘッダの既定の出荷倉庫）、倉庫の削除で得意先の既定の出荷倉庫を空にする処理

#### 変更内容
- 変更前: `Warehouse::documentReferences()` は入庫・在庫調整・移動・棚卸。
- 変更後: design.html S12 の4つを足す（論理削除した出荷も数える）。得意先の既定の出荷倉庫は削除の拒否に数えず、倉庫の削除のときに空にする。

#### 仕様
- **design.html S12 を正とする。** 削除の拒否の文は件数が0の種類を並べない（`RejectsDeletionWhenReferenced`。004a で直した共通部品のまま）。
#### 根拠
- raw: design.html S12
#### 未確定
- なし

### S12. 開発データ・テストの後始末
#### 対象
- データ: `database/seeders/DevSampleDataSeeder.php`・`SalesDocumentSampleSeeder.php`（得意先の既定の出荷倉庫・受注の出荷倉庫・引当／出荷／返品の見本をサービスを通して作る）、今の開発DB（1回だけのスクリプト）
- 処理: `tests/Browser/Concerns/QuotationOrderVerificationData.php`（後始末に引当・出荷・返品のテーブル、`insertOrder` の新しい列）

#### 変更内容
- 変更前: 得意先・受注に出荷倉庫が無い。引当・出荷・返品の見本は無い。
- 変更後: design.html S15「開発データ」のとおり。今の開発DBは入れ直さずに、スクラッチパッドの1回だけのスクリプトで直し、前後の件数を報告する。

#### 仕様
- **design.html S15「開発データ」を正とする。** 見本は自然な名前（メモリ learning-sample-data）。検証用のパターン（CheckPattern）とは分ける。
#### 根拠
- raw: design.html S15
- 補強した事実: 今の開発DBの引当残数はすべて0（004a 後。シーダーは入庫の Recorder を通して在庫を作る）。
#### 未確定
- なし

### S13. 仕様書同期（レビュータブが行う）
#### 対象
- 文書: 003 の design.html S4・design_order.html・learning_guide.html・coverage_check.md・dusk_testcase、004a の design.html S2・S3・design_inventory.html、000 の design.html（受注の遷移の例）、DB設計書の各ページ（returns・return_details・order_detail_closings は新規）、ロードマップ

#### 変更内容
- 変更後: 実装で決まった細部と design.html S15「仕様書・設計書」の注記を書き戻す。

#### 仕様
- **design.html S15 を正とする。** coding_plan の最後のフェーズとし、レビュータブが行う（メモリ review-impl-tab-workflow）。
#### 根拠
- raw: design.html S15
#### 未確定
- なし

## 横断注意
- **数の列を直接更新しない**：在庫の数は S4 のサービスだけ、受注明細の引当数・出荷済数・打切数と引当の行は 004b の引当・出荷のサービスだけ（design.html 横断注意）。`OrderDetail` の `$fillable` に入れない。
- **区分1の判定は `detail_type = 1` の1条件**（003 D13）。
- **状態・区分の値は enum**。Blade・JS・SQL に数字を書かない。
- **数の計算は BCMath**（量り売りは小数2桁）。
- **ロックの順番は 受注 → 出荷 → 在庫**（在庫は S4 のサービスの中だけでロック）。受注の数・状況が変わる操作は `orders.version` を＋1（design.html S11）。
- **会社の範囲**：会社を持つ新しいテーブル（returns・batch_execution_logs・shipments）は `BelongsToCompany`。明細・引当の行・打ち切りの記録は親を経由して確かめる。
- **権限は Policy／Gate**で判定し、ロール名を比べない。ボタンの表示とルートの両方で守る。
- **画面の決まり**：ブラウザの吹き出しで送信を止めない（数値は `step="any"` だけ）、入力欄のある表はセルの1行目をそろえる、ボタンの色は design.html S1、一覧は `RememberListQuery`。
- **003 の受注を作り直すデグレ**：受注のテストは Dusk だけ（7件。`tests/Browser/QuotationOrderTest.php`・`QuotationOrderRegressionTest.php`）。ステータスの番号 1・2・6 を変えないので、既存の7件はそのまま通る想定。

## 実装計画への引き継ぎメモ
- **フェーズの分け方の案**（design.html 引き継ぎメモ）：①S1・S2・S3（DB・権限・受注の状態・出荷倉庫）→ ②S4・S5（サービスの入口・受注詳細の引当と解除）→ ③S6（出荷の1件ずつ）→ ④S7（まとめて行う処理）→ ⑤S8（打ち切り・作成中へ戻す・キャンセル）→ ⑥S9（返品）→ ⑦S10・S11・S12（在庫の画面・参照制限・開発データ）→ ⑧S13（仕様書同期。レビュータブ）。
- **先に決めないと危ない論点**：S4 の `ship` と `reverse` の重複の扱い（004a の Feature テストを壊さない形）。受注の進み具合の決め直しを呼ぶ場所の一覧（漏れると引当状況・出荷状況・完了がずれる）。
- **Feature テストで確かめたい点**（design.html 引き継ぎメモ）：引当の順番（納期・ロットの期限）・一部引当・出荷確定の2行の履歴と取り消しの足し上げ・2つの受注が同じ在庫を同時に取り合う場合・3つの数（受注明細の引当数・引当の行・在庫の引当残数）の一致。
- **reviewで見落としたくない点**：棚卸中に止める／止めない操作の分け方（S4）、期限切れのロットの止め方（S6・S7）、出荷が始まった受注の作成中へ戻す・キャンセルの拒否（S8）、返品できる数の上限（S9）、完了の受注の 5→2 の戻り（S6）。
- **Dusk**：003 の受注のテストケースのうち状態・ボタンに関わるもの（A-11・A-15・A-20 ほか）を Dusk にするかは、テストケースの作成（レビュータブ）で決める。

## 不明点 / 確認事項
- なし（業務の決まりはすべてユーザー確認済み。実装名の決定は実装タブに任せる。S9 の推測のみ）。
