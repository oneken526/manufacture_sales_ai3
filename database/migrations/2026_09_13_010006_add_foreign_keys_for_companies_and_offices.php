<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 001の時点ではcompanies/officesが未作成だったため、users・rolesの各列にFK制約を付けられなかった。
     * 002でテーブルが揃ったのでここで付与する（既存マイグレーションは書き換えない方針）。
     *
     * 適用時の注意: 開発DBにはcompany_id=1のユーザーが既に存在するため、参照先の会社が無い状態で
     * このマイグレーションを走らせると制約追加に失敗する。フェーズ1適用時は
     * `php artisan migrate:fresh --seed` で作り直すこと（coding_plan フェーズ1 / issues I1）。
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('company_id')->references('id')->on('companies');
            $table->foreign('office_id')->references('id')->on('offices');
        });

        Schema::table('roles', function (Blueprint $table) {
            // NULL = 全社共通ロール。NULLはFK制約のチェック対象外のため、そのまま許容される。
            $table->foreign('company_id')->references('id')->on('companies');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['office_id']);
            $table->dropForeign(['company_id']);
        });
    }
};
