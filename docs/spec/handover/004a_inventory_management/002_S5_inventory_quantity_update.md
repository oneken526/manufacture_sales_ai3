# 在庫数量の更新と悲観ロック

- 出元: 002 マスタ管理 / spec S5・issues_done D1
- 受け取り: 004a 在庫管理（004 を 004a・004b に分けたため、2026-11-16 に移動。004b の担当分は 004a から 004b へ申し送る：`../004b_shipment_allocation/004a_S2_stock_service.md`）
- 状態: 取込済み（2026-11-16 / 004a design.html S2・S3・S10②）
- 詳細: [002 issues_done D1](../../002_master_data/changes/001_20260913/001_3_issues_002_master_data_done.md)

## 担当分

002は在庫レコードの作成・参照・削除のみで、数量（`actual_quantity` / `allocated_quantity`）を動かす処理を持たない。**入庫・出庫・引当・引当解除・棚卸調整はすべて004の担当**。

## 必ず対応すること

- **悲観ロック**: 002では数量を更新しないため、000のS4が定める在庫の悲観ロック（`SELECT ... FOR UPDATE`）を**意図的に実装していない**。数量更新を実装する004で適用すること。
- **`inventory_transactions` への記録**: 追記専用（イミュータブル）。002では読み取りのみで、レコードを作るのは004から。訂正が必要な場合は既存行を書き換えず、相殺するレコードを追加する。記録漏れは010の在庫推移レポートの不整合に直結する。

## 002で実装済みの前提

- 有効在庫数（実在庫数 − 引当残数）は列として保持せず都度計算する（`Inventory::availableQuantity`）。
- 倉庫の削除制限・無効化制限は在庫レコードの有無／残存在庫で判定済み（`Warehouse::hasRemainingStock()`）。
- 在庫レコードは商品×倉庫で一意。`h_inventories` は作らない（`inventory_transactions` が履歴の役割を担うため）。
