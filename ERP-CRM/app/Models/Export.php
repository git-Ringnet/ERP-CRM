<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Export extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'code',
        'warehouse_id',
        'project_id',
        'customer_id',
        'contact_id',
        'date',
        'employee_id',
        'total_qty',
        'reference_type',
        'reference_id',
        'note',
        'status',
        'delivery_note_html',
        'delivery_note_saved_at',
        'delivery_note_saved_by',
    ];

    protected $casts = [
        'date' => 'date',
        'delivery_note_saved_at' => 'datetime',
        'total_qty' => 'integer',
        'reference_id' => 'integer',
    ];

    public function deliveryNoteSavedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_note_saved_by');
    }

    /**
     * Get the warehouse for this export.
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Get the project for this export.
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Get the customer for this export.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the associated sale order if reference_type is sale.
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'reference_id');
    }

    /**
     * Get the contact person for this export.
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /**
     * Get the employee who created this export.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    /**
     * Get the items for this export.
     */
    public function items(): HasMany
    {
        return $this->hasMany(ExportItem::class);
    }

    /**
     * Scope: Filter by status.
     */
    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope: Filter by date range.
     */
    public function scopeByDateRange($query, $from, $to)
    {
        return $query->whereBetween('date', [$from, $to]);
    }

    /**
     * Scope: Filter by warehouse.
     */
    public function scopeByWarehouse($query, int $warehouseId)
    {
        // Phiếu nhiều kho (kho phiếu để trống) vẫn lọc ra được theo kho của từng dòng
        return $query->where(fn ($q) => $q->where('warehouse_id', $warehouseId)
            ->orWhereHas('items', fn ($iq) => $iq->where('warehouse_id', $warehouseId)));
    }

    /**
     * Scope: phiếu có hàng thật sự xuất từ kho này. Tính theo kho của từng dòng; dòng chưa ghi kho
     * (hoặc phiếu chưa có dòng) thì theo kho đầu phiếu.
     */
    public function scopeByLineWarehouse($query, int $warehouseId)
    {
        return $query->where(fn ($q) => $q
            ->whereHas('items', fn ($iq) => $iq->where('warehouse_id', $warehouseId))
            ->orWhere(fn ($h) => $h->where('warehouse_id', $warehouseId)
                ->where(fn ($n) => $n->whereHas('items', fn ($iq) => $iq->whereNull('warehouse_id'))
                    ->orWhereDoesntHave('items'))));
    }

    /**
     * Tên các kho thật sự xuất hàng của phiếu (cùng cách tính với bộ lọc kho). Cần nạp sẵn items.
     *
     * @param  \Illuminate\Support\Collection<int, string>  $names  tên kho theo id
     */
    public function lineWarehouseNames(\Illuminate\Support\Collection $names): string
    {
        $ids = $this->items->isEmpty()
            ? collect([$this->warehouse_id])
            : $this->items->map(fn ($item) => $item->warehouse_id ?: $this->warehouse_id);

        return $ids->filter()->unique()->map(fn ($id) => $names->get($id))->filter()->sort()->implode(', ');
    }

    /**
     * Phiếu có dòng xuất từ kho license (kho ảo) không, theo kho của dòng, dòng chưa ghi kho thì theo đầu phiếu.
     *
     * @param  \Illuminate\Support\Collection<int, int>  $licenseWarehouseIds  Warehouse::licenseIds()
     */
    public function isLicenseExport(\Illuminate\Support\Collection $licenseWarehouseIds): bool
    {
        return $this->items->contains(fn ($item) => $licenseWarehouseIds->contains($item->warehouse_id ?: $this->warehouse_id));
    }

    /**
     * Scope: bộ lọc của trang Danh sách phiếu xuất kho, dùng chung cho màn hình và file Excel.
     */
    public function scopeFilter($query, array $filters)
    {
        $value = fn (string $key) => is_scalar($filters[$key] ?? null) ? trim((string) $filters[$key]) : '';

        if ($value('warehouse_id') !== '') {
            $query->byLineWarehouse((int) $value('warehouse_id'));
        }
        foreach (['project_id', 'customer_id', 'status'] as $column) {
            if ($value($column) !== '') {
                $query->where($column, $value($column));
            }
        }

        // Tình trạng hóa đơn: đã xuất HĐ / đã yêu cầu xuất HĐ / chưa yêu cầu (theo yêu cầu gắn phiếu, không có thì theo đơn bán)
        if ($value('invoice_status') !== '') {
            $invoiceStatus = $value('invoice_status');
            $invoiced = fn ($q) => $q->where(fn ($w) => $w->where('is_invoiced', true)->orWhere('status', 'official_issued'));
            $anyRequest = function ($q) use ($invoiced, $invoiceStatus) {
                $q->whereHas('invoiceRequest', fn ($r) => $invoiceStatus === 'invoiced' ? $invoiced($r) : $r)
                  ->orWhere(fn ($w) => $w->whereDoesntHave('invoiceRequest')->where('reference_type', 'sale')
                      ->whereHas('sale.invoiceRequests', fn ($r) => $invoiceStatus === 'invoiced' ? $invoiced($r) : $r));
            };
            match ($invoiceStatus) {
                'invoiced' => $query->where($anyRequest),
                'requested' => $query->where($anyRequest)->whereNot(function ($q) use ($invoiced) {
                    $q->whereHas('invoiceRequest', $invoiced)
                      ->orWhere(fn ($w) => $w->whereDoesntHave('invoiceRequest')->whereHas('sale.invoiceRequests', $invoiced));
                }),
                'none' => $query->where('reference_type', 'sale')->whereDoesntHave('invoiceRequest')->whereDoesntHave('sale.invoiceRequests'),
                default => null,
            };
        }

        // Lọc theo hãng của sản phẩm trên phiếu xuất
        if ($value('brand') !== '') {
            $query->whereHas('items.product', fn ($p) => $p->where('brand', $value('brand')));
        }

        if ($value('date_from') !== '') {
            $query->whereDate('date', '>=', $value('date_from'));
        }
        if ($value('date_to') !== '') {
            $query->whereDate('date', '<=', $value('date_to'));
        }

        // Tìm theo mã phiếu, ghi chú, khách hàng, SO, PO (gắn thẳng đơn hoặc qua gom đơn), số yêu cầu / số hóa đơn
        if ($value('search') !== '') {
            $like = '%' . $value('search') . '%';
            $invoice = fn ($q) => $q->where(fn ($w) => $w->where('invoice_requests.id', 'like', $like)->orWhere('invoice_requests.invoice_number', 'like', $like));
            $query->where(function ($q) use ($like, $invoice) {
                $q->where('code', 'like', $like)
                  ->orWhere('note', 'like', $like)
                  ->orWhereHas('customer', fn ($c) => $c->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)))
                  ->orWhereHas('invoiceRequest', $invoice)
                  ->orWhereHas('sale', fn ($s) => $s->where(fn ($w) => $w->where('code', 'like', $like)
                      ->orWhereHas('invoiceRequests', $invoice)
                      ->orWhereHas('purchaseOrders', fn ($po) => $po->where('code', 'like', $like))
                      ->orWhereHas('orderRequests.items.purchaseOrderItems.purchaseOrder', fn ($po) => $po->where('code', 'like', $like))));
            });
        }

        return $query;
    }

    /**
     * Tên kho để in phiếu: kho phiếu, hoặc phiếu nhiều kho thì liệt kê kho của các dòng.
     */
    public function getWarehouseLabelAttribute(): string
    {
        if ($this->warehouse) {
            return $this->warehouse->name;
        }

        $ids = $this->items->pluck('warehouse_id')->filter()->unique();

        return $ids->isEmpty() ? '' : Warehouse::whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', ');
    }

    /**
     * Đồng bộ kho của phiếu theo kho các dòng hàng: cùng 1 kho → kho đó; nhiều kho → để trống ("Nhiều kho").
     * Còn dòng chưa có kho thì giữ nguyên: kho phiếu đang là kho mặc định khi duyệt cho dòng đó.
     */
    public function syncWarehouseFromItems(): void
    {
        $itemWarehouseIds = $this->items()->pluck('warehouse_id');
        if ($itemWarehouseIds->isEmpty() || $itemWarehouseIds->contains(fn ($id) => empty($id))) {
            return;
        }

        $distinct = $itemWarehouseIds->map(fn ($id) => (int) $id)->unique();
        $headerWarehouseId = $distinct->count() === 1 ? $distinct->first() : null;
        $current = $this->warehouse_id === null ? null : (int) $this->warehouse_id;
        if ($current !== $headerWarehouseId) {
            $this->update(['warehouse_id' => $headerWarehouseId]);
        }
    }

    /**
     * Scope: Filter exports based on user roles/departments.
     */
    public function scopeForUser($query, User $user)
    {
        // 1. Quyền xem tất cả phiếu xuất kho hoặc các vai trò quản trị, kho, kế toán
        if ($user->can('view_all_exports') ||
            $user->hasAnyRole(['super_admin', 'admin', 'director', 'warehouse_manager', 'warehouse_staff', 'purchase_manager', 'purchase_staff', 'accountant', 'legal_team', 'order_management']) ||
            $user->department === 'PM' ||
            $user->department === 'PO' ||
            $user->department === 'Warehouse') {
            return $query;
        }

        // 2. Sales Manager hoặc Trưởng nhóm: xem các phiếu của team mình (thuộc nhóm quản lý hoặc cùng phòng ban)
        if ($user->hasRole('sales_manager') || $user->leadingGroups()->where('status', 'active')->exists()) {
            $managedIds = $user->getLeadGroupMemberIds();
            return $query->where(function ($q) use ($user, $managedIds) {
                $q->whereHas('project', function ($pq) use ($user, $managedIds) {
                    $pq->whereIn('manager_id', $managedIds)
                      ->orWhereHas('manager', function ($m) use ($user) {
                          $m->where('department', $user->department);
                      });
                })
                ->orWhereHas('sale', function ($sq) use ($user, $managedIds) {
                    $sq->whereIn('user_id', $managedIds)
                      ->orWhereHas('user', function ($m) use ($user) {
                          $m->where('department', $user->department);
                      });
                })
                ->orWhereIn('employee_id', $managedIds);
            });
        }

        // 3. Nhân viên Sales / User chỉ xem bản thân (view_own_exports):
        // Chỉ xem phiếu xuất của chính mình (nhân viên phụ trách là mình hoặc phiếu xuất cho đơn hàng của mình)
        return $query->where(function ($q) use ($user) {
            $q->where('employee_id', $user->id)
              ->orWhereHas('sale', function ($sq) use ($user) {
                  $sq->where('user_id', $user->id);
              });
        });
    }

    /**
     * Generate unique export code.
     */
    public static function generateCode(): string
    {
        $maxNum = 0;
        $codes = self::where('code', 'LIKE', 'EXP%')->pluck('code');
        foreach ($codes as $c) {
            if (preg_match('/^EXP(\d+)$/i', $c, $m)) {
                $num = (int) $m[1];
                if ($num > $maxNum) {
                    $maxNum = $num;
                }
            }
        }
        $nextNumber = $maxNum + 1;

        do {
            $code = 'EXP' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
            if (!self::where('code', $code)->exists()) {
                return $code;
            }
            $nextNumber++;
        } while (true);
    }

    /**
     * Get status label in Vietnamese.
     */
    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'draft' => 'Bản nháp',
            'pending_admin' => 'Chờ Admin duyệt xuất',
            'pending_invoice' => 'Chờ KT xuất hóa đơn',
            'pending' => 'Chờ xử lý',
            'completed' => 'Hoàn thành',
            'cancelled' => 'Đã hủy',
            'rejected' => 'Từ chối',
            default => $this->status,
        };
    }

    /**
     * Get total amount of the export slip.
     */
    public function getTotalAmountAttribute(): float
    {
        return (float) $this->items->sum(function($item) {
            return $item->calculated_total;
        });
    }

    /**
     * Get status color for badge.
     */
    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            'draft' => 'gray',
            'pending_admin' => 'yellow',
            'pending_invoice' => 'orange',
            'pending' => 'blue',
            'completed' => 'green',
            'cancelled' => 'gray',
            'rejected' => 'red',
            default => 'gray',
        };
    }

    /**
     * Yêu cầu xuất hóa đơn đã tạo ra phiếu xuất này (Admin nhập thông tin người nhận / giao hàng ở đây).
     */
    public function invoiceRequest(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(InvoiceRequest::class, 'export_id')->latestOfMany();
    }

    /**
     * Tình trạng hóa đơn của phiếu xuất (theo yêu cầu xuất HĐ gắn phiếu, không có thì theo đơn bán).
     *
     * @return array{key: string, label: string, color: string, number: ?string, request_id: ?int}|null null khi phiếu không gắn đơn bán
     */
    public function invoiceStatus(): ?array
    {
        $requests = $this->invoiceRequest
            ? collect([$this->invoiceRequest])
            : ($this->reference_type === 'sale' && $this->sale ? $this->sale->invoiceRequests : collect());

        if ($requests->isEmpty()) {
            return $this->reference_type === 'sale'
                ? ['key' => 'none', 'label' => 'Chưa yêu cầu xuất HĐ', 'color' => 'gray', 'number' => null, 'request_id' => null]
                : null;
        }

        $invoiced = $requests->first(fn ($r) => $r->is_invoiced || $r->status === 'official_issued');
        if ($invoiced) {
            return ['key' => 'invoiced', 'label' => 'Đã xuất HĐ', 'color' => 'emerald', 'number' => $invoiced->invoice_number, 'request_id' => $invoiced->id];
        }

        $latest = $requests->sortByDesc('id')->first();

        return ['key' => 'requested', 'label' => 'Đã yêu cầu xuất HĐ', 'color' => 'amber', 'number' => null, 'request_id' => $latest->id];
    }

    /**
     * Thông tin giao hàng cho Kho: ưu tiên yêu cầu xuất hóa đơn gắn với phiếu, sau đó yêu cầu gần nhất của SO
     * có thông tin giao hàng, cuối cùng là địa chỉ giao / người liên hệ trên SO.
     *
     * @return array{contact: ?string, phone: ?string, address: ?string, customer: ?string, partner: ?string,
     *               end_user: ?string, delivery_date: ?string, invoice_request_id: ?int}
     */
    public function deliveryInfo(?Sale $sale = null): array
    {
        $sale ??= $this->reference_type === 'sale' ? $this->sale : null;
        $request = $this->invoiceRequest;
        if (!$request && $sale) {
            $request = $sale->invoiceRequests
                ->filter(fn ($r) => $r->delivery_contact || $r->delivery_phone || $r->delivery_address)
                ->sortByDesc('id')
                ->first();
        }
        $contact = $this->contact ?? $sale?->contact;
        $pick = fn (...$values) => collect($values)->map(fn ($v) => is_string($v) ? trim($v) : $v)->first(fn ($v) => filled($v));
        $endUser = $pick($sale?->eu_name);

        return [
            'contact' => $pick($request?->delivery_contact, $contact?->name),
            'phone' => $pick($request?->delivery_phone, $contact?->phone),
            'address' => $pick($request?->delivery_address, $sale?->delivery_address),
            'customer' => $pick($sale?->customer_name, $this->customer?->name),
            'partner' => $pick($sale?->si_name_en),
            'end_user' => $endUser ? $endUser . ($sale?->eu_tax_code ? ' - ' . $sale->eu_tax_code : '') : null,
            'delivery_date' => $sale?->delivery_date ? \Illuminate\Support\Carbon::parse($sale->delivery_date)->format('d/m/Y') : null,
            'invoice_request_id' => $request?->id,
        ];
    }
}
