<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportRequest;
use App\Models\Import;
use App\Models\ImportItem;
use App\Models\Product;
use App\Models\ProductItem;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ApprovedImportEditService;
use App\Services\TransactionService;
use App\Services\ProductItemService;
use App\Services\NotificationService;
use App\Services\WarehouseJournalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\PurchaseOrder;

/**
 * ImportController - Handles all import (nhập kho) operations
 * Requirements: 1.1, 1.4
 */
class ImportController extends Controller
{
    protected TransactionService $transactionService;
    protected ProductItemService $productItemService;
    protected NotificationService $notificationService;
    protected WarehouseJournalService $journalService;
    protected ApprovedImportEditService $approvedImportEditService;

    public function __construct(
        TransactionService $transactionService,
        ProductItemService $productItemService,
        NotificationService $notificationService,
        WarehouseJournalService $journalService,
        ApprovedImportEditService $approvedImportEditService
    ) {
        $this->transactionService = $transactionService;
        $this->productItemService = $productItemService;
        $this->notificationService = $notificationService;
        $this->journalService = $journalService;
        $this->approvedImportEditService = $approvedImportEditService;
    }

    /**
     * Display a listing of import transactions.
     * Requirements: 1.4 - Display only import transactions
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Import::class);

        $query = Import::with(['warehouse', 'supplier', 'employee', 'items.product', 'purchaseOrder', 'shippingAllocation.purchaseOrder']);

        // Filter by warehouse
        if ($request->filled('warehouse_id')) {
            $query->byWarehouse((int) $request->warehouse_id);
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }

        if ($request->filled('purchase_order_id')) {
            $query->where('reference_type', 'purchase_order')
                  ->where('reference_id', $request->purchase_order_id);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->date_to);
        }

        // Search by code, PO code or S/N
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  // Số PO nhập tay / import Excel (không liên kết PO trong hệ thống)
                  ->orWhere('po_code', 'like', "%{$search}%")
                  ->orWhereHas('purchaseOrder', function($sq) use ($search) {
                      $sq->where('code', 'like', "%{$search}%");
                  })
                  ->orWhereHas('shippingAllocation.purchaseOrder', function($sq) use ($search) {
                      $sq->where('code', 'like', "%{$search}%");
                  })
                  // S/N trên dòng phiếu (cả phiếu chờ duyệt) và S/N của hàng đã nhập kho
                  ->orWhereHas('items', function($iq) use ($search) {
                      $iq->where('serial_number', 'like', "%{$search}%");
                  })
                  ->orWhereIn('id', \App\Models\ProductItem::where('sku', 'like', "%{$search}%")
                      ->whereNotNull('import_id')
                      ->select('import_id'));
            });
        }

        $imports = $query->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        $warehouses = Warehouse::active()->get();
        $suppliers = \App\Models\Supplier::orderBy('name')->get(['id', 'name', 'code']);
        $employees = \App\Models\User::where('status', 'active')->orderBy('name')->get(['id', 'name', 'employee_code']);

        return view('imports.index', compact('imports', 'warehouses', 'suppliers', 'employees'));
    }

    /**
     * Show the form for creating a new import.
     */
    public function create()
    {
        $this->authorize('create', Import::class);

        $warehouses = Warehouse::active()->get();
        $employees = User::whereNotNull('employee_code')->get();
        $suppliers = \App\Models\Supplier::orderBy('name')->get();
        $purchaseOrders = \App\Models\PurchaseOrder::with('supplier')->orderBy('id', 'desc')->get();
        $code = Import::generateCode();
        
        // Get approved or completed shipping allocations for selection
        $shippingAllocations = \App\Models\ShippingAllocation::with(['purchaseOrder', 'warehouse'])
            ->whereIn('status', ['approved', 'completed'])
            ->orderBy('created_at', 'desc')
            ->get();

        return view('imports.create', compact('warehouses', 'employees', 'suppliers', 'code', 'shippingAllocations', 'purchaseOrders'));
    }

