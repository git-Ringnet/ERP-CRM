<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class ProductItem extends Model
{
    use HasFactory;

    /**
     * Status constants
     * Requirements: 3.1
     */
    public const STATUS_IN_STOCK = 'in_stock';
    public const STATUS_SOLD = 'sold';
    public const STATUS_DAMAGED = 'damaged';
    public const STATUS_TRANSFERRED = 'transferred';
    public const STATUS_LIQUIDATION = 'liquidation';

    /**
     * NO_SKU prefix for items without physical SKU
     * Requirements: 3.4
     */
    public const NO_SKU_PREFIX = 'NOSERIAL';
    public const OLD_NO_SKU_PREFIX = 'NOSKU';

    /** Độ dài tối đa cột sku, bằng cột S/N của Yêu cầu đặt hàng. */
    public const SKU_MAX_LENGTH = 255;

    /**
     * Chuẩn hoá danh sách serial: nhận chuỗi hoặc mảng, tách theo xuống dòng và dấu phẩy.
     * Khoảng trắng KHÔNG tách: cả chuỗi tính là 1 S/N, giống Yêu cầu đặt hàng và Duyệt đặt hàng.
     */
    public static function normalizeSerials($input): array
    {
        $parts = [];
        foreach ((array) $input as $value) {
            if (is_array($value)) {
                $parts = array_merge($parts, static::normalizeSerials($value));
                continue;
            }
            foreach (preg_split('/[\r\n,]+/u', (string) $value) as $serial) {
                $serial = trim($serial);
                if ($serial !== '') {
                    $parts[] = $serial;
                }
            }
        }
        return $parts;
    }

    /**
     * Fillable fields
     * Requirements: 3.1
     */
    protected $fillable = [
        'product_id',
        'sku',
        'description',
        'cost_usd',
        'price_tiers',
        'quantity',
        'comments',
        'warehouse_id',
        'import_id',
        'po_code',
        'export_id',
        'status',
        'warranty_months',
        'expiry_date',
        'borrower',
        'custom_fields',
    ];

    /**
     * Casts
     */
    protected $casts = [
        'cost_usd' => 'decimal:2',
        'price_tiers' => 'array',
        'quantity' => 'integer',
        'expiry_date' => 'date',
        'warranty_months' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'custom_fields' => 'array',
    ];

    /**
     * Appends
     */
    protected $appends = [
        'purchase_order_code',
        'project_name',
        'order_creator_name',
        'r_model_orderer_info'
    ];

    /**
     * Ghi chú người nhập hàng ghi lúc nhập (VD: CN, TW, Hàng Demo) để phân biệt hàng cùng mã:
     * bỏ phần hệ thống tự ghi ("[POItem:12] Từ PO ...", "Từ đơn hàng ..."), bỏ trùng, cắt ghi chú quá dài.
     *
     * @param  iterable<?string>  $comments
     * @return array<int, string>
     */
    public static function importNotes(iterable $comments, int $maxLength = 80): array
    {
        $notes = [];
        foreach ($comments as $comment) {
            foreach (preg_split('/\s*;\s*/u', (string) $comment) as $part) {
                $part = trim((string) preg_replace('/\[POItem:\d+\][^;]*/u', '', $part));
                if ($part === '' || preg_match('/^(Từ đơn hàng|Từ PO|Hàng về từ PO)\b/u', $part)) {
                    continue;
                }
                $note = mb_strlen($part) > $maxLength ? mb_substr($part, 0, $maxLength) . '…' : $part;
                $notes[mb_strtolower($note)] = $note;
            }
        }

        return array_values($notes);
    }

    /**
     * Relationship: ProductItem belongs to Product
     * Requirements: 3.2
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Relationship: ProductItem belongs to Warehouse
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Relationship: ProductItem belongs to Import
     * Requirements: 7.1
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    /**
     * Relationship: ProductItem belongs to Export
     */
    public function export(): BelongsTo
    {
        return $this->belongsTo(Export::class);
    }

    /**
     * Generate NO_SKU identifier for items without physical SKU
     * Format: NOSERIAL-{product_id}-{sequential_number}
     * Requirements: 3.4
     */
    public static function generateNoSku(int $productId): string
    {
        // Get the next sequential number for this product's NO_SKU items (checking both prefixes)
        $lastNoSku = self::where('product_id', $productId)
            ->where(function($query) use ($productId) {
                $query->where('sku', 'like', self::NO_SKU_PREFIX . '-' . $productId . '-%')
                      ->orWhere('sku', 'like', self::OLD_NO_SKU_PREFIX . '-' . $productId . '-%');
            })
            ->orderBy('sku', 'desc')
            ->value('sku');

        if ($lastNoSku) {
            // Extract the sequential number and increment
            $parts = explode('-', $lastNoSku);
            $lastNumber = (int) end($parts);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        // Format: NOSERIAL-{product_id}-{sequential_number} (3-digit padded)
        return sprintf('%s-%d-%03d', self::NO_SKU_PREFIX, $productId, $nextNumber);
    }

    /**
     * Check if this item has a NO_SKU identifier
     * Requirements: 3.4
     */
    public function isNoSku(): bool
    {
        return str_starts_with($this->sku, self::NO_SKU_PREFIX) || str_starts_with($this->sku, self::OLD_NO_SKU_PREFIX);
    }

    /** Tiền tố ghi danh sách S/N thiết bị được license áp dụng vào mô tả. */
    public const COVERED_SERIALS_LABEL = 'S/N thiết bị áp dụng:';

    /** Ghi danh sách S/N thiết bị áp dụng (custom_fields để hiển thị, mô tả để tra cứu). Chưa save. */
    public function setCoveredSerials(array $serials): static
    {
        $this->custom_fields = array_merge($this->custom_fields ?? [], ['covered_serials' => array_values($serials)]);
        $lines = array_filter(
            preg_split('/\r?\n/', (string) $this->description),
            fn ($line) => trim($line) !== '' && !str_starts_with(trim($line), self::COVERED_SERIALS_LABEL)
        );
        $lines[] = self::COVERED_SERIALS_LABEL . ' ' . implode(', ', $serials);
        $this->description = implode("\n", $lines);

        return $this;
    }

    /**
     * License (Coterm, Renewal...): danh sách S/N thiết bị được license áp dụng
     * (Sales / đặt hàng với hãng điền chung 1 ô, lúc nhập kho lưu vào custom_fields).
     */
    public function getCoveredSerialsAttribute(): array
    {
        $serials = $this->custom_fields['covered_serials'] ?? null;
        if (is_array($serials) && !empty($serials)) {
            return array_values($serials);
        }
        $description = (string) $this->description;
        $pos = mb_strpos($description, self::COVERED_SERIALS_LABEL);
        if ($pos === false) {
            return [];
        }
        $line = strtok(mb_substr($description, $pos + mb_strlen(self::COVERED_SERIALS_LABEL)), "\n");

        return static::normalizeSerials((string) $line);
    }

    /**
     * S/N thiết bị license áp dụng: đã lưu lúc nhập kho, nếu chưa có thì lấy S/N Sales điền
     * trên yêu cầu đặt hàng (dòng PO đã nhận item này).
     */
    public function getAppliedSerialsAttribute(): array
    {
        return $this->covered_serials
            ?: static::normalizeSerials((string) $this->sale_order_request_item?->serial_number);
    }

    /**
     * Scope for items without serial
     */
    public function scopeNoSerial($query)
    {
        return $query->where(function ($q) {
            $q->where('sku', 'like', self::NO_SKU_PREFIX . '%')
                ->orWhere('sku', 'like', self::OLD_NO_SKU_PREFIX . '%');
        });
    }

    /**
     * Scope for items with serial
     */
    public function scopeHasSerial($query)
    {
        return $query->where('sku', 'not like', self::NO_SKU_PREFIX . '%')
            ->where('sku', 'not like', self::OLD_NO_SKU_PREFIX . '%');
    }

    /**
     * Loại dòng bán bắt buộc xuất đúng thiết bị / S/N theo PO đã đặt cho đơn.
     */
    public const PO_LOCKED_DEAL_ITEM_TYPES = ['runrate_with_cq', ...SaleItem::PROJECT_DEAL_ITEM_TYPES];

    /**
     * Ghép thiết bị (product_items) với dòng PO (cq_poi) đã nhận nó.
     */
    public const PO_ITEM_MATCH_SQL = "(product_items.comments LIKE CONCAT('%[POItem:', cq_poi.id, ']%')
        OR ((product_items.comments IS NULL OR product_items.comments NOT LIKE '%[POItem:%') AND cq_poi.product_id = product_items.product_id))";

    /**
     * Hàng runrate yêu cầu cấp CQ và hàng dự án: thiết bị nhập từ PO đặt cho dòng bán thuộc
     * PO_LOCKED_DEAL_ITEM_TYPES bị khoá cho đúng đơn bán đó (bắt buộc xuất đúng S/N theo PO đã đặt),
     * không được giữ / xuất chéo.
     *
     * @param  int|null  $saleId  null: khoá cho bất kỳ đơn nào
     * @param  bool  $otherSalesOnly  true: chỉ khoá cho đơn KHÁC $saleId
     */
    private static function cqLockSubquery($q, ?int $saleId, bool $otherSalesOnly): void
    {
        $q->select(DB::raw(1))
            ->from('imports as cq_i')
            ->join('purchase_order_items as cq_poi', 'cq_poi.purchase_order_id', '=', 'cq_i.reference_id')
            // Đúng dòng PO đã nhận thiết bị (thẻ [POItem:id] lúc nhập); PO có nhiều dòng cùng mã hàng cho nhiều đơn
            // thì ghép theo mã hàng sẽ khoá nhầm. Thiết bị không có thẻ mới ghép theo mã hàng.
            ->whereRaw(self::PO_ITEM_MATCH_SQL)
            ->join('sale_order_request_items as cq_sori', 'cq_sori.id', '=', 'cq_poi.sale_order_request_item_id')
            ->join('sale_items as cq_si', 'cq_si.id', '=', 'cq_sori.sale_item_id')
            ->join('sale_order_requests as cq_sor', 'cq_sor.id', '=', 'cq_sori.sale_order_request_id')
            // Đơn bán đã hủy thì nhả khoá: thiết bị thành hàng tồn tự do, giữ / xuất cho đơn khác được
            ->join('sales as cq_s', 'cq_s.id', '=', 'cq_sor.sale_id')
            ->where('cq_s.status', '<>', 'cancelled')
            ->whereColumn('cq_i.id', 'product_items.import_id')
            ->where('cq_i.reference_type', 'purchase_order')
            ->whereIn('cq_si.deal_item_type', self::PO_LOCKED_DEAL_ITEM_TYPES)
            ->when($saleId !== null, fn ($w) => $w->where('cq_sor.sale_id', $otherSalesOnly ? '<>' : '=', $saleId));
    }

    /**
     * Điều kiện SQL "thiết bị nhập từ PO đặt cho đơn bán thỏa $saleSql" (đơn bán: src_s, yêu cầu đặt hàng: src_sor).
     * Đi qua yêu cầu đặt hàng của đúng dòng PO đã nhận thiết bị; PO cũ gắn thẳng đơn bán thì dùng đơn đó.
     */
    private static function orderedForSql(string $table, string $requestSql, string $directSql): string
    {
        $match = str_replace(['product_items.', 'cq_poi.'], [$table . '.', 'src_poi.'], self::PO_ITEM_MATCH_SQL);

        return "(EXISTS (SELECT 1 FROM imports src_i
                JOIN purchase_order_items src_poi ON src_poi.purchase_order_id = src_i.reference_id
                JOIN sale_order_request_items src_sori ON src_sori.id = src_poi.sale_order_request_item_id
                JOIN sale_order_requests src_sor ON src_sor.id = src_sori.sale_order_request_id
                JOIN sales src_s ON src_s.id = src_sor.sale_id
                WHERE src_i.id = {$table}.import_id AND src_i.reference_type = 'purchase_order' AND {$requestSql} AND {$match})
            OR EXISTS (SELECT 1 FROM imports src_i
                JOIN purchase_orders src_po ON src_po.id = src_i.reference_id
                JOIN sales src_s ON src_s.id = src_po.sale_id
                WHERE src_i.id = {$table}.import_id AND src_i.reference_type = 'purchase_order' AND {$directSql}))";
    }

    /**
     * Hàng của một Sales: đặt cho đơn của Sales đó (người tạo yêu cầu đặt hàng / phụ trách đơn) hoặc Sales đang giữ.
     *
     * @return array{0: string, 1: array} SQL và tham số, dùng cho whereRaw
     */
    public static function salesFilterSql(int $userId, string $table = 'product_items'): array
    {
        $ordered = self::orderedForSql($table, '(src_sor.created_by = ? OR src_s.user_id = ?)', 'src_s.user_id = ?');

        // Người giữ được lưu theo tên
        return ["({$table}.borrower = (SELECT name FROM users WHERE id = ?) OR {$ordered})", [$userId, $userId, $userId, $userId]];
    }

    /**
     * Hàng đặt cho một dự án. Trả về SQL và tham số như salesFilterSql.
     */
    public static function projectFilterSql(int $projectId, string $table = 'product_items'): array
    {
        return [self::orderedForSql($table, 'src_s.project_id = ?', 'src_s.project_id = ?'), [$projectId, $projectId]];
    }

    /**
     * Thiết bị khoá CQ (cho bất kỳ đơn nào, hoặc cho đúng $saleId).
     */
    public function scopeCqLocked($query, ?int $saleId = null)
    {
        return $query->whereExists(fn ($q) => self::cqLockSubquery($q, $saleId, false));
    }

    /**
     * Thiết bị nhập từ đúng dòng PO đặt cho đơn bán (mọi loại hàng, qua yêu cầu đặt hàng).
     */
    public function scopeOrderedForSale($query, int $saleId)
    {
        return $query->whereExists(fn ($q) => $q->select(DB::raw(1))
            ->from('imports as cq_i')
            ->join('purchase_order_items as cq_poi', 'cq_poi.purchase_order_id', '=', 'cq_i.reference_id')
            ->whereRaw(self::PO_ITEM_MATCH_SQL)
            ->join('sale_order_request_items as cq_sori', 'cq_sori.id', '=', 'cq_poi.sale_order_request_item_id')
            ->join('sale_order_requests as cq_sor', 'cq_sor.id', '=', 'cq_sori.sale_order_request_id')
            ->whereColumn('cq_i.id', 'product_items.import_id')
            ->where('cq_i.reference_type', 'purchase_order')
            ->where('cq_sor.sale_id', $saleId));
    }

    /**
     * Loại thiết bị khoá CQ cho đơn khác (null: loại mọi thiết bị khoá CQ).
     */
    public function scopeNotCqLockedForOthers($query, ?int $saleId = null)
    {
        return $query->whereNotExists(fn ($q) => self::cqLockSubquery($q, $saleId, $saleId !== null));
    }

    /**
     * Thiết bị được phép giữ: mọi hàng runrate / license trừ hàng khoá CQ / dự án.
     * License đặt cho đơn bán vẫn giữ được; kho kiểm soát khi duyệt phiếu giữ hàng.
     */
    public function scopeHoldable($query)
    {
        return $query->notCqLockedForOthers();
    }

    /**
     * Get all available statuses
     */
    public static function getStatuses(): array
    {
        return [
            self::STATUS_IN_STOCK => 'Trong kho',
            self::STATUS_SOLD => 'Đã bán',
            self::STATUS_DAMAGED => 'Hư hỏng',
            self::STATUS_TRANSFERRED => 'Đã chuyển',
            self::STATUS_LIQUIDATION => 'Thanh lý',
        ];
    }

    /**
     * Get the Purchase Order for this item.
     */
    public function getPurchaseOrderAttribute()
    {
        return $this->import && $this->import->reference_type === 'purchase_order' 
            ? $this->import->purchaseOrder 
            : null;
    }

    /**
     * Get PO code.
     */
    public function getPurchaseOrderCodeAttribute(): ?string
    {
        // Ưu tiên Số PO sửa riêng cho thiết bị, rồi Số PO trên phiếu nhập (quản trị viên có thể sửa lại
        // cho khớp PO khác), sau đó mới tới PO liên kết khi nhận hàng.
        return trim((string) $this->po_code)
            ?: (trim((string) $this->import?->po_code) ?: ($this->purchase_order?->code ?: null));
    }

    /**
     * File license PO Team đã upload trên dòng PO của sản phẩm này (để Kho license xem/tải/in).
     *
     * @return array<int, array{item_id:int, index:int, name:string}>
     */
    public function getLicenseFilesAttribute(): array
    {
        $po = $this->purchase_order;
        if (!$po) {
            return [];
        }

        $files = [];
        foreach ($po->items->where('product_id', $this->product_id) as $poItem) {
            if (!$poItem->license_file) {
                continue;
            }
            $decoded = json_decode($poItem->license_file, true);
            $paths = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : [$poItem->license_file];
            foreach (array_values($paths) as $index => $path) {
                $files[] = ['item_id' => $poItem->id, 'index' => $index, 'name' => basename($path)];
            }
        }

        return $files;
    }

    /**
     * Get the related PO Item.
     */
    public function getPoItemAttribute()
    {
        if (!$this->purchase_order) {
            return null;
        }
        // PO có nhiều dòng cùng mã hàng cho nhiều đơn: lấy đúng dòng đã nhận thiết bị (thẻ [POItem:id] ghi lúc nhập)
        if (preg_match('/\[POItem:(\d+)\]/', (string) $this->comments, $matches)) {
            $taggedItem = $this->purchase_order->relationLoaded('items')
                ? $this->purchase_order->items->firstWhere('id', (int) $matches[1])
                : $this->purchase_order->items()->whereKey((int) $matches[1])->first();
            if ($taggedItem) {
                return $taggedItem;
            }
        }
        if ($this->purchase_order->relationLoaded('items')) {
            return $this->purchase_order->items->firstWhere('product_id', $this->product_id);
        }
        return $this->purchase_order->items()
            ->where('product_id', $this->product_id)
            ->first();
    }

    /**
     * Get the related Sale Order Request Item.
     */
    public function getSaleOrderRequestItemAttribute()
    {
        return $this->po_item ? $this->po_item->saleOrderRequestItem : null;
    }

    /**
     * Determine if this ProductItem is classified as a Project item (Hàng dự án) vs Run-rate item (Hàng run-rate)
     */
    public function isProjectItem(): bool
    {
        if ($this->warehouse && $this->warehouse->code === 'WH_PROJECT') {
            return true;
        }
        if ($this->warehouse && $this->warehouse->code === 'WH_RUNRATE') {
            return false;
        }

        if ($this->sale_order_request_item) {
            return $this->sale_order_request_item->isProjectItem();
        }

        if ($this->import && $this->import->purchaseOrder) {
            foreach ($this->import->purchaseOrder->items as $poItem) {
                if ($poItem->saleOrderRequestItem) {
                    return $poItem->saleOrderRequestItem->isProjectItem();
                }
            }
        }

        return false;
    }

    public function getProjectNameAttribute(): ?string
    {
        // Try to get sale from sale order request item or purchase order
        $sale = null;
        if ($this->sale_order_request_item && $this->sale_order_request_item->saleOrderRequest) {
            $sale = $this->sale_order_request_item->saleOrderRequest->sale;
        }
        if (!$sale && $this->purchase_order) {
            $sale = $this->purchase_order->sale;
        }

        // If there is a linked project, return its Code - Name
        if ($sale && $sale->project) {
            $project = $sale->project;
            return $project->code ? "{$project->code} - {$project->name}" : $project->name;
        }

        // Fallback to eu_name_mst or sale's customer_name
        return $this->sale_order_request_item?->eu_name_mst ?: ($sale?->customer_name ?: null);
    }

    /** Đơn bán mà thiết bị được đặt cho (PO gom nhiều đơn thì lấy theo đúng dòng PO). */
    public function getLinkedSaleAttribute(): ?Sale
    {
        return $this->sale_order_request_item?->saleOrderRequest?->sale ?: $this->purchase_order?->sale;
    }

    /** Mã - tên dự án; null khi đơn không gắn dự án (khác project_name: không thay bằng End User). */
    public function getLinkedProjectLabelAttribute(): ?string
    {
        $project = $this->linked_sale?->project;

        return $project ? implode(' - ', array_filter([$project->code, $project->name])) : null;
    }

    public function getEndUserNameAttribute(): ?string
    {
        return $this->sale_order_request_item?->eu_name_mst ?: ($this->linked_sale?->eu_name ?: null);
    }

    /** Người phụ trách chính, phụ của dự án; đơn không gắn dự án thì lấy Sales phụ trách đơn. */
    public function getProjectOwnerNameAttribute(): ?string
    {
        $sale = $this->linked_sale;
        $project = $sale?->project;
        $names = array_unique(array_filter([$project?->manager?->name, $project?->secondaryManager?->name]));

        return $names ? implode(', ', $names) : $sale?->user?->name;
    }

    /**
     * Get Orderer (Người đặt hàng).
     */
    public function getOrderCreatorNameAttribute(): ?string
    {
        if ($this->sale_order_request_item) {
            $sor = $this->sale_order_request_item->saleOrderRequest;
            if ($sor && $sor->creator) {
                return $sor->creator->name;
            }
        }

        if ($this->purchase_order) {
            if ($this->purchase_order->sale && $this->purchase_order->sale->user) {
                return $this->purchase_order->sale->user->name;
            }
            return $this->purchase_order->creator ? $this->purchase_order->creator->name : null;
        }

        return null;
    }

    public function getRModelOrdererInfoAttribute(): ?string
    {
        if ($this->purchase_order) {
            $partner = $this->purchase_order->linked_partner_names;
            $salesperson = $this->purchase_order->linked_salesperson_names;
            $poCode = $this->purchase_order->code;
            $creator = $this->order_creator_name;

            $parts = [];
            if ($partner && $partner !== 'N/A') {
                $parts[] = $partner;
            }
            if ($salesperson && $salesperson !== 'N/A') {
                $parts[] = '(' . $salesperson . ')';
            }
            $partnerSalesperson = implode(' ', $parts);

            $creatorPo = [];
            if ($creator) {
                $creatorPo[] = $creator;
            }
            if ($poCode) {
                $creatorPo[] = 'P.O ' . $poCode;
            }
            $creatorPoStr = implode(' - ', $creatorPo);

            if ($partnerSalesperson && $creatorPoStr) {
                return $partnerSalesperson . ', ' . $creatorPoStr;
            } elseif ($partnerSalesperson) {
                return $partnerSalesperson;
            } else {
                return $creatorPoStr ?: 'N/A';
            }
        }
        return $this->order_creator_name ?: 'N/A';
    }


    /**
     * Get unified trace info (PO, supplier, SO, sales, project, comments)
     */
    public function getTraceInfoAttribute(): array
    {
        $po = $this->import?->purchaseOrder ?: $this->purchase_order;
        $poItem = $this->po_item;
        $sorItem = $poItem?->saleOrderRequestItem;
        $sor = $sorItem?->saleOrderRequest;
        $sale = $po?->sale ?: ($this->export?->sale ?: ($sor?->sale ?: null));

        $salesName = $sale?->user?->name 
            ?: ($sor?->creator?->name 
            ?: ($this->order_creator_name 
            ?: ($po?->creator?->name ?: null)));

        $project = $sale?->project ?: ($this->export?->project ?: null);
        $projectName = $project ? ($project->code ? "{$project->code} - {$project->name}" : $project->name) : $this->project_name;

        return [
            'po_code' => $po?->code ?: '-',
            'supplier_name' => $po?->supplier?->name ?: '-',
            'sale_code' => $sale?->code ?: '-',
            'sales_name' => $salesName ?: '-',
            'project_name' => $projectName ?: '-',
            'comments' => $this->comments ?: '-',
        ];
    }
}
