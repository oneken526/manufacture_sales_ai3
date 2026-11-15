## 参照spec
- specファイル: `docs/spec/001_auth_permission_base/changes/001_20260905/001_2_spec_001_auth_permission_base.md`

## 実装方針
- 今回の実装方針: DB設計書（users/roles/permissions/role_permissions/user_roles＋各h_テーブル）と000で決定した横断的土台（company_idスコープ・h_記録トレイト・SoftDeletes・Gate/Policy基盤）を最初に一括構築し、その上にログイン→ユーザー管理→ロール/権限管理の画面を積み上げる。
- フェーズ分割方針: 000の引き継ぎメモで「Gate/Policy基盤等もフェーズ1にまとめて組み込む」と指定されているため、spec引き継ぎメモの想定（フェーズ1=S3のみ）から一部変更し、フェーズ1にS2（認可方式）とS4（初期データ）も含める。認可の仕組みと初期ロール・初期ユーザーが無いとフェーズ2のログイン画面を動作確認できないため。

## フェーズ1
- 重要フェーズ: DB構造・共通スコープ・認可の一元判定という後続フェーズ全体が依存する基盤であり、後からの手戻りコストが大きいため。
- 対象:
  - `database/migrations/`（usersテーブルへのcompany_id/staff_id/is_active追加、roles/permissions/role_permissions/user_roles/h_users/h_roles/h_permissions/h_role_permissions/h_user_rolesの新規作成。※`staff_id`はフェーズ3着手前に「担当者マスタ統合」の追加マイグレーションで`is_staff`/`office_id`に置き換え済み。フェーズ3の対象を参照）
  - `app/Models/User.php`（既存拡張）, `app/Models/Role.php`, `app/Models/Permission.php`（新規）
  - `app/Models/Concerns/`配下（company_id共通スコープ用トレイト、`HasHistoryLog`トレイト）
  - `app/Support/`配下（排他制御ヘルパーの雛形）
  - 権限コード一覧の定義場所（enumまたは設定配列）、`app/Providers/AuthServiceProvider.php`（`Gate::before()`）
  - `database/seeders/`（権限コード同期・初期ロール・初期ユーザー）
- 変更:
  - company_id共通スコープを`Illuminate\Database\Eloquent\Scope`実装 or Eloquentのグローバルスコープを適用するトレイトとして実装し、User/Role/Permissionへ適用する。
  - `HasHistoryLog`トレイトをcreated/updated/deletedのモデルイベントにフックし、対応するh_テーブルへ記録する。User/Role/Permissionの単純モデルはこれで対応する。
  - SoftDeletesトレイトをUser/Role/Permissionに適用する。
  - 排他制御ヘルパーは雛形のみ（メソッドシグネチャ程度）を用意し、003から実装する。
  - 権限コードをコード側（enumまたは設定配列）で一覧管理し、シーダーで`permissions`テーブルへ同期する。
  - `Gate::before()`で「ログインユーザーが対象の権限コードを持っているか」を判定する一元処理を実装し、`$user->can('order.create')`のような呼び出しをコントローラー・Bladeから使えるようにする。
  - 初期ロール（システム管理者・営業担当・営業マネージャー）と、システム管理者ロールを持つ初期ユーザーをシーダーで投入する。
- 依存: なし（001の最初のフェーズ）
- 注意点:
  - `roles.company_id`はNULL可（全社共通ロール）であり、他モデルの単純な「自社company_id一致」スコープをそのまま適用すると全社共通ロールが一覧から消える。Roleモデル用のスコープは`company_id = 自社 OR company_id IS NULL`で絞り込む必要がある。
  - `role_permissions`/`user_roles`は中間テーブルであり、`attach()`/`detach()`/`sync()`はEloquentの通常のモデルイベント（created/updated/deleted）を発火しない。`HasHistoryLog`をモデルイベントのフックだけで実装すると、この2テーブルのh_記録（`h_role_permissions`/`h_user_roles`）が記録されない。ピボットモデルを`->using()`で明示指定し、付与・剥奪のタイミングで履歴記録を明示的に呼び出す実装にする。
  - `h_users`のスナップショットにはpasswordを含めない（`docs/db/users.html`の記載通り）。`HasHistoryLog`はモデルごとに記録対象カラムを除外指定できるようにする。
  - 既存の`database/migrations/0001_01_01_000000_create_users_table.php`（Laravel標準）は変更せず、追加カラムは新しいマイグレーションで追加する。
  - 002以降の全モデルがこのフェーズのcompany_idスコープ・`HasHistoryLog`・SoftDeletesパターンを踏襲する前提のため、命名・配置は他グループから参照しやすい場所にする。
