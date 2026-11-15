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
        Schema::create('h_user_roles', function (Blueprint $table) {
            $table->id()->comment('履歴ID');
            $table->foreignId('user_id')->comment('ユーザーID')->constrained('users');
            $table->foreignId('role_id')->comment('ロールID')->constrained('roles');
            $table->unsignedTinyInteger('action')->comment('変更種別'); // 1:granted 2:revoked
            $table->foreignId('changed_by')->comment('変更者')->constrained('users');
            $table->dateTime('changed_at')->comment('変更日時');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('h_user_roles');
    }
};
