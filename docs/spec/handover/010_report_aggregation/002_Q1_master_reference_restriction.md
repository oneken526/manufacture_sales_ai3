# 伝票から参照されているマスタの削除・コード変更の制限

- 出元: 002 マスタ管理 / issues_active Q1
- 受け取り: 010 レポート・集計
- 状態: 未取込
- 詳細: [002 issues_active Q1](../../002_master_data/changes/001_20260913/001_3_issues_002_master_data_active.md)

## 背景

過去の伝票が参照しているマスタは物理削除できず、コードも変更できない。002の時点では参照元となる伝票テーブルが存在せず、この制限を実装できなかった。

## 担当分

`sales_summary_monthly` から参照されている `customers` / `products` の削除・コード変更を制限する。

## 実装方式（002のパターンを踏襲する）

- 削除制限は Controller の `destroy()` で参照元の `exists()` を確認し、該当すれば例外ではなくリダイレクト＋ `with('error', ...)` で拒否する（002の `OfficeController::destroy()` / `WarehouseController::destroy()` と同じ形）。
- コード変更の制限は Update系FormRequest 側で扱う。
- 002時点で全5マスタの編集画面にコード変更の注意文を表示済み（`resources/views/{companies,offices,warehouses,customers,products}/form.blade.php`）。システム的な制限を入れる際はこの注意文と整合させる。

## 003で最終判断が必要な論点（002では決めない）

- 参照されているマスタを「削除不可」とするか「無効化（`is_active` = false）へ誘導する」か。**推奨は後者**。002の商品フォームに既に「販売を終了する場合は削除ではなく『無効にする』を使ってください」と表示しているため。
- コード変更を完全禁止にするか、現行の注意文のみに留めるか。**推奨は「参照されている場合のみ変更禁止」**。参照が無いうちは自由に直せるほうが運用しやすいため。

## 共通化の指針

002の時点で「参照件数を数えて拒否する」処理が `OfficeController` / `WarehouseController` / `CompanyController` / `InventoryController` の4箇所にある。**5箇所目を書く前に共通化を検討する**（CLAUDE.mdの重複コード防止方針）。
