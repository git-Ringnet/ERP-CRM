<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('customers', 'delivery_address')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('delivery_address', 500)->nullable()->after('address');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'delivery_address')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('delivery_address');
            });
        }
    }
};
