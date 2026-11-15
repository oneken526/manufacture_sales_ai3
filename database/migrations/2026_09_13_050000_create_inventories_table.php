<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('inventories', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            $table->foreignId('product_id')->comment('商品ID')->constrained('products');
            $table->foreignId('warehouse_id')->comment('倉庫ID')->constrained('warehouses');
            $table->decimal('actual_quantity', 15, 2)->default(0)->comment('実在庫数');
            $table->decimal('allocated_quantity', 15, 2)->default(0)->comment('引当残数');
            $table->timestamps();
            $table->softDeletes();
            // is_active列は持たない。無効化は商品・倉庫側で行う（spec S4 / issues D6）。
            //
            // 有効在庫数（実在庫数 − 引当残数）は列として保持せず都度計算する。
            // 保持すると2つの数量との整合を常に取り続ける必要があり、ずれた場合に
            // どちらが正しいか判断できなくなるため。
            //
            // h_inventoriesは作らない。数量の増減履歴はinventory_transactionsが担う（000のS6）。

            // 同一商品・同一倉庫の在庫レコードは1件のみ。
            $table->unique(['product_id', 'warehouse_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventories');
    }
};
