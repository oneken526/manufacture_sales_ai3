<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 入庫明細（004a design_receipt.html）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_receipt_details', function (Blueprint $table) {
            $table->id()->comment('ID');
            // 明細は company_id を持たない。会社による絞り込みは必ず親の入庫を経由する（横断注意）。
            $table->foreignId('inventory_receipt_id')->comment('入庫ID')->constrained('inventory_receipts');
            $table->unsignedInteger('line_no')->comment('明細行番号');
            $table->foreignId('product_id')->comment('商品ID')->constrained('products');
            // ロット管理する商品は決めたロットのID、しない商品は NULL。
            $table->foreignId('lot_id')->nullable()->comment('ロットID')->constrained('lots');
            $table->decimal('quantity', 15, 2)->comment('数量'); // プラス
            $table->timestamps();

            $table->unique(['inventory_receipt_id', 'line_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_receipt_details');
    }
};
