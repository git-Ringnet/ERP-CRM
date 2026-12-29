<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Currency;
use App\Models\ImportItem;
use App\Models\PurchaseOrder;
use Illuminate\Support\Facades\DB;

/**
 * Sửa loại tiền và giá mua của PO đã lập, kể cả PO đã nhận hàng: tính lại tổng, VAT, công nợ và giá trên
 * phiếu nhập kho. Không đổi số lượng, trạng thái, serial hay ngày PO; tỷ giá USD đã chốt của PO giữ nguyên.
 */
class PurchaseOrderPriceCorrectionService
{
    /**
     * @param string $currency 'VND' hoặc 'USD' (PO ngoại tệ khác: 'USD' nghĩa là giữ ngoại tệ đang có)
     * @param array<int, array{warehouse_unit_price?: mixed, unit_price: mixed}> $lines giá theo id dòng PO, dòng không gửi thì giữ nguyên
     */
    public function correct(PurchaseOrder $purchaseOrder, string $currency, array $lines, ?float $shippingCost = null, ?float $otherCost = null): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $currency, $lines, $shippingCost, $otherCost) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($purchaseOrder->id);
            if ($po->status === 'cancelled') {
                throw new \RuntimeException('PO đã hủy, không thể sửa giá.');
            }
            $po->load('items');
            $old = $this->snapshot($po);

            $foreign = $po->isVndPriced() ? PurchaseOrder::usdCurrency() : $po->resolvedCurrency();
            $po->price_currency = $currency === 'VND' ? 'VND' : ($foreign?->code ?? 'USD');
            $po->currency_id = $currency === 'VND' ? Currency::getBaseCurrencyId() : $foreign?->id;
            $po->shipping_cost = $shippingCost ?? $po->shipping_cost;
            $po->other_cost = $otherCost ?? $po->other_cost;

            foreach ($po->items as $item) {
                if (!isset($lines[$item->id])) {
                    continue;
                }
                $unit = round((float) $lines[$item->id]['unit_price'], 2);
                $list = round((float) ($lines[$item->id]['warehouse_unit_price'] ?? 0), 2);
                // Giá list thấp hơn giá mua (thường là giá list USD còn sót lại): lấy bằng giá mua
                if ($list > 0 && $list < $unit) {
                    $list = $unit;
                }
                $item->update([
                    'warehouse_unit_price' => $list,
                    'unit_price' => $unit,
                    'discount_percent' => $list > 0 ? round((1 - $unit / $list) * 100, 2) : 0,
                    'total' => round((float) $item->quantity * $unit, 2),
                ]);
            }

            $po->calculateTotals();
            $po->updateDebt();
            $po->save();
            $this->syncImportCosts($po);

            $this->log($po, $old, $this->snapshot($po));

            return $po;
        });
    }

    /**
     * Ghi lại đơn giá trên phiếu nhập kho theo giá PO (bằng VND, cùng cách tính lúc nhận hàng).
     * Tồn kho lấy giá trực tiếp từ PO nên không cần sửa thiết bị.
     */
    public function syncImportCosts(PurchaseOrder $po): void
    {
        $rate = $po->isVndPriced() ? 1 : (float) ($po->exchange_rate ?: 1);
        $lines = ImportItem::whereHas('import', fn ($q) => $q->where('reference_type', 'purchase_order')->where('reference_id', $po->id))->get();

        foreach ($lines as $line) {
            // Dòng phiếu nhập ghi mã dòng PO trong ghi chú; phiếu cũ chưa ghi thì dò theo mã hàng nếu PO chỉ có một dòng mã đó
            if (preg_match('/\[POItem:(\d+)\]/', (string) $line->comments, $m)) {
                $item = $po->items->firstWhere('id', (int) $m[1]);
            } else {
                $sameProduct = $po->items->where('product_id', $line->product_id);
                $item = $sameProduct->count() === 1 ? $sameProduct->first() : null;
            }
            if (!$item) {
                continue;
            }

            $cost = round((float) $item->unit_price * $rate, 2);
            $data = ['cost' => $cost];
            // warehouse_price = giá nhập + chi phí phân bổ: giữ phần chi phí đã phân bổ
            if ((float) $line->warehouse_price > 0) {
                $data['warehouse_price'] = $cost + max(0, (float) $line->warehouse_price - (float) $line->cost);
            }
            ImportItem::whereKey($line->id)->update($data);
        }
    }

    private function snapshot(PurchaseOrder $po): array
    {
        return [
            'price_currency' => $po->isVndPriced() ? 'VND' : ($po->resolvedCurrency()?->code ?? 'USD'),
            'usd_rate' => (float) $po->usd_rate,
            'shipping_cost' => (float) $po->shipping_cost,
            'other_cost' => (float) $po->other_cost,
            'total_before_vat' => $po->totalBeforeVat(),
            'items' => $po->items->mapWithKeys(fn ($item) => [$item->id => [
                'product_name' => $item->product_name,
                'warehouse_unit_price' => (float) $item->warehouse_unit_price,
                'unit_price' => (float) $item->unit_price,
            ]])->all(),
        ];
    }

    private function log(PurchaseOrder $po, array $old, array $new): void
    {
        $money = fn (array $s) => number_format($s['total_before_vat'], $s['price_currency'] === 'VND' ? 0 : 2) . ' ' . $s['price_currency'];

        ActivityLog::create([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name,
            'action' => 'price_corrected',
            'description' => "Sửa loại tiền / giá mua PO {$po->code}: {$money($old)} → {$money($new)}",
            'subject_type' => PurchaseOrder::class,
            'subject_id' => $po->id,
            'properties' => ['old' => $old, 'new' => $new],
        ]);
    }
}