- 完了条件: 5テーブル＋5履歴テーブルがマイグレーションで作成され、User/Role/Permissionモデルにcompany_idスコープ・`HasHistoryLog`・SoftDeletesが適用されている。シーダー実行で初期ロール・初期権限・初期管理者ユーザーが投入される。`$user->can('任意の権限コード')`がGate::before()経由で判定できる。
- 確認観点: シーダー実行後、Roleを作成・更新・削除した際に`h_roles`に記録が追加されること。ロールに権限を付与・剥奪した際に`h_role_permissions`に記録が追加されること（中間テーブルの記録漏れが無いこと）。全社共通ロール（company_id NULL）が絞り込みで除外されないこと。

## フェーズ2
- 対象: 認証系ルート（`routes/web.php`または`routes/auth.php`）、`app/Http/Controllers/Auth/`配下（ログイン・ログアウト・パスワードリセット）、`resources/views/auth/`配下
- 変更:
  - メールアドレス＋パスワードのログインフォームを実装する（000のS2画面パターンは適用しない単純フォーム）。
  - Laravel標準のパスワードリセット機能（メールでリセットリンク送信）を利用する。
  - ログアウトはセッション破棄のみ。
- 依存: フェーズ1（usersテーブルの新カラム、Userモデル、初期ユーザー）
- 注意点: `is_active=false`または`deleted_at`が設定されたユーザーはログイン不可にする。Laravel標準の認証フロー（`Auth::attempt`等）にこの条件をどう組み込むか（カスタムUserProvider or ログイン後チェック）は実装時に決定する。
- 完了条件: 初期管理者ユーザーでログイン→ログアウト→パスワードリセットメール送信→再設定、が一連の画面操作で完結する。

## フェーズ3
- 対象: `app/Http/Controllers/UserController.php`、`app/Http/Requests/`配下のユーザー用Request、`resources/views/users/`配下
- 変更:
  - （実施済み）担当者マスタ（旧staff、002未実装）をusersへ統合するマイグレーション`database/migrations/2026_09_06_000000_merge_staff_into_users_table.php`を追加し、`staff_id`列を`is_staff`（担当者として計上するフラグ）・`office_id`（所属拠点）に置き換えた。`app/Models/User.php`のFillable・`historySnapshot()`も追従済み。
  - 一覧・検索：氏名・メールアドレス・在籍/退職での絞り込み（000のS2検索パターンに準じる）。
  - 詳細・入力フォーム：氏名・メール・「退職フラグ」（チェックボックス）・`is_staff`（担当者として計上するチェックボックス）・割り当てロール（複数選択）を編集。パスワード・パスワード（確認）は新規作成時・編集時とも同じフォーム内で入力する。新規作成時は必須、編集時は任意項目とし、空欄のまま保存した場合は既存のパスワードを変更しない。
  - （実装確定）「退職フラグ」はDB上`is_active`のままUIのみチェックボックス化した（チェックON＝退職＝`is_active=false`）。フォーム送信名は`is_retired`（`is_active`カラムの反転）。一覧の状態列・絞り込み、編集画面のバッジも「在籍／退職」表記に統一した。
  - （実装確定）`company_id`はcompanies（002）未実装のため画面上で選択させず、ログインユーザー自身の`company_id`を作成時に自動設定する。一覧の列・絞り込みにも所属会社は出さない（002実装後に選択式へ変更する）。
  - `office_id`はoffices（002）未実装のため編集不可とし、常にNULLで保存する（フォーム上に選択肢を出さない）。
  - 削除：`deleted_at`によるソフトデリート。削除済みユーザーはログイン不可（フェーズ2の注意点と合わせて確認）。