    /**
     * Store a newly created import.
     * Requirements: 1.5, 1.6
     */
    public function store(ImportRequest $request)
    {
        $this->authorize('create', Import::class);

        try {
            $data = $request->validated();

            // Determine main warehouse_id if all items share the same one
            $warehouseIds = collect($data['items'])->pluck('warehouse_id')->filter()->unique();
            $data['warehouse_id'] = $warehouseIds->count() === 1 ? $warehouseIds->first() : null;

            // Handle optional PO link
            if (!empty($data['purchase_order_id'])) {
                $data['reference_type'] = 'purchase_order';
                $data['reference_id'] = (int) $data['purchase_order_id'];
            }

            // Calculate service costs
            $data['shipping_cost'] = $data['shipping_cost'] ?? 0;
            $data['loading_cost'] = $data['loading_cost'] ?? 0;
            $data['inspection_cost'] = $data['inspection_cost'] ?? 0;
            $data['other_cost'] = $data['other_cost'] ?? 0;
            $data['total_service_cost'] = $data['shipping_cost'] + $data['loading_cost'] + $data['inspection_cost'] + $data['other_cost'];

            $import = $this->transactionService->processImport($data);

            // Tạo thông báo cho users có quyền xem/duyệt nhập kho (trừ người tạo)
            $recipientIds = User::where('id', '!=', $import->employee_id)
                ->where('status', 'active')
                ->withPermission(['view_imports', 'approve_imports'])
                ->pluck('id')
                ->toArray();
            if (!empty($recipientIds)) {
                $this->notificationService->notifyImportCreated($import, $recipientIds);
            }

            // Ghi nhật ký kế toán (Lịch sử: Tạo mới)
            try {
                $import->load(['items', 'supplier', 'warehouse']);
                $this->journalService->createForImport($import, 'create');
            } catch (\Exception $journalEx) {
                Log::warning('Không thể tạo bút toán cho phiếu nhập ' . $import->code . ': ' . $journalEx->getMessage());
            }

            return redirect()->route('imports.show', $import)
                ->with('success', 'Tạo phiếu nhập kho thành công.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Lỗi: ' . $e->getMessage());
        }
    }

    /**
     * Display the specified import.
     */
    public function show(Import $import)
    {
        $this->authorize('view', $import);

        if ($import->reference_type === 'purchase_order' && $import->reference_id) {
            $po = \App\Models\PurchaseOrder::find($import->reference_id);
            if ($po) {
                app(\App\Services\PurchaseImportSyncService::class)->syncImportSerialsFromPO($po);
                $import->refresh();
            }
        }

        $import->load(['warehouse', 'employee', 'items.product', 'shippingAllocation.items.product']);

        // Get product items created from this import
        $productItems = ProductItem::where('import_id', $import->id)->get();
        // Thiết bị theo từng dòng (phiếu có nhiều dòng cùng mã hàng không bị gộp S/N), giống màn sửa phiếu
        $lineSkus = $import->status === 'completed' ? $this->approvedImportEditService->lineSkus($import) : [];

        return view('imports.show', compact('import', 'productItems', 'lineSkus'));
    }

