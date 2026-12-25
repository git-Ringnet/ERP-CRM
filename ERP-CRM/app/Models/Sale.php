<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class Sale extends Model
{
    use HasFactory, LogsActivity;

    public $tempPaymentTerms;

    protected $fillable = [
        'code',
        'type',
        'project_id',
        'is_license_vnet',
        'trade_up_matrix',
        'ohf_cost_added',
        'is_fulfill',
        'customer_id',
        'end_user_id',
        'contact_id',
        'customer_name',
        'si_name_en',
        'si_pos_id',
        'eu_name',
        'eu_tax_code',
        'eu_address',
        'user_id',
        'secondary_user_id',
        'margin_beneficiary_id',
        'primary_margin_percent',
        'secondary_margin_percent',
        'date',
        'delivery_address',
        'subtotal',
        'discount',
        'vat',
        'vat_amount',
        'total',
        'cost',
        'margin',
        'margin_percent',
        'paid_amount',
        'debt_amount',
        'payment_status',
        'payment_due_date',
        'status',
        'note',
        'currency_id',
        'exchange_rate',
        'total_foreign',
        'paid_amount_foreign',
        'debt_amount_foreign',
        'pl_status',
        'current_approval_level',
        'pl_approved_at',
        'pl_submitted_at',
        'pl_approved_by',
        'invoice_date',
        'delivery_date',
        'payment_terms',
        'payment_term',
        'payment_term_type',
        'has_bank_guarantee',
        'bank_guarantee_note',
        'is_payment_exception',
        'payment_exception_file',
        'payment_exception_delegated_to',
        'return_undo_snapshot',
    ];

    protected $casts = [
        'date' => 'date',
        'return_undo_snapshot' => 'array',
        'invoice_date' => 'date',
        'delivery_date' => 'date',
        'payment_due_date' => 'date',
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'vat' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'cost' => 'decimal:2',
        'margin' => 'decimal:2',
        'margin_percent' => 'decimal:2',
        'primary_margin_percent' => 'decimal:2',
        'secondary_margin_percent' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'debt_amount' => 'decimal:2',
        'exchange_rate' => 'decimal:6',
        'total_foreign' => 'decimal:4',
        'paid_amount_foreign' => 'decimal:4',
        'debt_amount_foreign' => 'decimal:4',
        'pl_approved_at' => 'datetime',
        'pl_submitted_at' => 'datetime',
        'is_payment_exception' => 'boolean',
        'has_bank_guarantee' => 'boolean',
        'is_license_vnet' => 'boolean',
        'ohf_cost_added' => 'boolean',
        'is_fulfill' => 'boolean',
    ];

    protected static function booted()
    {
        // Đơn đã hủy là trạng thái cuối: các luồng mở lại / trả về P&L (BOD, Admin, PO Team, Hold PO...) không làm đơn sống lại
        static::updating(function ($sale) {
            if ($sale->getOriginal('status') === 'cancelled' && $sale->status !== 'cancelled') {
                \Illuminate\Support\Facades\Log::warning("Bỏ qua đổi trạng thái đơn đã hủy {$sale->code} sang {$sale->status}");
                $sale->status = 'cancelled';
                $sale->pl_status = $sale->getOriginal('pl_status');
            }
        });

        // Ghi nhận thời điểm gửi duyệt P&L (mọi luồng chuyển sang "Chờ duyệt")
        static::saving(function ($sale) {
            // EU nhập trên SO -> danh sách End User; không nhập thì lấy EU của dự án
            $euFields = ['eu_name', 'eu_tax_code', 'project_id'];
            if ($sale->isDirty($euFields) || !$sale->exists) {
                $eu = EndUser::syncFrom([
                    'name' => $sale->eu_name,
                    'tax_code' => $sale->eu_tax_code,
                    'address' => $sale->eu_address,
                    'created_by' => $sale->user_id,
                ]);
                $euId = $eu?->id;
                if (!$euId && $sale->project_id) {
                    $euId = Project::whereKey($sale->project_id)->value('end_user_id');
                }
                if ($euId || $sale->isDirty($euFields)) {
                    $sale->end_user_id = $euId;
                }
            }

            if ($sale->isDirty('pl_status') && $sale->pl_status === 'pending') {
                $sale->pl_submitted_at = now();
            }
        });

        static::saved(function ($sale) {
            $termsResynced = false;
            if ($sale->tempPaymentTerms !== null) {
                $sale->syncPaymentSchedules($sale->tempPaymentTerms);
                $sale->tempPaymentTerms = null;
                $termsResynced = true;
            }
            // Tổng giá trị đơn thay đổi -> số tiền từng đợt tính lại theo % điều khoản
            if ($sale->wasChanged('total')) {
                if (!$termsResynced) {
                    $sale->recalculatePaymentScheduleAmounts();
                }
                $sale->notifyPaymentTermsUpdated((float) $sale->getOriginal('total'));
            }
            if ($sale->wasChanged(['delivery_date', 'invoice_date', 'pl_status', 'pl_approved_at'])) {
                $sale->updateMilestoneDueDates();
            }
        });
    }

    /**
     * Generate sale code with format SO-{YYYY}-{000x}, resetting each year.
     */
    public static function generateSaleCode(): string
    {
        $year = date('Y');
        $prefix = 'SO-' . $year . '-';

        $codes = self::where('code', 'like', $prefix . '%')->pluck('code');
        $maxNumber = 0;

        foreach ($codes as $code) {
            if (preg_match('/^SO-' . $year . '-(\d+)/', $code, $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }

        return $prefix . str_pad($maxNumber + 1, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Relationship with SalePaymentSchedule
     */
    public function paymentSchedules()
    {
        return $this->hasMany(SalePaymentSchedule::class, 'sale_id')->orderBy('sort_order');
    }

    /**
     * Relationship with PaymentApprovalLog
     */
    public function paymentApprovalLogs()
    {
        return $this->hasMany(PaymentApprovalLog::class, 'sale_id')->orderBy('performed_at', 'desc');
    }

    public function paymentExceptionRequests()
    {
        return $this->hasMany(PaymentExceptionRequest::class, 'sale_id')->latest('id');
    }

    /** Vai trò BOD được duyệt ngoại lệ thanh toán. */
    public const PAYMENT_EXCEPTION_APPROVER_ROLES = ['director', 'super_admin', 'admin'];

    /**
     * Người được duyệt ngoại lệ thanh toán: BOD, người được BOD ủy quyền cho đơn, hoặc cho đúng đợt đó.
     * Sales phụ trách đơn không tự duyệt được mà gửi yêu cầu cho BOD.
     */
    public function canApprovePaymentException(?User $user, ?SalePaymentSchedule $schedule = null): bool
    {
        if (!$user) {
            return false;
        }

        return $user->hasAnyRole(self::PAYMENT_EXCEPTION_APPROVER_ROLES)
            || ($this->payment_exception_delegated_to && (int) $this->payment_exception_delegated_to === (int) $user->id)
            || ($schedule && $schedule->delegated_to_id && (int) $schedule->delegated_to_id === (int) $user->id);
    }

    /** Người được gửi yêu cầu duyệt ngoại lệ: Sales phụ trách / P.I.C phụ của đơn, quản lý Sales. */
    public function canRequestPaymentException(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return in_array((int) $user->id, array_map('intval', array_filter([$this->user_id, $this->secondary_user_id])), true)
            || $user->hasRole('sales_manager');
    }

    /** Người nhận thông báo khi có yêu cầu: Giám đốc, admin đang hoạt động và người được ủy quyền. */
    public function paymentExceptionApproverIds(?SalePaymentSchedule $schedule = null): array
    {
        $ids = User::where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->whereIn('slug', ['director', 'admin']))
            ->pluck('id')
            ->all();

        return array_values(array_unique(array_filter(array_map('intval', [
            ...$ids,
            $this->payment_exception_delegated_to,
            $schedule?->delegated_to_id,
        ]))));
    }

    public function paymentExceptionDelegatedTo()
    {
        return $this->belongsTo(User::class, 'payment_exception_delegated_to');
    }

    /**
     * Accessor for payment_terms (backward compatibility)
     */
    public function getPaymentTermsAttribute()
    {
        // Try getting from temp if not saved or empty relation
        if ($this->tempPaymentTerms !== null) {
            return $this->tempPaymentTerms;
        }

        $schedules = $this->paymentSchedules;
        if ($schedules->isEmpty()) {
            return [];
        }

        $milestones = [];
        foreach ($schedules as $index => $ms) {
            $timing = 'after_contract';
            if ($ms->trigger_type === 'ON_GOODS_DELIVERED') {
                $timing = 'after_delivery';
            } elseif ($ms->trigger_type === 'ON_INVOICE_ISSUED') {
                $timing = 'after_invoice';
            } elseif ($ms->trigger_type === 'ON_DELIVERY_NOTICE') {
                $timing = 'after_delivery_notice';
            } elseif ($ms->trigger_type === 'BEFORE_EXPORT') {
                $timing = 'before_export';
            }

            $requiredBefore = 'after_delivery';
            if ($ms->blocking_stage === 'BLOCK_PO_SEND') {
                $requiredBefore = 'before_order';
            } elseif ($ms->blocking_stage === 'BLOCK_WAREHOUSE_EXPORT') {
                $requiredBefore = 'before_export';
            }

            $oldStatus = 'unpaid';
            if ($ms->status === 'paid') {
                $oldStatus = 'paid';
            } elseif ($ms->status === 'partially_paid') {
                $oldStatus = 'partially_paid';
            } elseif ($ms->status === 'exception_approved') {
                if ($ms->blocking_stage === 'BLOCK_PO_SEND') {
                    $oldStatus = 'approved_preload';
                } else {
                    $oldStatus = 'approved_export_before_payment';
                }
            } elseif ($ms->status === 'overdue') {
                $oldStatus = 'overdue';
            } elseif (in_array($ms->status, ['waived', 'pending_finance'], true)) {
                // Giữ trạng thái khi form sửa đơn gửi lại lộ trình (tránh bị đưa về "Chưa thanh toán")
                $oldStatus = $ms->status;
            }

            $milestones[] = [
                'milestone_name' => $ms->milestone_name,
                'percentage' => $ms->percentage,
                'amount' => $ms->amount,
                'timing' => $timing,
                'required_before' => $requiredBefore,
                'is_blocking' => $ms->blocking_stage ? 'yes' : 'no',
                'required_docs' => $ms->required_docs ?? 'none',
                'status' => $oldStatus,
                'paid_amount' => (float) $ms->paid_amount,
                'due_days' => $ms->due_days,
                'due_date' => $ms->due_date ? $ms->due_date->format('Y-m-d') : null,
                'proof_file_path' => $ms->proof_file_path,
                'bod_approval_file_path' => $ms->bod_approval_file_path,
                'confirmed_by' => $ms->confirmed_by,
                'confirmed_at' => $ms->confirmed_at ? $ms->confirmed_at->toDateTimeString() : null,
                'delegated_to_id' => $ms->delegated_to_id,
            ];
        }

        return $milestones;
    }

    /**
     * Mutator for payment_terms (backward compatibility)
     */
    public function setPaymentTermsAttribute($value)
    {
        $this->tempPaymentTerms = is_string($value) ? json_decode($value, true) : $value;
    }

    /**
     * Get clean, readable payment term summary (e.g., '30% Advance + 70% Net 30', '100% Advance', '100% Net 30')
     */
    public function getPaymentTermSummaryAttribute()
    {
        // 1. From paymentSchedules relationship
        $schedules = $this->paymentSchedules;
        if ($schedules && $schedules->isNotEmpty()) {
            $parts = [];
            foreach ($schedules as $ms) {
                $pct = (float)$ms->percentage;
                $pctStr = ($pct == (int)$pct ? (int)$pct : number_format($pct, 1)) . '%';
                $name = $ms->milestone_name ?? '';

                $isAdvance = in_array($ms->trigger_type, ['ON_CONTRACT_SIGNED', 'CONTRACT_SIGNING']) 
                    || in_array($ms->blocking_stage, ['BLOCK_PO_SEND'])
                    || ($ms->due_days == 0 && in_array($ms->trigger_type, ['BEFORE_EXPORT']))
                    || (stripos($name, 'cọc') !== false || stripos($name, 'ứng') !== false || stripos($name, 'advance') !== false || stripos($name, 'deposit') !== false);

                if ($isAdvance) {
                    $parts[] = "{$pctStr} Advance";
                } elseif ($ms->due_days > 0) {
                    $parts[] = "{$pctStr} Net {$ms->due_days}";
                } elseif ($ms->due_days == 0 && in_array($ms->trigger_type, ['ON_GOODS_DELIVERED', 'ON_INVOICE_ISSUED'])) {
                    $parts[] = "{$pctStr} COD";
                } else {
                    $parts[] = "{$pctStr} " . ($name ?: 'Net 30');
                }
            }
            if (!empty($parts)) {
                return implode(' + ', $parts);
            }
        }

        // 2. From payment_terms array
        $milestones = $this->payment_terms;
        if (!empty($milestones) && is_array($milestones)) {
            $parts = [];
            foreach ($milestones as $ms) {
                $pct = (float)($ms['percentage'] ?? ($ms['percent'] ?? 0));
                $pctStr = ($pct == (int)$pct ? (int)$pct : number_format($pct, 1)) . '%';
                $timing = $ms['timing'] ?? 'after_contract';
                $dueDays = (int)($ms['due_days'] ?? ($ms['days'] ?? 0));
                $name = $ms['milestone_name'] ?? ($ms['label'] ?? '');

                if ($timing === 'after_contract' || stripos($name, 'cọc') !== false || stripos($name, 'ứng') !== false || stripos($name, 'advance') !== false) {
                    $parts[] = "{$pctStr} Advance";
                } elseif ($dueDays > 0) {
                    $parts[] = "{$pctStr} Net {$dueDays}";
                } elseif ($dueDays == 0 && ($timing === 'after_delivery' || $timing === 'after_invoice')) {
                    $parts[] = "{$pctStr} COD";
                } else {
                    $parts[] = "{$pctStr} " . ($name ?: 'Net 30');
                }
            }
            if (!empty($parts)) {
                return implode(' + ', $parts);
            }
        }

        // 3. From text field payment_term if specified
        if (!empty($this->payment_term)) {
            return trim($this->payment_term);
        }

        // 4. From payment_term_type
        if ($this->payment_term_type === 'prepaid_100') {
            return '100% Advance';
        } elseif ($this->payment_term_type === 'postpaid') {
            $days = $this->customer->debt_days ?? 30;
            return "100% Net {$days}";
        }

        // 5. Fallback from customer debt days
        if ($this->customer && $this->customer->debt_days) {
            return "100% Net {$this->customer->debt_days}";
        }

        return '100% Net 30';
    }

    /**
     * Get full payment term string including Bank Guarantee suffix if applicable
     */
    public function getPaymentTermFullAttribute()
    {
        $summary = $this->payment_term_summary;
        if ($this->has_bank_guarantee) {
            if (stripos($summary, 'guarantee') === false && stripos($summary, 'bảo lãnh') === false) {
                $summary .= ' with Bank Guarantee';
            }
        }
        return $summary;
    }

    /**
     * Note hiển thị ở danh sách: ghi chú của đơn bán (Sales ghi S/N, ngày Exp... vào đây),
     * đơn chưa có ghi chú thì lấy ghi chú trên Yêu cầu đặt hàng.
     */
    public function getListNoteAttribute(): ?string
    {
        $note = trim((string) $this->note);
        if ($note !== '') {
            return $note;
        }

        $requestNotes = $this->orderRequests
            ->pluck('note')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->implode("\n");

        return $requestNotes !== '' ? $requestNotes : null;
    }

    /**
     * Check if an EU value is an empty or placeholder value (N/A, na, none, -, etc.)
     */
    public static function isPlaceholderEu(?string $val): bool
    {
        if ($val === null) {
            return true;
        }
        $v = mb_strtolower(trim($val));
        if ($v === '') {
            return true;
        }
        $normalized = preg_replace('/\s+/', ' ', $v);
        $placeholders = [
            'n/a',
            'na',
            'n/a - n/a',
            'na - na',
            'n/a-n/a',
            'none',
            '-',
            '--',
            '---',
            'null',
            'không',
            'khong',
            'không có',
            'khong co',
            'chưa có',
            'chua co',
        ];
        return in_array($normalized, $placeholders, true);
    }

    /**
     * Get End-User (EU) name for the sale order
     */
    /**
     * Danh sách hãng của đơn: hãng của sản phẩm trên đơn + hãng khai trên Yêu cầu đặt hàng.
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    public function getBrandListAttribute(): \Illuminate\Support\Collection
    {
        $brands = $this->items->map(fn ($item) => $item->product?->brand);
        foreach ($this->orderRequests as $request) {
            $brands = $brands->concat($request->items->pluck('vendor'));
        }

        return $brands->map(fn ($b) => trim((string) $b))->filter()
            ->unique(fn ($b) => mb_strtolower($b))->values();
    }

    public function getEndUserAttribute(): ?string
    {
        // 1. Trực tiếp từ đơn hàng bán (đối với đơn hàng bán lẻ hoặc đơn khai báo trực tiếp)
        // Nếu AM nhập giá trị giữ chỗ tạm thời (N/A, NA, None...) thì bỏ qua để lấy từ PR hoặc Dự án
        if (!empty($this->eu_name) && !self::isPlaceholderEu($this->eu_name)) {
            $euStr = trim($this->eu_name);
            if (!empty($this->eu_tax_code) && !self::isPlaceholderEu($this->eu_tax_code)) {
                $euStr .= ' - ' . trim($this->eu_tax_code);
            }
            return $euStr;
        }

        // 2. Từ các Yêu cầu đặt hàng (PR items có thông tin EU do Sales điền khi gửi đặt hàng)
        if ($this->orderRequests && $this->orderRequests->isNotEmpty()) {
            $eus = $this->orderRequests->flatMap(function ($pr) {
                return $pr->items ? $pr->items->map(function ($item) {
                    return $item->eu_name_mst ?: ($item->eu_name ?? null);
                }) : collect();
            })->filter(function ($v) {
                return !self::isPlaceholderEu($v);
            })->map(fn($v) => trim($v))->unique();

            if ($eus->isNotEmpty()) {
                return $eus->implode(', ');
            }
        }

        // 3. Từ Dự án gắn với đơn hàng (được khai báo từ lúc đăng ký dự án)
        if ($this->project) {
            $eu = $this->project->eu_name_vi ?: ($this->project->eu_name_en ?: $this->project->eu_name_abbr);
            if (!empty($eu) && !self::isPlaceholderEu($eu)) {
                return $eu;
            }
        }

        // 4. Fallback từ items (dự án của từng item hoặc custom_fields)
        if ($this->relationLoaded('items') && $this->items->isNotEmpty()) {
            foreach ($this->items as $item) {
                if ($item->project) {
                    $eu = $item->project->eu_name_vi ?: ($item->project->eu_name_en ?: $item->project->eu_name_abbr);
                    if (!empty($eu) && !self::isPlaceholderEu($eu)) {
                        return $eu;
                    }
                }
                $customEu = $item->custom_fields['eu_name_mst'] ?? ($item->custom_fields['eu_name'] ?? null);
                if (!empty($customEu) && !self::isPlaceholderEu($customEu)) {
                    return trim($customEu);
                }
            }
        }

        // 5. Nếu không tìm thấy EU hợp lệ ở đâu khác nhưng trên SO có giá trị và không phải là placeholder hoàn toàn
        if (!empty($this->eu_name) && !self::isPlaceholderEu($this->eu_name)) {
            return trim($this->eu_name);
        }

        return null;
    }

    public function syncPaymentSchedules(array $milestones)
    {
        // Số đã thu của các đợt cũ (theo thứ tự) để giữ lại khi form không gửi kèm
        $oldPaidAmounts = $this->paymentSchedules()->pluck('paid_amount')->values();
        $this->paymentSchedules()->delete();

        foreach ($milestones as $index => $ms) {
            $milestoneName = $ms['milestone_name'] ?? $ms['label'] ?? ('Đợt ' . ($index + 1));
            $percentage = (float)($ms['percentage'] ?? $ms['percent'] ?? 0);
            $amount = \App\Helpers\NumberHelper::parseMoney($ms['amount'] ?? 0);
            $timing = $ms['timing'] ?? 'after_contract';
            $requiredBefore = $ms['required_before'] ?? 'after_delivery';
            $isBlocking = ($ms['is_blocking'] ?? 'yes') === 'yes';
            $requiredDocs = $ms['required_docs'] ?? 'none';
            $status = $ms['status'] ?? 'unpaid';
            $dueDays = (int)($ms['due_days'] ?? $ms['days'] ?? 0);
            $dueDate = isset($ms['due_date']) ? $ms['due_date'] : null;
            $confirmedBy = $ms['confirmed_by'] ?? null;
            $confirmedAt = isset($ms['confirmed_at']) ? $ms['confirmed_at'] : null;
            $proofFilePath = $ms['proof_file_path'] ?? null;
            $bodApprovalFilePath = $ms['bod_approval_file_path'] ?? null;

            $triggerType = 'ON_CONTRACT_SIGNED';
            $dueBase = 'contract_date';
            if ($timing === 'after_delivery') {
                $triggerType = 'ON_GOODS_DELIVERED';
                $dueBase = 'delivery_date';
            } elseif ($timing === 'after_invoice') {
                $triggerType = 'ON_INVOICE_ISSUED';
                $dueBase = 'invoice_date';
            } elseif ($timing === 'after_delivery_notice') {
                $triggerType = 'ON_DELIVERY_NOTICE';
                $dueBase = 'delivery_date';
            } elseif ($timing === 'before_export') {
                $triggerType = 'BEFORE_EXPORT';
                $dueBase = 'contract_date';
            }

            $blockingStage = null;
            if ($isBlocking) {
                if ($requiredBefore === 'before_order') {
                    $blockingStage = 'BLOCK_PO_SEND';
                } elseif ($requiredBefore === 'before_export') {
                    $blockingStage = 'BLOCK_WAREHOUSE_EXPORT';
                }
            }

            // Giữ số tiền đã thu của đợt khi tạo lại lộ trình (mất paid_amount -> tiền đợt trước bị phân bổ sang đợt sau)
            $paidAmount = isset($ms['paid_amount']) && $ms['paid_amount'] !== ''
                ? (float)$ms['paid_amount']
                : (float)($oldPaidAmounts[$index] ?? 0);

            $newStatus = 'pending';
            if ($status === 'paid') {
                $newStatus = 'paid';
                if ($paidAmount <= 0) {
                    $paidAmount = $amount; // dữ liệu cũ chưa lưu số đã thu
                } elseif ($paidAmount < $amount - 1) {
                    // Tổng đơn tăng sau khi đã thu: đợt chưa thu đủ theo số tiền mới
                    $newStatus = 'partially_paid';
                }
            } elseif ($status === 'partially_paid' && $paidAmount > 0) {
                $newStatus = 'partially_paid';
            } elseif ($status === 'pending_finance') {
                $newStatus = 'pending_finance';
            } elseif ($status === 'waived') {
                $newStatus = 'waived';
            } elseif ($status === 'approved_preload' || $status === 'approved_export_before_payment' || $status === 'exception_approved') {
                $newStatus = 'exception_approved';
            } elseif ($status === 'overdue') {
                $newStatus = 'overdue';
            }

            $this->paymentSchedules()->create([
                'sort_order' => $index + 1,
                'milestone_name' => $milestoneName,
                'percentage' => $percentage,
                'amount' => $amount,
                'trigger_type' => $triggerType,
                'blocking_stage' => $blockingStage,
                'due_base' => $dueBase,
                'due_days' => $dueDays,
                'required_docs' => $requiredDocs,
                'status' => $newStatus,
                'paid_amount' => in_array($newStatus, ['paid', 'partially_paid'], true) ? $paidAmount : 0,
                'due_date' => $dueDate,
                'proof_file_path' => $proofFilePath,
                'bod_approval_file_path' => $bodApprovalFilePath,
                'confirmed_by' => $confirmedBy,
                'confirmed_at' => $confirmedAt,
                'delegated_to_id' => $ms['delegated_to_id'] ?? null,
            ]);
        }

        // Tính hạn từng đợt theo lộ trình ngay sau khi tạo lại
        $this->updateMilestoneDueDates();
        // Số tiền từng đợt = Tổng giá trị đơn x %; riêng số tiền người dùng nhập tay mà chỉ lệch
        // trong phạm vi làm tròn % (2 số lẻ) thì giữ nguyên để tổng các đợt khớp đúng giá trị đơn
        $this->recalculatePaymentScheduleAmounts(true);
    }

    /**
     * Tính lại số tiền các đợt thanh toán chưa thu theo % điều khoản và tổng giá trị đơn.
     * Đợt đã thu / miễn / ngoại lệ giữ nguyên. Có thể báo cho Sales khi số tiền thay đổi.
     *
     * @return int Số đợt đã thay đổi
     */
    public function recalculatePaymentScheduleAmounts(bool $keepEnteredWithinRounding = false): int
    {
        $total = (float) $this->total;
        // % lưu 2 số lẻ → số tiền nhập tay có thể lệch tối đa ~0,005% tổng đơn so với tổng x %
        $roundingTolerance = $total * 0.00005 + 1;
        $changed = 0;

        foreach ($this->paymentSchedules()->get() as $schedule) {
            if (in_array($schedule->status, ['paid', 'waived', 'exception_approved'], true)) {
                continue;
            }
            $percentage = (float) $schedule->percentage;
            if ($percentage <= 0) {
                continue;
            }

            $newAmount = round($total * $percentage / 100);
            if ($keepEnteredWithinRounding && (float) $schedule->amount > 0
                && abs($newAmount - (float) $schedule->amount) <= $roundingTolerance) {
                continue;
            }
            if (abs($newAmount - (float) $schedule->amount) >= 1) {
                $schedule->update(['amount' => $newAmount]);
                $changed++;
            }
        }
        $this->unsetRelation('paymentSchedules');

        return $changed;
    }

    /**
     * Báo cho Sales phụ trách biết điều khoản thanh toán đã được cập nhật theo giá trị đơn mới.
     */
    public function notifyPaymentTermsUpdated(float $oldTotal): void
    {
        $schedules = $this->paymentSchedules()->orderBy('sort_order')->get()
            ->reject(fn ($s) => in_array($s->status, ['paid', 'waived', 'exception_approved'], true));
        if ($schedules->isEmpty() || abs($oldTotal - (float) $this->total) < 1) {
            return;
        }

        $lines = $schedules->map(fn ($s) => "{$s->milestone_name} (" . (float) $s->percentage . '%): ' . number_format((float) $s->amount) . ' đ')->implode("\n• ");
        $message = "Giá trị đơn hàng {$this->code} thay đổi (" . number_format($oldTotal) . ' → ' . number_format((float) $this->total)
            . " đ). Điều khoản thanh toán đã được cập nhật tự động:\n• " . $lines;

        foreach ($this->salesRecipientIds() as $userId) {
            Notification::create([
                'user_id' => $userId,
                'type' => 'payment_terms_updated',
                'title' => 'Điều khoản thanh toán đã cập nhật',
                'message' => $message,
                'link' => route('sales.show', $this->id),
                'icon' => 'fas fa-file-invoice-dollar',
                'color' => 'blue',
            ]);
        }
    }

    public function updateMilestoneDueDates(): void
    {
        $deliveryDate = $this->delivery_date ? \Carbon\Carbon::parse($this->delivery_date) : null;
        if (!$deliveryDate) {
            $completedExport = Export::where('reference_id', $this->id)
                ->where('reference_type', 'sale')
                ->where('status', 'completed')
                ->latest()
                ->first();
            if ($completedExport) {
                $deliveryDate = $completedExport->date ? \Carbon\Carbon::parse($completedExport->date) : \Carbon\Carbon::parse($completedExport->updated_at);
            }
        }
        
        $invoiceDate = $this->invoice_date ? \Carbon\Carbon::parse($this->invoice_date) : null;
        // Công nợ chỉ tính từ lúc xuất kho / giao hàng (hoặc ngày xuất hóa đơn), KHÔNG tính từ ngày duyệt P&L / PO (SAL-PNL-002).
        $contractDate = $deliveryDate;

        $baseDates = [
            'delivery_date' => $deliveryDate,
            'invoice_date' => $invoiceDate,
            'contract_date' => $contractDate,
        ];

        // Lộ trình có thể vừa được tạo lại (syncPaymentSchedules) -> đọc lại từ DB
        foreach ($this->paymentSchedules()->get() as $schedule) {
            // Đợt "Trước khi xuất hàng" chỉ là điều kiện chặn xuất kho, không có hạn theo ngày
            // (trước đây tính từ ngày duyệt P&L nên hàng chưa đặt đã báo quá hạn).
            if ($schedule->trigger_type === 'BEFORE_EXPORT') {
                if ($schedule->due_date || $schedule->status === 'overdue') {
                    $schedule->update([
                        'due_date' => null,
                        'trigger_date' => null,
                        'status' => $schedule->status === 'overdue' ? 'pending' : $schedule->status,
                    ]);
                }
                continue;
            }

            $triggerDate = $baseDates[$schedule->due_base] ?? null;
            if (!$triggerDate) {
                // Chưa tới mốc (VD: chưa giao hàng / chưa xuất HĐ / P&L bị mở lại để sửa)
                if ($schedule->due_date && $schedule->due_base === 'contract_date') {
                    $schedule->update([
                        'due_date' => null,
                        'trigger_date' => null,
                        // Không còn hạn thì không còn "Quá hạn"
                        'status' => $schedule->status === 'overdue'
                            ? ((float) $schedule->paid_amount > 0 ? 'partially_paid' : 'pending')
                            : $schedule->status,
                    ]);
                }
                continue;
            }

            $newDueDate = $triggerDate->copy()->addDays((int) $schedule->due_days);
            if (optional($schedule->due_date)->toDateString() !== $newDueDate->toDateString()) {
                $schedule->update([
                    'due_date' => $newDueDate,
                    'trigger_date' => $triggerDate,
                ]);
            }
        }
        $this->unsetRelation('paymentSchedules');
    }

    /**
     * Relationship with Currency
     */
    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    /**
     * Relationship with Customer
     */
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Relationship with Contact
     */
    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * Relationship with User (creator/salesperson)
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relationship with User (Secondary PIC)
     */
    public function secondaryUser()
    {
        return $this->belongsTo(User::class, 'secondary_user_id');
    }

    /**
     * Relationship with User (Margin Beneficiary chosen at invoice stage)
     */
    public function marginBeneficiary()
    {
        return $this->belongsTo(User::class, 'margin_beneficiary_id');
    }

    /**
     * Relationship with User (P&L Approver)
     */
    public function plApprover()
    {
        return $this->belongsTo(User::class, 'pl_approved_by');
    }

    /**
     * Relationship with Project
     */
    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    /** End User (EU) của đơn bán – danh sách EU riêng. */
    public function endUserRecord()
    {
        // Không đặt tên endUser: Sale đã có accessor end_user (tên EU dạng chuỗi) dùng ở báo cáo
        return $this->belongsTo(EndUser::class, 'end_user_id');
    }

    /**
     * Relationship with SaleItem
     */
    public function items()
    {
        return $this->hasMany(SaleItem::class);
    }

    /**
     * Relationship with SaleExpense
     */
    public function expenses()
    {
        return $this->hasMany(SaleExpense::class);
    }

    /**
     * Relationship with PurchaseOrder (linked POs)
     */
    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /**
     * Relationship with Quotation
     */
    public function quotation()
    {
        return $this->hasOne(Quotation::class, 'converted_to_sale_id');
    }

    /**
     * Relationship with SaleAttachment
     */
    public function attachments()
    {
        return $this->hasMany(SaleAttachment::class);
    }

    /** Thư bảo lãnh đã upload cho đơn có bảo lãnh thanh toán. */
    public function bankGuaranteeAttachments()
    {
        return $this->hasMany(SaleAttachment::class)->where('type', SaleAttachment::TYPE_BANK_GUARANTEE);
    }

    /** Đơn có bảo lãnh nhưng chưa upload thư bảo lãnh → chưa được yêu cầu xuất hóa đơn. */
    public function isMissingBankGuaranteeLetter(): bool
    {
        return (bool) $this->has_bank_guarantee && !$this->bankGuaranteeAttachments()->exists();
    }

    public const MISSING_BANK_GUARANTEE_LETTER_MESSAGE = 'Đơn hàng có bảo lãnh thanh toán: vui lòng upload thư bảo lãnh trước khi yêu cầu xuất hóa đơn.';

    /**
     * Relationship with PnlApprovalAttachment (file đính kèm duyệt P&L)
     */
    public function pnlAttachments()
    {
        return $this->hasMany(PnlApprovalAttachment::class);
    }

    /**
     * Relationship with SaleOrderRequest (yêu cầu đặt hàng)
     */
    public function orderRequests()
    {
        return $this->hasMany(SaleOrderRequest::class)->orderBy('created_at', 'desc');
    }

    /**
     * Dòng yêu cầu đặt hàng bị PO hủy mà chưa được Sales yêu cầu lại (không còn dòng nào khác của cùng
     * dòng bán đang hoạt động) -> Sales cần tạo yêu cầu đặt hàng mới cho các dòng này.
     */
    public function cancelledOrderItemsToReorder(): \Illuminate\Support\Collection
    {
        $items = SaleOrderRequestItem::with(['saleItem', 'saleOrderRequest', 'vendor'])
            ->whereHas('saleOrderRequest', fn ($q) => $q->where('sale_id', $this->id))
            ->get();

        // Đã yêu cầu lại = có dòng chưa hủy trong phiếu đã gửi đi (bản nháp / phiếu bị trả về chưa tính)
        $activeSaleItemIds = $items->filter(fn ($item) => !$item->is_cancelled
                && !in_array($item->saleOrderRequest?->status, [SaleOrderRequest::STATUS_DRAFT, SaleOrderRequest::STATUS_NEED_INFO], true))
            ->pluck('sale_item_id')->filter()->unique()->all();

        return $items->filter(fn ($item) => $item->is_cancelled
                && $item->sale_item_id
                && !in_array($item->sale_item_id, $activeSaleItemIds, true))
            ->unique('sale_item_id')
            ->values();
    }

    /**
     * Đơn đã xuất hóa đơn (XHĐ): có ngày hóa đơn hoặc yêu cầu XHĐ đã xuất chính thức
     * (cùng tiêu chí $hasOfficialInvoice của dashboard_status).
     */
    public function scopeInvoiced($query)
    {
        return $query->where(function ($q) {
            $q->whereNotNull('sales.invoice_date')
                ->orWhereHas('invoiceRequests', fn ($ir) => $ir->whereIn('status', self::OFFICIAL_INVOICE_STATUSES));
        });
    }

    /** BS 13: tài khoản PO Team được xem toàn bộ đơn hàng bán. */
    public const PO_TEAM_ROLES = ['purchase_manager', 'purchase_staff'];

    /**
     * BS 13: phân loại sản phẩm theo P&L (deal_item_type của các dòng hàng), không trùng lặp.
     * Đơn License VNET chưa phân loại dòng nào thì coi là License VNET (cùng cách hiển thị ở màn hình đặt hàng).
     */
    public function getDealItemTypesAttribute(): \Illuminate\Support\Collection
    {
        return $this->deal_item_groups->keys()->filter()->values();
    }

    /**
     * BS 13: sản phẩm theo từng phân loại P&L: [deal_item_type => [mã SP...]].
     * Khóa '' = dòng để "Mặc định" (chưa phân loại) - danh sách đơn bỏ trống phần này.
     */
    public function getDealItemGroupsAttribute(): \Illuminate\Support\Collection
    {
        $groups = $this->items
            ->groupBy(fn ($item) => (string) $item->deal_item_type)
            ->map(fn ($items) => $items->map(fn ($item) => $item->product->code ?? $item->product_name)->filter()->unique()->values());

        // Đơn License VNET chưa phân loại dòng nào thì coi cả đơn là License VNET
        if ($groups->keys()->filter()->isEmpty()) {
            return $this->is_license_vnet && $groups->has('')
                ? collect(['license_vnet' => $groups['']])
                : collect();
        }

        // Dòng chưa phân loại để cuối
        return $groups->sortKeysUsing(fn ($a, $b) => ($a === '') <=> ($b === '') ?: strcmp($a, $b));
    }

    /** Trạng thái đơn đủ điều kiện (đã duyệt / đang giao / hoàn thành). */
    public const RECEIVABLE_STATUSES = ['approved', 'shipping', 'completed'];

    /** Trạng thái yêu cầu XHĐ được coi là đã xuất hóa đơn chính thức. */
    public const OFFICIAL_INVOICE_STATUSES = ['official_issued', 'approved'];

    /**
     * BS 06 - Ghi nhận công nợ phải thu: đơn đủ điều kiện VÀ đã XHĐ.
     * Duyệt P&L không còn tự đưa đơn vào công nợ.
     */
    public function scopeReceivable($query)
    {
        return $query->whereIn('sales.status', self::RECEIVABLE_STATUSES)->invoiced();
    }

    /** Đơn đủ điều kiện, chưa XHĐ nhưng khách đã chuyển tiền: theo dõi riêng ở mục Ứng trước. */
    public function scopeAdvancePaid($query)
    {
        return $query->whereIn('sales.status', self::RECEIVABLE_STATUSES)
            ->whereNot(fn ($q) => $q->invoiced())
            ->where('sales.paid_amount', '>', 0);
    }

    /** Điều kiện "đã XHĐ" dạng SQL cho subquery raw (alias là tên / bí danh bảng sales). */
    public static function invoicedSql(string $alias = 'sales'): string
    {
        $statuses = "'" . implode("','", self::OFFICIAL_INVOICE_STATUSES) . "'";

        return "({$alias}.invoice_date IS NOT NULL OR EXISTS (SELECT 1 FROM invoice_requests ir"
            . " WHERE ir.sale_id = {$alias}.id AND ir.status IN ({$statuses})))";
    }

    /** Điều kiện ghi nhận công nợ dạng SQL (đủ điều kiện + đã XHĐ). */
    public static function receivableSql(string $alias = 'sales'): string
    {
        $statuses = "'" . implode("','", self::RECEIVABLE_STATUSES) . "'";

        return "{$alias}.status IN ({$statuses}) AND " . self::invoicedSql($alias);
    }

    /** Ngày ghi nhận công nợ = ngày XHĐ (đơn XHĐ chính thức nhưng chưa ghi ngày HĐ thì dùng ngày đơn). */
    public static function receivableDateSql(string $alias = 'sales'): string
    {
        return "DATE(COALESCE({$alias}.invoice_date, {$alias}.date))";
    }

    /**
     * Relationship with InvoiceRequest (yêu cầu xuất hóa đơn)
     */
    public function invoiceRequests()
    {
        return $this->hasMany(InvoiceRequest::class);
    }

    /**
     * Get all Purchase Orders associated with this sale
     * (Both direct link and aggregated via Order Requests)
     */
    protected $cachedAllPurchaseOrders = null;
    protected ?string $cachedDashboardStatus = null;

    public function getAllPurchaseOrdersAttribute()
    {
        if ($this->cachedAllPurchaseOrders !== null) {
            return $this->cachedAllPurchaseOrders;
        }

        // 1. Direct POs
        $directPos = $this->purchaseOrders;

        // 2. Aggregated POs (via Order Request Items) - use eager-loaded relations when available
        if ($this->relationLoaded('orderRequests')) {
            $aggregatedPos = $this->orderRequests
                ->flatMap(fn ($or) => $or->relationLoaded('items') ? $or->items : $or->items()->with('purchaseOrderItems.purchaseOrder')->get())
                ->flatMap(fn ($item) => $item->relationLoaded('purchaseOrderItems') ? $item->purchaseOrderItems : $item->purchaseOrderItems()->with('purchaseOrder')->get())
                ->map(fn ($poi) => $poi->purchaseOrder)
                ->filter()
                ->unique('id')
                ->values();
        } else {
            $aggregatedPos = PurchaseOrder::whereHas('items', function($q) {
                $q->whereHas('saleOrderRequestItem', function($sq) {
                    $sq->whereHas('saleOrderRequest', function($sr) {
                        $sr->where('sale_id', $this->id);
                    });
                });
            })->get();
        }

        return $this->cachedAllPurchaseOrders = $directPos->concat($aggregatedPos)->unique('id');
    }

    /**
     * Dòng PO có thuộc đơn bán này không. PO gom nhiều SO: dòng gắn yêu cầu đặt hàng thì thuộc SO
     * của yêu cầu đó; dòng không gắn yêu cầu mới tính theo SO của PO.
     */
    public function ownsPurchaseOrderItem($po, $item): bool
    {
        $requestSaleId = $item->saleOrderRequestItem?->saleOrderRequest?->sale_id;
        if ($requestSaleId) {
            return (int) $requestSaleId === (int) $this->id;
        }

        return (int) $po->sale_id === (int) $this->id;
    }

    /**
     * Dòng PO (kèm S/N, license) thuộc riêng đơn bán này, không lẫn dòng của SO khác chung PO.
     */
    public function ownPurchaseOrderItems(): \Illuminate\Support\Collection
    {
        return $this->all_purchase_orders->flatMap(function ($po) {
            $po->loadMissing('items.saleOrderRequestItem.saleOrderRequest', 'items.product', 'items.purchaseOrder');

            return $po->items->filter(fn ($item) => $this->ownsPurchaseOrderItem($po, $item));
        })->values();
    }

    /**
     * File license (e-license) PO Team tải lên ở các dòng PO thuộc đơn này.
     *
     * @return array<int, array{po_code: string, product_name: string, file_name: string, file_path: string, preview_url: string, download_url: string}>
     */
    public function licenseFiles(): array
    {
        $files = [];
        foreach ($this->ownPurchaseOrderItems() as $poItem) {
            if (!$poItem->license_file) {
                continue;
            }
            $decoded = json_decode($poItem->license_file, true);
            $paths = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : [$poItem->license_file];
            foreach (array_values($paths) as $index => $path) {
                $files[] = [
                    'po_code' => $poItem->purchaseOrder->code ?? '',
                    'product_name' => $poItem->product_name ?: ($poItem->product->name ?? 'N/A'),
                    'file_name' => basename($path),
                    'file_path' => $path,
                    'preview_url' => route('purchase-orders.items.preview-license', [$poItem->id, $index]),
                    'download_url' => route('purchase-orders.items.download-license', [$poItem->id, $index]),
                ];
            }
        }

        return $files;
    }

    /**
     * S/N PO Team đã import cho đơn bán này, kèm số PO tương ứng (chiều PO Team -> Sales).
     * Nguồn: S/N trên dòng PO (PO Team import) + S/N hàng nhập kho từ các PO đó.
     *
     * @return \Illuminate\Support\Collection<int, array{sn: string, po: string, product: string, source: string}>
     */
    public function serialPoMap(): \Illuminate\Support\Collection
    {
        $pos = $this->all_purchase_orders->where('status', '!=', 'cancelled');
        if ($pos->isEmpty()) {
            return collect();
        }

        $rows = collect();
        $productIdsByPo = [];
        foreach ($pos as $po) {
            $po->loadMissing('items.saleOrderRequestItem.saleOrderRequest', 'items.product');
            foreach ($po->items as $item) {
                // PO gom nhiều đơn: chỉ lấy dòng thuộc đơn bán này
                if (!$this->ownsPurchaseOrderItem($po, $item)) {
                    continue;
                }
                $productIdsByPo[$po->id][] = $item->product_id;

                $serials = is_array($item->serial_number) ? $item->serial_number : json_decode((string) $item->serial_number, true);
                if (!is_array($serials)) {
                    $serials = preg_split('/[,;\n]+/', (string) $item->serial_number);
                }
                foreach ($serials as $sn) {
                    if (($sn = trim((string) $sn)) !== '') {
                        $rows->push([
                            'sn' => $sn,
                            'po' => $po->code,
                            'product' => $item->product?->code ?: ($item->saleOrderRequestItem?->part_number ?: $item->product_name),
                            'source' => 'PO',
                        ]);
                    }
                }
            }
        }

        // S/N hàng đã nhập kho từ các PO trên
        if (!empty($productIdsByPo)) {
            $imports = Import::where('reference_type', 'purchase_order')
                ->whereIn('reference_id', array_keys($productIdsByPo))
                ->get(['id', 'reference_id', 'po_code']);
            foreach ($imports as $import) {
                $poCode = trim((string) $import->po_code) ?: $pos->firstWhere('id', $import->reference_id)?->code;
                ProductItem::where('import_id', $import->id)
                    ->whereIn('product_id', array_filter($productIdsByPo[$import->reference_id] ?? []))
                    ->hasSerial()
                    ->with('product:id,code')
                    ->get(['id', 'sku', 'product_id', 'po_code'])
                    ->each(function ($pi) use ($rows, $poCode) {
                        $rows->push(['sn' => $pi->sku, 'po' => trim((string) $pi->po_code) ?: $poCode, 'product' => $pi->product?->code, 'source' => 'Nhập kho']);
                    });
            }
        }

        return $rows->unique(fn ($r) => strtoupper($r['sn']) . '|' . $r['po'])->values();
    }

    /**
     * Scope for searching sales
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (empty($search)) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('code', 'like', "%{$search}%")
              ->orWhere('customer_name', 'like', "%{$search}%")
              ->orWhere('note', 'like', "%{$search}%")
              ->orWhereHas('quotation', function ($qq) use ($search) {
                  $qq->where('code', 'like', "%{$search}%");
              });
        });
    }

    /**
     * Scope for filtering by status
     */
    public function scopeFilterByStatus(Builder $query, ?string $status): Builder
    {
        if (empty($status)) {
            return $query;
        }

        if ($status === 'draft') {
            return $query->where('status', 'pending')->where(function($q) {
                $q->whereIn('pl_status', ['draft', ''])->orWhereNull('pl_status');
            });
        }

        if ($status === 'pnl_pending') {
            return $query->where('status', 'pending')->where('pl_status', 'pending');
        }

        if ($status === 'pnl_pending_level1') {
            return $query->where('status', 'pending')
                ->where('pl_status', 'pending')
                ->where(function ($q) {
                    $q->whereNull('current_approval_level')->orWhere('current_approval_level', '<', 1);
                });
        }

        if ($status === 'pnl_pending_level2') {
            return $query->where('status', 'pending')
                ->where('pl_status', 'pending')
                ->where('current_approval_level', '>=', 1);
        }

        if ($status === 'so_pending') {
            return $query->where('status', 'pending')->where('pl_status', 'approved');
        }

        if ($status === 'pnl_need_revision') {
            return $query->where('status', 'pending')->where('pl_status', 'need_revision');
        }

        if ($status === 'pnl_rejected') {
            return $query->where('status', 'pending')->where('pl_status', 'rejected');
        }

        if ($status === 'bank_guarantee') {
            return $query->where('has_bank_guarantee', true);
        }

        if ($status === 'pending_payment') {
            return $query->whereHas('paymentSchedules', function($q) {
                $q->where('status', 'pending_finance');
            });
        }

        if (in_array($status, ['pending_export', 'pending_export_approval'], true)) {
            return $query->whereIn('id', function($subQuery) {
                $subQuery->select('reference_id')
                    ->from('exports')
                    ->where('reference_type', 'sale')
                    ->whereIn('status', ['pending', 'pending_admin']);
            });
        }

        return $query->where('status', $status);
    }

    /**
     * Scope: Đơn hàng được ghi nhận doanh thu.
     * Chỉ đơn có P&L đã duyệt chính thức (và không bị hủy) mới được tính vào
     * báo cáo doanh thu; P&L Nháp / Chờ duyệt / Cần chỉnh sửa / Từ chối bị loại.
     */
    public function scopeRevenueRecognized(Builder $query): Builder
    {
        return $query->where('pl_status', 'approved')
            ->where(fn($q) => $q->where('status', '!=', 'cancelled')->orWhereNull('status'));
    }

    /**
     * Scope for filtering by type
     */
    public function scopeFilterByType(Builder $query, ?string $type): Builder
    {
        if (empty($type)) {
            return $query;
        }

        return $query->where('type', $type);
    }

    /**
     * Scope: Lọc đơn hàng bán theo phân quyền và phân nhóm người dùng.
     */
    public function scopeForUser($query, ?User $user = null)
    {
        $user = $user ?? auth()->user();
        if (!$user) {
            return $query;
        }

        // 1. Quản trị cấp cao / BOD / Kế toán / Quản lý đơn hàng / PO Team (BS 13): Xem tất cả
        if ($user->hasAnyRole(array_merge(['super_admin', 'admin', 'director', 'accountant', 'order_management'], self::PO_TEAM_ROLES))) {
            return $query;
        }

        // 3. Option xem tất cả: Nếu được cấp quyền view_all_sales (trong Ma trận quyền hoặc quyền riêng), xem tất cả
        if ($user->can('view_all_sales')) {
            return $query;
        }

        // 4. Sales Manager hoặc Trưởng nhóm (hoặc có quyền view_group_sales): Xem đơn hàng của bản thân và các sales thuộc nhóm mình quản lý
        if ($user->can('view_group_sales') || $user->hasRole('sales_manager') || $user->leadingGroups()->where('status', 'active')->exists()) {
            $managedIds = $user->getLeadGroupMemberIds();
            return $query->where(function ($q) use ($managedIds) {
                $q->whereIn('sales.user_id', $managedIds)
                  ->orWhereIn('sales.secondary_user_id', $managedIds);
            });
        }

        // 5. Nhân viên Sales: Xem đơn hàng của chính mình (vai trò PIC chính hoặc PIC phụ)
        if ($user->can('view_own_sales') || $user->can('view_sales')) {
            return $query->where(function ($q) use ($user) {
                $q->where('sales.user_id', $user->id)
                  ->orWhere('sales.secondary_user_id', $user->id);
            });
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Get status label
     */
    public function getStatusLabelAttribute(): string
    {
        if ($this->status === 'pending') {
            if ($this->pl_status === 'rejected') {
                return 'PNL bị từ chối';
            }
            if ($this->pl_status === 'need_revision') {
                return 'Cần sửa PNL';
            }
            if ($this->pl_status === 'pending') {
                return (int) $this->current_approval_level >= 1
                    ? 'Chờ duyệt PNL cấp 2'
                    : 'Chờ duyệt PNL cấp 1';
            }
            if (in_array($this->pl_status, ['draft', null, ''])) {
                return 'Nháp';
            }
            return 'Chờ duyệt đơn hàng';
        }

        return match($this->status) {
            'pending' => 'Chờ duyệt đơn hàng',
            'approved' => 'Đã duyệt',
            'shipping' => 'Đang giao',
            'completed' => 'Hoàn thành',
            'pending_cancel_approval' => 'Chờ BOD duyệt hủy',
            'cancelled' => 'Đã hủy',
            default => 'Không xác định',
        };
    }

    /**
     * Get list of active pending action badges for this sale order
     */
    public function getPendingActionBadgesAttribute(): array
    {
        $badges = [];
        $dashStatus = $this->dashboard_status;

        // 1. Pending payment confirmation (Sales uploaded proof, waiting for Finance confirmation)
        $hasPendingPayment = $this->paymentSchedules()->where('status', 'pending_finance')->exists();
        if ($hasPendingPayment) {
            $badges[] = [
                'type' => 'pending_payment',
                'label' => 'Chờ xác nhận TT',
                'color' => 'bg-purple-100 text-purple-800 border border-purple-200',
                'icon' => 'fas fa-receipt',
            ];
        }

        // 2. Pending payment exception approval
        $hasPendingException = $this->paymentSchedules()->where('status', 'pending_exception')->exists() 
            || ($this->is_payment_exception && $this->status === 'pending');
        if ($hasPendingException) {
            $badges[] = [
                'type' => 'pending_exception',
                'label' => 'Chờ duyệt ngoại lệ TT',
                'color' => 'bg-pink-100 text-pink-800 border border-pink-200',
                'icon' => 'fas fa-exclamation-circle',
            ];
        }

        // 3. Pending warehouse export request approval (Only if primary dashboard status is not already 'pending_export_approval')
        if ($dashStatus !== 'pending_export_approval') {
            $pendingExportCount = Export::where('reference_type', 'sale')
                ->where('reference_id', $this->id)
                ->whereIn('status', ['pending', 'pending_admin'])
                ->count();
            if ($pendingExportCount > 0) {
                $badges[] = [
                    'type' => 'pending_export',
                    'label' => 'Chờ duyệt xuất kho',
                    'color' => 'bg-orange-100 text-orange-800 border border-orange-200',
                    'icon' => 'fas fa-boxes',
                ];
            }
        }

        // 4. Pending warehouse export invoice issuance (Only if primary dashboard status is not already 'invoicing')
        if ($dashStatus !== 'invoicing') {
            $pendingInvoiceExportCount = Export::where('reference_type', 'sale')
                ->where('reference_id', $this->id)
                ->where('status', 'pending_invoice')
                ->count();
            if ($pendingInvoiceExportCount > 0) {
                $badges[] = [
                    'type' => 'pending_export_invoice',
                    'label' => 'Chờ KT xuất HĐ',
                    'color' => 'bg-cyan-100 text-cyan-800 border border-cyan-200',
                    'icon' => 'fas fa-file-invoice',
                ];
            }
        }

        return $badges;
    }

    /**
     * Get P&L status label
     */
    public function getPlStatusLabelAttribute(): string
    {
        return match($this->pl_status) {
            'draft' => 'Nháp (P&L)',
            'pending' => 'Chờ duyệt (P&L)',
            'approved' => 'Đã duyệt (P&L)',
            'need_revision' => 'Yêu cầu chỉnh sửa (P&L)',
            'rejected' => 'Từ chối (P&L)',
            default => 'Chưa lập',
        };
    }

    /**
     * Get P&L status color class
     */
    public function getPlStatusColorAttribute(): string
    {
        return match($this->pl_status) {
            'draft' => 'bg-gray-100 text-gray-800',
            'pending' => 'bg-yellow-100 text-yellow-800',
            'approved' => 'bg-green-100 text-green-800',
            'need_revision' => 'bg-amber-100 text-amber-800',
            'rejected' => 'bg-red-100 text-red-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * P&L đã được duyệt — điều kiện để Finance xác nhận UNC / duyệt ngoại lệ thanh toán.
     */
    public function isPnlApproved(): bool
    {
        return $this->pl_status === 'approved';
    }

    public const PNL_NOT_APPROVED_PAYMENT_MESSAGE = 'Đơn hàng chưa được duyệt P&L, chưa thể xác nhận UNC / duyệt ngoại lệ thanh toán.';

    /**
     * Tỷ giá USD cấu hình cho P&L theo ngày đơn. Đơn bán bằng ngoại tệ giữ cách tính cũ nên trả về null.
     */
    public function pnlConfigRate(): ?float
    {
        if ($this->currency && !$this->currency->is_base) {
            return null;
        }

        return ExchangeRatePeriod::pnlRateFor($this->date);
    }

    /**
     * Check if P&L is editable
     */
    public function isPlEditable(): bool
    {
        return in_array($this->pl_status, ['draft', 'rejected', 'need_revision', null, '']);
    }

    /**
     * Check if the sale is currently in the approval process
     */
    public function isPendingApproval(): bool
    {
        return $this->pl_status === 'pending';
    }

    /**
     * Yêu cầu BOD mở lại P&L đã duyệt
     */
    public function pnlReopenRequests()
    {
        return $this->hasMany(PnlReopenRequest::class)->latest();
    }

    /**
     * Yêu cầu BOD duyệt hủy đơn hàng bán
     */
    public function cancelRequests()
    {
        return $this->hasMany(SaleCancelRequest::class)->latest();
    }

    /** Thông báo khi thao tác duyệt / trả về trên đơn đã hủy. */
    public const CANCELLED_LOCKED_MESSAGE = 'Đơn hàng đã hủy, không thể thực hiện thao tác này.';

    /**
     * BOD hủy đơn ngay (không qua bước gửi yêu cầu): trả về lý do không hủy ngay được, null nếu được.
     */
    public function directCancelBlockedReason(?User $user): ?string
    {
        if (!$user || !$user->hasAnyRole(SaleCancelRequest::REVIEWER_ROLES)) {
            return 'Chỉ BOD mới được hủy đơn hàng trực tiếp. Vui lòng gửi yêu cầu hủy đơn để BOD duyệt.';
        }
        if (!in_array($this->status, ['pending', 'approved'], true)) {
            return 'Không thể hủy trực tiếp đơn hàng ở trạng thái hiện tại.';
        }
        if ($this->cancelRequests()->where('status', SaleCancelRequest::STATUS_PENDING)->exists()) {
            return 'Đơn hàng đang có yêu cầu hủy chờ BOD duyệt, vui lòng duyệt yêu cầu đó.';
        }
        if ($this->hasPayment()) {
            return 'Không thể hủy đơn hàng đã có thanh toán. Vui lòng hoàn tất hoặc xử lý hoàn tiền trước.';
        }
        if ($this->all_purchase_orders->contains(fn ($po) => in_array($po->status, ['partial_received', 'received'], true))) {
            return 'Không thể hủy đơn hàng đã có hàng về. Vui lòng thực hiện quy trình trả hàng/điều chỉnh kho để đảm bảo tồn kho và công nợ đúng.';
        }

        return null;
    }

    /**
     * Sales phụ trách đơn (P.I.C chính + P.I.C phụ) để gửi thông báo.
     *
     * @return int[]
     */
    public function salesRecipientIds(?int $excludeUserId = null): array
    {
        return collect([$this->user_id, $this->secondary_user_id])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => $excludeUserId !== null && $id === $excludeUserId)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Get the ID of the person who created this sale (for notifications)
     */
    public function getCreatorId(): ?int
    {
        return $this->user_id;
    }

    /**
     * Check if all items in all order requests / linked POs are fully received
     */
    public function isFullyReceived(): bool
    {
        $associatedPos = $this->all_purchase_orders;

        // 1. If linked POs exist and ALL active (non-cancelled) POs are received or completed -> fully received,
        //    trừ khi yêu cầu đặt hàng còn dòng chưa lên PO đủ số lượng (bị xóa / giảm SL trên PO)
        if ($associatedPos->isNotEmpty()) {
            $activePos = $associatedPos->filter(fn($po) => $po->status !== 'cancelled');
            if ($activePos->isNotEmpty() && $activePos->every(fn($po) => in_array($po->status, ['received', 'completed']))
                && $this->notOrderedReason() === null) {
                return true;
            }
        }

        // 2. If no order requests and no POs, we assume it's ready
        if ($this->orderRequests->count() === 0 && $associatedPos->isEmpty()) {
            return true;
        }

        // 3. Check each order request item
        if ($this->orderRequests->count() > 0) {
            foreach ($this->orderRequests as $request) {
                foreach ($request->items as $item) {
                    if ($item->is_cancelled) continue;
                    if ($item->received_quantity_total < $item->quantity) {
                        return false;
                    }
                }
            }
            return true;
        }

        return false;
    }

    /**
     * Get status color class
     */
    public function getStatusColorAttribute(): string
    {
        if ($this->status === 'pending') {
            if ($this->pl_status === 'rejected') {
                return 'bg-red-100 text-red-800';
            }
            if ($this->pl_status === 'need_revision') {
                return 'bg-amber-100 text-amber-800';
            }
            if ($this->pl_status === 'pending') {
                return 'bg-orange-100 text-orange-800';
            }
            if (in_array($this->pl_status, ['draft', null, ''])) {
                return 'bg-gray-100 text-gray-800 border border-gray-200';
            }
        }

        return match($this->status) {
            'pending' => 'bg-yellow-100 text-yellow-800',
            'approved' => 'bg-blue-100 text-blue-800',
            'shipping' => 'bg-purple-100 text-purple-800',
            'completed' => 'bg-green-100 text-green-800',
            'pending_cancel_approval' => 'bg-rose-100 text-rose-800 border border-rose-200',
            'cancelled' => 'bg-red-100 text-red-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * Get dashboard status based on Sale + linked PO status + export/invoice status
     * Phù hợp cho cả Đơn hàng bán sẵn kho và Đơn hàng phải đặt thêm (PO/PR)
     */
    public function getDashboardStatusAttribute(): string
    {
        if ($this->cachedDashboardStatus !== null) {
            return $this->cachedDashboardStatus;
        }

        return $this->cachedDashboardStatus = $this->computeDashboardStatus();
    }

    protected function computeDashboardStatus(): string
    {
        // 1. Cancelled
        if ($this->status === 'cancelled') return 'cancelled';

        // 1b. Pending BOD Cancel Approval
        $hasPendingCancelRequest = $this->relationLoaded('cancelRequests')
            ? $this->cancelRequests->contains('status', SaleCancelRequest::STATUS_PENDING)
            : $this->cancelRequests()->where('status', SaleCancelRequest::STATUS_PENDING)->exists();
        if ($hasPendingCancelRequest) {
            return 'pending_cancel_approval';
        }

        // 2. PNL Status
        if ($this->pl_status === 'rejected') return 'pnl_rejected';
        if ($this->pl_status === 'need_revision') return 'pnl_need_revision';

        // 3. Pending Main Approval
        if ($this->status === 'pending') {
            if ($this->pl_status === 'pending') {
                return (int) $this->current_approval_level >= 1
                    ? 'pnl_pending_level2'
                    : 'pnl_pending_level1';
            }
            if (in_array($this->pl_status, ['draft', null, ''])) {
                return 'draft';
            }
            return 'pending';
        }

        // Check completion criteria:
        // Has completed export voucher (Phiếu xuất kho completed)
        $exportsLoaded = $this->relationLoaded('exports');
        $hasCompletedExport = $exportsLoaded
            ? $this->exports->contains('status', 'completed')
            : Export::where('reference_type', 'sale')
                ->where('reference_id', $this->id)
                ->where('status', 'completed')
                ->exists();

        // Has official invoice issued or invoice date set
        $hasOfficialInvoice = !empty($this->invoice_date) || (
            $this->relationLoaded('invoiceRequests')
                ? $this->invoiceRequests->whereIn('status', ['official_issued', 'approved'])->isNotEmpty()
                : $this->invoiceRequests()->whereIn('status', ['official_issued', 'approved'])->exists()
        );

        // Has 100% payment completed
        $isFullyPaid = $this->payment_status === 'paid' || ($this->total > 0 && $this->paid_amount >= $this->total);

        // 4. Completed (Status is explicitly 'completed' OR all 3 conditions: Paid + Invoice Issued + Warehouse Export Completed)
        if ($this->status === 'completed' || ($isFullyPaid && $hasOfficialInvoice && $hasCompletedExport)) {
            return 'completed';
        }

        // 5. Shipping / Invoiced (Status is 'shipping', or export completed, or invoice issued)
        if ($this->status === 'shipping' || $hasCompletedExport || ($hasOfficialInvoice && $isFullyPaid)) {
            return 'invoiced';
        }

        // 6. Check Active Export Requests
        $pendingAdminExport = $exportsLoaded
            ? $this->exports->whereIn('status', ['pending', 'pending_admin'])->isNotEmpty()
            : Export::where('reference_type', 'sale')
                ->where('reference_id', $this->id)
                ->whereIn('status', ['pending', 'pending_admin'])
                ->exists();
        if ($pendingAdminExport) {
            return 'pending_export_approval';
        }

        $pendingInvoiceExport = $exportsLoaded
            ? $this->exports->contains('status', 'pending_invoice')
            : Export::where('reference_type', 'sale')
                ->where('reference_id', $this->id)
                ->where('status', 'pending_invoice')
                ->exists();
        if ($pendingInvoiceExport) {
            return 'invoicing';
        }

        // Official invoice issued, waiting for warehouse export / delivery (not yet exported or fully paid)
        if ($hasOfficialInvoice) {
            return 'invoice_issued';
        }

        // 7. Check Procurement Stage (POs & Order Requests)
        $associatedPos = $this->all_purchase_orders;
        $hasSubmittedOrderRequests = $this->relationLoaded('orderRequests')
            ? $this->orderRequests->whereNotIn('status', [SaleOrderRequest::STATUS_DRAFT, SaleOrderRequest::STATUS_NEED_INFO])->isNotEmpty()
            : $this->orderRequests()->whereNotIn('status', [SaleOrderRequest::STATUS_DRAFT, SaleOrderRequest::STATUS_NEED_INFO])->exists();

        // Check if all physical items in the sale are explicitly marked as stock items or services
        // Chừng nào người dùng chủ động chọn hàng sẵn kho (is_from_stock) thì mới tính là hàng sẵn kho
        $allFromStock = true;
        foreach ($this->items as $item) {
            if ($item->is_service) {
                continue;
            }
            if (!$item->is_from_stock) {
                $allFromStock = false;
                break;
            }
        }

        // PO đã hủy không tính là đã đặt hàng
        $associatedPos = $associatedPos->where('status', '!=', 'cancelled');

        // If no POs and no submitted Order Requests -> Waiting for Sales to submit order request
        if ($associatedPos->isEmpty() && !$hasSubmittedOrderRequests) {
            if ($allFromStock) {
                return 'ready_in_stock';
            } else {
                return 'waiting_sales_order_request';
            }
        }

        // If has submitted Order Requests but no POs created yet -> Waiting for Admin / PO Team
        if ($associatedPos->isEmpty()) {
            return 'waiting_po_order';
        }

        // PO đã đặt đang Hold. PO "Chờ duyệt" đang Hold (trả về Sales sửa) vẫn tính là chưa đặt hàng
        if ($associatedPos->contains(fn ($po) => $po->is_hold && in_array($po->status, self::ORDERED_PO_STATUSES, true))) {
            return 'hold';
        }

        // Còn PO "Chờ đặt" / "Chờ duyệt" (chưa đặt với NCC) -> chưa phải "Đã đặt hàng"
        // (cùng tiêu chí với notOrderedReason, điều kiện gửi yêu cầu xuất hóa đơn)
        if (!$allFromStock && $associatedPos->contains(fn ($po) => !in_array($po->status, self::ORDERED_PO_STATUSES, true))) {
            return 'waiting_po_order';
        }
        // Yêu cầu đặt hàng còn dòng chưa lên PO đủ số lượng
        if (!$allFromStock && $this->orderRequestItemsNotOnPo()->isNotEmpty()) {
            return 'waiting_po_order';
        }

        // Determine overall procurement status
        if ($this->isFullyReceived()) {
            $status = 'received';
            
            $latestInvoice = $this->relationLoaded('invoiceRequests')
            ? $this->invoiceRequests->sortByDesc('id')->first()
            : $this->invoiceRequests()->latest()->first();
            if ($latestInvoice && in_array($latestInvoice->status, ['pending', 'draft_issued', 'draft']) && empty($this->invoice_date)) {
                $status = 'invoicing';
            }
            return $status;
        }

        // If not fully received, determine if it's 'ordered' or 'in_transit'
        $hasInTransit = $associatedPos->contains(function($po) {
            return in_array($po->status, ['shipping', 'partial_received']);
        });

        if ($hasInTransit) {
            return 'in_transit';
        }

        return 'ordered';
    }

    /**
     * Get dashboard status label (Vietnamese)
     */
    public function getDashboardStatusLabelAttribute(): string
    {
        return match($this->dashboard_status) {
            'draft' => 'Nháp',
            'pending' => 'Chờ duyệt đơn hàng',
            'pnl_pending' => 'Chờ duyệt PNL',
            'pnl_pending_level1' => 'Chờ duyệt PNL cấp 1',
            'pnl_pending_level2' => 'Chờ duyệt PNL cấp 2',
            'pnl_rejected' => 'PNL bị từ chối',
            'pnl_need_revision' => 'Cần sửa PNL',
            'ready_in_stock' => 'Hàng sẵn kho',
            'waiting_sales_order_request' => 'Chờ Sales yêu cầu đặt hàng',
            'waiting_po_order' => 'Chờ Admin / PO Team xử lý',
            'waiting_order' => 'Chờ đặt hàng',
            'ordered' => 'Đã đặt hàng',
            'in_transit' => 'Chờ hàng về',
            'hold' => 'Hold',
            'received' => 'Hàng đã về',
            'pending_export_approval' => 'Chờ duyệt xuất kho',
            'invoicing' => 'Chờ KT xuất HĐ',
            'invoice_issued' => 'Đã xuất HĐ - Chờ xuất kho',
            'invoiced' => $this->delivery_date ? 'Chờ thanh toán' : 'Giao hàng',
            'completed' => 'Hoàn thành',
            'pending_cancel_approval' => 'Chờ BOD duyệt hủy',
            'cancelled' => 'Đã hủy',
            default => 'Không xác định',
        };
    }

    /**
     * Get dashboard status color class
     */
    public function getDashboardStatusColorAttribute(): string
    {
        return match($this->dashboard_status) {
            'draft' => 'bg-gray-100 text-gray-800 border border-gray-200',
            'pending' => 'bg-yellow-100 text-yellow-800',
            'pnl_pending' => 'bg-orange-100 text-orange-800',
            'pnl_pending_level1' => 'bg-amber-100 text-amber-800 border border-amber-200',
            'pnl_pending_level2' => 'bg-purple-100 text-purple-800 border border-purple-200',
            'pnl_rejected' => 'bg-red-100 text-red-800',
            'pnl_need_revision' => 'bg-amber-100 text-amber-800',
            'ready_in_stock' => 'bg-blue-100 text-blue-800',
            'waiting_sales_order_request' => 'bg-amber-100 text-amber-800',
            'waiting_po_order' => 'bg-indigo-100 text-indigo-800',
            'waiting_order' => 'bg-indigo-100 text-indigo-800',
            'ordered' => 'bg-indigo-100 text-indigo-800',
            'in_transit' => 'bg-purple-100 text-purple-800',
            'hold' => 'bg-orange-100 text-orange-800',
            'received' => 'bg-emerald-100 text-emerald-800',
            'pending_export_approval' => 'bg-orange-100 text-orange-800',
            'invoicing' => 'bg-cyan-100 text-cyan-800',
            'invoice_issued' => 'bg-teal-100 text-teal-800',
            'invoiced' => $this->delivery_date ? 'bg-orange-100 text-orange-800' : 'bg-amber-100 text-amber-800',
            'completed' => 'bg-green-100 text-green-800',
            'pending_cancel_approval' => 'bg-rose-100 text-rose-800 border border-rose-200',
            'cancelled' => 'bg-red-100 text-red-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * Get dashboard step index (0 to 7)
     */
    public function getDashboardStepAttribute(): int
    {
        return match($this->dashboard_status) {
            'draft' => 0,
            'pending' => 0,
            'pnl_pending' => 0,
            'pnl_pending_level1' => 0,
            'pnl_pending_level2' => 0,
            'pnl_rejected' => 0,
            'pnl_need_revision' => 0,
            'ready_in_stock' => 1,
            'waiting_sales_order_request' => 1,
            'waiting_po_order' => 1,
            'waiting_order' => 1,
            'ordered' => 2,
            'in_transit' => 3,
            'received' => 4,
            'pending_export_approval' => 4,
            'invoicing' => 5,
            'invoice_issued' => 5,
            'invoiced' => 6,
            'completed' => 7,
            'hold' => 3,
            'pending_cancel_approval' => 0,
            'cancelled' => -1,
            default => 0,
        };
    }

    /**
     * Get type label
     */
    public function getTypeLabelAttribute(): string
    {
        return match($this->type) {
            'retail' => 'Bán lẻ',
            'project' => 'Bán theo dự án',
            default => 'Không xác định',
        };
    }

    /**
     * Xác định hạn thanh toán hiện tại của đơn.
     *
     * Đơn có lộ trình thanh toán: chỉ dùng hạn của đợt chưa thu gần nhất. Nếu đợt
     * đó chưa tới mốc (VD: chưa giao hàng) thì chưa có hạn -> trả về nhãn chờ,
     * KHÔNG suy ra hạn từ ngày hóa đơn + công nợ khách hàng.
     * Đơn không có lộ trình: dùng payment_due_date, sau đó ngày HĐ + công nợ KH.
     *
     * @return array{date: ?\Carbon\Carbon, waiting: ?string, schedule: ?SalePaymentSchedule}
     */
    public function resolvePaymentDue(): array
    {
        $schedules = $this->relationLoaded('paymentSchedules')
            ? $this->paymentSchedules
            : $this->paymentSchedules()->get();

        if ($schedules->isNotEmpty()) {
            $unpaid = $schedules->where('status', '!=', 'paid')->sortBy('sort_order')->first();
            if (!$unpaid) {
                return ['date' => null, 'waiting' => null, 'schedule' => null];
            }
            if ($unpaid->due_date) {
                return ['date' => \Carbon\Carbon::parse($unpaid->due_date)->startOfDay(), 'waiting' => null, 'schedule' => $unpaid];
            }

            $waiting = match ($unpaid->trigger_type) {
                'ON_GOODS_DELIVERED', 'ON_DELIVERY_NOTICE' => 'Chờ giao hàng',
                'ON_INVOICE_ISSUED' => 'Chờ xuất HĐ',
                'ON_CONTRACT_SIGNED', 'BEFORE_EXPORT' => $this->pl_status === 'approved' ? 'Chờ xuất kho' : 'Chờ duyệt P&L',
                default => 'Chờ sự kiện',
            };

            return ['date' => null, 'waiting' => $waiting, 'schedule' => $unpaid];
        }

        if ($this->payment_due_date) {
            return ['date' => \Carbon\Carbon::parse($this->payment_due_date)->startOfDay(), 'waiting' => null, 'schedule' => null];
        }

        if ($this->invoice_date) {
            $debtDays = (int) ($this->customer?->debt_days ?? 0);
            $debtDays = $debtDays > 0 ? $debtDays : 30;

            return ['date' => \Carbon\Carbon::parse($this->invoice_date)->addDays($debtDays)->startOfDay(), 'waiting' => null, 'schedule' => null];
        }

        return ['date' => null, 'waiting' => 'Chờ xuất HĐ', 'schedule' => null];
    }

    /**
     * Get payment status label
     */
    public function getPaymentStatusLabelAttribute(): string
    {
        $base = match($this->payment_status) {
            'unpaid' => 'Chưa thanh toán',
            'partial' => 'Thanh toán một phần',
            'paid' => 'Đã thanh toán',
            default => 'Chưa thanh toán',
        };

        // Thêm trạng thái tới hạn / quá hạn
        if ($this->payment_status !== 'paid') {
            $dueDate = $this->resolvePaymentDue()['date'];

            if ($dueDate) {
                $today = now()->startOfDay();
                $daysUntilDue = $today->diffInDays($dueDate, false);

                if ($daysUntilDue < 0) {
                    return 'Quá hạn ' . abs($daysUntilDue) . ' ngày';
                } elseif ($daysUntilDue <= 3) {
                    return 'Tới hạn' . ($daysUntilDue > 0 ? " ({$daysUntilDue} ngày)" : ' (Hôm nay)');
                }
            }
        }

        return $base;
    }

    /**
     * Get payment status color
     */
    public function getPaymentStatusColorAttribute(): string
    {
        // Ưu tiên hiển thị trạng thái tới hạn / quá hạn
        if ($this->payment_status !== 'paid') {
            $dueDate = $this->resolvePaymentDue()['date'];

            if ($dueDate) {
                $today = now()->startOfDay();
                $daysUntilDue = $today->diffInDays($dueDate, false);

                if ($daysUntilDue < 0) {
                    return 'bg-red-600 text-white animate-pulse';
                } elseif ($daysUntilDue <= 3) {
                    return 'bg-orange-500 text-white';
                }
            }
        }

        return match($this->payment_status) {
            'unpaid' => 'bg-red-100 text-red-800',
            'partial' => 'bg-yellow-100 text-yellow-800',
            'paid' => 'bg-green-100 text-green-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * Calculate total cost from expenses
     * Tính tổng chi phí từ P&L (sale_items) thay vì sale_expenses
     */
    public function calculateTotalCost(): void
    {
        $totalCost = 0;
        
        // 1. Chi phí từ các item (Standard OpEx)
        foreach ($this->items as $item) {
            $costBase = $item->cost_total ?: 0;
            
            // Chi phí Tài chính
            if (!is_null($item->finance_cost_percent) && $item->finance_cost_percent > 0) {
                $totalCost += ($costBase * $item->finance_cost_percent / 100);
            }
            
            // Lãi vay phát sinh (% hoặc fixed)
            if (!is_null($item->overdue_interest_percent) && $item->overdue_interest_percent > 0) {
                $totalCost += ($costBase * $item->overdue_interest_percent / 100);
            } else {
                $totalCost += ($item->overdue_interest_cost ?: 0);
            }
            
            // Chi phí Quản lí
            if (!is_null($item->management_cost_percent) && $item->management_cost_percent > 0) {
                $totalCost += ($costBase * $item->management_cost_percent / 100);
            }
            
            // 24x7 Support
            if (!is_null($item->support_247_cost_percent) && $item->support_247_cost_percent > 0) {
                $totalCost += ($costBase * $item->support_247_cost_percent / 100);
            }
            
            // Other Support
            if (!is_null($item->other_support_cost) && $item->other_support_cost > 0) {
                $totalCost += ($costBase * $item->other_support_cost / 100);
            }
            
            // POC / Triển khai / Thuế nhà thầu: VND hoặc % trên giá vốn dòng
            if (! is_null($item->technical_poc_percent) && $item->technical_poc_percent > 0) {
                $totalCost += ($costBase * (float) $item->technical_poc_percent / 100);
            } else {
                $totalCost += ($item->technical_poc_cost ?: 0);
            }

            if (! is_null($item->implementation_cost_percent) && $item->implementation_cost_percent > 0) {
                $totalCost += ($costBase * (float) $item->implementation_cost_percent / 100);
            } else {
                $totalCost += ($item->implementation_cost ?: 0);
            }

            if (! is_null($item->contractor_tax_percent) && $item->contractor_tax_percent > 0) {
                $totalCost += ($costBase * (float) $item->contractor_tax_percent / 100);
            } else {
                $totalCost += ($item->contractor_tax ?: 0);
            }

            // Thuế cloud (tính theo dòng khi được chọn)
            $totalCost += ($item->cloud_tax ?: 0);
        }

        // 2. Chi phí bổ sung từ bảng sale_expenses (loại trừ các loại đã tính ở trên nếu là dạng đồng bộ)
        $standardTypes = \App\Models\SaleExpense::PNL_STANDARD_TYPES;

        $costBaseTotal = $this->getCostOfGoodsSold();

        foreach ($this->expenses as $expense) {
            // Nếu là loại standard và đã được sync vào item thì bỏ qua để tránh tính trùng
            // (Thường fixed expenses sẽ được sync vào technical_poc_cost hoặc implementation_cost)
            if (in_array($expense->type, $standardTypes)) continue;

            if ($expense->input_mode === 'percent') {
                $totalCost += ($costBaseTotal * ($expense->percent_value / 100));
            } else {
                $totalCost += ($expense->amount ?: 0);
            }
        }
        
        $this->cost = round($totalCost);
    }

    /**
     * Get total cost of goods sold (giá vốn hàng bán)
     */
    public function getCostOfGoodsSold(): float
    {
        return $this->items()->sum('cost_total');
    }

    /**
     * Calculate margin
     * Margin = Doanh thu thuần - Giá vốn - Tổng chi phí (khớp 100% với bảng P&L)
     */
    public function calculateMargin(): void
    {
        $this->loadMissing(['items', 'expenses']);

        // Revenue Excl VAT — khớp với P&L: sum(revenue_total) * (1 - discount%)
        $discountAmount = $this->subtotal * ($this->discount / 100);
        $netRevenue = $this->subtotal - $discountAmount;

        $totalNetProfit = 0;

        foreach ($this->items as $item) {
            $itemRevenue = ($item->total ?: 0) * (1 - ($this->discount ?? 0) / 100);
            $costTotal   = $item->cost_total ?: 0;

            // Gross profit per row
            $grossProfit = $itemRevenue - $costTotal;

            // --- Tính chi phí OpEx từng dòng (logic giống P&L JS) ---
            $financeV = 0;
            if (!is_null($item->finance_cost_percent) && floatval($item->finance_cost_percent) > 0) {
                $financeV = round($costTotal * $item->finance_cost_percent / 100);
            }

            $overdueV = 0;
            if (!is_null($item->overdue_interest_percent) && floatval($item->overdue_interest_percent) > 0) {
                $overdueV = round($costTotal * $item->overdue_interest_percent / 100);
            } else {
                $overdueV = round($item->overdue_interest_cost ?: 0);
            }

            $mgmtV = 0;
            if (!is_null($item->management_cost_percent) && floatval($item->management_cost_percent) > 0) {
                $mgmtV = round($costTotal * $item->management_cost_percent / 100);
            }

            $supportV = 0;
            if (!is_null($item->support_247_cost_percent) && floatval($item->support_247_cost_percent) > 0) {
                $supportV = round($costTotal * $item->support_247_cost_percent / 100);
            }

            $otherV = 0;
            if (!is_null($item->other_support_cost) && floatval($item->other_support_cost) > 0) {
                $otherV = round($costTotal * $item->other_support_cost / 100);
            }

            // POC
            $pocV = 0;
            if (!is_null($item->technical_poc_percent) && floatval($item->technical_poc_percent) > 0) {
                $pocV = round($costTotal * $item->technical_poc_percent / 100);
            } else {
                $pocV = round($item->technical_poc_cost ?: 0);
            }

            // Implementation
            $impV = 0;
            if (!is_null($item->implementation_cost_percent) && floatval($item->implementation_cost_percent) > 0) {
                $impV = round($costTotal * $item->implementation_cost_percent / 100);
            } else {
                $impV = round($item->implementation_cost ?: 0);
            }

            // Contractor tax
            $taxV = round($item->contractor_tax ?: 0);

            // Thuế cloud
            $cloudTaxV = round($item->cloud_tax ?: 0);

            // Tổng chi phí dòng (chi phí bổ sung của đơn được trừ 1 lần ở cấp đơn bên dưới,
            // không cộng extra_expenses_data theo dòng vì có thể còn ID chi phí cũ đã bị xóa)
            $rowTotalCosts = $financeV + $overdueV + $mgmtV + $supportV + $otherV + $pocV + $impV + $taxV + $cloudTaxV;

            // Net profit dòng
            $rowNetProfit = $grossProfit - $rowTotalCosts;
            $totalNetProfit += $rowNetProfit;
        }

        $totalNetProfit -= $this->pnlExtraExpensesTotal();

        $this->margin = round($totalNetProfit);
        $this->cost = round($netRevenue - $this->getCostOfGoodsSold() - $totalNetProfit); // Giữ sync field cost

        if ($netRevenue > 0) {
            $this->margin_percent = ($this->margin / $netRevenue) * 100;
            $this->margin_percent = max(-999.99, min(999.99, $this->margin_percent));
        } else {
            $this->margin_percent = 0;
        }
    }

    /**
     * % margin chưa làm tròn: margin_percent lưu sẵn 2 số lẻ, làm tròn tiếp sẽ lệch 0.1 so với P&L.
     */
    public function exactMarginPercent(): float
    {
        $netRevenue = (float) $this->subtotal * (1 - (float) $this->discount / 100);

        return $netRevenue > 0 ? (float) $this->margin / $netRevenue * 100 : 0.0;
    }

    /**
     * Tổng "Chi phí bổ sung P&L" của đơn: trừ 1 lần ở cấp đơn khi tính margin.
     * Khoản dạng % tính trên tổng giá vốn.
     */
    public function pnlExtraExpensesTotal(): float
    {
        $this->loadMissing(['items', 'expenses']);

        $costBase = (float) $this->items->sum('cost_total');

        return (float) $this->expenses
            ->reject(fn ($expense) => in_array($expense->type, \App\Models\SaleExpense::PNL_STANDARD_TYPES))
            ->sum(fn ($expense) => $expense->input_mode === 'percent'
                ? round($costBase * ($expense->percent_value / 100))
                : round((float) ($expense->amount ?? 0)));
    }

    /**
     * Get expenses by type
     */
    public function getExpensesByType(string $type): float
    {
        return $this->expenses()->where('type', $type)->sum('amount');
    }

    /**
     * Check if margin is negative (loss)
     */
    public function hasNegativeMargin(): bool
    {
        return $this->margin < 0;
    }

    /**
     * Get margin status color
     */
    public function getMarginColorAttribute(): string
    {
        if ($this->margin < 0) {
            return 'text-red-600';
        } elseif ($this->margin_percent < 10) {
            return 'text-yellow-600';
        } else {
            return 'text-green-600';
        }
    }

    /**
     * Update debt amount
     */
    public function updateDebt(): void
    {
        $this->debt_amount = $this->total - $this->paid_amount;
        
        // Update foreign debt if applicable
        if ($this->exchange_rate > 0) {
            $this->debt_amount_foreign = $this->total_foreign - $this->paid_amount_foreign;
        }

        // Auto allocate paid_amount to milestones in order
        if ($this->exists) {
            $schedules = $this->paymentSchedules()->orderBy('sort_order')->get();
            if ($schedules->isNotEmpty()) {
                $remainingPaid = (float) $this->paid_amount;
                $total = (float) $this->total;
                
                // Đợt do người xác nhận thu: kể cả đang "Chờ Finance" (tải thêm UNC) hoặc bị từ chối UNC mà vẫn còn số đã thu,
                // nếu không số đã thu đó bị coi là tiền dư và dồn sang đợt sau
                $isManual = fn ($ms) => !in_array($ms->confirmed_by, ['System Auto', null, ''], true)
                    && (in_array($ms->status, ['paid', 'partially_paid'], true) || (float)$ms->paid_amount > 0);

                // Pass 1: Subtract manually confirmed milestones first
                foreach ($schedules as $ms) {
                    if ($isManual($ms)) {
                        // Đợt đã thu đủ nhưng paid_amount bị mất (dữ liệu cũ) -> trừ theo số tiền đợt để không phân bổ trùng sang đợt sau
                        // (không ghi lại; dữ liệu cũ sửa bằng lệnh payments:fix-lost-milestone-paid)
                        $msPaid = (float)($ms->paid_amount ?? 0);
                        if ($ms->status === 'paid' && $msPaid <= 0) {
                            $msPaid = (float)$ms->amount;
                        }
                        $remainingPaid -= $msPaid;
                    }
                }
                
                // Pass 2: Auto allocate/deallocate the leftover
                foreach ($schedules as $ms) {
                    if ($isManual($ms)) {
                        continue;
                    }
                    
                    $percent = (float) $ms->percentage;
                    $amount = (float)$ms->amount > 0 ? (float)$ms->amount : round(($total * $percent) / 100, 2);
                    
                    if ($amount > 0 && $remainingPaid >= $amount) {
                        $ms->status = 'paid';
                        $ms->paid_amount = $amount;
                        $ms->confirmed_by = 'System Auto';
                        $ms->confirmed_at = now();
                        $ms->save();
                        $remainingPaid -= $amount;
                    } elseif ($amount > 0 && $remainingPaid > 0) {
                        $ms->status = 'partially_paid';
                        $ms->paid_amount = $remainingPaid;
                        $ms->confirmed_by = 'System Auto';
                        $ms->confirmed_at = now();
                        $ms->save();
                        $remainingPaid = 0;
                    } else {
                        if (in_array($ms->confirmed_by, ['System Auto', null, ''])) {
                            $ms->status = 'pending';
                            $ms->paid_amount = 0;
                            $ms->confirmed_by = null;
                            $ms->confirmed_at = null;
                            $ms->save();
                        }
                    }
                }
            }
        } else {
            $milestones = $this->payment_terms ?? [];
            if (!empty($milestones)) {
                $remainingPaid = (float) $this->paid_amount;
                $total = (float) $this->total;
                
                // Pass 1: Subtract manually confirmed milestones first
                foreach ($milestones as $index => &$ms) {
                    $status = $ms['status'] ?? 'unpaid';
                    $confirmedBy = $ms['confirmed_by'] ?? '';
                    if ($status === 'paid' && !in_array($confirmedBy, ['System Auto', null, ''])) {
                        $percent = (float) ($ms['percentage'] ?? ($ms['percent'] ?? 0));
                        $amount = isset($ms['amount']) && (float)$ms['amount'] > 0
                            ? (float)$ms['amount']
                            : round(($total * $percent) / 100, 2);
                        $remainingPaid -= $amount;
                    }
                }
                
                // Pass 2: Auto allocate/deallocate the leftover
                foreach ($milestones as $index => &$ms) {
                    $status = $ms['status'] ?? 'unpaid';
                    $confirmedBy = $ms['confirmed_by'] ?? '';
                    if ($status === 'paid' && !in_array($confirmedBy, ['System Auto', null, ''])) {
                        continue;
                    }
                    
                    $percent = (float) ($ms['percentage'] ?? ($ms['percent'] ?? 0));
                    $amount = isset($ms['amount']) && (float)$ms['amount'] > 0
                        ? (float)$ms['amount']
                        : round(($total * $percent) / 100, 2);
                    
                    if ($amount > 0 && $remainingPaid >= $amount) {
                        if (($ms['status'] ?? '') !== 'paid') {
                            $ms['status'] = 'paid';
                            $ms['confirmed_by'] = 'System Auto';
                            $ms['confirmed_at'] = now()->toDateTimeString();
                        }
                        $remainingPaid -= $amount;
                    } else {
                        if (($ms['status'] ?? '') === 'paid' && in_array($ms['confirmed_by'] ?? '', ['System Auto', null, ''])) {
                            $ms['status'] = 'unpaid';
                            unset($ms['confirmed_by']);
                            unset($ms['confirmed_at']);
                        }
                    }
                }
                $this->payment_terms = $milestones;
            }
        }

        // Update payment status
        if ($this->paid_amount <= 0) {
            $this->payment_status = 'unpaid';
        } elseif ($this->paid_amount >= $this->total) {
            $this->payment_status = 'paid';
        } else {
            $this->payment_status = 'partial';
        }
    }

    /**
     * Đơn đã thanh toán bị khóa trang Sửa đơn, trừ khi P&L đang bị trả lại (Bị từ chối / Cần chỉnh sửa)
     * để Sales cập nhật lại sản phẩm (P/N) theo yêu cầu. Quản trị viên (Super Admin, Admin) vẫn sửa được.
     */
    public function isEditLockedByPayment(?User $user = null): bool
    {
        $user ??= auth()->user();
        if ($user && $user->hasAnyRole(['super_admin', 'admin'])) {
            return false;
        }

        return $this->hasPayment() && !in_array($this->pl_status, ['rejected', 'need_revision'], true);
    }

    /**
     * Check if the sale order has received any payment
     */
    public function hasPayment(): bool
    {
        if ((float) $this->paid_amount > 0) {
            return true;
        }

        if (in_array($this->payment_status, ['partial', 'paid'], true)) {
            return true;
        }

        if ($this->paymentSchedules->contains(fn($s) => (float)$s->paid_amount > 0 || in_array($s->status, ['paid', 'partial', 'partially_paid', 'confirmed'], true))) {
            return true;
        }

        return PaymentHistory::where('sale_id', $this->id)->exists();
    }

    /**
     * Get polymorphic exports relationship.
     */
    public function exports()
    {
        return $this->hasMany(Export::class, 'reference_id')->where('reference_type', 'sale');
    }

    /**
     * Auto transition Sale status to completed if fully paid and export completed.
     */
    public function checkAndAutoRecordCompletion(): void
    {
        $isFullyPaid = $this->payment_status === 'paid' || ($this->total > 0 && $this->paid_amount >= $this->total);
        $hasCompletedExport = $this->exports()->where('status', 'completed')->exists();
        
        if ($isFullyPaid && $hasCompletedExport) {
            if ($this->status !== 'completed') {
                $this->status = 'completed';
                $this->save();
            }
        }
    }

    /**
     * Compute and get detailed payment conditions status
     */
    public function getPaymentConditionStatus(): array
    {
        if ($this->exists) {
            $milestones = $this->paymentSchedules()->orderBy('sort_order')->get()->map(function($s) {
                return [
                    'id' => $s->id,
                    'trigger_type' => $s->trigger_type,
                    'milestone_name' => $s->milestone_name,
                    'percentage' => $s->percentage,
                    'amount' => $s->amount,
                    'paid_amount' => (float)$s->paid_amount,
                    'timing' => $s->trigger_type === 'ON_CONTRACT_SIGNED' ? 'after_contract' : ($s->trigger_type === 'ON_GOODS_DELIVERED' ? 'after_delivery' : ($s->trigger_type === 'ON_INVOICE_ISSUED' ? 'after_invoice' : ($s->trigger_type === 'ON_DELIVERY_NOTICE' ? 'after_delivery_notice' : ($s->trigger_type === 'BEFORE_EXPORT' ? 'before_export' : $s->trigger_type)))),
                    'required_before' => $s->blocking_stage === 'BLOCK_PO_SEND' ? 'before_order' : ($s->blocking_stage === 'BLOCK_WAREHOUSE_EXPORT' ? 'before_export' : 'after_delivery'),
                    'is_blocking' => $s->blocking_stage ? 'yes' : 'no',
                    'required_docs' => $s->required_docs,
                    'status' => $s->status === 'exception_approved' 
                        ? ($s->blocking_stage === 'BLOCK_PO_SEND' ? 'approved_preload' : 'approved_export_before_payment') 
                        : $s->status,
                    'due_days' => $s->due_days,
                    'due_date' => $s->due_date ? $s->due_date->format('Y-m-d') : null,
                    'proof_file_path' => $s->proof_file_path,
                    'bod_approval_file_path' => $s->bod_approval_file_path,
                    'confirmed_by' => $s->confirmed_by,
                    'confirmed_at' => $s->confirmed_at,
                    'delegated_to_id' => $s->delegated_to_id,
                ];
            })->toArray();
        } else {
            $milestones = $this->payment_terms ?? [];
        }
        $total = (float) $this->total;
        $paid = (float) $this->paid_amount;
        
        $eligibleForOrder = true;
        $eligibleForExport = true;
        
        $pendingOrderMilestones = [];
        $pendingExportMilestones = [];
        
        // Find completed delivery date if any
        $deliveryDate = $this->delivery_date ? \Carbon\Carbon::parse($this->delivery_date) : null;
        if (!$deliveryDate) {
            $completedExport = Export::where('reference_id', $this->id)
                ->where('reference_type', 'sale')
                ->where('status', 'completed')
                ->latest()
                ->first();
            if ($completedExport) {
                $deliveryDate = $completedExport->date ? \Carbon\Carbon::parse($completedExport->date) : \Carbon\Carbon::parse($completedExport->updated_at);
            }
        }
        
        $invoiceDate = $this->invoice_date ? \Carbon\Carbon::parse($this->invoice_date) : null;
        $today = \Carbon\Carbon::today();
        
        $updatedMilestones = [];
        $allPaid = true;
        
        foreach ($milestones as $index => $ms) {
            $name = $ms['milestone_name'] ?? ($ms['label'] ?? ('Đợt ' . ($index + 1)));
            $percent = (float) ($ms['percentage'] ?? ($ms['percent'] ?? 0));
            $amount = isset($ms['amount']) && (float)$ms['amount'] > 0
                ? (float)$ms['amount']
                : round(($total * $percent) / 100, 2);
            
            $requiredBefore = $ms['required_before'] ?? 'after_delivery';
            $status = $ms['status'] ?? 'unpaid';
            $timing = $ms['timing'] ?? 'after_contract';
            $dueDays = (int) ($ms['due_days'] ?? ($ms['days'] ?? 0));
            
            $dueDate = null;
            if (isset($ms['due_date']) && $ms['due_date']) {
                $dueDate = \Carbon\Carbon::parse($ms['due_date']);
            } else {
                // Auto calculate due date
                if ($requiredBefore === 'after_delivery' || $timing === 'after_delivery') {
                    if ($deliveryDate) {
                        $dueDate = $deliveryDate->copy()->addDays($dueDays);
                    }
                } elseif ($timing === 'after_invoice') {
                    if ($invoiceDate) {
                        $dueDate = $invoiceDate->copy()->addDays($dueDays);
                    }
                }
            }
            
            $overdueDays = 0;
            // Update status based on due dates if not paid / partially paid / approved / pending finance
            if (!in_array($status, ['paid', 'partially_paid', 'pending_finance', 'waived', 'approved_preload', 'approved_export_before_payment', 'exception_approved'])) {
                if ($dueDate) {
                    if ($today->gt($dueDate)) {
                        $status = 'overdue';
                        $overdueDays = $today->diffInDays($dueDate);
                    } elseif ($today->equalTo($dueDate)) {
                        $status = 'due';
                    } else {
                        $status = 'not_yet_due';
                    }
                } else {
                    $status = 'unpaid';
                }
            }
            
            if ($status !== 'paid') {
                $allPaid = false;
            }
            
            // Check eligibility blocks
            $isBlocking = ($ms['is_blocking'] ?? 'yes') === 'yes';
            if ($requiredBefore === 'before_order' && $isBlocking) {
                if ($status !== 'paid' && $status !== 'approved_preload' && $status !== 'exception_approved') {
                    $eligibleForOrder = false;
                    $pendingOrderMilestones[] = $name;
                }
            } elseif ($requiredBefore === 'before_export' && $isBlocking) {
                if ($status !== 'paid' && $status !== 'approved_export_before_payment' && $status !== 'approved_preload' && $status !== 'exception_approved') {
                    $eligibleForExport = false;
                    $pendingExportMilestones[] = $name;
                }
            }
            
            $updatedMilestones[] = [
                'id' => $ms['id'] ?? null,
                'trigger_type' => $ms['trigger_type'] ?? null,
                'milestone_name' => $name,
                'percentage' => $percent,
                'amount' => $amount,
                'paid_amount' => (float)($ms['paid_amount'] ?? 0),
                'timing' => $timing,
                'required_before' => $requiredBefore,
                'is_blocking' => $isBlocking ? 'yes' : 'no',
                'required_docs' => $ms['required_docs'] ?? 'none',
                'status' => $status,
                'due_days' => $dueDays,
                'due_date' => $dueDate ? $dueDate->format('Y-m-d') : null,
                'overdue_days' => $overdueDays,
                'proof_file_path' => $ms['proof_file_path'] ?? null,
                'bod_approval_file_path' => $ms['bod_approval_file_path'] ?? null,
                'confirmed_by' => $ms['confirmed_by'] ?? null,
                'confirmed_at' => $ms['confirmed_at'] ?? null,
            ];
        }
        
        // If sale-level exception is active, bypass blocks
        if ($this->is_payment_exception) {
            $eligibleForOrder = true;
            $eligibleForExport = true;
        }
        
        return [
            'eligible_for_order' => $eligibleForOrder,
            'eligible_for_export' => $eligibleForExport,
            'pending_order_milestones' => $pendingOrderMilestones,
            'pending_export_milestones' => $pendingExportMilestones,
            'milestones' => $updatedMilestones,
            'all_paid' => $allPaid,
            'has_exception' => (bool) $this->is_payment_exception,
        ];
    }

    /**
     * Kho xuất mặc định cho yêu cầu xuất kho: toàn License -> Kho License, đơn dự án -> Kho dự án, còn lại -> Kho runrate.
     * $items: các dòng hàng của đợt xuất (mặc định toàn bộ dòng của đơn).
     */
    public function defaultExportWarehouseId($items = null): ?int
    {
        $items = collect($items ?? $this->items)->reject(fn ($i) => $i->is_service)->values();

        // Ưu tiên kho đang thực sự chứa hàng đã nhập cho đơn này (VD license FC2-… nhập vào Kho license
        // nhưng đơn bị tính là đơn dự án): mọi dòng cùng một kho thì chọn kho đó.
        $stockWarehouses = $items->map(fn ($i) => $this->stockWarehouseIdForProduct((int) $i->product_id));
        if ($stockWarehouses->isNotEmpty() && $stockWarehouses->every(fn ($id) => $id !== null) && $stockWarehouses->unique()->count() === 1) {
            return (int) $stockWarehouses->first();
        }

        if ($items->isNotEmpty() && $items->every(fn ($i) => SaleItem::looksLikeLicense($i))) {
            $code = 'WH_LICENSE';
        } elseif ($this->isProjectOrder()) {
            $code = 'WH_PROJECT';
        } else {
            $code = 'WH_RUNRATE';
        }

        return Warehouse::where('code', $code)->value('id');
    }

    /**
     * Kho có nhiều hàng còn tồn nhất của sản phẩm, trong số hàng nhập từ PO đặt cho đơn này. null = chưa có hàng.
     */
    public function stockWarehouseIdForProduct(int $productId): ?int
    {
        if ($productId <= 0) {
            return null;
        }

        $saleId = $this->id;
        $row = ProductItem::where('product_id', $productId)
            ->where('status', ProductItem::STATUS_IN_STOCK)
            ->whereHas('import.purchaseOrder.items', function ($q) use ($productId, $saleId) {
                $q->where('product_id', $productId)
                    ->whereHas('saleOrderRequestItem.saleOrderRequest', fn ($r) => $r->where('sale_id', $saleId));
            })
            ->selectRaw('warehouse_id, SUM(quantity) as qty')
            ->groupBy('warehouse_id')
            ->orderByDesc('qty')
            ->first();

        return $row?->warehouse_id ? (int) $row->warehouse_id : null;
    }

    /**
     * Kho xuất cho một dòng phiếu xuất: giữ kho đã chọn nếu kho đó đủ hàng; nếu không, lấy kho đang chứa hàng
     * nhập cho đơn, rồi tới kho còn nhiều hàng nhất. Tránh dòng license bị kiểm tra tồn ở Kho dự án.
     */
    public function exportWarehouseIdForProduct(int $productId, int $quantity, ?int $preferredWarehouseId): ?int
    {
        $inStock = fn () => ProductItem::where('product_id', $productId)->where('status', ProductItem::STATUS_IN_STOCK);

        if ($preferredWarehouseId && $inStock()->where('warehouse_id', $preferredWarehouseId)->sum('quantity') >= $quantity) {
            return (int) $preferredWarehouseId;
        }

        if ($saleWarehouseId = $this->stockWarehouseIdForProduct($productId)) {
            return $saleWarehouseId;
        }

        $best = $inStock()->selectRaw('warehouse_id, SUM(quantity) as qty')
            ->groupBy('warehouse_id')->orderByDesc('qty')->first();

        return $best?->warehouse_id ? (int) $best->warehouse_id : ($preferredWarehouseId ?: null);
    }

    /**
     * Determine if this Sale order is a Project Order (Hàng có mã dự án / Đơn hàng dự án)
     */
    public function isProjectOrder(): bool
    {
        if (!empty($this->project_id)) {
            return true;
        }
        if ($this->type === 'project') {
            return true;
        }
        // Kiểm tra từng dòng tốn truy vấn, trang chi tiết gọi nhiều lần -> nhớ kết quả trong request
        return $this->isProjectOrderCache ??= $this->items->contains(fn ($item) => $item->isProjectItem());
    }

    private ?bool $isProjectOrderCache = null;

    /**
     * Check if a new invoice request can still be created (has remaining un-invoiced quantity)
     */
    /** Trạng thái PO tính là đã đặt hàng với NCC (từ "Đã đặt" trở đi). */
    public const ORDERED_PO_STATUSES = ['approved', 'sent', 'confirmed', 'shipping', 'partial_received', 'received', 'completed'];

    /**
     * Lý do chưa được gửi yêu cầu xuất hóa đơn; null = được gửi.
     * Quy tắc: P&L đã duyệt và hàng cần đặt đã được đặt (được XHĐ trước khi hàng về).
     */
    public function invoiceRequestBlockReason(): ?string
    {
        if (!$this->isPnlApproved()) {
            return 'P&L chưa được duyệt. Chỉ được yêu cầu xuất hóa đơn khi P&L đã duyệt.';
        }

        $notOrdered = $this->notOrderedReason();
        if ($notOrdered) {
            return "Đơn hàng chưa đặt hàng xong: {$notOrdered}. Chỉ được yêu cầu xuất hóa đơn sau khi đã đặt hàng.";
        }

        return null;
    }

    /**
     * Mô tả phần hàng chưa đặt với NCC; null = đã đặt đủ hoặc không cần đặt
     * (toàn bộ là hàng sẵn kho / dịch vụ).
     */
    public function notOrderedReason(): ?string
    {
        $needsOrder = $this->items->contains(fn ($item) => !$item->is_service && !$item->is_from_stock);
        if (!$needsOrder) {
            return null;
        }

        $pos = $this->all_purchase_orders->where('status', '!=', 'cancelled');
        if ($pos->isEmpty()) {
            return 'chưa có PO đặt hàng';
        }

        $waiting = $pos->reject(fn ($po) => in_array($po->status, self::ORDERED_PO_STATUSES, true));
        if ($waiting->isNotEmpty()) {
            return 'PO ' . $waiting->map(fn ($po) => "{$po->code} ({$po->status_label})")->implode(', ');
        }

        $left = $this->orderRequestItemsNotOnPo()
            ->map(fn ($item) => ($item->part_number ?: ($item->product?->code ?? 'SP')) . ' còn ' . (float) $item->remaining_order_quantity)
            ->all();
        if (!empty($left)) {
            return 'chưa đặt ' . implode(', ', array_slice($left, 0, 5)) . (count($left) > 5 ? ', ...' : '');
        }

        return null;
    }

    /**
     * Dòng yêu cầu đặt hàng đã gửi (không nháp / thiếu thông tin), chưa hủy, chưa lên PO đủ số lượng.
     * Dùng dữ liệu tải sẵn orderRequests.items.purchaseOrderItems.purchaseOrder nếu có (danh sách đơn).
     */
    public function orderRequestItemsNotOnPo(): \Illuminate\Support\Collection
    {
        return $this->orderRequests
            ->reject(fn ($orderRequest) => in_array($orderRequest->status, [SaleOrderRequest::STATUS_DRAFT, SaleOrderRequest::STATUS_NEED_INFO], true))
            ->flatMap(fn ($orderRequest) => $orderRequest->items)
            ->filter(fn ($item) => !$item->is_cancelled && $item->remaining_order_quantity > 0)
            ->values();
    }

    public function getCanCreateInvoiceRequestAttribute(): bool
    {
        if ($this->items->isEmpty()) {
            return false;
        }

        if ($this->invoiceRequests->isEmpty()) {
            return true;
        }

        foreach ($this->items as $item) {
            if ($item->remaining_invoicable_quantity > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if all items in this sale order have been fully invoiced
     */
    public function getIsFullyInvoicedAttribute(): bool
    {
        if ($this->items->isEmpty()) {
            return false;
        }

        foreach ($this->items as $item) {
            if ($item->remaining_invoicable_quantity > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check if all physical goods have been fully exported from warehouse
     */
    public function getIsFullyExportedAttribute(): bool
    {
        $physicalItems = $this->items->where('is_service', false);
        if ($physicalItems->isEmpty()) {
            return true;
        }

        foreach ($physicalItems as $item) {
            if ($item->remaining_exportable_quantity > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get overall invoice progress percentage
     */
    /** Tổng tiền trước thuế (VND): tổng đơn trừ tiền VAT */
    public function getTotalBeforeTaxAttribute(): float
    {
        return (float) $this->total - (float) ($this->vat_amount ?? 0);
    }

    /** Tổng tiền trước thuế theo ngoại tệ của đơn (tỷ lệ trước thuế / tổng áp lên tổng ngoại tệ) */
    public function getTotalBeforeTaxForeignAttribute(): float
    {
        $total = (float) $this->total;
        $foreign = $this->total_foreign !== null
            ? (float) $this->total_foreign
            : ((float) $this->exchange_rate > 0 ? $total / (float) $this->exchange_rate : $total);

        return $total > 0 ? $foreign * ($this->total_before_tax / $total) : $foreign;
    }

    public function getTotalInvoicedPercentAttribute(): float
    {
        $totalQty = (float) $this->items->sum('quantity');
        if ($totalQty <= 0) return 100;

        $invoicedQty = 0;
        foreach ($this->items as $item) {
            $invoicedQty += $item->invoiced_quantity;
        }

        return min(100, round(($invoicedQty / $totalQty) * 100));
    }

    /**
     * Get overall warehouse export progress percentage (physical goods only)
     */
    public function getTotalExportedPercentAttribute(): float
    {
        $physicalItems = $this->items->where('is_service', false);
        $totalQty = (float) $physicalItems->sum('quantity');
        if ($totalQty <= 0) return 100;

        $exportedQty = 0;
        foreach ($physicalItems as $item) {
            $exportedQty += $item->exported_quantity;
        }

        return min(100, round(($exportedQty / $totalQty) * 100));
    }
}
