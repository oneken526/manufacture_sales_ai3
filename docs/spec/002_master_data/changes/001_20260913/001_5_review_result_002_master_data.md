## レビュー全体像
- レビュー種別: 初回レビュー（2026-09-19）／**再レビュー（2026-09-20）**
- 対象coding_plan: `docs/spec/002_master_data/changes/001_20260913/001_4_coding_plan_002_master_data.md`
- 対象フェーズ: フェーズ1〜5（フェーズ6「仕様書同期」は対象外）
- **再レビュー結論: RQ-1〜RQ-8 すべて解消。未解消項目は無い。新規のレビュー指摘も無い。** 残る作業はフェーズ6（仕様書同期）のみ。
- 初回レビューの結論（2026-09-19）: S1〜S5・S7の主要仕様はおおむね実装済み。ただしS6の初期ロールへの権限割り当てが未実装（RQ-1）。他に選択肢バリデーションの緩さ（RQ-2）、仕様との形式差異（RQ-3）、在庫レコード再作成不能（RQ-4）、FormRequestの不統一（RQ-5）、計画外シーダー（RQ-6）、マスタ間参照の残存（RQ-7）を確認。RQ-7の検討中に隣接論点としてRQ-8を追加起票。
- 再レビューでの解消状況（2026-09-20）:

  | RQ | 解消手段 | 記録 |
  |---|---|---|
  | RQ-1 | 実装（全社共通ロール6件へ拡張＋権限割り当て） | done D9 |
  | RQ-2 | 実装（許容値を `selectable()` へ統一。7ファイル） | — |
  | RQ-3 | 対応不要承認（現行実装を採用し仕様書側を修正） | done D10 |
  | RQ-4 | 実装（削除済み在庫レコードの復活方式） | done D11 |
  | RQ-5 | 実装（`is_inactive` へ統一。6ファイル） | — |
  | RQ-6 | 対応不要承認（開発補助ツールとして位置づけを明文化） | done D12 |
  | RQ-7 | 実装（得意先・商品の削除時に価格をカスケード削除） | done D13 |
  | RQ-8 | 実装（在庫レコードがある商品の削除を拒否） | done D14 |

- 残作業: coding_plan フェーズ6（仕様書同期）。RQ-3・RQ-6・RQ-8 の確定内容と、done D9〜D14 の判断を正本（`design.html`）およびDB設計書へ書き戻す。

## レビュー指摘
- 依頼No: RQ-1
  - 状態: 解消（再レビュー: 2026-09-20）
  - 対象: `database/seeders/RoleSeeder.php:29-30`
  - 種別: 修正依頼
  - 問題: spec S6 / coding_plan フェーズ1で「営業担当: 得意先の参照・作成・更新、商品／価格／在庫の参照」「営業マネージャー: 営業担当に加えて得意先の削除、価格の作成・更新」と割り当てを明記しているが、実装は `sharedRole()` でロールを作るだけで `RolePermission::grant()` を一切呼んでいない。結果として初期ロールのうち権限を持つのはシステム管理者のみで、営業担当・営業マネージャーは全画面403になる。
  - 依頼: `RoleSeeder` に営業担当・営業マネージャーへの権限割り当てを追加してください。システム管理者と同じく `PermissionCode` 起点で列挙し、冪等（再実行で重複しない）であることを確認してください。あわせて確定後に仕様書へ反映してください。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `RoleSeeder::run()` 内に営業担当・営業マネージャーへの `grant` が存在しないことをコード上で確認。
    - 再レビュー（2026-09-20）: `RoleSeeder` を確認。`roleDefinitions()` に6ロールの名称・説明・権限を集約し、`run()` はそれをループして `sharedRole()` ＋ `grantPermissions()` を呼ぶだけの構成になっている。営業マネージャーは `$salesStaff` へ `array_merge` で差分3件を足す形で、ロールごとのベタ書きは無い（coding_planフェーズ1の注意点どおり）。システム管理者は `PermissionCode::cases()` のため003以降の権限追加に自動追随する。部長は `'permissions' => []` で、権限0件が仕様どおりである旨と「承認権限は007で `approval_authorities` とともに付与する」がコメントに明記されている。001から残っていたクラスコメントも002の実態に更新済み。冪等性は `RolePermission::grant()` の `firstOrCreate` で担保されている。**解消**。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由: —
    - 対応内容: `database/seeders/RoleSeeder.php` を全面的に書き換え、done D9 のとおり全社共通ロールを6件へ拡張したうえで各ロールへ権限を割り当てた（2026-09-20）。
      - ロール名・説明・権限を `roleDefinitions()` の**1つの配列に集約**し、`run()` はそれをループして `sharedRole()` ＋ `grantPermissions()` を呼ぶだけにした。営業マネージャーは営業担当の権限配列（`$salesStaff`）へ差分（`customer.delete` / `price.create` / `price.update`）を `array_merge` する形とし、ロールごとのベタ書きによる更新漏れを避けた（coding_plan フェーズ1の注意点）。
      - 追加したロール: `経理担当`（005の担当。002時点は `customer.view` / `price.view` の参照のみ）、`倉庫担当`（004の担当。在庫レコード管理＋`product.view` / `warehouse.view`）、`部長`（承認段階専用ロール。**002時点は権限0件**）。
      - 部長が権限0件である点は、実装漏れと区別できるよう「承認権限は007（承認ワークフロー）で `approval_authorities` とともに付与する」旨をコード内コメントに明記した。
      - 001から残っていたクラスコメント「具体的な権限割り当ては002以降の機能確定後に追加していく想定」を、実態（今回がその002）に合わせて書き換えた。
      - 冪等性は `RolePermission::grant()` の `firstOrCreate`（`app/Models/RolePermission.php:37`）で担保済みのため、シーダー側に重複チェックは足していない。
    - 確認結果: `migrate:fresh --seed` 後の全社共通ロールと権限数を確認した。
      - システム管理者=35件（`PermissionCode::cases()` の全権限）／営業担当=6件／営業マネージャー=9件（営業担当6＋差分3）／経理担当=2件／倉庫担当=5件／**部長=0件（仕様どおり）**、ロール総数6件。
      - `php -l` で構文確認済み。
  - 次アクション: 完了

