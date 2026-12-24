<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Biên bản giao hàng đã chỉnh sửa của từng phiếu xuất: lần in sau mở lại đúng bản đã lưu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exports', function (Blueprint $table) {
            $table->longText('delivery_note_html')->nullable()->after('note');
            $table->timestamp('delivery_note_saved_at')->nullable()->after('delivery_note_html');
            $table->foreignId('delivery_note_saved_by')->nullable()->after('delivery_note_saved_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('exports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivery_note_saved_by');
            $table->dropColumn(['delivery_note_html', 'delivery_note_saved_at']);
        });
    }
};
