<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ロットの変更の履歴（004a design.html S5。000 S6 の h_ テーブルの形）。
 *
 * ロットは削除しないため、記録するのは作成（入庫・棚卸）と期限の訂正だけ。
 * company_id は変更時点の写し（スナップショット）で、会社の絞り込みには使わない（履歴のモデルは会社のスコープを持たない）。
 * そのため、必ずロット（Lot::histories()）を経由して取得する。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('h_lots', function (Blueprint $table) {
            $table->id()->comment('履歴ID');
            $table->foreignId('lot_id')->comment('ロットID')->constrained('lots');
            $table->unsignedTinyInteger('action')->comment('変更種別'); // 1:created 2:updated 3:deleted
            $table->foreignId('changed_by')->comment('変更者')->constrained('users');
            $table->dateTime('changed_at')->comment('変更日時');
            // スナップショット列。型・桁は本体と厳密に一致させる。
            $table->unsignedBigInteger('company_id')->nullable()->comment('会社ID');
            $table->unsignedBigInteger('product_id')->nullable()->comment('商品ID');
            $table->string('lot_no', 50)->nullable()->comment('ロット番号');
            $table->date('expiry_date')->nullable()->comment('賞味期限');
            $table->date('manufactured_date')->nullable()->comment('製造日');
            $table->date('first_received_date')->nullable()->comment('最初の入庫日');

            $table->index(['lot_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('h_lots');
    }
};
