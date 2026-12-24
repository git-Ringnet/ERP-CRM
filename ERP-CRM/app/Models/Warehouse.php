<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'code',
        'name',
        'type',
        'address',
        'area',
        'capacity',
        'manager_id',
        'phone',
        'status',
        'product_type',
        'note',

    ];

    protected $casts = [
        'area' => 'decimal:2',
        'capacity' => 'integer',

    ];

    /**
     * Get the manager of the warehouse.
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * Get the inventories in this warehouse.
     */
    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    /**
     * Get the imports for this warehouse.
     */
    public function imports(): HasMany
    {
        return $this->hasMany(Import::class);
    }

    /**
     * Get the exports for this warehouse.
     */
    public function exports(): HasMany
    {
        return $this->hasMany(Export::class);
    }

    /**
     * Get the transfers from this warehouse.
     */
    public function transfersFrom(): HasMany
    {
        return $this->hasMany(Transfer::class, 'from_warehouse_id');
    }

    /**
     * Get the transfers to this warehouse.
     */
    public function transfersTo(): HasMany
    {
        return $this->hasMany(Transfer::class, 'to_warehouse_id');
    }

    /**
     * Scope: Active warehouses only.
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Id các kho license (cùng điều kiện với isLicense).
     */
    public static function licenseIds(): \Illuminate\Support\Collection
    {
        return static::where('code', 'WH_LICENSE')->orWhere('type', 'virtual')->pluck('id');
    }

    /**
     * Scope: Filter by type.
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope: Filter by status.
     */
    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /** Kho được phép giữ hàng: runrate và license. Hàng dự án vẫn không giữ được. */
    public const HOLDABLE_CODES = ['WH_RUNRATE', 'WH_LICENSE'];

    /** @return int[] */
    public static function holdableIds(): array
    {
        return static::whereIn('code', self::HOLDABLE_CODES)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Kho license (mã WH_LICENSE hoặc kho ảo): hàng là license, không phải thiết bị vật lý. */
    public function isLicense(): bool
    {
        return $this->code === 'WH_LICENSE' || $this->type === 'virtual';
    }

    /**
     * Check if warehouse has inventory.
     */
    public function hasInventory(): bool
    {
        // Dòng tồn kho = 0 được tạo tự động cho mọi kho khi đồng bộ tồn (resyncStockFromItems),
        // nên chỉ tính là còn hàng khi có tồn thực sự hoặc còn serial/lô đang nằm trong kho (kể cả hàng hỏng / chờ thanh lý).
        return $this->inventories()->where('stock', '>', 0)->exists()
            || ProductItem::where('warehouse_id', $this->id)
                ->whereIn('status', self::PHYSICAL_ITEM_STATUSES)
                ->exists();
    }

    /** Trạng thái thiết bị còn nằm thực tế trong kho. */
    public const PHYSICAL_ITEM_STATUSES = [
        ProductItem::STATUS_IN_STOCK,
        ProductItem::STATUS_DAMAGED,
        ProductItem::STATUS_LIQUIDATION,
    ];

    /**
     * Chứng từ bị xóa dây chuyền (ON DELETE CASCADE) nếu xóa kho: phiếu xuất, phiếu chuyển kho, phân bổ chi phí vận chuyển.
     */
    public function cascadingDocumentCounts(): array
    {
        $counts = [
            'phiếu xuất' => $this->exports()->count(),
            'phiếu chuyển kho' => Transfer::where('from_warehouse_id', $this->id)
                ->orWhere('to_warehouse_id', $this->id)->count(),
            'phân bổ chi phí vận chuyển' => \Illuminate\Support\Facades\DB::table('shipping_allocations')
                ->where('warehouse_id', $this->id)->count(),
        ];

        return array_filter($counts);
    }

    /**
     * Generate unique warehouse code.
     */
    public static function generateCode(): string
    {
        $prefix = 'WH';
        $lastWarehouse = self::orderBy('id', 'desc')->first();
        $nextNumber = $lastWarehouse ? ((int) substr($lastWarehouse->code, 2)) + 1 : 1;
        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Get status label in Vietnamese.
     */
    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'active' => 'Đang hoạt động',
            'maintenance' => 'Đang bảo trì',
            'inactive' => 'Ngừng hoạt động',
            default => $this->status,
        };
    }

    /**
     * Get type label in Vietnamese.
     */
    public function getTypeLabelAttribute(): string
    {
        return match($this->type) {
            'physical' => 'Kho vật lý',
            'virtual' => 'Kho ảo',
            default => $this->type,
        };
    }
}
