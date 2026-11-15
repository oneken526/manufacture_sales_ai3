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
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['staff_id']);
            $table->dropColumn('staff_id');

            // 見積書等の担当者として計上するかどうかのフラグ。offices/staffは002未実装のため
            // office_idにFK制約は付与しない。
            $table->boolean('is_staff')->default(false)->after('is_active')->comment('担当者計上フラグ');
            $table->unsignedBigInteger('office_id')->nullable()->after('is_staff')->comment('拠点ID');
        });

        Schema::table('h_users', function (Blueprint $table) {
            $table->dropColumn('staff_id');
            $table->boolean('is_staff')->nullable()->after('is_active')->comment('担当者計上フラグ');
            $table->unsignedBigInteger('office_id')->nullable()->after('is_staff')->comment('拠点ID');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('h_users', function (Blueprint $table) {
            $table->dropColumn(['is_staff', 'office_id']);
            $table->unsignedBigInteger('staff_id')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_staff', 'office_id']);
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->index('staff_id');
        });
    }
};
