<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\ImportItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * CHỈ ĐỌC. Từ bản 17/12/2026 đến khi vá, dòng sản phẩm bị xóa trên form sửa PO vẫn còn trong PO.
 * Hệ thống không lưu lại dòng nào đã bị bấm xóa, nên lệnh chỉ khoanh vùng PO cần người kiểm tra:
 *   - CAO: có dòng dư nhìn thấy được (SL đặt vượt yêu cầu, hoặc dòng cũ còn nằm cạnh dòng thay thế).
 *   - XEM: PO có lưu form sửa và còn dòng không chứng minh được là đã được giữ lại.
 * PO chỉ xóa dòng rồi lưu có thể không để lại nhật ký: cần --access-log để không bị sót.
 */
class ListUndeletedPoItems extends Command
{
    protected $signature = 'purchase-orders:list-undeleted-items
                            {--since=2026-12-17 14:57 : Thời điểm bản lỗi bắt đầu chạy}
                            {--until= : Thời điểm bản vá được đưa lên (mặc định: hiện tại)}
                            {--access-log=* : File access log Apache/Nginx (chưa nén) để tìm mọi lần lưu form sửa PO}
                            {--high : Chỉ hiện mức CAO}';

    protected $description = 'Chỉ đọc: liệt kê PO nghi còn sản phẩm đã xóa trên form nhưng không được xóa thật (lỗi từ 17/12/2026).';

    /** Cột mà form sửa PO ghi, dùng để phân biệt với cập nhật trạng thái / theo dõi (bỏ cột ngày: nhật ký lưu cũ/mới khác định dạng). */
    private const FORM_FIELDS = [
        'code', 'sale_id', 'cpq_number', 'quote_id', 'tradeup_id', 'delivery_address',
        'discount_percent', 'shipping_cost', 'other_cost', 'vat_percent', 'payment_terms', 'note',
        'currency_id', 'exchange_rate', 'subtotal', 'total', 'total_foreign',
    ];

    private const SAME_SAVE_SECONDS = 5;

    public function handle(): int
    {
        $since = Carbon::parse($this->option('since'));
        $until = $this->option('until') ? Carbon::parse($this->option('until')) : now();

        /** @var array<int, Carbon> $lastEdit Lần lưu form gần nhất của từng PO */
        $lastEdit = [];
        $remember = function (int $poId, Carbon $at) use (&$lastEdit, $since, $until) {
            if ($at->betweenIncluded($since, $until) && (!isset($lastEdit[$poId]) || $at->gt($lastEdit[$poId]))) {
                $lastEdit[$poId] = $at;
            }
        };

        ActivityLog::where('subject_type', PurchaseOrder::class)
            ->where('action', 'updated')
            ->whereBetween('created_at', [$since, $until])
            ->select(['id', 'subject_id', 'properties', 'created_at'])
            ->chunkById(200, function ($logs) use ($remember) {
                foreach ($logs as $log) {
                    if ($this->looksLikeFormEdit((array) $log->properties)) {
                        $remember((int) $log->subject_id, $log->created_at);
                    }
                }
            });

        $accessLogs = (array) $this->option('access-log');
        foreach ($accessLogs as $path) {
            if (!is_readable($path) || !is_file($path)) {
                $this->error("Không đọc được access log: {$path}");
                return self::FAILURE;
            }
            $this->readAccessLog($path, $remember);
        }

        $rows = [];
        $orders = PurchaseOrder::with('items.saleOrderRequestItem.saleOrderRequest.sale:id,code')
            ->whereIn('id', array_keys($lastEdit))
            ->where('status', '!=', 'cancelled')
            ->orderBy('id')
            ->get();

        $highPos = [];
        foreach ($orders as $po) {
            $editAt = $lastEdit[$po->id];
            foreach ($po->items as $item) {
                $reasons = $this->strongReasons($po, $item, $since);
                if (!$reasons && ($this->option('high') || !$this->mayHaveBeenRemoved($po, $item, $editAt))) {
                    continue;
                }
                if ($reasons) {
                    $highPos[$po->id] = true;
                }

                $rows[] = [
                    $reasons ? 'CAO' : 'XEM',
                    $po->code,
                    $po->status_label,
                    $editAt->format('d/m H:i'),
                    $item->id,
                    mb_strimwidth((string) $item->product_name, 0, 40, '…'),
                    (float) $item->quantity,
                    (float) $item->received_quantity,
                    $item->saleOrderRequestItem?->saleOrderRequest?->sale?->code ?? '-',
                    $this->importState($item),
                    implode('; ', $reasons) ?: 'Không rõ có bị bấm xóa không',
                ];
            }
        }

        if ($rows) {
            usort($rows, fn ($a, $b) => [$a[0], $a[1], $a[4]] <=> [$b[0], $b[1], $b[4]]);
            $this->table(['Mức', 'PO', 'Trạng thái', 'Sửa lần cuối', 'Dòng', 'Sản phẩm', 'SL', 'Đã nhận', 'SO', 'Phiếu nhập', 'Lý do'], $rows);
        }

        $this->info(sprintf(
            'Từ %s đến %s: %d PO có lưu form sửa (chưa hủy), %d PO cần kiểm tra, trong đó %d PO mức CAO. Không có dữ liệu nào bị thay đổi.',
            $since->format('d/m/Y H:i'), $until->format('d/m/Y H:i'), $orders->count(),
            count(array_unique(array_column($rows, 1))), count($highPos)
        ));
        if (!$accessLogs) {
            $this->warn('Chưa có --access-log: PO chỉ xóa sản phẩm rồi lưu (không đổi gì khác) có thể không có nhật ký và bị SÓT khỏi danh sách này.');
        }

        return self::SUCCESS;
    }

