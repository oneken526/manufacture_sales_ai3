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
        Schema::create('h_users', function (Blueprint $table) {
            $table->id()->comment('履歴ID');
            $table->foreignId('user_id')->comment('ユーザーID')->constrained('users');
            $table->unsignedTinyInteger('action')->comment('変更種別'); // 1:created 2:updated 3:deleted
            $table->foreignId('changed_by')->comment('変更者')->constrained('users');
            $table->dateTime('changed_at')->comment('変更日時');
            $table->unsignedBigInteger('company_id')->nullable()->comment('会社ID');
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->string('name', 100)->nullable()->comment('ユーザー名');
            $table->string('email', 255)->nullable()->comment('メールアドレス');
            $table->boolean('is_active')->nullable()->comment('退職フラグ');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('h_users');
    }
};
