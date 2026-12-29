<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\ExportItem;
use App\Models\ProductItem;
use App\Models\Warehouse;
use App\Services\ActivityLogService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Phiếu xuất đang chờ tạo trước khi bỏ tự gán S/N: gỡ S/N hệ thống đã tự gán để kho quét lại máy giao thật.
 * Giữ dòng có S/N khớp đúng toàn bộ máy từ PO đặt cho đơn. Bỏ qua Kho license, phiếu không theo đơn bán (kho tự chọn S/N lúc tạo) và phiếu có lịch sử kho sửa S/N.
 */
class ClearAutoAssignedExportSerials extends Command
{
    protected $signature = 'exports:clear-auto-serials
        {--apply : Gỡ thật (mặc định chỉ xem trước)}
        {--keep=* : Mã phiếu xuất cần giữ nguyên S/N}';

    protected $description = 'Gỡ S/N hệ thống tự gán ở phiếu xuất đang chờ (trừ license)';

    public function handle(ActivityLogService $activityLog): int
    {
        $lines = ExportItem::with(['export', 'product'])
            ->whereNotNull('serial_number')
            ->whereNotIn('serial_number', ['', '[]'])
            ->whereHas('export', fn ($q) => $q->where('reference_type', 'sale')->whereNotIn('status', ['completed', 'cancelled']))
            ->get();

        $licenseIds = Warehouse::licenseIds()->map(fn ($id) => (int) $id)->all();
        $editedExportIds = ActivityLog::whereIn('subject_id', $lines->pluck('export_id')->unique())
            ->where('subject_type', \App\Models\Export::class)
            ->where('properties', 'like', '%serial_changes%')
            ->pluck('subject_id')->map(fn ($id) => (int) $id)->all();

        $rows = [];
        $clear = collect();
        foreach ($lines as $line) {
            if (in_array((int) ($line->warehouse_id ?: $line->export->warehouse_id), $licenseIds, true)) {
                continue;
            }
            $keep = in_array((int) $line->export_id, $editedExportIds, true) ? 'Giữ: kho đã sửa S/N'
                : (in_array($line->export->code, (array) $this->option('keep'), true) ? 'Giữ: theo --keep'
                : ($this->matchesOrderedItems($line) ? 'Giữ: đúng PO của đơn' : null));
            $skus = ProductItem::whereIn('id', $line->selectedItemIds())->hasSerial()->pluck('sku');
            $rows[] = [$line->export->code, $line->export->date?->format('d/m/Y'), $line->product?->code, $line->quantity,
                $skus->implode(', ') ?: '(hàng không S/N)', $keep ?? 'Gỡ'];
            if (!$keep) {
                $clear->push([$line, $skus->all()]);
            }
        }

        $this->table(['Phiếu', 'Ngày', 'Mã hàng', 'SL', 'S/N đang gán', 'Xử lý'], $rows);

        if (!$this->option('apply')) {
            $this->info("Xem trước: sẽ gỡ {$clear->count()} dòng. Thêm --apply để gỡ thật.");

            return self::SUCCESS;
        }

        DB::transaction(function () use ($clear, $activityLog) {
            foreach ($clear->groupBy(fn ($c) => $c[0]->export_id) as $group) {
                $export = $group[0][0]->export;
                $changes = $group->map(fn ($c) => [
                    'product_code' => $c[0]->product?->code, 'removed' => $c[1], 'added' => [], 'old_ids' => $c[0]->selectedItemIds(),
                ])->values()->all();
                foreach ($group as [$line]) {
                    $line->update(['serial_number' => null]);
                }
                $activityLog->log('updated', $export, ['auto_serials_cleared' => $changes],
                    "Gỡ S/N hệ thống tự gán ở phiếu xuất {$export->code}, chờ kho quét lại");
            }
        });
        $this->info("Đã gỡ {$clear->count()} dòng.");

        return self::SUCCESS;
    }

    /** S/N đang gán là toàn bộ máy còn trong kho từ PO đặt cho đơn, đủ số lượng: không thể nhầm sang máy khác. */
    private function matchesOrderedItems(ExportItem $line): bool
    {
        $selected = $line->selectedItemIds();
        $ordered = ProductItem::where('product_id', $line->product_id)
            ->where('status', ProductItem::STATUS_IN_STOCK)
            ->orderedForSale((int) $line->export->reference_id)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        return count($selected) === (int) $line->quantity
            && count($ordered) === count($selected)
            && empty(array_diff($selected, $ordered));
    }
}
