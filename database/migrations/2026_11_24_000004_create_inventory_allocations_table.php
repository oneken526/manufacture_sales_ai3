<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 引当の行（004b design.html S5 / D15）。「受注明細×在庫の行」ごとに、今押さえている数を持つ。
 *
 * DB設計書の「引当1回ごとの行＋状態」ではなく、分割出荷・一部解除で数が分かれても持てる形にした。
 * 引当・解除・出荷の経過は在庫の履歴（inventory_transactions）に残るため、状態の列は持たない。
 * quantity が0になったら行を消す（物理削除）。出荷明細は在庫の行を直接指し、この行を参照しない。
 *
 * 受注明細の allocated_quantity ＝ その明細の行の quantity の合計、在庫の行の allocated_quantity ＝ その在庫の行を
 * 指す行の quantity の合計。3つは同じトランザクションで合わせて更新する（S5）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_allocations', function (Blueprint $table) {
            $table->id()->comment('ID');
            // company_id は持たない。会社による絞り込みは受注明細（＝受注）を経由する（横断注意）。
            $table->foreignId('order_detail_id')->comment('受注明細ID')->constrained('order_details');
            $table->foreignId('inventory_id')->comment('在庫ID')->constrained('inventories');
            $table->decimal('quantity', 15, 2)->comment('引当数'); // 0より大きい
            // そのうち出荷指示を出した数（≦ quantity）。引当解除できるのは quantity − instructed_quantity だけ。
            $table->decimal('instructed_quantity', 15, 2)->default(0)->comment('出荷指示中の数');
            $table->dateTime('allocated_at')->comment('最初に引き当てた日時');
            $table->timestamps();

            $table->unique(['order_detail_id', 'inventory_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_allocations');
    }
};
