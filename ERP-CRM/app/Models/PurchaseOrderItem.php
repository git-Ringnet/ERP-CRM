<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_order_id', 'product_id', 'product_name',
        'sale_order_request_item_id', 'ordered_quantity', 'serial_number',
        'quantity', 'received_quantity', 'unit', 'unit_price', 'warehouse_unit_price', 'discount_percent', 'total', 'note',
        'vat_percent', 'vat_amount', 'status', 'license_file',
        'draft_added_at', 'merged_from_code',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'total' => 'decimal:2',
        'vat_percent' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'draft_added_at' => 'datetime',
    ];

    /** Các mức VAT được chọn, giống đơn hàng bán (-1 = không chịu thuế) */
    public const VAT_OPTIONS = ['-1' => 'KCT', '0' => '0%', '5' => '5%', '8' => '8%', '10' => '10%'];

    protected static function booted(): void
    {
        // VAT của dòng (chưa trừ chiết khấu chung của PO) luôn khớp thành tiền và % VAT
        static::saving(function (self $item) {
            $item->vat_amount = $item->vatFor();
        });
    }

    /** Tiền VAT của dòng theo loại tiền của PO, sau khi trừ chiết khấu chung của PO */
    public function vatFor(float $orderDiscountPercent = 0): float
    {
        return round((float) $this->total * (1 - $orderDiscountPercent / 100) * max(0, (float) $this->vat_percent) / 100, 2);
    }

    /** % VAT mặc định cho dòng PO lấy từ yêu cầu đặt hàng: theo dòng hàng trên đơn bán, không có thì 8% */
    public static function defaultVatFor(?SaleOrderRequestItem $requestItem): float
    {
        return (float) ($requestItem?->saleItem?->vat ?? 8);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function saleOrderRequestItem(): BelongsTo
    {
        return $this->belongsTo(SaleOrderRequestItem::class, 'sale_order_request_item_id');
    }

    public function getRemainingQuantityAttribute(): int
    {
        return $this->quantity - $this->received_quantity;
    }

    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'ordered' => 'Chờ hàng',
            'shipping' => 'Đang về',
            'received' => 'Đã về',
            'cancelled' => 'Hủy',
            default => 'Chờ hàng'
        };
    }
}
