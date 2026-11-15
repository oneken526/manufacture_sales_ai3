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
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id()->comment('ID');
            $table->foreignId('company_id')->comment('会社ID')->constrained('companies');
            // 拠点に属さない倉庫（外部倉庫等）を許容するためNULL可。
            $table->foreignId('office_id')->nullable()->comment('拠点ID')->constrained('offices');
            $table->string('code', 20)->comment('倉庫コード');
            $table->string('name', 100)->comment('倉庫名');
            $table->boolean('is_active')->default(true)->comment('有効/無効フラグ');
            $table->timestamps();
            $table->softDeletes();

            // コードは会社内で一意。削除済み（deleted_at）の行も含めて一意にし、コードの再利用を防ぐ。
            $table->unique(['company_id', 'code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
