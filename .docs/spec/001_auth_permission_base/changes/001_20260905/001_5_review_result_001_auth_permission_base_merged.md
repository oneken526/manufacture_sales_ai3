## レビュー全体像
- レビュー種別: 初回レビュー（統合版）
- 対象coding_plan: `docs/spec/001_auth_permission_base/changes/001_20260905/001_4_coding_plan_001_auth_permission_base.md`
- 対象spec: `docs/spec/001_auth_permission_base/changes/001_20260905/001_2_spec_001_auth_permission_base.md`
- 対象フェーズ: フェーズ1〜4（フェーズ5＝仕様書同期は対象外。`確認範囲` 参照）
- 結論: フェーズ1〜4の主要機能はspec通り実装されている。ただし画面挙動のバグ（チェックボックスの再表示・バッジ誤表示）、DB設計書との桁不一致、認可境界の見せ方に修正が必要。RQ-2〜RQ-18を提起する。
- 本ファイルの位置づけ: 2つのレビュー結果（`001_5_review_result_001_auth_permission_base.md`＝Sonnet、`001_5_review_result_001_auth_permission_base_opus.md`＝Opus）を突き合わせ、重複を排除して統合したもの。**以後はこのファイルを正本として実装側と共有する**。統合元の2ファイルは、全内容を本ファイルへ取り込んだうえで削除済み（2026-09-09）。由来は下表に残す。

### 統合元の対応表
| 統合版 | Opus版 | Sonnet版 | 概要 |
|---|---|---|---|
| RQ-2 | RQ-2 | RQ-1 | company_idスコープの方式不統一 |
| RQ-3 | RQ-3 | RQ-9 | View権限だけで編集フォームが操作可能に見える |
| RQ-4 | RQ-4 | — | チェックボックスのold()フォールバックで操作が取り消される |
| RQ-5 | RQ-5 | — | ロール新規作成画面の種別バッジ誤表示 |
| RQ-6 | RQ-6 | — | users.name(255) と h_users.name(100) の不一致 |
| RQ-7 | RQ-7 | RQ-4 | ピボットの created_at が常にNULL（修正方法はSonnet案を採用） |
| RQ-8 | RQ-8 | RQ-8・RQ-10 | validation attributes の欠落と name の表示名衝突 |
| RQ-9 | RQ-9 | — | 403/404/429の英語ページ、auth.throttle が未使用 |
| RQ-10 | RQ-10 | — | home.blade.php の規約逸脱とヘッダー重複 |
| RQ-11 | RQ-11 | RQ-6・RQ-7 | 認証画面のデザイン規約逸脱（中央寄せ含む） |
| RQ-12 | RQ-12 | RQ-5 | パスワードリセットでのアカウント列挙 |
| RQ-13 | RQ-13 | — | 全社共通ロールを他社管理者が編集・削除できる |
| RQ-14 | RQ-14 | — | 自分自身の無効化・削除によるロックアウト |
| RQ-15 | RQ-15 | — | 一覧「詳細」ボタンの色と遷移先 |
| RQ-16 | — | RQ-2 | 排他制御ヘルパーの配置がcoding_planと異なる |
| RQ-17 | — | RQ-3 | 退職（is_active=false）後も既存セッションが継続する |
| RQ-18 | — | RQ-11 | $fillable に company_id が含まれる潜在的Mass Assignmentリスク |

### 対応優先度
- **高（実害のあるバグ・規約違反。先に修正）**: RQ-4、RQ-5、RQ-6、RQ-7、RQ-3、RQ-17、RQ-8、RQ-9、RQ-10
- **中（方針確定が必要。回答後に実装）**: RQ-2、RQ-11、RQ-12、RQ-13、RQ-16、RQ-18
- **低（判断次第。見送り可）**: RQ-14、RQ-15
- 上記がすべて解消した後、coding_planフェーズ5（仕様書同期）で確定内容を `design.html` へ書き戻す。RQ-2・RQ-11・RQ-13・RQ-16の回答内容が反映対象になる。

## レビュー指摘

- 依頼No: RQ-2
  - 状態: 実装側対応済み
  - 対象: `app/Models/Concerns/BelongsToCompany.php`、`app/Models/Role.php:22-35`、`app/Models/Permission.php`、`app/Http/Controllers/UserController.php:23`
  - 種別: 修正要否確認（セキュリティ）
  - 問題: spec S3・coding_planフェーズ1は「company_idの絞り込みをグローバルスコープ（またはトレイト）で**自動化**し、001の全モデルに適用する」としているが、実装はモデルごとに方式が異なる。
    - Role: `addGlobalScope('company', ...)` で自動適用（`company_id = 自社 OR NULL`）。
    - User: `Auth::user()`解決中の無限再帰を避けるため、あえてグローバルスコープにせずローカルスコープ`scopeForCurrentCompany()`とし、呼び出し側が明示的に付ける運用。
    - Permission: company_id列自体が無いため非適用（これは妥当）。
    - Userの方式は**呼び忘れると他社ユーザーが一覧・検索に出る**。coding_planは「002以降の全モデルがこのパターンを踏襲する」前提のため、この非対称のまま横展開すると他社データ露出の温床になる。なおトレイトのコメントにある無限再帰の制約自体は妥当であり、問題は「だからUser以外も含めて一律ローカルスコープにする」という帰結の部分。
  - 依頼: 002以降の踏襲パターンとして、(a) Role同様にモデル側でグローバルスコープを付け、Userだけを例外（認証解決時のみスコープ回避）とする、(b) 現状のローカルスコープ方式を維持し、`forCurrentCompany()`の付け忘れを防ぐ仕組み（申し送りの明文化・テスト）をセットで用意する、のどちらを採るか確定する。いずれの場合も、無限再帰回避が理由であることと呼び出し側での付与が必須であることをdesign.html `#foundation` へ明記する（書き戻しはフェーズ5で実施）。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `UserController::index()`（23行目）のみ`forCurrentCompany()`を使用。他にUserを直接クエリしている箇所は`edit`/`update`/`destroy`のルートモデルバインディングで、`ensureSameCompany()`による明示チェックで補われていることを確認（現時点で実害は無い）。
  - 実装側回答:
    - 対応要否: 対応する（方針(a)＝グローバルスコープを基本にし、Userだけ例外扱いにする）
    - 対応不要理由:
    - 対応内容: `BelongsToCompany`トレイトをローカルスコープからグローバルスコープ`company`の自動適用へ変更した。002以降は`use BelongsToCompany;`と書くだけで自社データへ絞られ、呼び出し側の書き忘れが起きない。
      - 無限再帰の回避は2段構え。①`Auth::hasUser()`（解決処理を起動せずに解決済みかを返す）で判定する高速パス、②未解決時のみstaticフラグで再入を検知しつつ`Auth::check()`を呼ぶ。認証解決の内側から再入したときは絞り込まない（認証クエリを会社で絞ってはいけないため）。②が必要なのは`SubstituteBindings`が`auth`ミドルウェアより先に走り、その時点では`hasUser()`がfalseになるため。
      - Roleの「自社 または 全社共通（NULL）」という例外は、独自の`booted()`をやめ`companyScopeIncludesShared()`のオーバーライドで宣言的に表現した。スコープ名は`company`のままなので`withoutGlobalScope('company')`の書き方は不変。トレイトと同名staticプロパティを異なる初期値で定義するとPHPが合成エラーにするため、プロパティではなくメソッドにしている。
      - `UserController`から`->forCurrentCompany()`（23行目）と`ensureSameCompany()`および3箇所の呼び出しを削除。ルートモデルバインディングにグローバルスコープが効くため防御が二重になり、002以降が二重パターンを踏襲すると「スコープは信用できない」という誤ったメッセージになるため機構を1つに統一した。
      - Permissionは`company_id`列を持たない全社共通マスタのため適用せず（変更なし）。
    - 確認結果: 開発サーバーへ実際にHTTPリクエストを送って検証し、全項目が期待どおり。
      - 生成SQL: 未ログイン時は絞り込み無し／ログイン時 User=`company_id = 1`／Role=`(company_id = 1 or company_id is null)`／Permission=絞り込み無し。
      - ログイン→`/home`・`/users`・`/roles`・`/permissions`がすべて200（＝認証解決時に無限再帰が起きていない）。ロール一覧は全3件で全社共通ロールが消えていない。
      - 他社ユーザー（`company_id=999`）を投入して確認: 一覧に出ない／`/users/3/edit`のID直指定が**404**（`ensureSameCompany()`削除後も遮断できている）／自社ユーザーの編集は200。
      - 他社ユーザー自身のログインは302で成功し、そのセッションでの`/users`は権限不足の403。認証クエリが会社で絞られていないことを確認。
      - ログアウト→未認証で`/users`が302。検証用データは削除済みで`h_users`にも残骸なし（users=1 / roles=3 / permissions=9 / user_roles=1 の元の状態）。
      - `php artisan test` 通過（ただしLaravel標準のExampleTestのみで、本変更の検証には寄与しない）。
      - **ブラウザでの目視確認とパスワードリセット経路の確認は未実施**。
  - 次アクション: レビュー再確認

