<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nội dung mẫu PO đã chỉnh trên giao diện, theo từng loại mẫu:
     * {"fortinet": {"texts": {...}, "notes": [...]}, "sale_contract": {...}}. Chỉ lưu phần khác mẫu gốc.
     */
    public function up(): void
    {
        Schema::table('supplier_po_configs', function (Blueprint $table) {
            $table->longText('template_texts')->nullable()->after('port_discharge');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_po_configs', function (Blueprint $table) {
            $table->dropColumn('template_texts');
        });
    }
};
