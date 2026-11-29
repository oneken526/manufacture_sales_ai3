<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 返品明細（004b design.html S9・S15）。出荷明細ごとに、良品・不良品と入れた倉庫・数を持つ。
 *
 * ロットは出荷明細の在庫の行から決まる（元のロットへ戻す。不良品の倉庫へ入れるときも同じロット）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_details', function (Blueprint $table) {
            $table->id()->comment('ID');
            // 明細は company_id を持たない。会社による絞り込みは必ず親の返品を経由する（横断注意）。
            $table->foreignId('return_id')->comment('返品ID')->constrained('returns');
            $table->unsignedInteger('line_no')->comment('明細行番号');
            $table->foreignId('shipment_detail_id')->comment('出荷明細ID')->constrained('shipment_details');
            // condition は MariaDB/MySQL の予約語。Eloquent・クエリビルダーは列名を引用符で囲むため使えるが、
            // whereRaw などで生の SQL に書くときは `condition` と囲むこと。
            $table->unsignedTinyInteger('condition')->comment('良品・不良品'); // 1:良品 2:不良品
            // 良品は通常の倉庫、不良品は不良品の倉庫。
            $table->foreignId('warehouse_id')->comment('入れた倉庫ID')->constrained('warehouses');
            $table->decimal('quantity', 15, 2)->comment('数量'); // プラス
            $table->timestamps();

            $table->unique(['return_id', 'line_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_details');
    }
};
