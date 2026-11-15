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
        Schema::create('roles', function (Blueprint $table) {
            $table->id()->comment('ID');
            // NULL = 全社共通ロール、値あり = 会社固有ロール。companiesテーブルは002で作成されるためFK制約は002実装時に追加する。
            $table->unsignedBigInteger('company_id')->nullable()->comment('会社ID');
            $table->string('name', 50)->comment('ロール名');
            $table->string('description', 255)->nullable()->comment('ロールの説明');
            $table->timestamps();
            $table->softDeletes();

            $table->index('company_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
