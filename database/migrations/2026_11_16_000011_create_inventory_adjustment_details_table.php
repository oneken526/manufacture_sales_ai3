<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 在庫調整明細（004a design_adjustment.html）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_adjustment_details', function (Blueprint $table) {
            $table->id()->comment('ID');
            // 明細は company_id を持たない。会社による絞り込みは必ず親の在庫調整を経由する（横断注意）。
            $table->foreignId('inventory_adjustment_id')->comment('在庫調整ID')->constrained('inventory_adjustments');
            $table->unsignedInteger('line_no')->comment('明細行番号');
            $table->foreignId('product_id')->comment('商品ID')->constrained('products');
            $table->foreignId('lot_id')->nullable()->comment('ロットID')->constrained('lots');
            // 符号付き（増＝＋、減＝−。0は入らない）。
            $table->decimal('quantity', 15, 2)->comment('増減数量');
            $table->timestamps();

            // 自動で付く名前は MariaDB の上限（64文字）を超えるため、名前を明示する。
            $table->unique(['inventory_adjustment_id', 'line_no'], 'inventory_adjustment_details_adjustment_line_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_adjustment_details');
    }
};
