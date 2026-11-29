<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 出荷（ヘッダ）。出荷指示 → 出荷確定の2段階で、1つの出荷＝1受注×1倉庫（004b design.html S7 / D6・D16）。
 *
 * 予定（出荷予定日・指示数）と実績（出荷日・確定数）を別の列に持つ。確定前の出荷指示は取り消すと論理削除
 * （deleted_at・deleted_by）。出荷確定の取り消しは、同じ出荷を出荷指示済に戻す（作り直さない）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            // 接頭辞SH＋年月6桁＋連番4桁（例 SH2026110001）。003 の採番の仕組みを使う（S11）。
            $table->string('shipment_no', 30)->comment('出荷番号');
            $table->foreignId('order_id')->comment('受注ID')->constrained('orders');
            $table->foreignId('warehouse_id')->comment('出荷倉庫ID')->constrained('warehouses');
            // 空＝得意先の住所。その得意先の納品先だけを選べる（003 申し送り S1）。
            $table->foreignId('delivery_address_id')->nullable()->comment('届け先ID')->constrained('customer_delivery_addresses');
            $table->date('planned_shipment_date')->comment('出荷予定日');
            // 確定で入れる（確定前は空）。005 の売上計上日はこの日を使う。
            $table->date('shipment_date')->nullable()->comment('出荷日');
            $table->unsignedTinyInteger('status')->comment('状態'); // 1:出荷指示済 2:出荷済
            $table->string('note', 500)->nullable()->comment('備考');
            $table->foreignId('created_by')->comment('指示した人')->constrained('users');
            $table->foreignId('confirmed_by')->nullable()->comment('確定した人')->constrained('users');
            $table->dateTime('confirmed_at')->nullable()->comment('確定日時');
            $table->foreignId('deleted_by')->nullable()->comment('取り消した人')->constrained('users');
            // 楽観ロック専用。画面には出さない。
            $table->unsignedInteger('version')->default(1)->comment('バージョン番号（楽観ロック）');
            $table->timestamps();
            $table->softDeletes();

            // 取り消した（論理削除した）行も含めて一意にし、番号の再利用を防ぐ。
            $table->unique(['company_id', 'shipment_no']);
            // 一覧の既定の並び（出荷予定日の昇順）に使う。
            $table->index(['company_id', 'planned_shipment_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
