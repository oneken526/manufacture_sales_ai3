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
        Schema::create('customer_delivery_addresses', function (Blueprint $table) {
            $table->id()->comment('ID');
            // company_id列は持たない。会社への紐づけは得意先経由で辿る
            // （スコープは親の得意先を経由することで担保する。spec S2）。
            $table->foreignId('customer_id')->comment('得意先ID')->constrained('customers');
            $table->string('name', 100)->comment('納品先名');
            $table->string('address', 255)->comment('納品先住所');
            // 同一得意先内で常に1件だけtrueになるよう業務ロジックで担保する（DB制約では担保しない）。
            $table->boolean('is_default')->default(false)->comment('既定納品先フラグ');
            $table->timestamps();
            $table->softDeletes();
            // is_active列は持たない。無効化は削除（deleted_at）で表現する（spec S4 / issues D6）。
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_delivery_addresses');
    }
};
