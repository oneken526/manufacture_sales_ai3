<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 返品（ヘッダ）。登録した時点で在庫に入る1段階の伝票で、1つの出荷に対して登録する（004b design.html S9 / D10）。
 *
 * 登録したあとは直さない。間違えたら取り消して登録し直す（状態で表し、削除しない）。元の受注は変えない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returns', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            // 接頭辞RT＋年月6桁＋連番4桁（例 RT2026110001）。
            $table->string('return_no', 30)->comment('返品番号');
            $table->foreignId('shipment_id')->comment('出荷ID')->constrained('shipments');
            $table->date('return_date')->comment('返品日');
            $table->unsignedTinyInteger('reason')->comment('返品理由'); // 1:品違い 2:破損・不良 3:数量違い 4:得意先の都合 9:その他
            $table->string('note', 500)->nullable()->comment('備考');
            $table->unsignedTinyInteger('status')->comment('状態'); // 1:登録済 2:取消済
            $table->foreignId('created_by')->comment('登録者')->constrained('users');
            $table->foreignId('cancelled_by')->nullable()->comment('取消者')->constrained('users');
            $table->dateTime('cancelled_at')->nullable()->comment('取消日時');
            // 楽観ロック専用（取り消しで＋1）。画面には出さない。
            $table->unsignedInteger('version')->default(1)->comment('バージョン番号（楽観ロック）');
            $table->timestamps();

            $table->unique(['company_id', 'return_no']);
            // 一覧の既定の並び（返品日の降順）に使う。
            $table->index(['company_id', 'return_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('returns');
    }
};
