<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('export_items', function (Blueprint $table) {
            // Số lượng kho khai là hàng không S/N (mã có cả hàng có S/N lẫn không S/N). null: chưa khai
            $table->unsignedInteger('no_serial_qty')->nullable()->after('serial_number');
        });
    }

    public function down(): void
    {
        Schema::table('export_items', function (Blueprint $table) {
            $table->dropColumn('no_serial_qty');
        });
    }
};