- 依存: フェーズ1（Userモデル・スコープ・履歴）、フェーズ2（認証済みユーザーのみアクセス可能にするため）
- 注意点:
  - 画面へのアクセス可否・操作可否はフェーズ1で用意した権限コードベースの判定（`$user->can(...)`）を経由し、コントローラー内でroleを直接比較しない。
  - 編集時のパスワード欄が空欄の場合は`password`カラムを更新対象から除外する（空文字列やnullで上書きしない）。バリデーションも「入力された場合のみ`confirmed`・`min:8`等を適用する」形にする（`nullable`ルール＋空文字列をnullへ正規化する`prepareForValidation()`で対応）。
  - モック（`mock/phase3/user_list.html`・`mock/phase3/user_form.html`）は旧staff構成（別会社の担当者を選ぶ想定）の名残りで所属会社選択・別人の担当者名を表示する構成になっているが、上記の`company_id`自動設定・`is_staff`は同じ行のフラグという確定仕様を優先し、モックの見た目とは差分がある。
- 完了条件: ユーザーの一覧・検索・新規作成・編集（パスワード変更含む）・削除が一連の画面操作で完結する。

## フェーズ4
- 対象: `app/Http/Controllers/RoleController.php`、`app/Http/Controllers/PermissionController.php`（参照専用）、`resources/views/roles/`・`resources/views/permissions/`配下
- 変更:
  - ロール管理画面：一覧・詳細・入力フォームでロール名・説明・割り当て権限（複数選択チェックボックス）を編集。CRUD可能。
  - 権限一覧画面：参照専用。どのロールに割り当てられているか確認できればよい。UIからの新規作成は不可。
- 依存: フェーズ1（Role/Permissionモデル・スコープ・履歴）、フェーズ2（認証）
- 注意点:
  - （実装確定・spec Q1解消）UIから新規作成するロールは常に自社固有ロール（`company_id`=ログインユーザー自身の`company_id`を自動設定、選択不可）とする。全社共通ロール（`company_id`がNULL、初期ロール）はシーダー経由のみで作成し、UIからは新規作成不可（フェーズ3のcompany_id自動設定と同じ方針）。一覧には「全社共通／自社」の種別バッジを表示して区別する。編集・権限の割り当て・削除は全社共通ロールも含めて通常通り可能とする（spec「ロールはCRUD可能」の通り）。
  - （実装確定）割り当て権限のチェックボックスは、`permissions`の9レコード（`user.view/create/update/delete`, `role.view/create/update/delete`, `permission.view`）を1件ずつ出さず、リソース単位（ユーザー管理／ロール管理／権限一覧）で「参照」「編集（作成・更新・削除をまとめる）」の最大2チェックボックスにまとめる。DB上の`permissions`テーブル・`PermissionCode` enumは変更しない（9件のまま）。フォーム送信名は例えば`permissions[user][view]`, `permissions[user][manage]`のようにリソース×種別で受け、コントローラー側で「編集」ONを`{リソース}.create`/`.update`/`.delete`の3件付与、OFFを3件剥奪に展開する（`RolePermission::grant()`/`revoke()`を3回呼ぶ）。権限一覧画面には`.create`等が存在しないため「参照」のみのチェックボックスにする。
  - 画面へのアクセス可否・操作可否は権限コードベースの判定を経由する（フェーズ3と同様）。
- 完了条件: ロールの一覧・作成・編集・削除・権限割り当てと、権限一覧の参照が一連の画面操作で完結する。

## フェーズ5（仕様書同期フェーズ）
- 対象: `docs/spec/001_auth_permission_base/design.html`（`#foundation`, `#authorization`, `#open-questions`）
- 変更:
  - `#foundation`（S3）: フェーズ1で確定したcompany_idスコープの実装方式（Roleの`company_id = 自社 OR NULL`という例外を含む）、`HasHistoryLog`の実装方式（中間テーブルはピボットモデル経由で明示記録する方針）を反映する。
  - `#authorization`（S2）: `Gate::before()`の実装場所（`AuthServiceProvider`等）、権限コードの定義場所（enum/設定配列のどちらを採用したか）を確定内容で更新する。
  - `#open-questions`: Q1（全社共通ロールと会社固有ロールのUI区別）をフェーズ4での実装確定内容で更新し、解消済みにする。
- 依存: フェーズ1〜4
- 注意点: 正本は移動・複製せず本文更新のみ。記法は既存のdesign.htmlの記法・体裁に合わせる。000のdesign.htmlとの間で齟齬が出る箇所があれば、本specの確定内容が上位である旨を明記する。
