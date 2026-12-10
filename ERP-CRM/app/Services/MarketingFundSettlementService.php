<?php

namespace App\Services;

use App\Models\MarketingEvent;
use App\Models\MarketingSupplierFund;
use App\Models\MarketingSupplierTransaction;

/**
 * Chốt sổ Quỹ Hãng / Quỹ Công đoàn khi nghiệm thu sự kiện Marketing.
 *
 * Mỗi dòng "Thực tế chi trả" của nghiệm thu được gắn với một quỹ. Quỹ chỉ bị trừ phần
 * còn thiếu = thực tế chi trả - phần đã trừ qua Ticket Payment của chính sự kiện đó,
 * nên không bao giờ trừ trùng. Gọi lại nhiều lần vẫn ra cùng kết quả: bút toán quyết toán
 * cũ được hoàn lại rồi tính lại từ đầu (dùng khi sửa nghiệm thu hoặc ticket thanh toán sau).
 *
 * Phải gọi bên trong DB transaction.
 */
class MarketingFundSettlementService
{
    /**
     * @return array<int, array{fund: string, amount: float}> các khoản đã trừ quỹ lần này
     */
    public function settle(MarketingEvent $event, ?int $userId = null): array
    {
        $userId = $userId ?? auth()->id();

        // 1. Hoàn lại bút toán quyết toán cũ của sự kiện
        $oldEntries = MarketingSupplierTransaction::where('marketing_event_id', $event->id)
            ->where('type', 'expense')
            ->whereNull('marketing_request_id')
            ->where('note', 'like', MarketingSupplierTransaction::SETTLEMENT_PREFIX . '%')
            ->lockForUpdate()
            ->get();

        foreach ($oldEntries as $entry) {
            $fund = $entry->marketing_supplier_fund_id
                ? MarketingSupplierFund::lockForUpdate()->find($entry->marketing_supplier_fund_id)
                : null;
            if ($fund) {
                $fund->used_amount = (float) $fund->used_amount - (float) $entry->amount;
                $fund->remaining_amount = (float) $fund->amount - (float) $fund->used_amount;
                $fund->save();
            }
            $entry->delete();
        }

        if (!$event->isCompleted()) {
            return [];
        }

        // 2. Tổng thực tế chi trả theo từng quỹ
        $targets = [];
        foreach ((array) ($event->actual_funding_sources ?? []) as $src) {
            $fundId = !empty($src['fund_id']) ? (int) $src['fund_id'] : null;
            $amount = (float) ($src['actual_amount'] ?? 0);
            if ($fundId && $amount > 0) {
                $targets[$fundId] = ($targets[$fundId] ?? 0) + $amount;
            }
        }

        // 3. Trừ phần còn thiếu sau khi đã trừ qua ticket
        $applied = [];
        foreach ($targets as $fundId => $target) {
            $fund = MarketingSupplierFund::lockForUpdate()->find($fundId);
            if (!$fund) {
                continue;
            }

            $paidByTickets = (float) MarketingSupplierTransaction::where('marketing_event_id', $event->id)
                ->where('marketing_supplier_fund_id', $fundId)
                ->where('type', 'expense')
                ->whereNotNull('marketing_request_id')
                ->sum('amount');

            $need = round($target - $paidByTickets, 2);
            if ($need <= 0) {
                continue;
            }

            $fund->used_amount = (float) $fund->used_amount + $need;
            $fund->remaining_amount = (float) $fund->amount - (float) $fund->used_amount;
            $fund->save();

            $note = MarketingSupplierTransaction::SETTLEMENT_PREFIX
                . 'Sự kiện ' . $event->code . ' - ' . $event->title;
            if ($paidByTickets > 0) {
                $note .= ' (thực tế ' . number_format($target) . ' đ, đã trừ qua ticket ' . number_format($paidByTickets) . ' đ)';
            }

            MarketingSupplierTransaction::create([
                'supplier_id'                => $fund->supplier_id,
                'marketing_supplier_fund_id' => $fund->id,
                'marketing_event_id'         => $event->id,
                'marketing_request_id'       => null,
                'type'                       => 'expense',
                'amount'                     => $need,
                'note'                       => $note,
                'created_by'                 => $userId,
            ]);

            $applied[] = ['fund' => $fund->owner_name . ' - ' . $fund->name, 'amount' => $need];
        }

        return $applied;
    }
}
