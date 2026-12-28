<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Import;
use App\Models\ImportItem;
use App\Models\Warehouse;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * PurchaseImportSyncService - Handles automatic import creation when PO is received
 * 
 * This service syncs Purchase Order module with Warehouse Import module:
 * - When a PO is received, automatically creates an Import record
 * - Links the Import to the PO via reference_type and reference_id
 * - Adds inventory when Import is completed
 */
class PurchaseImportSyncService
{
    protected TransactionService $transactionService;

    public function __construct(TransactionService $transactionService)
    {
        $this->transactionService = $transactionService;
    }

    /**
     * Create import record when PO is received
     * 
     * @param PurchaseOrder $purchaseOrder
     * @param int|null $warehouseId - If not provided, uses default warehouse
     * @param bool $autoComplete - If true, auto-complete import and add inventory
     * @return Import|null
     */
    public function createImportFromPO(PurchaseOrder $purchaseOrder, ?int $warehouseId = null, bool $autoComplete = false): ?Import
    {
        // Check if import already exists for this PO
        $existingImport = Import::where('reference_type', 'purchase_order')
            ->where('reference_id', $purchaseOrder->id)
            ->first();

        if ($existingImport) {
            Log::info("Import already exists for PO #{$purchaseOrder->id}");
            return $existingImport;
        }

        // Get warehouse - use provided, or default, or first active
        if (!$warehouseId) {
            $warehouseId = $this->getDefaultWarehouseId();
        }

        if (!$warehouseId) {
            Log::warning("No warehouse available for PO #{$purchaseOrder->id}");
            return null;
        }

        DB::beginTransaction();
        try {
            // Create import record
            $import = Import::create([
                'code' => $purchaseOrder->code,
                'warehouse_id' => $warehouseId,
                'supplier_id' => $purchaseOrder->supplier_id,
                'date' => $purchaseOrder->actual_delivery ?? now(),
                'employee_id' => auth()->id(),
                'total_qty' => 0,
                'reference_type' => 'purchase_order',
                'reference_id' => $purchaseOrder->id,
                'note' => "Tự động tạo từ đơn mua hàng {$purchaseOrder->code} - NCC: {$purchaseOrder->supplier->name}",
                'status' => 'pending',
            ]);

            $totalQty = 0;

            // Create import items from PO items
            foreach ($purchaseOrder->items as $poItem) {
                if ($this->isServicePoItem($poItem)) {
                    Log::info("Skipping service PO item #{$poItem->id} when creating warehouse import");
                    continue;
                }

                // Use received_quantity if available, otherwise use ordered quantity
                $quantity = $poItem->received_quantity ?? $poItem->quantity;

                // Resolve product_id (tìm/tạo sản phẩm cho dòng PO chưa liên kết danh mục)
                $productId = $this->resolveProductIdForPoItem($poItem);

                // Skip items without a valid product_id (cannot import without product)
                if (!$productId) {
                    Log::warning("Skipping PO item '{$poItem->product_name}' - no matching product found in database");
                    continue;
                }

                $itemWarehouseId = $this->resolveWarehouseForPoItem($poItem, $warehouseId);

                // Chỉ gắn tối đa đúng số lượng nhập
                $poSerials = json_decode((string) $poItem->serial_number, true);
                $poSerials = is_array($poSerials) ? \App\Models\ProductItem::normalizeSerials($poSerials) : [];
                if (!$this->isCoveredSerialList($poItem, $poSerials, $itemWarehouseId)) {
                    $poSerials = array_slice($poSerials, 0, (int) $quantity);
                }

                ImportItem::create([
                    'import_id' => $import->id,
                    'product_id' => $productId,
                    'warehouse_id' => $itemWarehouseId,
                    'quantity' => $quantity,
                    'unit' => $poItem->unit,
                    'serial_number' => !empty($poSerials) ? json_encode($poSerials) : null,
                    'cost' => $poItem->unit_price * ($purchaseOrder->exchange_rate ?? 1),
                    'comments' => "[POItem:{$poItem->id}] Từ PO {$purchaseOrder->code} - {$poItem->product_name}",
                ]);
                $totalQty += $quantity;
            }

            $importItemsWarehouseIds = $import->items()->pluck('warehouse_id')->filter()->unique();
            $mainImportWarehouseId = $importItemsWarehouseIds->count() === 1 ? $importItemsWarehouseIds->first() : null;
            // Nhiều kho → kho phiếu để trống ("Nhiều kho"); chỉ lấy kho mặc định khi còn dòng chưa có kho
            $import->update([
                'warehouse_id' => $mainImportWarehouseId ?? ($import->items()->whereNull('warehouse_id')->exists() ? $warehouseId : null),
                'total_qty' => $totalQty
            ]);

            // Auto-complete if requested
            if ($autoComplete) {
                $this->transactionService->processImport([
                    'warehouse_id' => $mainImportWarehouseId ?? $warehouseId,
                ], $import);

                Log::info("Auto-completed Import #{$import->code} from PO #{$purchaseOrder->code}");
            }

            DB::commit();

            Log::info("Created Import #{$import->code} from PO #{$purchaseOrder->code}");
            return $import;

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to create import from PO #{$purchaseOrder->id}: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Xác định sản phẩm danh mục cho dòng PO chưa liên kết sản phẩm (VD: yêu cầu đặt hàng nhập
     * mã mới chưa có trong danh mục). Thứ tự: sản phẩm của dòng đơn bán → mã hàng → tên;
     * nếu là mã hàng hợp lệ mà danh mục chưa có thì tạo mới. Lưu lại liên kết vào dòng PO
     * và dòng yêu cầu đặt hàng để các bước sau (serial, tồn kho) dùng được.
     */
    public function resolveProductIdForPoItem(PurchaseOrderItem $poItem, bool $createIfMissing = true): ?int
    {
        if ($poItem->product_id) {
            return (int) $poItem->product_id;
        }

        $sorItem = $poItem->saleOrderRequestItem;
        $productId = $sorItem?->product_id ?: $sorItem?->saleItem?->product_id;

        $codeCandidates = array_values(array_filter([
            $sorItem?->part_number,
            $poItem->product_name,
        ], fn ($c) => $this->looksLikeProductCode((string) $c)));

        if (!$productId && !empty($codeCandidates)) {
            $productId = \App\Models\Product::whereIn('code', $codeCandidates)->value('id');
        }
        if (!$productId && $poItem->product_name) {
            $productId = \App\Models\Product::where('name', $poItem->product_name)->value('id');
        }
        if (!$productId) {
            // Mã gõ có khoảng trắng / kèm mô tả: khớp theo mã chuẩn hóa, không có thì tạo mới
            $text = $sorItem?->part_number ?: $sorItem?->saleItem?->product_name ?: $poItem->product_name;
            $productId = \App\Models\Product::resolveFromText($text, $createIfMissing, $poItem->unit)?->id;
            if ($productId) {
                Log::info("Resolved product #{$productId} ({$text}) for unlinked PO item #{$poItem->id}");
            }
        }

        if (!$productId) {
            return null;
        }

        $poItem->update(['product_id' => $productId]);
        if ($sorItem && !$sorItem->product_id) {
            $sorItem->update(['product_id' => $productId]);
        }
        // Gắn luôn vào dòng đơn bán, nếu không đơn bán vẫn "chưa có mã hàng" và không tạo được phiếu xuất
        if ($sorItem?->saleItem && !$sorItem->saleItem->product_id) {
            $sorItem->saleItem->update(['product_id' => $productId]);
        }

        return (int) $productId;
    }

    /** Mã hàng hợp lệ: không khoảng trắng, chỉ chữ/số và - _ . / (loại mô tả dài như "UTP for FG-60E, coterm ...") */
    protected function looksLikeProductCode(string $value): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9\-_.\/]{2,99}$/', trim($value));
    }

    /**
     * Get default warehouse ID from settings or first active warehouse
     */
    protected function getDefaultWarehouseId(): ?int
    {
        // Try to get from settings
        $defaultWarehouse = Setting::where('key', 'default_warehouse_id')->first();
        if ($defaultWarehouse && $defaultWarehouse->value) {
            return (int) $defaultWarehouse->value;
        }

        // Fall back to first active warehouse
        $warehouse = Warehouse::where('status', 'active')->first();
        return $warehouse?->id;
    }

    /**
     * Check if PO has linked import
     */
    public function hasImport(PurchaseOrder $purchaseOrder): bool
    {
        return Import::where('reference_type', 'purchase_order')
            ->where('reference_id', $purchaseOrder->id)
            ->exists();
    }

    /**
     * Get import linked to PO
     */
    public function getImport(PurchaseOrder $purchaseOrder): ?Import
    {
        return Import::where('reference_type', 'purchase_order')
            ->where('reference_id', $purchaseOrder->id)
            ->first();
    }

    public function createPartialImportFromPO(PurchaseOrder $purchaseOrder, array $receivedQtys, ?int $warehouseId = null, bool $autoComplete = false): ?Import
    {
        if (!$warehouseId) {
            $warehouseId = $this->getDefaultWarehouseId();
        }

        if (!$warehouseId) {
            Log::warning("No warehouse available for PO #{$purchaseOrder->id}");
            return null;
        }

        DB::beginTransaction();
        try {
            $import = Import::where('reference_type', 'purchase_order')
                ->where('reference_id', $purchaseOrder->id)
                ->first();

            if (!$import) {
                $import = Import::create([
                    'code' => $purchaseOrder->code,
                    'warehouse_id' => $warehouseId,
                    'supplier_id' => $purchaseOrder->supplier_id,
                    'date' => now(),
                    'employee_id' => auth()->id(),
                    'total_qty' => 0,
                    'reference_type' => 'purchase_order',
                    'reference_id' => $purchaseOrder->id,
                    'note' => "Nhập hàng từ đơn mua hàng {$purchaseOrder->code}",
                    'status' => 'pending',
                ]);
            }

            $batchQty = 0;
            foreach ($purchaseOrder->items as $poItem) {
                if ($this->isServicePoItem($poItem)) {
                    Log::info("Skipping service PO item #{$poItem->id} when creating partial warehouse import");
                    continue;
                }

                $qty = (float) ($receivedQtys[$poItem->id] ?? 0);
                if ($qty <= 0) continue;

                $productId = $this->resolveProductIdForPoItem($poItem);

                if (!$productId) {
                    Log::warning("Skipping PO item #{$poItem->id} '{$poItem->product_name}' - cannot resolve product for warehouse import");
                    continue;
                }

                $itemWarehouseId = $this->resolveWarehouseForPoItem($poItem, $warehouseId);

                // Parse serials and filter out already imported ones to support flexible partial matching
                $poSerials = [];
                if (!empty($poItem->serial_number)) {
                    $decoded = is_array($poItem->serial_number) ? $poItem->serial_number : json_decode($poItem->serial_number, true);
                    if (is_array($decoded)) {
                        $poSerials = array_values(array_filter($decoded, fn($s) => !empty(trim((string)$s))));
                    }
                }
                $poSerials = \App\Models\ProductItem::normalizeSerials($poSerials);
                $isCoveredList = $this->isCoveredSerialList($poItem, $poSerials, $itemWarehouseId);
                if (!empty($poSerials) && !$isCoveredList) {
                    $existingRealSerials = \App\Models\ProductItem::where('product_id', $productId)
                        ->whereIn('sku', $poSerials)
                        ->pluck('sku')
                        ->toArray();
                    $poSerials = array_values(array_diff($poSerials, $existingRealSerials));
                }
                // Đợt nhận này chỉ gắn tối đa đúng số lượng nhận; serial còn lại dành cho đợt sau
                if (!$isCoveredList) {
                    $poSerials = array_slice($poSerials, 0, (int) $qty);
                }
                $serialJson = !empty($poSerials) ? json_encode($poSerials) : null;

                ImportItem::create([
                    'import_id' => $import->id,
                    'product_id' => $productId,
                    'warehouse_id' => $itemWarehouseId,
                    'quantity' => $qty,
                    'unit' => $poItem->unit,
                    'serial_number' => $serialJson,
                    'cost' => $poItem->unit_price * ($purchaseOrder->exchange_rate ?? 1),
                    'comments' => "[POItem:{$poItem->id}] Từ PO {$purchaseOrder->code} (Nhận đợt ngày " . now()->format('d/m/Y') . ")",
                ]);
                $batchQty += $qty;
            }

            if ($batchQty <= 0) {
                DB::rollBack();
                return null;
            }

            $importItemsWarehouseIds = $import->items()->pluck('warehouse_id')->filter()->unique();
            $mainImportWarehouseId = $importItemsWarehouseIds->count() === 1 ? $importItemsWarehouseIds->first() : null;
            $hasUnprocessed = $import->items()->whereNull('processed_at')->exists();

            // Nhiều kho → kho phiếu để trống ("Nhiều kho"); chỉ lấy kho mặc định khi còn dòng chưa có kho
            $import->update([
                'warehouse_id' => $mainImportWarehouseId ?? ($import->items()->whereNull('warehouse_id')->exists() ? $warehouseId : null),
                'total_qty' => $import->items()->sum('quantity'),
                'status' => $hasUnprocessed ? ($autoComplete ? 'completed' : 'pending') : 'completed',
            ]);

            if ($autoComplete) {
                $this->transactionService->processImport([
                    'warehouse_id' => $mainImportWarehouseId ?? $warehouseId
                ], $import);
            }

            DB::commit();
            return $import;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to create partial import from PO #{$purchaseOrder->id}: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * License áp dụng cho nhiều thiết bị (VD: Coterm SL 1, 9 S/N): số serial trên PO nhiều hơn số lượng đặt
     * và nhập vào kho license → đây là S/N thiết bị áp dụng, phải giữ đủ, không cắt theo số lượng.
     */
    private function isCoveredSerialList(PurchaseOrderItem $poItem, array $serials, ?int $warehouseId): bool
    {
        return count($serials) > (int) $poItem->quantity
            && $warehouseId
            && Warehouse::find($warehouseId)?->isLicense();
    }

    /**
     * Services are commercial lines, not physical stock. The classification
     * originates from the quotation/Sale item and is carried through the SOR
     * linked to the PO item.
     */
    protected function isServicePoItem(PurchaseOrderItem $poItem): bool
    {
        return (bool) ($poItem->saleOrderRequestItem?->saleItem?->is_service ?? false);
    }

    protected function isLicenseItem(PurchaseOrderItem $poItem): bool
    {
        // Coterm is always a license entitlement, including legacy PO records
        // which do not have a Sale Order Request item attached.
        $productCode = strtoupper(trim((string) ($poItem->product?->code ?: '')));
        $productName = strtoupper(trim((string) ($poItem->product?->name ?: $poItem->product_name)));
        $category = strtoupper(trim((string) ($poItem->product?->category ?: '')));

        if (str_contains($productCode, 'COTERM') || str_contains($productName, 'COTERM') || str_contains($productName, 'CO-TERM') || str_contains($productName, 'GIA HẠN')) {
            return true;
        }

        if (\App\Models\SaleItem::isLicenseProductCode($productCode) || str_contains($category, 'LICENSE')) {
            return true;
        }

        // 1. Đã chọn Type là License khi tạo Yêu cầu đặt hàng từ Sales/PR
        if ($poItem->saleOrderRequestItem && strtolower(trim((string)$poItem->saleOrderRequestItem->type)) === 'license') {
            return true;
        }

        // 2. Mã sản phẩm ở Đặt hàng với hãng có upload file license
        if (!empty($poItem->license_file)) {
            $decoded = json_decode($poItem->license_file, true);
            if (!empty($decoded) && is_array($decoded) && count($decoded) > 0) {
                return true;
            } elseif (is_string($poItem->license_file) && !empty(trim($poItem->license_file))) {
                return true;
            }
        }

        return false;
    }

    protected function isFortinetVendor(?\App\Models\SaleOrderRequestItem $sorItem, PurchaseOrderItem $poItem): bool
    {
        $vendorName = '';
        if ($sorItem) {
            $vendorName = $sorItem->vendor ?: ($sorItem->vendorModel?->name ?? '');
        }
        if (empty($vendorName) && $poItem->purchaseOrder && $poItem->purchaseOrder->supplier) {
            $vendorName = $poItem->purchaseOrder->supplier->name;
        }
        return !empty($vendorName) && stripos($vendorName, 'Fortinet') !== false;
    }

    /**
     * Resolve correct warehouse based on PO item origin & attributes.
     * 
     * Classification Rules:
     * 1. License: Type = License (ở Yêu cầu đặt hàng) OR có file license được upload ở Đặt hàng với hãng → Kho license (WH_LICENSE)
     * 2. Runrate:
     *    - PO team tự tạo (Standalone PO - không gắn SOR) → Kho runrate (WH_RUNRATE)
     *    - Đặt từ Ticket → Kho runrate (WH_RUNRATE)
     *    - Hàng R/ RMA (bảo hành) → Kho runrate, kể cả khi đơn bán có dự án
     * 3. Dự án: Hàng được đặt cho đơn hàng Bán có DỰ ÁN:
     *    - Đơn hàng bán có project_id, hoặc type = 'project', hoặc isProjectOrder() = true
     *    - HOẶC dòng sản phẩm được phân loại là hàng dự án (SaleItem::PROJECT_DEAL_ITEM_TYPES)
     *    - HOẶC SOR item có thông tin dự án (isProjectItem() = true)
     *    → Kho dự án (WH_PROJECT)
     * 4. Hàng thuộc đơn hàng bán lẻ / Run-rate (không có dự án) → Kho runrate (WH_RUNRATE)
     * 5. Fallback: WH_RUNRATE hoặc default warehouse
     */
    public function resolveWarehouseForPoItem(PurchaseOrderItem $poItem, ?int $defaultWarehouseId = null): ?int
    {
        // 1. License → WH_LICENSE (ưu tiên cao nhất: Type=License hoặc có file license uploaded)
        if ($this->isLicenseItem($poItem)) {
            $licenseWh = \App\Models\Warehouse::where('code', 'WH_LICENSE')->first();
            if ($licenseWh) {
                return $licenseWh->id;
            }
        }

        $sorItem = $poItem->saleOrderRequestItem;
        $sor = $sorItem?->saleOrderRequest;

        // 2a. PO team tự tạo (Standalone PO - không có Yêu cầu đặt hàng / SOR) → WH_RUNRATE
        if (!$sorItem || !$sor) {
            $runrateWh = \App\Models\Warehouse::where('code', 'WH_RUNRATE')->first();
            if ($runrateWh) {
                return $runrateWh->id;
            }
        }

        // 2b. Đặt từ ticket (source_type = ticket hoặc ticket_id có giá trị) → WH_RUNRATE
        if ($sor->source_type === 'ticket' || $sor->ticket_id) {
            $runrateWh = \App\Models\Warehouse::where('code', 'WH_RUNRATE')->first();
            if ($runrateWh) {
                return $runrateWh->id;
            }
        }

        // 2c. Hàng R/ RMA (bảo hành) → WH_RUNRATE, kể cả khi đơn bán có dự án
        if ($sorItem->saleItem?->deal_item_type === 'rma') {
            $runrateWh = \App\Models\Warehouse::where('code', 'WH_RUNRATE')->first();
            if ($runrateWh) {
                return $runrateWh->id;
            }
        }

        // 3. Liên kết với Đơn hàng bán (Sale Order)
        $sale = $sor->sale;
        $isProject = false;

        // 3a. Ưu tiên cao nhất: Đơn hàng bán CÓ DỰ ÁN (project_id hoặc type = 'project' hoặc isProjectOrder)
        if ($sale && (!empty($sale->project_id) || $sale->type === 'project' || $sale->isProjectOrder())) {
            $isProject = true;
        }

        // 3b. Kiểm tra phân loại deal của sản phẩm (deal_item_type)
        $dealItemType = $sorItem->saleItem?->deal_item_type;
        if (in_array($dealItemType, \App\Models\SaleItem::PROJECT_DEAL_ITEM_TYPES, true)) {
            $isProject = true;
        } elseif (in_array($dealItemType, ['runrate_no_cq', 'runrate_with_cq'])) {
            // Nếu sản phẩm được chọn rõ là Runrate và đơn hàng không có mã dự án
            if (!$sale || empty($sale->project_id)) {
                $isProject = false;
            }
        }

        // 3c. Kiểm tra theo logic isProjectItem
        if (!$isProject && $sorItem->isProjectItem()) {
            $isProject = true;
        }

        if ($isProject) {
            $projectWh = \App\Models\Warehouse::where('code', 'WH_PROJECT')->first();
            if ($projectWh) {
                return $projectWh->id;
            }
        }

        // 4. Các đơn hàng bán lẻ / runrate / không có dự án → WH_RUNRATE
        $runrateWh = \App\Models\Warehouse::where('code', 'WH_RUNRATE')->first();
        if ($runrateWh) {
            return $runrateWh->id;
        }

        // 5. Fallback cuối cùng
        return $defaultWarehouseId;
    }

    /**
     * Sync serial numbers from PO items to linked Import items and ProductItems
     */
    public function syncImportSerialsFromPO(PurchaseOrder $purchaseOrder): void
    {
        $imports = Import::where('reference_type', 'purchase_order')
            ->where('reference_id', $purchaseOrder->id)
            ->get();

        if ($imports->isEmpty()) {
            return;
        }

        foreach ($imports as $import) {
            foreach ($purchaseOrder->items as $poItem) {
                $poItemSerials = $poItem->serial_number;
                $poSerialsArray = [];
                if (!empty($poItemSerials)) {
                    $decoded = is_array($poItemSerials) ? $poItemSerials : json_decode($poItemSerials, true);
                    if (is_array($decoded)) {
                        $poSerialsArray = array_values(array_filter($decoded, fn($s) => !empty(trim((string)$s))));
                    } elseif (is_string($poItemSerials) && !empty(trim($poItemSerials))) {
                        $poSerialsArray = [trim($poItemSerials)];
                    }
                }

                // Filter out serials that already exist in the database to support flexible partial matching
                $poSerialsArray = \App\Models\ProductItem::normalizeSerials($poSerialsArray);
                $isCoveredList = $this->isCoveredSerialList($poItem, $poSerialsArray, $this->resolveWarehouseForPoItem($poItem, $import->warehouse_id));

                if (!empty($poSerialsArray) && $poItem->product_id && !$isCoveredList) {
                    $existingRealSerials = \App\Models\ProductItem::where('product_id', $poItem->product_id)
                        ->whereIn('sku', $poSerialsArray)
                        ->pluck('sku')
                        ->toArray();
                    $poSerialsArray = array_values(array_diff($poSerialsArray, $existingRealSerials));
                }

                // Find matching ImportItem
                $poItemTag = "[POItem:{$poItem->id}]";
                $importItem = $import->items()
                    ->where('comments', 'like', "%{$poItemTag}%")
                    ->first();

                if (!$importItem && $poItem->product_id) {
                    $importItem = $import->items()
                        ->where('product_id', $poItem->product_id)
                        ->where('comments', 'not like', '%[POItem:%')
                        ->first();
                }

                if ($importItem) {
                    // Dòng phiếu nhập chỉ gắn tối đa đúng số lượng của dòng đó (nhận nhiều đợt / serial dư trên PO)
                    if (!$isCoveredList) {
                        $poSerialsArray = array_slice($poSerialsArray, 0, max(0, (int) $importItem->quantity));
                    }
                    $serialJson = !empty($poSerialsArray) ? json_encode($poSerialsArray) : null;
                    $correctWarehouseId = $this->resolveWarehouseForPoItem($poItem, $import->warehouse_id);

                    $updateData = [];
                    if ($importItem->serial_number !== $serialJson) {
                        $updateData['serial_number'] = $serialJson;
                    }
                    if ($correctWarehouseId && $importItem->warehouse_id !== $correctWarehouseId) {
                        $updateData['warehouse_id'] = $correctWarehouseId;
                    }

                    if (!empty($updateData)) {
                        $importItem->update($updateData);
                    }

                    // If import is completed, update ProductItem records in warehouse if placeholder SKUs or wrong warehouse exist
                    if ($import->status === 'completed' && $poItem->product_id) {
                        $productItems = \App\Models\ProductItem::where('import_id', $import->id)
                            ->where('product_id', $poItem->product_id)
                            ->get();

                        if ($correctWarehouseId) {
                            foreach ($productItems as $pi) {
                                if ($pi->warehouse_id !== $correctWarehouseId) {
                                    $pi->update(['warehouse_id' => $correctWarehouseId]);
                                }
                            }
                        }

                        // License: danh sách là S/N thiết bị áp dụng, không gán vào mã serial của license
                        if ($isCoveredList) {
                            foreach ($productItems as $pi) {
                                if ($pi->isNoSku() && $pi->covered_serials !== $poSerialsArray) {
                                    $pi->setCoveredSerials($poSerialsArray)->save();
                                }
                            }
                        } elseif (!empty($poSerialsArray)) {
                            // Nhiều dòng PO cùng sản phẩm: chỉ gắn S/N vào thiết bị của chính dòng này
                            $ownItems = $productItems->filter(fn ($pi) => str_contains((string) $pi->comments, $poItemTag));
                            if ($ownItems->isNotEmpty()) {
                                $productItems = $ownItems;
                            }
                            $existingRealSkus = $productItems->filter(function ($pi) {
                                return !str_starts_with($pi->sku, \App\Models\ProductItem::NO_SKU_PREFIX)
                                    && !str_starts_with($pi->sku, \App\Models\ProductItem::OLD_NO_SKU_PREFIX)
                                    && !empty($pi->sku);
                            })->pluck('sku')->toArray();

                            $serialsToAssign = array_diff($poSerialsArray, $existingRealSkus);

                            $placeholderItems = $productItems->filter(function ($pi) {
                                return str_starts_with($pi->sku, \App\Models\ProductItem::NO_SKU_PREFIX)
                                    || str_starts_with($pi->sku, \App\Models\ProductItem::OLD_NO_SKU_PREFIX)
                                    || empty($pi->sku);
                            });

                            foreach ($placeholderItems as $pi) {
                                if (empty($serialsToAssign)) break;
                                $nextSerial = array_shift($serialsToAssign);
                                $pi->update(['sku' => $nextSerial]);
                            }
                        }

                        // Resync inventory table stock count
                        app(\App\Services\InventoryService::class)->resyncStockFromItems($poItem->product_id);
                    }
                }
            }

            // Update main import warehouse_id
            $importItemsWarehouseIds = $import->items()->pluck('warehouse_id')->filter()->unique();
            $mainImportWarehouseId = $importItemsWarehouseIds->count() === 1 ? $importItemsWarehouseIds->first() : null;
            if ($mainImportWarehouseId && $import->warehouse_id !== $mainImportWarehouseId) {
                $import->update(['warehouse_id' => $mainImportWarehouseId]);
            }
        }
    }
}
