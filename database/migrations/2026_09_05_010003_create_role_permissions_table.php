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
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->comment('ロールID')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->comment('権限ID')->constrained('permissions')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable()->comment('作成日時');

            $table->primary(['role_id', 'permission_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
    }
};