- 依頼No: RQ-3
  - 状態: 実装側対応済み
  - 対象: `app/Http/Controllers/UserController.php:72`（`edit`）、`app/Http/Controllers/RoleController.php`（`edit`）、`resources/views/users/form.blade.php`、`resources/views/roles/form.blade.php`
  - 種別: 修正依頼（セキュリティ／UI）
  - 問題: `edit`の認可が`UserView`/`RoleView`のみ。`user.view`だけを持つユーザーでも、パスワード欄を含む編集フォームが開き、入力欄と「保存する」ボタンがそのまま操作可能に見える。実際に保存すると`UpdateUserRequest::authorize()`で403になるが、それまで権限が無いことが画面上分からない。一覧の「詳細」ボタンも権限に関わらず常時表示される。
    - specは「詳細・入力フォーム」を同一画面として設計しているため、画面自体をView権限で開くこと自体は妥当。問題は**更新権限が無いときに編集UIを無効化していない**点。
  - 依頼: `user.update`/`role.update`を持たない場合は入力欄をdisabled（または参照専用表示）にし、「保存する」ボタンを非表示にする。削除ボタンは既に`@can`で出し分けているため、保存も同じ方式に揃える。詳細専用ビューを分ける案でもよい。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `users/form.blade.php`・`roles/form.blade.php` とも「保存する」ボタンに`@can`ガードが無く、削除ボタンのみ`@can(UserDelete)`/`@can(RoleDelete)`で囲まれていることを確認。
  - 実装側回答:
    - 対応要否: 対応する（依頼文の「詳細専用ビューを分ける案」を採用）
    - 対応不要理由:
    - 対応内容: 詳細画面を新設し、更新権限が無いユーザーが編集画面に到達しない構成へ変更した。この構成はspec S1の画面一覧（「ユーザー管理画面（一覧/詳細/入力フォーム）」）に沿うもので、coding_planフェーズ3が実装都合で詳細と入力フォームを1画面に統合していたのを分離した形になる。
      - `resources/views/users/show.blade.php`・`resources/views/roles/show.blade.php` を新規作成（読み取り専用の定義リスト表示。パスワードはハッシュ値も含め一切表示しない）。ロール詳細の割り当て権限は、フォームと同じリソース単位（参照／編集）の粒度で表示する。
      - `routes/web.php` の `->except('show')` を外し、`UserController::show()`・`RoleController::show()` を追加（認可は `UserView`／`RoleView`）。
      - **`edit` の認可を `UserView` → `UserUpdate`、`RoleView` → `RoleUpdate` に変更**（本指摘の本丸）。
      - 一覧の「詳細」ボタンの遷移先を `*.edit` → `*.show` に変更（色はグレーのまま。RQ-15も併せて解消）。
      - 詳細画面に「編集」（緑 `#16a34a`・`@can(UserUpdate/RoleUpdate)`）と「削除」（黒・`@can(UserDelete/RoleDelete)`）を配置。削除は編集画面から詳細画面へ移設し、操作の入口を1箇所に集約した（`edit` が更新権限を要求するようになったため、削除権限のみを持つユーザーが削除に到達できなくなるのを防ぐ意図も含む）。
      - `store`／`update` のリダイレクト先を `*.edit` → `*.show` に変更。編集画面の「キャンセル」と上部の戻りリンクも、既存レコードの編集時は詳細画面へ戻すようにした。
      - バッジのマークアップが5ファイルに重複しており今回さらに2箇所増えるため、`resources/views/components/badge.blade.php` を新設して全7箇所を置き換えた。design-standards.mdのバッジ規約（高さ28px・12px/600・垂直中央揃え）をこの1ファイルで担保する。
      - 権限一覧（`permissions`）は、specで「参照専用。どのロールに割り当てられているか確認できればよい」とされ一覧に割当ロールが出ているため、詳細画面を作っていない。
    - 確認結果: 開発サーバーへHTTPリクエストを送り、検証用に `user.view`／`role.view` のみを持つロールとユーザーを作成して確認した。
      - 参照専用ユーザー: `/users`・`/users/1`・`/roles`・`/roles/1` が200、**`/users/1/edit`・`/roles/1/edit` が403**（従来は200で編集フォームが見えていた）、`/users/create` も403。詳細画面に編集ボタン・削除ボタンのいずれも出力されないことをHTML上で確認。
      - 管理者: 上記すべてと `/permissions` が200。一覧の「詳細」リンク先が `/users/{id}` になっている。
      - 編集→保存で `/users/{id}`（詳細）へ302し、変更内容と「ユーザーを更新しました。」が詳細に表示される。詳細からの削除で `/users`（一覧）へ302し、削除後は詳細が404になる。
      - `php artisan view:cache` で全Bladeのコンパイル通過（実施後 `view:clear`）。検証用のユーザー・ロールは履歴（`h_users`／`h_roles`／`h_user_roles`／`h_role_permissions`）も含めて削除済みで、元の状態（users=1／roles=3／permissions=9／user_roles=1／role_permissions=9）に戻している。
      - **ブラウザでの目視確認は未実施**（curlでのHTTPレベル確認のみ）。
  - 次アクション: レビュー再確認

- 依頼No: RQ-4
  - 状態: 実装側対応済み
  - 対象: `resources/views/users/form.blade.php`（`is_retired` / `is_staff` / `role_ids`）、`resources/views/roles/form.blade.php`（`permissions[*][view]` / `permissions[*][manage]`）
  - 種別: 修正依頼（バグ）
  - 問題: チェックボックスの再表示に `@checked(old('is_staff', $user->is_staff))` 形式を使っている。未チェックのチェックボックスはPOSTされないため、**バリデーションエラーで再表示されたときにold()にキーが存在せず、第2引数のDB値へフォールバックしてチェックが復活する**。利用者が「担当者計上をOFF」「ロールを全部外す」「編集権限を外す」等の操作をしてから他項目のエラーで差し戻された場合、その変更が画面上でなかったことになり、そのまま保存すると意図と逆の結果になる。
    - 影響範囲: ユーザー編集の退職フラグ・担当者計上フラグ・割り当てロール、ロール編集の参照/編集チェックボックス（＝**権限の剥奪操作が黙って取り消される**）。
  - 依頼: 「エラー再表示か否か」を判定してデフォルト値を切り替える（例: `_form_submitted`のhidden項目を置き、送信済みなら`old()`の値のみを見る）か、`$errors->any() ? (bool) old('is_staff') : $user->is_staff` 相当の共通ヘルパー／Bladeコンポーネントを用意して該当箇所すべてに適用する。同じパターンが002以降でも必ず出るため、**共通化した形で用意すること**。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: 該当するチェックボックスがすべて `old(キー, DB値)` 形式であることを確認。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由:
    - 対応内容: 共通コンポーネント `resources/views/components/checkbox-field.blade.php` を新規作成し、該当4箇所（`users/form.blade.php` の `is_retired`・`is_staff`・`role_ids[]`、`roles/form.blade.php` の `permissions[*][view]`・`permissions[*][manage]`）を `<x-checkbox-field>` へ置き換えた。判定は `session()->hasOldInput()` で「バリデーションエラー後の再表示か」を見分け、再表示時は `old()` の値のみを参照する（第2引数フォールバックを使わない）。name属性からold用のドット記法キーを生成するため、単一（`is_staff`）・配列（`role_ids[]`）・ネスト（`permissions[user][view]`）の3形式を同一コンポーネントで扱える。`users/form.blade.php` の `@php $checkedRoleIds = old('role_ids', $selectedRoleIds); @endphp` は不要になったため削除。design-standards.mdの「`<label>`でテキストごと包む」「高さ36px（`h-9`）」もコンポーネント側で担保するようにした。
    - 確認結果: `php artisan view:cache` で全Bladeのコンパイルが通ることを確認（実施後 `view:clear` で元の状態に戻した）。コンポーネント単体を9パターンでレンダリング検証し、全て期待通り（初回表示はDB値／エラー再表示時はOFFにした操作が保持される／配列・ネストとも選択中の項目のみON）。**ブラウザでの手動確認は未実施**のため、計画の「確認方法」1〜5は別途実施が必要。
  - 次アクション: レビュー再確認

