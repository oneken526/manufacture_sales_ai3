<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 打ち切りの記録（004b design.html S8・S15）。受注明細の受注残を「もう出荷しない」と決めた記録を1行ずつ残す。
 *
 * 打ち切りの取り消しは作らない（間違えたら新しい受注で出す）ため、追記だけで更新しない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_detail_closings', function (Blueprint $table) {
            $table->id()->comment('ID');
            // company_id は持たない。会社による絞り込みは受注明細（＝受注）を経由する（横断注意）。
            $table->foreignId('order_detail_id')->comment('受注明細ID')->constrained('order_details');
            $table->decimal('quantity', 15, 2)->comment('打ち切った数');
            $table->string('reason', 200)->comment('理由');
            $table->foreignId('closed_by')->comment('打ち切った人')->constrained('users');
            $table->dateTime('closed_at')->comment('打ち切った日時');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_detail_closings');
    }
};