    /**
     * Show the form for editing the specified import.
     */
    public function edit(Import $import)
    {
        $this->authorize('update', $import);

        // Phiếu chờ xử lý: ai có quyền sửa đều sửa được. Phiếu đã duyệt: chỉ Quản lý kho / Quản trị viên.
        $editingApproved = $import->status === 'completed' && ApprovedImportEditService::canEdit(auth()->user());
        if ($import->status !== 'pending' && !$editingApproved) {
            return redirect()->route('imports.show', $import)
                ->with('error', 'Chỉ có thể chỉnh sửa phiếu đang chờ xử lý (phiếu đã duyệt chỉ Quản lý kho / Quản trị viên được sửa).');
        }

        if (!$editingApproved && $import->reference_type === 'purchase_order' && $import->reference_id) {
            $po = \App\Models\PurchaseOrder::find($import->reference_id);
            if ($po) {
                app(\App\Services\PurchaseImportSyncService::class)->syncImportSerialsFromPO($po);
                $import->refresh();
            }
        }

        $import->load(['items.product', 'items.warehouse', 'purchaseOrder']);
        $warehouses = Warehouse::active()->get();
        $employees = User::whereNotNull('employee_code')->get();
        $suppliers = \App\Models\Supplier::orderBy('name')->get();
        $purchaseOrders = \App\Models\PurchaseOrder::with('supplier')->orderBy('id', 'desc')->get();

        // Prepare existing items data for JavaScript (include product info for display)
        // Phiếu đã duyệt: số lượng / serial lấy theo thiết bị thực tế đã nhập của từng dòng
        $snapshot = $editingApproved ? $this->approvedImportEditService->lineSnapshot($import) : [];

        $existingItems = $import->items->map(function ($item) use ($snapshot) {
            if (isset($snapshot[$item->id])) {
                $item->quantity = $snapshot[$item->id]['quantity'];
                $item->serial_number = json_encode($snapshot[$item->id]['serials']);
            }
            $serials = [];
            if (!empty($item->serial_number)) {
                $decoded = json_decode($item->serial_number, true);
                if (is_array($decoded)) {
                    $serials = $decoded;
                } elseif (is_string($item->serial_number) && !empty(trim($item->serial_number))) {
                    $serials = [$item->serial_number];
                }
            }

            return [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_code' => $item->product->code ?? '',
                'product_name' => $item->product->name ?? '',
                'warehouse_id' => $item->warehouse_id,
                'quantity' => $item->quantity,
                'serials' => $serials,
                'cost' => $item->cost,
                'comments' => $item->comments ?? '',
                'warranty_months' => $item->warranty_months,
                'expiry_date' => $item->expiry_date ? $item->expiry_date->format('Y-m-d') : null,
            ];
        })->toArray();

        return view('imports.edit', compact('import', 'warehouses', 'employees', 'suppliers', 'existingItems', 'purchaseOrders', 'editingApproved'));
    }

