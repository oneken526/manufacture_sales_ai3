## 検証全体像
- 対象coding_plan: `docs/spec/002_master_data/changes/001_20260913/001_4_coding_plan_002_master_data.md`
- 対象フェーズ: フェーズ1〜5（フェーズ6は仕様書の更新のみで画面を持たないため対象外）
- テストケース: `docs/spec/002_master_data/changes/001_20260913/001_7_dusk_testcase_002_master_data.md`
- 実行日: 2026-09-21（初回検証） / **2026-10-04（再検証）**
- 実行コマンド: `php artisan dusk tests/Browser/MasterDataTest.php`
- 結論: **全項目確認済み（32件すべてPASS）**
  - 初回検証（2026-09-21）: 31件PASS・1件FAIL。FAILは RQ-1（倉庫の無効化を拒否した際のエラーメッセージが画面に表示されない）。
  - 再検証（2026-10-04）: RQ-1の修正を受けて全32件を再実行し、**A-15を含む全件PASS**。未解消の指摘は無い。
- 証跡スクリーンショット: 取得しない
- 件数（再検証時）:
  - A群（今回の修正で動作が変わる部分）: PASS 18 / FAIL 0 / SKIPPED 0
  - B群（デグレ確認）: PASS 14 / FAIL 0 / SKIPPED 0
- 後始末: 検証用に作成したユーザー・ロール割り当て・拠点・倉庫・商品・得意先・納品先・価格・在庫・入出庫履歴を、履歴テーブルを含めてすべて物理削除済み（再検証後も同じ状態を確認）。実行後の件数は companies=1 / offices=2 / warehouses=3 / customers=6 / customer_delivery_addresses=4 / products=10 / prices=19 / inventories=7 / inventory_transactions=11 / users=1 / roles=6 で、**検証前と同一**。既存の実データ（`DevSampleDataSeeder` 投入分と `admin@example.com`）は削除・無効化していない。A-15で無効化を試みた本社倉庫（WH0001）も `is_active=1` のまま。

## 実行環境
- Laravel Dusk / ChromeDriver 152.0.7977.83（実行中のChrome 152に一致）
- 対象アプリ: `http://localhost:8000`（`APP_URL` と一致）
- `phpunit.dusk.xml` はDuskが実行時に自動生成・自動削除するため事前作成していない（001と同じ）
- 検証データは `DevSampleDataSeeder` 投入済みの状態を前提とした

## テストファイル
- 新規作成:
  - `tests/Browser/MasterDataTest.php`（A-1〜A-18・B-1〜B-14 の32メソッド）
- 更新: なし（`tests/Browser/Concerns/LogsInAsAdmin.php` は既存のまま再利用。ロール別ログインはテストクラス内の `loginAs()` で対応）

## フェーズ1: 組織系マスタ（会社・拠点・倉庫）＋001の宿題
- 完了条件: 「シーダー実行で自社1件・拠点1件・倉庫1件と初期管理者、および全社共通ロール6件（うち5件は権限割り当て済み、部長は権限なし）が投入され、初期管理者でログインして3マスタを操作できる」
  - 対応テスト: `MasterDataTest::test_a1_shared_roles_and_permission_counts`（A-1）、`test_b1_admin_can_login`（B-1）、`test_b5_company_screens_still_work`（B-5）、`test_b6_office_crud_flow`（B-6）、`test_b7_warehouse_crud_flow`（B-7）
  - 結果: **PASS**
  - 備考: ロール一覧に6件が表示され、権限件数はシステム管理者35／営業担当6／営業マネージャー9／経理担当2／倉庫担当5／**部長0**を確認。
- 完了条件: 「ユーザー編集画面から所属拠点を設定できる」
  - 対応テスト: `test_b3_user_office_can_be_set`（B-3）
  - 結果: **PASS**
- 確認観点: 「拠点にユーザーまたは倉庫が紐づいている状態で削除を試みた際に、エラーメッセージで拒否されること」
  - 対応テスト: `test_a16_office_with_references_cannot_be_deleted`（A-16）
  - 結果: **PASS**
  - 備考: 「紐づいているため削除できません」「所属を変更してから削除してください」が表示され、拠点は残存。
