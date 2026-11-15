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
        Schema::create('products', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            $table->string('code', 20)->comment('商品コード');
            $table->string('name', 100)->comment('商品名');
            $table->string('spec', 100)->nullable()->comment('規格');
            $table->string('unit', 20)->comment('単位');
            // 標準単価はあくまで基準値。実際の販売単価は価格マスタ（prices）が優先する。
            $table->decimal('standard_price', 15, 2)->nullable()->comment('標準単価');
            $table->decimal('cost_price', 15, 2)->nullable()->comment('仕入単価');
            // 1:標準税率 / 2:軽減税率。税率の数値そのものはconfig('tax.rates')で管理し、
            // 税率改定時もこのコードは変えない。金額計算に必須のため既定値を標準税率とする。
            $table->unsignedTinyInteger('tax_category')->default(1)->comment('税区分');
            // カテゴリマスタは設けず自由入力とする（検索・集計の切り口として使う）。
            $table->string('category', 50)->nullable()->comment('商品カテゴリ');
            $table->boolean('is_active')->default(true)->comment('有効/無効フラグ');
            $table->timestamps();
            $table->softDeletes();

            // コードは会社内で一意。削除済み（deleted_at）の行も含めて一意にし、コードの再利用を防ぐ。
            $table->unique(['company_id', 'code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
