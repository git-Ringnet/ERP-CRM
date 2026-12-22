<?php

namespace App\Console\Commands;

use App\Models\Export;
use App\Models\Import;
use App\Models\ProductItem;
use App\Models\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Chuẩn bị xóa kho không dùng (VD WH0001, WH0002): chuyển kho đầu phiếu nhập / xuất đang ghi các kho này
 * sang kho của các dòng hàng (1 kho → kho đó; nhiều kho → để trống "Nhiều kho").
 * Thêm --delete để xóa luôn kho (cùng điều kiện như nút Xóa trên màn hình Quản lý kho).
 */
class RetireWarehouses extends Command
{
    protected $signature = 'warehouses:retire {codes* : Mã kho, VD WH0001 WH0002} {--apply : Ghi thay đổi (mặc định chỉ xem trước)} {--delete : Cùng --apply: xóa kho sau khi chuyển xong}';

    protected $description = 'Chuyển kho đầu phiếu nhập/xuất khỏi các kho sắp xóa, theo kho của dòng hàng';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $delete = (bool) $this->option('delete');
        if ($delete && !$apply) {
            $this->error('--delete cần dùng cùng --apply.');
            return self::FAILURE;
        }
        $warehouses = Warehouse::whereIn('code', $this->argument('codes'))->get();

        $missing = array_diff($this->argument('codes'), $warehouses->pluck('code')->all());
        if ($missing) {
            $this->error('Không tìm thấy kho: ' . implode(', ', $missing));
            return self::FAILURE;
        }

        $this->info($apply ? 'CHẾ ĐỘ GHI THAY ĐỔI' : 'XEM TRƯỚC (thêm --apply để ghi)');
        $blocked = false;

        foreach ($warehouses as $warehouse) {
            $this->newLine();
            $this->line("== {$warehouse->code} - {$warehouse->name} (id {$warehouse->id})");

            // Dòng hàng / thiết bị / chứng từ thật sự nằm ở kho này: không tự xử lý, cần người kiểm tra
            $itemRefs = array_filter([
                'thiết bị/lô còn trong kho (kể cả hỏng / thanh lý)' => ProductItem::where('warehouse_id', $warehouse->id)->whereIn('status', Warehouse::PHYSICAL_ITEM_STATUSES)->count(),
                'tồn kho > 0' => DB::table('inventories')->where('warehouse_id', $warehouse->id)->where('stock', '>', 0)->count(),
                'dòng phiếu nhập' => DB::table('import_items')->where('warehouse_id', $warehouse->id)->count(),
                'dòng phiếu xuất' => DB::table('export_items')->where('warehouse_id', $warehouse->id)->count(),
                'phiếu chuyển kho' => DB::table('transfers')->where('from_warehouse_id', $warehouse->id)->orWhere('to_warehouse_id', $warehouse->id)->count(),
                'phân bổ chi phí vận chuyển' => DB::table('shipping_allocations')->where('warehouse_id', $warehouse->id)->count(),
            ]);
            foreach ($itemRefs as $label => $count) {
                $this->warn("  ! {$count} {$label} → cần kiểm tra trước khi xóa kho");
                $blocked = true;
            }

            $this->retarget(Export::class, 'phiếu xuất', $warehouse, $apply, $blocked);
            $this->retarget(Import::class, 'phiếu nhập', $warehouse, $apply, $blocked);
        }

        $this->newLine();
        if ($blocked) {
            $this->warn('Còn dữ liệu cần kiểm tra (dấu !) — chưa xóa kho.');
            return $delete ? self::FAILURE : self::SUCCESS;
        }

        if (!$delete) {
            $this->info($apply
                ? 'Xong. Chạy lại với --apply --delete hoặc xóa kho trên màn hình Quản lý kho.'
                : 'Không có vướng mắc. Chạy lại với --apply để ghi thay đổi (thêm --delete để xóa luôn kho).');
            return self::SUCCESS;
        }

        foreach ($warehouses as $warehouse) {
            // Kiểm tra lại đúng như nút Xóa trên màn hình (tồn kho + chứng từ bị xóa dây chuyền)
            $warehouse->refresh();
            if ($warehouse->hasInventory() || $warehouse->cascadingDocumentCounts()) {
                $this->error("Không xóa {$warehouse->code}: vẫn còn tồn kho hoặc chứng từ gắn với kho.");
                return self::FAILURE;
            }
            $warehouse->delete();
            $this->info("Đã xóa kho {$warehouse->code} - {$warehouse->name}.");
        }

        return self::SUCCESS;
    }

    /**
     * @param class-string<Export|Import> $model
     */
    private function retarget(string $model, string $label, Warehouse $warehouse, bool $apply, bool &$blocked): void
    {
        $docs = $model::with('items:id,' . ($model === Export::class ? 'export_id' : 'import_id') . ',warehouse_id')
            ->where('warehouse_id', $warehouse->id)
            ->get(['id', 'code', 'warehouse_id', 'status']);

        foreach ($docs as $doc) {
            $itemWarehouseIds = $doc->items->pluck('warehouse_id');
            if ($itemWarehouseIds->contains(fn ($id) => empty($id))) {
                // Dòng chưa có kho đang dựa vào kho phiếu khi duyệt → không đổi được tự động
                $this->warn("  ! {$label} {$doc->code} ({$doc->status}) có dòng chưa có kho → cần chọn kho cho dòng");
                $blocked = true;
                continue;
            }

            $distinct = $itemWarehouseIds->map(fn ($id) => (int) $id)->unique()->values();
            $newWarehouseId = $distinct->count() === 1 ? $distinct->first() : null;
            $newLabel = $newWarehouseId ? Warehouse::whereKey($newWarehouseId)->value('code') : 'Nhiều kho (để trống)';
            $this->line("  {$label} {$doc->code} ({$doc->status}): {$warehouse->code} → {$newLabel}");

            if ($apply) {
                // Ghi thẳng, không qua model event: chỉ sửa nhãn kho đầu phiếu, không đụng tồn kho / bút toán
                DB::table($doc->getTable())->where('id', $doc->id)->update(['warehouse_id' => $newWarehouseId, 'updated_at' => now()]);
            }
        }

        if ($docs->isEmpty()) {
            $this->line("  Không có {$label} ghi kho này ở đầu phiếu.");
        }
    }
}
