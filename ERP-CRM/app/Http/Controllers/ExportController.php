<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExportRequest;
use App\Models\Export;
use App\Models\ExportItem;
use App\Models\Product;
use App\Models\ProductItem;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\TransactionService;
use App\Services\ProductItemService;
use App\Services\InventoryService;
use App\Services\NotificationService;
use App\Services\WarehouseJournalService;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * ExportController - Handles all export (xuất kho) operations
 * Requirements: 2.1, 2.4
 */
class ExportController extends Controller
{
    protected TransactionService $transactionService;
    protected ProductItemService $productItemService;
    protected InventoryService $inventoryService;
    protected NotificationService $notificationService;
    protected WarehouseJournalService $journalService;

    public function __construct(
        TransactionService $transactionService,
        ProductItemService $productItemService,
        InventoryService $inventoryService,
        NotificationService $notificationService,
        WarehouseJournalService $journalService
    ) {
        $this->transactionService = $transactionService;
        $this->productItemService = $productItemService;
        $this->inventoryService = $inventoryService;
        $this->notificationService = $notificationService;
        $this->journalService = $journalService;
    }

    /**
     * The first approval stage must respect the configurable permission
     * matrix. Role checks are retained for the standard operational roles,
     * while a user granted approve_exports directly can also act here.
     */
    private function canAdminApproveExport(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin', 'purchase_manager'])
            || $user->can('approve_exports');
    }

    /**
     * Display a listing of export transactions.
     * Requirements: 2.4 - Display only export transactions
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Export::class);

        $query = Export::with([
            'warehouse',
            'employee',
            'items.product',
            'project',
            'customer',
            'sale.user',
            'sale.items.product',
            'sale.invoiceRequests',
            'sale.contact',
            'sale.orderRequests.items.purchaseOrderItems.purchaseOrder.supplier',
            'sale.orderRequests.items.purchaseOrderItems.purchaseOrder.items.product',
            'invoiceRequest',
            'contact',
        ])->forUser(auth()->user());

        // Filter by warehouse
        if ($request->filled('warehouse_id')) {
            $query->byWarehouse((int) $request->warehouse_id);
        }

        // Filter by project
        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }

        // Filter by customer
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Tình trạng hóa đơn: đã xuất HĐ / đã yêu cầu xuất HĐ / chưa yêu cầu (theo yêu cầu gắn phiếu, không có thì theo đơn bán)
        if ($request->filled('invoice_status')) {
            $invoiced = fn ($q) => $q->where(fn ($w) => $w->where('is_invoiced', true)->orWhere('status', 'official_issued'));
            $anyRequest = function ($q) use ($invoiced, $request) {
                $q->whereHas('invoiceRequest', fn ($r) => $request->invoice_status === 'invoiced' ? $invoiced($r) : $r)
                  ->orWhere(fn ($w) => $w->whereDoesntHave('invoiceRequest')->where('reference_type', 'sale')
                      ->whereHas('sale.invoiceRequests', fn ($r) => $request->invoice_status === 'invoiced' ? $invoiced($r) : $r));
            };
            match ($request->invoice_status) {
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
        if ($request->filled('brand')) {
            $query->whereHas('items.product', fn ($p) => $p->where('brand', $request->brand));
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->date_to);
        }

        // Multi-criteria Search (Code, Sale Order SO, PO Number from linked Purchase Orders, Customer, Invoice Request ID)
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('note', 'like', "%{$search}%")
                  ->orWhereHas('customer', function($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                  })
                  ->orWhereHas('sale', function($sq) use ($search) {
                      $sq->where('code', 'like', "%{$search}%")
                        ->orWhereHas('invoiceRequests', function($iq) use ($search) {
                            $iq->where('id', 'like', "%{$search}%");
                        })
                        ->orWhereHas('orderRequests.items.purchaseOrderItems.purchaseOrder', function($poq) use ($search) {
                            $poq->where('code', 'like', "%{$search}%");
                        });
                  });
            });
        }

        $exports = $query->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        $warehouses = Warehouse::active()->get();
        $projects = \App\Models\Project::whereIn('status', ['planning', 'in_progress', 'completed'])->orderBy('name')->get();
        $customers = \App\Models\Customer::orderBy('name')->get();

        $brands = \App\Models\Product::whereNotNull('brand')->where('brand', '!=', '')
            ->distinct()->orderBy('brand')->pluck('brand');

        return view('exports.index', compact('exports', 'warehouses', 'projects', 'customers', 'brands'));
    }

    /**
     * Show the form for creating a new export.
     */
    public function create()
    {
        $this->authorize('create', Export::class);

        $warehouses = Warehouse::active()->get();
        $employees = User::whereNotNull('employee_code')->get();
        $projects = \App\Models\Project::whereIn('status', ['planning', 'in_progress'])->orderBy('name')->get();
        $customers = \App\Models\Customer::orderBy('name')->get();
        $code = Export::generateCode();

        return view('exports.create', compact('warehouses', 'employees', 'projects', 'customers', 'code'));
    }

    /**
     * Store a newly created export.
     * Requirements: 2.6, 2.7
     */
    public function store(ExportRequest $request)
    {
        $this->authorize('create', Export::class);

        try {
            $data = $request->validated();

            $export = $this->transactionService->processExport($data);

            // Tạo thông báo cho users có quyền xem/duyệt xuất kho (trừ người tạo)
            $recipientIds = User::where('id', '!=', $export->employee_id)
                ->where('status', 'active')
                ->withPermission(['view_exports', 'approve_exports'])
                ->pluck('id')
                ->toArray();
            if (!empty($recipientIds)) {
                $this->notificationService->notifyExportCreated($export, $recipientIds);
            }

            // Ghi nhật ký kế toán (Lịch sử: Tạo mới)
            try {
                $export->load(['items', 'warehouse', 'project', 'customer']);
                $this->journalService->createForExport($export, 'create');
            } catch (\Exception $journalEx) {
                Log::warning('Không thể tạo bút toán cho phiếu xuất ' . $export->code . ': ' . $journalEx->getMessage());
            }

            return redirect()->route('exports.show', $export)
                ->with('success', 'Tạo phiếu xuất kho thành công.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Lỗi: ' . $e->getMessage());
        }
    }

