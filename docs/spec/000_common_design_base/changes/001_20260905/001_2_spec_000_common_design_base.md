## ステータス
- 作成: Claude
- レビュー: 未
- 確定: 未

## 元データ
- raw（正本）: `docs/spec/000_common_design_base/design.html`
- 参照情報:
  - `docs/db/index.html`（DB設計書一式、全37テーブル）
  - `.work/roadmap.html`（プロジェクト全体ロードマップ、機能グループ000〜010の定義）
  - `docs/maintenance-guidelines.md`（保守・改修ガイドライン）

## 方向性確認サマリ
- 結論: この方向で進めてよい
- 変更方向: 新規開発として、機能グループ001〜010が共通で前提とするデータモデル全体像・画面パターン・金額計算・ステータス/排他制御・技術選定・削除方針/変更履歴方針を確立する。
- 主な対象: ER図全体像（テーブル間関係）、画面パターン規約、金額計算ルール、ステータス表現・排他制御方針、company_id/周辺連携スタブのスコープ方針、技術選定（フロントエンド/認可/帳票PDF）、削除方針（is_active/deleted_at併用）、変更履歴方針（h_接頭辞、マスタ13テーブル対象）。
- 主な非対象: 001〜010個別グループの機能実装、各テーブルの詳細カラム定義（`docs/db`側が正）。
- 判断に必要な未確定: なし
- 次工程: coding_planへ進める

## 非対象
- 001〜010各機能グループの画面・処理の実装内容そのもの（各グループのdesign.htmlで別途定義する）。
- `docs/db/{table}.html`に記載されたテーブルごとのカラム定義の内容（本specでは参照するのみで転記しない）。
- 監査ログ・変更履歴の対象範囲の網羅的な確定（受注ステータス・承認以外のマスタ変更等）。

## 変更仕様

### S0. スコープ方針
#### 対象
- 機能: 全機能グループ共通のスコープ制約
- データ: 全テーブルへの`company_id`（該当テーブルは`office_id`も）付与
- 処理: 周辺システム連携（会計・仕入・EDI）のスタブ実装範囲

#### 変更内容
- 変更前: なし（新規プロジェクト）
- 変更後: `design.html#scope-policy`に記載の3方針（マルチ会社対応を初期スキーマから組み込み／周辺連携はスタブ実装／保守ガイドラインは別文書）を全グループの前提とする。

#### 仕様
- 全テーブルへ`company_id`を初期スキーマから付与する（後付け不可の方針）。
- 会計・仕入・EDI連携は実API送信を行わず、仕訳データ生成／仕入発注依頼データ生成／CSV取込までを実装範囲とする。在庫管理は内部機能として実装し外部連携としない。
- 既存実装への変更時は`docs/maintenance-guidelines.md`の方針に従う。

#### 根拠
- raw: `design.html#scope-policy`
- 参照ファイル: `.work/roadmap.html`のスコープ方針セクション

#### 未確定
- なし

---

### S1. ER図全体像
#### 対象
- データ: 全37テーブルのテーブル間関係（伝票フローの連鎖、マスタ系の関係）

#### 変更内容
- 変更前: なし（新規プロジェクト）
- 変更後: `design.html#er-diagram`に記載の関係表（伝票フローの1対多連鎖、マスタ系の関係）を全体設計の正とする。詳細カラムは`docs/db/index.html`以下の各テーブルページを正とする。

#### 仕様
- 受注:出荷:請求は1:多:多を前提とし、`order_details`が受注数・出荷済数・請求済数を段階別カラムで保持する。
- マスタ変更は既存伝票に影響させない（明細系テーブルは発生時点の値をスナップショット保持）。

#### 根拠
- raw: `design.html#er-diagram`
- 参照ファイル: `docs/db/index.html`（テーブル一覧）

#### 未確定
- なし

---

### S2. 画面パターン規約
#### 対象
- UI/表示: 検索画面・一覧画面・詳細画面・入力フォームの型

#### 変更内容
- 変更前: なし
- 変更後: `design.html#screen-patterns`に記載の型を、003以降の全ての一覧・検索・詳細・入力フォームで踏襲する。

#### 仕様
- 検索は条件エリア＋結果一覧＋ページャの3構成、動的SQLはバインド変数必須。
- 一覧はヘッダテーブル中心、詳細はヘッダ＋明細＋関連伝票リンクで構成し、操作ボタンの表示可否はステータス依存とする。
- 入力フォームはヘッダ・明細同時入力、商品コード入力時の自動補完、新規/編集のモード制御を行う。

#### 根拠
- raw: `design.html#screen-patterns`

#### 未確定
- なし

---

### S3. 金額計算ルール
#### 対象
- 処理: 見積・受注・請求など金額を扱う全画面・バッチの計算ロジック

#### 変更内容
- 変更前: なし
- 変更後: `design.html#amount-calculation`に記載の計算順序（数量×単価→値引き→税率ごと合計→消費税→端数処理→税込合計）を固定の順序として全グループで統一する。

#### 仕様
- 値引きは消費税計算より前に適用する。
- 消費税は明細行ごとでなく税率ごとの合計に対して1回計算する（インボイス制度対応）。
- 端数処理は税率ごとの合計に対して1回だけ丸める。方式は得意先マスタの設定・会計システム連携（009）と整合させる。

#### 根拠
- raw: `design.html#amount-calculation`

#### 未確定
- なし

---

### S4. ステータス表現・排他制御方針
#### 対象
- データ/処理: 伝票ステータスの表現方法、楽観ロック・悲観ロックの使い分け