    private function looksLikeFormEdit(array $properties): bool
    {
        $old = (array) ($properties['old'] ?? []);
        $new = (array) ($properties['new'] ?? []);
        $changed = fn (string $field) => array_key_exists($field, $new) && ($old[$field] ?? null) != $new[$field];

        // Duyệt, từ chối, hủy, nhận hàng... luôn đổi status; form sửa thì không
        return !$changed('status') && collect(self::FORM_FIELDS)->contains($changed);
    }

    /** Form sửa gửi POST (kèm _method=PUT) tới đúng /purchase-orders/{id}; lưu xong trả về 302. */
    private function readAccessLog(string $path, \Closure $remember): void
    {
        $handle = fopen($path, 'r');
        while (($line = fgets($handle)) !== false) {
            if (preg_match('~\[([^\]]+)\] "(?:POST|PUT) \S*/purchase-orders/(\d+)/?(?:\?\S*)? HTTP/[\d.]+" 302~', $line, $m)) {
                try {
                    $at = Carbon::createFromFormat('d/M/Y:H:i:s O', $m[1])->setTimezone(config('app.timezone'));
                } catch (\Throwable $e) {
                    continue;
                }
                $remember((int) $m[2], $at);
            }
        }
        fclose($handle);
    }

    /** @return string[] Dấu hiệu dòng dư nhìn thấy được trong dữ liệu */
    private function strongReasons(PurchaseOrder $po, PurchaseOrderItem $item, Carbon $since): array
    {
        $reasons = [];
        $requestItem = $item->saleOrderRequestItem;
        if ($requestItem && $requestItem->ordered_quantity_total > (float) $requestItem->quantity) {
            $reasons[] = "Đặt {$requestItem->ordered_quantity_total} / yêu cầu " . (float) $requestItem->quantity;
        }

        $replacement = $requestItem ? $po->items->first(fn ($other) => $other->id > $item->id
            && $other->sale_order_request_item_id === $item->sale_order_request_item_id
            && $other->created_at?->gte($since)
            && $item->created_at?->lt($other->created_at)) : null;
        if ($replacement) {
            $reasons[] = "Còn nằm cạnh dòng thay thế #{$replacement->id}";
        }

        return $reasons;
    }

    /** Dòng có từ trước lần sửa cuối và không được chính lần lưu đó ghi lại (dòng được ghi lại là dòng còn trên form). */
    private function mayHaveBeenRemoved(PurchaseOrder $po, PurchaseOrderItem $item, Carbon $editAt): bool
    {
        // PO chỉ có 1 dòng: form không cho xóa dòng cuối cùng
        if ($po->items->count() < 2 || !$item->created_at || $item->created_at->gte($editAt->copy()->subSeconds(self::SAME_SAVE_SECONDS))) {
            return false;
        }

        return !$item->updated_at || abs($item->updated_at->getTimestamp() - $editAt->getTimestamp()) > self::SAME_SAVE_SECONDS;
    }

    private function importState(PurchaseOrderItem $item): string
    {
        $lines = ImportItem::where('comments', 'like', "%[POItem:{$item->id}]%")->get(['processed_at', 'quantity']);
        if ($lines->isEmpty()) {
            return '-';
        }

        return $lines->sum('quantity') . ($lines->contains(fn ($l) => $l->processed_at !== null) ? ' (đã vào kho)' : ' (chờ duyệt)');
    }
}
