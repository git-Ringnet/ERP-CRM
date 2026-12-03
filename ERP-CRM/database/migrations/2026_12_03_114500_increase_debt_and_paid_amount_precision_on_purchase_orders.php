<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->decimal('paid_amount', 20, 2)->default(0)->change();
            $table->decimal('debt_amount', 20, 2)->default(0)->change();
        });

        Schema::table('supplier_payment_histories', function (Blueprint $table) {
            $table->decimal('amount', 20, 2)->change();
            $table->decimal('amount_foreign', 20, 2)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->decimal('paid_amount', 15, 2)->default(0)->change();
            $table->decimal('debt_amount', 15, 2)->default(0)->change();
        });

        Schema::table('supplier_payment_histories', function (Blueprint $table) {
            $table->decimal('amount', 15, 2)->change();
            $table->decimal('amount_foreign', 15, 2)->nullable()->change();
        });
    }
};