- 依頼No: RQ-2
  - 状態: 解消（再レビュー: 2026-09-20）
  - 対象: `app/Http/Requests/Price/StorePriceRequest.php:38-39`、`app/Http/Requests/Price/UpdatePriceRequest.php:42-55`、`app/Http/Requests/Warehouse/StoreWarehouseRequest.php:54`、`app/Http/Requests/Warehouse/UpdateWarehouseRequest.php:57-63`、`app/Http/Requests/User/StoreUserRequest.php:40`、`app/Http/Requests/User/UpdateUserRequest.php:50-55`、`app/Http/Requests/Inventory/StoreInventoryRequest.php:26-31`
  - 種別: セキュリティ
  - 問題: spec S1「選択肢は自社の有効な拠点のみ」、coding_plan フェーズ4「得意先・商品の選択肢は自社の有効かつ未削除のレコードのみ」に対し、バリデーションは `Office::pluck('id')` / `Customer::pluck('id')` / `Product::pluck('id')` / `Warehouse::pluck('id')` と、`is_active` を見ない全件を許容値にしている。画面のセレクトボックスは `selectable()` で絞られているが、無効化済みのIDを直接POSTすると保存できてしまい、画面の絞り込みとサーバー側の検証が一致していない。会社跨ぎはグローバルスコープで防げているため他社データ漏洩には至らないが、「複数経路で絞り込み条件が一致しているか」の観点では不一致。
  - 依頼: 許容値の算出を `selectable()`（編集時は現在値を渡す形）へ揃えてください。在庫の `product_id` / `warehouse_id` も `create()` が `selectable()` を使っているため同様に揃えてください。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: コントローラーの `create()` / `edit()` は `selectable()`、FormRequestは `pluck('id')` と、同じ入力に対する絞り込みが2経路で異なることを確認。
    - 再レビュー（2026-09-20）: 対象7ファイルすべてで許容値が `Model::selectable()` 起点へ変わっていることを確認した（Store系は `selectable()`、Update系は `selectable($現在値)`）。旧来の `array_filter(array_merge(Model::pluck('id')->all(), [$現在値]))` は残っておらず、同じ意味でより短くなっている。`app/Http/Requests/` 配下に `selectable()` を通さない `Rule::in` は `role_ids.*` の `Role::pluck('id')` と、`ClosingDay` / `RoundingMethod` / `TaxCategory` のenum由来のものだけで、いずれも対象外として正しい（`Role` は `is_active` を持たず `HasActiveFlag` 非適用。会社スコープは `BelongsToCompany` が担保）。**解消**。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由: —
    - 対応内容: 対象7ファイルの許容値算出を、画面のセレクトボックスと同じ `selectable()` へ揃えた（2026-09-20）。
      - Store系（新規作成）は `Model::selectable()->pluck('id')->all()`。`StorePriceRequest`（customer_id / product_id）、`StoreWarehouseRequest`（office_id）、`StoreUserRequest`（office_id）、`StoreInventoryRequest`（product_id / warehouse_id）。
      - Update系（編集）は `Model::selectable($現在値)->pluck('id')->all()`。`UpdatePriceRequest`（customer_id / product_id）、`UpdateWarehouseRequest`（office_id）、`UpdateUserRequest`（office_id）。従来の `array_filter(array_merge(Model::pluck('id')->all(), [$現在値]))` は、`selectable()` が現在値を許容する仕様のため不要になり削除した（同じ意味でより短くなった）。
      - `scopeSelectable()` は `HasActiveFlag` トレイトにあり、`is_active = true` または現在値のIDに絞る。会社跨ぎは従来どおり `BelongsToCompany` のグローバルスコープが防ぐ。
    - 確認結果: 販売終了済みの商品（P0009、`is_active = false`）で実データ検証した。
      - `Product::selectable()` に**含まれない**ことを確認。
      - そのIDを `product_id` としてバリデーションへ通すと**却下**される（修正前は通過していた）。
      - 編集時に現在値として渡した場合（`selectable($id)`）は**許容**される（無効化済みの値が紐づいた既存レコードを保存できなくなる退行は起きていない）。
      - `php -l` で構文確認済み。
  - 次アクション: 完了