- 依頼No: RQ-5
  - 状態: 実装側対応済み
  - 対象: `resources/views/roles/form.blade.php`（種別バッジの条件式）
  - 種別: 修正依頼（バグ）
  - 問題: `@if (! $role->exists || is_null($role->company_id))` のため、**新規作成画面で「全社共通」バッジが表示される**。coding_planフェーズ4の確定仕様では「UIから新規作成するロールは常に自社固有ロール」であり、同じ画面の直下にある注意書き（「新規作成するロールは常に自社のロールになります」）とも矛盾する。
  - 依頼: 新規作成時は「自社」バッジを表示する（またはバッジ自体を出さない）よう条件を修正する。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `RoleController::store()` が `company_id = Auth::user()->company_id` を固定設定していること（＝新規は必ず自社ロール）を確認。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由:
    - 対応内容: `resources/views/roles/form.blade.php` の種別バッジの条件を `@if (! $role->exists || is_null($role->company_id))` から `@if ($role->exists && is_null($role->company_id))` へ変更した。新規作成時は「自社」バッジになり、直下の注意書き（「新規作成するロールは常に自社のロールになります」）と一致する。
    - 確認結果: ロール新規作成画面（`/roles/create`）のバッジが「自社」と表示されることをHTML上で確認。
  - 次アクション: レビュー再確認

- 依頼No: RQ-6
  - 状態: 実装側対応済み
  - 対象: `database/migrations/0001_01_01_000000_create_users_table.php`、`database/migrations/2026_09_05_010005_create_h_users_table.php`、`app/Http/Requests/User/StoreUserRequest.php`、`app/Http/Requests/User/UpdateUserRequest.php`
  - 種別: 修正依頼（DB設計書との差異／バグ）
  - 問題: `users.name` がLaravel標準のまま `VARCHAR(255)` だが、`docs/db/users.html` は `VARCHAR(100)`、履歴テーブル `h_users.name` は `VARCHAR(100)` で作成されている。バリデーションも `max:255`。MySQLはstrictモード（`config/database.php` の `'strict' => true`）のため、**101文字以上の氏名でユーザーを保存すると、usersへのINSERT直後にHasHistoryLogのh_users INSERTがエラー1406で落ちる**（トランザクションを張っていないため、履歴だけ欠落するか例外画面になる）。
  - 依頼: `users.name` を `VARCHAR(100)` に揃える追加マイグレーションを作成し、バリデーションを `max:100` に変更する（DB設計書を正とする）。合わせて他カラムの桁もDB設計書と突き合わせる。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `h_users.name` が `string('name', 100)`、`users.name` が `string('name')`（＝255）であること、`config/database.php` の mysql 接続が `'strict' => true` であることを確認。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由:
    - 対応内容: 追加マイグレーション `database/migrations/2026_09_12_000000_shorten_users_name_to_100.php` で `users.name` を `VARCHAR(100)` へ変更した（既存マイグレーションは編集していない）。あわせて `StoreUserRequest`／`UpdateUserRequest` の `name` を `max:255` → `max:100` にした。DB設計書（`docs/db/users.html`）が `VARCHAR(100)` を正としており、`h_users.name` も100のため桁が揃う。
    - 確認結果: `php artisan migrate` 実行後、`SHOW COLUMNS` で `users.name = varchar(100)` / `h_users.name = varchar(100)` と一致を確認。101文字の氏名でユーザー登録すると「氏名は100文字以下で入力してください。」で弾かれ、履歴INSERTまで到達しないことを確認。
  - 次アクション: レビュー再確認

- 依頼No: RQ-7
  - 状態: 実装側対応済み
  - 対象: `app/Models/RolePermission.php:23`、`app/Models/UserRole.php:23`
  - 種別: 修正依頼（DB設計書との差異）
  - 問題: `public $timestamps = false;` により、`grant()`（`firstOrCreate`）実行時に `role_permissions.created_at` / `user_roles.created_at` が**常にNULL**になる。`docs/db/role_permissions.html` / `docs/db/user_roles.html` はいずれも `created_at 作成日時 TIMESTAMP` を定義しており、いつ付与されたかを保持する意図のカラムが機能していない。
  - 依頼: `updated_at`列が無いだけであれば、`$timestamps` は `true` のままにして `const UPDATED_AT = null;` を指定し、`created_at` のみEloquentに自動設定させる（`grant()`側で`now()`を手書きするより標準に沿う）。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: マイグレーションで `timestamp('created_at')->nullable()` として作成され、モデル側で値の設定が無いことを確認。
  - 実装側回答:
    - 対応要否: 対応する（レビューでのSonnet案を採用）
    - 対応不要理由:
    - 対応内容: `app/Models/RolePermission.php`・`app/Models/UserRole.php` の `public $timestamps = false;` を削除し、`const UPDATED_AT = null;` に置き換えた。`updated_at` 列が無いテーブルでも `created_at` だけが自動設定される。
    - 確認結果: `php artisan migrate:fresh --seed` 後、`role_permissions.created_at`・`user_roles.created_at` の両方に日時（例 `2026-09-12 08:58:08`）が入っていることを確認。従来はどちらもNULLだった。
  - 次アクション: レビュー再確認

- 依頼No: RQ-8
  - 状態: 実装側対応済み
  - 対象: `lang/ja/validation.php`（`attributes`セクション）、`app/Http/Requests/User/StoreUserRequest.php`、`app/Http/Requests/User/UpdateUserRequest.php`、`app/Http/Requests/Role/StoreRoleRequest.php`、`app/Http/Requests/Role/UpdateRoleRequest.php`
  - 種別: 修正依頼（コーディング規約：エラーメッセージの日本語化）
  - 問題: `.claude/coding-standards.md` は「新しいフィールドを追加した場合、`attributes` に日本語の表示名を追加すること」を求めているが、以下が未登録で英語のフィールド名がそのまま画面に出る。
    - `is_retired` / `is_staff` / `role_ids` / `role_ids.*` / `description` / `token`
    - 例: 対象外のロールIDを送った場合「選択されたrole_ids.0は無効です。」、ロールの説明が長すぎる場合「descriptionは255文字以下で入力してください。」
    - さらに `attributes.name => '氏名'` が全画面共通のため、**ロール登録画面のロール名エラーが「氏名は必須です。」と誤表示される**（規約違反であると同時に表示内容として誤り）。
  - 依頼: 不足分の`attributes`を追加し（`is_retired`＝退職フラグ、`is_staff`＝担当者計上、`role_ids`＝割り当てロール 等）、リソースごとに意味が変わる`name`・`description`は各FormRequestの`attributes()`（`StoreRoleRequest`等で`['name' => 'ロール名', 'description' => '説明']`）でオーバーライドする。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `lang/ja/validation.php` の`attributes`が`name`/`email`/`password`/`password_confirmation`の4件のみであることを確認。ルール別メッセージ（`required`/`in`/`max`/`confirmed`/`unique`等）は日本語化済み。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由:
    - 対応内容: `lang/ja/validation.php` の `attributes` に `description`（説明）・`is_retired`（退職フラグ）・`is_staff`（担当者としての計上）・`role_ids`／`role_ids.*`（割り当てロール）・`token`（トークン）を追加した。リソースによって意味が変わる `name` は、`StoreRoleRequest`／`UpdateRoleRequest` に `attributes()` を実装して「ロール名」で上書きしている（全画面共通の `attributes.name` は「氏名」のまま）。
    - 確認結果: 実際にバリデーションエラーを発生させて確認。ロール登録:「**ロール名**は必須項目です。」（従来は「氏名は必須です」）、「**説明**は255文字以下で入力してください。」（従来は「descriptionは…」）。ユーザー登録:「氏名は100文字以下で入力してください。」「メールアドレスには有効なメールアドレスを指定してください。」「パスワードは8文字以上で入力してください。」「選択された**割り当てロール**は無効です。」（従来は「role_ids.0」）。英語のフィールド名が露出する経路は解消した。
  - 次アクション: レビュー再確認