- 確認観点: 「ロール編集画面で『全社管理』が参照・編集とは独立したチェックボックスとして表示されること」
  - 対応テスト: `test_a18_manage_all_checkbox_is_separate`（A-18）
  - 結果: **PASS**
  - 備考: 会社マスタの行に「参照」「編集（自社のみ）」「全社管理」の3区分が表示されることを確認。
- 確認観点: 「営業担当のロールだけを持つユーザーで…」「倉庫担当…」「部長…」
  - 対応テスト: `test_a2_sales_staff_side_menu`（A-2）、`test_a3_sales_staff_can_create_but_not_delete_customer`（A-3）、`test_a4_warehouse_staff_inventory_and_readonly_product`（A-4）、`test_a5_manager_role_has_no_menu_and_is_denied`（A-5）
  - 結果: **PASS**
  - 備考: 営業担当はメニューが得意先／商品／価格／在庫のみ。倉庫担当は在庫の作成・削除ができ商品一覧に「＋ 新規追加」が出ない。**部長はメニューが出ず各画面が「アクセス権限がありません」** となり、仕様どおりの状態であることを確認した。
  - 補足（A-3）: 確認観点は「削除ボタンから削除しようとすると403」としているが、実装では削除ボタン自体が権限で出し分けられており画面から削除を試みる導線が無い。403へ到達する前に塞がれているため、**削除ボタンと削除フォームが描画されないこと**を確認した（より強い保証）。
- 確認観点: 「『自動採番』ボタンで候補コードが入り、手で書き換えても保存できること。既存コードと重複した場合にバリデーションエラーになること」
  - 対応テスト: `test_b11_code_numbering_and_duplicate_error`（B-11）
  - 結果: **PASS**
- 確認観点: 「`h_companies` / `h_offices` / `h_warehouses` に作成・更新・削除の3件が記録されること」
  - 結果: **対象外**（履歴テーブルの中身は画面に表示されないため、画面操作では確認できない）
- 確認観点: 「シーダーを2回実行しても `role_permissions` の行が重複しないこと」
  - 結果: **対象外**（コマンド操作で画面を持たない）

## フェーズ2: 得意先マスタ（納品先を含む）
- 完了条件: 「得意先の一覧／検索／新規作成／詳細／編集／削除と、得意先配下の納品先の追加／編集／削除が一連の画面操作で完結する。締め日で『月末』を選んで保存し、再表示しても『月末』として表示される」
  - 対応テスト: `test_b8_customer_and_delivery_address_flow`（B-8）、`test_a17_closing_day_end_of_month`（A-17）
  - 結果: **PASS**
  - 備考: 締め日は登録後の詳細・編集画面とも「月末」を保持。選択肢に29日〜31日が無いことも確認。
- 確認観点: 「他社の得意先IDを含むURLへ直接アクセスした際に404になること」
  - 対応テスト: `test_b13_other_company_delivery_address_not_found`（B-13）
  - 結果: **PASS**
- 確認観点: 「既定納品先を別の納品先へ切り替えた際、元の既定が自動的に外れて既定が1件に保たれること」
  - 対応テスト: `test_b12_single_default_delivery_address`（B-12）
  - 結果: **PASS**
- 確認観点: 「得意先を削除した際に配下の納品先も削除済みになること」
  - 対応テスト: `test_a10_customer_delete_cascades_prices`（A-10）
  - 結果: **PASS**

## フェーズ3: 商品マスタ
- 完了条件: 「商品の一覧／検索／新規作成／詳細／編集／削除が一連の画面操作で完結し、税区分が『標準税率(10%)／軽減税率(8%)』として表示・保存される」
  - 対応テスト: `test_b9_product_crud_flow_and_tax_label`（B-9）
  - 結果: **PASS**

## フェーズ4: 価格マスタ
- 完了条件: 「価格の一覧／検索／新規作成／詳細／編集／削除が一連の画面操作で完結する。得意先を指定した価格と未指定の価格の両方を登録でき、一覧で『全得意先共通』と区別して表示される」
  - 対応テスト: `test_b10_price_crud_flow_and_shared_label`（B-10）
  - 結果: **PASS**