- 依頼No: RQ-3
  - 状態: 対応不要承認（ユーザー判断: 2026-09-19。実装変更なし／仕様書側を修正）
  - 対象: `app/Enums/ClosingDay.php:20`
  - 種別: 仕様確認
  - 問題: spec S2 は「値とラベルの変換はバックエナム（`ClosingDay`）に集約する」、coding_plan フェーズ2も「`ClosingDay` バックエナムに集約する」と明記しているが、実装は `final class` ＋定数＋staticメソッドになっている。1〜28のcaseを並べる可読性を理由とするコメントは妥当で、「数値の意味を1箇所に集約する」という000の方針自体は満たしているが、仕様書の記述と実装の形式が食い違っている。
  - 依頼: 現行実装を採用とする場合は、その旨と理由をフェーズ6の仕様書同期でspec / design.htmlへ書き戻してください（この指摘の対応としてフェーズ6を前倒しする必要はありません）。バックエナムへ揃える方針なら実装側を変更してください。どちらで進めるか回答してください。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `ClosingDay` が `enum` ではなく `final class` であることを確認。`RoundingMethod` / `TaxCategory` / `InventoryTransactionType` / `InventoryReferenceType` はバックエナムで実装済み。
    - 判断（2026-09-19）: ユーザー判断により**現行実装を採用**（A案）。締め日の1〜28は「区分」ではなく日付の値そのもので、`Day1`〜`Day28` と名前を付ける意味が無く、caseを29個並べる形が適さないため。「数値の意味を1箇所に集約し、Bladeやコントローラーへ数値を直書きしない」という000の方針は定数クラスでも満たせている。**コード変更なし**。仕様書側を実装へ合わせる形で解消とする。`issues_done D10` に判断の根拠を記録済み。
  - 実装側回答:
    - 対応要否: 対応不要（ユーザー判断）
    - 対応不要理由: 締め日は値が1〜28の連番＋規約値99という性質で、値ごとに固有の意味と名前がある税区分・端数処理方式とは異なりバックエナムに向かない。集約の目的は `final class` ＋定数でも達成済み。詳細は `issues_done D10`。
    - 対応内容: コード変更なし。spec S2・横断注意・done D8 を実装に合わせて修正済み。正本（`design.html`）への書き戻しは**フェーズ6（仕様書同期）で実施済み**（2026-09-20。002 design.html の S1「得意先マスタ」締め日の説明と横断注意に、バックエナムではなく定数クラスとした理由と、それが唯一の例外である旨を記載）。
    - 確認結果: —
  - 次アクション: 完了（正本への書き戻しのみフェーズ6で実施）

