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
        Schema::create('h_customer_delivery_addresses', function (Blueprint $table) {
            $table->id()->comment('履歴ID');
            // テーブル名・列名が長く、Laravelが自動生成する制約名（64文字上限）を超えるため、
            // 制約名を明示的に短く指定する。
            $table->unsignedBigInteger('customer_delivery_address_id')->comment('納品先ID');
            $table->unsignedTinyInteger('action')->comment('変更種別'); // 1:created 2:updated 3:deleted
            $table->foreignId('changed_by')->comment('変更者')->constrained('users');
            $table->dateTime('changed_at')->comment('変更日時');

            $table->foreign('customer_delivery_address_id', 'h_cda_address_id_foreign')
                ->references('id')->on('customer_delivery_addresses');
            // スナップショット列。型・桁は本体と厳密に一致させる。
            $table->unsignedBigInteger('customer_id')->nullable()->comment('得意先ID');
            $table->string('name', 100)->nullable()->comment('納品先名');
            $table->string('address', 255)->nullable()->comment('納品先住所');
            $table->boolean('is_default')->nullable()->comment('既定納品先フラグ');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('h_customer_delivery_addresses');
    }
};
