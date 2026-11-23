<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 在庫調整（ヘッダ）。理由を決まった区分から選ぶ1段階の伝票（004a design_adjustment.html / D7）。
 *
 * 移動の着荷確定で着いた数が少なかったときの差（移動差異）も、この表に inventory_transfer_id 付きで入る。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_adjustments', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            // 接頭辞AD＋調整日の年月6桁＋連番4桁（例 AD2026110001）。
            $table->string('adjustment_no', 30)->comment('調整番号');
            $table->date('adjustment_date')->comment('調整日'); // 移動差異は着荷日
            $table->foreignId('warehouse_id')->comment('倉庫ID')->constrained('warehouses'); // 移動差異は移動先
            // 1:廃棄 2:メーカー返却 3:破損 4:紛失 5:見本・社内使用 6:数え直し 9:その他（App\Enums\AdjustmentReason）。
            $table->unsignedTinyInteger('reason')->comment('理由');
            $table->string('note', 500)->nullable()->comment('備考');
            // 移動差異のとき元の移動。画面から登録した調整は NULL。移動差異の調整は単独で取り消せない。
            $table->foreignId('inventory_transfer_id')->nullable()->comment('移動ID')->constrained('inventory_transfers');
            $table->unsignedTinyInteger('status')->comment('状態'); // 1:登録済 2:取消済
            $table->foreignId('created_by')->comment('登録者')->constrained('users');
            $table->foreignId('cancelled_by')->nullable()->comment('取消者')->constrained('users');
            $table->dateTime('cancelled_at')->nullable()->comment('取消日時');
            $table->unsignedInteger('version')->default(1)->comment('バージョン番号（楽観ロック）');
            $table->timestamps();

            $table->unique(['company_id', 'adjustment_no']);
            $table->index(['company_id', 'adjustment_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_adjustments');
    }
};
