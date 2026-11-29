# 受注の納期・納品先を出荷が引き継ぐ

- 出元: 003 見積・受注管理 / design.html S1・S11
- 受け取り: 004 出荷・在庫引当
- 状態: 取込済み（2026-11-23 / 004b design.html S7・design_shipment.html）
- 詳細: [003 受注の画面仕様](../../003_quotation_order/design_order.html#order-form) ／ [変換の画面仕様](../../003_quotation_order/design_conversion.html)

## 背景

学習資料（basic_business_flow / Step 02 受注）は受注ヘッダの項目として「納期・納品先」を挙げているが、
DB設計書の `orders` には両方とも列が無く、納品先は `shipments.delivery_address_id` にしか存在しなかった。
受注時点で届け先が確定するのが実務であるため、**003で `orders` に列を追加する**ことにした。

## 003で実施すること（担当分ではない。前提の共有）

- `orders.delivery_date`（納期、DATE）を追加する。受注日以降であることを検証する。
- `orders.delivery_address_id`（納品先、`customer_delivery_addresses` へのFK、NULL可）を追加する。
  選択肢は「選択中の得意先に紐づく納品先のみ」。既定納品先があれば初期選択する。未選択のまま保存できる。

## 004の担当分

- **出荷登録画面では、受注の `delivery_address_id` を届け先の初期値として引き継ぐ**。
  受注で未選択だった場合は、得意先の既定納品先を初期値にする。
- **引き継いだ届け先は出荷側で変更できる**ようにする（分割出荷で届け先が分かれるケースがあるため、
  `shipments.delivery_address_id` を受注の値で固定しない）。
- 受注の `delivery_date`（納期）は、出荷予定日の目安として出荷登録画面に表示する。
  出荷日そのものを納期で自動設定はしない（納期より早く出荷することも遅れることもあるため）。

## 補足

- `docs/db/orders.html` の関連テーブルへ `customer_delivery_addresses` を追加し、
  「004の出荷は受注の納品先を初期値として引き継ぐ」旨を業務ルールへ追記する作業は、
  003の仕様書同期フェーズで実施する（004は追記済みの設計書を読めばよい）。
