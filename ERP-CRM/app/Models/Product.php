<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    /**
     * Chuẩn hóa mã sản phẩm để so trùng: bỏ khoảng trắng và ký tự ngăn cách (- _ . /), chữ hoa.
     * VD: "fg 60f", "FG-60F", "fg_60f" đều là cùng một mã.
     */
    public static function normalizeCode(?string $code): string
    {
        return strtoupper(preg_replace('/[\s\-_.\/]+/u', '', (string) $code));
    }

    /**
     * Tìm sản phẩm theo mã (khớp đúng trước, sau đó khớp theo mã đã chuẩn hóa).
     */
    public static function findByNormalizedCode(?string $code): ?self
    {
        $code = trim((string) $code);
        if ($code === '') {
            return null;
        }

        return static::where('code', $code)->first()
            ?? static::whereRaw(
                "UPPER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(code, ' ', ''), CHAR(9), ''), CHAR(10), ''), '-', ''), '_', ''), '.', ''), '/', '')) = ?",
                [static::normalizeCode($code)]
            )->first();
    }

    /**
     * Tìm sản phẩm theo mã/tên Sales gõ tay (bỏ khoảng trắng thừa, khớp mã chuẩn hóa, rồi khớp tên);
     * không có thì tạo mới với mã = nội dung đã làm gọn, để dòng hàng luôn có mã xuất kho được.
     */
    /**
     * Bỏ nhãn "[SP Mới]" mà màn hình đơn bán / BOM gắn trước tên sản phẩm gõ tay
     * (không phân biệt hoa thường / dấu: "[SP Mới]", "[SP MỚI]", "[SP MớI]", "[SP Moi]").
     */
    public static function stripNewProductLabel(?string $text): string
    {
        return trim((string) preg_replace('/^\s*\[\s*SP\s+M(?:ớ|o)i\s*\]\s*/iu', '', (string) $text));
    }

    public static function resolveFromText(?string $text, bool $create = true, ?string $unit = null): ?self
    {
        $clean = preg_replace('/\s+/u', ' ', static::stripNewProductLabel($text));
        if ($clean === '' || in_array(strtoupper($clean), ['N/A', 'NA', '-'], true)) {
            return null;
        }

        $found = static::findByNormalizedCode($clean) ?? static::where('name', $clean)->first();

        // Gõ kèm mô tả (VD "Thiết bị lưu trữ NAS QNAP TS-873A-8G"): thử từng cụm giống mã hàng (có cả chữ và số),
        // chỉ nhận khi ra đúng 1 sản phẩm. Bỏ qua dòng license/dịch vụ "cho" thiết bị (VD "Coterm UTP for FG-80F")
        // để không gắn nhầm vào chính thiết bị.
        $isServiceText = preg_match('/\b(for|cho|coterm|utp|license|licence|subscription|renewal|service|support|rma|warranty|bảo hành|gia hạn)\b/iu', $clean);
        if (!$found && !$isServiceText && str_contains($clean, ' ')) {
            $matches = collect(preg_split('/[\s;,|]+/u', $clean))
                ->filter(fn ($t) => mb_strlen($t) >= 5 && preg_match('/[A-Za-z]/', $t) && preg_match('/\d/', $t))
                ->map(fn ($t) => static::findByNormalizedCode($t)?->id)
                ->filter()->unique();
            if ($matches->count() === 1) {
                $found = static::find($matches->first());
            }
        }

        if ($found || !$create) {
            return $found;
        }

        return static::create([
            'code' => mb_substr($clean, 0, 191),
            'name' => mb_substr($clean, 0, 255),
            'unit' => $unit ?: 'Cái',
            'category' => 'Z',
        ]);
    }

    use HasFactory, LogsActivity;

    /**
     * Available category options (single letters A-Z)
     * Requirements: 2.1
     */
    public const CODE_MAX_LENGTH = 255;

    public const CATEGORIES = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z'];

    /**
     * Simplified fillable - only basic product fields
     * Requirements: 1.1, 1.2, 1.3
     */
    protected $fillable = [
        'code',
        'name',
        'brand',
        'min_price',
        'min_price_currency',
        'category',
        'unit',
        'warranty_months',
        'description',
        'note',
        'import_batch',
    ];

    /**
     * Simplified casts
     */
    protected $casts = [
        'min_price' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Mutator for code - always store as uppercase and trimmed
     */
    public function setCodeAttribute($value): void
    {
        $this->attributes['code'] = !empty($value) ? mb_strtoupper(trim($value)) : $value;
    }

    /**
     * Relationship: Product has many product items
     * Requirements: 6.4
     */
    public function items(): HasMany
    {
        return $this->hasMany(ProductItem::class);
    }

    /**
     * Relationship: Product has many inventories (for backward compatibility)
     */
    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    /**
     * Relationship: Batch that imported this product (if created via import)
     */
    public function importBatch()
    {
        return $this->belongsTo(ProductImportBatch::class, 'import_batch', 'batch_code');
    }

    /**
     * Get total quantity across all items
     * Requirements: 7.4
     */
    public function getTotalQuantityAttribute(): int
    {
        return $this->items()->sum('quantity');
    }

    /**
     * Get in-stock quantity (only items with status 'in_stock')
     * Requirements: 7.4
     */
    public function getInStockQuantityAttribute(): int
    {
        return $this->items()
            ->where('status', ProductItem::STATUS_IN_STOCK)
            ->sum('quantity');
    }

    /**
     * Get liquidation quantity (only items with status 'liquidation')
     */
    public function getLiquidationQuantityAttribute(): int
    {
        return $this->items()
            ->where('status', ProductItem::STATUS_LIQUIDATION)
            ->sum('quantity');
    }

    /**
     * Scope for searching products by name, code, or category
     * Requirements: 4.11
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (empty($search)) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('brand', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%")
                ->orWhereHas('supplierPriceListItems', function ($sq) use ($search) {
                    $sq->where('sku', 'like', "%{$search}%")
                        ->orWhere('product_name', 'like', "%{$search}%")
                        ->orWhereHas('priceList.supplier', function ($supq) use ($search) {
                            $supq->where('name', 'like', "%{$search}%")
                                 ->orWhere('code', 'like', "%{$search}%");
                        });
                });
        });
    }

    /**
     * Scope for filtering products by category letter
     * Requirements: 2.3
     */
    public function scopeFilterByCategory(Builder $query, ?string $category): Builder
    {
        if (empty($category)) {
            return $query;
        }

        return $query->where('category', strtoupper($category));
    }

    /**
     * Scope for filtering products by supplier (via price list items)
     */
    public function scopeFilterBySupplier(Builder $query, ?int $supplierId): Builder
    {
        if (empty($supplierId)) {
            return $query;
        }

        return $query->whereHas('supplierPriceListItems', function($q) use ($supplierId) {
            $q->whereHas('priceList', function($sq) use ($supplierId) {
                $sq->where('supplier_id', $supplierId);
            });
        });
    }

    /**
     * Scope for filtering products by import batch
     */
    public function scopeFilterByBatch(Builder $query, ?string $batchCode): Builder
    {
        if (empty($batchCode)) {
            return $query;
        }

        return $query->where('import_batch', $batchCode);
    }

    /**
     * Relationship: Product has many supplier price list items (by matching code to SKU)
     */
    public function supplierPriceListItems(): HasMany
    {
        return $this->hasMany(SupplierPriceListItem::class, 'sku', 'code');
    }

    /**
     * Get calculated selling price from the best available supplier price list
     * Strategy:
     * 1. Check all linked price list items
     * 2. Filter for valid/active price lists and effective dates
     * 3. Sort by price list effective_date (newest first)
     * 4. Calculate final selling price using the price list formula
     */
    public function getCalculatedSellingPriceAttribute(): float
    {
        // Use loaded relationship if available to avoid N+1, otherwise query
        $items = $this->relationLoaded('supplierPriceListItems')
            ? $this->supplierPriceListItems
            : $this->supplierPriceListItems()->with('priceList')->get();

        $bestPrice = 0;
        $latestDate = null;

        foreach ($items as $item) {
            $pl = $item->priceList;

            // Check if price list exists and is valid
            if (!$pl || !$pl->isValid()) {
                continue;
            }

            // We prefer the most recent price list
            // If we already have a candidate, check if this one is newer
            if ($latestDate && $pl->effective_date && $pl->effective_date->lt($latestDate)) {
                continue;
            }

            // Get base price (min of list_price, price_1yr, etc.)
            $basePrice = $item->best_price;
            if (!$basePrice)
                continue;

            // Calculate selling price
            $calculated = $pl->calculateFinalPrice($basePrice);
            $sellingPrice = $calculated['final_price_vnd'];

            // Update candidate
            $bestPrice = $sellingPrice;
            $latestDate = $pl->effective_date;
        }

        return $bestPrice;
    }

    /**
     * Get calculated cost price from the best available supplier price list
     * Cost = Base - Discount + Shipping + Other Fees (Excludes Margin)
     */
    public function getCalculatedCostAttribute(): float
    {
        // Use loaded relationship if available to avoid N+1, otherwise query
        $items = $this->relationLoaded('supplierPriceListItems')
            ? $this->supplierPriceListItems
            : $this->supplierPriceListItems()->with('priceList')->get();

        $bestCost = 0;
        $latestDate = null;

        foreach ($items as $item) {
            $pl = $item->priceList;

            // Check if price list exists and is valid
            if (!$pl || !$pl->isValid()) {
                continue;
            }

            // We prefer the most recent price list
            if ($latestDate && $pl->effective_date && $pl->effective_date->lt($latestDate)) {
                continue;
            }

            // Get base price
            $basePrice = $item->best_price;
            if (!$basePrice)
                continue;

            // Calculate details
            $calculated = $pl->calculateFinalPrice($basePrice);

            // Cost = (After Discount + Shipping + Other Fees) * Exchange Rate
            // Note: calculateFinalPrice returns components in original currency
            // We need to sum them and convert
            $costNative = $calculated['after_discount'] + $calculated['total_shipping'] + $calculated['other_fees'];
            $costVnd = $costNative * ($calculated['exchange_rate'] ?: 1);

            // Update candidate
            $bestCost = $costVnd;
            $latestDate = $pl->effective_date;
        }

        return round($bestCost, 2);
    }

    /**
     * Giá vốn theo USD (nguyên tệ) từ bảng giá nhà cung cấp mới nhất còn hiệu lực.
     * Dùng cho form Đơn hàng (Không PNL) - đặt Hãng bằng USD.
     * Bảng giá USD → lấy giá gốc chưa nhân tỷ giá; bảng giá VND → quy đổi ngược theo tỷ giá USD hiện hành.
     */
    public function getCalculatedCostUsdAttribute(): float
    {
        $items = $this->relationLoaded('supplierPriceListItems')
            ? $this->supplierPriceListItems
            : $this->supplierPriceListItems()->with('priceList')->get();

        $bestCost = 0;
        $latestDate = null;

        foreach ($items as $item) {
            $pl = $item->priceList;
            if (!$pl || !$pl->isValid()) {
                continue;
            }
            if ($latestDate && $pl->effective_date && $pl->effective_date->lt($latestDate)) {
                continue;
            }
            $basePrice = $item->best_price;
            if (!$basePrice) {
                continue;
            }

            $calculated = $pl->calculateFinalPrice($basePrice);
            $costNative = $calculated['after_discount'] + $calculated['total_shipping'] + $calculated['other_fees'];
            $currency = strtoupper((string) ($pl->currency ?: 'USD'));

            if ($currency === 'USD') {
                $bestCost = $costNative;
            } else {
                // Bảng giá ngoại tệ khác / VND: đổi về VND rồi chia tỷ giá USD hiện hành
                $costVnd = $currency === 'VND' ? $costNative : $costNative * ($calculated['exchange_rate'] ?: 1);
                $usdId = Currency::where('code', 'USD')->value('id');
                $usdRate = $usdId ? ExchangeRate::getRateValue($usdId, now()) : 0;
                $bestCost = $usdRate > 1 ? $costVnd / $usdRate : 0;
            }
            $latestDate = $pl->effective_date;
        }

        return round($bestCost, 2);
    }

    /**
     * Check if a list of product IDs are currently in use across various modules.
     * Returns an array mapping product_id => array of module names where it is used.
     *
     * @param array $productIds
     * @return array<int, string[]>
     */
    public static function checkProductsUsage(array $productIds): array
    {
        if (empty($productIds)) {
            return [];
        }

        $modules = [
            ['model' => \App\Models\QuotationItem::class, 'name' => 'Báo giá'],
            ['model' => \App\Models\SaleItem::class, 'name' => 'Đơn hàng bán'],
            ['model' => \App\Models\SaleOrderRequestItem::class, 'name' => 'Yêu cầu đặt hàng'],
            ['model' => \App\Models\PurchaseOrderItem::class, 'name' => 'Đơn mua hàng (PO)'],
            ['model' => \App\Models\PurchaseRequestItem::class, 'name' => 'Yêu cầu mua hàng'],
            ['model' => \App\Models\SupplierQuotationItem::class, 'name' => 'Báo giá NCC'],
            ['model' => \App\Models\ProductItem::class, 'name' => 'Sản phẩm/Serial trong kho'],
            ['model' => \App\Models\Inventory::class, 'name' => 'Tồn kho'],
            ['model' => \App\Models\ImportItem::class, 'name' => 'Phiếu nhập kho'],
            ['model' => \App\Models\ExportItem::class, 'name' => 'Phiếu xuất kho'],
            ['model' => \App\Models\TransferItem::class, 'name' => 'Phiếu chuyển kho'],
            ['model' => \App\Models\DamagedGood::class, 'name' => 'Báo cáo hàng hỏng'],
            ['model' => \App\Models\TicketItem::class, 'name' => 'Phiếu hỗ trợ kỹ thuật'],
            ['model' => \App\Models\ShippingAllocationItem::class, 'name' => 'Phân bổ vận chuyển'],
            ['model' => \App\Models\SalesRevenue::class, 'name' => 'Doanh thu bán hàng'],
            ['model' => \App\Models\PriceListItem::class, 'name' => 'Bảng giá'],
        ];

        $inUseMap = [];
        foreach ($productIds as $id) {
            $inUseMap[$id] = [];
        }

        foreach ($modules as $mod) {
            $modelClass = $mod['model'];
            $modName = $mod['name'];
            if (class_exists($modelClass)) {
                $foundIds = $modelClass::whereIn('product_id', $productIds)
                    ->distinct()
                    ->pluck('product_id')
                    ->toArray();

                foreach ($foundIds as $fid) {
                    $inUseMap[$fid][] = $modName;
                }
            }
        }

        return $inUseMap;
    }

    /**
     * Get array of module names where this product is currently in use.
     *
     * @return string[]
     */
    public function getUsageLocations(): array
    {
        $usage = self::checkProductsUsage([$this->id]);
        return $usage[$this->id] ?? [];
    }

    /**
     * Check if this product is currently in use in any module.
     *
     * @return bool
     */
    public function isInUse(): bool
    {
        return !empty($this->getUsageLocations());
    }
}