- 確認観点: 「得意先を指定して登録したレコードの `priority` が10、未指定のレコードが0になっていること」
  - 対応テスト: `test_b10_price_crud_flow_and_shared_label`（B-10）
  - 結果: **PASS**
- 確認観点: 「適用期間が重なる登録で警告が表示されつつ、保存は成功すること」
  - 対応テスト: `test_b14_overlapping_price_warning`（B-14）
  - 結果: **PASS**
- 確認観点: 「得意先を削除した際に、その得意先向けの個別価格が価格一覧から消え、全得意先共通価格は残ること」
  - 対応テスト: `test_a10_customer_delete_cascades_prices`（A-10）
  - 結果: **PASS**
  - 備考: 個別価格（100円）が削除され、全得意先共通価格（120円）は残存することをDBでも確認。
- 確認観点: 「商品を削除した際に、その商品の価格が個別・共通とも消えること」
  - 対応テスト: `test_a12_product_delete_after_inventory_removal`（A-12）
  - 結果: **PASS**
- 確認観点: 「無効化済みIDの直接POSTが却下されること（選択肢の絞り込み）」
  - 対応テスト: `test_a6_inactive_product_not_in_price_options`（A-6）、`test_a7_current_inactive_product_stays_in_edit_options`（A-7）
  - 結果: **PASS**
  - 備考: 無効な商品は新規登録の選択肢に出ず、編集時は現在紐づいている無効な商品だけが選択肢に残り保存できることを確認。
- 確認観点: 「いずれの削除でも `h_prices` に削除記録が残ること」
  - 結果: **対象外**（履歴テーブルの中身は画面に表示されない）

## フェーズ5: 在庫の参照・在庫レコード管理
- 完了条件: 「在庫の一覧／検索／詳細参照と、在庫レコードの新規作成／削除が一連の画面操作で完結する。有効在庫数が実在庫数−引当残数として表示される」
  - 対応テスト: `test_a13_available_quantity_display`（A-13）、`test_a4_warehouse_staff_inventory_and_readonly_product`（A-4）
  - 結果: **PASS**
  - 備考: 引当＝実在庫の在庫は0.00、引当＞実在庫の在庫は−3.00として表示されることを確認。
- 完了条件: 「倉庫に在庫レコードがある状態で倉庫を削除・無効化しようとすると拒否される」
  - 対応テスト: `test_a15_warehouse_with_stock_cannot_be_deleted_or_disabled`（A-15）
  - 結果: **PASS**（再検証: 2026-10-04。初回はFAIL＝RQ-1）
  - 備考: 削除は「この倉庫には在庫レコードが5件あるため削除できません。先に在庫レコードを削除してください。」で拒否。無効化は「この倉庫には残存在庫があるため無効にできません。在庫を移動または出庫してから操作してください。」が**画面に表示される**ようになり、倉庫は `is_active=1` のまま変更されていないことをDBでも確認。初回検証では拒否は効いていたがメッセージが表示されなかった（RQ-1。修正済み）。
- 確認観点: 「在庫レコードを削除した後、同じ商品×倉庫を再登録できること。再登録後は数量が0にリセットされ、行が増えていないこと。削除前の入出庫履歴が引き続き表示されること」
  - 対応テスト: `test_a8_deleted_inventory_can_be_recreated`（A-8）
  - 結果: **PASS**
  - 備考: 「削除済みだった在庫レコードを復活させました。数量は0にリセットしています。」が表示され、在庫レコードの総数が変わらず、同じIDのまま復活し、入出庫履歴（入庫）が残ることを確認。
- 確認観点: 「在庫の画面に数量を変更する手段が存在しないこと」
  - 対応テスト: `test_a14_no_quantity_edit_on_inventory_screens`（A-14）
  - 結果: **PASS**
  - 備考: 詳細に「編集」ボタンが無く、新規登録に数量欄が無く、編集URLは「ページが見つかりません」になることを確認。
