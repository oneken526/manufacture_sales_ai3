<?php

namespace Database\Seeders;

use App\Enums\PermissionCode;
use App\Models\Permission;
use Illuminate\Database\Seeder;

/**
 * PermissionCode enum（コード側が正）をpermissionsテーブルへ同期する。
 * 実行前にAuth::setUser()等で実行者（changed_by）を設定しておくこと。
 *
 * - 無いコードの行は作る。既にある行の説明（description）もコードの値に合わせる（2026-12-02）。
 *   説明は enum だけが持ち、画面から変えられないため。モデルを通して保存するので、説明が変わった行だけ
 *   h_permissions に「更新」が1行残り、値が同じ行は保存されない（履歴も updated_at も変わらない）。
 * - enum から消した値の行は、ここでは消さない。消すときはマイグレーションで行う（004a と同じ）。
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionCode::cases() as $code) {
            Permission::updateOrCreate(
                ['name' => $code->value],
                ['description' => $code->description()]
            );
        }
    }
}