- 依頼No: RQ-9
  - 状態: 実装側対応済み
  - 対象: `routes/auth.php:12`（`throttle:6,1`）、`app/Http/Requests/Auth/LoginRequest.php`、`resources/views/errors/`（未作成）、`lang/ja/auth.php`（`throttle`）
  - 種別: 修正依頼（コーディング規約：エラーメッセージの日本語化）
  - 問題: 利用者に見える以下の経路で、Laravel標準の英語メッセージがそのまま出る。
    - ログイン試行超過: ルートミドルウェア`throttle:6,1`は**429エラーページ（英語）**を返すため、`lang/ja/auth.php` に用意済みの `'throttle' => 'ログイン試行回数が上限を超えました。…'` が使われない（このメッセージは`LoginRequest`側で`RateLimiter`を使う方式でのみ利用される）。
    - 権限不足（`Gate::authorize()`失敗）: 英語の403ページ。RQ-3の状態では通常操作で到達しうる。
    - 他社ユーザーのID直指定（`ensureSameCompany()`の`abort(404)`）: 英語の404ページ。
  - 依頼: ログイン試行制限を`LoginRequest`内の`RateLimiter`＋`auth.throttle`メッセージ方式に変更する（画面上にバリデーションエラーとして日本語表示される）。403/404/429は`resources/views/errors/{403,404,429}.blade.php` を用意して日本語化する。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `resources/views/errors/` が存在しないこと、`LoginRequest`に`ensureIsNotRateLimited()`相当の処理が無いことを確認。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由:
    - 対応内容: **エラーページ**: `resources/views/errors/` に `403`・`404`・`419`・`429`・`500` を新規作成し日本語表示にした。5ファイルに同じHTMLを重複させないよう、共通の枠は `resources/views/components/error-layout.blade.php` に切り出している（未ログインでも表示されるため `app-layout` ではなく独立した最小構成）。
      - **ログイン試行制限**: `routes/auth.php` の login POST から `throttle:6,1` を外し、`LoginRequest` に `ensureIsNotRateLimited()`／`throttleKey()` を実装して `RateLimiter` で制限する方式へ変更した。上限は従来と同じ6回/分で、超過時は `Lockout` イベントを発火させる。これにより、用意済みで未使用だった `lang/ja/auth.php` の `throttle` が画面上にバリデーションエラーとして表示される。
      - RQ-12で追加した `forgot-password`／`reset-password` の `throttle:6,1` はミドルウェアのまま残した（429ページが日本語になったため問題ない）。
    - 確認結果: 存在しないIDへのアクセスで「ページが見つかりません」（日本語404）を表示。誤ったパスワードで8回ログインすると、7回目から**画面上に**「ログイン試行回数が上限を超えました。57秒後にもう一度お試しください。」と表示される（従来は英語の429ページへ遷移していた）。
  - 次アクション: レビュー再確認

- 依頼No: RQ-10
  - 状態: 実装側対応済み
  - 対象: `resources/views/home.blade.php`
  - 種別: 修正依頼（デザイン規約／重複コード）
  - 問題: ログイン後トップだけが `x-app-layout` を使わず独自のHTML全文を持っている。
    - `.claude/design-standards.md`「ページ全体のレイアウトは左寄せにする」に反し `mx-auto`（中央寄せ）。
    - h1が`text-xl`（20px）で、タイポグラフィスケール（ページ見出し22px/700）から外れている。
    - ヘッダーのナビ（ユーザー管理／ロール管理／権限一覧＋ログアウトフォーム）が`components/app-layout.blade.php`と**完全に重複定義**されている。片方だけメニューを追加すると不整合になる（CLAUDE.md「重複コードの防止」にも該当）。
    - `partials.form-controls-style` を読み込んでいないため、この画面のログアウトボタンだけ`cursor: pointer`にならない。
  - 依頼: `home.blade.php` を `<x-app-layout>` 配下の本文のみに書き換え、ヘッダーの重複を解消する。合わせてページ見出し・余白を規約値（h1 22px/700、`padding: 32px 24px 64px 40px`）に揃える。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `home.blade.php` と `components/app-layout.blade.php` に同じ`@can`ナビ3件＋ログアウトフォームが重複していることを確認。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由:
    - 対応内容: `resources/views/home.blade.php` を独自の `<!DOCTYPE html>` 全文から `<x-app-layout>` 配下の本文だけに書き換えた。ヘッダーナビ（`@can` 3件＋ログアウトフォーム）の重複定義が解消し、`partials.form-controls-style` も自動的に適用される。あわせて余白を `pt-8 pr-6 pb-16 pl-10`、h1 を 22px/700 に揃え、ログイン情報をカード内の定義リスト表示にした。
    - 確認結果: `/home` のHTMLで h1 が `text-[22px] font-bold`、余白が `pt-8 pr-6 pb-16 pl-10` であること、ヘッダーナビの定義が**1箇所のみ**（app-layout由来）であることを確認。
  - 次アクション: レビュー再確認

- 依頼No: RQ-11
  - 状態: 対応不要承認済み
  - 対象: `resources/views/auth/login.blade.php`、`resources/views/auth/forgot-password.blade.php`、`resources/views/auth/reset-password.blade.php`、`resources/views/components/guest-layout.blade.php:14-17`
  - 種別: 修正要否確認（デザイン規約）
  - 問題: 認証画面が`.claude/design-standards.md`の複数の規約から外れている。`users/form.blade.php`等の業務画面は規約通りに実装済みのため、認証画面のみBreeze標準スタイルのまま未調整と見られる。
    - ボタン色: 配色一覧に「ログイン」「リセットリンク送信」「パスワードを再設定する」という用途が無いまま、青（＝検索ボタンの色）を流用している。規約は「一覧に無い色を独自判断で使わない／未定義の種別は一覧へ追記してから決める」と定めている。
    - コントロール高さ: 36px（`h-9`）が未適用で`py-2`のpadding依存。入力項目も高さ指定なし。
    - タイポグラフィ: h1が`text-xl font-semibold`（20px/600。規約は22px/700）、ラベルが`text-sm font-medium`（14px/500。規約は13px/600）。
    - 罫線色: `border-gray-300`のまま（規約は実画面で`#c0c4cc`）。
    - 必須項目マーカー: メール・パスワード欄に赤`*`が無い。
    - レイアウト: `guest-layout`が画面中央寄せで、「左寄せにする」規約と一見矛盾する（単一カードのみのログイン画面という性質上、意図的な例外の可能性がある）。
    - なお、coding_planフェーズ2の「000のS2画面パターンは適用しない単純フォーム」は**検索・一覧の画面パターン**についての記述であり、ボタン色・高さ等の全体規約まで適用外とする根拠にはなっていない。
  - 依頼: 認証画面を規約適用対象とするかを確定する。適用する場合は`design-standards.md`のボタン色一覧へ「ログイン／送信系」の用途と色を追記したうえで、色・高さ・タイポグラフィ・罫線色・必須マーカーを業務画面に揃える。中央寄せを意図的な例外として維持する場合も含め、適用外とする範囲と理由を`design-standards.md`に明記する。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: 3画面とも`bg-blue-600 … py-2`のボタン、`border-gray-300`の入力欄、`text-xl`のh1であること、`guest-layout`が`flex items-center justify-center`で中央寄せであることを確認。
  - 実装側回答:
    - 対応要否: 対応不要（方針(b)＝認証画面を規約の適用対象外とする）
    - 対応不要理由: ユーザー判断。認証画面は業務画面と性質が異なる単一フォーム画面で、一覧・検索・詳細といった業務画面の構成要素を持たない。Laravel標準（Breeze相当）のスタイルをそのまま使い、実装・保守の手間を掛けない方針とする。
    - 対応内容: コードは変更していない。`.claude/design-standards.md` の冒頭（「ボタンの色は…」の直前）に **「適用範囲（認証画面は対象外）」** セクションを新設した。対象外の画面（`auth/login`・`auth/forgot-password`・`auth/reset-password`・`components/guest-layout`）、対象外とする規約の範囲（ボタン色・コントロール高さ・タイポグラフィ・必須項目表示・罫線色・左寄せレイアウト・max-width）、理由、レビュー時の確認観点を明記。認証後の画面（`app-layout`を使う画面）は従来どおりすべて規約の対象であることも併記した。
    - 確認結果: 規約ファイルへの追記のみで、画面の挙動・見た目に変更は無い。次回レビュー以降、認証画面のスタイル差異が指摘されないことで確認できる。
  - 次アクション: レビュー再確認

