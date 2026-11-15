<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * office_idの掲載順をcompany_idの直下に変更する（docs/db/users.htmlのカラム一覧の並びに合わせる）。
     * 既存マイグレーション（2026_09_06_000000）は変更せず、位置変更のみを追加マイグレーションで行う。
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('office_id')->nullable()->after('company_id')->comment('拠点ID')->change();
        });

        Schema::table('h_users', function (Blueprint $table) {
            $table->unsignedBigInteger('office_id')->nullable()->after('company_id')->comment('拠点ID')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('office_id')->nullable()->after('is_staff')->comment('拠点ID')->change();
        });

        Schema::table('h_users', function (Blueprint $table) {
            $table->unsignedBigInteger('office_id')->nullable()->after('is_staff')->comment('拠点ID')->change();
        });
    }
};
