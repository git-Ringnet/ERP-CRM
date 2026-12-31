<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class SaleItem extends Model
{
    use HasFactory;

    /**
     * Warranty status constants
     */
    public const WARRANTY_STATUS_ACTIVE = 'active';
    public const WARRANTY_STATUS_EXPIRED = 'expired';
    public const WARRANTY_STATUS_NO_WARRANTY = 'no_warranty';

    public const DEAL_ITEM_TYPES = [
        'license_newbuy' => [
            'name' => 'License Newbuy',
            'short_name' => 'License Newbuy',
            'standard_discount' => 30.0,
            'min_margin' => null,
            'require_project' => false,
            'description' => 'Không thuộc dự án hoặc mua chung với HW Runrate (Discount chuẩn 30%)',
        ],
        'license_renewal_ontime' => [
            'name' => 'License Renewal đúng hạn',
            'short_name' => 'Renewal đúng hạn',
            'standard_discount' => 45.0,
            'min_margin' => null,
            'require_project' => false,
            'description' => 'Đúng SKU hãng và thời gian expire (Discount chuẩn 45%)',
        ],
        'license_renewal_overdue' => [
            'name' => 'License Renewal quá hạn',
            'short_name' => 'Renewal quá hạn',
            'standard_discount' => 30.0,
            'min_margin' => null,
            'require_project' => false,
            'description' => 'Đúng SKU hãng nhưng renewal quá hạn (Discount chuẩn 30%)',
        ],
        'license_vnet' => [
            'name' => 'License VNET (Renewal)',
            'short_name' => 'License VNET',
            'standard_discount' => null,
            'min_margin' => null,
            'require_project' => false,
            'description' => 'Không yêu cầu có dự án đính kèm. Không cần cảnh báo margin BOD/ Legal Team',
        ],
        'coterm_invalid_sku' => [
            'name' => 'Coterm không đúng SKU',
            'short_name' => 'Coterm sai SKU',
            'standard_discount' => 45.0,
            'min_margin' => null,
            'require_project' => false,
            'description' => 'Sai SKU hãng nhưng đúng hạn expire (Discount chuẩn 45%)',
        ],
        'coterm_overdue' => [
            'name' => 'Coterm quá hạn',
            'short_name' => 'Coterm quá hạn',
            'standard_discount' => 30.0,
            'min_margin' => null,
            'require_project' => false,
            'description' => 'Sai SKU hãng và renewal quá hạn (Discount chuẩn 30%)',
        ],
        'runrate_no_cq' => [
            'name' => 'Runrate - Không yêu cầu CQ',
            'short_name' => 'Runrate (không CQ)',
            'standard_discount' => null,
            'min_margin' => null,
            'require_project' => false,
            'description' => 'Bán theo mức giá Min quy định (Không yêu cầu dự án)',
        ],
        'runrate_with_cq' => [
            'name' => 'Runrate - Yêu cầu cấp CQ',
            'short_name' => 'Runrate (yêu cầu CQ)',
            'standard_discount' => null,
            'min_margin' => 10.0,
            'require_project' => false,
            'description' => 'Không áp giá min, Margin thường >= 10%',
        ],
        'project' => [
            'name' => 'Project - Dự án tiêu chuẩn',
            'short_name' => 'Project',
            'standard_discount' => null,
            'min_margin' => 10.0,
            'require_project' => true,
            'description' => 'Bắt buộc dự án đính kèm, Margin thường >= 10%',
        ],
        'project_gov' => [
            'name' => 'Project GOV',
            'short_name' => 'Project GOV',
            'standard_discount' => null,
            'min_margin' => 10.0,
            'require_project' => true,
            'description' => 'Dự án khối nhà nước, quy định như Project tiêu chuẩn (Margin thường >= 10%)',
        ],
        'rma' => [
            'name' => 'Hàng R/ RMA',
            'short_name' => 'R/ RMA',
            'standard_discount' => null,
            'min_margin' => null,
            'require_project' => false,
            'description' => 'Hàng bảo hành, nhập kho runrate, không áp ngưỡng margin riêng',
        ],
        'service' => [
            'name' => 'Dịch vụ',
            'short_name' => 'Dịch vụ',
            'standard_discount' => null,
            'min_margin' => null,
            'require_project' => false,
            'description' => 'Dịch vụ (triển khai, lắp đặt, hỗ trợ kỹ thuật...), không áp ngưỡng margin riêng',
        ],
    ];

    /**
     * Các phân loại tính là hàng dự án (margin, kho nhập, khoá S/N theo PO)
     */
    public const PROJECT_DEAL_ITEM_TYPES = ['project', 'project_gov'];

    /**
     * Các phân loại không phải hàng dự án (khi đơn không gắn dự án)
     */
    public const NON_PROJECT_DEAL_ITEM_TYPES = ['runrate_no_cq', 'runrate_with_cq', 'rma', 'service'];

    protected $fillable = [
        'sale_id',
        'product_id',
        'product_name',
        'deal_item_type',
        'project_id',
        'quantity',
        'price',
        'vat',
        'vat_amount',
        'cost_price',
        'total',
        'cost_total',
        'warranty_months',
        'warranty_start_date',
        'is_liquidation',
        'usd_price',
        'exchange_rate',
        'config_exchange_rate',
        'discount_rate',
        'import_cost_rate',
        'estimated_cost_usd',
        'finance_cost_percent',
        'overdue_interest_cost',
        'overdue_interest_percent',
        'management_cost_percent',
        'support_247_cost_percent',
        'other_support_cost',
        'technical_poc_cost',
        'technical_poc_percent',
        'implementation_cost',
        'implementation_cost_percent',
        'contractor_tax',
        'contractor_tax_percent',
        'contractor_tax_enabled',
        'cloud_tax',
        'cloud_tax_enabled',
        'extra_expenses_data',
        'custom_fields',
        'supplier_id',
        'is_service',
        'is_from_stock',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'price' => 'decimal:2',
        'vat' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'total' => 'decimal:2',
        'is_from_stock' => 'boolean',
        'cost_total' => 'decimal:2',
        'warranty_months' => 'integer',
        'warranty_start_date' => 'date',
        'is_liquidation' => 'boolean',
        'usd_price' => 'decimal:2',
        'exchange_rate' => 'decimal:2',
        'config_exchange_rate' => 'decimal:2',
        'discount_rate' => 'decimal:2',
        'import_cost_rate' => 'decimal:2',
        'estimated_cost_usd' => 'decimal:2',
        'finance_cost_percent' => 'decimal:2',
        'overdue_interest_cost' => 'decimal:2',
        'management_cost_percent' => 'decimal:2',
        'support_247_cost_percent' => 'decimal:2',
        'other_support_cost' => 'decimal:2',
        'technical_poc_cost' => 'decimal:2',
        'technical_poc_percent' => 'decimal:2',
        'implementation_cost' => 'decimal:2',
        'implementation_cost_percent' => 'decimal:2',
        'contractor_tax' => 'decimal:2',
        'contractor_tax_percent' => 'decimal:2',
        'contractor_tax_enabled' => 'boolean',
        'cloud_tax' => 'decimal:2',
        'cloud_tax_enabled' => 'boolean',
        'extra_expenses_data' => 'array',
        'custom_fields' => 'array',
        'supplier_id' => 'integer',
        'is_service' => 'boolean',
    ];

    /**
     * Giá list và chiết khấu trên P&L để điền vào PO theo loại tiền của PO.
     * P&L có tỷ giá thì usd_price là USD; tỷ giá 1 thì usd_price đã là VND (hàng mua trong nước).
     *
     * @return array{list: float, discount: float, unit: float}
     */
    public function poPrice(bool $inVnd, int $unitDecimals = 2): array
    {
        $list = (float) $this->usd_price;
        if ($inVnd) {
            $rate = (float) $this->exchange_rate;
            $list = round($list * ($rate > 1 ? $rate : 1));
            $unitDecimals = 0;
        }
        $discount = (float) $this->discount_rate;

        return ['list' => $list, 'discount' => $discount, 'unit' => round($list * (1 - $discount / 100), $unitDecimals)];
    }

    /**
     * Calculate Price VND from USD fields
     */
    public function calculateVndCost(): float
    {
        $estimatedCostUsd = $this->usd_price * (1 - ($this->discount_rate / 100)) * (1 + ($this->import_cost_rate / 100));
        return $estimatedCostUsd * $this->exchange_rate;
    }

    /**
     * Get calculated financial cost
     */
    public function getFinanceCostAttribute(): float
    {
        return $this->cost_total * ($this->finance_cost_percent / 100);
    }

    /**
     * Get calculated management cost
     */
    public function getManagementCostAttribute(): float
    {
        return $this->cost_total * ($this->management_cost_percent / 100);
    }

    /**
     * Get calculated support 24/7 cost
     */
    public function getSupport247CostAttribute(): float
    {
        return $this->cost_total * ($this->support_247_cost_percent / 100);
    }

    /**
     * Get calculated other support cost (percentage of cost_total)
     */
    public function getOtherSupportCostVndAttribute(): float
    {
        return $this->cost_total * ($this->other_support_cost / 100);
    }

    /**
     * Thuế cloud = Giá vốn dòng / (1 - 5% - 10%) * 5%
     */
    public static function calculateCloudTax(float $costTotal): float
    {
        return round($costTotal / 0.85 * 0.05);
    }

    /**
     * Get total expenses for this item
     */
    public function getTotalExpensesAttribute(): float
    {
        $pocVnd = ! is_null($this->technical_poc_percent)
            ? (float) $this->cost_total * ((float) $this->technical_poc_percent / 100)
            : (float) ($this->technical_poc_cost ?: 0);
        $implVnd = ! is_null($this->implementation_cost_percent)
            ? (float) $this->cost_total * ((float) $this->implementation_cost_percent / 100)
            : (float) ($this->implementation_cost ?: 0);
        $taxVnd = ! is_null($this->contractor_tax_percent)
            ? (float) $this->cost_total * ((float) $this->contractor_tax_percent / 100)
            : (float) ($this->contractor_tax ?: 0);

        return $this->finance_cost +
               ($this->overdue_interest_cost ?: 0) +
               $this->management_cost +
               $this->support_247_cost +
               $this->other_support_cost_vnd +
               $pocVnd +
               $implVnd +
               $taxVnd +
               (float) ($this->cloud_tax ?: 0);
    }

    /**
     * Get net profit for this item
     */
    public function getNetProfitAttribute(): float
    {
        return $this->profit - $this->total_expenses;
    }

    /**
     * Get net profit percent
     */
    public function getNetProfitPercentAttribute(): float
    {
        if ($this->total > 0) {
            return ($this->net_profit / $this->total) * 100;
        }
        return 0;
    }

    /**
     * Get profit for this item
     */
    public function getProfitAttribute(): float
    {
        $sale = $this->sale;
        $exchangeRate = ($sale && $sale->currency && !$sale->currency->is_base) ? ($sale->exchange_rate ?: 1) : 1;
        $totalVnd = round($this->total * $exchangeRate);
        return $totalVnd - $this->cost_total;
    }

    /**
     * % Margin hiển thị ở màn hình Yêu cầu đặt hàng / Gom đơn.
     * Dùng chung margin % của đơn theo P&L (Sale::calculateMargin) để cùng một đơn hiển thị
     * cùng một giá trị ở Đơn hàng bán, P&L và Yêu cầu đặt hàng.
     */
    public function getProfitPercentAttribute(): float
    {
        return round($this->sale?->exactMarginPercent() ?? 0.0, 4);
    }

    protected static function booted()
    {
        // Dòng hàng Sales gõ tay (không chọn từ danh mục): tự tìm/tạo sản phẩm để xuất kho được
        static::saving(function (SaleItem $item) {
            if (!$item->product_id && !$item->is_service && trim((string) $item->product_name) !== '') {
                $item->product_id = Product::resolveFromText($item->product_name)?->id;
            }
        });

        // Dòng mới chưa có giá USD / tỷ giá: điền tỷ giá cấu hình theo ngày đơn và chụp lại làm tỷ giá chuẩn
        static::creating(function (SaleItem $item) {
            if ($item->config_exchange_rate === null && $item->isRateUntouched() && $item->sale) {
                $rate = $item->sale->pnlConfigRate();
                if ($rate) {
                    $item->exchange_rate = $rate;
                    $item->config_exchange_rate = $rate;
                }
            }
        });
    }

    /**
     * Dòng chưa từng điền P&L. Tỷ giá 1 kèm giá > 0 là dòng Sales cố ý nhập giá VND nên không tính.
     */
    public function isRateUntouched(): bool
    {
        return (float) $this->exchange_rate <= 1 && (float) $this->usd_price <= 0;
    }

    /**
     * Tỷ giá chuẩn để đối chiếu: tỷ giá chụp lúc tạo đơn; đơn cũ chưa chụp thì lấy chính tỷ giá đang lưu;
     * dòng chưa điền P&L thì lấy tỷ giá cấu hình theo ngày đơn.
     */
    public function referenceExchangeRate(?float $configRate): ?float
    {
        if ($this->config_exchange_rate !== null) {
            return (float) $this->config_exchange_rate;
        }

        return $this->isRateUntouched() ? $configRate : (float) $this->exchange_rate;
    }

    /**
     * Relationship with Sale
     */
    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * Relationship with Product
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Relationship with Project
     */
    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Relationship with Supplier (Vendor)
     */
    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Get warranty end date
     * Requirements: 1.2, 6.1
     */
    public function getWarrantyEndDateAttribute(): ?Carbon
    {
        if (!$this->warranty_start_date || !$this->warranty_months || $this->warranty_months <= 0) {
            return null;
        }
        return $this->warranty_start_date->copy()->addMonths($this->warranty_months);
    }

    /**
     * Get warranty status
     * Requirements: 1.5, 6.2, 6.3, 6.4
     */
    public function getWarrantyStatusAttribute(): string
    {
        // No warranty if warranty_months is 0 or null
        if (!$this->warranty_months || $this->warranty_months <= 0) {
            return self::WARRANTY_STATUS_NO_WARRANTY;
        }

        // No warranty if no start date
        if (!$this->warranty_start_date) {
            return self::WARRANTY_STATUS_NO_WARRANTY;
        }

        $endDate = $this->warranty_end_date;
        if (!$endDate) {
            return self::WARRANTY_STATUS_NO_WARRANTY;
        }

        // Check if warranty is still active
        return now()->lte($endDate) ? self::WARRANTY_STATUS_ACTIVE : self::WARRANTY_STATUS_EXPIRED;
    }

    /**
     * Get days remaining in warranty
     * Requirements: 4.1
     */
    public function getWarrantyDaysRemainingAttribute(): ?int
    {
        $endDate = $this->warranty_end_date;
        if (!$endDate) {
            return null;
        }
        return (int) now()->diffInDays($endDate, false);
    }

    /**
     * Get warranty status labels
     */
    public static function getWarrantyStatusLabels(): array
    {
        return [
            self::WARRANTY_STATUS_ACTIVE => 'Đang bảo hành',
            self::WARRANTY_STATUS_EXPIRED => 'Hết hạn',
            self::WARRANTY_STATUS_NO_WARRANTY => 'Không bảo hành',
        ];
    }

    /**
     * Get warranty status colors for UI
     */
    public static function getWarrantyStatusColors(): array
    {
        return [
            self::WARRANTY_STATUS_ACTIVE => 'green',
            self::WARRANTY_STATUS_EXPIRED => 'red',
            self::WARRANTY_STATUS_NO_WARRANTY => 'gray',
        ];
    }

    public function saleOrderRequestItems()
    {
        return $this->hasMany(SaleOrderRequestItem::class, 'sale_item_id');
    }

    /**
     * Mã hàng license / gia hạn (FC-, FC1-…FC10-, LIC-, COTERM). Dùng chung khi nhập kho từ PO và chọn kho xuất.
     */
    public static function isLicenseProductCode(?string $code): bool
    {
        $code = strtoupper(trim((string) $code));

        return $code !== '' && (
            preg_match('/^FC\d*-/', $code) === 1
            || str_contains($code, 'LIC')
            || str_contains($code, 'COTERM')
            || str_contains($code, 'CO-TERM')
        );
    }

    /**
     * Dòng bán là license: theo mã hàng, loại deal gia hạn license hoặc Type = License ở Yêu cầu đặt hàng.
     */
    public static function looksLikeLicense(self $item): bool
    {
        if (self::isLicenseProductCode($item->product?->code ?: $item->product_name)) {
            return true;
        }

        if (str_starts_with((string) $item->deal_item_type, 'license_')) {
            return true;
        }

        return $item->saleOrderRequestItems->contains(fn ($sori) => strtolower(trim((string) $sori->type)) === 'license');
    }

    /**
     * Determine if this SaleItem is classified as a Project item (Hàng dự án) vs Run-rate item (Hàng run-rate)
     */
    public function isProjectItem(): bool
    {
        // 0. Nếu đơn hàng bán có dự án (project_id hoặc type = 'project')
        if ($this->sale && (!empty($this->sale->project_id) || $this->sale->type === 'project')) {
            return true;
        }

        // 0b. Phân loại theo deal_item_type nếu có
        if (in_array($this->deal_item_type, self::PROJECT_DEAL_ITEM_TYPES, true)) {
            return true;
        }
        if (in_array($this->deal_item_type, self::NON_PROJECT_DEAL_ITEM_TYPES, true)) {
            return false;
        }

        // 1. Check linked SaleOrderRequestItem directly
        $sori = $this->saleOrderRequestItems->first();
        if (!$sori) {
            $sori = SaleOrderRequestItem::whereHas('saleOrderRequest', function($q) {
                $q->where('sale_id', $this->sale_id);
            })->where(function($q) {
                if ($this->product_id) {
                    $q->where('product_id', $this->product_id);
                } else {
                    $q->where('part_number', $this->product_name);
                }
            })->first();
        }

        if ($sori) {
            return $sori->isProjectItem();
        }

        // 2. Fallback check based on vendor, part_number, custom_fields
        $vendorName = strtolower($this->product?->brand ?? '');
        $partNumber = strtolower($this->product?->code ?? $this->product_name ?? '');
        $isFortinet = str_contains($vendorName, 'fortinet') 
            || str_starts_with($partNumber, 'fa') 
            || str_starts_with($partNumber, 'fg') 
            || str_starts_with($partNumber, 'fw') 
            || str_starts_with($partNumber, 'fc') 
            || str_starts_with($partNumber, 'fad');

        $needsCq = !empty($this->custom_fields['needs_cq']);
        $euInfo = trim((string)($this->custom_fields['eu_name_mst'] ?? $this->custom_fields['eu_name'] ?? ''));

        if ($isFortinet) {
            if (!$needsCq && empty($euInfo)) {
                return false;
            }
            return true;
        } else {
            if (empty($euInfo) && !$needsCq) {
                return false;
            }
            return true;
        }
    }

    /**
     * Calculate quantity already invoiced across active invoice requests
     */
    public function getInvoicedQuantityAttribute(): float
    {
        $total = 0;
        $invoiceRequests = $this->sale ? $this->sale->invoiceRequests : collect();
        
        foreach ($invoiceRequests as $req) {
            if ($req->status === 'rejected') continue;
            
            if (!empty($req->requested_items) && is_array($req->requested_items)) {
                foreach ($req->requested_items as $rItem) {
                    $match = false;
                    if (isset($rItem['sale_item_id']) && $rItem['sale_item_id'] == $this->id) {
                        $match = true;
                    } elseif (isset($rItem['product_id']) && $this->product_id && $rItem['product_id'] == $this->product_id) {
                        $match = true;
                    } elseif (isset($rItem['product_name']) && $rItem['product_name'] == $this->product_name) {
                        $match = true;
                    }
                    if ($match) {
                        $total += (float)($rItem['quantity'] ?? 0);
                    }
                }
            } else {
                // If requested_items is null, means whole sale was requested in single invoice
                $total += (float)$this->quantity;
            }
        }

        return min($this->quantity, $total);
    }

    /**
     * Calculate remaining quantity that can be requested for invoicing
     */
    public function getRemainingInvoicableQuantityAttribute(): float
    {
        $rem = (float)$this->quantity - $this->invoiced_quantity;
        return max(0, $rem);
    }

    /**
     * Calculate quantity already exported from warehouse
     */
    public function getExportedQuantityAttribute(): float
    {
        if ($this->is_service) {
            return 0;
        }

        return (float) \App\Models\ExportItem::whereHas('export', function ($q) {
            $q->where('reference_type', 'sale')
              ->where('reference_id', $this->sale_id)
              ->where('status', '!=', 'cancelled');
        })->where(function($q) {
            if ($this->product_id) {
                $q->where('product_id', $this->product_id);
            } elseif ($this->product_name) {
                $q->whereHas('product', function($pq) {
                    $pq->where('name', $this->product_name)
                       ->orWhere('code', $this->product_name);
                });
            } else {
                $q->whereRaw('1 = 0');
            }
        })->sum('quantity');
    }

    /**
     * Calculate remaining quantity that needs warehouse export (0 for services)
     */
    public function getRemainingExportableQuantityAttribute(): float
    {
        if ($this->is_service) {
            return 0; // Services do not require physical stock deduction
        }

        $rem = (float)$this->quantity - $this->exported_quantity;
        return max(0, $rem);
    }

    public function getDealItemTypeNameAttribute(): ?string
    {
        return self::DEAL_ITEM_TYPES[$this->deal_item_type]['name'] ?? null;
    }

    public function getDealItemTypeShortNameAttribute(): ?string
    {
        return self::DEAL_ITEM_TYPES[$this->deal_item_type]['short_name'] ?? null;
    }

    public static function getDealItemTypeBadgeHtml(?string $type): string
    {
        if (empty($type) || !isset(self::DEAL_ITEM_TYPES[$type])) {
            return '<span class="text-gray-400 italic text-[10px]">-</span>';
        }

        $info = self::DEAL_ITEM_TYPES[$type];
        $name = $info['name'];
        
        $styles = [
            'license_vnet' => 'bg-indigo-100 text-indigo-800 border-indigo-300',
            'license_newbuy' => 'bg-blue-100 text-blue-800 border-blue-300',
            'license_renewal_ontime' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
            'license_renewal_overdue' => 'bg-amber-100 text-amber-800 border-amber-300',
            'coterm_invalid_sku' => 'bg-purple-100 text-purple-800 border-purple-300',
            'coterm_overdue' => 'bg-orange-100 text-orange-800 border-orange-300',
            'runrate_no_cq' => 'bg-sky-100 text-sky-800 border-sky-300',
            'runrate_with_cq' => 'bg-cyan-100 text-cyan-800 border-cyan-300',
            'project' => 'bg-violet-100 text-violet-800 border-violet-300',
            'project_gov' => 'bg-red-100 text-red-800 border-red-300',
            'rma' => 'bg-yellow-100 text-yellow-800 border-yellow-300',
            'service' => 'bg-teal-100 text-teal-800 border-teal-300',
        ];

        $style = $styles[$type] ?? 'bg-gray-100 text-gray-700 border-gray-300';

        return '<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border ' . $style . ' whitespace-nowrap">' . e($name) . '</span>';
    }
}

