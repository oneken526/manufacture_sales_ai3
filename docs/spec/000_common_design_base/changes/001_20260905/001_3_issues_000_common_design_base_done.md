## done

### Q1 認可（RBAC）の技術実装方式が未定
- 状態: 解消済み
- 関連仕様: S4, S5
- 確認事項: ロール・権限による認可判定を、Laravel標準のGate/Policyを自作する形で実装するか、spatie/laravel-permissionのようなパッケージを採用するか。
- 背景: 001認証・権限基盤のテーブル設計（roles/permissions/role_permissions/user_roles）はすでに独自スキーマとして確定済みで、spatie/laravel-permissionを採用するとパッケージ独自のテーブル構成（model_has_roles等）に作り直す手戻りが発生することが判明した。
- 結論: 自作Gate/Policyを採用する。001で設計済みの5テーブルをそのまま使い、外部パッケージは導入しない（`design.html#tech-stack`, spec S5に反映済み）。

---

### Q2 監査ログ・変更履歴の対象範囲が未定
- 状態: 解消済み
- 関連仕様: S1, S6
- 確認事項: `order_status_histories`（受注ステータス変更履歴）・`approval_histories`（承認履歴）以外に、得意先マスタや価格マスタなど重要マスタの変更履歴も記録対象にするか。
- 背景: 学習資料の保守・改修ガイドライン（`docs/maintenance-guidelines.md`）では「変更の影響調査」の重要性は述べているが、マスタ変更そのものの履歴保持は本仕様書・DB設計書の当初スコープに含めていなかった。汎用audit_logsテーブル（案A）と個別履歴テーブル（案B）を比較検討した。
- 結論: 案B（テーブルごとに個別の変更履歴テーブル）を採用し、命名は`h_`接頭辞とする。対象は001・002のマスタ系13テーブル（`inventories`を除く）。別ファイルは作らず、対象テーブル自身の設計書ページに追記する運用とする（`design.html#delete-and-history-policy`, spec S6に反映済み）。
