<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 商品マスタに「量り売り」の区分を足す（2026-11-01 ユーザー判断。002 design.html・003 design.html S3）。
 *
 * 量り売りの商品だけ、見積・受注の明細の数量に小数を入力できる（量り売りでない商品は整数に限る）。
 * 今のデータを残したまま php artisan migrate で足すため、create のマイグレーションは書き換えない。
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_sold_by_weight')->default(false)->after('tax_category')->comment('量り売りフラグ');
        });

        Schema::table('h_products', function (Blueprint $table) {
            $table->boolean('is_sold_by_weight')->default(false)->after('tax_category')->comment('量り売りフラグ');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('h_products', function (Blueprint $table) {
            $table->dropColumn('is_sold_by_weight');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('is_sold_by_weight');
        });
    }
};
