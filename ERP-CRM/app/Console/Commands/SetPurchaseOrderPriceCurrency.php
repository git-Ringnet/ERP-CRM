<?php

namespace App\Console\Commands;

use App\Models\Currency;
use App\Models\PurchaseOrder;
use App\Services\PurchaseOrderPriceCorrectionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sửa loại tiền giá nhập của PO cũ: PO đặt hàng trong nước bị lưu là USD (tỷ giá 25.000) nhưng PO Team
 * điền giá VND, làm khung tổng USD bị cộng nhầm cả tiền Việt.
 *
 * Không truyền mã PO: liệt kê PO đang lưu USD nhưng đơn giá giống tiền Việt để PO Team kiểm tra.
 * Truyền mã PO / id: đổi các PO đó sang loại tiền --currency, tính lại tổng, lấy lại tỷ giá USD
 * theo ngày tạo PO (mặc định chỉ xem trước, thêm --apply để ghi).
 */
class SetPurchaseOrderPriceCurrency extends Command
{
    protected $signature = 'purchase-orders:price-currency
        {po* : Mã PO hoặc id PO; dùng "suspect" để liệt kê PO nghi nhập giá VND vào PO USD}
        {--currency=VND : Loại tiền đúng của giá nhập: VND hoặc USD}
        {--apply : Ghi thay đổi (mặc định chỉ xem trước)}';

    protected $description = 'Liệt kê / sửa loại tiền giá nhập (VND / USD) của PO cũ';

    public function handle(PurchaseOrderPriceCorrectionService $corrections): int
    {
        $refs = $this->argument('po');
        if ($refs === ['suspect']) {
            return $this->listSuspects();
        }

        $currency = strtoupper((string) $this->option('currency'));
        if (!in_array($currency, ['VND', 'USD'], true)) {
            $this->error('--currency chỉ nhận VND hoặc USD.');
            return self::FAILURE;
        }
        $apply = (bool) $this->option('apply');

        $orders = PurchaseOrder::with('items')
            ->where(fn ($q) => $q->whereIn('code', $refs)->orWhereIn('id', array_filter($refs, 'ctype_digit')))
            ->get();
        $missing = array_diff($refs, $orders->pluck('code')->all(), $orders->pluck('id')->map(fn ($id) => (string) $id)->all());
        if ($missing) {
            $this->error('Không tìm thấy PO: ' . implode(', ', $missing));
            return self::FAILURE;
        }

        $this->info($apply ? 'CHẾ ĐỘ GHI THAY ĐỔI' : 'XEM TRƯỚC (thêm --apply để ghi)');
        $rows = [];
        DB::transaction(function () use ($orders, $currency, $apply, $corrections, &$rows) {
            foreach ($orders as $po) {
                $before = $po->valueAmounts();
                $beforeCurrency = $po->isVndPriced() ? 'VND' : 'USD';

                $po->price_currency = $currency;
                $po->currency_id = $currency === 'VND' ? Currency::getBaseCurrencyId() : PurchaseOrder::usdCurrency()?->id;
                $po->resetUsdRate();
                $po->calculateTotals();
                $po->updateDebt();
                $after = $po->valueAmounts();

                $rows[] = [
                    $po->id, $po->code, $po->status_label, $beforeCurrency . ' → ' . $currency,
                    '$' . number_format($before['usd'], 2) . ' → $' . number_format($after['usd'], 2),
                    number_format($before['vnd']) . ' → ' . number_format($after['vnd']),
                    number_format($po->usd_rate),
                ];

                if ($apply) {
                    $po->save();
                    $corrections->syncImportCosts($po);
                }
            }
        });

        $this->table(['ID', 'Mã PO', 'Trạng thái', 'Loại tiền', 'Giá trị USD', 'Giá trị VND', 'Tỷ giá USD'], $rows);
        $this->info($apply ? 'Đã cập nhật ' . count($rows) . ' PO.' : 'Chưa ghi gì. Thêm --apply để cập nhật.');

        return self::SUCCESS;
    }

    /** PO đang lưu USD nhưng mọi dòng có đơn giá từ 1.000 và có dòng từ 100.000 (cùng ngưỡng PurchaseOrder::isVndPriced) */
    private function listSuspects(): int
    {
        $suspects = PurchaseOrder::with('items:id,purchase_order_id,unit_price')
            ->where('price_currency', 'USD')
            ->where('status', '!=', 'cancelled')
            ->orderBy('order_date')
            ->get()
            ->filter(function (PurchaseOrder $po) {
                $prices = $po->items->pluck('unit_price')->map(fn ($v) => (float) $v)->filter(fn ($v) => $v > 0);

                return $prices->isNotEmpty()
                    && $prices->max() >= PurchaseOrder::VND_PRICED_THRESHOLD
                    && $prices->min() >= PurchaseOrder::VND_MIN_UNIT_PRICE;
            });

        $this->table(
            ['ID', 'Mã PO', 'Ngày tạo', 'Trạng thái', 'Tổng đang lưu (USD)', 'Đơn giá nhỏ nhất', 'Đơn giá lớn nhất'],
            $suspects->map(fn (PurchaseOrder $po) => [
                $po->id, $po->code, $po->order_date?->format('d/m/Y'), $po->status_label,
                '$' . number_format((float) $po->total_foreign, 2),
                number_format($po->items->min('unit_price')), number_format($po->items->max('unit_price')),
            ])->all()
        );
        $this->info($suspects->count() . ' PO nghi nhập giá VND vào PO USD. Sau khi PO Team xác nhận, chạy:');
        $this->line('  php artisan purchase-orders:price-currency <mã PO hoặc id> ... --currency=VND --apply');

        return self::SUCCESS;
    }
}
