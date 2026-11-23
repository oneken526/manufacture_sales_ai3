<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 入庫（ヘッダ）。登録した時点で在庫が増える1段階の伝票（004a design_receipt.html / D6）。
 *
 * 登録したあとは直さない。間違えたら取り消して登録し直す（状態で表し、削除しない。deleted_at を持たない）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_receipts', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            // 接頭辞RC＋入庫日の年月6桁＋連番4桁（例 RC2026110001）。003 の採番の仕組みを使う（S7）。
            $table->string('receipt_no', 30)->comment('入庫番号');
            $table->date('receipt_date')->comment('入庫日');
            $table->foreignId('warehouse_id')->comment('倉庫ID')->constrained('warehouses');
            $table->unsignedTinyInteger('receipt_type')->comment('入庫区分'); // 1:仕入入庫 2:その他
            $table->string('note', 500)->nullable()->comment('備考');
            $table->unsignedTinyInteger('status')->comment('状態'); // 1:登録済 2:取消済
            $table->foreignId('created_by')->comment('登録者')->constrained('users');
            $table->foreignId('cancelled_by')->nullable()->comment('取消者')->constrained('users');
            $table->dateTime('cancelled_at')->nullable()->comment('取消日時');
            // 楽観ロック専用（取り消しで＋1）。画面には出さない。
            $table->unsignedInteger('version')->default(1)->comment('バージョン番号（楽観ロック）');
            $table->timestamps();

            $table->unique(['company_id', 'receipt_no']);
            // 一覧の既定の並び（入庫日の降順）に使う。
            $table->index(['company_id', 'receipt_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_receipts');
    }
};
