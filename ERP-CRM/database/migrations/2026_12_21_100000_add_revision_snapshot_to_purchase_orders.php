<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bản chụp dòng PO + phần chưa đặt lúc Hold ở "Chờ duyệt", để khi yêu cầu được duyệt lại
     * biết Sales đã đổi gì và cập nhật thẳng vào PO.
     */
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_orders', 'revision_snapshot')) {
                $table->json('revision_snapshot')->nullable()->after('revision_sale_order_request_ids');
            }
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn('revision_snapshot');
        });
    }
};
