## 参照spec
- specファイル: `docs/spec/002_master_data/changes/001_20260913/001_2_spec_002_master_data.md`
- 正本（変更設計書）: `docs/spec/002_master_data/design.html`
- 関連issues: `001_3_issues_002_master_data_active.md`（Q1のみ・実装を妨げない） / `001_3_issues_002_master_data_done.md`（D1〜D9・I1）
- 関連review_result: `001_5_review_result_002_master_data.md`（フェーズ1〜5の初回レビュー。RQ-1〜RQ-7）

## 更新履歴
- 2026-09-19: issues done D9（全社共通ロールを3件→6件へ拡張）の確定を受けて、**フェーズ1の `RoleSeeder` に関する記述を更新**（対象・変更・注意点・完了条件・確認観点）。これによりレビュー指摘 **RQ-1 の修正範囲が広がる**（当初は「営業担当・営業マネージャーの2ロールへ権限を割り当てる」だったが、「経理担当・倉庫担当・部長の3ロールを新規作成し、6ロール分の権限を割り当てる」に変わる）。RQ-1 の対応時は本フェーズの更新後の記述に従うこと。フェーズ2〜6は変更なし。

## 実装方針
- 今回の実装方針: 003以降の伝票が参照するマスタ9テーブルを新規に作る。モデル・コントローラー・FormRequest・Blade・マイグレーション・シーダーの書き方は001が確立したパターンをそのまま踏襲し、002で新たに決めるのは「マスタ固有の入力項目・削除制限・スコープの担保方法」に限る。複数マスタで繰り返し現れる処理（コード自動採番・削除制限・選択肢の絞り込み）は、2つ目のマスタを作る時点で共通化する。
- 開発補助ツール（フェーズ外）: `database/seeders/DevSampleDataSeeder.php` は**開発・動作確認専用**のサンプルデータ投入シーダーで、特定のフェーズの成果物ではない（done D12 / RQ-6）。**`DatabaseSeeder` からは呼ばず**、`php artisan db:seed --class=DevSampleDataSeeder` で明示実行する。本番の初期データには含めない。実データでは滅多に現れない状態（引当で有効在庫0、引当が実在庫を超えてマイナス、数量0で削除可能な在庫）を含み、画面の表示確認に使う。spec S7「シーダーで作らない」は `DatabaseSeeder` の初期データを、spec S5「レコードを作る処理は実装しない」は業務処理を指すため、本シーダーはどちらの非対象にも抵触しない。
- フェーズ分割方針: マスタ間の依存関係（会社 → 拠点 → 倉庫 → 商品・得意先 → 価格・在庫）がそのまま実装順になるため、依存の浅いものから1マスタずつ積み上げる。フェーズ1に001から持ち越された宿題（FK制約・拠点選択・シーダー仮値）を含めるのは、companies / offices を作った直後でないと解消できないため。最後にspecの正本であるdesign.htmlとDB設計書へ実装確定内容を反映する仕様書同期フェーズを置く。

## フェーズ1
- 重要フェーズ: 後続の全フェーズが会社データに依存するうえ、外部キー制約の追加・認可境界の新パターン（会社マスタのスコープ切り替え）・採番の共通基盤という、後からの手戻りコストが大きい要素が集中するため。
- 対象:
  - `database/migrations/`（`companies` / `h_companies` / `offices` / `h_offices` / `warehouses` / `h_warehouses` の新規作成、`users.company_id`・`users.office_id`・`roles.company_id` への外部キー制約追加）
  - `app/Models/Company.php` / `Office.php` / `Warehouse.php`（新規）
  - `app/Models/Concerns/HasMasterCode.php`（新規・コード自動採番の共通トレイト）
  - `app/Enums/PermissionCode.php`（`company.*` / `office.*` / `warehouse.*` の追加、`resourceGroups()` の構造拡張）
  - `app/Http/Controllers/CompanyController.php` / `OfficeController.php` / `WarehouseController.php` / `CodeNumberingController.php`（新規）
  - `app/Http/Requests/Company/` / `Office/` / `Warehouse/` 配下のFormRequest（新規）
  - `resources/views/companies/` / `offices/` / `warehouses/` 配下の `index` / `form` / `show`（新規）
  - `resources/views/components/app-layout.blade.php`（ヘッダーナビへのリンク追加）
  - `routes/web.php`（リソースルートと採番エンドポイントの追加）
  - `database/seeders/CompanySeeder.php`（新規）、`database/seeders/DatabaseSeeder.php`（投入順の組み替え）、`database/seeders/RoleSeeder.php`（**初期ロール3件の追加（経理担当・倉庫担当・部長）＋6ロールへの権限割り当て**。issues done D9）、`database/factories/UserFactory.php`（仮値の解消）
  - `app/Http/Controllers/UserController.php`（`office_id` の null 固定を解消）、`app/Http/Requests/User/` 配下（`office_id` の検証追加）、`resources/views/users/form.blade.php`（所属拠点セレクトの追加）
  - `lang/ja/validation.php`（新規フィールドの日本語名）
