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
        Schema::create('inventory_transactions', function (Blueprint $table) {
            $table->id()->comment('履歴ID');
            // company_id列は持たない。会社への紐づけは在庫レコード経由で辿る（spec S2）。
            $table->foreignId('inventory_id')->comment('在庫ID')->constrained('inventories');
            $table->unsignedTinyInteger('transaction_type')->comment('区分'); // 1:入庫 2:出庫 3:引当 4:引当解除
            $table->decimal('quantity', 15, 2)->comment('数量');
            $table->unsignedTinyInteger('reference_type')->nullable()->comment('関連元区分'); // 1:受注 2:出荷 3:棚卸調整
            $table->unsignedBigInteger('reference_id')->nullable()->comment('関連元ID');
            $table->dateTime('occurred_at')->comment('発生日時');
            // 追記専用（イミュータブル）のためupdated_at・deleted_atは持たない。
            // 訂正が必要な場合は既存行を書き換えず、相殺するレコードを追加する。
            $table->timestamp('created_at')->nullable()->comment('作成日時');

            $table->index(['inventory_id', 'occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_transactions');
    }
};
