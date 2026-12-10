<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Quyết toán sự kiện: chọn "Trừ vào Margin Sales" thì ghi tên sale để Kế toán lưu ý.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('marketing_events', 'variance_sales_name')) {
            Schema::table('marketing_events', function (Blueprint $table) {
                $table->string('variance_sales_name')->nullable()->after('variance_funding_source');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('marketing_events', 'variance_sales_name')) {
            Schema::table('marketing_events', function (Blueprint $table) {
                $table->dropColumn('variance_sales_name');
            });
        }
    }
};