- 変更:
  - 3テーブルと対応する履歴テーブルを作成する。全カラムに `->comment()` で日本語名を付け、`timestamps()` + `softDeletes()` を付与し、`company_id` にindexを張る。履歴テーブルは固定5列（`id` / `{対象}_id` / `action` / `changed_by` / `changed_at`）＋本体と型・桁が一致するNULL可のスナップショット列で構成する。
  - `offices` / `warehouses` に会社IDとコードの複合ユニーク制約、`companies` にコード単独のユニーク制約を張る。ソフトデリート済みの行も含めて効かせ、削除済みコードの再利用を禁止する。
  - `users` / `roles` への外部キー制約は**追加マイグレーションで付与**し、既存のマイグレーションファイルは書き換えない。
  - モデルは `BelongsToCompany` / `HasHistoryLog` / `SoftDeletes` を適用する（`Company` は `company_id` を持たないため `BelongsToCompany` は適用しない）。`historyTable()` / `historyForeignKey()` / `historySnapshot()` を実装する。`company_id` は fillable に含めない。
  - `HasMasterCode` トレイトに「接頭辞＋連番（ゼロ埋め4桁）の次番候補を返す」処理を実装し、各モデルが接頭辞（会社=`CO` / 拠点=`OF` / 倉庫=`WH` / 得意先=`C` / 商品=`P`）だけを定義する形にする。`CodeNumberingController` は対象リソースを受け取って候補コードを返す単一のエンドポイントとし、マスタごとにコピーしない。
  - `PermissionCode` に `company.view` / `company.manage` / `company.manage_all` / `office.*` / `warehouse.*` を追加する。`case` 追加・`description()` のmatch追加・`resourceGroups()` 追加の3箇所を同時に更新する。
  - `resourceGroups()` を「参照／編集／**全社管理**」の3区分を表現できる構造へ拡張する。`resources/views/roles/form.blade.php:58` と `show.blade.php:48` は配列をループしているため、構造拡張により画面の個別修正は不要にする。
  - 会社マスタのコントローラーで、`company.manage_all` を持たないユーザーには自社IDへの絞り込みを強制し、持つ場合のみ全会社を対象にする。この切り替えを会社マスタのコントローラー内に閉じる。
  - 拠点・倉庫はGET系で `Gate::authorize()`、`store`/`update` はFormRequestの `authorize()` で認可する（001のパターン）。保存時は1項目ずつ明示代入し、`company_id` は `Auth::user()->company_id` を代入する。
  - 削除制限を実装する。拠点はユーザー（`users.office_id`）または倉庫が存在する場合、倉庫は在庫レコードが存在する場合に拒否する（在庫テーブルはフェーズ5で作るため、倉庫側の判定はフェーズ5で有効化する）。倉庫の無効化は残存在庫がある場合に拒否する（同上）。拒否は例外ではなくリダイレクト＋`with('error', ...)` で返す。
  - シーダーを「会社 → 権限 → ロール → 管理者ユーザー」の順に組み替える。`CompanySeeder` が自社1件と拠点1件・倉庫1件を冪等に投入し（「検索→無ければ新規→明示代入→保存」方式）、`DatabaseSeeder` と `UserFactory` の `company_id = 1` 仮値を実データへ整合させる。
  - ユーザー管理画面に所属拠点のセレクトボックス（自社の有効な拠点のみ・未選択可）を追加し、`UserController.php:65` の `office_id = null` 固定を解消する。**所属会社は選択式にしない**（ログインユーザーの会社を自動設定するまま）。
  - `RoleSeeder` の全社共通ロールを3件から**6件**へ拡張し、各ロールへ002時点の権限を割り当てる（spec S6 / issues done D9）。拠点・倉庫・会社の管理はシステム管理者のみに与える。

    | ロール | 002時点で割り当てる権限 |
    |---|---|
    | システム管理者 | 全権限（`company.manage_all` を含む） |
    | 営業担当 | 得意先の参照・作成・更新、商品／価格／在庫の参照 |
    | 営業マネージャー | 営業担当に加えて得意先の削除、価格の作成・更新 |
    | 経理担当（新規） | `customer.view` / `price.view`（請求・入金は005のため002時点では参照のみ） |
    | 倉庫担当（新規） | `inventory.view` / `inventory.create` / `inventory.delete`、`product.view`、`warehouse.view`（数量の増減は004のため在庫レコード管理まで） |
    | 部長（新規） | **なし**（承認段階専用ロール。承認権限は007で `approval_authorities` とともに付与する） |
