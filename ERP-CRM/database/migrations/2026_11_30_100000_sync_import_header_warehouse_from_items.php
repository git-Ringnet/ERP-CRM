<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sửa phiếu nhập đã duyệt đổi kho dòng hàng nhưng kho của phiếu (cột "Kho nhập" ở danh sách / bộ lọc)
 * không đổi theo. Đồng bộ lại: các dòng cùng 1 kho → kho đó; nhiều kho → để trống ("Nhiều kho").
 */
return new class extends Migration
{
    public function up(): void
    {
        $itemWarehouses = DB::table('import_items')
            ->whereNotNull('warehouse_id')
            ->select('import_id')
            ->selectRaw('COUNT(DISTINCT warehouse_id) AS n, MIN(warehouse_id) AS w')
            ->groupBy('import_id')
            ->get()
            ->keyBy('import_id');

        DB::table('imports')
            ->whereIn('id', $itemWarehouses->keys())
            ->orderBy('id')
            ->get(['id', 'warehouse_id'])
            ->each(function ($import) use ($itemWarehouses) {
                $row = $itemWarehouses[$import->id];
                $headerWarehouseId = (int) $row->n === 1 ? (int) $row->w : null;

                if ((int) $import->warehouse_id !== (int) $headerWarehouseId || ($import->warehouse_id === null) !== ($headerWarehouseId === null)) {
                    DB::table('imports')->where('id', $import->id)->update(['warehouse_id' => $headerWarehouseId]);
                }
            });
    }

    public function down(): void
    {
        // Không hoàn tác: kho của phiếu cũ là dữ liệu lệch
    }
};
