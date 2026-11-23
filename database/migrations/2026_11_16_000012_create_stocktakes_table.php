<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 実地棚卸（ヘッダ）。開始 → 実数の入力 → 差の確認 → 確定（004a design_stocktake.html / D9）。
 *
 * 「実施中の棚卸は倉庫ごとに1つ」は、開始のときに倉庫の行をロックしてから確かめることで守る
 * （MySQL に部分ユニークインデックスが無いため、DB の制約にはしない）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocktakes', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            // 接頭辞ST＋棚卸日の年月6桁＋連番4桁（例 ST2026110001）。
            $table->string('stocktake_no', 30)->comment('棚卸番号');
            $table->foreignId('warehouse_id')->comment('倉庫ID')->constrained('warehouses');
            // 開始した日（当日）。入力させない。
            $table->date('stocktake_date')->comment('棚卸日');
            $table->string('note', 500)->nullable()->comment('備考');
            $table->unsignedTinyInteger('status')->comment('状態'); // 1:実施中 2:確定済 3:取りやめ
            $table->foreignId('started_by')->comment('開始者')->constrained('users'); // 開始の日時は created_at
            $table->foreignId('confirmed_by')->nullable()->comment('確定者')->constrained('users');
            $table->dateTime('confirmed_at')->nullable()->comment('確定日時');
            $table->foreignId('cancelled_by')->nullable()->comment('取りやめ者')->constrained('users');
            $table->dateTime('cancelled_at')->nullable()->comment('取りやめ日時');
            // 確定・取りやめで＋1。実数の保存では上げない（数える人が別々の行を同時に保存できるように）。
            $table->unsignedInteger('version')->default(1)->comment('バージョン番号（楽観ロック）');
            $table->timestamps();

            $table->unique(['company_id', 'stocktake_no']);
            $table->index(['company_id', 'stocktake_date']);
            // 棚卸中の確認（実施中の棚卸）と、最後に確定した棚卸の取得に使う。
            $table->index(['warehouse_id', 'status', 'stocktake_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktakes');
    }
};
