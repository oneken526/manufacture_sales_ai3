<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ロット（004a design.html S5 / D3）。
 *
 * ロットができるのは入庫と、棚卸で帳簿に無いロットを数えたときだけ。在庫の行・伝票の明細から
 * 参照され続けるため削除しない（deleted_at を持たない）。ロット番号・商品は変えられず、
 * 賞味期限・製造日だけをロット詳細から訂正できる（h_lots に残す）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lots', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            $table->foreignId('product_id')->comment('商品ID')->constrained('products');
            // メーカーの番号。空で入庫したときは {入庫日YYYYMMDD}-{連番3桁} を自動で振る（S5）。
            $table->string('lot_no', 50)->comment('ロット番号');
            $table->date('expiry_date')->nullable()->comment('賞味期限');
            $table->date('manufactured_date')->nullable()->comment('製造日');
            // 期限の無い商品で古い順を決めるのに使う（入庫の伝票の日付）。
            $table->date('first_received_date')->comment('最初の入庫日');
            $table->timestamps();

            // 同じ商品に同じロット番号は1つ。同じ番号の再入荷は同じロットに数を足す（D3）。
            // 自動の番号が同時に重なったときも、この制約で弾いて入庫の登録全体をやり直す。
            $table->unique(['product_id', 'lot_no']);
            // ロット一覧の既定の並び（賞味期限の昇順）に使う。
            $table->index(['company_id', 'expiry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lots');
    }
};
