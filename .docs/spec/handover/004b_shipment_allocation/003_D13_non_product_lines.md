# 値引き行・備考行は、在庫の引当・出荷の対象外にする

- 出元: 003 見積・受注管理 / design.html D13（明細行に区分を持たせる）
- 受け取り: 004 出荷・在庫引当
- 状態: 取込済み（2026-11-23 / 004b design.html S2・S4）
- 詳細: [003 design.html D13](../../003_quotation_order/design.html#d13) ／ 関連する申し送り [003_S6_order_detail_reference.md](003_S6_order_detail_reference.md)・[003_coverage_shipping_planned_quantity.md](003_coverage_shipping_planned_quantity.md)

## 背景

003では、受注明細（`order_details`）に**明細区分**（`detail_type`）を持たせた。

| 区分 | 意味 | 商品 | 在庫の動き |
|---|---|---|---|
| 1 | 商品 | 商品マスタの商品を選ぶ | あり |
| 2 | 値引き | 持たない（`product_id` は NULL） | なし |
| 3 | 備考 | 持たない（`product_id` は NULL） | なし |

値引き行は伝票全体の値引き（単価がマイナスの行）、備考行は金額を持たない説明の行。
どちらも商品マスタに「値引き」「備考」という商品を作らずに表す（D13）。

## 004の担当分

- **引当・出荷の対象は、区分1（商品）の明細だけにする。**
  - 判定は `detail_type = 1` の1条件で行う。「単価がマイナスか」「`product_id` が NULL か」で見分けない
    （区分を持たせたのは、この暗黙のルールに頼らないため。D13）。
  - 引当の画面・出荷登録の画面に、区分2・3の行を出さない（出すなら、操作できない参考の行として出す）。
  - `inventory_allocations`・`shipment_details` に区分2・3の明細を指す行を作らない。
- **区分2・3の数量の扱い**（003で保存している値）：

  | 区分 | `quantity` | `unit_price` | `shipped_quantity` |
  |---|---|---|---|
  | 2 値引き | 常に 1 | マイナスの値引き額 | 0 のまま |
  | 3 備考 | 常に 0 | 0 | 0 のまま |

  - 値引き行の数量 1 は「値引き1式」を表すための値で、出荷する数ではない。
  - **出荷が終わったかどうかの判定（受注の「一部出荷」→「出荷完了」）では、区分1の行だけを見る。**
    区分2の行は `quantity`（1）に対して `shipped_quantity` が 0 のままなので、すべての行を数えると受注が出荷完了にならない。
  - 「出荷予定数量」を受注明細に持つかどうかの再確認（[003_coverage_shipping_planned_quantity.md](003_coverage_shipping_planned_quantity.md)）でも、
    対象は区分1の行だけと考えてよい。

## 補足

- 区分の値は後から足せる（D13）。004で区分を足す必要が出たら、003の明細の入力と金額計算への影響を合わせて確かめる。
- 出荷を伴わない値引き行・備考行を請求にどう載せるかは、005へ別に申し送っている
  （`docs/spec/handover/005_invoice_payment/003_D13_non_shipping_lines_billing.md`）。