- 依頼No: RQ-4
  - 状態: 解消（再レビュー: 2026-09-20）
  - 対象: `database/migrations/2026_09_13_050000_create_inventories_table.php`（`unique(['product_id','warehouse_id'])`）、`app/Http/Requests/Inventory/StoreInventoryRequest.php:29`
  - 種別: 修正要否確認
  - 問題: `inventories` はソフトデリートを持つが、ユニーク制約・`Rule::unique` とも削除済み行を除外していない。そのため在庫レコードを一度削除すると、同じ商品×倉庫の在庫レコードを二度と作成できない（DB側は重複キーエラー、画面側は「既に登録されています」で拒否）。マスタの業務コードは「再利用禁止」が意図された設計だが、在庫レコードは識別子ではなく数量の入れ物であり、削除後に同じ組み合わせを作り直す運用は起こり得る。
  - 依頼: **【2026-09-19 訂正・方針確定】** 当初「`whereNull('deleted_at')` 付きのユニーク制約」「物理削除」を選択肢に挙げましたが、いずれも本プロジェクトでは成立しません。条件付き（部分）ユニークインデックスはPostgreSQLの機能で**MySQLには無く**（`DB_CONNECTION=mysql`）、`unique([...,'deleted_at'])` はNULLが互いに別物として扱われ生きた重複を防げません。物理削除は `inventory_transactions.inventory_id` の外部キー制約により、履歴が1件でもあると実行できません。
    ユーザー判断により **「削除済みレコードの復活方式」（done D11）** を採用します。`InventoryController::store()` で同じ商品×倉庫の削除済みレコードを `withTrashed()` で拾い、あれば新規作成せず `deleted_at` を null に戻して数量を0にリセットしてください。あわせて `StoreInventoryRequest` の重複判定に `->whereNull('deleted_at')` を足してください。**DBの複合ユニーク制約は外さないこと**（外すと同時リクエストで生きた重複が作られ、004の入庫処理が破綻します）。spec S5・coding_planフェーズ5へ反映済みです。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: 制約・バリデーションとも削除済み行を含むことをコード上で確認（実機未確認）。
    - 判断（2026-09-19）: ユーザー判断により**復活方式を採用**（done D11）。削除が実際に起きる導線として、`WarehouseController::destroy()` が「先に在庫レコードを削除してください」とシステム側から削除を指示している点を確認。倉庫削除のために在庫レコードを全件削除した後に取りやめると全件が復旧不能になる（在庫一覧に削除済みを表示する機能が無いため利用者側に手段が無い）。004で入庫時に在庫レコードを自動作成する実装にした場合、重複キーエラーで入庫できなくなる恐れもある。
    - 再レビュー（2026-09-20）: `InventoryController::store()` が `Inventory::onlyTrashed()` で削除済みのみを拾い、数量0を代入してから `restore()` する実装を確認。**指示した `withTrashed()` ではなく `onlyTrashed()` を採用した判断は妥当**で、生きている行を誤って数量0で上書きする経路が構造的に塞がれている（生きた重複はFormRequestが弾くため、ここで拾えるのは削除済みのみという前提も成立している）。`StoreInventoryRequest` の重複判定に `->whereNull('deleted_at')` が入り、**DBの複合ユニーク制約は変更されていない**ことも確認。復活時は専用のメッセージで新規作成と区別でき、`inventories/form.blade.php` にも復活する旨の注意文がある。**解消**。
  - 実装側回答:
    - 対応要否: 対応する（ユーザー判断）
    - 対応不要理由: —
    - 対応内容: done D11 の復活方式で実装した（2026-09-19）。
      - `app/Http/Controllers/InventoryController.php` の `store()`: `Inventory::onlyTrashed()` で同じ商品×倉庫の削除済みレコードを拾い、存在すれば新規作成せず数量を0にリセットして `restore()` する。`restore()` が `save()` を呼ぶため、事前に代入した数量も同じ更新で永続化される（UPDATE 1回）。`withTrashed()` ではなく `onlyTrashed()` を使い、生きている行を誤って数量0で上書きしない形にした。復活時は「削除済みだった在庫レコードを復活させました。数量は0にリセットしています。」を表示し、新規作成と区別する。
      - `app/Http/Requests/Inventory/StoreInventoryRequest.php`: `Rule::unique(...)` に `->whereNull('deleted_at')` を追加し、削除済みの組み合わせを重複扱いしないようにした。生きている行同士の重複はこことDB制約の両方で防ぐ。
      - `database/migrations/2026_09_13_050000_create_inventories_table.php`: **DBの複合ユニーク制約は変更していない**（指示どおり）。
      - `resources/views/inventories/form.blade.php`: 「過去に削除した組み合わせを指定した場合は在庫レコードを復活させる（数量は0にリセット、入出庫履歴はそのまま残る）」旨を注意文へ追記。
    - 確認結果: サンプルデータの在庫（P0004 × WH0001、ID=3）に入出庫履歴を1件付けて数量10にしたうえで削除し、実データで検証した。
      - 削除後: 通常検索0件 / `onlyTrashed()` 1件
      - バリデーション（削除済みのみ存在）: **通過**（重複扱いしない）
      - 復活後: **ID=3のまま**（新しい行を作っていない）、実在庫0.00、**入出庫履歴1件を保持**、在庫レコード総数7件で増加なし
      - 生きた重複での再検証: **却下**（重複判定は引き続き機能）
      - `php -l` で構文確認済み。検証用に追加した履歴は削除済み。
  - 次アクション: 完了

- 依頼No: RQ-5
  - 状態: 解消（再レビュー: 2026-09-20）
  - 対象: `app/Http/Requests/Company/StoreCompanyRequest.php:41`、`app/Http/Requests/Company/UpdateCompanyRequest.php:60`、`app/Http/Requests/Office/StoreOfficeRequest.php:42`、`app/Http/Requests/Office/UpdateOfficeRequest.php:43`、`app/Http/Requests/Warehouse/StoreWarehouseRequest.php:55`、`app/Http/Requests/Warehouse/UpdateWarehouseRequest.php:64`
  - 種別: 修正依頼
  - 問題: 会社・拠点・倉庫のフォームが送るのは `is_inactive`（`<x-checkbox-field name="is_inactive">`）だが、FormRequestのrulesには送られてこない `is_active` が書かれており、実際に送られる `is_inactive` は未検証。ルールとして死んでいるうえ、得意先（`StoreCustomerRequest.php:63`）・商品（`StoreProductRequest.php:61`）は `is_inactive` を検証しており不統一。`$request->boolean()` で読むため現時点で実害は出ないが、規約どおり「送られる項目を検証する」形になっていない。
  - 依頼: 会社・拠点・倉庫の6ファイルの `'is_active' => ['boolean']` を `'is_inactive' => ['boolean']` へ揃えてください。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: Blade側のフィールド名とFormRequestのキーが一致しないことを確認。
    - 再レビュー（2026-09-20）: 会社・拠点・倉庫の6ファイルが `'is_inactive' => ['boolean']` へ揃い、`app/Http/Requests/` 配下に画面から送られない `is_active` ルールは残っていないことを確認（`LoginRequest` の `is_active` は認証条件で別物）。得意先・商品と表記が統一された。`lang/ja/validation.php` に `is_inactive` の日本語名も登録済みで、エラーメッセージの日本語化規約も満たす。**解消**。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由: —
    - 対応内容: 会社・拠点・倉庫の6ファイルの `'is_active' => ['boolean']` を `'is_inactive' => ['boolean']` へ揃えた（2026-09-20）。あわせて「画面が送るのは『無効にする』チェックボックス（is_inactive）」というコメントを各所へ添え、同じ取り違えが再発しないようにした。得意先・商品は元から `is_inactive` を検証しており、これで5マスタすべてが同じ形になった。
    - 確認結果: `php -l` で構文確認済み。`lang/ja/validation.php` の `attributes` には `is_inactive`（「無効フラグ」）が登録済みで、バリデーションエラー時の項目名も日本語で表示される。なお修正前後とも保存値は `$request->boolean('is_inactive')` で読むため、画面動作に変化はない（ルールとして機能していなかった記述を実態へ合わせた修正）。
  - 次アクション: 完了

