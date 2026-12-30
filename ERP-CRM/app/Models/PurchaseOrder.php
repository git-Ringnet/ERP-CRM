<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'code', 'cpq_number', 'quote_id', 'tradeup_id', 'supplier_id', 'supplier_quotation_id', 'sale_id', 'awaiting_so_link', 'order_date', 'expected_delivery',
        'actual_delivery', 'expected_arrival_date', 'manufacturer_release_date',
        'delivery_address', 'subtotal', 'discount_percent', 'discount_amount',
        'shipping_cost', 'other_cost', 'vat_percent', 'vat_amount', 'total', 'paid_amount',
        'debt_amount', 'payment_status', 'payment_terms',
        'status', 'awaiting_revision', 'revision_previous_status', 'revision_sale_order_request_ids', 'revision_snapshot', 'is_hold', 'hold_reason', 'hold_sale_cancel_request_id', 'note', 'created_by', 'approved_by', 'approved_at', 'sent_at', 'confirmed_at',
        'currency_id', 'price_currency', 'exchange_rate', 'usd_rate', 'total_foreign',
        'paid_amount_foreign', 'debt_amount_foreign',
    ];

    protected $casts = [
        'order_date' => 'date',
        'expected_delivery' => 'date',
        'actual_delivery' => 'date',
        'expected_arrival_date' => 'date',
        'manufacturer_release_date' => 'date',
        'is_hold' => 'boolean',
        'awaiting_revision' => 'boolean',
        'revision_snapshot' => 'array',
        'awaiting_so_link' => 'boolean',
        'revision_sale_order_request_ids' => 'array',
        'subtotal' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'other_cost' => 'decimal:2',
        'vat_percent' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'debt_amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'sent_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'exchange_rate' => 'decimal:6',
        'usd_rate' => 'decimal:6',
        'total_foreign' => 'decimal:4',
        'paid_amount_foreign' => 'decimal:4',
        'debt_amount_foreign' => 'decimal:4',
    ];

    /**
     * PO đặt trước khi chưa có SO/P&L: chặn xuất hàng cho tới khi liên kết SO có P&L đã duyệt.
     */
    public function isExportBlocked(): bool
    {
        if (!$this->awaiting_so_link || $this->status === 'cancelled') {
            return false;
        }

        return !($this->sale && $this->sale->pl_status === 'approved');
    }

    /**
     * ID các phiếu nhập kho thuộc PO đang bị chặn xuất hàng.
     *
     * @return int[]
     */
    public static function exportBlockedImportIds(): array
    {
        $blockedPoIds = static::with('sale:id,pl_status')
            ->where('awaiting_so_link', true)
            ->where('status', '!=', 'cancelled')
            ->get()
            ->filter(fn (PurchaseOrder $po) => $po->isExportBlocked())
            ->pluck('id');

        if ($blockedPoIds->isEmpty()) {
            return [];
        }

        return Import::where('reference_type', 'purchase_order')
            ->whereIn('reference_id', $blockedPoIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /**
     * Resolve Quote ID from input; defaults to 'Newbuy' for pure Newbuy items when left blank.
     */
    public static function resolveQuoteId(array $validated, $prItems = null): ?string
    {
        $quoteId = trim((string) ($validated['quote_id'] ?? ''));
        if ($quoteId !== '') {
            return $quoteId;
        }

        if ($prItems && $prItems->isNotEmpty()) {
            $hasSpecial = $prItems->contains(function ($item) {
                $dealItemType = strtolower((string) ($item->saleItem?->deal_item_type ?? ''));
                $dealType = strtolower((string) ($item->saleOrderRequest?->sale?->deal_type ?? ''));
                return in_array($dealItemType, ['renewal', 'coterm', 'trade_up'], true)
                    || in_array($dealType, ['renewal', 'coterm', 'trade_up'], true);
            });
            if (!$hasSpecial) {
                return 'Newbuy';
            }
        }

        return null;
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function supplierQuotation(): BelongsTo
    {
        return $this->belongsTo(SupplierQuotation::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function supplierPaymentHistories(): HasMany
    {
        return $this->hasMany(SupplierPaymentHistory::class);
    }

    public function imports(): HasMany
    {
        return $this->hasMany(Import::class, 'reference_id')
            ->where('reference_type', 'purchase_order');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Chỉ hủy PO (trả về Sales) khi hàng chưa về. Từ "Đang về" trở đi hàng đã/đang
     * giao, hủy sẽ làm phần đã nhập kho bị tính là chưa đặt và có thể bị đặt trùng.
     */
    public const CANCELLABLE_STATUSES = ['draft', 'pending_approval', 'approved', 'sent', 'confirmed'];

    public function canBeCancelled(): bool
    {
        return in_array($this->status, self::CANCELLABLE_STATUSES, true);
    }

    public function canEdit(): bool
    {
        return !in_array($this->status, ['received', 'cancelled'], true);
    }

    public function canSubmitApproval(): bool
    {
        return $this->status === 'draft';
    }

    public function canApproveOrReject(): bool
    {
        return $this->status === 'pending_approval' && !$this->is_hold;
    }

    public function canReturnToNeedsOrdering(): bool
    {
        // Đang Hold chờ Sales sửa: yêu cầu còn ở Sales, chưa quay lại Gom đơn được
        if ($this->awaiting_revision) {
            return false;
        }

        if (!in_array($this->status, ['draft', 'pending_approval', 'approved', 'sent', 'confirmed'], true)) {
            return false;
        }

        if ($this->items->contains(fn ($i) => (float) $i->received_quantity > 0 || in_array($i->status, ['shipping', 'received'], true))) {
            return false;
        }

        $hasImports = isset($this->imports_count)
            ? $this->imports_count > 0
            : ($this->relationLoaded('imports') ? $this->imports->isNotEmpty() : $this->imports()->exists());

        if ($hasImports) {
            return false;
        }

        return (float) $this->paid_amount <= 0;
    }

    /**
     * Sau khi xóa dòng / giảm số lượng: nếu mọi dòng còn lại đã nhận đủ thì chuyển PO sang "Đã nhận"
     * (không thì PO kẹt ở "Về một phần" vì không còn gì để bấm nhận).
     *
     * @return bool PO vừa được chuyển sang "Đã nhận"
     */
    public function markReceivedIfComplete(): bool
    {
        if (!in_array($this->status, ['approved', 'sent', 'confirmed', 'shipping', 'partial_received'], true)) {
            return false;
        }

        $items = $this->items()->get()->where('status', '!=', 'cancelled');
        if ($items->isEmpty()
            || !$items->every(fn ($i) => $i->status === 'received' || (float) $i->received_quantity >= (float) $i->quantity)) {
            return false;
        }

        return $this->update([
            'status' => 'received',
            'actual_delivery' => $this->actual_delivery ?? now(),
        ]);
    }

    public function canShip(): bool
    {
        return in_array($this->status, ['approved', 'shipping', 'partial_received'], true)
            && !$this->holdBlocksShipping()
            && $this->items->contains(fn ($i) => $i->status === 'ordered');
    }

    /** PO đang Hold: phải gỡ Hold (hoặc chờ Sales sửa xong) trước khi hàng chuyển sang "Đang về". */
    public function holdBlocksShipping(): bool
    {
        return $this->is_hold && in_array($this->status, ['pending_approval', 'approved'], true);
    }

    public function canConfirmReceived(): bool
    {
        return in_array($this->status, ['approved', 'shipping', 'partial_received'], true)
            && $this->items->contains(fn ($i) => $i->status === 'shipping');
    }

    /**
     * Hiện nút "Nhận hết" khi PO đang ở trạng thái Đang về / Về một phần và vẫn còn sản phẩm chưa nhận
     * không nằm trong nhóm Đang về (tránh trùng chức năng với nút "Xác nhận nhận hàng" khi tất cả SP còn lại đã Đang về).
     */
    public function canReceiveAll(): bool
    {
        return in_array($this->status, ['shipping', 'partial_received'], true)
            && $this->items->contains(fn ($i) => $i->remaining_quantity > 0 && $i->status !== 'shipping');
    }

    /**
     * Chỉ Hold được ở "Chờ duyệt" và "Đã đặt"; từ "Đang về" trở đi chỉ còn gỡ Hold cho PO
     * đã Hold từ trước. PO đang chờ Sales sửa thì không gỡ tay (tự gỡ khi yêu cầu
     * được duyệt lại), trừ khi không còn yêu cầu nào để chờ.
     */
    public function canToggleHold(): bool
    {
        if ($this->status === 'pending_approval') {
            return !$this->awaiting_revision
                || app(\App\Services\PurchaseOrderHoldService::class)->waitingRequests($this)->isEmpty();
        }

        return $this->status === 'approved'
            || ($this->is_hold && in_array($this->status, ['shipping', 'partial_received'], true));
    }

    /**
     * PO "Chờ duyệt" / "Đã đặt" (hàng chưa đi) gom từ yêu cầu đặt hàng: SO sai BOM thì Hold trả về
     * Sales, giữ PO và số PO đã chốt với hãng.
     */
    public function holdReturnsToSales(): bool
    {
        return in_array($this->status, ['pending_approval', 'approved'], true)
            && $this->items->contains(fn ($i) => $i->sale_order_request_item_id !== null)
            && !$this->items->contains(fn ($i) => (float) $i->received_quantity > 0 || in_array($i->status, ['shipping', 'received'], true));
    }

    /** PO "Chờ duyệt": team đã chốt dùng Hold thay cho Hủy PO. PO "Đã đặt" vẫn hủy được. */
    public function holdReplacesCancel(): bool
    {
        return $this->status === 'pending_approval' && $this->holdReturnsToSales();
    }

    /** PO từng "Đã đặt", Hold để sửa rồi về "Chờ duyệt": phải báo lại hãng và xác nhận đặt lại. */
    public function wasOrderedBeforeHold(): bool
    {
        return $this->status === 'pending_approval' && $this->revision_previous_status === 'approved';
    }

    /** Lọc trạng thái ở danh sách PO: "hold" là PO đang Hold, "Chờ duyệt" không gồm PO đang Hold. */
    public function scopeListStatus($query, string $status)
    {
        if ($status === 'hold') {
            return $query->where('is_hold', true)->whereNotIn('status', ['received', 'cancelled']);
        }

        return $query->where('status', $status)
            ->when($status === 'pending_approval', fn ($q) => $q->where('is_hold', false));
    }

    /** Đuôi gắn vào mã PO đã hủy để mã gốc được dùng lại cho PO mới. */
    public const CANCELLED_CODE_SUFFIX = '-HUY';

    /**
     * Đổi mã PO đã hủy sang "<mã>-HUY" (trùng thì -HUY2, -HUY3...) để giải phóng
     * mã gốc: số PO đã chốt với hãng đặt lại được cho PO mới mà không phải xóa PO cũ.
     * Chỉ gán, chưa lưu.
     */
    public function releaseCodeForReuse(): void
    {
        $code = (string) $this->code;
        if ($code === '' || $this->hasDraftCode() || preg_match('/' . preg_quote(self::CANCELLED_CODE_SUFFIX, '/') . '\d*$/u', $code)) {
            return;
        }

        $base = $code . self::CANCELLED_CODE_SUFFIX;
        $newCode = $base;
        $i = 2;
        while (self::where('code', $newCode)->where('id', '!=', $this->id)->exists()) {
            $newCode = $base . $i++;
        }

        $this->code = $newCode;
    }

    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'draft' => 'Chờ đặt',
            'pending_approval' => 'Chờ duyệt',
            'approved' => 'Đã đặt',
            'shipping' => 'Đang về',
            'partial_received' => 'Đang về (một phần)',
            'received' => 'Đã về – đủ hàng',
            'cancelled' => 'Đã hủy',
            default => $this->status
        };
    }

    public function getPaymentTermsLabelAttribute(): string
    {
        return match($this->payment_terms) {
            'immediate' => 'Thanh toán ngay',
            'cod' => 'COD - Thanh toán khi nhận hàng',
            'net15' => 'Net 15 - Thanh toán trong 15 ngày',
            'net30' => 'Net 30 - Thanh toán trong 30 ngày',
            'net45' => 'Net 45 - Thanh toán trong 45 ngày',
            'net60' => 'Net 60 - Thanh toán trong 60 ngày',
            default => $this->payment_terms
        };
    }

    /** Đơn nháp mang số riêng "NHAP-<số>", số PO chính thức chỉ cấp khi xác nhận tạo PO / gửi duyệt. */
    public const DRAFT_CODE_PREFIX = 'NHAP-';

    public static function generateDraftCode(): string
    {
        $number = (int) self::max('id') + 1;
        while (self::where('code', self::DRAFT_CODE_PREFIX . $number)->exists()) {
            $number++;
        }

        return self::DRAFT_CODE_PREFIX . $number;
    }

    public function hasDraftCode(): bool
    {
        return str_starts_with((string) $this->code, self::DRAFT_CODE_PREFIX);
    }

    /**
     * Cấp số PO chính thức khi đơn nháp được xác nhận, theo năm xác nhận. Lúc này mới tính là tạo PO nên
     * ngày PO là ngày xác nhận, tỷ giá USD lấy lại theo ngày đó (cần calculateTotals() sau khi gọi).
     * Giữ nguyên số và ngày đã có (PO Team tự nhập số, PO bị từ chối gửi duyệt lại), trừ số của năm trước
     * mà PO chưa từng đặt với hãng. Chỉ gán, chưa lưu.
     */
    public function assignOfficialCode(): void
    {
        $isPastYear = preg_match('/^\d+\/(\d{4})\/TH\b/u', (string) $this->code, $m)
            && (int) $m[1] < now()->year
            && $this->revision_previous_status !== 'approved';

        if ($this->hasDraftCode() || $isPastYear) {
            $this->code = self::generateCode($this->supplier?->name);
            if (!$this->order_date?->isToday()) {
                $this->order_date = now()->startOfDay();
                $this->resetUsdRate();
            }
        }
    }

    /** Từ năm này, số của PO đã hủy được cấp lại cho PO tạo sau đó. Các năm trước giữ cách đánh số cũ. */
    private const REUSE_CANCELLED_FROM_YEAR = 2027;

    public static function generateCode($supplierName = null): string
    {
        $year = now()->format('Y');
        $suffix = $supplierName ? '-' . trim($supplierName) : '';
        $tail = "/{$year}/TH{$suffix}";

        // Mã PO có thể được nhập tự do, nên chỉ lấy số thứ tự từ các mã đúng
        // mẫu "NNNN/YYYY/TH-Hãng" và bỏ qua mã nhập tay khác mẫu. Mã PO đã hủy
        // ("...-HUY") vẫn tính là số đã dùng khi lấy số mới; từ 2027 thì số đã hủy
        // nhỏ nhất đang trống được cấp lại trước.
        $escapedTail = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $tail);
        $pattern = '/^(\d+)' . preg_quote($tail, '/') . '(' . preg_quote(self::CANCELLED_CODE_SUFFIX, '/') . '\d*)?$/u';
        $used = [];
        $cancelled = [];
        foreach (self::where('code', 'like', '%' . $escapedTail . '%')->pluck('code') as $existing) {
            if (preg_match($pattern, $existing, $m)) {
                isset($m[2]) ? $cancelled[] = (int) $m[1] : $used[] = (int) $m[1];
            }
        }

        $number = max([0, ...$used, ...$cancelled]) + 1;
        if ((int) $year >= self::REUSE_CANCELLED_FROM_YEAR && $free = array_diff($cancelled, $used)) {
            $number = min($free);
        }

        // Tránh trùng với mã đã được nhập tay trước đó
        do {
            $code = str_pad($number, 4, '0', STR_PAD_LEFT) . $tail;
            $number++;
        } while (self::where('code', $code)->exists());

        return $code;
    }

    /** Thuế VAT của PO: cộng VAT từng dòng sau chiết khấu, không tính trên phí vận chuyển / chi phí khác */
    public function calculateVat(): float
    {
        return round($this->items->sum(fn ($item) => $item->vatFor((float) $this->discount_percent)), 2);
    }

    /** Tổng PO chưa VAT theo loại tiền của PO */
    public function totalBeforeVat(): float
    {
        return round((float) $this->subtotal - (float) $this->discount_amount + (float) $this->shipping_cost + (float) $this->other_cost, 2);
    }

    /** Tổng PO gồm VAT theo loại tiền của PO */
    public function totalWithVat(): float
    {
        return round($this->totalBeforeVat() + (float) $this->vat_amount, 2);
    }

    public function calculateTotals(): void
    {
        $this->subtotal = round($this->items->sum('total'), 2);
        $this->discount_amount = round($this->subtotal * ($this->discount_percent / 100), 2);
        
        // VAT lưu riêng (theo loại tiền của PO). total / total_foreign luôn là giá CHƯA VAT để danh sách,
        // khung tổng, báo cáo và công nợ dùng; giá gồm VAT chỉ hiện trong chi tiết PO (totalWithVat)
        $this->vat_amount = $this->calculateVat();
        
        $beforeVat = ($this->subtotal - $this->discount_amount) + $this->shipping_cost + $this->other_cost;
        $finalTotal = round($beforeVat, 2);

        // Chốt loại tiền và tỷ giá USD theo ngày tạo PO (giữ nguyên nếu đã chốt)
        $isVnd = $this->isVndPriced();
        $this->price_currency = $isVnd ? 'VND' : ($this->resolvedCurrency()?->code ?? 'USD');
        $usdRate = $this->usdRate();

        if ($isVnd) {
            // PO đặt hàng trong nước định giá bằng VND: giữ nguyên VND, không quy đổi
            $this->currency_id = Currency::getBaseCurrencyId() ?: $this->currency_id;
            $this->exchange_rate = 1;
            $this->total = $finalTotal;
            $this->total_foreign = null;
            return;
        }

        $currency = $this->resolvedCurrency();
        $this->currency_id = $currency?->id ?? $this->currency_id;
        // PO USD quy đổi theo tỷ giá kế toán tại ngày tạo PO; ngoại tệ khác giữ tỷ giá riêng của loại tiền đó
        $this->exchange_rate = $currency?->code === 'USD' ? $usdRate : $this->resolvedExchangeRate();
        $this->total_foreign = $finalTotal;
        $this->total = round($finalTotal * $this->exchange_rate, 2);
    }

    /**
     * Tỷ giá USD của PO: tỷ giá đã chốt trên PO, chưa chốt thì lấy tỷ giá kế toán áp dụng tại ngày tạo PO
     * (tuần chưa cấu hình thì lấy tuần liền trước). Chỉ gán, chưa lưu.
     */
    public function usdRate(): float
    {
        if ((float) $this->usd_rate > 0) {
            return (float) $this->usd_rate;
        }

        $rate = ExchangeRatePeriod::usdRateFor($this->order_date ?? now())
            ?? ((float) $this->exchange_rate > 1 ? (float) $this->exchange_rate : (float) self::DEFAULT_USD_RATE);
        $this->usd_rate = $rate;

        return $rate;
    }

    /** Bỏ tỷ giá đã chốt để lần tính tổng sau lấy lại tỷ giá theo ngày tạo PO (đổi ngày / đổi loại tiền) */
    public function resetUsdRate(): void
    {
        $this->usd_rate = null;
    }

    /**
     * Giá trị PO dùng cho các khung tổng: PO mua bằng VND hay ngoại tệ, số tiền VND, số tiền quy ra USD
     * theo tỷ giá của chính PO đó (không cộng dồn rồi mới quy đổi).
     *
     * @return array{is_vnd: bool, vnd: float, usd: float}
     */
    public function valueAmounts(): array
    {
        $usdRate = $this->usdRate();
        if ($this->isVndPriced()) {
            $vnd = (float) $this->total;

            return ['is_vnd' => true, 'vnd' => $vnd, 'usd' => $usdRate > 0 ? $vnd / $usdRate : 0.0];
        }

        $fx = (float) $this->exchange_rate;
        $foreign = $this->total_foreign !== null
            ? (float) $this->total_foreign
            : ($fx > 1 ? (float) $this->total / $fx : (float) $this->total);
        $vnd = $fx > 1 ? $foreign * $fx : $foreign * $usdRate;
        $isUsd = ($this->resolvedCurrency()?->code ?? 'USD') === 'USD';

        return ['is_vnd' => false, 'vnd' => $vnd, 'usd' => $isUsd ? $foreign : ($usdRate > 0 ? $vnd / $usdRate : 0.0)];
    }

    /**
     * Cộng các khung tổng giá trị PO: mua bằng VND, mua bằng USD, tổng quy ra USD và VND.
     *
     * @param iterable<PurchaseOrder> $orders
     */
    public static function summarizeValues(iterable $orders): array
    {
        $sum = ['vnd' => 0.0, 'vnd_count' => 0, 'vnd_in_usd' => 0.0, 'usd' => 0.0, 'usd_count' => 0, 'usd_in_vnd' => 0.0, 'total_usd' => 0.0, 'total_vnd' => 0.0];
        foreach ($orders as $po) {
            $v = $po->valueAmounts();
            if ($v['is_vnd']) {
                $sum['vnd'] += $v['vnd'];
                $sum['vnd_in_usd'] += $v['usd'];
                $sum['vnd_count']++;
            } else {
                $sum['usd'] += $v['usd'];
                $sum['usd_in_vnd'] += $v['vnd'];
                $sum['usd_count']++;
            }
            $sum['total_usd'] += $v['usd'];
            $sum['total_vnd'] += $v['vnd'];
        }

        return $sum;
    }

    /**
     * Biểu thức SQL giá trị PO quy ra USD, cùng cách tính với valueAmounts(): PO VND chia tỷ giá USD của PO,
     * PO ngoại tệ lấy tổng ngoại tệ (PO cũ lưu nhầm VND tỷ giá 1 thì tổng chính là số USD).
     */
    public static function usdAmountSql(string $table = 'purchase_orders'): string
    {
        $t = $table . '.';

        return "(CASE WHEN {$t}price_currency = 'VND' THEN {$t}total / NULLIF({$t}usd_rate, 0)"
            . " WHEN {$t}total_foreign IS NOT NULL THEN {$t}total_foreign"
            . " WHEN {$t}exchange_rate > 1 THEN {$t}total / {$t}exchange_rate"
            . " ELSE {$t}total END)";
    }

    /** Biểu thức SQL giá trị PO bằng VND, cùng cách tính với valueAmounts() */
    public static function vndAmountSql(string $table = 'purchase_orders'): string
    {
        $t = $table . '.';

        return "(CASE WHEN {$t}price_currency = 'VND' OR {$t}exchange_rate > 1 THEN {$t}total"
            . " ELSE COALESCE({$t}total_foreign, {$t}total) * COALESCE({$t}usd_rate, " . self::DEFAULT_USD_RATE . ") END)";
    }

    /** Cột cần nạp để tính khung tổng giá trị (kèm đơn giá dòng cho PO chưa chốt loại tiền) */
    public const VALUE_COLUMNS = ['id', 'status', 'order_date', 'currency_id', 'price_currency', 'exchange_rate', 'usd_rate', 'total', 'total_foreign'];

    /** Ngưỡng đơn giá phân biệt PO cũ lưu VND thật với PO cũ lưu nhầm VND nhưng giá là USD */
    public const VND_PRICED_THRESHOLD = 100000;
    public const VND_MIN_UNIT_PRICE = 1000;
    public const DEFAULT_USD_RATE = 25000;

    protected static ?Currency $usdCurrencyCache = null;

    public static function usdCurrency(): ?Currency
    {
        return static::$usdCurrencyCache ??= Currency::where('code', 'USD')->first();
    }

    /**
     * Tỷ giá dùng cho một loại tiền: tỷ giá truyền vào nếu hợp lệ, nếu không thì tỷ giá đang cài của chính loại tiền đó.
     */
    public static function rateForCurrency(?Currency $currency, $rate = null): float
    {
        if (!$currency || $currency->is_base) {
            return 1.0;
        }
        if ((float) $rate > 1) {
            return (float) $rate;
        }
        if ((float) $currency->exchange_rate > 1) {
            return (float) $currency->exchange_rate;
        }
        return $currency->code === 'USD' ? (float) self::DEFAULT_USD_RATE : 1.0;
    }

    /**
     * PO định giá bằng VND thật (đặt hàng trong nước).
     * PO mới mặc định USD; PO cũ lưu tiền tệ VND, tỷ giá 1 nhưng giá trị nhỏ (< 100.000) là giá USD lưu nhầm -> coi là USD.
     */
    public function isVndPriced(): bool
    {
        // Loại tiền PO Team đã chọn khi nhập giá
        if ($this->price_currency) {
            return $this->price_currency === 'VND';
        }

        $baseId = Currency::getBaseCurrencyId();
        if ($this->currency_id && $this->currency_id != $baseId) {
            return false;
        }
        if ((float) $this->exchange_rate > 1) {
            return false;
        }
        // Dựa vào đơn giá (không dựa vào tổng: PO USD lớn có thể > 100.000):
        // giá VND có dòng >= 100.000 và mọi dòng >= 1.000; giá USD luôn có dòng < 100.000 hoặc dòng lẻ < 1.000
        $prices = ($this->relationLoaded('items') ? $this->items->pluck('unit_price') : $this->items()->pluck('unit_price'))
            ->map(fn($v) => (float) $v)
            ->filter(fn($v) => $v > 0);
        if ($prices->isEmpty()) {
            return false;
        }
        return $prices->max() >= self::VND_PRICED_THRESHOLD && $prices->min() >= self::VND_MIN_UNIT_PRICE;
    }

    /** Loại tiền thực tế của PO (VND với PO trong nước, còn lại là tiền ngoại tệ đã chọn, mặc định USD) */
    public function resolvedCurrency(): ?Currency
    {
        if ($this->isVndPriced()) {
            return Currency::find(Currency::getBaseCurrencyId());
        }
        $currency = $this->currency_id ? ($this->relationLoaded('currency') ? $this->currency : Currency::find($this->currency_id)) : null;
        if ($currency && !$currency->is_base) {
            return $currency;
        }
        return static::usdCurrency();
    }

    public function resolvedExchangeRate(): float
    {
        if ($this->isVndPriced()) {
            return 1.0;
        }
        $currency = $this->resolvedCurrency();
        // Tỷ giá đã lưu chỉ dùng khi PO đang lưu đúng loại tiền đó
        $storedRate = ($currency && $currency->id == $this->currency_id) || (float) $this->exchange_rate > 1 ? $this->exchange_rate : null;
        return static::rateForCurrency($currency, $storedRate);
    }

    /** Thông tin hiển thị tiền tệ dùng chung cho trang chi tiết / in PO */
    public function currencyDisplay(): array
    {
        $isForeign = !$this->isVndPriced();
        $currency = $this->resolvedCurrency();
        return [
            'is_foreign' => $isForeign,
            'currency' => $currency,
            'rate' => $isForeign ? $this->resolvedExchangeRate() : 1.0,
            'decimals' => $isForeign ? 2 : 0,
            'symbol' => $isForeign ? (($currency?->code ?? 'USD') === 'USD' ? '$' : ($currency->symbol ?: $currency->code)) : 'đ',
            'code' => $currency?->code ?? ($isForeign ? 'USD' : 'VND'),
        ];
    }

    /**
     * Update debt amount and payment status
     */
    public function updateDebt(): void
    {
        $this->debt_amount = $this->total - $this->paid_amount;
        
        // Update foreign debt if applicable
        if ($this->exchange_rate > 0) {
            $this->debt_amount_foreign = $this->total_foreign - $this->paid_amount_foreign;
        }

        if ($this->paid_amount <= 0) {
            $this->payment_status = 'unpaid';
        } elseif ($this->paid_amount >= $this->total) {
            $this->payment_status = 'paid';
        } else {
            $this->payment_status = 'partial';
        }
    }

    /**
     * Get payment status label
     */
    public function getPaymentStatusLabelAttribute(): string
    {
        return match($this->payment_status) {
            'unpaid' => 'Chưa thanh toán',
            'partial' => 'Thanh toán một phần',
            'paid' => 'Đã thanh toán',
            default => 'Chưa thanh toán',
        };
    }

    /**
     * Get payment status color class
     */
    public function getPaymentStatusColorAttribute(): string
    {
        return match($this->payment_status) {
            'unpaid' => 'bg-red-100 text-red-800',
            'partial' => 'bg-yellow-100 text-yellow-800',
            'paid' => 'bg-green-100 text-green-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * Get status color class for dashboard display
     */
    public function getStatusColorAttribute(): string
    {
        if ($this->is_hold) {
            return 'bg-orange-100 text-orange-800';
        }

        return match($this->status) {
            'draft' => 'bg-yellow-100 text-yellow-800',
            'pending_approval' => 'bg-yellow-100 text-yellow-800',
            'approved' => 'bg-blue-100 text-blue-800',
            'shipping' => 'bg-purple-100 text-purple-800',
            'partial_received' => 'bg-purple-100 text-purple-800',
            'received' => 'bg-green-100 text-green-800',
            'cancelled' => 'bg-red-100 text-red-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * Lấy danh sách mã SO liên quan
     */
    public function getLinkedSoCodesAttribute(): string
    {
        $codes = $this->items->map(function($item) {
            return $item->saleOrderRequestItem->saleOrderRequest->sale->code ?? null;
        })->filter()->unique();

        return $codes->isEmpty() ? ($this->sale->code ?? 'N/A') : $codes->implode(', ');
    }

    /**
     * BS 13: các SO liên kết với PO (qua dòng yêu cầu đặt hàng) - để PO Team mở SO
     */
    public function getLinkedSalesAttribute(): \Illuminate\Support\Collection
    {
        $sales = $this->items->map(fn ($item) => $item->saleOrderRequestItem->saleOrderRequest->sale ?? null)
            ->filter()
            ->unique('id')
            ->values();

        return $sales->isEmpty() && $this->sale ? collect([$this->sale]) : $sales;
    }

    /**
     * BS 13: phân loại sản phẩm lấy từ dòng SO / P&L liên kết (deal_item_type)
     */
    public function getLinkedDealItemTypesAttribute(): \Illuminate\Support\Collection
    {
        return $this->items->map(function ($item) {
            $requestItem = $item->saleOrderRequestItem;

            return $requestItem?->saleItem?->deal_item_type
                ?: ($requestItem?->saleOrderRequest?->sale?->is_license_vnet ? 'license_vnet' : null);
        })->filter()->unique()->values();
    }

    /**
     * Lấy danh sách nhân viên Sales liên quan
     */
    public function getLinkedSalespersonNamesAttribute(): string
    {
        $names = $this->items->map(function($item) {
            return $item->saleOrderRequestItem->saleOrderRequest->creator->name 
                ?? ($item->saleOrderRequestItem->saleOrderRequest->sale->user->name ?? null);
        })->filter()->unique();

        return $names->isEmpty() ? ($this->sale->user->name ?? $this->creator->name ?? 'N/A') : $names->implode(', ');
    }

    /**
     * Lấy danh sách Partner (Customer Name) liên quan
     */
    public function getLinkedPartnerNamesAttribute(): string
    {
        $partners = $this->items->map(function($item) {
            return $item->saleOrderRequestItem->saleOrderRequest->sale->customer_name ?? ($item->saleOrderRequestItem->si_name ?? null);
        })->filter()->unique();

        return $partners->isEmpty() ? ($this->sale->customer_name ?? 'N/A') : $partners->implode(', ');
    }

    /**
     * Lấy danh sách End User (EU Name) liên quan
     */
    public function getLinkedEndUserNamesAttribute(): string
    {
        $endUsers = $this->items->map(function($item) {
            return $item->saleOrderRequestItem->eu_name_mst 
                ?? ($item->saleOrderRequestItem->saleOrderRequest->sale->eu_name 
                    ?? ($item->saleOrderRequestItem->saleOrderRequest->sale->project->eu_name_vi ?? null));
        })->filter()->unique();

        return $endUsers->isEmpty() 
            ? ($this->sale->eu_name ?? ($this->sale->project->eu_name_vi ?? ($this->sale->end_user ?? 'N/A'))) 
            : $endUsers->implode(', ');
    }

    /**
     * Scope: Lọc đơn mua hàng theo phân quyền (own / group / all) và phân nhóm người dùng.
     */
    public function scopeForUser($query, ?User $user = null)
    {
        $user = $user ?? auth()->user();
        if (!$user) {
            return $query;
        }

        if (
            $user->hasAnyRole(['super_admin', 'admin', 'director', 'accountant', 'order_management'])
            || $user->can('view_all_purchase_orders')
            || $user->can('view_all_sales')
            || $user->can('approve_purchase_orders')
        ) {
            return $query;
        }

        if ($user->can('view_group_purchase_orders') || $user->hasRole('sales_manager') || $user->leadingGroups()->where('status', 'active')->exists()) {
            $managedIds = $user->getLeadGroupMemberIds();
            return $query->where(function ($q) use ($managedIds) {
                $q->whereIn('created_by', $managedIds)
                  ->orWhereHas('sale', fn($sQ) => $sQ->whereIn('user_id', $managedIds))
                  ->orWhereHas('items.saleOrderRequestItem.saleOrderRequest.sale', fn($sQ) => $sQ->whereIn('user_id', $managedIds));
            });
        }

        if ($user->can('view_own_purchase_orders') || $user->can('view_purchase_orders')) {
            return $query->where(function ($q) use ($user) {
                $q->where('created_by', $user->id)
                  ->orWhereHas('sale', fn($sQ) => $sQ->where('user_id', $user->id))
                  ->orWhereHas('items.saleOrderRequestItem.saleOrderRequest.sale', fn($sQ) => $sQ->where('user_id', $user->id));
            });
        }

        return $query->whereRaw('1 = 0');
    }
}

