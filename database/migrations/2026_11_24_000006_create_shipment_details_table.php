<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 出荷明細（004b design.html S7・S15）。引当の行（ロットごと）から作り、在庫の行（倉庫×商品×ロット）を直接指す。
 *
 * 1つの受注明細がロットをまたいで引き当ててあれば、出荷明細も2行になる。同じ出荷の中で同じ
 * 「受注明細×在庫の行」は1行。確定数0の行も「出せなかった」記録として残す。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_details', function (Blueprint $table) {
            $table->id()->comment('ID');
            // 明細は company_id を持たない。会社による絞り込みは必ず親の出荷を経由する（横断注意）。
            $table->foreignId('shipment_id')->comment('出荷ID')->constrained('shipments');
            $table->unsignedInteger('line_no')->comment('明細行番号');
            $table->foreignId('order_detail_id')->comment('受注明細ID')->constrained('order_details');
            $table->foreignId('inventory_id')->comment('在庫ID')->constrained('inventories');
            $table->decimal('instructed_quantity', 15, 2)->comment('指示数');
            // 確定のときに入れる（確定前は空）。0以上・指示数以下。
            $table->decimal('quantity', 15, 2)->nullable()->comment('確定数');
            $table->timestamps();

            $table->unique(['shipment_id', 'order_detail_id', 'inventory_id']);
            $table->unique(['shipment_id', 'line_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_details');
    }
};
