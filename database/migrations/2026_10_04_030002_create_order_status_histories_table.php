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
        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('order_id')->comment('受注ID')->constrained('orders');
            // 新規作成時（作成中への初期設定）はNULL。1行目を変更前なしで記録する（design.html S4）。
            $table->unsignedTinyInteger('from_status')->nullable()->comment('変更前ステータス');
            $table->unsignedTinyInteger('to_status')->comment('変更後ステータス');
            $table->foreignId('changed_by')->comment('変更者')->constrained('users');
            $table->dateTime('changed_at')->comment('変更日時');
            // 監査証跡のため追記のみとし、更新・削除をしない。作成・更新日時を別に持つ意味がないため
            // timestamps()は持たず、changed_atだけを持つ（design.html S4 / coding_plan フェーズ3）。

            // 受注詳細で変更日時の降順に並べる。
            $table->index(['order_id', 'changed_at']);
        });

        // 与信超過を「誰がいつ通したか」はこの履歴から分かるため、orders側に持たない（D8）。
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
    }
};
