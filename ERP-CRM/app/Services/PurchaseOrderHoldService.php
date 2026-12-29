<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\ApprovalHistory;
use App\Models\Notification;
use App\Models\ProductItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SaleOrderRequest;
use App\Models\SaleOrderRequestItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Hold PO ở "Chờ duyệt" hoặc "Đã đặt" (đã có số PO với hãng) khi phát hiện SO sai BOM:
 * giữ PO và mã PO, trả yêu cầu đặt hàng về Sales. Khi yêu cầu được duyệt lại, thay đổi của
 * Sales (kể cả sản phẩm mới cùng hãng) vào thẳng PO này và Hold tự gỡ, PO về "Chờ duyệt".
 * PO "Đã đặt" chuyển về "Chờ duyệt" ngay khi Hold, vì phải xác nhận đặt lại theo BOM mới.
 */
class PurchaseOrderHoldService
{
    /** Yêu cầu đang nằm ở Sales / chờ duyệt lại, tức PO còn phải chờ. */
    private const WAITING_STATUSES = [
        SaleOrderRequest::STATUS_DRAFT,
        SaleOrderRequest::STATUS_NEED_INFO,
        SaleOrderRequest::STATUS_PENDING_ADMIN,
    ];

    /**
     * Các yêu cầu đặt hàng có sản phẩm trên PO.
     *
     * @return Collection<int, SaleOrderRequest>
     */
    public function linkedRequests(PurchaseOrder $po): Collection
    {
        return SaleOrderRequest::with('sale')
            ->whereHas('items', fn ($q) => $q->where('is_cancelled', false)
                ->whereHas('purchaseOrderItems', fn ($p) => $p->where('purchase_order_id', $po->id)))
            ->orderBy('id')
            ->get();
    }

    /**
     * Các yêu cầu PO đang chờ Sales sửa / chờ duyệt lại (bỏ qua yêu cầu đã xóa, đơn bán đã hủy).
     *
     * @return Collection<int, SaleOrderRequest>
     */
    public function waitingRequests(PurchaseOrder $po): Collection
    {
        if (!$po->awaiting_revision) {
            return collect();
        }

        return SaleOrderRequest::with('sale')
            ->whereIn('id', $po->revision_sale_order_request_ids ?? [])
            ->whereIn('status', self::WAITING_STATUSES)
            ->get()
            ->reject(fn ($sor) => $sor->sale?->status === 'cancelled')
            ->values();
    }

