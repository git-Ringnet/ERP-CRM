<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Sale;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Khôi phục Tên tiếng Anh SI / POS-ID cho từng đơn bán cũ (trước khi có cột sales.si_name_en / si_pos_id).
 *
 * Trước đây SI chỉ lưu trên Khách hàng => đơn tạo sau ghi đè SI của đơn trước.
 * Lệnh này dựng lại SI của từng đơn từ lịch sử thay đổi Khách hàng (activity_logs):
 *  1. Thay đổi SI của khách hàng xảy ra cùng lúc (±3s) với lần tạo/sửa đơn => SI sale đã nhập cho đơn đó.
 *  2. Không có => SI của khách hàng tại thời điểm tạo đơn (form tự điền, sale không sửa).
 */
class BackfillSaleSiInfo extends Command
{
    protected $signature = 'sales:backfill-si
                            {--sale= : Chỉ xử lý 1 đơn (mã hoặc ID)}
                            {--overwrite : Ghi đè cả đơn đã có SI}
                            {--dry-run : Chỉ hiển thị, không lưu}';

    protected $description = 'Khôi phục Tên tiếng Anh SI / POS-ID cho từng đơn bán từ lịch sử thay đổi Khách hàng.';

    public function handle(): int
    {
        $query = Sale::query()->whereNotNull('customer_id')->orderBy('id');
        if ($s = $this->option('sale')) {
            $query->where(fn ($q) => $q->where('code', $s)->orWhere('id', $s));
        }
        if (!$this->option('overwrite')) {
            $query->where(fn ($q) => $q->whereNull('si_name_en')->orWhereNull('si_pos_id'));
        }

        $dry = (bool) $this->option('dry-run');
        $rows = [];
        $updated = 0;
        $logCache = [];

        $query->chunkById(200, function ($sales) use (&$rows, &$updated, &$logCache, $dry) {
            foreach ($sales as $sale) {
                $customerId = $sale->customer_id;
                $logCache[$customerId] ??= $this->customerSiLogs($customerId);
                $logs = $logCache[$customerId];

                // Các thời điểm đơn được tạo / sửa
                $saleTimes = ActivityLog::where('subject_type', Sale::class)
                    ->where('subject_id', $sale->id)
                    ->whereIn('action', ['created', 'updated'])
                    ->pluck('created_at')
                    ->push($sale->created_at)
                    ->filter()
                    ->map(fn ($t) => Carbon::parse($t));

                $match = $logs->filter(fn ($l) => $saleTimes->contains(fn ($t) => abs($t->diffInSeconds($l['at'], false)) <= 3))->last();
                $source = 'nhập trên đơn';
                if (!$match) {
                    $match = $logs->filter(fn ($l) => $l['at']->lte($sale->created_at->copy()->addSeconds(3)))->last();
                    $source = 'KH lúc tạo đơn';
                }

                if ($match) {
                    $nameEn = $match['name_en'];
                    $posId = $match['pos_id'];
                } elseif ($logs->isEmpty()) {
                    // Khách hàng chưa từng đổi SI => giá trị hiện tại là đúng
                    $c = Customer::find($customerId);
                    $nameEn = $c?->name_en;
                    $posId = $c?->pos_id;
                    $source = 'KH (chưa đổi)';
                } else {
                    // Đơn tạo trước lần đổi SI đầu tiên => giá trị cũ của lần đổi đầu tiên
                    $first = $logs->first();
                    $nameEn = $first['old_name_en'];
                    $posId = $first['old_pos_id'];
                    $source = 'KH trước lần đổi đầu';
                }

                $nameEn = trim((string) $nameEn) ?: null;
                $posId = trim((string) $posId) ?: null;
                if (!$nameEn && !$posId) {
                    continue;
                }

                $rows[] = [$sale->id, $sale->code, $sale->customer_name, $nameEn, $posId, $source];
                if (!$dry) {
                    $sale->forceFill([
                        'si_name_en' => $this->option('overwrite') ? $nameEn : ($sale->si_name_en ?: $nameEn),
                        'si_pos_id' => $this->option('overwrite') ? $posId : ($sale->si_pos_id ?: $posId),
                    ])->saveQuietly();
                    $updated++;
                }
            }
        });

        $this->table(['ID', 'Mã đơn', 'Khách hàng', 'Tên tiếng Anh SI', 'POS-ID', 'Nguồn'], $rows);
        $this->info($dry ? 'Dry-run: ' . count($rows) . ' đơn (chưa lưu).' : "Đã cập nhật {$updated} đơn.");

        return self::SUCCESS;
    }

    /** Các lần đổi Tên tiếng Anh / POS-ID của khách hàng, theo thời gian tăng dần. */
    private function customerSiLogs(int $customerId)
    {
        return ActivityLog::where('subject_type', Customer::class)
            ->where('subject_id', $customerId)
            ->where('action', 'updated')
            ->orderBy('id')
            ->get(['properties', 'created_at'])
            ->map(function ($l) {
                $o = $l->properties['old'] ?? [];
                $n = $l->properties['new'] ?? [];
                if (($o['name_en'] ?? null) === ($n['name_en'] ?? null) && ($o['pos_id'] ?? null) === ($n['pos_id'] ?? null)) {
                    return null;
                }
                return [
                    'at' => Carbon::parse($l->created_at),
                    'name_en' => $n['name_en'] ?? null,
                    'pos_id' => $n['pos_id'] ?? null,
                    'old_name_en' => $o['name_en'] ?? null,
                    'old_pos_id' => $o['pos_id'] ?? null,
                ];
            })
            ->filter()
            ->values();
    }
}