- 依存: なし（002の最初のフェーズ。001の実装済み基盤に乗る）
- 注意点:
  - **適用手順**: このフェーズのマイグレーションを適用する際は `php artisan migrate:fresh --seed` で開発DBを作り直す（I1で確定）。開発DBには `company_id = 1` のユーザーが1件存在し、`migrate` のみを実行するとFK制約追加が参照先不在で失敗する。MySQLはDDLがトランザクションに入らないため、失敗すると途中まで適用済みの中途半端な状態で停止する。
  - `users.office_id` と `roles.company_id` は全件NULLのため、NULLはFK制約のチェック対象外として問題なく制約を張れる。
  - `companies` は `company_id` 列を持たないため `BelongsToCompany` を適用できない。**この例外を他のマスタへ波及させない**。`withoutGlobalScope('company')` 相当の全社アクセスが発生するのは会社マスタのコントローラーのみ。
  - `resourceGroups()` の第3区分を用意せずに `company.manage_all` を「編集」区分へ入れると、自社編集を許すだけで全社権限まで付与される。認可事故に直結するため構造拡張を先に済ませる。
  - 履歴テーブルのスナップショット列は本体と型・桁を厳密に一致させる。不一致は本体INSERT直後の履歴INSERTでMySQL strictモードのエラー1406になる。
  - 倉庫の削除制限・無効化制限のうち在庫を参照する判定は、`inventories` テーブルが存在するフェーズ5で有効化する。フェーズ1では拠点の削除制限（ユーザー・倉庫）のみ実装する。
  - **「部長」ロールは002時点で権限0件になるが、これは仕様どおりの状態**（承認段階専用ロールで、承認権限は007で付与する）。権限0件のロールは全画面403になるため実装漏れと見分けがつかない。`RoleSeeder` のコメントに「承認権限は007で付与する」旨を必ず明記する。
  - **ロール名と権限コードの対応は1箇所の配列で持つ**。営業マネージャーは営業担当＋αであり、007で部長へ権限が増える見込みもあるため、ロールごとにベタ書きすると更新漏れが起きる（CLAUDE.mdの重複コード防止方針）。共通の配列を定義し、差分だけ足す形にする。
  - `RolePermission::grant()` は `firstOrCreate` のため、再実行しても重複しない。冪等性は既存の仕組みで担保済みで、シーダー側で重複チェックを書き足す必要はない。
  - 001の `RoleSeeder` 冒頭コメント「具体的な権限割り当ては002以降の機能確定後に追加していく想定」は、**今回がその002にあたる**ため実態に合わせて更新する。
  - 全社共通ロールは画面から削除できない（`RoleController` が拒否する）。今回追加する3ロールは003以降で確実に使うことが確定しているものに限っており、**これ以上は増やさない**（それ以外は各社が自社ロールとして作る。spec S6）。
