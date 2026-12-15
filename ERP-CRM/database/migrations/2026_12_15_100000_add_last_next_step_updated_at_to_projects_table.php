<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SAL-PRJ-034: thời gian của dòng Next step History mới nhất nhận từ file FTN. Tách riêng với
     * last_sales_updated_at để file FTN chỉ tắt cảnh báo 30 ngày, không tắt nhắc Forecast cuối tháng.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('projects', 'last_next_step_updated_at')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->timestamp('last_next_step_updated_at')->nullable()->after('last_sales_updated_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('projects', 'last_next_step_updated_at')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->dropColumn('last_next_step_updated_at');
            });
        }
    }
};