- 依頼No: RQ-12
  - 状態: 実装側対応済み
  - 対象: `app/Http/Controllers/Auth/PasswordResetLinkController.php:24-34`、`app/Http/Controllers/Auth/NewPasswordController.php:52-56`、`routes/auth.php`
  - 種別: 修正要否確認（セキュリティ）
  - 問題: パスワードリセットで送信結果をそのまま画面に出しているため、**アカウントの存在・状態を列挙できる**。
    - 未登録メール／`is_active=false`（退職者）／削除済みのメール → 「このメールアドレスのユーザーが見つかりません。」
    - 登録済み・在籍中のメール → 「パスワード再設定用のメールを送信しました。」
    - この差分により、第三者が特定メールアドレスの在籍有無を判別できる。
    - さらに`forgot-password`のPOSTには`throttle`が無く（ログインPOSTには`throttle:6,1`あり）、総当たりでの列挙・メール送信の乱発が可能。
  - 依頼: 存在有無・在籍状況によらず応答を統一する方式に変更するか、リスクを許容する場合はその根拠（社内利用限定である等）を明示する。いずれの場合も`forgot-password`のPOSTに`throttle`を追加する。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `Password::sendResetLink()`の戻り値が`RESET_LINK_SENT`以外のとき`trans($status)`をそのまま`ValidationException`にしていることを確認。
  - 実装側回答:
    - 対応要否: 対応する（方針(a)＝メッセージ統一＋throttle追加）
    - 対応不要理由:
    - 対応内容:
      - `lang/ja/passwords.php` の `'sent'` を「入力されたメールアドレスが登録されている場合、パスワード再設定用のメールを送信しました。」へ変更し、断定しない文言にした。
      - `PasswordResetLinkController::store()` から `ValidationException` を除去し、送信可否にかかわらず `trans('passwords.sent')` を返すようにした。`RESET_THROTTLED`（再送制限中）も同じ表示にしている。「制限中」と出ること自体がアカウントの存在を示すため。未使用になった `ValidationException` のimportも削除した。
      - `routes/auth.php` の `forgot-password` POST と `reset-password` POST に `throttle:6,1` を追加（`login` POSTと同設定）。前者は列挙とメール乱発、後者はリセットトークンの総当たりへの対策。
      - `NewPasswordController` のメッセージは統一していない。リセットリンクを持つ利用者向けの画面で、「トークンが無効」を伝えないと次の行動が取れないため。
    - 確認結果: 開発サーバーへHTTPリクエストを送って検証。
      - 在籍ユーザー／未登録メール／別の未登録メールの3パターンすべてで **HTTP 302・同一の文言**（「登録されている場合、パスワード再設定用のメールを送信しました。」）が返ることを確認。応答から実在判定ができない。
      - 一方で送信自体は正しく動作し、`storage/logs/laravel.log` に出力されたメールの宛先は `admin@example.com`（実在ユーザー）のみ。未登録アドレス宛の送信は発生していない。
      - `/forgot-password` を連続送信すると **4回目以降が429**（直前の検証で3回消費していたため、6回/分の上限どおり）。
      - **補足（本RQ外の新規発見）**: リセットメールの件名が英語（`Subject: Reset your password`）のままだった。`.claude/coding-standards.md` は「メール本文」も日本語化の対象としているため規約違反にあたるが、本RQの範囲外のため未対応。別途RQ化が必要。
  - 次アクション: レビュー再確認

- 依頼No: RQ-13
  - 状態: 実装側対応済み
  - 対象: `app/Http/Controllers/RoleController.php`（`update` / `destroy`）、`app/Models/Role.php`（グローバルスコープ）
  - 種別: 仕様確認（セキュリティ）
  - 問題: Roleのグローバルスコープが `company_id = 自社 OR company_id IS NULL` のため、**任意の会社の`role.update`/`role.delete`保持者が、全社共通ロール（シーダー投入の「システム管理者」等）を編集・削除できる**。全社共通ロールは他社ユーザーにも付与されているため、A社の管理者が共通ロールから権限を剥奪するとB社の利用者の権限まで失われる（ロール削除時はSoftDeletesにより全社で一斉に権限が消える）。
    - coding_planフェーズ4に「編集・権限の割り当て・削除は全社共通ロールも含めて通常通り可能とする」と確定記載があるため、**仕様通りの挙動**ではある。ただし002以降で複数会社が同居した時点で影響が全社に及ぶため、意図の確認をしたい。
  - 依頼: 全社共通ロールに対する編集・削除を、(a) 現行通り全社の管理者に許可する、(b) 参照のみ（または権限割り当て変更のみ）に制限する、(c) 特定会社・特別な権限コードでのみ許可する、のいずれとするか確定し、design.htmlへ記載する（書き戻しはフェーズ5で実施）。
  - 修正不要と判断する場合:
    - 根拠を明示してください（coding_planフェーズ4の確定記載を根拠にする場合は、複数会社が同居した際の影響を許容する旨も併記してください）
  - レビュー確認:
    - 初回: `RoleController::update()`/`destroy()` にcompany_idによる制限が無く、Roleのグローバルスコープが NULL を含めていることを確認。
  - 実装側回答:
    - 対応要否: 対応する（方針(c)＝権限の割り当て変更は可、削除は不可）
    - 対応不要理由:
    - 対応内容:
      - `RoleController::destroy()` の冒頭に、`company_id` が NULL のロール（全社共通ロール）の削除を拒否する判定を追加した。拒否時は詳細画面へリダイレクトし、`session('error')` で「全社共通ロールは削除できません。権限の割り当て変更のみ可能です。」を表示する。
      - `abort(403)` ではなくリダイレクト＋日本語メッセージにしたのは、403の標準エラーページが英語のままである（RQ-9が未対応）ため、そちらの対応状況に依存させないため。
      - `resources/views/roles/show.blade.php` で、全社共通ロールのときは削除ボタンと隠し削除フォームを出力しないようにした（サーバー側判定と二重の防御）。
      - 編集・権限の割り当ては従来どおり可能なまま（決定(c)）。coding_planフェーズ4の「編集・権限の割り当て・削除は全社共通ロールも含めて通常通り可能」のうち、**削除のみ**を制限する変更になるため、フェーズ5で`design.html`へ反映が必要。
      - エラー表示のために `resources/views/components/alert.blade.php` を新設した（下記「共通化」参照）。
    - 確認結果: 開発サーバーへHTTPリクエストを送って検証。
      - 全社共通ロール `/roles/1` の詳細に**削除ボタンが出力されない**ことをHTML上で確認。
      - 有効なCSRFトークンを付けて `/roles/1` へ直接DELETEを送信 → 302で詳細へ戻り、「全社共通ロールは削除できません。権限の割り当て変更のみ可能です。」が表示され、`/roles/1` は200のまま（削除されていない）。
      - 同じ全社共通ロールに対する**編集は従来どおり成功**（ロール名と権限5種を保存 → 302で詳細へ、「ロールを更新しました。」が表示）。検証で変更したロール名は `システム管理者` に復元済み。
  - 次アクション: レビュー再確認

