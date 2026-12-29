<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Supplier extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'code', 'name', 'email', 'phone', 'address', 'tax_code',
        'website', 'contact_person', 'payment_terms', 'po_currency', 'product_type',
        'base_discount', 'volume_discount', 'volume_threshold',
        'early_payment_discount', 'early_payment_days',
        'special_discount', 'special_discount_condition', 'note',
    ];

    protected $casts = [
        'payment_terms' => 'integer',
        'base_discount' => 'decimal:2',
        'volume_discount' => 'decimal:2',
        'volume_threshold' => 'integer',
        'early_payment_discount' => 'decimal:2',
        'early_payment_days' => 'integer',
        'special_discount' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** PO mới của nhà cung cấp này mặc định mua bằng VND */
    public function buysInVnd(): bool
    {
        return $this->po_currency === 'VND';
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function poConfig(): HasOne
    {
        return $this->hasOne(SupplierPoConfig::class);
    }

    public function supplierQuotations(): HasMany
    {
        return $this->hasMany(SupplierQuotation::class);
    }

    public function supplierPaymentHistories(): HasMany
    {
        return $this->hasMany(SupplierPaymentHistory::class);
    }

    public function getTotalDebtAttribute(): float
    {
        return $this->purchaseOrders()
            ->whereNotIn('status', ['cancelled', 'draft'])
            ->sum('debt_amount');
    }

    public function supplierPriceLists(): HasMany
    {
        return $this->hasMany(SupplierPriceList::class);
    }

    public function imports(): HasMany
    {
        return $this->hasMany(Import::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(SupplierContact::class);
    }

    public function purchaseRequests(): BelongsToMany
    {
        return $this->belongsToMany(PurchaseRequest::class, 'purchase_request_suppliers')
            ->withPivot('sent_at')
            ->withTimestamps();
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (empty($search)) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
              ->orWhere('code', 'like', "%{$search}%")
              ->orWhere('email', 'like', "%{$search}%")
              ->orWhere('phone', 'like', "%{$search}%");
        });
    }

    public function getTotalMaxDiscountAttribute(): float
    {
        return $this->base_discount + $this->volume_discount + 
               $this->early_payment_discount + $this->special_discount;
    }

    public function calculateDiscount(int $quantity, bool $earlyPayment = false, bool $specialCondition = false): float
    {
        $discount = $this->base_discount;

        if ($quantity >= $this->volume_threshold && $this->volume_threshold > 0) {
            $discount += $this->volume_discount;
        }

        if ($earlyPayment) {
            $discount += $this->early_payment_discount;
        }

        if ($specialCondition) {
            $discount += $this->special_discount;
        }

        return $discount;
    }

    public function getDiscountPolicySummary(): array
    {
        return [
            'base' => [
                'rate' => $this->base_discount,
                'description' => 'Áp dụng cho mọi đơn hàng'
            ],
            'volume' => [
                'rate' => $this->volume_discount,
                'threshold' => $this->volume_threshold,
                'description' => "Áp dụng khi đặt từ {$this->volume_threshold} sản phẩm"
            ],
            'early_payment' => [
                'rate' => $this->early_payment_discount,
                'days' => $this->early_payment_days,
                'description' => "Thanh toán trong {$this->early_payment_days} ngày"
            ],
            'special' => [
                'rate' => $this->special_discount,
                'condition' => $this->special_discount_condition,
                'description' => $this->special_discount_condition ?: 'Không có'
            ],
            'max_total' => $this->total_max_discount
        ];
    }

    /**
     * Get assigned team for Project Registration routing
     */
    public function getAssignedTeamAttribute(): string
    {
        $mapping = config('projects.vendor_team_mapping', []);
        $code = strtoupper($this->code ?? '');
        $name = strtoupper($this->name ?? '');

        if (isset($mapping[$code])) {
            return $mapping[$code];
        }

        foreach ($mapping as $key => $team) {
            if ($key !== 'DEFAULT' && (str_contains($code, (string)$key) || str_contains($name, (string)$key))) {
                return $team;
            }
        }

        return $mapping['DEFAULT'] ?? 'pm_team';
    }
}
