<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvoiceRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'sale_id',
        'export_id',
        'requester_id',
        'secondary_user_id',
        'margin_beneficiary_id',
        'primary_margin_percent',
        'secondary_margin_percent',
        'admin_id',
        'finance_id',
        'status',
        'tax_name',
        'tax_address',
        'tax_code',
        'billing_email',
        'draft_path',
        'official_path',
        'delivery_note_path',
        'note',
        'rejection_reason',
        'seller_name',
        'seller_company',
        'invoice_content_note',
        'customer_email',
        'delivery_address',
        'delivery_contact',
        'delivery_phone',
        'payment_terms_note',
        'item_descriptions',
        'requested_items',
        'needs_draft',
        'is_invoiced',
        'invoice_number',
        'invoiced_at',
    ];

    protected $casts = [
        'item_descriptions' => 'array',
        'requested_items' => 'array',
        'needs_draft' => 'boolean',
        'is_invoiced' => 'boolean',
        'invoiced_at' => 'datetime',
        'primary_margin_percent' => 'decimal:2',
        'secondary_margin_percent' => 'decimal:2',
    ];

    /**
     * Relationship with Sale
     */
    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * Relationship with Export
     */
    public function export()
    {
        return $this->belongsTo(Export::class);
    }

    /**
     * Relationship with Requester (Sales User)
     */
    public function requester()
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function secondaryUser()
    {
        return $this->belongsTo(User::class, 'secondary_user_id');
    }

    public function marginBeneficiary()
    {
        return $this->belongsTo(User::class, 'margin_beneficiary_id');
    }

    /**
     * Relationship with Admin (Sales Admin)
     */
    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * Relationship with Finance (Finance Admin)
     */
    public function finance()
    {
        return $this->belongsTo(User::class, 'finance_id');
    }

    /**
     * Relationship with Revisions (Lịch sử các phiên bản HĐ nháp/chính thức)
     */
    public function revisions()
    {
        return $this->hasMany(InvoiceRequestRevision::class)->orderBy('version', 'desc')->orderBy('id', 'desc');
    }

    /**
     * Get status label
     */
    public function getStatusLabelAttribute(): string
    {
        if ($this->needs_draft) {
            return match($this->status) {
                'pending' => 'Chờ KT import HĐ nháp',
                'draft_issued' => 'Đã có HĐ nháp (Chờ Sales duyệt)',
                'sales_confirmed' => 'Đã duyệt HĐ nháp',
                'official_issued' => 'Đã hoàn tất xuất HĐ',
                'rejected' => 'HĐ nháp chưa chính xác',
                default => 'Chờ xử lý',
            };
        }

        return match($this->status) {
            'pending' => 'Xuất trực tiếp (Chờ xuất hàng)',
            'draft_issued' => 'Đã đính kèm HĐ',
            'sales_confirmed', 'official_issued' => 'Đã hoàn tất xuất HĐ',
            'rejected' => 'Hóa đơn bị từ chối',
            default => 'Chờ xử lý',
        };
    }

    /**
     * Get status color class
     */
    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            'pending' => $this->needs_draft ? 'bg-amber-100 text-amber-800' : 'bg-cyan-100 text-cyan-800',
            'draft_issued' => 'bg-blue-100 text-blue-800',
            'sales_confirmed' => 'bg-emerald-100 text-emerald-800',
            'official_issued' => 'bg-emerald-100 text-emerald-800',
            'rejected' => 'bg-red-100 text-red-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * Get items list for this invoice request (supports partial invoicing)
     */
    public function getEffectiveItemsAttribute(): \Illuminate\Support\Collection
    {
        if (!empty($this->requested_items) && is_array($this->requested_items)) {
            return collect($this->requested_items);
        }

        if ($this->export && $this->export->items->isNotEmpty()) {
            return $this->export->items;
        }

        return $this->sale ? $this->sale->items : collect();
    }

    /**
     * Các dòng hàng đề nghị xuất hóa đơn, dùng chung cho trang chi tiết và file Excel.
     *
     * @return array<int, array{code: string, name: string, content: string, quantity: float, price: float, vat_label: string,
     *     subtotal: float, vat_amount: float, total: float, is_service: bool}>
     */
    public function invoiceLines(): array
    {
        $saleItems = $this->sale?->items ?? collect();
        $lines = [];
        foreach ($this->effective_items as $item) {
            $isArr = is_array($item);
            $productId = $isArr ? ($item['product_id'] ?? null) : $item->product_id;
            $code = $isArr ? ($item['product_code'] ?? ($item['product_name'] ?? '')) : ($item->product->code ?? $item->product_name);
            $name = $isArr ? ($item['product_name'] ?? '') : ($item->product->name ?? $item->product_name);

            // Dòng đơn bán tương ứng để lấy VAT và giá bán: đúng dòng đã chọn, không có thì theo sản phẩm
            $saleItem = ($isArr && !empty($item['sale_item_id']) ? $saleItems->firstWhere('id', $item['sale_item_id']) : null)
                ?? $saleItems->where('product_id', $productId)->first();
            $qty = (float) ($isArr ? ($item['quantity'] ?? 0) : $item->quantity);
            $price = (float) ($isArr ? ($item['price'] ?? 0) : ($saleItem ? $saleItem->price : ($item->unit_price ?? 0)));
            $vat = (float) ($isArr ? ($item['vat'] ?? ($saleItem ? $saleItem->vat : 8.0)) : ($saleItem ? $saleItem->vat : 8.0));

            $descKey = $isArr ? ($item['sale_item_id'] ?? $productId) : ($saleItem ? $saleItem->id : $item->id);
            // Nội dung xuất HĐ: Sales nhập ở yêu cầu → nội dung xuất HĐ trên đơn hàng → tên hàng
            $content = collect([
                $isArr ? ($item['custom_description'] ?? null) : null,
                $this->item_descriptions[$descKey] ?? $this->item_descriptions[$productId] ?? null,
                $saleItem?->custom_fields['invoice_description'] ?? null,
                $name,
            ])->first(fn ($v) => filled($v));

            $subtotal = $qty * $price;
            $vatAmount = $subtotal * max(0, $vat) / 100;
            $lines[] = [
                'code' => (string) $code,
                'name' => (string) $name,
                'content' => (string) $content,
                'quantity' => $qty,
                'price' => $price,
                'vat_label' => $vat < 0 ? 'KCT' : $vat . '%',
                'subtotal' => $subtotal,
                'vat_amount' => $vatAmount,
                'total' => $subtotal + $vatAmount,
                'is_service' => (bool) ($isArr ? !empty($item['is_service']) : ($saleItem ? $saleItem->is_service : false)),
            ];
        }

        return $lines;
    }
}
