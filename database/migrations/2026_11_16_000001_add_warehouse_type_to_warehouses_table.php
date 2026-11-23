<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 倉庫に区分（1:通常 / 2:不良品）を足す（004a design.html S6 / D10）。
 *
 * 不良品の倉庫は入庫の倉庫・004b の出荷倉庫に選べず、引当の対象にもならない。
 * 値は App\Enums\WarehouseType に集約する。h_warehouses にも足し、変更の履歴に残す。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->unsignedTinyInteger('warehouse_type')->default(1)->after('name')->comment('倉庫区分'); // 1:通常 2:不良品
        });

        Schema::table('h_warehouses', function (Blueprint $table) {
            $table->unsignedTinyInteger('warehouse_type')->nullable()->after('name')->comment('倉庫区分');
        });
    }

    public function down(): void
    {
        Schema::table('h_warehouses', function (Blueprint $table) {
            $table->dropColumn('warehouse_type');
        });

        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropColumn('warehouse_type');
        });
    }
};
