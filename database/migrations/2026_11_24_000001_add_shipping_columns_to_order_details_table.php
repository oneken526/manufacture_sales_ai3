<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 受注明細に出荷倉庫・引当数・打切数を足す（004b design.html S2・S3・S15）。
 *
 * 受注残 ＝ quantity − shipped_quantity − closed_quantity、未引当数 ＝ 受注残 − allocated_quantity。
 * 引当数・打切数は 004b の引当・出荷のサービスだけが更新する（OrderDetail の $fillable に入れない）。
 * 区分2・3（値引き・備考）の行は、出荷倉庫は常に空、数はすべて0のまま（003 D13）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_details', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('product_id')->comment('出荷倉庫ID')->constrained('warehouses');
            // 引き当てたが、まだ出荷していない数（出荷指示中の分を含む）。引当の行（inventory_allocations.quantity）の合計と同じ。
            $table->decimal('allocated_quantity', 15, 2)->default(0)->after('quantity')->comment('引当数');
            // もう出荷しないと決めた数（打ち切り）。取り消しは作らない。
            $table->decimal('closed_quantity', 15, 2)->default(0)->after('shipped_quantity')->comment('打切数');
        });
    }

    public function down(): void
    {
        Schema::table('order_details', function (Blueprint $table) {
            $table->dropColumn(['allocated_quantity', 'closed_quantity']);
            $table->dropConstrainedForeignId('warehouse_id');
        });
    }
};
