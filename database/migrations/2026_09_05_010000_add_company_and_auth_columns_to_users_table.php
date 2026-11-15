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
            // companiesテーブルは002マスタ管理で作成されるため、FK制約は002実装時に追加する。
            $table->unsignedBigInteger('company_id')->after('id')->comment('会社ID');
            // staffテーブルも002マスタ管理で作成されるため、FK制約は002実装時に追加する。
            $table->unsignedBigInteger('staff_id')->nullable()->after('company_id');
            $table->boolean('is_active')->default(true)->after('password')->comment('退職フラグ');
            $table->softDeletes();

            $table->index('company_id');
            $table->index('staff_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['company_id']);
            $table->dropIndex(['staff_id']);
            $table->dropColumn(['company_id', 'staff_id', 'is_active', 'deleted_at']);
        });
    }
};
