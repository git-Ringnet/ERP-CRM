<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_order_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('sale_order_requests', 'representative_user_id')) {
                $table->foreignId('representative_user_id')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('sale_order_requests', 'representative_name')) {
                $table->string('representative_name')->nullable()->after('representative_user_id');
            }
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_orders', 'quote_id')) {
                $table->string('quote_id')->nullable()->after('cpq_number');
            }
            if (!Schema::hasColumn('purchase_orders', 'tradeup_id')) {
                $table->string('tradeup_id')->nullable()->after('quote_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sale_order_requests', function (Blueprint $table) {
            if (Schema::hasColumn('sale_order_requests', 'representative_user_id')) {
                $table->dropForeign(['representative_user_id']);
                $table->dropColumn('representative_user_id');
            }
            if (Schema::hasColumn('sale_order_requests', 'representative_name')) {
                $table->dropColumn('representative_name');
            }
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            foreach (['quote_id', 'tradeup_id'] as $col) {
                if (Schema::hasColumn('purchase_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
