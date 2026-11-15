<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * users.nameをLaravel標準のVARCHAR(255)からDB設計書どおりのVARCHAR(100)へ揃える
     * （docs/db/users.html）。h_users.nameがVARCHAR(100)のため、101文字以上の氏名を保存すると
     * usersへのINSERT直後にHasHistoryLogのh_users INSERTがMySQLのstrictモードでエラー1406になる。
     * 既存マイグレーション（0001_01_01_000000）は変更せず、追加マイグレーションで桁を合わせる。
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name', 100)->comment('ユーザー名')->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name', 255)->comment('ユーザー名')->change();
        });
    }
};