- 依頼No: RQ-14
  - 状態: 実装側対応済み
  - 対象: `app/Http/Controllers/UserController.php`（`update` / `destroy`）
  - 種別: 修正要否確認
  - 問題: 自分自身に対する「退職フラグON」「削除」「`user.update`権限を持つロールの剥奪」を防ぐガードが無い。初期管理者が自分を退職扱いにするとログインできなくなり、UIからの復旧手段が無い（`is_active=false`はパスワードリセットも拒否されるため、DB直接操作かシーダー再実行が必要）。
  - 依頼: 自分自身の無効化・削除を禁止する（またはUI上で警告・確認を出す）か、最後の`user.update`保持者を失う操作を禁止するかを確定する。開発初期のため対応不要とする判断もあり得る。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `destroy()`/`update()` に自分自身を除外する条件が無いことを確認。
  - 実装側回答:
    - 対応要否: 対応する（方針(a)＝自分自身の無効化・削除を禁止）
    - 対応不要理由:
    - 対応内容:
      - `UserController::update()`: 対象が自分自身かつ「退職済み」がONの場合、保存せず編集画面へリダイレクトし「自分自身を退職扱いにはできません。…」を表示する。
      - `UserController::destroy()`: 対象が自分自身なら削除せず詳細画面へリダイレクトし「自分自身は削除できません。…」を表示する。`Request` を引数に追加して `$user->is($request->user())` で判定している。
      - `resources/views/users/show.blade.php`: 自分自身のときは削除ボタンと隠し削除フォームを出力しない。
      - `resources/views/users/form.blade.php`: 自分自身のときは「退職済み」チェックボックスを `disabled` にし、「自分自身は退職扱いにできません（ログインできなくなるため）。」の注記を添える。
      - `resources/views/components/checkbox-field.blade.php` に `disabled` プロップを追加した（`@disabled()` をinputへ適用し、ラベルを半透明＋`cursor-not-allowed`にする）。disabledのチェックボックスはPOSTされないため、サーバー側では常にOFF扱いになる。UIでの無効化は誤操作を減らす補助であり、可否判定はコントローラー側を正とする旨をコンポーネントにコメントとして残した。
    - 確認結果: 開発サーバーへHTTPリクエストを送って検証。
      - 自分自身（admin, id=1）の詳細に**削除ボタンが出力されない**。有効なCSRFトークンで直接DELETEを送っても302で戻り「自分自身は削除できません。…」が表示され、`/users/1` は200のまま。
      - 編集画面の該当inputが `<input type="checkbox" name="is_retired" value="1"  disabled>` になっており、注記も表示されている。
      - `is_retired=1` を付けて直接PUTを送っても保存されず「自分自身を退職扱いにはできません。…」が表示される。DB上も `admin.is_active = true` のままであることを確認。
      - **回帰**: 他人に対しては従来どおり動作する。検証用ユーザーを新規作成 → 退職フラグON（詳細に「退職」バッジ）→ 削除（一覧へ302、以後404）まで成功。検証用ユーザーは履歴（`h_users`／`h_user_roles`）も含めて削除済み。
      - **未対応の残課題**: 決定(a)は「無効化・削除の禁止」であり、**自分自身からのロール剥奪は禁止していない**。剥奪すると全画面403になり自力復旧できない点は残る。必要なら別途対応が必要。
  - 次アクション: レビュー再確認

- 依頼No: RQ-15
  - 状態: 実装側対応済み
  - 対象: `resources/views/users/index.blade.php`、`resources/views/roles/index.blade.php`（一覧の「詳細」ボタン）
  - 種別: 修正要否確認（デザイン規約）
  - 問題: 一覧の操作列のボタンがラベル「詳細」・グレー（＝詳細画面へ遷移する色）だが、実際の遷移先は`users.edit`/`roles.edit`（編集フォーム）。規約では「緑＝編集画面へ遷移するボタン」と定めている。specが詳細と入力フォームを同一画面としているための境界ケース。
  - 依頼: (a) 現状通り「詳細」グレーのままとし、`design-standards.md` に「詳細と編集が同一画面の場合はグレー・詳細表記とする」というルールを追記する、(b) ラベルと色を編集（緑）に合わせる、のどちらかに揃える。RQ-3で参照専用表示を入れる場合は、権限に応じて表記・色を切り替える案もある。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: 両一覧の操作列が `bg-[#565d6b]`（グレー）＋ラベル「詳細」で`edit`ルートへリンクしていることを確認。
  - 実装側回答:
    - 対応要否: 対応する（RQ-3の詳細画面新設により解消）
    - 対応不要理由:
    - 対応内容: RQ-3で詳細画面を新設したため、一覧の「詳細」ボタンの遷移先を `*.edit` → `*.show` に変更した。ラベル「詳細」・グレーのままで、design-standardsの「グレー＝詳細画面へ遷移するボタン」と実態が一致する。あわせて詳細画面の「編集」ボタンを規約どおり緑（`#16a34a`。`docs/mock-common.css` の `.btn-green` と同値）にしたため、「緑＝編集画面へ遷移するボタン」も満たしている。規約側の追記（案(a)）は不要になった。
    - 確認結果: 一覧のHTMLで操作列のリンク先が `/users/{id}`・`/roles/{id}` になっていること、詳細画面の「編集」が `bg-[#16a34a]` で `/users/{id}/edit` を指すことを確認。
  - 次アクション: レビュー再確認

- 依頼No: RQ-16
  - 状態: 対応不要回答済み
  - 対象: `app/Models/Concerns/HasOptimisticLock.php`、coding_planフェーズ1の「対象」記載
  - 種別: 仕様確認
  - 問題: coding_planフェーズ1は排他制御ヘルパーの雛形を `app/Support/` 配下に用意するとしているが、実装は `app/Models/Concerns/HasOptimisticLock.php`（トレイト）に配置されており、`app/Support/` ディレクトリ自体が存在しない。中身が雛形のみで003から実装する点は計画通り。
  - 依頼: 配置を`Concerns/`にした理由（他のトレイトと一貫させる等）を明示し、coding_plan側の記載をこの配置に合わせて更新するか、計画通り`app/Support/`へ移すかを判断する。003で参照する側の前提になるため、どちらかに確定させること。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `app/` 配下は `Enums` / `Http` / `Models` / `Providers` のみで `Support` が存在しないことを確認。機能的な問題ではなく配置の差異のみ。
  - 実装側回答:
    - 対応要否: 対応不要（方針(a)＝実装の配置 `app/Models/Concerns/` で確定）
    - 対応不要理由: ユーザー判断。`HasOptimisticLock` はEloquentモデルに `use` されるトレイトであり、同じ性質の `BelongsToCompany`・`HasHistoryLog` が既に `app/Models/Concerns/` にある。3つが同じ場所に並ぶほうが自然で、002以降も `use App\Models\Concerns\...` の1パターンで済む。`app/Support/` は通常モデルに依存しない汎用クラス（日付計算・金額フォーマット等）の置き場であり、トレイトだけをそこへ置く理由が無い。これは実装の誤りではなく、計画時の想定より適切な配置を実装時に選んだケースと判断する。
    - 対応内容: コード変更なし。003で楽観ロックを実装する際、バージョン比較のロジックがモデルの責務を超えると判断した時点で `app/Support/` へサービスクラスを切り出せばよく、現時点で決め打ちする必要はない。この配置は`design.html` の `#foundation` へ記載する（フェーズ5）。
    - 確認結果: 変更が無いため検証対象なし。
  - 次アクション: レビュー再確認

