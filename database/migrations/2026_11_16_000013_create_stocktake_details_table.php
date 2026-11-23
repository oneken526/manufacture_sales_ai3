<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 棚卸表の行（004a design_stocktake.html）。
 *
 * 帳簿の数（book_quantity）は開始のときの実在庫の写し。数える人が帳簿の数につられないよう、
 * 実施中は入力の画面・詳細に出さない（D9）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocktake_details', function (Blueprint $table) {
            $table->id()->comment('ID');
            // company_id を持たない。会社による絞り込みは必ず親の棚卸を経由する（横断注意）。
            $table->foreignId('stocktake_id')->comment('棚卸ID')->constrained('stocktakes');
            $table->unsignedInteger('line_no')->comment('明細行番号');
            // 開始のときに写した在庫の行。足した行は確定のときに用意した在庫の行を入れる。
            $table->foreignId('inventory_id')->nullable()->comment('在庫ID')->constrained('inventories');
            $table->foreignId('product_id')->comment('商品ID')->constrained('products');
            $table->foreignId('lot_id')->nullable()->comment('ロットID')->constrained('lots');
            $table->decimal('book_quantity', 15, 2)->comment('帳簿数量'); // 足した行は0
            $table->decimal('counted_quantity', 15, 2)->nullable()->comment('実棚数量'); // 未入力は NULL
            $table->boolean('is_added')->default(false)->comment('追加行フラグ');
            $table->foreignId('counted_by')->nullable()->comment('入力者')->constrained('users');
            $table->dateTime('counted_at')->nullable()->comment('入力日時');
            $table->timestamps();

            $table->unique(['stocktake_id', 'line_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktake_details');
    }
};
