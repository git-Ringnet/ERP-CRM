<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleCancelRequest;
use App\Models\SaleOrderRequest;
use App\Models\SaleOrderRequestItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Đồng bộ luồng mua hàng (Gom đơn / PO / Nhập kho) với yêu cầu hủy đơn bán.
 *
 * - Sales gửi yêu cầu hủy: báo PO Team, chặn tạo/xác nhận PO cho đơn đó,
 *   tự Hold các PO chỉ chứa hàng của đơn đó (PO gom nhiều đơn: không Hold, chỉ cảnh báo).
 * - BOD từ chối: gỡ Hold các PO do hệ thống tự Hold.
 * - BOD duyệt hủy: chuyển dòng yêu cầu đặt hàng sang "đã hủy" (mục Sản phẩm đã hủy ở Gom đơn) để PO Team xử lý PO.
 * - Nhập kho: vẫn cho nhập, chỉ cảnh báo.
 */
class SaleCancellationPurchaseGuard
{
    /** PO chưa đặt với NCC: còn chặn được bước xác nhận / duyệt. */
    public const NOT_ORDERED_STATUSES = ['draft', 'pending_approval'];

    /**
     * Trong danh sách sale id, trả về các đơn đang chờ BOD duyệt hủy hoặc đã hủy: [sale_id => trạng thái 'pending'|'cancelled'].
     */
    public static function blockedSales(iterable $saleIds): array
    {
        $ids = collect($saleIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $result = [];
        Sale::whereIn('id', $ids)->where('status', 'cancelled')->pluck('id')
            ->each(function ($id) use (&$result) {
                $result[(int) $id] = 'cancelled';
            });

        SaleCancelRequest::whereIn('sale_id', $ids)
            ->where('status', SaleCancelRequest::STATUS_PENDING)
            ->pluck('sale_id')
            ->each(function ($id) use (&$result) {
                $result[(int) $id] ??= 'pending';
            });

        return $result;
    }

    /**
     * Chặn tạo / xác nhận PO cho các đơn bán đang chờ duyệt hủy hoặc đã hủy.
     *
     * @throws \RuntimeException
     */
    public static function assertCanOrder(iterable $saleIds): void
    {
        $blocked = self::blockedSales($saleIds);
        if (empty($blocked)) {
            return;
        }

        $codes = Sale::whereIn('id', array_keys($blocked))->pluck('code', 'id');
        $pending = collect($blocked)->filter(fn ($s) => $s === 'pending')->keys()->map(fn ($id) => $codes[$id] ?? "#{$id}");
        $cancelled = collect($blocked)->filter(fn ($s) => $s === 'cancelled')->keys()->map(fn ($id) => $codes[$id] ?? "#{$id}");

        $parts = [];
        if ($pending->isNotEmpty()) {
            $parts[] = 'Đơn bán ' . $pending->implode(', ') . ' đang chờ BOD duyệt hủy';
        }
        if ($cancelled->isNotEmpty()) {
            $parts[] = 'Đơn bán ' . $cancelled->implode(', ') . ' đã hủy';
        }

        throw new \RuntimeException(implode('; ', $parts) . ', tạm thời không tạo/xác nhận PO được. Vui lòng bỏ các sản phẩm của đơn này khỏi PO.');
    }

    /**
     * Sale id liên kết với PO: sale_id trực tiếp + các đơn của dòng yêu cầu đặt hàng nằm trên PO.
     */
    public static function linkedSaleIds(PurchaseOrder $po): array
    {
        $fromItems = SaleOrderRequestItem::whereHas('purchaseOrderItems', fn ($q) => $q->where('purchase_order_id', $po->id))
            ->join('sale_order_requests', 'sale_order_requests.id', '=', 'sale_order_request_items.sale_order_request_id')
            ->whereNotNull('sale_order_requests.sale_id')
            ->pluck('sale_order_requests.sale_id');

        return collect([$po->sale_id])->merge($fromItems)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Các PO còn hiệu lực (chưa về đủ, chưa hủy) có liên quan đến đơn bán.
     */
    public static function relatedPurchaseOrders(Sale $sale): Collection
    {
        return PurchaseOrder::whereNotIn('status', ['received', 'cancelled'])
            ->where(function ($q) use ($sale) {
                $q->where('sale_id', $sale->id)
                    ->orWhereHas('items.saleOrderRequestItem.saleOrderRequest', fn ($r) => $r->where('sale_id', $sale->id));
            })
            ->get();
    }

    /**
     * Nội dung cảnh báo hiển thị trên PO / khi nhập kho, null nếu không có.
     */
    public static function warningForPurchaseOrder(PurchaseOrder $po): ?string
    {
        $blocked = self::blockedSales(self::linkedSaleIds($po));
        if (empty($blocked)) {
            return null;
        }

        $codes = Sale::whereIn('id', array_keys($blocked))->pluck('code', 'id');
        $lines = [];
        foreach ($blocked as $saleId => $state) {
            $code = $codes[$saleId] ?? "#{$saleId}";
            $lines[] = $state === 'pending'
                ? "Hàng thuộc đơn bán {$code} đang chờ BOD duyệt hủy."
                : "Đơn bán {$code} đã hủy, hàng nhập sẽ thành hàng tồn kho.";
        }

        return implode(' ', $lines);
    }

    /**
     * Tự Hold các PO chỉ chứa hàng của đơn bị hủy; PO gom nhiều đơn thì không Hold.
     *
     * @return array{0: array<int, string>, 1: array<int, string>} [mã PO đã Hold, mã PO cần PO Team tự kiểm tra]
     */
    private function holdOwnPurchaseOrders(SaleCancelRequest $cancelRequest): array
    {
        $sale = $cancelRequest->sale;
        $heldCodes = [];
        $warnCodes = [];

        foreach (self::relatedPurchaseOrders($sale) as $po) {
            $linked = self::linkedSaleIds($po);
            $onlyThisSale = count(array_diff($linked, [(int) $sale->id])) === 0;

            if ($onlyThisSale && !$po->is_hold) {
                $po->forceFill([
                    'is_hold' => true,
                    'hold_reason' => "[Tự động] Đơn bán {$sale->code} đang chờ BOD duyệt hủy. Lý do hủy: {$cancelRequest->reason}",
                    'hold_sale_cancel_request_id' => $cancelRequest->id,
                ])->save();
                $heldCodes[] = $po->code;
            } else {
                $warnCodes[] = $po->code;
            }
        }

        return [$heldCodes, $warnCodes];
    }

    /**
     * BOD hủy đơn ngay: Hold PO rồi xử lý như đã duyệt hủy, chỉ báo PO Team một lần.
     */
    public function onCancelledDirectly(SaleCancelRequest $cancelRequest): void
    {
        $this->holdOwnPurchaseOrders($cancelRequest);
        $this->onCancelApproved($cancelRequest);
    }

    /**
     * Sales vừa gửi yêu cầu hủy.
     */
    public function onCancelRequested(SaleCancelRequest $cancelRequest): void
    {
        $sale = $cancelRequest->sale;
        [$heldCodes, $warnCodes] = $this->holdOwnPurchaseOrders($cancelRequest);

        $message = "Đơn bán {$sale->code} đang chờ BOD duyệt hủy (lý do: \"{$cancelRequest->reason}\"). Tạm thời không tạo PO cho đơn này.";
        if ($heldCodes) {
            $message .= ' Đã tự Hold PO: ' . implode(', ', $heldCodes) . '.';
        }
        if ($warnCodes) {
            $message .= ' PO có hàng của đơn này (cần kiểm tra): ' . implode(', ', $warnCodes) . '.';
        }

        $this->notifyPoTeam('Đơn bán chờ BOD duyệt hủy', $message, 'fas fa-pause-circle', 'orange', $sale);
    }

    /**
     * BOD từ chối hủy: gỡ Hold các PO do hệ thống tự Hold.
     */
    public function onCancelRejected(SaleCancelRequest $cancelRequest): void
    {
        $sale = $cancelRequest->sale;
        $released = PurchaseOrder::where('hold_sale_cancel_request_id', $cancelRequest->id)->get();

        foreach ($released as $po) {
            $po->forceFill([
                'is_hold' => false,
                'hold_reason' => null,
                'hold_sale_cancel_request_id' => null,
            ])->save();
        }

        $message = "BOD từ chối hủy đơn bán {$sale->code}, đơn tiếp tục xử lý bình thường.";
        if ($released->isNotEmpty()) {
            $message .= ' Đã gỡ Hold PO: ' . $released->pluck('code')->implode(', ') . '.';
        }

        $this->notifyPoTeam('BOD từ chối hủy đơn bán', $message, 'fas fa-play-circle', 'green', $sale);
    }

    /**
     * BOD duyệt hủy: đưa các dòng yêu cầu đặt hàng sang "đã hủy" để PO Team xử lý PO.
     */
    public function onCancelApproved(SaleCancelRequest $cancelRequest): void
    {
        $sale = $cancelRequest->sale;
        $reason = "Đơn bán {$sale->code} đã được BOD duyệt hủy. Lý do: {$cancelRequest->reason}";

        $items = SaleOrderRequestItem::whereHas('saleOrderRequest', fn ($q) => $q->where('sale_id', $sale->id))
            ->where(fn ($q) => $q->whereNull('is_cancelled')->orWhere('is_cancelled', false))
            ->get();

        foreach ($items as $item) {
            $item->forceFill(['is_cancelled' => true, 'cancel_reason' => $reason])->saveQuietly();
        }

        $pos = self::relatedPurchaseOrders($sale);
        foreach ($pos->where('hold_sale_cancel_request_id', $cancelRequest->id) as $po) {
            $po->forceFill(['hold_reason' => "[Tự động] {$reason}"])->save();
        }

        $message = "BOD đã duyệt hủy đơn bán {$sale->code}. Sản phẩm của đơn đã chuyển sang mục \"Sản phẩm đã hủy\" ở Gom đơn.";
        if ($pos->isNotEmpty()) {
            $message .= ' Vui lòng xử lý PO: ' . $pos->pluck('code')->implode(', ') . '.';
        }

        $this->notifyPoTeam('Đơn bán đã được duyệt hủy', $message, 'fas fa-ban', 'red', $sale);
    }

    private function notifyPoTeam(string $title, string $message, string $icon, string $color, Sale $sale): void
    {
        foreach (SaleOrderRequest::poTeamMembers() as $member) {
            if ((int) $member->id === (int) auth()->id()) {
                continue;
            }
            try {
                Notification::create([
                    'user_id' => $member->id,
                    'type' => 'po_sale_cancel',
                    'title' => $title,
                    'message' => $message,
                    'link' => route('purchasing.needs-ordering'),
                    'icon' => $icon,
                    'color' => $color,
                    'data' => ['sale_id' => $sale->id],
                ]);
            } catch (\Throwable $e) {
                Log::warning('Notify PO team (sale cancel) failed: ' . $e->getMessage());
            }
        }
    }
}
