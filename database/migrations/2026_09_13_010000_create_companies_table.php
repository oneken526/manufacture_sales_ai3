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
        Schema::create('companies', function (Blueprint $table) {
            $table->id()->comment('ID');
            // マルチ会社の起点そのものであるため、companiesだけはcompany_id列を持たない。
            // コードはシステム全体で一意（他マスタは会社内で一意）。削除済みのコードも再利用しない。
            $table->string('code', 20)->unique()->comment('会社コード');
            $table->string('name', 100)->comment('会社名');
            // グループ会社間取引（008の内部取引・連結消去）の判定に使う。
            $table->boolean('is_group_company')->default(false)->comment('グループ会社識別フラグ');
            $table->boolean('is_active')->default(true)->comment('有効/無効フラグ');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
