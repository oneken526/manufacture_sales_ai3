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
        Schema::create('order_details', function (Blueprint $table) {
            $table->id()->comment('ID');
            // 明細はcompany_id列を持たない。会社による絞り込みは必ず親の受注を経由する（横断注意）。
            $table->foreignId('order_id')->comment('受注ID')->constrained('orders');
            // 表示順。行を識別するキーではない。004の出荷・在庫引当が行を特定するときはidを使う。
            $table->unsignedInteger('line_no')->comment('明細行番号');
            // 1:商品 / 2:値引き / 3:備考（design.html S3「明細の区分」／D13）。
            // 値引き行・備考行は在庫引当・出荷の対象外。004はこの区分で対象外を判定する。
            $table->unsignedTinyInteger('detail_type')->comment('明細区分');
            // 値引き行・備考行は商品を持たないためNULL可（D13）。
            $table->foreignId('product_id')->nullable()->comment('商品ID')->constrained('products');
            // 明細の品名欄に印字する文字列。商品行は商品マスタの商品名を写し、値引き行・備考行は
            // 入力値を保存する（D4 / D13）。
            $table->string('product_name', 200)->comment('品名');
            $table->string('unit', 20)->nullable()->comment('単位');
            $table->decimal('quantity', 15, 2)->comment('受注数量');
            // 004の出荷・005の請求が積み上げる累計。003では常に0だが、列の表示と整合チェックは
            // 003で実装しておく（design.html 横断注意）。値引き行・備考行は出荷対象外のため常に0のまま。
            $table->decimal('shipped_quantity', 15, 2)->default(0)->comment('出荷済数量');
            $table->decimal('invoiced_quantity', 15, 2)->default(0)->comment('請求済数量');
            // 受注時点のスナップショット。値引き行はマイナスの金額を入れる。
            $table->decimal('unit_price', 15, 2)->comment('単価');
            $table->decimal('discount_amount', 15, 2)->default(0)->comment('行値引き額');
            // 数量 × 単価 − 行値引き額（税抜）。得意先の端数処理方式で小数2桁へ丸めた値を保存する。
            $table->decimal('amount', 15, 2)->comment('金額');
            // 税区分と保存時点の税率を焼き付ける（D4）。備考行は金額計算の対象外のためどちらもNULL。
            $table->unsignedTinyInteger('tax_category')->nullable()->comment('税区分');
            $table->decimal('tax_rate', 5, 4)->nullable()->comment('適用税率');
            $table->timestamps();

            $table->unique(['order_id', 'line_no']);
        });

        // 編集時は明細を全削除して作り直さない。このテーブルのIDが004のshipment_details・
        // inventory_allocationsから参照されるため、IDが変わると出荷・引当との紐付けが失われる（S6）。
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_details');
    }
};