- 依頼No: RQ-6
  - 状態: 対応不要承認（ユーザー判断: 2026-09-20。コード変更なし／位置づけを仕様書へ明文化）
  - 対象: `database/seeders/DevSampleDataSeeder.php`
  - 種別: 修正要否確認
  - 問題: coding_plan のどのフェーズの `対象` にも無いファイルが追加されている。内容は開発・動作確認用のサンプルデータで `DatabaseSeeder` からは呼ばれないため実害は小さいが、spec S7「得意先・商品・価格・在庫はシーダーで作らない」、spec S5「`inventory_transactions` は002では読み取りのみで、レコードを作る処理は実装しない」と方針上ぶつかる記述になっている。
  - 依頼: 検証用として残す方針であれば、coding_plan（またはspecの非対象欄）へ「開発確認用シーダー。`DatabaseSeeder` からは呼ばず、本番初期データには含めない」旨を位置づけとして追記してください。不要であれば削除してください。あわせて確定後に仕様書へ反映してください。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `DatabaseSeeder::run()` の `$this->call()` に含まれていないことを確認。
    - 判断（2026-09-20）: ユーザー判断により**開発・動作確認専用ツールとして残す**（done D12）。spec S7の「シーダーで作らない」は `DatabaseSeeder` が投入する初期データを、spec S5の「レコードを作る処理は実装しない」は業務処理（画面・入出庫処理）を指すため、本シーダーはどちらの非対象にも抵触しないと整理した。実際にRQ-4の動作確認で本シーダーの `P0004 × WH0001`（数量0で削除できる状態）が使われており、有用性も確認済み。**コード変更なし**。
  - 実装側回答:
    - 対応要否: 対応不要（ユーザー判断）
    - 対応不要理由: 開発補助ツールであり、spec S5・S7の非対象記述が指す範囲に含まれない。詳細は `issues_done D12`。
    - 対応内容: コード変更なし。spec に「開発補助ツールの位置づけ」節を新設し、`DatabaseSeeder` から呼ばないこと・本番初期データに含めないこと・S5/S7との関係を明文化した。coding_plan の `実装方針` にも「開発補助ツール（フェーズ外）」として追記済み。
    - 確認結果: —
  - 次アクション: 完了

