<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 商品マスタにロット管理の設定を足す（004a design.html S5 / D2〜D4）。
 *
 * ロット管理する商品は、在庫を「商品×倉庫×ロット」で持つ。期限の必須・期限間近の日数は
 * ロット管理する商品だけが持つ設定で、しない商品は保存時に false／NULL にする（FormRequest）。
 * h_products にも同じ列を足し、変更の履歴に残す。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_lot_managed')->default(false)->after('is_sold_by_weight')->comment('ロット管理フラグ');
            $table->boolean('expiry_required')->default(false)->after('is_lot_managed')->comment('賞味期限必須フラグ');
            // 空なら30日（Lot::expiryStatus()）。1〜999。
            $table->unsignedSmallInteger('expiry_warning_days')->nullable()->after('expiry_required')->comment('期限間近日数');
        });

        Schema::table('h_products', function (Blueprint $table) {
            $table->boolean('is_lot_managed')->default(false)->after('is_sold_by_weight')->comment('ロット管理フラグ');
            $table->boolean('expiry_required')->default(false)->after('is_lot_managed')->comment('賞味期限必須フラグ');
            $table->unsignedSmallInteger('expiry_warning_days')->nullable()->after('expiry_required')->comment('期限間近日数');
        });
    }

    public function down(): void
    {
        Schema::table('h_products', function (Blueprint $table) {
            $table->dropColumn(['is_lot_managed', 'expiry_required', 'expiry_warning_days']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['is_lot_managed', 'expiry_required', 'expiry_warning_days']);
        });
    }
};