#### 変更内容
- 変更前: なし
- 変更後: `design.html#status-management`に記載の方針（文字列コードでのステータス管理、遷移テーブルによる不正遷移防止、版数による楽観ロック、在庫更新時の悲観ロック）を採用する。

#### 仕様
- ステータス変更は`order_status_histories`等の履歴テーブルに必ず記録する。
- 画面編集の競合検知は`version`列による楽観ロック、在庫引当等の即時整合性が必要な処理は`SELECT ... FOR UPDATE`による悲観ロックを用いる。
- 受注確定時のステータス更新と在庫引当は同一トランザクションで処理する。

#### 根拠
- raw: `design.html#status-management`

#### 未確定
- 不明: 楽観ロックの実装手段（Eloquentの標準機能を使うか、独自にversion比較処理を実装するか）は001以降のcoding_plan作成時に決定する。

---

### S5. 技術選定
#### 対象
- 処理: 001〜010全グループで共通して使う技術要素（フロントエンド・認可・帳票PDF生成）

#### 変更内容
- 変更前: なし
- 変更後: `design.html#tech-stack`に記載の3点を採用する。（1）フロントエンド: Blade + Alpine.js。（2）認可: 自作Gate/Policy（001設計済みの5テーブルをそのまま使用、spatie/laravel-permission等の外部パッケージは採用しない）。（3）帳票PDF生成: barryvdh/laravel-dompdf。

#### 仕様
- Alpine.jsでの画面計算は数量×単価程度の即時プレビューに限定し、値引き・消費税・端数処理を含む正式な金額計算（S3）はサーバー側（PHP）でのみ行い、クライアント側の計算結果を保存しない。
- 認可はLaravel標準のGate/Policyを、001で設計済みのusers/roles/permissions/role_permissions/user_rolesテーブル構成に対して実装する。

#### 根拠
- raw: `design.html#tech-stack`

#### 未確定
- なし

---

### S6. 削除方針・変更履歴方針
#### 対象
- データ: マスタ系12テーブル・伝票ヘッダ系5テーブルの`deleted_at`列。マスタ系13テーブルの`h_{table}`変更履歴。

#### 変更内容
- 変更前: なし
- 変更後: `design.html#delete-and-history-policy`に記載の方針を採用する。（1）`is_active`（業務無効化）と`deleted_at`（Laravel標準SoftDeletes、実削除）を併用する。（2）001・002のマスタ系13テーブル（`inventories`除く）に`h_{table}`変更履歴テーブルを追加する。新規に別ファイルは作らず、対象テーブル自身の設計書ページ（`docs/db/{table}.html`）に追記する。

#### 仕様
- `deleted_at`付与対象：users, roles, permissions, companies, offices, staff, customers, customer_delivery_addresses, products, warehouses, inventories, prices（マスタ系12）、quotations, orders, shipments, invoices, payments（伝票ヘッダ系5）。
- `deleted_at`対象外：ログ・履歴系テーブル、中間テーブル（role_permissions, user_roles）、明細テーブル。
- `h_{table}`付与対象：users, roles, permissions, role_permissions, user_roles, companies, offices, staff, customers, customer_delivery_addresses, products, warehouses, prices（計13）。`inventories`は`inventory_transactions`と役割が重複するため対象外。
- `h_{table}`の汎用カラム：`id`（履歴ID）、`{table}_id`（対象行参照）、`action`（created/updated/deleted、中間テーブルはgranted/revoked）、`changed_by`（users）、`changed_at`、元テーブルの業務カラムのスナップショット。パスワード等の機微情報はスナップショットから除外する（`h_users`に`password`を含めない）。

#### 根拠
- raw: `design.html#delete-and-history-policy`

#### 未確定
- なし

## 横断注意
- company_idによる絞り込み漏れは他社データ漏洩に直結する重大リスクのため、001〜010の全グループで共通のスコープ処理（Eloquentのグローバルスコープ等）を適用する前提とする。実装方式は001のcoding_plan作成時に決定する。
- S2（画面パターン規約）・S3（金額計算ルール）・S4（ステータス/排他制御方針）・S5（技術選定）・S6（削除方針・変更履歴方針）は、003・004・005など個別グループのdesign.html/specで重複定義せず、本specへの参照に留める。

## 実装計画への引き継ぎメモ
- 本spec（000）自体は独自の画面・テーブルを持たないため、**000単独のcoding_planは作成しない**。ここで決めた横断的な土台（共通スコープ処理・排他制御ヘルパー・h_記録処理トレイト・Gate/Policy基盤等）は、実際に最初のテーブル・モデルを作る**001認証・権限基盤のcoding_planのフェーズ1**にまとめて組み込む。
- h_テーブルへの記録処理（id/{table}_id/action/changed_by/changed_at＋業務カラムのスナップショット）は13テーブルで完全に同一パターンのため、個別モデルへの複製実装を避け、共通のモデルトレイト（Eloquentのcreated/updated/deletedイベントをフックする想定）に切り出す。001のcoding_plan作成時に実装方式を決定する。
- company_idの共通スコープ処理の実装方式は、001認証・権限基盤のcoding_plan作成時に決定する。
- 楽観ロック・悲観ロックの具体的なLaravel実装方法は、003（見積・受注管理）・004（出荷・在庫引当）のcoding_plan作成時に決定する。
- Alpine.jsでの明細行ごとの状態管理（子コンポーネント的なスコープ分割）・debounce設計の具体的な実装パターンは、003（見積・受注管理）のcoding_plan作成時に決定する。

## 不明点 / 確認事項
- Q2: 監査ログ・変更履歴の対象範囲（受注ステータス変更・承認履歴以外に、マスタ変更履歴等も記録するか）が設計書に明記されていない。