- 依頼No: RQ-7
  - 状態: 解消（再レビュー: 2026-09-20）
  - 対象: `app/Http/Controllers/CustomerController.php:90`、`app/Http/Controllers/ProductController.php:96`、`app/Http/Controllers/PriceController.php:49-54`、`resources/views/prices/show.blade.php:36,55`
  - 種別: 修正要否確認
  - 問題: 得意先・商品の削除時に、それを参照する価格レコードの有無を確認していない。拠点（ユーザー・倉庫）・倉庫（在庫）には削除制限を実装しているのに対し、002内のマスタ間参照であるここだけ制限が無い。結果として、(a) 商品を削除すると価格一覧が `Product::whereHas('prices')` 起点のためその価格が一覧から消え、画面から辿れなくなる、(b) 得意先を削除すると `$price->customer` がnullになり、価格詳細・一覧で `priority` 10の個別価格が「全得意先共通」と表示され実態と食い違う。伝票からの参照制限（issues Q1、003以降）とは別の論点。
  - 依頼: **【2026-09-20 方針確定】** ユーザー判断により **「配下の価格も併せてソフトデリートする（カスケード削除）」（done D13）** を採用します。削除拒否案・表示のみ修正案は採りません。
    - `Customer` に `prices()` リレーション（`hasMany(Price::class)`）を追加し、`CustomerController::destroy()` の既存トランザクション内で、納品先と同じく `foreach` で1件ずつ `delete()` を呼んでください。`customer_id` が NULL の全得意先共通価格は `hasMany` に含まれないため自然に対象外になります。
    - `ProductController::destroy()` を `DB::transaction` で囲み、`Product::prices()`（定義済み）を同様に `foreach` で1件ずつ削除してください。こちらは**全得意先共通価格も対象**になります（`product_id` が入っているため）。
    - **一括削除（`->prices()->delete()`）は使わないこと。** `Price` は `HasHistoryLog` を使っており、一括削除ではモデルイベントが発火せず `h_prices` へ削除記録（`action = 3`）が残りません。
    - spec S2・S3、coding_planフェーズ2・3・4へ反映済みです。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `CustomerController::destroy` / `ProductController::destroy` に参照チェックが無いことと、価格側の表示ロジックがリレーションの有無で分岐していることを確認（実機未確認）。
    - 判断（2026-09-20）: ユーザー判断により**カスケード削除を採用**（done D13）。DB設計上 `price_id` 列を持つテーブルが1つも存在せず、伝票は単価を数値としてコピー保持するため、**価格レコードは誰からも参照されない**ことを確認。参照元がある拠点・倉庫とは性質が異なるため「削除を拒否」ではなく「一緒に消す」が適切と判断した。`CustomerController::destroy()` が既に納品先をカスケード削除しており、同じパターンの踏襲になる。
    - 再レビュー（2026-09-20）: `CustomerController::destroy()` は既存トランザクション内で、納品先に続けて `foreach ($customer->prices as $price) { $price->delete(); }` を実行している。`Customer::prices()` は `hasMany(Price::class)` のため `customer_id` が NULL の全得意先共通価格は関連に含まれず、仕様どおり残る。`ProductController::destroy()` は新たに `DB::transaction` で囲まれ、`Product::prices()` 経由で個別価格・全得意先共通価格の両方を削除する。**いずれも一括削除ではなく1件ずつ `delete()` を呼んでおり**、`h_prices` への削除記録（`action = 3`）が残る形になっている。`Customer::prices()` の追加も確認。**解消**。
  - 実装側回答:
    - 対応要否: 対応する（ユーザー判断）
    - 対応不要理由: —
    - 対応内容: done D13 のカスケード削除方式で実装した（2026-09-20）。
      - `app/Models/Customer.php`: `prices()`（`hasMany(Price::class)`）を追加。`customer_id` がNULLの全得意先共通価格はこの関連に含まれないため、得意先を消しても共通価格は残る。
      - `app/Http/Controllers/CustomerController.php` の `destroy()`: 既存のトランザクション内で、納品先の削除に続けて `foreach ($customer->prices as $price) { $price->delete(); }` を実行する。
      - `app/Http/Controllers/ProductController.php` の `destroy()`: `DB::transaction` で囲み、`foreach ($product->prices as $price) { $price->delete(); }` を実行してから商品を削除する。こちらは全得意先共通価格（`customer_id` がNULL）も `product_id` 経由で対象になる。`use Illuminate\Support\Facades\DB;` を追加。
      - **一括削除（`->prices()->delete()`）は使っていない**。`Price` は `HasHistoryLog` を使っており、一括削除ではモデルイベントが発火せず `h_prices` に削除記録（`action = 3`）が残らないため、指示どおり1件ずつ `delete()` を呼んでいる。
      - 削除確認ダイアログの文言も実態へ合わせた。得意先「登録されている納品先と、この得意先向けの価格も併せて削除されます」、商品「この商品に設定された価格（全得意先共通を含む）も併せて削除されます」。
    - 確認結果: サンプルデータで実データ検証した。
      - 商品（P0006 事務机、在庫0件・価格1件）を削除 → 価格0件、**`h_prices` に削除記録（action=3）が1件**残ることを確認。
      - 得意先（C0001、納品先2件・個別価格5件）を削除 → 納品先0件・個別価格0件、**全得意先共通価格は8件のまま維持**されることを確認（`hasMany` に含まれないため意図どおり）。
      - 検証後は `migrate:fresh --seed` ＋ `DevSampleDataSeeder` でサンプルデータを復元済み。`php -l` で構文確認済み。
  - 次アクション: 完了

