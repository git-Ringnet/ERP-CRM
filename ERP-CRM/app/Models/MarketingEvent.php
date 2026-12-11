<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MarketingEvent extends Model
{
    use HasFactory, LogsActivity;

    /** Nguồn xử lý chênh lệch: trừ vào margin của Sales (ghi kèm tên sale ở variance_sales_name). */
    public const VARIANCE_SALES_MARGIN = 'Trừ vào Margin Sales';

    /**
     * Tình trạng Claim tài trợ của từng nguồn tiền (lưu ở actual_funding_sources[*].claim_status).
     * Quỹ bị trừ khi nghiệm thu; Claim chỉ theo dõi Hãng đã hoàn tiền tới đâu.
     * Hai tình trạng "Đã nhận" tự cập nhật theo các khoản Bổ sung quỹ gắn với sự kiện.
     */
    public const CLAIM_NOT_SUBMITTED = 'not_submitted';
    public const CLAIM_SUBMITTED = 'submitted';
    public const CLAIM_RECEIVED_PARTIAL = 'received_partial';
    public const CLAIM_RECEIVED_FULL = 'received_full';

    public const CLAIM_STATUSES = [
        self::CLAIM_NOT_SUBMITTED    => 'Chưa gửi hồ sơ Claim',
        self::CLAIM_SUBMITTED        => 'Đã gửi hồ sơ Claim – Chờ xử lý',
        self::CLAIM_RECEIVED_PARTIAL => 'Đã nhận một phần tài trợ',
        self::CLAIM_RECEIVED_FULL    => 'Đã nhận đủ tài trợ',
    ];

    public const CLAIM_BADGES = [
        self::CLAIM_NOT_SUBMITTED    => 'bg-gray-100 text-gray-700',
        self::CLAIM_SUBMITTED        => 'bg-amber-50 text-amber-700',
        self::CLAIM_RECEIVED_PARTIAL => 'bg-sky-50 text-sky-700',
        self::CLAIM_RECEIVED_FULL    => 'bg-emerald-50 text-emerald-700',
    ];

    protected $fillable = [
        'title', 'description', 'event_date', 'location',
        'budget', 'actual_cost', 'status', 'current_approval_level',
        'created_by', 'rejection_reason', 'approved_at', 'approved_by',
        'code', 'scope', 'is_public_to_sales', 'vendor_id', 'vendor_other_note', 'partner_cooperation',
        'partner_info', 'organize_type', 'organize_type_other', 'start_time', 'end_time',
        'target_audience_count', 'target_audience_note', 'budget_external_note', 'funding_source',
        'special_notes', 'attachments',
        'funding_sources', 'actual_funding_sources', 'variance_amount', 'variance_funding_source', 'variance_sales_name',
        'completion_note', 'completed_at', 'completed_by',
        'internal_department', 'internal_purpose',
    ];

    protected $casts = [
        'event_date'             => 'date',
        'approved_at'            => 'datetime',
        'completed_at'          => 'datetime',
        'budget'                 => 'decimal:2',
        'actual_cost'            => 'decimal:2',
        'variance_amount'        => 'decimal:2',
        'is_public_to_sales'     => 'boolean',
        'attachments'            => 'array',
        'funding_sources'        => 'array',
        'actual_funding_sources' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->code)) {
                $model->code = self::generateCode();
            }
        });
    }

    public static function generateCode(): string
    {
        $year = date('Y');
        $prefix = 'MKT-' . $year . '-';
        $last = self::where('code', 'like', $prefix . '%')
            ->orderBy('code', 'desc')
            ->first();

        if ($last) {
            $parts = explode('-', $last->code);
            $num = (int) end($parts);
            $next = $num + 1;
        } else {
            $next = 1;
        }

        return $prefix . str_pad($next, 4, '0', STR_PAD_LEFT);
    }

    // --- ApprovalService compatibility ---
    // ApprovalService reads $document->total to check amount thresholds
    public function getTotalAttribute(): float
    {
        return (float) $this->budget;
    }

    // --- Relations ---
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function completer()
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function vendor()
    {
        return $this->belongsTo(Supplier::class, 'vendor_id');
    }

    public function suppliers()
    {
        return $this->belongsToMany(Supplier::class, 'marketing_event_suppliers')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function tickets()
    {
        return $this->hasMany(MarketingTicket::class, 'marketing_event_id');
    }

    public function requests()
    {
        return $this->hasMany(MarketingRequest::class, 'marketing_event_id');
    }

    public function customers()
    {
        return $this->belongsToMany(Customer::class, 'marketing_event_customers')
            ->withPivot('status', 'notes')
            ->withTimestamps();
    }

    public function approvalHistories()
    {
        return $this->hasMany(ApprovalHistory::class, 'document_id')
            ->where('document_type', 'marketing_budget')
            ->orderBy('level')
            ->orderBy('created_at');
    }

    public function projects()
    {
        return $this->hasMany(Project::class, 'marketing_event_id');
    }

    public function marketingItemTransactions()
    {
        return $this->hasMany(MarketingItemTransaction::class, 'marketing_event_id')->orderBy('created_at', 'desc');
    }

    // --- Helpers ---
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'draft'     => 'Nháp',
            'pending'   => 'Chờ duyệt',
            'approved'  => 'Đã duyệt',
            'rejected'  => 'Từ chối',
            'cancelled' => 'Đã hủy',
            'completed' => 'Đã hoàn thành',
            default     => $this->status,
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'draft'     => 'bg-gray-100 text-gray-700',
            'pending'   => 'bg-yellow-100 text-yellow-700',
            'approved'  => 'bg-green-100 text-green-700',
            'rejected'  => 'bg-red-100 text-red-700',
            'cancelled' => 'bg-gray-200 text-gray-500',
            'completed' => 'bg-emerald-100 text-emerald-800 border border-emerald-300',
            default     => 'bg-gray-100 text-gray-700',
        };
    }

    public function getOrganizeTypeLabelAttribute(): string
    {
        return match ($this->organize_type) {
            'workshop'          => 'Workshop',
            'networking_dinner' => 'Networking Dinner',
            'exhibition'        => 'Exhibition',
            'other'             => $this->organize_type_other ?: 'Other',
            default             => $this->organize_type ? ucwords(str_replace('_', ' ', $this->organize_type)) : '—',
        };
    }

    /**
     * Nhãn / màu / icon cho từng loại nguồn tiền trong funding_sources.
     * Dữ liệu cũ có thể lưu key 'type' thay vì 'source_type'.
     */
    public static function fundingSourceMeta(array $source): array
    {
        $type = $source['source_type'] ?? $source['type'] ?? 'brand';

        return match ($type) {
            'brand'   => ['label' => 'Hãng tài trợ',      'badge' => 'bg-violet-50 text-violet-700',   'icon' => 'fa-building text-violet-500'],
            'union'   => ['label' => 'Quỹ Công đoàn',     'badge' => 'bg-amber-50 text-amber-700',     'icon' => 'fa-users-cog text-amber-500'],
            'company' => ['label' => 'Ngân sách Công ty', 'badge' => 'bg-blue-50 text-blue-700',       'icon' => 'fa-landmark text-blue-500'],
            default   => ['label' => 'Nguồn khác',        'badge' => 'bg-gray-100 text-gray-700',      'icon' => 'fa-coins text-gray-500'],
        };
    }

    /** Nguồn tiền có theo dõi Claim không (Ngân sách công ty thì không). */
    public static function sourceHasClaim(array $source): bool
    {
        return ($source['source_type'] ?? $source['type'] ?? 'brand') !== 'company';
    }

    /** Tình trạng Claim hiển thị của một dòng nguồn tiền: ['status', 'label', 'badge', 'received']. */
    public static function claimInfo(array $source): array
    {
        $status = $source['claim_status'] ?? self::CLAIM_NOT_SUBMITTED;
        if (!isset(self::CLAIM_STATUSES[$status])) {
            $status = self::CLAIM_NOT_SUBMITTED;
        }

        return [
            'status'   => $status,
            'label'    => self::CLAIM_STATUSES[$status],
            'badge'    => self::CLAIM_BADGES[$status],
            'received' => (float) ($source['claim_received_amount'] ?? 0),
        ];
    }

    /**
     * Cập nhật số Hãng đã chuyển (claim_received_amount) cho các dòng nguồn tiền có gắn quỹ,
     * lấy từ các khoản Bổ sung quỹ gắn với sự kiện này. Có tiền về thì tình trạng tự chuyển sang
     * "Đã nhận một phần" / "Đã nhận đủ"; chưa có tiền thì giữ tình trạng đang chọn
     * (nếu đang là "Đã nhận..." mà khoản bổ sung bị gỡ thì lùi về "Đã gửi hồ sơ").
     */
    public function withClaimReceived(array $sources): array
    {
        $fundIds = collect($sources)->pluck('fund_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $receivedByFund = $fundIds->isEmpty() || !$this->exists ? collect() : MarketingSupplierTransaction::query()
            ->where('marketing_event_id', $this->id)
            ->where('type', 'incoming')
            ->whereIn('marketing_supplier_fund_id', $fundIds)
            ->selectRaw('marketing_supplier_fund_id, SUM(amount) as total')
            ->groupBy('marketing_supplier_fund_id')
            ->pluck('total', 'marketing_supplier_fund_id');

        // Nhiều dòng cùng một quỹ: chia số đã nhận lần lượt theo số thực tế, dư dồn vào dòng cuối
        $lastIdxByFund = [];
        foreach ($sources as $idx => $src) {
            if (!empty($src['fund_id']) && self::sourceHasClaim($src)) {
                $lastIdxByFund[(int) $src['fund_id']] = $idx;
            }
        }

        $left = $receivedByFund->map(fn ($v) => (float) $v)->all();
        foreach ($sources as $idx => $src) {
            if (!self::sourceHasClaim($src)) {
                unset($sources[$idx]['claim_status'], $sources[$idx]['claim_received_amount']);
                continue;
            }

            $fundId = !empty($src['fund_id']) ? (int) $src['fund_id'] : null;
            $received = 0.0;
            if ($fundId && ($left[$fundId] ?? 0) > 0) {
                $actual = (float) ($src['actual_amount'] ?? 0);
                $received = $lastIdxByFund[$fundId] === $idx ? $left[$fundId] : min($left[$fundId], max(0, $actual));
                $left[$fundId] -= $received;
            }

            $status = $src['claim_status'] ?? self::CLAIM_NOT_SUBMITTED;
            if (!isset(self::CLAIM_STATUSES[$status])) {
                $status = self::CLAIM_NOT_SUBMITTED;
            }
            if ($received > 0) {
                $actual = (float) ($src['actual_amount'] ?? 0);
                $status = $received + 0.5 >= $actual ? self::CLAIM_RECEIVED_FULL : self::CLAIM_RECEIVED_PARTIAL;
            } elseif ($fundId && in_array($status, [self::CLAIM_RECEIVED_PARTIAL, self::CLAIM_RECEIVED_FULL], true)
                && (float) ($src['claim_received_amount'] ?? 0) > 0) {
                $status = self::CLAIM_SUBMITTED;
            }

            $sources[$idx]['claim_status'] = $status;
            $sources[$idx]['claim_received_amount'] = $received;
        }

        return $sources;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'rejected']);
    }

    /**
     * Sự kiện đã duyệt / đã nghiệm thu: chỉ Marketing và quản trị viên được sửa lại
     * (giữ nguyên trạng thái, không phải gửi duyệt lại).
     */
    public function isPostApprovalEditable(): bool
    {
        return in_array($this->status, ['approved', 'completed']);
    }

    public function canBeEditedBy(?User $user): bool
    {
        if ($this->isEditable()) {
            return true;
        }

        return $user !== null
            && $this->isPostApprovalEditable()
            && $user->hasAnyRole(['marketing', 'marketing_manager', 'admin', 'super_admin']);
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Get all vendor/brand names formatted
     */
    public function getVendorNamesAttribute(): array
    {
        $names = [];
        if ($this->relationLoaded('suppliers') && $this->suppliers->isNotEmpty()) {
            $names = $this->suppliers->pluck('name')->all();
        } elseif ($this->vendor) {
            $names[] = $this->vendor->name;
        }

        if ($this->vendor_other_note) {
            $names[] = $this->vendor_other_note;
        }

        return array_unique($names);
    }
}
