<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 移動明細（004a design_transfer.html）。
 *
 * 移動中の数（在庫一覧の「移動中（入荷待ち）」）は、状態が移動中の移動の明細を
 * 「移動先・商品・ロット」で合計して求める。列には持たない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transfer_details', function (Blueprint $table) {
            $table->id()->comment('ID');
            // 明細は company_id を持たない。会社による絞り込みは必ず親の移動を経由する（横断注意）。
            $table->foreignId('inventory_transfer_id')->comment('移動ID')->constrained('inventory_transfers');
            $table->unsignedInteger('line_no')->comment('明細行番号');
            $table->foreignId('product_id')->comment('商品ID')->constrained('products');
            $table->foreignId('lot_id')->nullable()->comment('ロットID')->constrained('lots');
            $table->decimal('quantity', 15, 2)->comment('出庫数量'); // プラス
            $table->decimal('arrived_quantity', 15, 2)->nullable()->comment('着荷数量');
            // 在庫調整の理由の 3:破損 / 4:紛失。差が無ければ NULL。
            $table->unsignedTinyInteger('shortage_reason')->nullable()->comment('差異理由');
            $table->timestamps();

            $table->unique(['inventory_transfer_id', 'line_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transfer_details');
    }
};
