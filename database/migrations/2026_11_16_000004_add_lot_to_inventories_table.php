<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 在庫の行を「商品×倉庫×ロット」にする（004a design.html S4 / D14）。
 *
 * ロット管理しない商品の行は lot_id が NULL。MySQL（MariaDB）の UNIQUE は NULL どうしを重複と
 * みなさないため、UNIQUE(product_id, warehouse_id, lot_id) では「ロット無しの行」が同じ商品×倉庫に
 * 何行もできてしまう。そこで lot_id の NULL を 0 に置き換えた生成列 lot_key を UNIQUE に含める。
 * lot_id 自体は NULL のままなので、外部キーと「ロット無し」の意味は崩れない。
 *
 * 既存の行は lot_id が NULL（＝ロット無し）のまま有効で、lot_key は 0 になる。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventories', function (Blueprint $table) {
            $table->foreignId('lot_id')->nullable()->after('warehouse_id')->comment('ロットID')->constrained('lots');

            $lotKey = $table->unsignedBigInteger('lot_key')->after('lot_id')->comment('ロットキー（一意制約用。ロット無しは0）');

            // SQLite（Feature テストの :memory:）は既存の表に STORED の生成列を足せない
            // （ALTER TABLE ADD COLUMN の制約）。UNIQUE を張れる VIRTUAL にして、同じ一意の制約を守る。
            if (DB::connection()->getDriverName() === 'sqlite') {
                $lotKey->virtualAs('IFNULL(lot_id, 0)');
            } else {
                $lotKey->storedAs('IFNULL(lot_id, 0)');
            }
        });

        Schema::table('inventories', function (Blueprint $table) {
            // 新しい UNIQUE を先に作ってから古い UNIQUE を外す。product_id の外部キーが古い UNIQUE を
            // 索引として使っているため、先に外すと「外部キーに必要な索引」として拒否される。
            $table->unique(['product_id', 'warehouse_id', 'lot_key']);
        });

        Schema::table('inventories', function (Blueprint $table) {
            $table->dropUnique(['product_id', 'warehouse_id']);
        });
    }

    public function down(): void
    {
        Schema::table('inventories', function (Blueprint $table) {
            $table->unique(['product_id', 'warehouse_id']);
        });

        // 生成列は lot_id を参照しているため、lot_id より先に消す。
        Schema::table('inventories', function (Blueprint $table) {
            $table->dropUnique(['product_id', 'warehouse_id', 'lot_key']);
            $table->dropColumn('lot_key');
        });

        Schema::table('inventories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lot_id');
        });
    }
};