- 完了条件: 会社（自社の参照・編集、全社権限があれば全会社のCRUD）・拠点・倉庫の一覧／検索／新規作成／詳細／編集／削除が一連の画面操作で完結する。シーダー実行で自社1件・拠点1件・倉庫1件と初期管理者、および**全社共通ロール6件（うち5件は権限割り当て済み、部長は権限なし）**が投入され、初期管理者でログインして3マスタを操作できる。ユーザー編集画面から所属拠点を設定できる。
- 確認観点:
  - `company.manage_all` を持たないユーザーで会社マスタの一覧URLへ直接アクセスした際に、他社のデータが見えないこと（403または自社1件のみ）。
  - 拠点にユーザーまたは倉庫が紐づいている状態で削除を試みた際に、エラーメッセージで拒否されること。
  - 「自動採番」ボタンで候補コードが入り、手で書き換えても保存できること。既存コードと重複した場合にバリデーションエラーになること。
  - `h_companies` / `h_offices` / `h_warehouses` に作成・更新・削除の3件（action = 1, 2, 3）が記録されること。
  - ロール編集画面で「全社管理」が参照・編集とは独立したチェックボックスとして表示されること。
  - シーダー実行後、ロール一覧に全社共通ロールが**6件**表示され、各ロールの詳細画面で割り当て権限が上表のとおりになっていること（部長のみ権限0件）。
  - **営業担当**のロールだけを持つユーザーでログインし、サイドメニューに得意先／商品／価格／在庫が表示され、拠点・倉庫・会社マスタが表示されないこと。得意先の新規作成・編集ができ、削除ボタンから削除しようとすると403になること。
  - **倉庫担当**のロールだけを持つユーザーでログインし、在庫レコードの作成・削除ができ、商品・倉庫は参照のみ（新規追加ボタンが出ない）であること。
  - **部長**のロールだけを持つユーザーでログインした場合、サイドメニューが空になり各画面が403になること（仕様どおりの状態であることを確認する。実装漏れではない）。
  - シーダーを2回実行しても、`role_permissions` の行が重複せず `h_role_permissions` にも余分な付与履歴が増えないこと。

## フェーズ2
- 対象:
  - `database/migrations/`（`customers` / `h_customers` / `customer_delivery_addresses` / `h_customer_delivery_addresses` の新規作成）
  - `app/Models/Customer.php` / `CustomerDeliveryAddress.php`（新規）
  - `app/Enums/ClosingDay.php` / `RoundingMethod.php`（新規）、`app/Enums/PermissionCode.php`（`customer.*` の追加）
  - `app/Http/Controllers/CustomerController.php` / `CustomerDeliveryAddressController.php`（新規）
  - `app/Http/Requests/Customer/` 配下のFormRequest（新規）
  - `resources/views/customers/` 配下の `index` / `form` / `show`、納品先のフォーム（新規）
  - `routes/web.php`（得意先のリソースルートと、納品先のネストしたリソースルート）
- 変更:
  - `customers` を作成する。`rounding_method`（TINYINT UNSIGNED、`1:四捨五入 2:切り捨て 3:切り上げ`、既定値1）は**テーブル作成時に最初から含める**（既存テーブルへの列追加ではない）。`h_customers` にも同じ列を含める。会社IDとコードの複合ユニーク制約を張る。
  - `closing_day` は1〜28と99（月末）のみを許容する。画面はセレクトボックスで「1日〜28日／月末」を出し、値とラベルの変換は `ClosingDay` に集約する。29〜31は選択肢に含めない。`ClosingDay` は**バックエナムではなく `final class` ＋定数＋staticメソッド**で実装する（done D10。1〜28は名前を付ける意味の無い日付の値で、caseを29個並べる形が適さないため）。**この例外を他の数値コード列へ広げない**。
  - `customer_delivery_addresses` を得意先配下のネストしたリソース（`customers/{customer}/delivery-addresses`）として実装する。`company_id` 列を持たないため、**必ず親の得意先を経由して取得**し、スコープ付きルートモデルバインディング（`scopeBindings()`）で他社の得意先配下のIDを指定された場合に404になるようにする。
  - 既定納品先フラグは同一得意先内で常に1件になるよう、新たに既定へ指定したら他を自動的に外す処理を業務ロジックで実装する（DB制約では担保しない）。
  - 得意先の削除時に、配下の納品先も併せてソフトデリートする。
  - **得意先の削除時に、その得意先を指す価格レコードも併せてソフトデリートする**（done D13 / RQ-7）。`Customer` に `prices()` リレーション（`hasMany(Price::class)`）を追加し、`destroy()` の既存トランザクション内で納品先と同じく `foreach` で1件ずつ `delete()` を呼ぶ。**一括削除（`$customer->prices()->delete()`）は使わない**（`Price` は `HasHistoryLog` を使っており、一括削除ではモデルイベントが発火せず `h_prices` へ削除記録が残らないため）。`customer_id` が NULL の全得意先共通価格は `hasMany` に含まれないため自然に対象外になる。フェーズ4で `prices` を作った後に有効化する。
  - 納品先の操作は得意先の権限（`customer.*`）で判定する。納品先専用の権限コードは作らない。
  - 得意先詳細画面の下部に納品先一覧（納品先名・住所・既定バッジ）を表示し、そこから追加・編集・削除へ遷移させる。
  - フェーズ1で作った `HasMasterCode` を `Customer` に適用する（接頭辞 `C`）。採番エンドポイントは既存のものを使い、得意先用に新設しない。
