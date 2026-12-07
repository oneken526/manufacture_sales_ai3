# 受注明細に「出荷予定数量」を持たせていない（004で要否を再確認）

- 出元: 003 見積・受注管理 / coverage_check.md（basic_business_flow Step 02 との差分）
- 受け取り: 004 出荷・在庫引当
- 状態: 取込済み（2026-11-23 / 004b design.html S2・coverage_check.md）
- 詳細: [003 coverage_check.md](../../003_quotation_order/coverage_check.md)

## 背景

学習資料（basic_business_flow / Step 02 受注）は受注明細の項目として
「商品コード・数量・単価・値引・消費税区分・**出荷予定数量**・出荷済数量」を挙げているが、
DB設計書の `order_details` には `shipped_quantity`（出荷済数量）はあっても**出荷予定数量が無い**。

## 003での判断

**003では追加しない。** 在庫引当を `inventory_allocations`（004）が独立したテーブルで管理する設計になっており、
「どの明細に何個引き当てたか」はそちらで表現できる。受注明細に予定数を二重に持つと、
引当テーブルとの整合を常に保つ必要が生じるため。

## 004の担当分

- `inventory_allocations` を実装する際に、**出荷予定数量を受注明細側に持つ必要が本当に無いか再確認する**。
- 引当テーブルの合計で代替できると確認できた場合は、その旨を004のcoverage_check.mdへ記録する
  （学習資料との差分として残す）。
- 代替できないと判断した場合は `order_details` へ列を追加し、`docs/db/order_details.html` を更新する。
  その際、引当数との整合をどこで保証するかを併せて決めること。
