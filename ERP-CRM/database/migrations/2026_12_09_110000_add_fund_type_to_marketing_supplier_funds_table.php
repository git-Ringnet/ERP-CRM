<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Thêm loại quỹ (brand = Quỹ Hãng, union = Quỹ Công đoàn).
     * Quỹ Công đoàn không thuộc hãng nào nên supplier_id được phép null.
     */
    public function up(): void
    {
        Schema::table('marketing_supplier_funds', function (Blueprint $table) {
            $table->string('fund_type', 20)->default('brand')->after('id');
            $table->unsignedBigInteger('supplier_id')->nullable()->change();
        });

        Schema::table('marketing_supplier_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('supplier_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('marketing_supplier_funds', function (Blueprint $table) {
            $table->dropColumn('fund_type');
        });
        // Không trả supplier_id về NOT NULL vì có thể đã có dữ liệu Quỹ Công đoàn (supplier_id = null).
    }
};