- 依存: フェーズ1（`companies` の存在、`HasMasterCode`、`resourceGroups()` の構造、採番エンドポイント）
- 注意点:
  - `customer_delivery_addresses` は `is_active` 列を持たない（D6で確定）。有効/無効の切り替えUIを作らない。
  - 納品先を親経由で取得しないコードを書くと、他社の納品先が操作できてしまう。`CustomerDeliveryAddressController` の全アクションで親の得意先を必ず経由する。
  - 与信限度額は列として保持するのみ。与信チェック（限度額と売掛金残高の比較）は003以降の担当で、002では実装しない。
  - 伝票から参照されている得意先の削除・コード変更の制限は003以降で追加する（active issue Q1）。002ではコード変更時に注意文を表示するに留める。
- 完了条件: 得意先の一覧／検索／新規作成／詳細／編集／削除と、得意先配下の納品先の追加／編集／削除が一連の画面操作で完結する。締め日で「月末」を選んで保存し、再表示しても「月末」として表示される。
- 確認観点:
  - 他社の得意先IDを含むURL（`customers/{他社のID}/delivery-addresses`）へ直接アクセスした際に404になること。
  - 既定納品先を別の納品先へ切り替えた際、元の既定が自動的に外れて既定が1件に保たれること。
  - 得意先を削除した際に配下の納品先も削除済みになること。

## フェーズ3
- 対象:
  - `database/migrations/`（`products` / `h_products` の新規作成）
  - `app/Models/Product.php`（新規）、`app/Enums/TaxCategory.php`（新規）、`app/Enums/PermissionCode.php`（`product.*` の追加）
  - `app/Http/Controllers/ProductController.php`、`app/Http/Requests/Product/` 配下（新規）
  - `resources/views/products/` 配下の `index` / `form` / `show`（新規）
  - `routes/web.php`
- 変更:
  - `products` と `h_products` を作成し、会社IDとコードの複合ユニーク制約を張る。
  - `tax_category`（`1:標準10% / 2:軽減8%`）の値とラベルの変換を `TaxCategory` バックエナムに集約する。画面表示は「標準税率(10%)／軽減税率(8%)」。税率の数値そのものはenumに持たせず、税率改定に備えて別の設定値として参照する形にする。
  - 商品カテゴリはカテゴリマスタを作らず自由入力のままとし、既存の登録値を入力補完の候補として提示する（自社の `products.category` の重複を除いた一覧）。
  - 検索は商品コード・商品名（あいまい検索）・商品カテゴリ・税区分・有効/無効で行う。
  - 標準単価は基準値であり実際の販売単価は価格マスタが優先する旨を、フォームの補足文言として表示する。
  - `HasMasterCode` を適用する（接頭辞 `P`）。
- 依存: フェーズ1（`companies`、`HasMasterCode`、採番エンドポイント）
- 注意点:
  - 販売終了は物理削除ではなく `is_active` を false にすることで表現する。削除（`deleted_at`）とは役割が異なるため両方を残す。
  - **在庫レコードが存在する商品は削除を拒否する**（done D14 / RQ-8）。`Product` に `inventories()` リレーション（`hasMany(Inventory::class)`）を追加し、`ProductController::destroy()` で件数を数えて0件でなければリダイレクト＋`with('error', ...)` で拒否する（`WarehouseController::destroy()` と同じ形）。在庫は数量の実体を持つため**カスケード削除は不可**。`inventories` テーブルが存在するフェーズ5で有効化する。
  - **商品の削除時に、その商品を指す価格レコードも併せてソフトデリートする**（done D13 / RQ-7）。**上記の在庫チェックを先に行い、拒否された場合は価格も削除しない**（判定順序: 在庫チェック → 価格カスケード）。`Product::prices()` は定義済みのため追加不要。`ProductController::destroy()` を `DB::transaction` で囲み、`foreach` で1件ずつ `delete()` を呼ぶ（一括削除は履歴が残らないため不可）。得意先削除と異なり、**全得意先共通価格（`customer_id` が NULL）も対象**になる（`product_id` は入っているため `hasMany` に含まれる。その商品が無くなる以上、共通価格を残す意味がないのでこれが正しい）。フェーズ4で `prices` を作った後に有効化する。
  - 「メーカー」列はDB設計書に存在しないため追加しない（商品カテゴリで代替する。coverage_check.mdに記録済み）。
  - 伝票から参照されている商品の削除・コード変更の制限は003以降（active issue Q1）。
