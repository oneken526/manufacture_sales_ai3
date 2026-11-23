<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 倉庫間移動（ヘッダ）。出庫 → 着荷確定の2段階（004a design_transfer.html / D8）。
 *
 * 在庫調整（移動差異）が inventory_transfer_id でこの表を指すため、在庫調整より先に作る。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transfers', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            // 接頭辞TR＋出庫日の年月6桁＋連番4桁（例 TR2026110001）。
            $table->string('transfer_no', 30)->comment('移動番号');
            $table->foreignId('from_warehouse_id')->comment('移動元倉庫ID')->constrained('warehouses');
            $table->foreignId('to_warehouse_id')->comment('移動先倉庫ID')->constrained('warehouses');
            $table->date('transfer_date')->comment('出庫日');
            $table->date('arrival_date')->nullable()->comment('着荷日');
            $table->string('note', 500)->nullable()->comment('備考');
            $table->unsignedTinyInteger('status')->comment('状態'); // 1:移動中 2:着荷済 3:取消済
            $table->foreignId('created_by')->comment('登録者')->constrained('users');
            $table->foreignId('arrived_by')->nullable()->comment('着荷確定者')->constrained('users');
            $table->foreignId('cancelled_by')->nullable()->comment('取消者')->constrained('users');
            $table->dateTime('cancelled_at')->nullable()->comment('取消日時');
            $table->unsignedInteger('version')->default(1)->comment('バージョン番号（楽観ロック）');
            $table->timestamps();

            $table->unique(['company_id', 'transfer_no']);
            $table->index(['company_id', 'transfer_date']);
            // 移動中の数（移動先へ向かっている移動）の集計に使う。
            $table->index(['to_warehouse_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transfers');
    }
};
