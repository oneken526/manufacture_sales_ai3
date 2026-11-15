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
        Schema::create('customers', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            $table->string('code', 20)->comment('得意先コード');
            $table->string('name', 100)->comment('得意先名');
            $table->string('address', 255)->nullable()->comment('住所');
            $table->decimal('credit_limit', 15, 2)->nullable()->comment('与信限度額');
            // 1〜28の日付指定、または99（月末）。29〜31は月によって存在しないため許容しない。
            $table->tinyInteger('closing_day')->nullable()->comment('締め日');
            $table->string('payment_terms', 100)->nullable()->comment('支払条件');
            // 消費税の端数処理方式（1:四捨五入 2:切り捨て 3:切り上げ）。000のS3金額計算ルールが
            // 「端数処理は得意先マスタの設定に従う」としているため002で追加した列。
            $table->unsignedTinyInteger('rounding_method')->default(1)->comment('端数処理方式');
            $table->boolean('is_group_company')->default(false)->comment('グループ会社識別フラグ');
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
        Schema::dropIfExists('customers');
    }
};