- 完了条件: 商品の一覧／検索／新規作成／詳細／編集／削除が一連の画面操作で完結し、税区分が「標準税率(10%)／軽減税率(8%)」として表示・保存される。

## フェーズ4
- 対象:
  - `database/migrations/`（`prices` / `h_prices` の新規作成）
  - `app/Models/Price.php`（新規）、`app/Enums/PermissionCode.php`（`price.*` の追加）
  - `app/Http/Controllers/PriceController.php`、`app/Http/Requests/Price/` 配下（新規）
  - `resources/views/prices/` 配下の `index` / `form` / `show`（新規）
  - `routes/web.php`
- 変更:
  - `prices` と `h_prices` を作成する。`is_active` 列は持たない。適用期間の重複を許容するため、得意先×商品のユニーク制約は張らない。
  - `priority` は画面から入力させず、**得意先を指定した場合は10、得意先未指定（全得意先共通）の場合は0を自動設定**する。5〜9は得意先グループ価格用の予約枠として使わない。
  - 検索は得意先・商品・適用日（指定日時点で有効なレコードに絞る）で行う。一覧には得意先（未指定なら「全得意先共通」）・商品・単価・適用期間・優先順位を表示する。
  - 登録・編集時に、同一の得意先×商品で適用期間が重なる既存レコードがあれば**重複警告を表示する**。ただし登録自体は拒否しない。
  - 入力検証: 適用終了日は適用開始日以降、単価は0以上。得意先・商品の選択肢は自社の有効かつ未削除のレコードのみ（編集時に既存の紐づけ先が無効化されている場合は、その値を選択肢に残す）。
  - 単価決定の適用ロジック（対象日で有効 → `priority` 降順 → 適用開始日が新しい順 → IDが大きい順で1件に確定 → 該当0件なら商品の標準単価）を、003からそのまま呼べる形で `Price` モデルのスコープまたは専用クラスに実装する。**002の画面自体はこのロジックを使わないが、003の実装が楽になるようここで置く**。
- 依存: フェーズ2（`customers`）、フェーズ3（`products`）
- 注意点:
  - 得意先グループ価格は002では実装しない（D7で確定）。`priority` の5〜9を別用途で使わないこと。
  - 適用ロジックがモデルの責務を超えると判断した時点で、`app/Support/` 配下のサービスクラスへ切り出してよい（001の `HasOptimisticLock` と同じ判断基準）。
  - 価格の無効化は適用期間（`valid_to`）で表現する。`is_active` 相当のUIを作らない。
- 完了条件: 価格の一覧／検索／新規作成／詳細／編集／削除が一連の画面操作で完結する。得意先を指定した価格と未指定の価格の両方を登録でき、一覧で「全得意先共通」と区別して表示される。
- 確認観点:
  - 得意先を指定して登録したレコードの `priority` が10、未指定のレコードが0になっていること。
  - 適用期間が重なる登録で警告が表示されつつ、保存は成功すること。
  - 適用日を指定した検索で、その日に有効なレコードだけが表示されること。
  - **得意先を削除した際に、その得意先向けの個別価格が価格一覧から消え、全得意先共通価格は残ること**（done D13 / RQ-7）。削除後に一覧・詳細で「全得意先共通」と誤表示される行が無いこと。
  - **商品を削除した際に、その商品の価格が個別・共通とも消えること**。他の商品の価格が巻き込まれていないこと。
  - いずれの削除でも `h_prices` に削除記録（`action = 3`）が価格の件数分だけ残ること（一括削除になっていないことの確認）。

## フェーズ5
- 対象:
  - `database/migrations/`（`inventories` / `inventory_transactions` の新規作成。`h_inventories` は作らない）
  - `app/Models/Inventory.php` / `InventoryTransaction.php`（新規）、`app/Enums/InventoryTransactionType.php` / `InventoryReferenceType.php`（新規）、`app/Enums/PermissionCode.php`（`inventory.*` の追加）
  - `app/Http/Controllers/InventoryController.php`、`app/Http/Requests/Inventory/` 配下（新規）
  - `resources/views/inventories/` 配下の `index` / `form` / `show`（新規）
  - `app/Http/Controllers/WarehouseController.php`（在庫を参照する削除制限・無効化制限の有効化）
  - `routes/web.php`
