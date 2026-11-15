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
        Schema::create('h_companies', function (Blueprint $table) {
            $table->id()->comment('履歴ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            $table->unsignedTinyInteger('action')->comment('変更種別'); // 1:created 2:updated 3:deleted
            $table->foreignId('changed_by')->comment('変更者')->constrained('users');
            $table->dateTime('changed_at')->comment('変更日時');
            // スナップショット列。型・桁は本体と厳密に一致させる（不一致は実行時エラーになる）。
            $table->string('code', 20)->nullable()->comment('会社コード');
            $table->string('name', 100)->nullable()->comment('会社名');
            $table->boolean('is_group_company')->nullable()->comment('グループ会社識別フラグ');
            $table->boolean('is_active')->nullable()->comment('有効/無効フラグ');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('h_companies');
    }
};