- 依頼No: RQ-8
  - 状態: 解消（再レビュー: 2026-09-20）
  - 対象: `app/Http/Controllers/ProductController.php:96-106`、`app/Models/Product.php`
  - 種別: 修正依頼
  - 問題: `ProductController::destroy()` のコメントは「在庫レコードからの参照制限はフェーズ5で追加する」としているが、フェーズ5でも実装されなかった。フェーズ5で倉庫側の制限（`WarehouseController::destroy()`）は実装済みで、商品側だけ抜けている。結果として、在庫レコードがある商品を削除でき、在庫一覧に**商品名が空欄の行**が残る（Bladeが `$inventory->product?->code` と null 安全に書かれているためエラーにはならないが、何の在庫か分からない行になる）。さらに `WarehouseController::destroy()` はその在庫レコードを数え続けるため、倉庫も削除できない状態が残る。
  - 依頼: `Product` に `inventories()` リレーション（`hasMany(Inventory::class)`）を追加し、`ProductController::destroy()` で在庫レコードの件数を数えて0件でなければリダイレクト＋`with('error', ...)` で拒否してください。`WarehouseController::destroy()` と同じ文面・同じ返し方に揃えてください。**在庫はカスケード削除しないこと**（数量という実体を持ち、勝手に消すと帳簿上の在庫が失われる。在庫レコードの削除は数量が0のときのみという S5 の制限を迂回することにもなる）。**判定順序は「在庫チェック（拒否）→ RQ-7の価格カスケード削除」**とし、拒否された場合は価格も削除しないでください。issues_done D14 / spec S3・S5 / coding_planフェーズ3・5へ反映済みです。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `ProductController::destroy()` に在庫の参照チェックが無いこと、`Product` モデルに `inventories()` リレーションが定義されていないこと（`company()` と `prices()` のみ）をコード上で確認。
    - 判断（2026-09-20）: RQ-7（価格のカスケード削除）の検討中に隣接論点として確認され、ユーザー判断により**RQ-7の実装に含める**こととした。価格はカスケード削除、在庫は削除拒否と扱いを分ける。
    - 再レビュー（2026-09-20）: `ProductController::destroy()` の先頭（`Gate::authorize()` の直後、トランザクションの外）で `$product->inventories()->count()` を判定し、0件でなければリダイレクト＋`with('error', ...)` で拒否する実装を確認。エラー文面・返し方とも `WarehouseController::destroy()` と揃っている。`Product::inventories()`（`hasMany(Inventory::class)`）も追加済み。**判定が価格カスケード削除より前**にあり、拒否された場合に価格が消えないことをコード上で確認した。**解消**。
  - 実装側回答:
    - 対応要否: 対応する（ユーザー判断）
    - 対応不要理由: —
    - 対応内容: done D14 のとおり、在庫レコードから参照されている商品の削除を拒否する実装を追加した（2026-09-20）。
      - `app/Models/Product.php`: `inventories()`（`hasMany(Inventory::class)`）を追加。
      - `app/Http/Controllers/ProductController.php` の `destroy()`: 在庫レコードの件数を数え、0件でなければ `redirect()->route('products.show', $product)->with('error', ...)` で拒否する。文面・返し方は `WarehouseController::destroy()` と同じ形に揃えた（「この商品には在庫レコードが{件数}件あるため削除できません。先に在庫レコードを削除してください。」）。
      - **判定順序は指示どおり「在庫チェック（拒否）→ RQ-7の価格カスケード削除」**。在庫があって拒否された場合は `DB::transaction` に入る前にreturnするため、価格は削除されない。
      - **在庫はカスケード削除していない**。数量という実体を持ち、勝手に消すと帳簿上の在庫が失われるうえ、「在庫レコードの削除は数量が0のときのみ」というS5の制限を迂回することになるため。
      - 「在庫レコードからの参照制限はフェーズ5で追加する」という古いコメントは削除した。
    - 確認結果: サンプルデータのP0001（ボールペン（黒））が在庫レコード2件（WH0001 / WH0002）を持つことを確認し、拒否条件（`inventories()->count() > 0`）が成立することを検証した。在庫0件のP0006は削除でき、価格のみカスケードされることもRQ-7の検証で併せて確認済み。`php -l` で構文確認済み。
  - 次アクション: 完了

