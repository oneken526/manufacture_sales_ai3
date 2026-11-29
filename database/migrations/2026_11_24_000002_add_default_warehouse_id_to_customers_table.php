<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 得意先に既定の出荷倉庫を足す（004b design.html S3・S12・S15）。h_customers にも足し、変更の履歴に残す。
 *
 * マスタどうしの参照のため、倉庫の削除の拒否には数えない。倉庫を削除したら空にする
 * （倉庫は論理削除のため、FK の nullOnDelete に加えて倉庫の削除の処理で空にする）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('default_warehouse_id')->nullable()->after('rounding_method')->comment('既定の出荷倉庫ID')->constrained('warehouses')->nullOnDelete();
        });

        Schema::table('h_customers', function (Blueprint $table) {
            $table->unsignedBigInteger('default_warehouse_id')->nullable()->after('rounding_method')->comment('既定の出荷倉庫ID');
        });
    }

    public function down(): void
    {
        Schema::table('h_customers', function (Blueprint $table) {
            $table->dropColumn('default_warehouse_id');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_warehouse_id');
        });
    }
};
