<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Các hãng / nhà phân phối PO Team xác nhận mua bằng VND (so tên không phân biệt hoa thường, dấu cách, gạch nối) */
    private const VND_SUPPLIERS = ['vietnet', 'vnet', 'other', 'others', 'tplink', 'bitdefender'];

    /**
     * Loại tiền mua hàng mặc định của nhà cung cấp: PO mới (tạo tay, Gom đơn) lấy theo loại tiền này.
     * Để trống là USD. Không đổi PO đã có.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('suppliers', 'po_currency')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->string('po_currency', 3)->nullable()->after('payment_terms')
                    ->comment('Loại tiền mặc định của PO mới: VND hoặc USD (trống = USD)');
            });
        }

        foreach (DB::table('suppliers')->whereNull('po_currency')->get(['id', 'name']) as $supplier) {
            $name = preg_replace('/[^a-z0-9]+/', '', strtolower((string) $supplier->name));
            if (in_array($name, self::VND_SUPPLIERS, true)) {
                DB::table('suppliers')->where('id', $supplier->id)->update(['po_currency' => 'VND']);
            }
        }
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('po_currency');
        });
    }
};