    /**
     * Display the specified export.
     */
    /**
     * SO rút gọn cho Kho: thông tin đơn, người nhận / giao hàng, sản phẩm và số lượng, không có giá, P&L, công nợ.
     */
    public function saleSummary(\App\Models\Sale $sale)
    {
        $this->authorize('viewWarehouseSummary', $sale);

        $sale->load(['user', 'project', 'items.product', 'invoiceRequests', 'contact']);
        $exports = Export::with(['warehouse', 'items.product', 'invoiceRequest', 'contact'])
            ->where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->latest('id')
            ->get()
            ->filter(fn ($export) => auth()->user()->can('view', $export))
            ->each(fn ($export) => $export->setRelation('sale', $sale))
            ->values();

        return view('exports.sale-summary', compact('sale', 'exports'));
    }

    public function show(Export $export)
    {
        $this->authorize('view', $export);

        if ($export->reference_type === 'sale' && $export->reference_id && !in_array($export->status, ['completed', 'cancelled'])) {
            $sale = \App\Models\Sale::find($export->reference_id);
            if ($sale) {
                app(\App\Services\SaleExportSyncService::class)->syncExportSerialsFromSale($sale);
                $export->refresh();
            }
        }

        $export->load(['warehouse', 'employee', 'items.product', 'project', 'customer']);

        // Get exported product items (serials) grouped by product_id
        $exportedItems = ProductItem::where('export_id', $export->id)
            ->get()
            ->groupBy('product_id');

        $linkedSale = null;
        if ($export->reference_type === 'sale') {
            $linkedSale = \App\Models\Sale::with('invoiceRequests')->find($export->reference_id);
        }
        $export->load('invoiceRequest');
        $export->setRelation('sale', $linkedSale);

        // File license của các dòng PO thuộc đơn: kho in / gửi kèm khi giao hàng
        $licenseFiles = $linkedSale ? $linkedSale->licenseFiles() : [];

        return view('exports.show', compact('export', 'exportedItems', 'linkedSale', 'licenseFiles'));
    }

    /**
     * Show the form for editing the specified export.
     */
    public function edit(Export $export)
    {
        $this->authorize('update', $export);

        if ($export->status !== 'pending') {
            return redirect()->route('exports.show', $export)
                ->with('error', 'Chỉ có thể chỉnh sửa phiếu đang chờ xử lý.');
        }

        if ($export->reference_type === 'sale' && $export->reference_id) {
            $sale = \App\Models\Sale::find($export->reference_id);
            if ($sale) {
                app(\App\Services\SaleExportSyncService::class)->syncExportSerialsFromSale($sale);
                $export->refresh();
            }
        }

        $export->load(['items.product']);
        $warehouses = Warehouse::active()->get();
        $employees = User::whereNotNull('employee_code')->get();
        $projects = \App\Models\Project::whereIn('status', ['planning', 'in_progress'])->orderBy('name')->get();
        $customers = \App\Models\Customer::orderBy('name')->get();

        $existingItems = $export->items->map(function ($item) use ($export) {
            $productItemIds = [];
            if (!empty($item->serial_number)) {
                $decoded = json_decode($item->serial_number, true);
                if (is_array($decoded)) {
                    $productItemIds = $decoded;
                }
            }

            // Chỉ điền S/N thật vào ô S/N: hàng không serial (NOSERIAL_/NOSKU_) do đồng bộ từ đơn bán tự gán
            // không có trong danh sách chọn nên form báo "không tồn tại"; khi xuất phần còn lại tự trừ hàng không serial.
            $serials = [];
            if (!empty($productItemIds)) {
                $serials = ProductItem::whereIn('id', $productItemIds)->hasSerial()->pluck('sku')->toArray();
            }

            return [
                'product_id' => $item->product_id,
                'product_code' => $item->product->code ?? '',
                'product_name' => $item->product->name ?? '',
                'warehouse_id' => $item->warehouse_id ?: ($productItemIds ? ProductItem::whereIn('id', $productItemIds)->value('warehouse_id') : $export->warehouse_id),
                'quantity' => $item->quantity,
                'requested_quantity' => $item->requested_quantity,
                'unit_price' => $item->unit_price,
                'total' => $item->total,
                'comments' => $item->comments ?? '',
                'product_item_ids' => $productItemIds,
                'serials' => $serials,
            ];
        })->toArray();

        return view('exports.edit', compact('export', 'warehouses', 'employees', 'projects', 'customers', 'existingItems'));
    }

