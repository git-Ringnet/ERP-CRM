<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tỷ giá cấu hình theo tuần / khoảng thời gian, và tỷ giá chuẩn chụp lại trên từng dòng P&L
     * để sửa cấu hình về sau không ảnh hưởng đơn đã tạo.
     */
    public function up(): void
    {
        if (!Schema::hasTable('exchange_rate_periods')) {
            Schema::create('exchange_rate_periods', function (Blueprint $table) {
                $table->id();
                $table->foreignId('currency_id')->constrained('currencies')->onDelete('cascade');
                $table->decimal('rate', 18, 6);
                $table->date('start_date');
                $table->date('end_date');
                $table->string('note')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['currency_id', 'start_date', 'end_date'], 'erp_currency_period_index');
            });
        }

        Schema::table('sale_items', function (Blueprint $table) {
            if (!Schema::hasColumn('sale_items', 'config_exchange_rate')) {
                $table->decimal('config_exchange_rate', 15, 2)->nullable()->after('exchange_rate')
                    ->comment('Tỷ giá chuẩn của dòng lúc tạo đơn, để cảnh báo khi Sales điền khác');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('config_exchange_rate');
        });
        Schema::dropIfExists('exchange_rate_periods');
    }
};