## コーディング規約チェック
- エラーメッセージの日本語化（`.claude/coding-standards.md`）: 問題なし。`lang/ja/validation.php` の `attributes` に002で追加した全フィールド（`code` / `is_inactive` / `office_id` / `credit_limit` / `closing_day` / `rounding_method` / `customer_id` / `product_id` / `warehouse_id` / `unit_price` / `valid_from` / `valid_to` 等）が登録済み。各FormRequestの `attributes()` でリソース別の名称（会社コード・拠点名等）へ上書きしている。コントローラーが返す `with('error', ...)` もすべて日本語。英語のデフォルトメッセージが露出する経路は見当たらない。
- 適用範囲（認証画面は対象外）: 対象外。002で認証画面の変更なし。
- ボタンの色: 問題なし。検索・自動採番=青(#2563eb)、新規追加=オレンジ(#ea580c)、編集遷移=緑、詳細/キャンセル=グレー(#565d6b)、保存=赤(#b91c1c)、削除=黒で一覧どおり。
- ポインターカーソル: 問題なし。`resources/views/partials/form-controls-style.blade.php` を `app-layout` から `@include` しており、個別の上書き・除外なし。
- コントロールの高さ: 問題なし。入力・ボタンは `h-9`(36px)、バッジは `x-badge` の `h-7`(28px) に統一。
- タイポグラフィスケール: 問題なし。h1は全画面 `text-[22px] font-bold`、セクション見出し15px/700、ラベル13px/600、補足12pxで一覧どおり。
- 必須項目の表示: 問題なし。必須ラベル末尾に `<span class="text-[#b91c1c]">*</span>`、検索条件には付けていない。
- ラジオ/チェックボックスの横並び: 問題なし。`flex flex-wrap gap-4` で横並び。
- ラジオ/チェックボックスのフルカスタム: 問題なし。`form-controls-style.blade.php` に `appearance:none` ＋SVG／`::after` で定義済み、`<label>` 包み込みも `x-checkbox-field` で担保。なお `.claude/design-standards.md` は定義場所を `app-layout.blade.php` の `<style>` と記載しているが、実体は `partials/form-controls-style.blade.php` に移っている（規約側の記述が実装より古い。フェーズ6で整合させる余地あり）。
- ページ全体の左寄せ／余白: 問題なし。全画面 `pt-8 pr-6 pb-16 pl-10`、`mx-auto` なし。
- 画面種別ごとのmax-width: 問題なし。一覧 `max-w-[1080px]`、詳細・フォーム `max-w-[860px]`。
- 罫線の色: 問題なし。`#c0c4cc` を使用。
- ヘッダー＋左サイドメニュー: 問題なし。業務メニューはヘッダーに無く、`app/Support/SideMenu.php` へ集約。マスタ管理グループに002の6項目を登録し、`PermissionCode` による出し分けと `<details>` の開閉状態保存を実装済み。Bladeへの直書きなし。

## セキュリティチェック
- 認可境界: RQ-2を指摘。それ以外は問題なし。会社マスタは `CompanyController` 内の `authorizeView()` / `canEdit()` と `UpdateCompanyRequest::authorize()` がGET経路・POST経路で同じ判定（自社=`company.manage`、他社=`company.manage_all`）になっており、経路間の不一致なし。`index` / `create` / `store` / `destroy` は `company.manage_all` 必須で、自社の削除も拒否。他マスタは `BelongsToCompany` のグローバルスコープがルートモデルバインディングにも効くため、他社IDの直接指定は404。納品先は `scopeBindings()` ＋親経由取得、入出庫履歴は `Inventory::transactions()` 経由に限定。`CodeNumberingController` はホワイトリスト方式で、リクエスト文字列からクラスを組み立てておらず、各リソースの作成権限を要求。ロール直接比較は `app/` 配下に存在しない。
- SQLインジェクション: 問題なし。生SQLは `InventoryController.php:41,43` の `whereRaw('actual_quantity - allocated_quantity > 0')` 等のみで、外部入力を一切文字列結合していない（分岐は `$request->query('stock')` の固定値比較）。`DB::raw` / `selectRaw` の使用なし。`like` 検索はすべてバインディング。
- Mass Assignment: 問題なし。全モデルで `company_id` / `customer_id` / `product_id` / `priority` / 各フラグを `$fillable` から除外し、コントローラーは `fill()` を使わず1項目ずつ明示代入。`Inventory` / `InventoryTransaction` は `$fillable = []`。
- XSS: 問題なし。`resources/views/` 全体に `{!! !!}` は0件。
- CSRF: 問題なし。`bootstrap/app.php` にCSRF除外の設定はなく、状態変更を伴うフォームはすべて `@csrf` 付き。採番エンドポイントはGETで副作用なし。
- ファイルアップロード: 対象外。002にアップロード機能なし。
- 機密情報露出: 問題なし。002で追加したモデルに機密値の列はなく、`historySnapshot()` にもパスワード等は含まれない。ログ・エラーメッセージへの機密値出力なし。

## 一般コードチェック
- `app/Http/Controllers/InventoryController.php:99`: 入出庫履歴の表示が `limit(50)` で無言に打ち切られる。002ではレコードが発生しないため実害はないが、004以降で件数が増えた際に「全件見えていない」ことが画面から分からない。ページネーションか「最新50件」の明示を検討してください。
- `app/Http/Controllers/CustomerDeliveryAddressController.php:86`: 納品先の削除だけ `customer.delete` を要求し、作成・更新は `customer.update`。得意先本体を消せない権限では納品先も消せない設計だが、意図どおりか確認してください（specは「得意先の権限で判定する」までしか定めていない）。
- `database/seeders/OrganizationSeeder.php`: coding_plan フェーズ1は `CompanySeeder.php` を新規作成対象としているが、実装は会社をDatabaseSeeder内のrawインサート、拠点・倉庫を `OrganizationSeeder` が担当する構成。会社と初期管理者の相互依存を解く判断として妥当だが、ファイル名・分担がcoding_planと異なるためフェーズ6で書き戻してください。

## 確認範囲
- フェーズ6（仕様書同期）: 対象外。他フェーズの確定後に実施予定のため
- フェーズ指定が無かったため、coding_planのフェーズ1〜5全体を対象とした。コード側は現在の作業ツリー差分（`git status` の変更・未追跡ファイル）のうち002に関係するもの（`app/Enums/` / `app/Models/` / `app/Http/` / `app/Support/SideMenu.php` / `routes/web.php` / `database/migrations/2026_09_13_*` / `database/seeders/` / `database/factories/UserFactory.php` / `resources/views/` の002分 / `lang/ja/validation.php` / `config/tax.php`）を確認した。
- 001由来の差分（`resources/views/auth/` / `routes/auth.php` / `app/Http/Middleware/EnsureUserIsActive.php` 等）と、`docs/` 配下のHTML・`.work/roadmap.html` の差分は002のspec / coding_planの照合対象外として扱った。
- 実機（ブラウザ・DB）での確認は行っていない。RQ-4・RQ-7はコード上の判断で、実機確認は未実施。
