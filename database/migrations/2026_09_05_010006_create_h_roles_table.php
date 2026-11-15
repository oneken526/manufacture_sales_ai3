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
        Schema::create('h_roles', function (Blueprint $table) {
            $table->id()->comment('履歴ID');
            $table->foreignId('role_id')->comment('ロールID')->constrained('roles');
            $table->unsignedTinyInteger('action')->comment('変更種別'); // 1:created 2:updated 3:deleted
            $table->foreignId('changed_by')->comment('変更者')->constrained('users');
            $table->dateTime('changed_at')->comment('変更日時');
            $table->unsignedBigInteger('company_id')->nullable()->comment('会社ID');
            $table->string('name', 50)->nullable()->comment('ロール名');
            $table->string('description', 255)->nullable()->comment('ロールの説明');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('h_roles');
    }
};
