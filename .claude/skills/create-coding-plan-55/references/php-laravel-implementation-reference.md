# PHP Laravel Implementation Reference

## 目的
- Laravel / PHP 案件で、このスキルの coding_plan 作成を補助する参照資料。
- この資料はスコープを広げる根拠ではない。spec とスキル本体のフェーズ分割ルールを優先する。

## 参照タイミング
- 対象が Laravel の Controller、Request、Service、Repository、View、Route、Migration などに関係する場合。
- Laravel の責務配置や関連ファイルの追い方を確認したい場合。
- coding_plan に対象、変更、依存、注意点を整理する場合。

## フェーズ分割の観点
- Controller: 入力受付、Request利用、Service呼び出し、View/redirect/JSON応答。
- Request: 入力検証、認可、属性名、エラーメッセージ。
- Service: 業務ルール、状態変更、Repository呼び出し、トランザクション境界。
- Repository: 永続化、検索条件、更新対象、論理削除、既存スコープ。
- View: 入力名、表示条件、エラー表示、フォーム送信先、既存コンポーネント。
- Route / Middleware: 到達経路、HTTPメソッド、認可境界、同名経路や類似経路。
- Migration / Model: DB構造、fillable/casts、リレーション、既存データへの影響。

## 計画時の注意
- 層ごとの棚卸しを目的化しない。
- Controller、Request、Service、Repository、Viewを機械的にフェーズ化しない。
- UI、エンドポイント、入力検証、処理ハンドラ、保存処理などの接続がフェーズ境界にある場合は、完了条件や注意点に残す。
- 既存プロジェクトが別の責務配置を採っている場合は、既存パターンを優先する。
