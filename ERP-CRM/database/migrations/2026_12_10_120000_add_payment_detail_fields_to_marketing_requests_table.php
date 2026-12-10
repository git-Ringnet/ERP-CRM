<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ticket Payment: loại yêu cầu, hạn thanh toán, tiền tệ và danh sách nhiều nhà cung cấp / khoản chi.
     */
    public function up(): void
    {
        Schema::table('marketing_requests', function (Blueprint $table) {
            $table->string('payment_request_type', 30)->nullable()->after('amount_in_words');
            $table->date('payment_due_date')->nullable()->after('payment_request_type');
            $table->string('payment_currency', 10)->nullable()->after('payment_due_date');
            $table->decimal('payment_exchange_rate', 15, 2)->nullable()->after('payment_currency');
            $table->json('payment_lines')->nullable()->after('payment_exchange_rate');
        });
    }

    public function down(): void
    {
        Schema::table('marketing_requests', function (Blueprint $table) {
            $table->dropColumn(['payment_request_type', 'payment_due_date', 'payment_currency', 'payment_exchange_rate', 'payment_lines']);
        });
    }
};
