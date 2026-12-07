# 伝票から参照されているマスタの削除・コード変更の制限（004a 分）

- 出元: 002 マスタ管理 / issues_active Q1
- 受け取り: 004a 在庫管理（004 を 004a・004b に分けたため、2026-11-16 に担当分へ分解した。004b 分は `../004b_shipment_allocation/002_Q1_master_reference_restriction.md`）
- 状態: 取込済み（2026-11-16 / 004a design.html S9・S10③）
- 詳細: [002 issues_active Q1](../../002_master_data/changes/001_20260913/001_3_issues_002_master_data_active.md)

## 背景

過去の伝票が参照しているマスタは物理削除できず、コードも変更できない。002の時点では参照元となる伝票テーブルが存在せず、この制限を実装できなかった。

## 担当分

004a が作る伝票——**入庫（`inventory_receipts` / `inventory_receipt_details`）・在庫調整（`inventory_adjustments` / `inventory_adjustment_details`）・倉庫間移動（`inventory_transfers` / `inventory_transfer_details`。移動元・移動先の両方）・実地棚卸（`stocktakes` / `stocktake_details`）**——から参照される `warehouses` と `products` の削除・コード変更を制限する。

## 実装方式（003 で確定した形を踏襲する）

- 002 の申し送りが「003 で最終判断が必要」としていた2つの論点は、003 で確定済み（003 design.html S9①）。
  - 参照されているマスタは**削除を拒否し、「無効にする」操作へ誘導する**。
  - コードは**参照されている場合だけ変更を禁止する**。
- 003 で共通化した仕組みを使う：モデルの `ReferencedByDocuments`（`documentReferences()` に参照元を足す）と、コントローラーの `RejectsDeletionWhenReferenced`。5箇所目以降を個別に書かない。
- 004a では在庫の行を消さなくなるため（004a D12）、倉庫・商品の削除で在庫の行を数える部分の誘導の文も「無効にする」へそろえる（004a design.html S9）。