    /**
     * Hold PO và trả các yêu cầu đã chọn về Sales.
     *
     * @param Collection<int, SaleOrderRequest> $requests
     * @param string $target 'pnl' (mở lại P&L) hoặc 'order_request'
     */
    public function hold(PurchaseOrder $po, Collection $requests, string $target, string $reason, User $actor): void
    {
        DB::transaction(function () use ($po, $requests, $target, $reason, $actor) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            if (!$po->holdReturnsToSales() || $po->is_hold) {
                throw new \RuntimeException('PO không còn ở trạng thái Chờ duyệt / Đã đặt hoặc đã được Hold, vui lòng tải lại trang.');
            }
            $statusLabel = $po->status_label;
            $wasOrdered = $po->status === 'approved';

            // Gỡ khỏi các đơn nháp khác như khi hủy PO / trả yêu cầu, để không bị đặt theo BOM sai
            $requestItemIds = SaleOrderRequestItem::whereIn('sale_order_request_id', $requests->pluck('id'))->pluck('id');
            PurchaseOrderItem::whereIn('sale_order_request_item_id', $requestItemIds)
                ->whereHas('purchaseOrder', fn ($q) => $q->where('status', 'draft'))
                ->delete();

            if ($wasOrdered) {
                $po->fill([
                    'status' => 'pending_approval',
                    'approved_at' => null,
                    'approved_by' => null,
                    'revision_previous_status' => 'approved',
                ]);
            }
            $po->update([
                'is_hold' => true,
                'hold_reason' => $reason,
                'awaiting_revision' => true,
                'revision_sale_order_request_ids' => $requests->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'revision_snapshot' => $this->snapshot($po, $requests),
            ]);

            $note = "Hold PO #{$po->code}" . ($target === 'pnl' ? ' & Yêu cầu chỉnh lại P&L' : '') . ": {$reason}";
            foreach ($requests as $sor) {
                $sor->update(['status' => SaleOrderRequest::STATUS_NEED_INFO, 'rejection_note' => $note]);
            }

            if ($target === 'pnl') {
                foreach ($requests->pluck('sale')->filter()->unique('id') as $sale) {
                    $sale->update(['pl_status' => 'need_revision', 'status' => 'pending']);
                    ApprovalHistory::recordPnlRevision($sale, $actor, "Hold PO #{$po->code} và yêu cầu chỉnh lại P&L: {$reason}");
                }
            }

            foreach ($requests as $sor) {
                $this->notifySales($sor, $po, $target, $reason, $actor);
            }
            $this->log($po, 'hold_for_revision', "Hold PO #{$po->code} ở {$statusLabel}, trả yêu cầu " . $requests->pluck('code')->implode(', ') . " về Sales. Lý do: {$reason}");
        });
    }

    /**
     * Yêu cầu vừa được duyệt lại: cập nhật thay đổi vào các PO đang Hold chờ yêu cầu này,
     * tự gỡ Hold khi không còn yêu cầu nào khác phải chờ.
     *
     * @return string Câu mô tả để chèn vào thông báo, rỗng nếu không có PO nào
     */
    public function onRequestApproved(SaleOrderRequest $sor): string
    {
        $messages = [];

        DB::transaction(function () use ($sor, &$messages) {
            $pos = PurchaseOrder::where('status', 'pending_approval')
                ->where('awaiting_revision', true)
                ->whereJsonContains('revision_sale_order_request_ids', (int) $sor->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($pos as $po) {
                $changes = $this->applyChanges($po, $sor);

                $po->revision_sale_order_request_ids = array_values(array_diff(
                    array_map('intval', $po->revision_sale_order_request_ids ?? []),
                    [(int) $sor->id]
                ));
                $waiting = $this->waitingRequests($po);
                if ($waiting->isEmpty()) {
                    $this->clearHold($po);
                }
                $po->load(['items', 'currency']);
                $po->calculateTotals();
                $po->updateDebt();
                $po->save();

                $message = $waiting->isEmpty()
                    ? "PO {$po->code} đã tự gỡ Hold và về Chờ duyệt."
                    : "PO {$po->code} vẫn Hold, còn chờ yêu cầu " . $waiting->pluck('code')->implode(', ') . '.';
                $message .= $changes ? ' Đã cập nhật PO: ' . implode('; ', $changes) . '.' : ' Sản phẩm trên PO không đổi.';
                if ($waiting->isEmpty() && $po->wasOrderedBeforeHold()) {
                    $message .= ' PO này đã đặt với hãng trước khi Hold: vui lòng báo hãng nội dung mới rồi xác nhận đặt lại.';
                }
                if ($po->items->isEmpty()) {
                    $message .= ' PO không còn sản phẩm nào, vui lòng kiểm tra.';
                }

                $this->notifyPoTeam($po, $sor, $message, $waiting->isEmpty());
                $this->log($po, 'hold_revision_approved', "Yêu cầu {$sor->code} được duyệt lại. {$message}");
                $messages[] = $message;
            }

            if ($pos->isNotEmpty()) {
                $sor->refresh()->checkAndUpdateStatus();
            }
        });

        return implode(' ', $messages);
    }

    /** Bỏ Hold và mọi ghi nhận chờ Sales sửa. Chỉ gán, chưa lưu. */
    public function clearHold(PurchaseOrder $po): void
    {
        $po->fill([
            'is_hold' => false,
            'hold_reason' => null,
            'awaiting_revision' => false,
            'revision_sale_order_request_ids' => null,
            'revision_snapshot' => null,
        ]);
    }

    private function snapshot(PurchaseOrder $po, Collection $requests): array
    {
        $lines = [];
        $leftover = [];
        $vendors = [];

        $items = SaleOrderRequestItem::with('saleItem')
            ->whereIn('sale_order_request_id', $requests->pluck('id'))
            ->where('is_cancelled', false)
            ->get();
        foreach ($items as $item) {
            foreach ($item->purchaseOrderItems()->where('purchase_order_id', $po->id)->get() as $poItem) {
                $lines[$poItem->id] = [
                    'part' => $item->part_number,
                    'serial' => $item->serial_number,
                    'usd' => $item->saleItem ? (float) $item->saleItem->usd_price : null,
                    'vnd' => $item->saleItem?->poPrice(true)['list'],
                    'discount' => $item->saleItem ? (float) $item->saleItem->discount_rate : null,
                ];
                $vendors[$item->sale_order_request_id][] = (int) $item->vendor_id;
            }

            // Phần PO Team chủ động để lại ở Gom đơn: sau này không kéo vào PO
            $remaining = (float) $item->quantity - $item->ordered_quantity_total;
            if ($remaining > 0) {
                $key = $this->lineKey($item);
                $leftover[$key] = ($leftover[$key] ?? 0) + $remaining;
            }
        }

        return ['lines' => $lines, 'leftover' => $leftover, 'vendors' => array_map(fn ($ids) => array_values(array_unique($ids)), $vendors)];
    }

    private function lineKey(SaleOrderRequestItem $item): string
    {
        return implode('|', [
            (int) $item->sale_order_request_id,
            (int) $item->vendor_id,
            strtoupper(trim((string) $item->part_number)),
            strtoupper(preg_replace('/[\s,;]+/', ',', trim((string) $item->serial_number))),
        ]);
    }

    /**
     * Đưa thay đổi của Sales vào PO: bỏ dòng Sales đã xóa, đổi mã / S/N / giá / số lượng,
     * thêm sản phẩm mới cùng hãng.
     *
     * @return string[] mô tả ngắn từng thay đổi
     */
    private function applyChanges(PurchaseOrder $po, SaleOrderRequest $sor): array
    {
        $snapshot = $po->revision_snapshot ?? [];
        $leftover = $snapshot['leftover'] ?? [];
        // PO đặt qua nhà phân phối (VD VIETNET) có dòng yêu cầu ghi hãng Fortinet: cùng hãng với
        // các dòng của yêu cầu này đang trên PO thì cũng vào PO
        $vendors = array_filter([(int) $po->supplier_id, ...($snapshot['vendors'][$sor->id] ?? [])]);
        $changes = [];

        // 1. Các dòng đã có trên PO lúc Hold
        foreach ($snapshot['lines'] ?? [] as $poItemId => $old) {
            $poItem = $po->items()->with('saleOrderRequestItem.saleItem')->find($poItemId);
            $item = $poItem?->saleOrderRequestItem;
            if (!$item || (int) $item->sale_order_request_id !== (int) $sor->id) {
                continue;
            }

            if ($item->is_cancelled) {
                $changes[] = "bỏ {$poItem->product_name}";
                $poItem->delete();
                if (!$item->purchaseOrderItems()->exists()) {
                    $item->delete();
                }
                continue;
            }

            $this->refreshLine($po, $poItem, $item, $old, $changes);
        }

        // 2. Số lượng và sản phẩm mới
        $items = $sor->items()->with('saleItem')->where('is_cancelled', false)->orderBy('id')->get();
        foreach ($items as $item) {
            $remaining = (float) $item->quantity - $item->ordered_quantity_total;
            if ($remaining < 0) {
                $this->reduceLines($po, $item, -$remaining, $changes);
                continue;
            }

            $key = $this->lineKey($item);
            $kept = min($remaining, (float) ($leftover[$key] ?? 0));
            $leftover[$key] = ($leftover[$key] ?? 0) - $kept;
            $add = $remaining - $kept;
            if ($add <= 0) {
                continue;
            }

            $poItem = $po->items()->where('sale_order_request_item_id', $item->id)->orderByDesc('id')->first();
            if ($poItem) {
                $quantity = (float) $poItem->quantity + $add;
                $changes[] = "{$poItem->product_name}: SL " . (float) $poItem->quantity . " → {$quantity}";
                $this->setQuantity($poItem, $quantity);
            } elseif (in_array((int) $item->vendor_id, $vendors, true)) {
                $this->addLine($po, $item, $add);
                $changes[] = "thêm {$item->part_number} (SL {$add})";
            }
        }

        return $changes;
    }

    private function refreshLine(PurchaseOrder $po, PurchaseOrderItem $poItem, SaleOrderRequestItem $item, array $old, array &$changes): void
    {
        $data = [];

        if (strcasecmp(trim((string) $old['part']), trim((string) $item->part_number)) !== 0) {
            $changes[] = "đổi {$poItem->product_name} → {$item->part_number}";
            $data += ['product_id' => $item->product_id, 'product_name' => $item->part_number];
        }
        if (trim((string) $old['serial']) !== trim((string) $item->serial_number)) {
            $changes[] = "{$item->part_number}: cập nhật S/N";
            $data['serial_number'] = $this->serialsJson($item);
        }

        // Chỉ đổi giá khi dòng PO còn theo giá P&L cũ, không ghi đè giá PO Team đã tự sửa
        // (PO lưu giá / chiết khấu 2 số lẻ nên so sánh có sai số làm tròn)
        $sameAs = fn ($a, $b) => abs((float) $a - (float) $b) < 0.006;
        $inVnd = $po->isVndPriced();
        $oldList = $inVnd ? ($old['vnd'] ?? $old['usd']) : $old['usd'];
        $followsPnl = $oldList !== null
            && $sameAs($poItem->warehouse_unit_price, $oldList)
            && $sameAs($poItem->discount_percent, $old['discount']);
        if ($followsPnl && $item->saleItem) {
            $price = $this->priceOf($item, $inVnd);
            if ($price['warehouse_unit_price'] != $oldList || $price['discount_percent'] != $old['discount']) {
                $changes[] = "{$item->part_number}: cập nhật giá theo P&L mới";
                $data += $price + ['total' => round((float) $poItem->quantity * $price['unit_price'], 2)];
            }
        }

        if ($data) {
            $poItem->update($data);
        }
    }

    /** Sales giảm số lượng: bớt trên PO này, hết số lượng thì bỏ dòng. */
    private function reduceLines(PurchaseOrder $po, SaleOrderRequestItem $item, float $excess, array &$changes): void
    {
        foreach ($po->items()->where('sale_order_request_item_id', $item->id)->orderByDesc('id')->get() as $poItem) {
            if ($excess <= 0) {
                return;
            }
            $quantity = (float) $poItem->quantity;
            $cut = min($excess, $quantity);
            $excess -= $cut;
            if ($cut >= $quantity) {
                $changes[] = "bỏ {$poItem->product_name}";
                $poItem->delete();
                continue;
            }
            $changes[] = "{$poItem->product_name}: SL {$quantity} → " . ($quantity - $cut);
            $this->setQuantity($poItem, $quantity - $cut);
        }
    }

    private function setQuantity(PurchaseOrderItem $poItem, float $quantity): void
    {
        $poItem->update([
            'quantity' => $quantity,
            'ordered_quantity' => $quantity,
            'total' => round($quantity * (float) $poItem->unit_price, 2),
        ]);
    }

    private function addLine(PurchaseOrder $po, SaleOrderRequestItem $item, float $quantity): void
    {
        $price = $this->priceOf($item, $po->isVndPriced());
        $po->items()->create($price + [
            'sale_order_request_item_id' => $item->id,
            'product_id' => $item->product_id,
            'product_name' => $item->part_number,
            'ordered_quantity' => $quantity,
            'quantity' => $quantity,
            'unit' => $item->unit ?? 'Cái',
            'total' => round($quantity * $price['unit_price'], 2),
            'vat_percent' => PurchaseOrderItem::defaultVatFor($item),
            'serial_number' => $this->serialsJson($item),
            'status' => 'ordered',
        ]);
    }

    /** Giá theo P&L, cùng cách tính với Gom đơn. */
    private function priceOf(SaleOrderRequestItem $item, bool $inVnd): array
    {
        $price = $item->saleItem?->poPrice($inVnd, 4) ?? ['list' => 0.0, 'discount' => 0.0, 'unit' => 0.0];

        return [
            'warehouse_unit_price' => $price['list'],
            'discount_percent' => $price['discount'],
            'unit_price' => $price['unit'],
        ];
    }

    private function serialsJson(SaleOrderRequestItem $item): ?string
    {
        if (empty($item->serial_number)) {
            return null;
        }
        $decoded = json_decode((string) $item->serial_number, true);
        $serials = ProductItem::normalizeSerials(is_array($decoded)
            ? $decoded
            : preg_split('/[\r\n,;]+/', (string) $item->serial_number, -1, PREG_SPLIT_NO_EMPTY));

        return $serials ? json_encode(array_values($serials)) : null;
    }

    private function notifySales(SaleOrderRequest $sor, PurchaseOrder $po, string $target, string $reason, User $actor): void
    {
        $sale = $sor->sale;
        $isPnl = $target === 'pnl';
        $todo = $isPnl
            ? 'Vui lòng chỉnh sửa P&L, gửi duyệt lại rồi gửi lại yêu cầu đặt hàng.'
            : 'Vui lòng chỉnh sửa và gửi lại yêu cầu đặt hàng.';

        foreach (collect([$sor->created_by, $sale?->user_id])->filter()->unique() as $userId) {
            Notification::create([
                'user_id' => $userId,
                'type' => $isPnl ? 'pnl_need_revision' : 'order_request_need_info',
                'title' => $isPnl ? 'PO đang Hold - P&L cần chỉnh sửa' : 'PO đang Hold - Yêu cầu đặt hàng cần chỉnh sửa',
                'message' => "{$actor->name} đã Hold PO {$po->code} của đơn " . ($sale?->code ?? 'N/A') . " và trả yêu cầu đặt hàng ({$sor->code}) về. Lý do: \"{$reason}\". {$todo}",
                'link' => $sale ? route('sales.show', $sale->id) . ($isPnl ? '#pnl' : '') : route('purchase-requests.index'),
                'icon' => 'fas fa-pause-circle',
                'color' => 'orange',
            ]);
        }
    }

    private function notifyPoTeam(PurchaseOrder $po, SaleOrderRequest $sor, string $message, bool $released): void
    {
        $userIds = SaleOrderRequest::poTeamMembers()->pluck('id')->push($po->created_by)->filter()->unique();
        foreach ($userIds as $userId) {
            Notification::create([
                'user_id' => $userId,
                'type' => 'purchase_order_approval',
                'title' => $released ? 'PO đã gỡ Hold - kiểm tra và xác nhận đặt hàng' : 'PO đang Hold có cập nhật từ Sales',
                'message' => "Yêu cầu {$sor->code} (đơn " . ($sor->sale?->code ?? 'N/A') . ") đã được duyệt lại. {$message}",
                'link' => route('purchase-orders.show', $po->id),
                'icon' => $released ? 'fas fa-play-circle' : 'fas fa-pause-circle',
                'color' => $released ? 'green' : 'orange',
            ]);
        }
    }

    private function log(PurchaseOrder $po, string $action, string $description): void
    {
        try {
            ActivityLog::create([
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name ?? null,
                'action' => $action,
                'description' => $description,
                'subject_type' => PurchaseOrder::class,
                'subject_id' => $po->id,
            ]);
        } catch (\Exception $e) {
            Log::warning("Could not log {$action} for PO #{$po->id}: " . $e->getMessage());
        }
    }
}
