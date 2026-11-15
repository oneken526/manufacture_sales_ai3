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
        Schema::create('h_prices', function (Blueprint $table) {
            $table->id()->comment('履歴ID');
            $table->foreignId('price_id')->comment('価格ID')->constrained('prices');
            $table->unsignedTinyInteger('action')->comment('変更種別'); // 1:created 2:updated 3:deleted
            $table->foreignId('changed_by')->comment('変更者')->constrained('users');
            $table->dateTime('changed_at')->comment('変更日時');
            // スナップショット列。型・桁は本体と厳密に一致させる。
            $table->unsignedBigInteger('company_id')->nullable()->comment('会社ID');
            $table->unsignedBigInteger('customer_id')->nullable()->comment('得意先ID');
            $table->unsignedBigInteger('product_id')->nullable()->comment('商品ID');
            $table->decimal('unit_price', 15, 2)->nullable()->comment('単価');
            $table->date('valid_from')->nullable()->comment('適用開始日');
            $table->date('valid_to')->nullable()->comment('適用終了日');
            $table->integer('priority')->nullable()->comment('優先順位');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('h_prices');
    }
};
