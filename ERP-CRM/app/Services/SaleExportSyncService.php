<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Export;
use App\Models\ExportItem;
use App\Models\Warehouse;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SaleExportSyncService - Handles automatic export creation when sale is approved
 * 
 * This service syncs Sale module with Warehouse Export module:
 * - When a Sale is approved, automatically creates an Export record
 * - Links the Export to the Sale via reference_type and reference_id
 * - Deducts inventory when Export is completed
 */
class SaleExportSyncService
{
    protected TransactionService $transactionService;
    protected \App\Services\InventoryService $inventoryService;

    public function __construct(TransactionService $transactionService, \App\Services\InventoryService $inventoryService)
    {
        $this->transactionService = $transactionService;
        $this->inventoryService = $inventoryService;
    }

    /**
     * Cancel export when sale is cancelled
     * If export was completed, revert inventory changes
     */
    public function cancelExportFromSale(Sale $sale): void
    {
        $exports = Export::where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->get();

        if ($exports->isEmpty()) {
            return;
        }

        DB::beginTransaction();
        try {
            foreach ($exports as $export) {
                if ($export->status === 'cancelled') {
                    continue;
                }

                // If export was completed, we need to revert inventory
                if ($export->status === 'completed') {
                    foreach ($export->items as $item) {
                        // 1. Re-add stock to inventory (kho của dòng; kho phiếu chỉ là mặc định / có thể để trống khi nhiều kho)
                        $itemWarehouseId = $item->warehouse_id ?: $export->warehouse_id;
                        if ($itemWarehouseId) {
                            $this->inventoryService->updateStock(
                                $item->product_id,
                                (int) $itemWarehouseId,
                                $item->quantity,
                                'add'
                            );
                        }

                        // 2. Revert ProductItems (if any were marked as sold)
                        \App\Models\ProductItem::where('export_id', $export->id)
                            ->where('product_id', $item->product_id)
                            ->update([
                                'status' => \App\Models\ProductItem::STATUS_IN_STOCK,
                                'export_id' => null
                            ]);
                    }

                    Log::info("Reverted inventory for cancelled Export #{$export->code} (Sale #{$sale->code})");
                }

                // Update status to cancelled
                $export->update(['status' => 'cancelled']);
                Log::info("Cancelled Export #{$export->code} because Sale #{$sale->code} was cancelled");
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to cancel exports for Sale #{$sale->id}: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Create export record when sale is approved
     * 
     * @param Sale $sale
     * @param int|null $warehouseId - If not provided, uses default warehouse
     * @param bool $autoComplete - If true, auto-complete export and deduct inventory
     * @return Export|null
     */
    public function createExportFromSale(Sale $sale, ?int $warehouseId = null, bool $autoComplete = false): ?Export
    {
        // Check if export already exists for this sale
        $existingExport = Export::where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->first();

        if ($existingExport) {
            // If existing export was cancelled, we might want to reactivate or create new?
            // For now, if it's cancelled, let's allow creating a new one or reactivating
            if ($existingExport->status === 'cancelled') {
                // Determine if we should reuse or create new. 
                // Simplest is to update status to pending and reuse if structure matches, 
                // but safer to just update it to pending and let user process it again.
                $existingExport->update(['status' => 'draft']);
                return $existingExport;
            }

            Log::info("Export already exists for Sale #{$sale->id}");
            return $existingExport;
        }

        // Get warehouse - use provided, or find optimal, or default
        if (!$warehouseId) {
            // Priority: Find warehouse with sufficient stock
            $warehouseId = $this->findOptimalWarehouse($sale);
        }

        if (!$warehouseId) {
            // Fallback: Default warehouse setting or first active
            $warehouseId = $this->getDefaultWarehouseId();
        }

        if (!$warehouseId) {
            Log::warning("No warehouse available for Sale #{$sale->id}");
            return null;
        }

        DB::beginTransaction();
        try {
            // Create export record
            $export = Export::create([
                'code' => $sale->code,
                'warehouse_id' => $warehouseId,
                'project_id' => $sale->project_id,
                'customer_id' => $sale->customer_id,
                'date' => $sale->date,
                'employee_id' => auth()->id(),
                'total_qty' => 0,
                'reference_type' => 'sale',
                'reference_id' => $sale->id,
                'note' => "Tự động tạo từ đơn hàng {$sale->code}",
                'status' => 'draft',
            ]);

            $totalQty = 0;

            // Create export items from sale items
            foreach ($sale->items as $saleItem) {
                ExportItem::create([
                    'export_id' => $export->id,
                    'product_id' => $saleItem->product_id,
                    'warehouse_id' => $warehouseId,
                    'quantity' => $saleItem->quantity,
                    'is_liquidation' => $saleItem->is_liquidation,
                    'unit' => null,
                    'serial_number' => null,
                    'comments' => "Từ đơn hàng {$sale->code} - {$saleItem->product_name}",
                    'unit_price' => $saleItem->price,
                    'total' => $saleItem->total,
                ]);
                $totalQty += $saleItem->quantity;
            }

            $export->update(['total_qty' => $totalQty]);

            // Auto sync serials/ProductItems from inventory for this sale
            $this->syncExportSerialsFromSale($sale);

            // Auto-complete if requested and auto_sync is enabled
            if ($autoComplete) {
                $this->transactionService->processExport([
                    'warehouse_id' => $warehouseId,
                ], $export);

                Log::info("Auto-completed Export #{$export->code} from Sale #{$sale->code}");
            }

            DB::commit();

            Log::info("Created Export #{$export->code} from Sale #{$sale->code}");
            return $export;

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to create export from Sale #{$sale->id}: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Find a warehouse that has sufficient stock for all items in the sale
     */
    protected function findOptimalWarehouse(Sale $sale): ?int
    {
        // Get all items and their quantities
        $neededItems = $sale->items->pluck('quantity', 'product_id')->toArray();

        // Check each active warehouse
        $warehouses = Warehouse::active()->get();

        foreach ($warehouses as $warehouse) {
            $hasStock = true;

            foreach ($neededItems as $productId => $neededQty) {
                $stock = $this->inventoryService->getStock($productId, $warehouse->id);
                if ($stock < $neededQty) {
                    $hasStock = false;
                    break;
                }
            }

            if ($hasStock) {
                return $warehouse->id;
            }
        }

        return null;
    }

    /**
     * Get default warehouse ID from settings or first active warehouse
     */
    protected function getDefaultWarehouseId(): ?int
    {
        // Try to get from settings
        $defaultWarehouseSetting = Setting::where('key', 'default_warehouse_id')->first();

        if ($defaultWarehouseSetting && $defaultWarehouseSetting->value) {
            $warehouseId = (int) $defaultWarehouseSetting->value;

            // Validate that this warehouse exists and is active
            $isActive = Warehouse::where('id', $warehouseId)
                ->where('status', 'active')
                ->exists();

            if ($isActive) {
                return $warehouseId;
            }
        }

        // Fall back to first active warehouse
        $warehouse = Warehouse::where('status', 'active')->first();
        return $warehouse?->id;
    }

    /**
     * Check if sale has linked export
     */
    public function hasExport(Sale $sale): bool
    {
        return Export::where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->exists();
    }

    /**
     * Get export linked to sale
     */
    public function getExport(Sale $sale): ?Export
    {
        return Export::where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->first();
    }

    /**
     * Đồng bộ kho xuất cho dòng phiếu theo đơn bán và tự gán hàng cho dòng ở Kho license.
     * Kho khác không tự gán S/N: S/N tự gán chiếm máy kho chưa hề quét, khiến phiếu khác không chọn được
     * máy đó và phiếu duyệt được dù S/N khác máy giao thật. Kho tự quét, thiếu thì chặn khi duyệt (processExport).
     * Ngoại lệ: hàng dự án / yêu cầu CQ mà máy từ PO của đơn còn đúng bằng số lượng xuất thì điền sẵn các máy đó.
     */
    public function syncExportSerialsFromSale(Sale $sale): void
    {
        $exports = Export::where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->get();

        if ($exports->isEmpty()) {
            return;
        }

        foreach ($exports as $export) {
            $warehouseId = $export->warehouse_id;

            foreach ($export->items as $exportItem) {
                $neededQty = $exportItem->quantity;
                if ($neededQty <= 0) continue;

                $productId = $exportItem->product_id;

                // Skip service items
                $isService = false;
                $saleItem = \App\Models\SaleItem::where('sale_id', $sale->id)
                    ->where('product_id', $productId)
                    ->first();
                if ($saleItem && $saleItem->is_service) {
                    $isService = true;
                }

                if ($isService) {
                    continue;
                }

                // Serial đang nằm ở phiếu xuất khác chưa hoàn thành → không được gán thêm cho phiếu này
                $reservedIds = $this->serialIdsReservedByOtherExports($exportItem);

                // Dòng đã có serial (kho quét / sửa tay) thì giữ nguyên, không lọc bỏ hay thay bằng thiết bị khác:
                // trước đây serial trùng phiếu khác bị bỏ âm thầm và bù bằng thiết bị Sales đang giữ nên xuất lệch S/N.
                // Serial không hợp lệ sẽ bị chặn khi lưu (ExportRequest) hoặc khi duyệt (processExport).
                $currentIds = array_map('intval', json_decode((string) $exportItem->serial_number, true) ?: []);
                if (!empty($currentIds) || $exportItem->no_serial_qty !== null) {
                    continue;
                }
                $allocatedIds = [];

                // Priority 1: ProductItems imported specifically for this Sale or Project
                if (count($allocatedIds) < $neededQty) {
                    $saleProjectItems = \App\Models\ProductItem::where('product_id', $productId)
                        ->where('status', \App\Models\ProductItem::STATUS_IN_STOCK)
                        ->whereNotIn('id', array_merge($allocatedIds, $reservedIds))
                        ->whereHas('import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest', function ($q) use ($sale) {
                            $q->where('sale_id', $sale->id);
                            if ($sale->project_id) {
                                $q->orWhereHas('sale', function ($sq) use ($sale) {
                                    $sq->where('project_id', $sale->project_id);
                                });
                            }
                        })
                        ->limit($neededQty - count($allocatedIds))
                        ->pluck('id')
                        ->toArray();

                    $allocatedIds = array_merge($allocatedIds, $saleProjectItems);
                }

                // Priority 2: Reserved/borrowed items by salesperson if still needed
                if (count($allocatedIds) < $neededQty) {
                    $remaining = $neededQty - count($allocatedIds);
                    $salespersonName = $sale->employee?->name ?? $sale->user?->name;
                    if ($salespersonName) {
                        $borrowedItems = \App\Models\ProductItem::where('product_id', $productId)
                            ->where('status', \App\Models\ProductItem::STATUS_IN_STOCK)
                            ->where('borrower', $salespersonName)
                            ->whereNotIn('id', array_merge($allocatedIds, $reservedIds))
                            ->limit($remaining)
                            ->pluck('id')
                            ->toArray();

                        $allocatedIds = array_merge($allocatedIds, $borrowedItems);
                    }
                }

                // Hàng có sẵn ở Kho runrate / license chỉ lấy từ suất giữ; tồn kho khác (VD tồn cũ kho dự án) không giữ được nên lấy tự do
                $holdableWarehouseIds ??= \App\Models\Warehouse::holdableIds();
                $isFromStock = $saleItem && $saleItem->is_from_stock
                    && in_array((int) ($exportItem->warehouse_id ?? $warehouseId), $holdableWarehouseIds, true);

                // Priority 3: Real serial items in stock (only for non-stock items or imported goods)
                if (!$isFromStock && count($allocatedIds) < $neededQty) {
                    $remaining = $neededQty - count($allocatedIds);
                    $realSerialItems = \App\Models\ProductItem::where('product_id', $productId)
                        ->where('status', \App\Models\ProductItem::STATUS_IN_STOCK)
                        ->hasSerial()
                        ->whereNotIn('id', array_merge($allocatedIds, $reservedIds))
                        ->where(function ($q) use ($salespersonName) {
                            $q->whereNull('borrower')->orWhere('borrower', '');
                            if ($salespersonName) {
                                $q->orWhere('borrower', $salespersonName);
                            }
                        })
                        ->when($warehouseId, function ($q) use ($warehouseId) {
                            $q->orderByRaw("warehouse_id = {$warehouseId} DESC");
                        })
                        ->limit($remaining)
                        ->pluck('id')
                        ->toArray();

                    $allocatedIds = array_merge($allocatedIds, $realSerialItems);
                }

                // Priority 4: Fallback to any in-stock items (only for non-stock items or imported goods)
                if (!$isFromStock && count($allocatedIds) < $neededQty) {
                    $remaining = $neededQty - count($allocatedIds);
                    $otherItems = \App\Models\ProductItem::where('product_id', $productId)
                        ->where('status', \App\Models\ProductItem::STATUS_IN_STOCK)
                        ->whereNotIn('id', array_merge($allocatedIds, $reservedIds))
                        ->where(function ($q) use ($salespersonName) {
                            $q->whereNull('borrower')->orWhere('borrower', '');
                            if ($salespersonName) {
                                $q->orWhere('borrower', $salespersonName);
                            }
                        })
                        ->when($warehouseId, function ($q) use ($warehouseId) {
                            $q->orderByRaw("warehouse_id = {$warehouseId} DESC");
                        })
                        ->limit($remaining)
                        ->pluck('id')
                        ->toArray();

                    $allocatedIds = array_merge($allocatedIds, $otherItems);
                }

                // Không tự gán hàng thuộc PO đặt trước chưa liên kết SO/P&L đã duyệt
                $blockedImportIds ??= \App\Models\PurchaseOrder::exportBlockedImportIds();
                if (!empty($allocatedIds) && !empty($blockedImportIds)) {
                    $blockedAllocated = \App\Models\ProductItem::whereIn('id', $allocatedIds)->whereIn('import_id', $blockedImportIds)->pluck('id')->all();
                    $allocatedIds = array_values(array_diff($allocatedIds, $blockedAllocated));
                }

                // Hàng runrate yêu cầu CQ / hàng dự án: dòng đó chỉ nhận thiết bị thuộc PO đặt cho đơn này;
                // dòng khác không nhận thiết bị đã khoá cho đơn khác.
                if (!empty($allocatedIds)) {
                    $isCqLine = $saleItem && in_array($saleItem->deal_item_type, \App\Models\ProductItem::PO_LOCKED_DEAL_ITEM_TYPES, true)
                        && \App\Models\ProductItem::where('product_id', $productId)->cqLocked($sale->id)->exists();
                    $cqAllowedIds = \App\Models\ProductItem::whereIn('id', $allocatedIds)
                        ->when($isCqLine, fn ($q) => $q->cqLocked($sale->id), fn ($q) => $q->notCqLockedForOthers($sale->id))
                        ->pluck('id')
                        ->all();
                    $allocatedIds = array_values(array_intersect($allocatedIds, $cqAllowedIds)); // giữ thứ tự ưu tiên
                }

                // Update exportItem serial_number if changed
                $serialJson = !empty($allocatedIds) ? json_encode(array_values($allocatedIds)) : null;
                // Không gán được hàng: giữ kho sẵn có của dòng, chỉ dòng chưa có kho mới lấy kho phiếu
                $allocatedWarehouseId = !empty($allocatedIds)
                    ? \App\Models\ProductItem::whereIn('id', $allocatedIds)->value('warehouse_id')
                    : ($exportItem->warehouse_id ?: $warehouseId);

                // Ngoài Kho license: chỉ xác định kho xuất, không gán S/N. Kho hiện tại đủ hàng xuất được cho dòng thì giữ
                // nguyên (dòng không lưu hàng đã gán nên nếu tính lại mỗi lần mở phiếu thì kho vừa chọn sẽ bị đổi).
                $licenseWarehouseIds ??= Warehouse::licenseIds()->map(fn ($id) => (int) $id)->all();
                if (!in_array((int) $allocatedWarehouseId, $licenseWarehouseIds, true)) {
                    $serialJson = null;
                    $currentWarehouseId = (int) ($exportItem->warehouse_id ?: $warehouseId);
                    if ($currentWarehouseId && !in_array($currentWarehouseId, $licenseWarehouseIds, true)) {
                        $isPoLockedLine = $saleItem && in_array($saleItem->deal_item_type, \App\Models\ProductItem::PO_LOCKED_DEAL_ITEM_TYPES, true)
                            && \App\Models\ProductItem::where('product_id', $productId)->cqLocked($sale->id)->exists();
                        $available = \App\Models\ProductItem::where('product_id', $productId)
                            ->where('warehouse_id', $currentWarehouseId)
                            ->where('status', \App\Models\ProductItem::STATUS_IN_STOCK)
                            ->when($isPoLockedLine, fn ($q) => $q->cqLocked($sale->id), fn ($q) => $q->notCqLockedForOthers($sale->id))
                            ->sum('quantity');
                        if ($available >= $neededQty) {
                            $allocatedWarehouseId = $currentWarehouseId;
                        }
                    }

                    $orderedItems = $this->exactItemsOrderedForLine($sale, $saleItem, $productId, (int) $neededQty, $reservedIds, $blockedImportIds);
                    if ($orderedItems) {
                        $serialJson = json_encode($orderedItems->pluck('id')->all());
                        $allocatedWarehouseId = (int) $orderedItems->first()->warehouse_id;
                    }
                }

                if ($exportItem->serial_number !== $serialJson || (int) $exportItem->warehouse_id !== (int) $allocatedWarehouseId) {
                    $exportItem->update([
                        'serial_number' => $serialJson,
                        'warehouse_id' => $allocatedWarehouseId,
                    ]);
                }
            }

            $export->syncWarehouseFromItems();
        }
    }

    /**
     * Máy từ PO đặt cho đúng đơn này khi chỉ có một cách chọn: hàng dự án / yêu cầu CQ (đã khoá cho đơn, đơn khác
     * không xuất được), tất cả có S/N, cùng một kho và số máy còn lại bằng đúng số lượng xuất. Không thì null (kho tự quét).
     */
    protected function exactItemsOrderedForLine(Sale $sale, ?\App\Models\SaleItem $saleItem, int $productId, int $quantity, array $reservedIds, array $blockedImportIds): ?\Illuminate\Support\Collection
    {
        if (!$saleItem || !in_array($saleItem->deal_item_type, \App\Models\ProductItem::PO_LOCKED_DEAL_ITEM_TYPES, true)) {
            return null;
        }

        $items = \App\Models\ProductItem::where('product_id', $productId)
            ->where('status', \App\Models\ProductItem::STATUS_IN_STOCK)
            ->cqLocked($sale->id)
            ->whereNotIn('id', $reservedIds)
            ->when($blockedImportIds, fn ($q) => $q->whereNotIn('import_id', $blockedImportIds))
            ->orderBy('id')
            ->get(['id', 'sku', 'warehouse_id']);

        $allHaveSerial = $items->every(fn ($i) => !str_starts_with($i->sku, \App\Models\ProductItem::NO_SKU_PREFIX)
            && !str_starts_with($i->sku, \App\Models\ProductItem::OLD_NO_SKU_PREFIX));

        return $items->count() === $quantity && $allHaveSerial && $items->pluck('warehouse_id')->unique()->count() === 1
            ? $items
            : null;
    }

    /**
     * ID thiết bị (serial) đã được chọn ở dòng của phiếu xuất khác chưa hoàn thành / chưa hủy.
     */
    protected function serialIdsReservedByOtherExports(\App\Models\ExportItem $exportItem): array
    {
        return \App\Models\ExportItem::where('id', '!=', $exportItem->id)
            ->whereNotNull('serial_number')
            ->whereHas('export', fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled']))
            ->pluck('serial_number')
            ->flatMap(fn ($json) => array_map('intval', json_decode((string) $json, true) ?: []))
            ->unique()
            ->values()
            ->all();
    }
}
