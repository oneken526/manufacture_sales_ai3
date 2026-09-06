<?php

namespace Database\Seeders;

use App\Enums\PermissionCode;
use App\Models\Permission;
use Illuminate\Database\Seeder;

/**
 * PermissionCode enum（コード側が正）をpermissionsテーブルへ同期する。
 * 実行前にAuth::setUser()等で実行者（changed_by）を設定しておくこと。
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionCode::cases() as $code) {
            Permission::firstOrCreate(
                ['name' => $code->value],
                ['description' => $code->description()]
            );
        }
    }
}
