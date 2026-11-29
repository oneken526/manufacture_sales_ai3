<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * バッチの実行履歴（004b design.html S10・S15、design_allocation_batch.html）。
 *
 * 004b の一括引当が初めて使う。005 の締め請求・入金消込も同じテーブルを使う（バッチ名で分ける）。
 * 多重起動の判定は「同じ会社・同じバッチ名で実行中」の行があるか（会社の行の悲観ロックの中で確かめる）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batch_execution_logs', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            $table->string('batch_name', 100)->comment('バッチ名'); // App\Enums\BatchName
            $table->foreignId('executed_by')->comment('実行者')->constrained('users');
            // 実行の条件（例：{"delivery_date_to": "2026-11-30", "warehouse_id": 1}）。
            $table->json('conditions')->nullable()->comment('実行の条件');
            $table->dateTime('started_at')->comment('開始日時');
            $table->dateTime('finished_at')->nullable()->comment('終了日時'); // 実行中は空
            $table->unsignedInteger('total_count')->default(0)->comment('処理対象件数');
            $table->unsignedInteger('success_count')->default(0)->comment('正常処理件数');
            $table->unsignedInteger('error_count')->default(0)->comment('エラー件数');
            $table->unsignedTinyInteger('status')->comment('状態'); // 1:実行中 2:正常終了 3:異常終了
            // 内訳と対象ごとの結果（一括引当：{"allocated", "partial", "none", "orders": [...]}）。
            $table->json('result_summary')->nullable()->comment('結果の内訳');
            $table->text('error_message')->nullable()->comment('エラーの内容');
            $table->timestamps();

            $table->index(['company_id', 'batch_name', 'status']);
            $table->index(['company_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_execution_logs');
    }
};
