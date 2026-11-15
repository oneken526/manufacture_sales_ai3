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
        Schema::create('h_customers', function (Blueprint $table) {
            $table->id()->comment('履歴ID');
            $table->foreignId('customer_id')->comment('得意先ID')->constrained('customers');
            $table->unsignedTinyInteger('action')->comment('変更種別'); // 1:created 2:updated 3:deleted
            $table->foreignId('changed_by')->comment('変更者')->constrained('users');
            $table->dateTime('changed_at')->comment('変更日時');
            // スナップショット列。型・桁は本体と厳密に一致させる。
            $table->unsignedBigInteger('company_id')->nullable()->comment('会社ID');
            $table->string('code', 20)->nullable()->comment('得意先コード');
            $table->string('name', 100)->nullable()->comment('得意先名');
            $table->string('address', 255)->nullable()->comment('住所');
            $table->decimal('credit_limit', 15, 2)->nullable()->comment('与信限度額');
            $table->tinyInteger('closing_day')->nullable()->comment('締め日');
            $table->string('payment_terms', 100)->nullable()->comment('支払条件');
            $table->unsignedTinyInteger('rounding_method')->nullable()->comment('端数処理方式');
            $table->boolean('is_group_company')->nullable()->comment('グループ会社識別フラグ');
            $table->boolean('is_active')->nullable()->comment('有効/無効フラグ');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('h_customers');
    }
};