    /**
     * Update the specified import.
     */
    public function update(ImportRequest $request, Import $import)
    {
        $this->authorize('update', $import);

        // Phiếu đã duyệt: Quản lý kho / Quản trị viên sửa, tồn kho điều chỉnh theo phần chênh lệch
        if ($import->status === 'completed' && ApprovedImportEditService::canEdit(auth()->user())) {
            try {
                $before = $import->load('items')->items->map->only(['id', 'product_id', 'warehouse_id', 'quantity', 'serial_number', 'cost'])->all();
                $changes = $this->approvedImportEditService->update($import, $request->validated());
                $import->refresh()->load(['items', 'supplier', 'warehouse']);

                app(\App\Services\ActivityLogService::class)->log('updated', $import, [
                    'approved_edit' => true,
                    'changes' => $changes,
                    'old_items' => $before,
                    'new_items' => $import->items->map->only(['id', 'product_id', 'warehouse_id', 'quantity', 'serial_number', 'cost'])->all(),
                ], "Sửa phiếu nhập đã duyệt {$import->code}" . (empty($changes) ? '' : ': ' . implode('; ', $changes)));

                try {
                    $this->journalService->createForImport($import, 'update');
                } catch (\Exception $journalEx) {
                    Log::warning('Không thể cập nhật bút toán cho phiếu nhập ' . $import->code . ': ' . $journalEx->getMessage());
                }

                return redirect()->route('imports.show', $import)
                    ->with('success', 'Đã cập nhật phiếu nhập đã duyệt.' . (empty($changes) ? '' : ' Tồn kho: ' . implode('; ', $changes)));
            } catch (\Exception $e) {
                return redirect()->back()->withInput()->with('error', 'Lỗi: ' . $e->getMessage());
            }
        }

        // Only allow updating pending imports
        if ($import->status !== 'pending') {
            return redirect()->route('imports.show', $import)
                ->with('error', 'Chỉ có thể chỉnh sửa phiếu đang chờ xử lý.');
        }

        try {
            $data = $request->validated();

            // Determine main warehouse_id if all items share the same one
            $warehouseIds = collect($data['items'])->pluck('warehouse_id')->filter()->unique();
            $mainWarehouseId = $warehouseIds->count() === 1 ? $warehouseIds->first() : null;

            // Handle optional PO link
            $refType = $import->reference_type;
            $refId = $import->reference_id;
            if (array_key_exists('purchase_order_id', $data)) {
                if (!empty($data['purchase_order_id'])) {
                    $refType = 'purchase_order';
                    $refId = (int) $data['purchase_order_id'];
                } else {
                    if ($refType === 'purchase_order') {
                        $refType = null;
                        $refId = null;
                    }
                }
            }

            // Delete old items (ProductItem will only exist if already approved, which shouldn't happen)
            ProductItem::where('import_id', $import->id)->delete();
            $import->items()->delete();

            // Update import
            // Determine total quantity first to calculate service cost per unit
            $totalQty = collect($data['items'])->sum('quantity');
            $import->update([
                'warehouse_id' => $mainWarehouseId,
                'supplier_id' => $data['supplier_id'] ?? null,
                'date' => $data['date'],
                'employee_id' => $data['employee_id'] ?? null,
                'reference_type' => $refType,
                'reference_id' => $refId,
                'shipping_cost' => $data['shipping_cost'] ?? 0,
                'loading_cost' => $data['loading_cost'] ?? 0,
                'inspection_cost' => $data['inspection_cost'] ?? 0,
                'other_cost' => $data['other_cost'] ?? 0,
                'total_service_cost' => ($data['shipping_cost'] ?? 0) + ($data['loading_cost'] ?? 0) + ($data['inspection_cost'] ?? 0) + ($data['other_cost'] ?? 0),
                'note' => $data['note'] ?? null,
                'total_qty' => $totalQty,
            ]);

            $serviceCostPerUnit = $import->getServiceCostPerUnit();

            // Create new items
            foreach ($data['items'] as $itemData) {
                // Get serials...
                $serials = $itemData['serials'] ?? [];
                if (empty($serials) && !empty($itemData['serial_list'])) {
                    $serials = $itemData['serial_list'];
                }
                $serials = \App\Models\ProductItem::normalizeSerials($serials);

                $itemCost = $itemData['cost'] ?? 0;
                $warehousePrice = $itemCost + $serviceCostPerUnit;

                $import->items()->create([
                    'product_id' => $itemData['product_id'],
                    'warehouse_id' => $itemData['warehouse_id'] ?? null,
                    'quantity' => $itemData['quantity'],
                    'serial_number' => !empty($serials) ? json_encode($serials) : null,
                    'comments' => $itemData['comments'] ?? null,
                    'cost' => $itemCost,
                    'warehouse_price' => $warehousePrice,
                    'warranty_months' => $itemData['warranty_months'] ?? null,
                    'expiry_date' => $itemData['expiry_date'] ?? null,
                ]);
            }

            $import->update(['total_qty' => $totalQty]);

            // Ghi nhật ký kế toán (Lịch sử: Cập nhật)
            try {
                $import->refresh()->load(['items', 'supplier', 'warehouse']);
                $this->journalService->createForImport($import, 'update');
            } catch (\Exception $journalEx) {
                Log::warning('Không thể cập nhật bút toán cho phiếu nhập ' . $import->code . ': ' . $journalEx->getMessage());
            }

            return redirect()->route('imports.show', $import)
                ->with('success', 'Cập nhật phiếu nhập kho thành công.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Lỗi: ' . $e->getMessage());
        }
    }

    /**
     * Remove the specified import.
     */
    public function destroy(Import $import)
    {
        if ($import->status === 'completed') {
            return $this->destroyCompleted($import);
        }

        $this->authorize('delete', $import);

        // Only allow deleting pending or rejected imports
        if (!in_array($import->status, ['pending', 'rejected'])) {
            return redirect()->route('imports.index')
                ->with('error', 'Chỉ có thể xóa phiếu đang chờ xử lý hoặc đã bị từ chối.');
        }

        try {
            // Ghi nhật ký trước khi xoá (Lịch sử: Xoá)
            try {
                $this->journalService->createForImport($import, 'delete');
            } catch (\Exception $journalEx) {
                \Log::warning('Không thể tạo bút toán cho phiếu nhập ' . $import->code . ' khi xóa: ' . $journalEx->getMessage());
            }

            ProductItem::where('import_id', $import->id)->delete();
            $import->items()->delete();
            $import->delete();

            return redirect()->route('imports.index')
                ->with('success', 'Xóa phiếu nhập kho thành công.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Lỗi khi xóa: ' . $e->getMessage());
        }
    }

