<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ghi nhận PO bị hệ thống tự Hold do đơn bán liên kết đang chờ BOD duyệt hủy,
 * để khi BOD từ chối hủy thì chỉ tự gỡ Hold đúng các PO do hệ thống Hold (không đụng Hold thủ công).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('purchase_orders', 'hold_sale_cancel_request_id')) {
            Schema::table('purchase_orders', function (Blueprint $table) {
                $table->unsignedBigInteger('hold_sale_cancel_request_id')->nullable()->after('hold_reason');
                $table->index('hold_sale_cancel_request_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('purchase_orders', 'hold_sale_cancel_request_id')) {
            Schema::table('purchase_orders', function (Blueprint $table) {
                $table->dropIndex(['hold_sale_cancel_request_id']);
                $table->dropColumn('hold_sale_cancel_request_id');
            });
        }
    }
};
