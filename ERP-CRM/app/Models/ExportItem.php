<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExportItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'export_id',
        'product_id',
        'warehouse_id',
        'quantity',
        'requested_quantity',
        'unit',
        'serial_number',
        'no_serial_qty',
        'comments',
        'is_liquidation',
        'unit_price',
        'total',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'requested_quantity' => 'integer',
        'no_serial_qty' => 'integer',
        'is_liquidation' => 'boolean',
        'unit_price' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    /**
     * Get the export that owns this item.
     */
    public function export(): BelongsTo
    {
        return $this->belongsTo(Export::class);
    }

    /**
     * Get the product for this item.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * ID thiết bị (product_items) đã chọn cho dòng.
     */
    public function selectedItemIds(): array
    {
        return array_values(array_unique(array_map('intval', json_decode((string) $this->serial_number, true) ?: [])));
    }

    /**
     * Khai báo S/N của dòng xuất: S/N đã quét + số hàng không S/N phải bằng số lượng xuất.
     * Mã chỉ có hàng không S/N thì tự tính đủ; Kho license hệ thống tự gán nên không yêu cầu khai.
     *
     * @return array{required: bool, scanned: int, no_serial: int, serial_stock: int, no_serial_stock: int, error: ?string}
     */
    public function serialDeclaration(?int $warehouseId = null): array
    {
        $warehouseId = (int) ($warehouseId ?: $this->warehouse_id ?: $this->export?->warehouse_id);
        $stock = fn () => ProductItem::where('product_id', $this->product_id)
            ->where('warehouse_id', $warehouseId)
            ->where('status', $this->is_liquidation ? ProductItem::STATUS_LIQUIDATION : ProductItem::STATUS_IN_STOCK)
            ->where('quantity', '>', 0);

        $scanned = ProductItem::whereIn('id', $this->selectedItemIds())->hasSerial()->count();
        $serialStock = $stock()->hasSerial()->count();
        $noSerialStock = (int) $stock()->noSerial()->sum('quantity');
        $quantity = (int) $this->quantity;
        $required = !Warehouse::licenseIds()->contains($warehouseId) && ($serialStock > 0 || $scanned > 0);
        $noSerial = $required ? (int) $this->no_serial_qty : max(0, $quantity - $scanned);

        $error = null;
        if ($required) {
            $code = $this->product?->code ?? "ID {$this->product_id}";
            if ($noSerial > $noSerialStock) {
                $error = "Sản phẩm {$code}: khai xuất {$noSerial} hàng không S/N nhưng kho chỉ còn {$noSerialStock}.";
            } elseif ($scanned + $noSerial > $quantity) {
                $error = "Sản phẩm {$code}: đã khai " . ($scanned + $noSerial) . " (S/N: {$scanned}, không S/N: {$noSerial}), nhiều hơn số lượng xuất ({$quantity}).";
            } elseif ($scanned + $noSerial < $quantity) {
                $error = "Sản phẩm {$code}: mới khai " . ($scanned + $noSerial) . "/{$quantity} (S/N: {$scanned}, không S/N: {$noSerial}). Vui lòng bấm Chỉnh sửa và quét đủ S/N"
                    . ($noSerialStock > 0 ? ' hoặc nhập số hàng không S/N' : '') . ' trước khi duyệt.';
            }
        }

        return [
            'required' => $required,
            'scanned' => $scanned,
            'no_serial' => $noSerial,
            'serial_stock' => $serialStock,
            'no_serial_stock' => $noSerialStock,
            'error' => $error,
        ];
    }

    /**
     * Get calculated total for the item (legacy support).
     */
    public function getCalculatedTotalAttribute()
    {
        if ($this->total > 0) return (float) $this->total;

        $price = $this->unit_price;
        if (!$price || $price == 0) {
            // Fallback for legacy records - try to get from inventory avg cost
            $price = \App\Models\Inventory::where('product_id', $this->product_id)
                ->where('warehouse_id', $this->warehouse_id ?? $this->export->warehouse_id)
                ->first()->avg_cost ?? 0;
        }
        return (float) ($price * $this->quantity);
    }
}
