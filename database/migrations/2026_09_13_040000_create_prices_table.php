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
        Schema::create('prices', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            // NULL = 全得意先共通価格。値あり = その得意先だけの個別価格。
            $table->foreignId('customer_id')->nullable()->comment('得意先ID')->constrained('customers');
            $table->foreignId('product_id')->comment('商品ID')->constrained('products');
            $table->decimal('unit_price', 15, 2)->comment('単価');
            $table->date('valid_from')->comment('適用開始日');
            // NULLは無期限。
            $table->date('valid_to')->nullable()->comment('適用終了日');
            // 値が大きいほど優先。得意先指定あり=10 / 全得意先共通=0 を自動設定する。
            // 5〜9は得意先グループ価格用の予約枠（002では未実装。spec S5 / issues D7）。
            $table->integer('priority')->comment('優先順位');
            $table->timestamps();
            $table->softDeletes();
            // is_active列は持たない。無効化は適用期間（valid_to）で表現する（spec S4 / issues D6）。

            // 同一の得意先×商品で適用期間が重なるレコードを許容するため、ユニーク制約は張らない
            // （キャンペーン価格などで併存し得る。対象日で1件に絞る判定はモデル側で行う）。
            $table->index(['company_id', 'product_id', 'customer_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('prices');
    }
};