    /**
     * Update the specified export.
     */
    public function update(ExportRequest $request, Export $export)
    {
        $this->authorize('update', $export);

        if ($export->status !== 'pending') {
            return redirect()->route('exports.show', $export)
                ->with('error', 'Chỉ có thể chỉnh sửa phiếu đang chờ xử lý.');
        }

        try {
            $data = $request->validated();

            // Lưu S/N trước khi sửa để ghi lịch sử (dòng phiếu bị xóa / tạo lại nên không có log thay đổi)
            $serialSkusByProduct = function ($items) {
                return collect($items)->groupBy('product_id')->map(function ($lines) {
                    $ids = $lines->flatMap(fn ($line) => array_map('intval', json_decode((string) $line->serial_number, true) ?: []))->all();
                    return ProductItem::whereIn('id', $ids)->orderBy('sku')->pluck('sku')->all();
                })->all();
            };
            $oldSerials = $serialSkusByProduct($export->items);

            $export->items()->delete();

            // Get warehouse_id from first item
            $warehouseId = $data['items'][0]['warehouse_id'] ?? $export->warehouse_id;

            $export->update([
                'warehouse_id' => $warehouseId,
                'date' => $data['date'],
                'employee_id' => $data['employee_id'] ?? null,
                'project_id' => $data['project_id'] ?? null,
                'customer_id' => $data['customer_id'] ?? null,
                'note' => $data['note'] ?? null,
            ]);

            $totalQty = 0;
            foreach ($data['items'] as $itemData) {
                // Store selected product_item_ids as JSON (unique values only)
                $productItemIds = $itemData['product_item_ids'] ?? [];
                $productItemIds = array_filter($productItemIds, fn($id) => !empty($id));
                $productItemIds = array_unique($productItemIds);

                $export->items()->create([
                    'product_id' => $itemData['product_id'],
                    'warehouse_id' => $itemData['warehouse_id'],
                    'quantity' => $itemData['quantity'],
                    'requested_quantity' => $itemData['requested_quantity'] ?? null,
                    'serial_number' => !empty($productItemIds) ? json_encode(array_values($productItemIds)) : null,
                    'comments' => $itemData['comments'] ?? null,
                    'is_liquidation' => isset($itemData['is_liquidation']) ? (bool) $itemData['is_liquidation'] : false,
                    'unit_price' => $itemData['unit_price'] ?? 0,
                    'total' => $itemData['total'] ?? (($itemData['unit_price'] ?? 0) * $itemData['quantity']),
                ]);
                $totalQty += $itemData['quantity'];
            }

            $export->update(['total_qty' => $totalQty]);
            $export->syncWarehouseFromItems();

            $newSerials = $serialSkusByProduct($export->items()->get());
            $serialChanges = [];
            foreach (array_unique(array_merge(array_keys($oldSerials), array_keys($newSerials))) as $productId) {
                $before = $oldSerials[$productId] ?? [];
                $after = $newSerials[$productId] ?? [];
                if ($before !== $after) {
                    $serialChanges[] = [
                        'product_code' => \App\Models\Product::whereKey($productId)->value('code'),
                        'removed' => array_values(array_diff($before, $after)),
                        'added' => array_values(array_diff($after, $before)),
                        'old' => $before,
                        'new' => $after,
                    ];
                }
            }
            if (!empty($serialChanges)) {
                app(\App\Services\ActivityLogService::class)->log('updated', $export, ['serial_changes' => $serialChanges],
                    "Cập nhật S/N phiếu xuất {$export->code}: " . collect($serialChanges)->map(fn ($c) => $c['product_code']
                        . (empty($c['removed']) ? '' : ' bỏ ' . implode(', ', $c['removed']))
                        . (empty($c['added']) ? '' : ' thêm ' . implode(', ', $c['added'])))->implode('; '));
            }

            // Ghi nhật ký kế toán (Lịch sử: Cập nhật)
            try {
                $export->refresh()->load(['items', 'warehouse', 'project', 'customer']);
                $this->journalService->createForExport($export, 'update');
            } catch (\Exception $journalEx) {
                Log::warning('Không thể cập nhật bút toán cho phiếu xuất ' . $export->code . ': ' . $journalEx->getMessage());
            }

            if ($request->input('action') === 'save_and_approve' && $export->status === 'pending' && auth()->user()->can('approve', $export)) {
                $approveResponse = $this->approve($export->fresh());
                $payload = $approveResponse instanceof \Illuminate\Http\JsonResponse ? $approveResponse->getData(true) : null;
                if (!empty($payload['success'])) {
                    return redirect()->route('exports.show', $export)
                        ->with('success', 'Đã cập nhật S/N và xuất kho thành công.');
                }
                return redirect()->route('exports.edit', $export)
                    ->with('error', $payload['message'] ?? 'Đã lưu phiếu nhưng không thể xuất kho.');
            }

            return redirect()->route('exports.show', $export)
                ->with('success', 'Cập nhật phiếu xuất kho thành công.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Lỗi: ' . $e->getMessage());
        }
    }

    /**
     * Remove the specified export.
     */
    public function destroy(Export $export)
    {
        if ($export->status === 'completed') {
            return $this->destroyCompleted($export);
        }

        $this->authorize('delete', $export);

        // Only allow deleting pending or rejected exports
        if (!in_array($export->status, ['pending', 'rejected'])) {
            return redirect()->route('exports.index')
                ->with('error', 'Chỉ có thể xóa phiếu đang chờ xử lý hoặc đã bị từ chối.');
        }

        try {
            $export->items()->delete();
            $export->delete();

            // Ghi nhật ký kế toán (Lịch sử: Xóa)
            try {
                $this->journalService->createForExport($export, 'delete');
            } catch (\Exception $journalEx) {
                Log::warning('Không thể tạo bút toán cho phiếu xuất ' . $export->code . ': ' . $journalEx->getMessage());
            }

            return redirect()->route('exports.index')
                ->with('success', 'Xóa phiếu xuất kho thành công.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Lỗi khi xóa: ' . $e->getMessage());
        }
    }

    /**
     * Quản trị viên / Admin được xóa phiếu đã duyệt: hoàn tồn kho và trả S/N về kho.
     */
    public static function canDeleteCompletedExport(?User $user): bool
    {
        return $user && $user->hasAnyRole(['super_admin', 'admin']);
    }

