# 伝票から参照されているマスタの削除・コード変更の制限（004b 分）

- 出元: 002 マスタ管理 / issues_active Q1
- 受け取り: 004b 出荷・在庫引当（004 を 004a・004b に分けたため、2026-11-16 に担当分へ分解した。004a 分は `../004a_inventory_management/002_Q1_master_reference_restriction.md`）
- 状態: 取込済み（2026-11-23 / 004b design.html S12）
- 詳細: [002 issues_active Q1](../../002_master_data/changes/001_20260913/001_3_issues_002_master_data_active.md)

## 背景

過去の伝票が参照しているマスタは物理削除できず、コードも変更できない。002の時点では参照元となる伝票テーブルが存在せず、この制限を実装できなかった。

## 担当分

**出荷（`shipments`）と返品（004b で作る返品のヘッダ）から参照される `warehouses`** の削除・コード変更を制限する。

- `shipment_details` は `order_detail_id` を持ち `product_id` を直接持たないため、商品への直接の参照チェックは不要（親を辿れば `order_details` に行き着き、003 で制限済み）。返品明細も同じ考え方で判断する。

## 実装方式（003・004a と同じ形）

- 002 の申し送りが「003 で最終判断が必要」としていた2つの論点は、003 で確定済み（003 design.html S9①）。
  - 参照されているマスタは**削除を拒否し、「無効にする」操作へ誘導する**。
  - コードは**参照されている場合だけ変更を禁止する**。
- 003 で共通化した仕組み（`ReferencedByDocuments` と `RejectsDeletionWhenReferenced`）に、出荷・返品の参照を足す。004a が `Warehouse::documentReferences()` に入庫・在庫調整・移動・棚卸を足しているので、その続きに加える（004a design.html S9）。