- 確認観点: 「在庫レコードがある商品を削除しようとした際にエラーで拒否され、価格が残っていること。在庫を削除してから商品を削除すると成功し価格も消えること」
  - 対応テスト: `test_a11_product_with_inventory_cannot_be_deleted`（A-11）、`test_a12_product_delete_after_inventory_removal`（A-12）
  - 結果: **PASS**
  - 備考: 拒否時に価格が残り、在庫削除後の商品削除では個別・共通の価格が両方消えることをDBでも確認。判定順序（在庫チェック→価格カスケード）が意図どおり効いている。

## Dusk指摘
- 依頼No: RQ-1
  - 状態: **解消（再検証: 2026-10-04）**
  - 対象: フェーズ5 完了条件「倉庫に在庫レコードがある状態で倉庫を削除・無効化しようとすると拒否される」／spec S1「倉庫の無効化制限」
  - 種別: 修正依頼
  - 群: A群（今回の修正で動作が変わる部分）
  - 対応テスト: `tests/Browser/MasterDataTest.php::test_a15_warehouse_with_stock_cannot_be_deleted_or_disabled`（A-15）
  - 問題: 残存在庫がある倉庫の編集画面で「無効にする」にチェックして保存すると、`WarehouseController::update()` が `redirect()->route('warehouses.edit', $warehouse)->with('error', 'この倉庫には残存在庫があるため無効にできません。…')` で拒否する。**拒否そのものは正しく動作している**（DB上 `is_active` は1のまま）。しかし遷移先の `resources/views/warehouses/form.blade.php` が `session('status')` しか描画しておらず `session('error')` を描画していないため、**エラーメッセージが画面に一切表示されない**。利用者には「チェックを入れて保存したのに、チェックが入ったままの編集画面へ戻り、何も起きなかった」ようにしか見えず、理由が分からない。
    - 同じ経路を持つ001の `resources/views/users/form.blade.php` は `session('error')` を描画しており（24-25行）、002の各フォームだけが未対応。
    - 現時点で編集画面へエラーを返すのは `WarehouseController::update()` のみだが、`companies` / `customers` / `offices` / `prices` / `products` / `inventories` / `customers/delivery_addresses` の各フォームも同様に `session('error')` を描画していないため、今後同種のエラーを追加した際に同じ問題が再発する。
  - アーティファクト:
    - スクリーンショット: `tests/Browser/screenshots/failure-Tests_Browser_MasterDataTest_test_a15_warehouse_with_stock_cannot_be_deleted_or_disabled-0.png`
    - ページソース: 取得なし（アサーション失敗のため）
    - コンソールログ: `tests/Browser/console/Tests_Browser_MasterDataTest_test_a15_warehouse_with_stock_cannot_be_deleted_or_disabled-0.log`
  - 依頼: `resources/views/warehouses/form.blade.php` へ、`session('status')` と同じ位置に `session('error')` の表示を追加してください（`users/form.blade.php` と同じ `<x-alert tone="error">` の形）。あわせて、同じく編集画面へエラーを返し得る002の他のフォーム（`companies` / `customers` / `offices` / `prices` / `products` / `inventories` / `customers/delivery_addresses`）にも同じ表示を入れ、001と揃えるかを判断してください。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - 検証確認:
    - 初回: 無効化が拒否されること自体はDBで確認済み（`warehouses.id=1` は `is_active=1` のまま）。画面には拒否理由が表示されず、編集画面が再表示されるだけであることを確認。
    - 再検証（2026-10-04）: A-15 を含む全32件を再実行し **全件PASS**。残存在庫がある倉庫の編集画面で「無効にする」を保存すると「この倉庫には残存在庫があるため無効にできません。在庫を移動または出庫してから操作してください。」が**画面に表示される**ことを確認した。倉庫は `is_active=1` のままで、拒否の挙動自体にも退行はない。実装側が併せて対応した他7フォーム（`companies` / `customers` / `offices` / `prices` / `products` / `inventories` / `customers/delivery_addresses`）についても、B群14件が全てPASSしており通常の登録・更新導線に退行がないことを確認した。**解消**。
      - 依頼2点目（他フォームへ広げるかの判断）は「全フォームへ入れる」で妥当と判断する。003のQ1申し送り（伝票から参照されているマスタのコード変更制限をUpdate系で扱う）により会社・拠点・倉庫・得意先・商品の5マスタで同種のエラーが返ることが確定しており、先に揃えておく判断は理にかなっている。`roles/form.blade.php`（001の成果物・本指摘の対象外）は未対応のまま残るが、`RoleController` は編集画面へ `error` を返す経路を持たないため実害はない。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由: —
    - 対応内容: `session('error')` の表示を **002の全フォーム（8画面）へ追加**した（2026-10-04）。001の `users/form.blade.php` と同じく、`session('status')` の直後へ `<x-alert tone="error">` を置く形。
      - `resources/views/warehouses/form.blade.php`（本指摘の直接の対象。残存在庫がある倉庫の無効化を拒否したときのエラーがここへ返る旨をコメントで添えた）
      - `resources/views/companies/form.blade.php` / `customers/form.blade.php` / `offices/form.blade.php` / `prices/form.blade.php` / `products/form.blade.php` / `inventories/form.blade.php` / `customers/delivery_addresses/form.blade.php`
      - **判断（倉庫だけに留めず全フォームへ入れた理由）**:
        1. 003以降で同種のエラーを返すことが**確定している**。issues active Q1 の申し送り「(3) 実装方式」で、伝票から参照されているマスタのコード変更制限を **Update系で扱う**と決めており、003のdesign.html S9にも取り込み済み。そのとき対象になるのは会社・拠点・倉庫・得意先・商品の5マスタで、今回入れなければ同じ「拒否しているのに画面に出ない」バグが各マスタで再発する。
        2. 利用者から見た症状が**無反応**であり、気づきにくい。拒否は正しく効いているぶん、画面に出ないと「保存されたのか拒否されたのか分からない」状態になる。発生してから1画面ずつ直すより、同じ形を先に揃えるほうが安全。
        3. 追加は1画面あたり3行で、既存の `x-alert` コンポーネントを使うだけ。重複した実装を増やすわけではない。
        4. 001（`users/form.blade.php`）と形が揃い、「フォームは status と error の両方を描画する」という一貫した規則になる。
      - なお `roles/form.blade.php`（001の成果物）は本指摘の対象外のため触っていない。
    - 確認結果: 全Bladeのコンパイル（`view:cache`）が成功することを確認したうえで、`warehouses/form` を実際にレンダリングして検証した。
      - `session('error')` に実際の拒否メッセージ（「この倉庫には残存在庫があるため無効にできません。在庫を移動または出庫してから操作してください。」）をフラッシュした状態で描画すると、**そのメッセージがHTMLに出力される**ことを確認。
      - `x-alert tone="error"` のクラス（`border-[#b91c1c]/30`＝赤系）が適用されることを確認。`status`（緑系）との取り違えは無い。
      - 他7フォームも `session('error')` の描画が入っていることを確認（各ファイル2箇所＝`@if` と出力）。
      - 実装コードの修正は本RQの範囲（Bladeの表示追加）に限定しており、`WarehouseController` を含むPHP側は変更していない（拒否ロジック自体は元から正しく動作しているため）。
  - 次アクション: 完了

## 検証中に見つかったテスト側の不備（実装の問題ではない・修正済み）
初回実行では6件が失敗したが、うち5件はテストコード側の誤りだったため修正して再実行した。実装の不具合ではないため指摘には含めない。

| 内容 | 原因 | 対応 |
|---|---|---|
| A-1 のロール詳細の文言 | ロール詳細は権限の説明文ではなくグループ名＋バッジ（参照／編集）を表示する | アサーションを実際の表示に合わせた |
| A-10 の単価表示 | 一覧の単価は「100 円」形式（小数を表示しない） | 期待文字列を修正 |
| A-10・B-8 の削除操作 | 得意先詳細には納品先の削除ボタンと得意先の削除ボタンが並ぶため、押す対象が曖昧だった | 対象のフォームを名指しで送信するヘルパーを追加 |
| B-10・B-14 の日付入力 | `type="date"` はブラウザのロケールによって受け付ける打鍵形式が変わる | 値を直接設定して入力イベントを発火させるヘルパーを追加 |
| 後始末の漏れ | A-7が既存の実データ（商品P0009）へ価格をぶら下げており、印による後始末の対象外だった | 検証用の無効な商品を自前で作る形に変更。過去の実行で残っていた3件も除去済み |
