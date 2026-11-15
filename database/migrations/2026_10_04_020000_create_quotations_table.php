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
        Schema::create('quotations', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            // 接頭辞Q＋年月6桁＋連番4桁（例 Q2026090001）。連番は会社ごと・年月ごとにリセットする。
            // 同時実行時の重複はこのUNIQUE制約を最終的な担保とし、重複時は採番からやり直す（design.html S2 / D5）。
            $table->string('quotation_no', 30)->comment('見積番号');
            $table->foreignId('customer_id')->comment('得意先ID')->constrained('customers');
            // 担当者はis_staffがtrueのユーザー。選択肢の絞り込みはUserのスコープが担う（issues Q1）。
            $table->foreignId('staff_id')->comment('担当者ID')->constrained('users');
            $table->date('quotation_date')->comment('見積日');
            // この日を過ぎた見積は受注へ変換できない。
            $table->date('valid_until')->comment('有効期限');
            // 1:作成中 / 2:提示済 / 3:受注確定 / 4:失注。遷移可否はQuotationStatusへ集約する（design.html S4）。
            $table->unsignedTinyInteger('status')->comment('ステータス');
            // 金額は税抜・消費税・税込の3列で保存する（D1）。保存のたびに明細から計算し直し、
            // 参照時には再計算しない。浮動小数点を経由せずBCMathで計算した文字列を入れる（S3）。
            $table->decimal('subtotal_amount', 15, 2)->default(0)->comment('税抜合計金額');
            $table->decimal('tax_amount', 15, 2)->default(0)->comment('消費税額');
            $table->decimal('total_amount', 15, 2)->default(0)->comment('税込合計金額');
            // 「提示済」へ遷移した時点の当日日付。再提示した場合は最新の提示日で上書きする（D6）。
            $table->date('presented_date')->nullable()->comment('提示日');
            // 「提示済」へ遷移するたびに+1する。初回提示で1、未提示は0。006の見積書へ「第N版」として印字する。
            // versionとは役割が異なる（D7）。
            $table->unsignedInteger('revision_no')->default(0)->comment('提示版数');
            // 1:価格 / 2:納期 / 3:競合他社 / 4:仕様不一致 / 5:案件中止 / 9:その他。失注へ遷移する操作で必須。
            // 失注から提示済へ戻した場合はNULLへ戻す（D6）。
            $table->unsignedTinyInteger('lost_reason')->nullable()->comment('失注理由');
            $table->string('lost_note', 500)->nullable()->comment('失注理由の補足');
            // 楽観ロック専用。画面には出さない。業務上の版数はrevision_noが担う（D7）。
            $table->unsignedInteger('version')->default(1)->comment('バージョン番号（楽観ロック）');
            $table->timestamps();
            $table->softDeletes();

            // 見積番号は会社内で一意。削除済み（deleted_at）の行も含めて一意にし、番号の再利用を防ぐ
            // （削除された番号を再利用すると、発行済みの帳票が指すものが変わってしまう。design.html S2）。
            $table->unique(['company_id', 'quotation_no']);
            // 一覧の既定の並び（見積日の降順）と検索条件の絞り込みに使う。
            $table->index(['company_id', 'quotation_date']);
        });

        // 伝票はh_*履歴テーブルを持たない（000のS6の対象は001・002のマスタ系12テーブル）。
        // 見積の追跡は提示日・提示版数・失注理由の列が担う（D6）。
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
