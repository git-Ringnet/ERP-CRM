<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ghi lại lúc dòng hàng được gộp vào đơn nháp và gộp từ nháp nào,
     * để danh sách nháp xếp dòng mới gộp lên đầu và phân biệt từng đợt.
     */
    public function up(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_order_items', 'draft_added_at')) {
                $table->timestamp('draft_added_at')->nullable()->after('license_file');
            }
            if (!Schema::hasColumn('purchase_order_items', 'merged_from_code')) {
                $table->string('merged_from_code')->nullable()->after('draft_added_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn(['draft_added_at', 'merged_from_code']);
        });
    }
};
