<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            // 接頭辞SO＋年月6桁＋連番4桁（例 SO2026090001）。見積と同じ採番の仕組みを使う（design.html S2 / D5）。
            $table->string('order_no', 30)->comment('受注番号');
            // 見積から変換した受注は変換元を指す。直接受注はNULL（1見積→1受注。D9）。
            $table->foreignId('quotation_id')->nullable()->comment('見積ID')->constrained('quotations');
            $table->foreignId('customer_id')->comment('得意先ID')->constrained('customers');
            $table->foreignId('staff_id')->comment('担当者ID')->constrained('users');
            $table->date('order_date')->comment('受注日');
            // 納期（D3）。004の出荷が出荷予定日の判断に使う。
            $table->date('delivery_date')->comment('納期');
            // 納品先（D3）。未指定を許容するためNULL可。customer_delivery_addressesはcompany_idを
            // 持たないため、必ず選択中の得意先を経由して検証する。004の出荷が初期値として引き継ぐ。
            $table->foreignId('delivery_address_id')->nullable()->comment('納品先ID')->constrained('customer_delivery_addresses');
            // 1:作成中 / 2:受注確定 / 3:引当済 / 4:一部出荷 / 5:出荷完了 / 6:キャンセル。
            // 遷移可否はOrderStatusへ集約する（design.html S4）。
            $table->unsignedTinyInteger('status')->comment('ステータス');
            // 金額は税抜・消費税・税込の3列（D1）。保存のたびに明細から計算し直す。
            $table->decimal('subtotal_amount', 15, 2)->default(0)->comment('税抜合計金額');
            $table->decimal('tax_amount', 15, 2)->default(0)->comment('消費税額');
            $table->decimal('total_amount', 15, 2)->default(0)->comment('税込合計金額');
            // 受注確定した時点の与信超過額（D8）。超過せずに確定した場合と与信限度額が未設定（0）の
            // 場合はNULL。与信使用額は他の受注の状態変化で常に動くため、確定した瞬間の超過額は
            // その時点にしか確定できない。再確定時は新しい値で上書きする。
            $table->decimal('credit_exceeded_amount', 15, 2)->nullable()->comment('与信超過額');
            // 楽観ロック専用（D7）。画面には出さない。
            $table->unsignedInteger('version')->default(1)->comment('バージョン番号（楽観ロック）');
            $table->timestamps();
            $table->softDeletes();

            // 受注番号は会社内で一意。削除済みの行も含めて一意にし、番号の再利用を防ぐ。
            $table->unique(['company_id', 'order_no']);
            // 一覧の既定の並び（受注日の降順）と検索条件の絞り込みに使う。
            $table->index(['company_id', 'order_date']);
            // 「今週納期の受注」を探す検索条件に使う。
            $table->index(['company_id', 'delivery_date']);
        });

        // 伝票はh_*履歴テーブルを持たない。受注の追跡はorder_status_historiesが担う（000のS6）。
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
