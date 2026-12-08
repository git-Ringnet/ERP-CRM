<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lưu Tên tiếng Anh SI / POS-ID theo từng đơn bán.
 * Trước đây chỉ lưu trên Khách hàng => khách là nhà phân phối (mỗi đơn 1 SI khác nhau)
 * thì đơn tạo sau ghi đè SI của đơn trước, Yêu cầu đặt hàng lấy sai SI.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (!Schema::hasColumn('sales', 'si_name_en')) {
                $table->string('si_name_en')->nullable()->after('customer_name');
            }
            if (!Schema::hasColumn('sales', 'si_pos_id')) {
                $table->string('si_pos_id', 100)->nullable()->after('si_name_en');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['si_name_en', 'si_pos_id']);
        });
    }
};