    private function destroyCompleted(Export $export)
    {
        if (!self::canDeleteCompletedExport(auth()->user())) {
            abort(403, 'Chỉ Quản trị viên / Admin mới được xóa phiếu xuất đã duyệt.');
        }

        try {
            $export->load('items');
            $snapshot = $export->items->map(fn ($item) => $item->only(['product_id', 'warehouse_id', 'quantity', 'serial_number']))->all();
            $restoredSkus = $this->transactionService->revertCompletedExport($export);

            app(\App\Services\ActivityLogService::class)->log('deleted', $export, [
                'attributes' => $export->getAttributes(),
                'items' => $snapshot,
                'restored_serials' => $restoredSkus,
            ], "Xóa phiếu xuất đã duyệt {$export->code}: hoàn tồn kho, trả về kho " . count($restoredSkus) . ' S/N'
                . (empty($restoredSkus) ? '' : ' (' . implode(', ', $restoredSkus) . ')'));

            try {
                $this->journalService->createForExport($export, 'delete');
            } catch (\Exception $journalEx) {
                Log::warning('Không thể tạo bút toán cho phiếu xuất ' . $export->code . ': ' . $journalEx->getMessage());
            }

            return redirect()->route('exports.index')
                ->with('success', "Đã xóa phiếu xuất {$export->code}, hoàn tồn kho và trả " . count($restoredSkus) . ' S/N về kho.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Lỗi khi xóa: ' . $e->getMessage());
        }
    }

