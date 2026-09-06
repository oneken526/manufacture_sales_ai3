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
            $table->id();
            $table->foreignId('role_id')->constrained('roles');
            $table->unsignedTinyInteger('action'); // 1:created 2:updated 3:deleted
            $table->foreignId('changed_by')->constrained('users');
            $table->dateTime('changed_at');
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name', 50)->nullable();
            $table->string('description', 255)->nullable();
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
