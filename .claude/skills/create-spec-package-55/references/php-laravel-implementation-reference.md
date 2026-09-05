# PHP Laravel Implementation Reference

## 目的
- Laravel / PHP 案件で、このスキルの spec 作成を補助する参照資料。
- この資料はスコープを広げる根拠ではない。raw とスキル本体の調査範囲を優先する。

## 参照タイミング
- 対象が Laravel の Controller、Request、Service、Repository、View、Route、Migration などに関係する場合。
- Laravel の責務配置や関連ファイルの追い方を確認したい場合。
- spec に変更単位、非対象、横断注意、実装計画への引き継ぎを整理する場合。

## 調査観点
- Controller: 入力受付、Request利用、Service呼び出し、View/redirect/JSON応答を確認する。
- Request: 入力検証、認可、属性名、エラーメッセージ、Controllerでの利用方法を確認する。
- Service: 業務ルール、状態変更、Repository呼び出し、トランザクション境界を確認する。
- Repository: 永続化、検索条件、更新対象、論理削除、既存スコープを確認する。
- View: 入力名、表示条件、エラー表示、フォーム送信先、既存コンポーネント利用を確認する。
- Route / Middleware: 到達経路、HTTPメソッド、認可境界、同名経路や類似経路を確認する。
- Migration / Model: DB構造、fillable/casts、リレーション、既存データへの影響を確認する。

## 関連ファイルの追い方
- raw 内の語句、ユーザー指定の画面名、機能名、識別子を起点にする。
- Controller内の `use`、メソッド呼び出し、View名、Route定義を必要範囲だけ辿る。
- Service内の `use`、Repository呼び出し、Model操作を必要範囲だけ辿る。
- 同種実装を探す場合は、今回の変更に近い1から2例に限定する。

## spec化の注意
- Controller、Request、Service、Repository、Viewを機械的に全部対象化しない。
- 入力受付、検証、保存、後続処理、表示のどの段階に変更があるかを分けて整理する。
- 既存プロジェクトが別の責務配置を採っている場合は、既存パターンを優先する。
