<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 受注に既定の出荷倉庫・引当状況・出荷状況を足す（004b design.html S2・S3・S15）。
 *
 * 引当状況・出荷状況は明細の数から決め直す値（App\Services\Fulfillment\OrderProgress）で、画面から入れない。
 * 一覧で検索・並べ替えるために列で持つ。既存の受注は引当・出荷が0のため、既定値（1 未引当・1 未出荷）のまま正しい。
 *
 * ステータスの値は振り直さない（1 作成中・2 受注確定・5 完了・6 キャンセル。3・4 は欠番。D14）。
 * 既存のマイグレーションは触らず、列の説明だけをここで直す。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // 受注の入力で、得意先の既定の出荷倉庫が初期値として入る。区分1の行の出荷倉庫の初期値になる（S3）。
            $table->foreignId('warehouse_id')->nullable()->after('delivery_address_id')->comment('出荷倉庫ID（既定）')->constrained('warehouses');
            $table->unsignedTinyInteger('allocation_status')->default(1)->after('status')->comment('引当状況'); // 1:未引当 2:一部引当 3:引当済
            $table->unsignedTinyInteger('shipment_status')->default(1)->after('allocation_status')->comment('出荷状況'); // 1:未出荷 2:一部出荷 3:出荷済

            $table->index(['company_id', 'allocation_status']);
            $table->index(['company_id', 'shipment_status']);
        });

        // 列の説明は MariaDB/MySQL だけが持つ（SQLite の Feature テストでは表を作り直さない）。
        if (DB::connection()->getDriverName() !== 'sqlite') {
            Schema::table('orders', function (Blueprint $table) {
                $table->unsignedTinyInteger('status')->comment('ステータス（1:作成中 / 2:受注確定 / 5:完了 / 6:キャンセル。3・4 欠番）')->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            Schema::table('orders', function (Blueprint $table) {
                $table->unsignedTinyInteger('status')->comment('ステータス')->change();
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'allocation_status']);
            $table->dropIndex(['company_id', 'shipment_status']);
            $table->dropColumn(['allocation_status', 'shipment_status']);
            $table->dropConstrainedForeignId('warehouse_id');
        });
    }
};
