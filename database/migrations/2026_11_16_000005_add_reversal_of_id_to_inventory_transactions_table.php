<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 在庫の履歴に「取り消した元の履歴」を足す（004a design.html S3 / D13）。
 *
 * 入庫・在庫調整・移動を取り消すときは、元の履歴の行ごとに同じ区分・同じ関連元で数量の符号を
 * 逆にした行を追記し、reversal_of_id に元の行のIDを入れる。元の行は書き換えない（追記だけ）。
 * quantity は 004a から「動かす数の増減」を符号付きで持つ（入庫＋・移動出庫−・調整は増減の符号）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->foreignId('reversal_of_id')->nullable()->after('reference_id')->comment('取消元履歴ID')->constrained('inventory_transactions');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reversal_of_id');
        });
    }
};
