<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kho đầu phiếu xuất lấy theo kho các dòng hàng: phiếu nhiều kho để trống (giống phiếu nhập).
 * Xóa kho không còn xóa dây chuyền phiếu xuất (CASCADE → SET NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exports', function (Blueprint $table) {
            $table->dropForeign(['warehouse_id']);
        });

        Schema::table('exports', function (Blueprint $table) {
            $table->unsignedBigInteger('warehouse_id')->nullable()->change();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('exports', function (Blueprint $table) {
            $table->dropForeign(['warehouse_id']);
        });

        Schema::table('exports', function (Blueprint $table) {
            $table->unsignedBigInteger('warehouse_id')->nullable(false)->change();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->cascadeOnDelete();
        });
    }
};
