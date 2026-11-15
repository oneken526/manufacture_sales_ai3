<?php

namespace Database\Seeders\CheckPattern;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A-24（変換の途中で予期しないDBエラーが起きると巻き戻る）のための一時トリガーを作る（開発DB専用）。
 *
 * 作成: php artisan db:seed --class="Database\Seeders\CheckPattern\QuotationOrderPatternTriggerSeeder"
 * 削除: 後始末（QuotationOrderPatternCleanupSeeder）またはパターンの再投入で必ず削除される。
 *
 * 見積番号 ZZQA24-1 の見積を受注確定（3）へ更新しようとしたときだけエラーにする。変換の処理は受注の作成後、
 * 最後に見積を受注確定へ更新するため、作成途中の受注が巻き戻るかを確かめられる。他の見積の更新には影響しない。
 */
class QuotationOrderPatternTriggerSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('一時トリガーは開発環境（APP_ENV=local）でのみ作成できます。');
        }

        $trigger = QuotationOrderPatternSeeder::TRIGGER;

        DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        DB::unprepared(<<<SQL
            CREATE TRIGGER {$trigger} BEFORE UPDATE ON quotations FOR EACH ROW
            BEGIN
                IF NEW.quotation_no = 'ZZQA24-1' AND NEW.status = 3 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ZZ verify: conversion blocked for A-24';
                END IF;
            END
        SQL);

        $this->command?->info("A-24 用の一時トリガー {$trigger} を作成しました。確認後は後始末を実行してください。");
    }
}