- 変更:
  - `inventories` を作成する。商品IDと倉庫IDの組み合わせにユニーク制約を張る。`is_active` 列は持たない。**`h_inventories` は作らない**（`inventory_transactions` が履歴の役割を担うため）。
  - `inventory_transactions` を作成する。`company_id` 列を持たないため、必ず在庫レコード経由で取得する。追記専用（`updated_at` / `deleted_at` を持たない）。002では読み取りのみで、レコードを作る処理は実装しない。
  - 一覧は商品・倉庫で絞り込み、実在庫数・引当残数・**有効在庫数（実在庫数−引当残数を都度計算）**を表示する。有効在庫数を列として保持しない。
  - 在庫レコードの新規作成は商品×倉庫の組み合わせで行い、**数量は0で作成**する。画面に数量の入力欄を置かない。既存の組み合わせは登録できない。
  - **削除済みレコードの復活**（done D11 / RQ-4）: `InventoryController::store()` は、同じ商品×倉庫の削除済みレコードがあれば新規作成せず**そのレコードを復活**させ、数量を0にリセットする（`Inventory::withTrashed()->where(...)->first() ?? new Inventory()` で拾い、`deleted_at` を null にして保存）。あわせて `StoreInventoryRequest` の重複判定へ `->whereNull('deleted_at')` を足し、削除済みを重複とみなさないようにする。**DBの複合ユニーク制約は外さない**（外すと同時リクエストで生きた重複が作れてしまい、004の入庫処理が破綻する）。
  - **数量を変更する手段を画面に一切置かない**。`inventory.update` 権限も定義しない。入庫・出庫・引当・棚卸調整は004の担当。
  - 削除は実在庫数・引当残数がいずれも0のレコードのみ許可する。
  - 在庫詳細に `inventory_transactions` を発生日時の降順で表示する（読み取り専用。002時点ではレコードが発生しないため空表示になる）。
  - フェーズ1で保留した倉庫の削除制限（在庫レコードが存在する場合は不可）と無効化制限（残存在庫がある場合は `is_active` を false にできない）を有効化する。
  - **フェーズ3で保留した商品の削除制限（在庫レコードが存在する場合は不可）を有効化する**（done D14 / RQ-8）。`Product` に `inventories()` リレーションを追加し、`ProductController::destroy()` で件数を数えて拒否する。倉庫側と同じ文面・同じ返し方（リダイレクト＋`with('error', ...)`）に揃える。在庫チェックを通過した場合のみ、D13の価格カスケード削除へ進む。
- 依存: フェーズ1（`warehouses`）、フェーズ3（`products`）
- 注意点:
  - 002では数量を更新しないため、000のS4が定める在庫の悲観ロック（`SELECT ... FOR UPDATE`）は**実装しない**。004で数量更新を実装する際に適用する。ここで先回りして作らない。
  - `inventory_transactions` は追記専用（イミュータブル）。002では読み取りのみだが、将来も既存レコードの更新・削除を行わない設計であることをモデル側で明示する。
  - `inventories` の `deleted_at` はソフトデリート用に存在するが、`is_active` は無い（D6で確定）。
  - 在庫レコードの削除は例外的な操作ではなく、**倉庫削除の前提として設計が指示している通常フロー**（`WarehouseController::destroy()` が「先に在庫レコードを削除してください」と返す）。削除済みレコードの復活（D11）を実装しないと、倉庫削除のために在庫レコードを全件削除した後に取りやめた場合、全件が画面から復旧不能になる。
  - MySQLには条件付き（部分）ユニークインデックスが無いため、「削除済みを除外したユニーク制約」はDB側で作れない。`unique(['product_id','warehouse_id','deleted_at'])` もNULLが互いに別物として扱われ生きた重複を防げないため**採用しない**。復活方式（D11）で解決する。
- 完了条件: 在庫の一覧／検索／詳細参照と、在庫レコードの新規作成／削除が一連の画面操作で完結する。有効在庫数が実在庫数−引当残数として表示される。倉庫に在庫レコードがある状態で倉庫を削除・無効化しようとすると拒否される。
- 確認観点:
  - 同じ商品×倉庫の組み合わせを二重に登録しようとした際にエラーになること（**生きているレコードがある場合**）。
  - **在庫レコードを削除した後、同じ商品×倉庫を再登録できること**。再登録後は数量が0にリセットされ、`inventories` の行が増えていない（同じIDのまま復活している）こと。削除前に `inventory_transactions` があった場合、再登録後の在庫詳細でその履歴が引き続き表示されること（D11 / RQ-4）。
  - 在庫の画面に数量を変更する手段が存在しないこと（004の責務を侵していないこと）。
  - 倉庫の削除制限・無効化制限が在庫レコードの有無で正しく働くこと。
  - **在庫レコードがある商品を削除しようとした際に、エラーメッセージで拒否されること**（done D14 / RQ-8）。拒否された場合、その商品の価格レコードが削除されずに残っていること（在庫チェックが価格カスケードより先に効いていることの確認）。在庫レコードを削除してから商品を削除すると、今度は成功し価格も併せて削除されること。

