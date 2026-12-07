## 検証全体像
- 対象coding_plan: `docs/spec/001_auth_permission_base/changes/001_20260905/001_4_coding_plan_001_auth_permission_base.md`
- 対象フェーズ: フェーズ1〜4（フェーズ5は仕様書の更新のみで画面を持たないため対象外）
- テストケース: `docs/spec/001_auth_permission_base/changes/001_20260905/001_7_dusk_testcase_001_auth_permission_base.md`
- 実行日: 2026-09-12
- 実行コマンド: `php artisan dusk`
- 結論: **全項目確認済み（24件すべてPASS）**
- 証跡スクリーンショット: 取得しない
- 件数:
  - A群（今回の修正で動作が変わる部分）: PASS 16 / FAIL 0 / SKIPPED 0
  - B群（デグレ確認）: PASS 8 / FAIL 0 / SKIPPED 0
- 後始末: 検証用に作成したユーザー・ロールは履歴テーブル（`h_users` / `h_roles` / `h_user_roles` / `h_role_permissions`）を含めて削除済み。A-12で一時的に書き換えた全社共通ロールの説明も元に戻した。実行後の状態は users=1 / roles=3 / permissions=9 / user_roles=1 / role_permissions=9 で、検証前と同一。`admin@example.com` は `is_active=true` のまま。

## テストファイル
- 新規作成:
  - `tests/Browser/AuthPermissionBaseTest.php`（A-1〜A-16・B-1〜B-8 の24メソッド）
  - `tests/Browser/Concerns/LogsInAsAdmin.php`（管理者ログイン・ログアウト・セッション初期化・試行回数リセット）
- 削除: `tests/Browser/ExampleTest.php`（`dusk:install` が生成した雛形のため）

## 実行環境
- Laravel Dusk v8.6.0 / ChromeDriver 152.0.7977.82（実行中のChrome 152に合わせて更新）
- 対象アプリ: `http://localhost:8000`（`APP_URL` と一致）
- `phpunit.dusk.xml` はDuskが実行時に自動生成・自動削除するため事前作成していない
- 失敗時のスクリーンショット・ページソース・コンソールログはDusk標準機能で自動保存される（スキルが前提とする `CapturesFailureArtifacts` トレイトは不要だったため作成していない）

## フェーズ1: DB構造・共通スコープ・認可の一元化
- 完了条件: 「User/Role/Permissionモデルにcompany_idスコープ・`HasHistoryLog`・SoftDeletesが適用されている」
  - 対応テスト: `AuthPermissionBaseTest::test_a15_other_company_user_is_hidden`（A-15）
  - 結果: **PASS**
  - 備考: 別会社（company_id=999）のユーザーを投入し、一覧に出ないこと・詳細をID直指定しても「ページが見つかりません」になることを確認。
- 完了条件: 「`$user->can('任意の権限コード')`がGate::before()経由で判定できる」
  - 対応テスト: `test_a2_view_only_user_cannot_open_edit_screen`（A-2）
  - 結果: **PASS**（画面越しの間接確認）
  - 備考: 参照権限のみのロールを付与したユーザーで、一覧・詳細は200、編集画面は「アクセス権限がありません」になることを確認。
- 確認観点: 「Roleを作成・更新・削除した際に`h_roles`に記録が追加されること」
  - 対応テスト: `test_b8_role_history_is_recorded`（B-8）
  - 結果: **PASS**
  - 備考: 画面操作で作成→更新→削除を行い、`h_roles`に action=1/2/3 の3件が変更者・変更日時付きで記録されることを確認。
- 確認観点: 「ロールに権限を付与・剥奪した際に`h_role_permissions`に記録されること（中間テーブルの記録漏れが無いこと）」
  - 対応テスト: `test_a16_granted_permission_records_timestamp`（A-16）
  - 結果: **PASS**
  - 備考: 画面から権限を付与し、`role_permissions.created_at` に日時が入ることを確認（修正前は常にNULLだった）。
- 確認観点: 「全社共通ロール（company_id NULL）が絞り込みで除外されないこと」
  - 対応テスト: `test_b7_shared_roles_remain_listed`（B-7）
  - 結果: **PASS**
  - 備考: 一覧に初期ロール3件が表示され、種別「全社共通」で絞り込んでも3件とも残ることを確認。

## フェーズ2: 認証（ログイン・ログアウト・パスワードリセット）
- 完了条件: 「初期管理者ユーザーでログイン→ログアウト→パスワードリセットメール送信→再設定、が一連の画面操作で完結する」
  - 対応テスト: `test_b1_login_and_logout`（B-1）／`test_b2_password_reset_flow`（B-2）
  - 結果: **PASS**
  - 備考: B-2は検証用ユーザーで実施（管理者のパスワードは変更していない）。申請→メールのリンク→再設定→新パスワードでログインまで通ることを確認。
- 追加確認（今回の修正分）:
  - `test_a8_login_throttle_shows_japanese_message`（A-8）: **PASS**。6回目までは認証エラー、7回目から画面上に「ログイン試行回数が上限を超えました。」が日本語表示され、英語の429ページへ遷移しないことを確認。
  - `test_a11_password_reset_response_is_uniform`（A-11）: **PASS**。登録済み／未登録のどちらでも同一文言が返り、「見つかりません」が出ないことを確認。
  - `test_a13_deactivated_user_session_is_invalidated`（A-13）: **PASS**。ログイン中のユーザーを退職扱いにした直後のリクエストでログイン画面へ戻され、「このアカウントは無効化されました。」が表示されることを確認。
  - `test_a10_home_uses_common_layout`（A-10）: **PASS**。ログイン後トップに共通ヘッダー（ユーザー管理／ロール管理／権限一覧／ログアウト）と「ログイン情報」カードが表示されることを確認。