- 依頼No: RQ-17
  - 状態: 実装側対応済み
  - 対象: `app/Providers/AppServiceProvider.php:27-29`（`Gate::before()`）、`bootstrap/app.php`（ミドルウェア）
  - 種別: 修正依頼（セキュリティ）
  - 問題: ログイン中のユーザーが後から退職（`is_active=false`）扱いになっても、**既存セッションでは操作を継続できる**。新規ログインは`LoginRequest::authenticate()`の`is_active=true`条件で防げるが、リクエスト毎に再チェックする仕組みが無い。退職手続きをしても、そのユーザーがブラウザを開いたままなら受注登録等の操作を続けられる。
    - 補足: `deleted_at`（ソフトデリート）については、UserモデルのSoftDeletesグローバルスコープが`EloquentUserProvider::retrieveById()`にも効くため、削除された時点で自動的にセッションが無効化される。**再チェックが必要なのは`is_active`のみ**。
  - 依頼: 認証済みルート共通のミドルウェア（`Auth::user()->is_active`が偽ならログアウトしてログイン画面へ戻す）を追加するか、`Gate::before()`で`is_active`を判定する。ミドルウェア方式のほうが、認可判定を伴わない画面（`/home`等）もカバーできるため推奨。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `Gate::before()`が`hasPermission()`のみを見ており、`bootstrap/app.php`にも共通のアクティブ判定ミドルウェアが登録されていないことを確認。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由:
    - 対応内容: `app/Http/Middleware/EnsureUserIsActive.php` を新規作成し、`bootstrap/app.php` で `web` ミドルウェアグループへ追加した。リクエストごとに `is_active` を再確認し、falseならログアウト＋セッション破棄のうえログイン画面へリダイレクトする。メッセージは `lang/ja/auth.php` に追加した `inactive` を使い、`resources/views/auth/login.blade.php` に `session('error')` の表示を追加した。
      - `deleted_at`（ソフトデリート）はUserモデルのSoftDeletesグローバルスコープが `EloquentUserProvider::retrieveById()` にも効き、削除時点で自動的にセッションが無効になるため対象外とした（レビュー指摘の補足どおり）。
    - 確認結果: ログイン中のadminを別経路で `is_active=false` にした直後のリクエストで、`/home` が302でログイン画面へ遷移し「このアカウントは無効化されました。管理者にお問い合わせください。」が表示されることを確認。同セッションでの `/users` も302（未認証）になり、セッションが破棄されている。確認後 `is_active=true` に復元済み。
  - 次アクション: レビュー再確認

- 依頼No: RQ-18
  - 状態: 実装側対応済み
  - 対象: `app/Models/Role.php`（`$fillable`）、`app/Models/User.php`（`#[Fillable]`属性）
  - 種別: 修正要否確認（セキュリティ）
  - 問題: `Role::$fillable` に `company_id` が、`User` の `#[Fillable]` に `company_id`・`is_active` が含まれている。現状のコントローラーはリクエストから`company_id`を受け取らず個別代入しているため実害は無いが、将来`fill($request->all())`等の一括代入へ書き換えられた場合、**リクエストで任意の`company_id`を指定して他社ロール・他社ユーザーを作成できてしまう**潜在的なMass Assignmentリスクがある。002以降で同じモデルを扱うコードが増えるため、早い段階で塞いでおく価値がある。
  - 依頼: `company_id`（およびUserの`is_active`）を`fillable`から外し、コントローラー側で個別に設定する運用へ統一するか、現状の運用で問題ないと判断する根拠を示す。RQ-2でスコープ方式を確定する際に併せて判断するとよい。
  - 修正不要と判断する場合:
    - 根拠を明示してください
  - レビュー確認:
    - 初回: `RoleController::store()`・`UserController::store()` とも属性を1つずつ代入しており、現時点で`$request->all()`を渡している箇所は無いことを確認（現状は安全）。
  - 実装側回答:
    - 対応要否: 対応する
    - 対応不要理由:
    - 対応内容: `Role::$fillable` から `company_id` を、`User` の `#[Fillable]` から `company_id` と `is_active` を外した。将来 `fill($request->all())` へ書き換えられても、リクエスト由来の値で所属会社や有効/無効を書き換えられない。
      - 両コントローラーは属性を1つずつ代入しているため影響なし。`UserFactory` も `Factory::make()` が `Model::unguarded()` 内で実行される（`vendor/.../Factories/Factory.php:525`）ため影響なし。
      - `RoleSeeder` は `firstOrCreate(['name' => ..., 'company_id' => null], ...)` の生成側が `fill()` を通るため影響を受ける。検索と代入を分けた `sharedRole()` プライベートメソッドへ書き換え、`company_id` を明示的に代入する形にした（結果がNULLになるのを偶然に頼らない）。
    - 確認結果: `php artisan migrate:fresh --seed` が最後まで通り、全社共通ロール3件がいずれも `company_id = NULL` で作成されることを確認。ユーザー・ロールの新規作成と編集も従来どおり動作（全10画面が200、保存・削除も成功）。
  - 次アクション: レビュー再確認

## コーディング規約チェック
- `.claude/coding-standards.md`「エラーメッセージは常に日本語にする」: **指摘あり**（RQ-8：`attributes`不足と`name`の表示名衝突、RQ-9：403/404/429の英語標準ページと未使用の`auth.throttle`）。ルール別メッセージ本体（`required`/`in`/`max`/`confirmed`/`unique`等）と`lang/ja/auth.php`・`lang/ja/passwords.php`は日本語化済みで問題なし。`APP_LOCALE=ja` / `APP_FALLBACK_LOCALE=en` も規約通り。フェーズ1（DB・モデル・シーダー層）は利用者向けメッセージが無く対象外。
- `.claude/design-standards.md`
  - ボタンの色: **指摘あり**（RQ-11：認証画面のボタンが色一覧に未定義の用途、RQ-15：一覧「詳細」ボタンの色と遷移先の関係）。業務画面（users/roles）の検索＝青・新規追加＝オレンジ・保存＝赤・削除＝黒・キャンセル＝グレーは規約通り。
  - ポインターカーソル: 業務画面・認証画面は`partials/form-controls-style.blade.php`の適用範囲内で問題なし。**home.blade.phpのみ未読込**（RQ-10）。
  - コントロールの高さ: 業務画面は入力36px（`h-9`）・ボタン36px・バッジ28px（`h-7`）で規約通り。**認証画面は`py-2`依存**（RQ-11）。
  - タイポグラフィスケール: 業務画面はh1 22px/700、セクション見出し15px/700、本文14px、ラベル13px/600、注記12px、バッジ12px/600で規約通り。**home.blade.phpのh1が20px**（RQ-10）、**認証画面のh1が20px/600・ラベルが14px/500**（RQ-11）。
  - 必須項目の`*`: users/roles のフォームは`name`/`email`/`password`（新規時）に赤`*`（`#b91c1c`）付き、検索条件には無しで規約通り。**認証画面のみ未対応**（RQ-11）。
  - チェックボックスの横並び・フルカスタムデザイン・`<label>`包み込み: 全画面で`appearance: none`のカスタム描画、`<label>`の子要素配置、`flex flex-wrap gap-4`の横並びが守られている。個別の`h-4 w-4`上書きも無し。問題なし。
  - 左寄せレイアウト・余白: users/roles/permissions は `pt-8 pr-6 pb-16 pl-10`（32/24/64/40）で規約通り。**home.blade.phpが中央寄せ**（RQ-10）、**認証画面（guest-layout）の中央寄せは意図的な例外か要確認**（RQ-11）。
  - 画面種別ごとのmax-width: 一覧＝1080px、詳細・入力フォーム＝860pxで規約通り。問題なし。
  - 罫線色: 業務画面は`#c0c4cc`で規約通り。**認証画面は`border-gray-300`**（RQ-11）。

## セキュリティチェック
- 認可境界: **指摘あり**（RQ-2：company_idスコープの自動化、RQ-3：更新権限が無くても編集UIが操作可能に見える、RQ-13：全社共通ロールへの他社からの編集・削除、RQ-17：退職後の既存セッション継続）。以下は問題なし。
  - ID直指定: `UserController` の `edit`/`update`/`destroy` はいずれも `ensureSameCompany()` で他社ユーザーを404にしている。Roleはグローバルスコープによりルートモデルバインディング時点で他社ロールが404になる。
  - 複数経路の一致: 一覧（`forCurrentCompany()`）・詳細（`ensureSameCompany()`）・ロール選択肢（`Role::pluck()`＋グローバルスコープ）・`role_ids`のバリデーション（`Rule::in(Role::pluck('id'))`）がすべて同じ絞り込み条件で、他社ロールの割り当てもバリデーションで弾かれる。
  - 権限判定の一元化: `Gate::before()`（`AppServiceProvider`）に集約され、コントローラー・Bladeとも`role`名の直接比較は無い（spec S2準拠）。未定義abilityは`Gate::before`がnullを返すため拒否される。
  - ログイン制限: `is_active=false`（退職）は`Auth::attempt()`のWHERE条件、`deleted_at`はSoftDeletesのグローバルスコープで除外され、いずれも新規ログイン不可（coding_planフェーズ2・3の注意点通り）。既存セッションの扱いはRQ-17。