## フェーズ6（仕様書同期フェーズ）
- 対象:
  - `docs/spec/002_master_data/design.html`（S1「倉庫マスタ」「得意先マスタ」「価格マスタ」「在庫」／S3／S4／S6／S7／S8／不明点）
  - `docs/db/customers.html`、`docs/db/customer_delivery_addresses.html`、`docs/db/prices.html`、`docs/db/inventories.html`、`docs/db/companies.html`、`docs/db/offices.html`、`docs/db/warehouses.html`、`docs/db/products.html`、`docs/db/users.html`、`docs/db/roles.html`
  - `docs/spec/001_auth_permission_base/design.html`（ユーザー入力フォームの所属会社に関する記述）
- 変更:
  - **DB設計書**（spec S8に対応）:
    - `customers` / `h_customers` のカラム一覧に `rounding_method`（端数処理方式、TINYINT UNSIGNED、`1:四捨五入 2:切り捨て 3:切り上げ`）を追記する。
    - `customer_delivery_addresses` / `prices` / `inventories` の業務ルール欄から「`is_active` とは役割が異なり両方を併用する」という定型文を削除する。
    - コードのユニーク制約を制約欄へ明記する（`companies` はコード単独、`offices` / `warehouses` / `customers` / `products` は会社IDとコードの複合）。
    - `customers.closing_day` の「0または99等の規約値を採用」を「99＝月末。1〜28と99のみ許容」へ置き換える。
    - `prices.priority` の運用ルール（得意先指定あり=10 / 全得意先共通=0 の自動設定、5〜9は得意先グループ用に予約）を業務ルール欄へ追記する。
    - `users` / `roles` のFK制約（`users.company_id` / `users.office_id` / `roles.company_id`）を反映する。
    - 実装時に判明した差異（カラムの型・桁・制約の変更など）があれば該当テーブルへ反映する。
  - **002のdesign.html**: 実装で確定した内容（採番の接頭辞・`resourceGroups()` の拡張方式・倉庫の在庫判定をフェーズ5で有効化した経緯など、S1〜S7の記述と実装が食い違う箇所）を更新する。不明点セクションのQ1〜Q4を「確定・要レビュー」から確定済みの記述へ改める。あわせて以下の確定内容を反映する。
    - **全社共通ロールを6件へ拡張**（経理担当・倉庫担当・部長を追加。「部長」は職能を持たない承認段階専用ロールで002時点の権限は0件、承認権限は007で付与）。全社共通ロールは画面から削除できないため安易に増やさない判断基準も記載する（done D9 / RQ-1）。
    - **締め日（`ClosingDay`）はバックエナムではなく `final class` ＋定数**で実装したこと、およびそれが数値コード列をバックエナムに集約する方針の**唯一の例外**であること（done D10 / RQ-3）。done D8 の「`ClosingDay` バックエナムに集約する」という記述も同時に整合させる。
  - **001のdesign.html**: ユーザー入力フォームの「所属会社は002実装後に選択可能にする」という記述を、002での決定（**選択式にしない**。テナント分離の原則上ユーザーは自社のユーザーのみ扱うため。他社ユーザーの管理は008で検討）に合わせて修正する。所属拠点については「002実装後に選択式へ変更する」が実現済みである旨へ更新する。
- 依存: フェーズ1〜5
- 注意点:
  - 正本（design.html）は移動・複製せず、本文の更新のみ行う。
  - 記法・体裁は正本の既存の書き方（`ul.rules` / `policy-card` / `note-box` 等のクラス、リンクの張り方）に合わせる。
  - 更新するのはspecの変更仕様が対応する節に限定し、関係のない節は触らない。
  - 001のdesign.htmlの所属会社に関する記述は、**002の決定が上位である**旨が読み取れる形で書き換える（001の記述を単に削除しない）。
  - `docs/spec/index.html` の002行は design.html / spec 作成時に更新済みのため、このフェーズでの変更は不要。