## フェーズ3: ユーザー管理画面
- 完了条件: 「ユーザーの一覧・検索・新規作成・編集（パスワード変更含む）・削除が一連の画面操作で完結する」
  - 対応テスト: `test_b3_user_search`（B-3）／`test_b4_user_crud_flow`（B-4）
  - 結果: **PASS**
  - 備考: B-4では登録→詳細画面へ遷移→編集（パスワード変更含む）→詳細画面へ遷移→詳細からの削除→一覧、という変更後の導線が通ることを確認。
- 追加確認（今回の修正分）:
  - `test_a1_detail_button_opens_detail_screen`（A-1）: **PASS**。一覧の「詳細」ボタンが詳細画面へ遷移する。
  - `test_a3_user_checkboxes_keep_unchecked_after_error`（A-3）: **PASS**。担当者計上と割り当てロールのチェックを外してエラーで差し戻されても、チェックが復活しないことを確認。
  - `test_a6_long_name_is_rejected`（A-6）: **PASS**。101文字の氏名が「氏名は100文字以下で入力してください。」で弾かれ、ユーザーが登録されないことを確認。
  - `test_a9_missing_user_shows_japanese_not_found`（A-9）: **PASS**。存在しないIDで日本語の「ページが見つかりません」が表示される。
  - `test_a14_cannot_delete_or_retire_self`（A-14）: **PASS**。自分自身の詳細に削除ボタンが無く、編集画面の「退職済み」が操作不可で注記が出ることを確認。

## フェーズ4: ロール・権限管理画面
- 完了条件: 「ロールの一覧・作成・編集・削除・権限割り当てと、権限一覧の参照が一連の画面操作で完結する」
  - 対応テスト: `test_b5_role_crud_flow`（B-5）／`test_b6_permission_list`（B-6）
  - 結果: **PASS**
  - 備考: B-5は自社ロールで実施し、作成→権限割り当て→編集→削除まで通ることを確認（全社共通ロールの削除禁止によって自社ロールの削除が巻き添えになっていない）。
- 追加確認（今回の修正分）:
  - `test_a4_role_permission_checkbox_keeps_unchecked_after_error`（A-4）: **PASS**。「編集（作成・更新・削除）」のチェックを外してエラーで差し戻されても復活しないことを確認。
  - `test_a5_new_role_shows_own_company_badge`（A-5）: **PASS**。新規作成画面の種別バッジが「自社」であることを確認。
  - `test_a7_role_name_error_uses_correct_label`（A-7）: **PASS**。「ロール名は必須項目です。」と表示され、「氏名は必須項目です。」が出ないことを確認。
  - `test_a12_shared_role_cannot_be_deleted_but_can_be_edited`（A-12）: **PASS**。全社共通ロールの詳細に削除フォームが存在せず、編集は成功することを確認。

## 対象外（画面操作で確認しなかった項目）
- フェーズ1「5テーブル＋5履歴テーブルがマイグレーションで作成される」: 画面を持たない。マイグレーション実行時に確認済み。
- フェーズ1「シーダー実行で初期ロール・初期権限・初期管理者ユーザーが投入される」: 画面を持たない。`migrate:fresh --seed` 実行時に確認済み。
- フェーズ1「ユーザーの変更履歴（`h_users`）への記録」: ロール側（B-8）と同じ仕組みのため、代表してロールで確認した。
- フェーズ5（仕様書同期）: 仕様書の更新のみで画面を持たない。
- 認証画面の見た目: デザイン規約の適用対象外と確定済み（review_result RQ-11）のため確認しない。

## Dusk指摘
- **なし。** 全24件がPASSしたため、実装側へ差し戻す項目は無い。

## 初回実行時に発生した失敗について（すべてテストコード側の不備・実装は正常）
初回は23件、2回目は4件が失敗したが、いずれも**アプリの不具合ではなくテストコードの問題**だったため、テストコードを修正して解消した。記録として残す。

| 失敗内容 | 原因 | 対処 |
|---|---|---|
| 23件が「メールアドレス欄が見つからない」 | Duskは同一クラス内の次のテストでもブラウザを使い回すため、前のテストのログインセッションが残る。その状態で `/login` を開くと `guest` ミドルウェアでホームへ転送され、入力欄が存在しなかった | 各テストの冒頭でクッキーを破棄する `startFresh()` を Concern に追加 |
| A-3「既に存在します」が出ない | 実際の重複エラー文言は「メールアドレスは既に使用されています。」だった（アサーションの文言誤り） | 期待文言を実際のメッセージに修正 |
| A-5「全社共通」が表示されている | 画面下部の注意書き「全社共通ロールはシーダーで投入されたもののみで…」に同じ語が含まれていた。バッジ自体は「自社」で正しい | 見出し横のバッジをセレクタで指定して判定するよう変更 |
| A-12「削除」が表示されている | 権限ラベル「編集（作成・更新・削除）」に同じ語が含まれていた。削除ボタン自体は存在しない | 削除フォームの有無で判定するよう変更 |
| B-2 再設定完了メッセージが出ない | テスト側のメールログ解析で、quoted-printableの折り返しを除去する際に `=` を一律削除しており、リセットURLの `?email=` が壊れていた | 行末の `=`＋改行のみを除去するよう修正 |

なお、実行中にChromeが152へ自動更新されていたため、`php artisan dusk:chrome-driver --detect` でChromeDriverを152.0.7977.82へ更新した。
