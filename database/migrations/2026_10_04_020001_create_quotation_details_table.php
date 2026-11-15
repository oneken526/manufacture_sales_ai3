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
        Schema::create('quotation_details', function (Blueprint $table) {
            $table->id()->comment('ID');
            // 明細はcompany_id列を持たない。会社による絞り込みは必ず親の見積を経由する
            // （BelongsToCompanyを適用できないため。design.html 横断注意）。
            $table->foreignId('quotation_id')->comment('見積ID')->constrained('quotations');
            // 表示順。行を識別するキーではない（識別はidで行う）。保存時に画面の並び順で1から振り直す。
            $table->unsignedInteger('line_no')->comment('明細行番号');
            // 1:商品 / 2:値引き / 3:備考（design.html S3「明細の区分」／D13）。
            $table->unsignedTinyInteger('detail_type')->comment('明細区分');
            // 値引き行・備考行は商品を持たないためNULL可。商品マスタに「値引き」という商品を
            // 登録しない方式のため（D13）。
            $table->foreignId('product_id')->nullable()->comment('商品ID')->constrained('products');
            // 明細の品名欄に印字する文字列。商品行は商品マスタの商品名を写し、値引き行・備考行は
            // 入力値を保存する。備考の本文が入るため商品マスタの商品名（100文字）より長くとる（D4 / D13）。
            $table->string('product_name', 200)->comment('品名');
            $table->string('unit', 20)->nullable()->comment('単位');
            $table->decimal('quantity', 15, 2)->comment('数量');
            // 見積作成時点のスナップショット。値引き行はマイナスの金額を入れる。
            $table->decimal('unit_price', 15, 2)->comment('単価');
            // 行値引き額。商品行のみ入力でき、「数量 × 単価」以下に制限する（行金額を負にしない）。
            // 値引き行・備考行は0固定（値引きに値引きを重ねさせない。design.html S3）。
            $table->decimal('discount_amount', 15, 2)->default(0)->comment('行値引き額');
            // 数量 × 単価 − 行値引き額（税抜）。得意先の端数処理方式で小数2桁へ丸めた値を保存する。
            // 保存された明細金額の合計がヘッダの税抜合計と常に一致するようにするため（S3）。
            $table->decimal('amount', 15, 2)->comment('金額');
            // 商品マスタの税区分と、保存時点の税率を焼き付ける。税率改定後に過去伝票を再計算しても
            // 保存済みの消費税額と同じ値が再現されるようにするため（D4）。
            // 備考行は金額計算の対象外のためどちらもNULL。
            $table->unsignedTinyInteger('tax_category')->nullable()->comment('税区分');
            // 0.1000 = 10%。税率の数値はコードへ埋め込まずconfig/tax.phpから写す。
            $table->decimal('tax_rate', 5, 4)->nullable()->comment('適用税率');
            $table->timestamps();

            // 行番号は見積内で一意。
            $table->unique(['quotation_id', 'line_no']);
        });

        // 明細テーブルはh_*履歴の対象外（000のS6）。ただし編集時は全削除して作り直さず差分更新する
        // （order_detailsのIDが004の出荷・引当から参照されるため、見積側も同じ実装に揃える。S6）。
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotation_details');
    }
};
