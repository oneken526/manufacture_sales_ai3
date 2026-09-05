# PHP Laravel Implementation Reference

## 目的
- Laravel / PHP 案件で、このスキルの spec / coding_plan 照合レビューを補助する参照資料。
- この資料はスコープを広げる根拠ではない。spec、coding_plan、レビュー対象を優先する。

## 参照タイミング
- 対象が Laravel の Controller、Request、Service、Repository、View、Route、Migration などに関係する場合。
- Laravel の責務配置や関連ファイルの追い方を確認したい場合。

## レビュー観点
- Controller: 入力受付、Request利用、Service呼び出し、View/redirect/JSON応答が spec / coding_plan と合っているか確認する。
- Request: 入力検証、認可、属性名、エラーメッセージが期待と合っているか確認する。
- Service: 業務ルール、状態変更、Repository呼び出し、トランザクション境界が責務内に収まっているか確認する。
- Repository: 永続化、検索条件、更新対象、論理削除、既存スコープが過不足ないか確認する。
- View: 入力名、表示条件、エラー表示、フォーム送信先が実装と接続しているか確認する。
- Route / Middleware: 到達経路、HTTPメソッド、認可境界、同名経路や類似経路への影響を確認する。
- Migration / Model: DB構造、fillable/casts、リレーション、既存データへの影響を確認する。

## 関連ファイルの追い方
- spec、coding_plan、レビュー対象ファイルを起点にする。
- 指定ファイルだけでは照合不足になる場合のみ、直接参照先へ広げる。
- 同種実装を探す場合は、今回の変更に近い1から2例に限定する。

## 注意
- Laravelの層を網羅することを目的化しない。
- coding_plan にない層の追加実装は、過剰実装または追加確認事項の候補として扱う。