- SQLインジェクション: 問題なし。`DB::raw()`/`whereRaw()`/`selectRaw()`の使用は0件。`like`検索も`where('name','like',"%{$name}%")`でバインディング経由。`HasHistoryLog`の`DB::table($table)->insert()`もテーブル名はモデル側の固定値で、値はすべてバインディング。
- Mass Assignment: **潜在リスクの指摘あり**（RQ-18：`fillable`の`company_id`・`is_active`）。現状は`$request->all()`を`fill()`/`create()`へ渡している箇所が無く、コントローラーは属性を1つずつ代入しているため実害なし。`company_id`はリクエストから受けず`Auth::user()->company_id`を強制設定している。中間テーブル・シーダーも個別代入で問題なし。
- XSS: 問題なし。`resources/views/` 配下に`{!! !!}`（unescaped出力）は0件。
- CSRF: 問題なし。`bootstrap/app.php`にCSRF除外設定は無く、状態変更を伴う全フォーム（login/logout/forgot/reset/users・rolesのstore・update・destroy）に`@csrf`がある。削除はhiddenフォーム＋`@method('DELETE')`。
- ファイルアップロード: 対象外（001にアップロード機能は無い）。
- 機密情報露出: **指摘あり**（RQ-12：パスワードリセットでのアカウント列挙）。以下は問題なし。
  - `User`に`#[Hidden(['password','remember_token'])]`と`'password' => 'hashed'`キャストが設定済み。
  - `h_users`のスナップショットに`password`を含めていない（`historySnapshot()`のコメント通り、DB設計書準拠）。
  - パスワードの画面表示・ログ出力は無し。`DatabaseSeeder`の初期パスワード（`password`）は開発用の既知値だが、`APP_ENV=local`・`MAIL_MAILER=log`の開発環境前提。本番相当環境を作る際に変更が必要である旨をコメントへ追記しておくと安全。

## 一般コードチェック
- `User::hasPermission()` が`Gate::before`から呼ばれるたびに`exists()`クエリを発行する。app-layoutの`@can`3件＋コントローラーの`Gate::authorize`で1リクエストあたり4〜6回のクエリになる。リクエスト内でのメモ化（付与権限名を一度だけ`pluck()`して保持する等）を推奨。002以降で`@can`が増えるほど効いてくる。
- `database/seeders/RoleSeeder.php` の冒頭コメントが「spec Q1未確定のため、フェーズ4で方針が固まり次第この初期値も見直す」のまま。Q1はフェーズ4で解消済み（全社共通ロールはシーダー経由のみ）のため、確定内容へ更新する（フェーズ5と併せて対応可）。
- coding_planフェーズ1の注意点「既存の`0001_01_01_000000_create_users_table.php`（Laravel標準）は変更せず」に反し、同ファイルへ`->comment()`が追加されている（`git diff`で6行）。実害は小さいが計画との差異のため、注意点側を更新するか変更を戻すかを整理する。RQ-6の対応時に併せて判断できる。
- `docs/spec/001_auth_permission_base/coverage_check.md` が新規追加されているが、coding_plan・specのどのフェーズの成果物にも記載が無く、spec一式の命名規則（`{NNN}_{n}_{種別}_{slug}.md`）からも外れている。意図的な補助資料であれば問題ないが、置き場所・扱いを整理しておくとよい。

## 確認範囲
- フェーズ5（仕様書同期）: 対象外。他フェーズの確定後に実施予定のため。
- **フェーズ5への申し送り（2026-09-12 実施済み）**: 下記の申し送りに沿ってフェーズ5を実施し、`design.html` の4セクション（`#screens` / `#authorization` / `#foundation` / `#open-questions`）を更新済み。`#screens` を対象に含めること・ログイン試行制限とパスワードリセット応答を仕様として記載すること・モックHTMLは変更しないことは、実施前にユーザー承認を得た。coding_plan・spec・issuesは方針どおり未変更。
- （以下は申し送り当時の記録）coding_planのフェーズ5は「対象」を `design.html` の `#foundation` / `#authorization` / `#open-questions` の3セクションと定めているが、**`#screens` への反映も必要**。RQ-3対応で画面構成を変更したため（詳細画面`users/show`・`roles/show`を新設、`edit`の認可を更新権限へ変更、削除ボタンを詳細画面へ移設、一覧の「詳細」ボタンの遷移先を`*.show`へ変更）。`create-coding-plan-55` の「仕様書同期フェーズ（最終フェーズ）」が定める「更新する節は、specの変更仕様が対応する正本の節に限定する」に照らすと、spec S1（画面一覧）が対応する `#screens` は同期対象に含まれる。
  - coding_plan本文は「その変更回の記録」として書き換えない方針をユーザーと合意済み（2026-09-12）。フェーズ5実施時に、`implement-by-coding-plan-55` の「仕様更新フェーズの特則」に従って修正箇所の洗い出し一覧を提示し、その場で `#screens` を含めてよいかユーザーの承認を得る運用とする。
  - フェーズ5で反映すべき確定内容（RQ対応で確定したもの）: RQ-2（company_idスコープをグローバルスコープ化・Userの再入ガード）／RQ-3（詳細画面の分離）／RQ-4（チェックボックス共通コンポーネント）／RQ-15（ボタン色と遷移先の整合）／**RQ-12（パスワードリセットの応答統一とthrottle）／RQ-13（全社共通ロールは削除不可。coding_planフェーズ4の「削除も通常通り可能」から変更）／RQ-14（自分自身の無効化・削除を禁止）／RQ-16（排他制御ヘルパーの配置は `app/Models/Concerns/`）**。残るRQの対応内容も順次追加すること。
  - `#screens` に加えて **`#authorization` にも反映が必要**: RQ-3で`edit`の認可を更新権限へ変更し、RQ-13・RQ-14で操作可否の条件（全社共通ロールの削除不可・自分自身の無効化不可）が増えたため。
  - なお RQ-11 の対応（認証画面をデザイン規約の対象外とする）は `.claude/design-standards.md` 側で完結しており、`design.html` への反映は不要。
- 比較基準: spec（S0〜S4・横断注意・実装計画への引き継ぎメモ）、coding_plan（フェーズ1〜4の対象・変更・注意点・完了条件・確認観点）、`.claude/coding-standards.md`、`.claude/design-standards.md`、および常時適用のセキュリティ確認観点。
- コード側の確認対象: 作業ツリー差分（`git status`のM/??）のうち001に関係するもの全件＝`app/`（Enums・Models・Concerns・Controllers・Requests・Providers）、`database/migrations/`、`database/seeders/`、`routes/`、`resources/views/`、`lang/ja/`、`bootstrap/app.php`、`config/database.php`。
- 対象を広げた理由: フェーズ指定が無かったため、仕様書同期フェーズを除くフェーズ1〜4すべてを対象とした。DB設計書（`docs/db/users.html`・`roles.html`・`permissions.html`・`role_permissions.html`・`user_roles.html`）は、specが「対象テーブルの詳細カラムは`docs/db/`を正とし本specでは転記しない」と定めているため、桁・制約の照合根拠として参照した（RQ-6・RQ-7）。
- 統合の経緯: 2つのレビュー結果を突き合わせ、同一論点は1つのRQへ集約した。判定が対立した項目（一方が問題なしとし他方が指摘した箇所）は無い。RQ-7の修正方法はSonnet版の案（`const UPDATED_AT = null;`）を採用。RQ-17はSonnet版の指摘から`deleted_at`部分（SoftDeletesのグローバルスコープにより自動でセッション無効化されるため再チェック不要）を除いて記載した。
- 実機（ブラウザ）確認は本スキルの対象外のため未実施。RQ-4（old()によるチェックボックス復活）・RQ-5（新規作成時のバッジ）・RQ-17（退職後のセッション継続）は`verify-by-dusk-55`での実機確認と相性がよい。
