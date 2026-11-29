<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 在庫の履歴に「誰の操作か」を足す（004b design.html S6）。
 *
 * 引当・引当解除には伝票が無く、伝票の登録者でたどれないため。在庫を動かすサービスがログイン中の人を入れる
 * （004a の入口も今後は入れる。既存の行は空のまま。004a D11 は変えない）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->after('occurred_at')->comment('操作者')->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