    /**
     * Approve a pending export.
     * Requirements: 2.7 - Validate stock before approving
     */
    public function approve(Export $export)
    {
        $this->authorize('approve', $export);

        if (!in_array($export->status, ['pending_invoice', 'pending'])) {
            return response()->json([
                'success' => false,
                'message' => 'Chỉ có thể duyệt và giao hàng cho phiếu đã được Admin phê duyệt.'
            ], 400);
        }

        // Kiểm tra Kế toán đã xuất hóa đơn chính thức chưa
        $invoiceRequestExists = \App\Models\InvoiceRequest::where('export_id', $export->id)->exists();
        if ($invoiceRequestExists) {
            $hasOfficialInvoice = \App\Models\InvoiceRequest::where('export_id', $export->id)
                ->where('status', 'official_issued')
                ->exists();
            if (!$hasOfficialInvoice) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kho không thể xuất hàng: Kế toán chưa xuất hóa đơn chính thức cho phiếu xuất này.'
                ], 400);
            }
        } else {
            if ($export->reference_type === 'sale') {
                $hasOfficialInvoice = \App\Models\InvoiceRequest::where('sale_id', $export->reference_id)
                    ->where('status', 'official_issued')
                    ->exists();
                if (!$hasOfficialInvoice) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Kho không thể xuất hàng: Kế toán chưa xuất hóa đơn chính thức cho đơn hàng này.'
                    ], 400);
                }
            }
        }

        if ($export->reference_type === 'sale') {
            $sale = \App\Models\Sale::find($export->reference_id);
            if ($sale) {
                $ruleEngine = resolve(\App\Services\PaymentRuleEngine::class);
                $check = $ruleEngine->canExportWarehouse($sale);
                if (!$check['allowed']) {
                    $pendingList = implode(', ', $check['blocked_milestones']);
                    return response()->json([
                        'success' => false,
                        'message' => "Đơn hàng {$sale->code} chưa đủ điều kiện xuất kho do chưa thanh toán/Finance chưa xác nhận đợt: {$pendingList}"
                    ], 400);
                }
            }
        }

        try {
            // Tự gán hàng / kho xuất cho dòng chưa có S/N trước khi kiểm tra tồn (như khi mở trang chi tiết phiếu).
            // Duyệt thẳng từ danh sách mà chưa gán thì dòng rơi về kho đầu phiếu (VD license bị kiểm tra ở Kho dự án).
            if ($export->reference_type === 'sale' && $export->reference_id) {
                $saleForSync = \App\Models\Sale::find($export->reference_id);
                if ($saleForSync) {
                    app(\App\Services\SaleExportSyncService::class)->syncExportSerialsFromSale($saleForSync);
                    $export->refresh();
                    $export->unsetRelation('items');
                }
            }

            $this->transactionService->processExport([
                'code' => $export->code,
                'warehouse_id' => $export->warehouse_id,
                'date' => $export->date->format('Y-m-d'),
                'employee_id' => $export->employee_id,
                'note' => $export->note,
                'items' => $export->items->map(fn($item) => [
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                ])->toArray(),
            ], $export);

            // Tự động chuyển trạng thái đơn hàng bán sang 'shipping' (Giao hàng) hoặc 'completed' (Hoàn thành) khi đã duyệt xuất kho
            if ($export->reference_type === 'sale' && $export->reference_id) {
                $sale = \App\Models\Sale::find($export->reference_id);
                if ($sale) {
                    // Đợt thanh toán "sau giao hàng" bắt đầu tính hạn từ ngày xuất kho
                    $sale->updateMilestoneDueDates();
                    $sale->checkAndAutoRecordCompletion();
                    if ($sale->status === 'approved') {
                        $sale->update(['status' => 'shipping']);
                    }
                }
            }



            // Tạo bút toán kế toán tự động
            try {
                $export->load(['items', 'warehouse', 'project', 'customer']);
                $this->journalService->createForExport($export, 'approve');
            } catch (\Exception $journalEx) {
                Log::warning('Không thể tạo bút toán cho phiếu xuất ' . $export->code . ': ' . $journalEx->getMessage());
            }

            app(\App\Services\ActivityLogService::class)->log(
                'approved',
                $export,
                ['status' => 'completed'],
                "đã duyệt xuất kho phiếu {$export->code}"
            );

            // Tạo thông báo cho người tạo phiếu
            if ($export->employee_id) {
                $this->notificationService->notifyDocumentApproved($export, 'export', $export->employee_id);
            }

            return response()->json([
                'success' => true,
                'message' => 'Phiếu xuất đã được duyệt'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Lỗi khi duyệt: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject a pending export.
     */
    public function reject(Request $request, Export $export)
    {
        $this->authorize('approve', $export);

        if ($export->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Chỉ có thể từ chối phiếu đang chờ xử lý.'
            ], 400);
        }

        $request->validate([
            'reason' => 'required|string|min:5',
        ]);

        try {
            $export->update([
                'status' => 'rejected',
                'note' => ($export->note ? $export->note . "\n\n" : '') . "Lý do từ chối: " . $request->reason,
            ]);

            app(\App\Services\ActivityLogService::class)->log(
                'rejected',
                $export,
                ['reason' => $request->reason],
                "đã từ chối phiếu xuất kho {$export->code} – Lý do: {$request->reason}"
            );

            // Ghi nhật ký (Lịch sử: Từ chối)
            try {
                $this->journalService->createForExport($export, 'reject');
            } catch (\Exception $journalEx) {}

            // Tạo thông báo cho người tạo phiếu
            if ($export->employee_id) {
                $this->notificationService->notifyDocumentRejected($export, 'export', $export->employee_id, $request->reason);
            }

            return response()->json([
                'success' => true,
                'message' => 'Phiếu xuất đã bị từ chối'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Lỗi khi từ chối: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get available product items (SKUs) for export.
     * Requirements: 2.5
     * Returns: items with serial (not NOSKU) and count of items without serial (NOSKU)
     */
    public function getAvailableItems(Request $request)
    {
        $this->authorize('create', Export::class);

        $request->validate([
            'product_id' => 'required|exists:products,id',
            'warehouse_id' => 'required|exists:warehouses,id',
        ]);

        // Get items with real serial (not NOSKU/NOSERIAL)
        // Kèm import để trả về Số PO nguồn (purchase_order_code): kho quét S/N là thấy ngay thuộc PO nào
        $itemsWithSerial = ProductItem::with('import.purchaseOrder')
            ->where('product_id', $request->product_id)
            ->where('warehouse_id', $request->warehouse_id)
            ->where('status', ProductItem::STATUS_IN_STOCK)
            ->hasSerial()
            ->select('id', 'sku', 'cost_usd', 'price_tiers', 'import_id', 'po_code', 'product_id')
            ->get()
            ->map(fn ($item) => [
                'id' => $item->id,
                'sku' => $item->sku,
                'cost_usd' => $item->cost_usd,
                'price_tiers' => $item->price_tiers,
                'po_code' => $item->purchase_order_code,
            ])
            ->values();

        // Count items without serial (NOSKU/NOSERIAL)
        $noSkuCount = ProductItem::where('product_id', $request->product_id)
            ->where('warehouse_id', $request->warehouse_id)
            ->where('status', ProductItem::STATUS_IN_STOCK)
            ->noSerial()
            ->sum('quantity');

        // Get avg_cost from inventory
        $inventory = \App\Models\Inventory::where('product_id', $request->product_id)
            ->where('warehouse_id', $request->warehouse_id)
            ->first();

        return response()->json([
            'items' => $itemsWithSerial,
            'noSkuCount' => $noSkuCount,
            'avg_cost' => $inventory ? $inventory->avg_cost : 0,
        ]);
    }

    /**
     * Export exports to Excel
     */
    public function exportToExcel(Request $request)
    {
        $this->authorize('viewAny', Export::class);

        $filters = $request->only(['warehouse_id', 'status', 'date_from', 'date_to']);
        return \Excel::download(new \App\Exports\ExportsExport($filters), 'phieu-xuat-kho-' . date('Y-m-d') . '.xlsx');
    }

    /**
     * Print export voucher
     */
    public function print(Export $export)
    {
        $this->authorize('view', $export);
        $export->load(['warehouse', 'employee', 'items.product', 'project', 'customer']);
        return view('reports.vouchers.phieu-xuat-kho', compact('export'));
    }

    /**
     * Biên bản giao hàng hóa và chứng từ (mẫu Tech Horizon)
     */
    public function deliveryNote(Export $export)
    {
        $this->authorize('view', $export);
        $export->load(['items.product', 'customer', 'invoiceRequest', 'contact']);

        $sale = $export->reference_type === 'sale'
            ? \App\Models\Sale::with(['customer', 'contact', 'invoiceRequests', 'items'])->find($export->reference_id)
            : null;
        $delivery = $export->deliveryInfo($sale);
        $invoiceRequest = $export->invoiceRequest
            ?? ($delivery['invoice_request_id'] ? \App\Models\InvoiceRequest::find($delivery['invoice_request_id']) : null)
            ?? $sale?->invoiceRequests->sortByDesc('id')->first();
        $customer = $sale?->customer ?? $export->customer;

        $isPlaceholder = fn ($sku) => str_starts_with((string) $sku, 'NOSKU') || str_starts_with((string) $sku, 'NOSERIAL');
        $exportedSerials = ProductItem::where('export_id', $export->id)->get()->groupBy('product_id');

        // Mô tả hàng = nội dung xuất HĐ tiếng Việt: yêu cầu xuất HĐ → nội dung xuất HĐ trên đơn → tên hàng
        $invoiceDescription = function (int $productId) use ($invoiceRequest, $sale): ?string {
            $saleItem = $sale?->items->firstWhere('product_id', $productId);
            $requested = collect($invoiceRequest?->requested_items ?: [])->first(fn ($i) => (int) ($i['product_id'] ?? 0) === $productId);
            $descriptions = $invoiceRequest?->item_descriptions ?: [];

            return collect([
                $requested['custom_description'] ?? null,
                $saleItem ? ($descriptions[$saleItem->id] ?? null) : null,
                $descriptions[$productId] ?? null,
                $saleItem?->custom_fields['invoice_description'] ?? null,
            ])->first(fn ($v) => filled($v) && $v !== ($saleItem?->product_name));
        };

        $rows = $export->items->groupBy('product_id')->map(function ($items) use ($export, $exportedSerials, $isPlaceholder, $invoiceDescription) {
            $first = $items->first();
            if ($export->status === 'completed') {
                $serials = ($exportedSerials[$first->product_id] ?? collect())->pluck('sku');
            } else {
                $ids = $items->flatMap(fn ($i) => (array) (json_decode((string) $i->serial_number, true) ?: []))->filter()->all();
                $serials = $ids ? ProductItem::whereIn('id', $ids)->pluck('sku') : collect();
            }

            return [
                'code' => $first->product->code ?? '',
                'name' => $invoiceDescription((int) $first->product_id) ?: ($first->product->name ?? ''),
                'quantity' => (int) $items->sum('quantity'),
                'serials' => $serials->reject($isPlaceholder)->unique()->values(),
            ];
        })->values();

        $partyA = [
            'name' => collect([$invoiceRequest?->tax_name, $delivery['customer'], $customer?->name])->first(fn ($v) => filled($v)),
            'address' => collect([$invoiceRequest?->tax_address, $customer?->address])->first(fn ($v) => filled($v)),
            'phone' => $customer?->phone,
            'contact' => $delivery['contact'],
            'contact_phone' => $delivery['phone'],
        ];

        $export->loadMissing('deliveryNoteSavedBy');

        return view('reports.vouchers.bien-ban-giao-hang', [
            'export' => $export,
            'rows' => $rows,
            'partyA' => $partyA,
            'invoiceNumber' => $invoiceRequest?->invoice_number,
            'savedHtml' => $export->delivery_note_html,
        ]);
    }

    /**
     * Lưu bản biên bản giao hàng đã chỉnh sửa của phiếu: lần in sau mở lại đúng bản này.
     */
    public function saveDeliveryNote(Request $request, Export $export)
    {
        $this->authorize('view', $export);
        $request->validate(['html' => 'required|string|max:2000000']);

        $export->update([
            'delivery_note_html' => \App\Support\EditableHtmlSanitizer::clean($request->input('html')),
            'delivery_note_saved_at' => now(),
            'delivery_note_saved_by' => auth()->id(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Đã lưu biên bản lúc ' . $export->delivery_note_saved_at->format('H:i d/m/Y') . '.',
        ]);
    }

    /**
     * Bỏ bản đã lưu, biên bản lấy lại nội dung theo dữ liệu phiếu xuất.
     */
    public function resetDeliveryNote(Export $export)
    {
        $this->authorize('view', $export);
        $export->update(['delivery_note_html' => null, 'delivery_note_saved_at' => null, 'delivery_note_saved_by' => null]);

        return response()->json(['success' => true]);
    }

    public function exportVoucherToExcel(Export $export)
    {
        $this->authorize('view', $export);
        $export->load(['warehouse', 'employee', 'items.product', 'project', 'customer']);

        return \Excel::download(
            new \App\Exports\ExportVoucherExport($export),
            'phieu-xuat-kho-' . $export->code . '.xlsx'
        );
    }


    /**
     * Export to Misa Excel
     */
    public function exportMisa(Request $request)
    {
        $this->authorize('viewAny', Export::class);
        $filters = $request->only(['date_from', 'date_to', 'warehouse_id']);
        
        $query = \App\Models\ExportItem::with(['export.warehouse', 'product'])
            ->whereHas('export', function($q) use ($filters) {
                $q->where('status', 'completed');
                if (!empty($filters['date_from'])) $q->whereDate('date', '>=', $filters['date_from']);
                if (!empty($filters['date_to'])) $q->whereDate('date', '<=', $filters['date_to']);
            })
            // Lọc theo kho của từng dòng (phiếu nhiều kho để trống kho phiếu)
            ->when(!empty($filters['warehouse_id']), fn ($q) => $q->where(fn ($w) => $w->where('warehouse_id', $filters['warehouse_id'])
                ->orWhere(fn ($n) => $n->whereNull('warehouse_id')->whereHas('export', fn ($e) => $e->where('warehouse_id', $filters['warehouse_id'])))));

        return \Excel::download(new \App\Exports\MisaInventoryExport($query->get(), 'export'), 'phieu-xuat-kho-' . date('Ymd') . '.xlsx');
    }

    public function exportMisaSingle(Export $export)
    {
        $this->authorize('view', $export);
        
        $items = \App\Models\ExportItem::with(['export.warehouse', 'product', 'export.customer', 'export.project'])
            ->where('export_id', $export->id)
            ->get();

        return \Excel::download(new \App\Exports\MisaInventoryExport($items, 'export'), 'phieu-xuat-kho-' . $export->code . '.xlsx');
    }

    /**
     * Sales requests export.
     */
    public function requestExport(Request $request, Export $export)
    {
        // Only draft or rejected exports can be requested
        if (!in_array($export->status, ['draft', 'rejected'])) {
            $msg = 'Chỉ có thể yêu cầu xuất kho cho phiếu nháp hoặc bị từ chối.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        // Validate stock items: Sales must hold/borrow items first if selling from holdable warehouse (runrate / license)
        if ($export->reference_type === 'sale' && $export->reference_id) {
            // Sale không có quan hệ employee: chỉ eager load 'items' và 'user'
            $sale = \App\Models\Sale::with(['items', 'user'])->find($export->reference_id);
            if ($sale) {
                $salespersonName = $sale->user?->name;
                $holdableWarehouseIds = Warehouse::holdableIds();
                $runrateWarehouseId = Warehouse::where('code', 'WH_RUNRATE')->value('id');
                foreach ($export->items as $expItem) {
                    $saleItem = $sale->items->firstWhere('product_id', $expItem->product_id);
                    $isFromStock = $saleItem ? (bool) $saleItem->is_from_stock : false;
                    // Giữ hàng áp dụng cho Kho runrate và Kho license (hàng tồn kho khác không giữ được)
                    $itemWarehouseId = (int) ($expItem->warehouse_id ?? $export->warehouse_id ?? 0);
                    $isHoldableWarehouse = in_array($itemWarehouseId, $holdableWarehouseIds, true);
                    $requiresHold = $isHoldableWarehouse && ($isFromStock || ($runrateWarehouseId && $itemWarehouseId === (int) $runrateWarehouseId));

                    if (($requiresHold || ($isFromStock && $itemWarehouseId === 0)) && $salespersonName && !empty($holdableWarehouseIds)) {
                        $heldQuery = \App\Models\ProductItem::where('product_id', $expItem->product_id)
                            ->where('status', \App\Models\ProductItem::STATUS_IN_STOCK)
                            ->where('borrower', $salespersonName);
                        if ($isHoldableWarehouse) {
                            $heldQuery->where('warehouse_id', $itemWarehouseId);
                        } else {
                            $heldQuery->whereIn('warehouse_id', $holdableWarehouseIds);
                        }
                        $heldQty = $heldQuery->sum('quantity');

                        if ($expItem->quantity > $heldQty) {
                            $productName = $expItem->product?->name ?? "ID: {$expItem->product_id}";
                            $msg = "Sản phẩm '{$productName}' là hàng bán có sẵn trong kho, nhưng Sales ({$salespersonName}) chỉ đang giữ {$heldQty}/{$expItem->quantity} cái. Vui lòng tạo 'Yêu cầu giữ hàng' để giữ hàng trước khi đề xuất xuất kho.";
                            return $request->expectsJson()
                                ? response()->json(['success' => false, 'message' => $msg], 422)
                                : back()->with('error', $msg);
                        }
                    }
                }
            }
        }

        $export->update(['status' => 'pending_admin']);

        // Notify Admins
        $admins = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['admin', 'super_admin']);
        })->get();

        $senderName = auth()->user()->name ?? 'Sales';
        foreach ($admins as $admin) {
            Notification::create([
                'user_id' => $admin->id,
                'type' => 'export_request',
                'title' => 'Đề xuất xuất kho mới',
                'message' => "{$senderName} đã đề xuất xuất kho cho đơn {$export->code} cần phê duyệt.",
                'link' => route('sales.show', $export->reference_id),
                'icon' => 'fas fa-file-export',
                'color' => 'yellow',
            ]);
        }

        // Notify Warehouse Team to prepare goods with basic order & PO summary (WH-OUT-001)
        $export->loadMissing(['customer', 'items.product']);
        $itemSummary = $export->items->take(5)->map(fn ($i) => ($i->product?->code ?? 'SP') . ' x' . $i->quantity)->implode(', ');
        $poCodes = [];
        if ($export->reference_type === 'sale' && $export->reference_id) {
            $poCodes = \App\Models\PurchaseOrder::whereHas('items.saleOrderRequestItem.saleOrderRequest', fn ($q) => $q->where('sale_id', $export->reference_id))
                ->pluck('code')->unique()->values()->all();
        }
        $customerLabel = $export->customer?->name ?: 'Khách hàng';
        $poLabel = !empty($poCodes) ? (' | PO: ' . implode(', ', $poCodes)) : '';
        $detailSuffix = $itemSummary ? " ({$customerLabel}{$poLabel} | Hàng: {$itemSummary})" : " ({$customerLabel}{$poLabel})";

        $warehouseUsers = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['warehouse_manager', 'warehouse_staff']);
        })->get();

        foreach ($warehouseUsers as $whUser) {
            Notification::create([
                'user_id' => $whUser->id,
                'type' => 'export_prepare',
                'title' => 'Chuẩn bị hàng xuất kho',
                'message' => "Đơn hàng {$export->code} đã gửi đề xuất xuất kho{$detailSuffix}. Vui lòng chuẩn bị trước hàng hóa.",
                'link' => route('exports.show', $export->id),
                'icon' => 'fas fa-boxes',
                'color' => 'blue',
            ]);
        }

        return back()->with('success', 'Đã gửi yêu cầu xuất kho đến Admin và thông báo cho Kho chuẩn bị hàng.');
    }

    /**
     * Admin approves export request, moving it to pending_invoice (transferring to Accountant).
     */
    public function approveExportByAdmin(Export $export)
    {
        $user = auth()->user();
        if (!$this->canAdminApproveExport($user)) {
            return response()->json(['success' => false, 'message' => 'Bạn không có quyền thực hiện hành động này.'], 403);
        }

        if ($export->status !== 'pending_admin') {
            return response()->json(['success' => false, 'message' => 'Phiếu xuất không ở trạng thái Chờ Admin duyệt.'], 400);
        }

        // Check payment conditions (Policy check)
        if ($export->reference_type === 'sale') {
            $sale = \App\Models\Sale::find($export->reference_id);
            if ($sale) {
                $ruleEngine = resolve(\App\Services\PaymentRuleEngine::class);
                $check = $ruleEngine->canExportWarehouse($sale);
                if (!$check['allowed']) {
                    $pendingList = implode(', ', $check['blocked_milestones']);
                    return response()->json([
                        'success' => false,
                        'message' => "Đơn hàng {$sale->code} chưa đủ điều kiện xuất kho do chưa thanh toán/Finance chưa xác nhận đợt: {$pendingList}"
                    ], 400);
                }
            }
        }

        $hasConfirmedInvoice = false;
        if ($export->reference_type === 'sale') {
            $sale = \App\Models\Sale::find($export->reference_id);
            if ($sale) {
                $hasConfirmedInvoice = $sale->invoiceRequests()->where('status', 'official_issued')->exists();
            }
        }

        $adminName = $user->name;

        if ($hasConfirmedInvoice) {
            $export->update(['status' => 'pending']);

            // Notify Warehouse Team to perform physical export
            $warehouseUsers = User::whereHas('roles', function ($q) {
                $q->whereIn('slug', ['warehouse_manager', 'warehouse_staff']);
            })->get();

            foreach ($warehouseUsers as $whUser) {
                Notification::create([
                    'user_id' => $whUser->id,
                    'type' => 'export_ready',
                    'title' => 'Đơn hàng sẵn sàng xuất kho',
                    'message' => "Đơn hàng {$export->code} đã hoàn tất hóa đơn. Vui lòng tiến hành thực hiện xuất kho.",
                    'link' => route('exports.show', $export->id),
                    'icon' => 'fas fa-truck-loading',
                    'color' => 'green',
                ]);
            }

            // Notify Sales (creator)
            if ($export->employee_id) {
                Notification::create([
                    'user_id' => $export->employee_id,
                    'type' => 'export_approved',
                    'title' => 'Đề xuất xuất kho đã được Admin duyệt',
                    'message' => "Đề xuất xuất kho cho đơn {$export->code} đã được Admin duyệt và sẵn sàng xuất kho thực tế.",
                    'link' => route('sales.show', $export->reference_id),
                    'icon' => 'fas fa-check-circle',
                    'color' => 'green',
                ]);
            }

            return response()->json(['success' => true, 'message' => 'Đã duyệt đề xuất xuất kho, hàng sẵn sàng xuất kho thực tế.']);
        } else {
            $export->update(['status' => 'pending_invoice']);
            app(\App\Services\ActivityLogService::class)->log(
                'admin_approved',
                $export,
                ['status' => 'pending_invoice'],
                "Admin đã duyệt đề xuất xuất kho {$export->code} (chuyển Kế toán xuất HĐ)"
            );

            // Notify Accountants
            $accountants = User::whereHas('roles', function ($q) {
                $q->where('slug', 'accountant');
            })->get();

            foreach ($accountants as $accountant) {
                Notification::create([
                    'user_id' => $accountant->id,
                    'type' => 'export_invoice_request',
                    'title' => 'Yêu cầu xuất hóa đơn & giao hàng',
                    'message' => "Admin {$adminName} đã duyệt đề xuất xuất kho cho đơn {$export->code}. Vui lòng xuất hóa đơn và bàn giao hàng.",
                    'link' => route('exports.show', $export->id),
                    'icon' => 'fas fa-file-invoice-dollar',
                    'color' => 'orange',
                ]);
            }

            // Notify Sales (creator)
            if ($export->employee_id) {
                Notification::create([
                    'user_id' => $export->employee_id,
                    'type' => 'export_approved',
                    'title' => 'Đề xuất xuất kho đã được Admin duyệt',
                    'message' => "Đề xuất xuất kho cho đơn {$export->code} đã được Admin duyệt và chuyển Kế toán xuất hóa đơn.",
                    'link' => route('sales.show', $export->reference_id),
                    'icon' => 'fas fa-check-circle',
                    'color' => 'green',
                ]);
            }

            return response()->json(['success' => true, 'message' => 'Đã duyệt đề xuất xuất kho, chuyển cho Kế toán xuất hóa đơn.']);
        }
    }

    /**
     * Admin rejects export request, returning it to draft.
     */
    public function rejectExportByAdmin(Request $request, Export $export)
    {
        $user = auth()->user();
        if (!$this->canAdminApproveExport($user)) {
            return response()->json(['success' => false, 'message' => 'Bạn không có quyền thực hiện hành động này.'], 403);
        }

        if ($export->status !== 'pending_admin') {
            return response()->json(['success' => false, 'message' => 'Phiếu xuất không ở trạng thái Chờ Admin duyệt.'], 400);
        }

        $request->validate([
            'reason' => 'required|string|min:5',
        ]);

        $export->update([
            'status' => 'draft',
            'note' => ($export->note ? $export->note . "\n\n" : '') . "Admin từ chối xuất kho vì: " . $request->reason,
        ]);

        app(\App\Services\ActivityLogService::class)->log(
            'admin_rejected',
            $export,
            ['reason' => $request->reason],
            "Admin đã từ chối đề xuất xuất kho {$export->code} – Lý do: {$request->reason}"
        );

        // Notify Sales (creator)
        if ($export->employee_id) {
            Notification::create([
                'user_id' => $export->employee_id,
                'type' => 'export_rejected',
                'title' => 'Đề xuất xuất kho bị từ chối',
                'message' => "Đề xuất xuất kho cho đơn {$export->code} bị Admin từ chối vì: \"{$request->reason}\".",
                'link' => route('sales.show', $export->reference_id),
                'icon' => 'fas fa-exclamation-triangle',
                'color' => 'red',
            ]);
        }

        return response()->json(['success' => true, 'message' => 'Đã từ chối đề xuất xuất kho và chuyển về Bản nháp.']);
    }

    /**
     * Update delivery date
     */
    public function updateDeliveryDate(Request $request, Export $export)
    {
        $request->validate([
            'delivery_date' => 'required|date',
        ]);

        $date = $request->input('delivery_date');
        $export->update(['date' => $date]);

        if ($export->reference_type === 'sale') {
            $sale = \App\Models\Sale::find($export->reference_id);
            if ($sale) {
                $sale->update(['delivery_date' => $date]);
                $sale->updateMilestoneDueDates();
            }
        }

        return back()->with('success', 'Đã cập nhật ngày giao hàng thành công và tính lại các hạn thanh toán.');
    }

    /**
     * Update export warehouse
     */
    public function updateWarehouse(Request $request, Export $export)
    {
        $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
        ]);

        if (!in_array($export->status, ['draft', 'pending_admin', 'pending_invoice', 'pending', 'rejected'])) {
            return back()->with('error', 'Không thể thay đổi kho cho phiếu xuất đã hoàn thành hoặc hủy.');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($export, $request) {
            $export->update(['warehouse_id' => $request->warehouse_id]);
            // Phiếu theo đơn bán: dòng chưa gán hàng (chưa có S/N) xuất theo kho vừa chọn, như trước đây lần đồng bộ
            // S/N sau đó gán lại theo kho phiếu; dòng đã gán giữ kho của hàng đã gán.
            if ($export->reference_type === 'sale') {
                $export->items()
                    ->where(fn ($q) => $q->whereNull('serial_number')->orWhere('serial_number', '')->orWhere('serial_number', '[]'))
                    ->update(['warehouse_id' => $request->warehouse_id]);
            }
        });

        return back()->with('success', 'Đã cập nhật kho xuất hàng thành công!');
    }
}
