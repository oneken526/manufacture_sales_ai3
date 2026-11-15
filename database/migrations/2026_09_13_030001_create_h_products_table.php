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
        Schema::create('h_products', function (Blueprint $table) {
            $table->id()->comment('履歴ID');
            $table->foreignId('product_id')->comment('商品ID')->constrained('products');
            $table->unsignedTinyInteger('action')->comment('変更種別'); // 1:created 2:updated 3:deleted
            $table->foreignId('changed_by')->comment('変更者')->constrained('users');
            $table->dateTime('changed_at')->comment('変更日時');
            // スナップショット列。型・桁は本体と厳密に一致させる。
            $table->unsignedBigInteger('company_id')->nullable()->comment('会社ID');
            $table->string('code', 20)->nullable()->comment('商品コード');
            $table->string('name', 100)->nullable()->comment('商品名');
            $table->string('spec', 100)->nullable()->comment('規格');
            $table->string('unit', 20)->nullable()->comment('単位');
            $table->decimal('standard_price', 15, 2)->nullable()->comment('標準単価');
            $table->decimal('cost_price', 15, 2)->nullable()->comment('仕入単価');
            $table->unsignedTinyInteger('tax_category')->nullable()->comment('税区分');
            $table->string('category', 50)->nullable()->comment('商品カテゴリ');
            $table->boolean('is_active')->nullable()->comment('有効/無効フラグ');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('h_products');
    }
};