    /**
     * Quản trị viên / Admin xóa phiếu nhập đã duyệt (cùng quyền xóa phiếu xuất đã duyệt):
     * xóa thiết bị đã nhập, trừ tồn kho, tính lại SL đã nhận của PO.
     */
    private function destroyCompleted(Import $import)
    {
        if (!\App\Http\Controllers\ExportController::canDeleteCompletedExport(auth()->user())) {
            abort(403, 'Chỉ Quản trị viên / Admin mới được xóa phiếu nhập đã duyệt.');
        }

        try {
            $import->load('items');
            $attributes = $import->getAttributes();
            $lines = $import->items->map(fn ($item) => $item->only(['product_id', 'warehouse_id', 'quantity', 'cost', 'serial_number', 'comments']))->all();

            $import->load(['supplier', 'warehouse']);
            $result = $this->transactionService->revertCompletedImport($import);

            try {
                $this->journalService->createForImport($import, 'delete');
            } catch (\Exception $journalEx) {
                Log::warning('Không thể tạo bút toán cho phiếu nhập ' . $import->code . ' khi xóa: ' . $journalEx->getMessage());
            }

            app(\App\Services\ActivityLogService::class)->log('deleted', $import, [
                'attributes' => $attributes,
                'items' => $lines,
                'deleted_serials' => $result['serials'],
                'held_serials' => $result['held'],
            ], "Xóa phiếu nhập đã duyệt {$import->code}: xóa " . count($result['serials']) . ' thiết bị, trừ tồn kho'
                . (empty($result['held']) ? '' : '; S/N đang được giữ: ' . implode(', ', $result['held'])));

            return redirect()->route('imports.index')
                ->with('success', "Đã xóa phiếu nhập {$import->code}, trừ tồn kho " . count($result['serials']) . ' thiết bị.'
                    . (empty($result['held']) ? '' : ' Lưu ý: ' . count($result['held']) . ' thiết bị đang có Sales giữ đã bị xóa theo phiếu.'));
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Lỗi khi xóa: ' . $e->getMessage());
        }
    }

