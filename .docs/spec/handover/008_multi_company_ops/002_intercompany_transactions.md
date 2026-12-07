# 会社間取引・連結消去

- 出元: 002 マスタ管理 / spec 非対象
- 受け取り: 008 マルチ会社応用機能
- 状態: 未取込
- 詳細: [002 spec 非対象](../../002_master_data/changes/001_20260913/001_2_spec_002_master_data.md)

## 担当分

002は `companies.is_group_company` / `customers.is_group_company` フラグを**入力できるところまで**。内部取引・連結消去の本体は008。

## 補足

- 会社マスタの全社アクセスは `company.manage_all` 権限で制御している。`companies` は `company_id` 列を持たず `BelongsToCompany` を適用できないため、絞り込みの切り替えは `CompanyController` 内だけに閉じている。**この例外を他のマスタへ波及させないこと。**
- 拠点別／全社集計の切替も008の担当。002のマスタ参照範囲は会社単位で統一しており、拠点（`office_id`）単位でのデータ参照制限は実装していない。
