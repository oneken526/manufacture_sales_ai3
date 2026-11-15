<?php

namespace Database\Seeders\CheckPattern;

use Illuminate\Database\Seeder;

/**
 * 003 見積・受注管理の検証用データを削除する（開発DB専用）。
 *
 * php artisan db:seed --class="Database\Seeders\CheckPattern\QuotationOrderPatternCleanupSeeder"
 *
 * 削除の対象と順序は QuotationOrderPatternSeeder::purge() と同じ（印の付いたデータと A-24 の一時トリガーだけ）。
 */
class QuotationOrderPatternCleanupSeeder extends Seeder
{
    public function run(): void
    {
        (new QuotationOrderPatternSeeder())->purge();

        $this->command?->info('003 見積・受注管理の検証用データを削除しました。');
    }
}