    /**
     * Approve a pending import.
     */
    public function approve(Import $import)
    {
        $this->authorize('approve', $import);

        // Cho phép duyệt nếu phiếu đang pending hoặc đã từng completed nhưng có item mới chưa xử lý
        if (!in_array($import->status, ['pending', 'completed'])) {
            return response()->json([
                'success' => false,
                'message' => 'Trạng thái phiếu không hợp lệ để duyệt.'
            ], 400);
        }

        // Tìm các items chưa được xử lý vào kho
        $unprocessedItems = $import->items()->whereNull('processed_at')->get();

        if ($unprocessedItems->isEmpty()) {
            // Nếu tất cả items đã được xử lý nhưng status vẫn pending → tự sửa thành completed
            if ($import->status === 'pending') {
                $import->update(['status' => 'completed']);
            }

            return response()->json([
                'success' => true,
                'message' => 'Phiếu nhập kho này đã được duyệt hoàn tất trước đó. Tất cả sản phẩm đã được nhập vào kho.'
            ]);
        }

        DB::beginTransaction();
        try {
            // Chỉ truyền các item chưa xử lý vào service xử lý kho
            $this->transactionService->processImport([
                'code' => $import->code,
                'warehouse_id' => $import->warehouse_id,
                'date' => $import->date->format('Y-m-d'),
                'employee_id' => $import->employee_id,
                'note' => $import->note,
                'items' => $unprocessedItems->map(fn($item) => [
                    'product_id' => $item->product_id,
                    'warehouse_id' => $item->warehouse_id ?? $import->warehouse_id,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'cost' => $item->cost,
                    'warranty_months' => $item->warranty_months,
                    'expiry_date' => $item->expiry_date ? $item->expiry_date->format('Y-m-d') : null,
                    'id' => $item->id, // Truyền ID để service biết cập nhật processed_at
                ])->toArray(),
            ], $import);

            // Đánh dấu các item đã xử lý xong
            foreach ($unprocessedItems as $item) {
                $item->update(['processed_at' => now()]);
            }

            // Sync approved quantities back to PO items
            if ($import->reference_type === 'purchase_order' && $import->reference_id) {
                $po = \App\Models\PurchaseOrder::find($import->reference_id);
                if ($po) {
                    $po->load('items');
                    foreach ($unprocessedItems as $item) {
                        $poItem = null;
                        if ($item->comments && preg_match('/\[POItem:(\d+)\]/', $item->comments, $matches)) {
                            $poItemId = (int)$matches[1];
                            $poItem = $po->items->firstWhere('id', $poItemId);
                        }
                        
                        if (!$poItem) {
                            $poItem = $po->items->firstWhere('product_id', $item->product_id);
                        }
                        
                        if ($poItem) {
                            $poItemTag = "[POItem:{$poItem->id}]";
                            
                            $totalApprovedQty = \App\Models\ImportItem::whereHas('import', function($q) {
                                    $q->where('status', 'completed');
                                })
                                ->where(function($q) use ($poItemTag, $poItem) {
                                    $q->where('comments', 'like', "%{$poItemTag}%")
                                      ->orWhere(function($sq) use ($poItem) {
                                          $sq->where('product_id', $poItem->product_id)
                                             ->where('comments', 'not like', '%[POItem:%');
                                      });
                                })
                                ->sum('quantity');
                                
                            $totalApprovedQty += $item->quantity;
                            
                            $poItem->received_quantity = min($poItem->quantity, $totalApprovedQty);
                            if ($poItem->received_quantity >= $poItem->quantity) {
                                $poItem->status = 'received';
                            } else {
                                $poItem->status = 'shipping';
                            }
                            $poItem->save();
                        }
                    }
                    
                    // After updating PO items, recheck and auto-update PO status
                    $po->load('items');
                    $allReceived = $po->items->every(fn($i) => $i->status === 'received' || $i->status === 'cancelled');
                    if ($allReceived) {
                        $po->update([
                            'status' => 'received',
                            'actual_delivery' => now(),
                        ]);
                    } elseif ($po->items->contains(fn($i) => $i->received_quantity > 0)) {
                        $po->update(['status' => 'partial_received']);
                    }
                }
            }

            // Cập nhật trạng thái phiếu nhập kho thành hoàn thành (Đã duyệt)
            $import->update([
                'status' => 'completed'
            ]);

            app(\App\Services\ActivityLogService::class)->log(
                'approved',
                $import,
                ['status' => 'completed'],
                "đã duyệt phiếu nhập kho {$import->code}"
            );

            // Tạo bút toán kế toán tự động (Lịch sử: Duyệt)
            try {
                $import->load(['items', 'supplier', 'warehouse']);
                $this->journalService->createForImport($import, 'approve');
            } catch (\Exception $journalEx) {
                Log::warning('Không thể tạo bút toán cho phiếu nhập ' . $import->code . ' khi duyệt: ' . $journalEx->getMessage());
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Duyệt phiếu nhập kho thành công. Tất cả sản phẩm trong phiếu đã được nhập vào kho.'
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();
            $message = 'Lỗi cơ sở dữ liệu khi duyệt: ' . $e->getMessage();
            if ($e->errorInfo[1] == 1062) {
                $message = "Một hoặc nhiều Serial đã tồn tại trong hệ thống. Vui lòng kiểm tra lại.";
            }
            return response()->json(['success' => false, 'message' => $message], 400);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Lỗi khi duyệt: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject a pending import.
     */
    /**
     * Quản trị viên sửa Số PO của phiếu nhập (kể cả đã duyệt) để tồn kho gom đúng theo PO.
     * Chỉ đổi Số PO hiển thị/gom tồn kho; không đổi liên kết PO gốc, số lượng nhận hay bút toán.
     */
    public function updatePoCode(Request $request, Import $import)
    {
        if (!auth()->user()?->hasAnyRole(['super_admin', 'admin'])) {
            abort(403, 'Chỉ quản trị viên được sửa Số PO của phiếu nhập.');
        }

        $validated = $request->validate([
            'po_code' => 'nullable|string|max:100',
        ], [], ['po_code' => 'Số PO']);

        $newCode = trim((string) ($validated['po_code'] ?? ''));
        $linkedPoCode = $import->reference_type === 'purchase_order' ? $import->purchaseOrder?->code : null;
        // Trùng với PO liên kết thì không cần lưu riêng
        if ($newCode !== '' && $linkedPoCode && strcasecmp($newCode, $linkedPoCode) === 0) {
            $newCode = '';
        }

        $oldDisplay = $import->po_code ?: ($linkedPoCode ?: '-');
        $import->update(['po_code' => $newCode !== '' ? $newCode : null]);
        $newDisplay = $newCode ?: ($linkedPoCode ?: '-');

        return back()->with('success', "Đã cập nhật Số PO của phiếu {$import->code}: {$oldDisplay} → {$newDisplay}. Tồn kho sẽ gom theo Số PO mới.");
    }

    public function reject(Request $request, Import $import)
    {
        $this->authorize('approve', $import);

        // Only allow rejecting pending imports
        if ($import->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Chỉ có thể từ chối phiếu đang chờ xử lý.'
            ], 400);
        }

        $request->validate([
            'reason' => 'required|string|min:5',
        ]);

        try {
            $import->update([
                'status' => 'rejected',
                'note' => ($import->note ? $import->note . "\n\n" : '') . "Lý do từ chối: " . $request->reason,
            ]);

            app(\App\Services\ActivityLogService::class)->log(
                'rejected',
                $import,
                ['reason' => $request->reason],
                "đã từ chối phiếu nhập kho {$import->code} – Lý do: {$request->reason}"
            );

            // Ghi nhật ký kế toán (Lịch sử: Từ chối)
            try {
                $this->journalService->createForImport($import, 'reject');
            } catch (\Exception $journalEx) {}

            // Tạo thông báo cho người tạo phiếu
            if ($import->employee_id) {
                $this->notificationService->notifyDocumentRejected($import, 'import', $import->employee_id, $request->reason);
            }

            return response()->json([
                'success' => true,
                'message' => 'Phiếu nhập đã bị từ chối'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Lỗi khi từ chối: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Export imports to Excel
     */
    public function export(Request $request)
    {
        $this->authorize('viewAny', Import::class);

        $filters = $request->only(['warehouse_id', 'status', 'date_from', 'date_to']);
        return \Excel::download(new \App\Exports\ImportsExport($filters), 'phieu-nhap-kho-' . date('Y-m-d') . '.xlsx');
    }

    /**
     * Print import voucher
     */
    public function print(Import $import)
    {
        $this->authorize('view', $import);
        $import->load(['warehouse', 'employee', 'items.product', 'purchaseOrder', 'shippingAllocation.purchaseOrder']);
        return view('reports.vouchers.phieu-nhap-kho', compact('import'));
    }

    /**
     * Export to Misa Excel
     */
    public function exportMisa(Request $request)
    {
        $this->authorize('viewAny', Import::class);
        $filters = $request->only(['date_from', 'date_to', 'warehouse_id']);
        
        $query = \App\Models\ImportItem::with(['import.warehouse', 'product'])
            ->whereHas('import', function($q) use ($filters) {
                $q->where('status', 'completed');
                if (!empty($filters['date_from'])) $q->whereDate('date', '>=', $filters['date_from']);
                if (!empty($filters['date_to'])) $q->whereDate('date', '<=', $filters['date_to']);
                if (!empty($filters['warehouse_id'])) $q->where('warehouse_id', $filters['warehouse_id']);
            });

        $items = $query->get();
        
        // Debug: Check if we have data
        if ($items->isEmpty()) {
            return back()->with('error', 'Không có dữ liệu phiếu nhập đã hoàn thành trong khoảng thời gian này.');
        }

        return \Excel::download(new \App\Exports\MisaInventoryExport($items, 'import'), 'phieu-nhap-kho-' . date('Ymd') . '.xlsx');
    }
    public function exportMisaSingle(Import $import)
    {
        $this->authorize('view', $import);
        
        $items = \App\Models\ImportItem::with(['import.warehouse', 'product', 'import.supplier'])
            ->where('import_id', $import->id)
            ->get();

        return \Excel::download(new \App\Exports\MisaInventoryExport($items, 'import'), 'phieu-nhap-kho-' . $import->code . '.xlsx');
    }
}
