<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Warehouse;
use App\Models\ProductItem;
use App\Models\PurchaseOrder;
use App\Models\Currency;
use App\Models\InventoryCustomColumn;
use App\Services\InventoryService;
use App\Services\InventoryStockFilter;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InventoryController extends Controller
{
    protected $inventoryService;

    public function __construct(InventoryService $inventoryService)
    {
        $this->inventoryService = $inventoryService;
    }

    /**
     * Display a listing of inventory.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Inventory::class);
        $currentUser = $request->user();
        $canManageWarehouse = $currentUser && (
            $currentUser->hasAnyRole(['super_admin', 'admin', 'warehouse_manager', 'warehouse_staff']) ||
            $currentUser->department === 'Warehouse'
        );

        // Gom theo Số PO: Số PO sửa riêng của thiết bị -> Số PO trên phiếu nhập (quản trị viên có thể sửa) -> PO liên kết -> từng phiếu nhập
        $poKeySql = "COALESCE(NULLIF(UPPER(TRIM(product_items.po_code)), ''), NULLIF(UPPER(TRIM(inventory_imports.po_code)), ''), UPPER(TRIM(inventory_pos.code)), CONCAT('IMP-', product_items.import_id))";

        // --- 1. Query Detail Lists for the 3 new tabs (Stocking, Project, R & NFR) ---
        // Chỉ gồm bảng, bộ lọc và khoá gom. Cột nặng (S/N, ghi chú) chỉ đọc cho các dòng của trang đang xem,
        // xem stockGroups() và stockGroupPage().
        $itemsBaseQuery = InventoryStockFilter::joinSources(ProductItem::query())
        ->where('product_items.status', ProductItem::STATUS_IN_STOCK)
        ->groupBy(
            'product_items.product_id',
            'product_items.warehouse_id',
            DB::raw($poKeySql)
        );

        InventoryStockFilter::apply($itemsBaseQuery, $request->all());

        // Resolve warehouse IDs
        $warehouseIds = Warehouse::whereIn('code', ['WH_PROJECT', 'WH_RUNRATE', 'WH_LICENSE', 'WH_WARRANTY'])->pluck('id', 'code');
        $runrateWarehouseId = $warehouseIds->get('WH_RUNRATE');
        $tabWarehouseIds = [
            'project' => $warehouseIds->get('WH_PROJECT'),
            'runrate' => $runrateWarehouseId,
            'license' => $warehouseIds->get('WH_LICENSE'),
            'rmodel' => $warehouseIds->get('WH_WARRANTY'),
        ];

        // Quét kho một lần cho cả 4 tab: số dòng từng tab, tổng hợp và phân trang đều lấy từ đây
        $groupsByWarehouse = $this->stockGroups($itemsBaseQuery, $poKeySql, array_values(array_filter($tabWarehouseIds)));
        $tabGroups = array_map(fn ($id) => $id ? $groupsByWarehouse->get($id, new EloquentCollection()) : new EloquentCollection(), $tabWarehouseIds);
        $tabCounts = array_map(fn ($groups) => $groups->count(), $tabGroups);

        $activeTab = $request->get('tab', 'runrate');
        $runrateView = $request->get('runrate_view', 'model') === 'po' ? 'po' : 'model';
        if ($runrateView === 'model') {
            // Số trên tab khớp với bảng sẽ mở ra: đếm theo model thay vì theo PO
            $tabCounts['runrate'] = $tabGroups['runrate']->pluck('product_id')->unique()->count();
        }

        // A stock search can match a different warehouse category from the
        // one the user happened to be viewing.  Keep the selected tab when it
        // has data, but switch to the first matching category when it does
        // not, so a valid result is never presented as an empty list.
        $autoSelectedTab = null;

        if ($request->boolean('auto_switch_tab') && isset($tabCounts[$activeTab]) && $tabCounts[$activeTab] === 0) {
            $autoSelectedTab = array_key_first(array_filter($tabCounts));
            $activeTab = $autoSelectedTab ?? $activeTab;
        }

        if ($autoSelectedTab) {
            $query = $request->query();
            $query['tab'] = $activeTab;
            unset($query['auto_switch_tab']);
            unset($query['page_project'], $query['page_runrate'], $query['page_license'], $query['page_rmodel']);

            return redirect()
                ->route('inventory.index', $query)
                ->with('inventory_auto_selected_tab', $autoSelectedTab);
        }

        $autoSelectedTab = session('inventory_auto_selected_tab');

        // Paginate separate lists (chỉ tab đang xem; runrate xem theo model dùng danh sách riêng ở dưới)
        $showRunrateModel = $activeTab === 'runrate' && $runrateView === 'model' && $runrateWarehouseId;
        $paginators = [];
        foreach (array_keys($tabWarehouseIds) as $tab) {
            $groups = $activeTab === $tab && !$showRunrateModel ? $tabGroups[$tab] : collect();
            $paginators[$tab] = $this->stockGroupPage($request, $itemsBaseQuery, $poKeySql, $groups, 'page_' . $tab);
        }
        ['project' => $projectItems, 'runrate' => $runrateItems, 'license' => $licenseItems, 'rmodel' => $rmodelItems] = $paginators;

        // Keep each visible page scannable. Project stock is arranged by its
        // commercial chain (project / Sales Order / PO); the other stock tabs
        // remain arranged by vendor.
        foreach ([$projectItems, $runrateItems, $licenseItems, $rmodelItems] as $paginator) {
            $paginator->setCollection(
                $paginator->getCollection()
                    ->map(function ($item) {
                        $allocations = [];
                        foreach (array_filter(explode(',', (string) $item->borrower_allocations)) as $entry) {
                            [$borrower, $quantity] = array_pad(explode('||', $entry, 2), 2, 0);
                            $label = $borrower === '__unallocated__' ? 'Chưa phân bổ' : $borrower;
                            $allocations[$label] = ($allocations[$label] ?? 0) + (int) $quantity;
                        }

                        $item->borrower_allocations_map = $allocations;
                        $item->borrower_display = collect($allocations)
                            ->map(fn ($quantity, $label) => "{$label} ({$quantity})")
                            ->implode(', ');

                        [$unitImportPrice, $isUsdImport] = $this->resolveItemImportPrice($item);
                        $item->unit_import_price = $unitImportPrice;
                        $item->import_price_is_usd = $isUsdImport;

                        return $item;
                    })
                    ->sortBy(function ($item) use ($activeTab) {
                        if ($activeTab === 'project') {
                            $purchaseOrder = $item->import?->purchaseOrder;
                            $sale = $purchaseOrder?->sale;
                            $project = $sale?->project;

                            return strtolower(implode('|', [
                                $project?->name ?: ($item->project_name ?: 'zzz'),
                                $sale?->code ?: 'no-sales-order',
                                $purchaseOrder?->code ?: 'no-purchase-order',
                                $item->product?->name ?: '',
                            ]));
                        }

                        return strtolower($item->import?->supplier?->name ?: $item->import?->purchaseOrder?->supplier?->name ?: 'zzz');
                    })
                    ->values()
            );
        }

        // Hàng runrate xem theo model: gộp mọi PO của cùng model, hiển thị Tổng tồn / Đã giữ / Khả dụng.
        // Chế độ "Theo PO" (danh sách chi tiết ở trên) vẫn giữ để xem PO, S/N.
        $runrateModelRows = null;
        $filteredSummary = [
            'total_rows' => 0,
            'total_quantity' => 0,
            'total_held_qty' => 0,
            'total_available_qty' => 0,
            'total_import_usd' => 0.0,
            'total_import_vnd' => 0.0,
        ];

        if ($showRunrateModel) {
            [$runrateModelRows, $filteredSummary] = $this->runrateModelSummary($request, $runrateWarehouseId);
            $tabCounts['runrate'] = $filteredSummary['total_rows'];
        } elseif (isset($tabGroups[$activeTab])) {
            // Chỉ nạp phần cần để tính giá nhập
            $allFilteredRows = $tabGroups[$activeTab]->load([
                'import.items:id,import_id,product_id,cost,warehouse_price',
                'import.purchaseOrder.items:id,purchase_order_id,product_id,unit_price',
            ]);
            $filteredSummary['total_rows'] = $allFilteredRows->count();
            foreach ($allFilteredRows as $row) {
                $qty = (int) $row->quantity;
                $filteredSummary['total_quantity'] += $qty;
                [$unitPrice, $isUsd] = $this->resolveItemImportPrice($row);
                if ($unitPrice > 0) {
                    if ($isUsd) {
                        $filteredSummary['total_import_usd'] += $qty * $unitPrice;
                    } else {
                        $filteredSummary['total_import_vnd'] += $qty * $unitPrice;
                    }
                }
            }
        }

        // Load custom columns definitions
        $projectColumns = InventoryCustomColumn::where('tab', 'project')->get();
        $runrateColumns = InventoryCustomColumn::where('tab', 'runrate')->get();
        $licenseColumns = InventoryCustomColumn::where('tab', 'license')->get();
        $rmodelColumns = InventoryCustomColumn::where('tab', 'rmodel')->get();

        // Get filter options
        $warehouses = Warehouse::active()->get();
        $vendors = \App\Models\Supplier::orderBy('name')->get(['id', 'name', 'code']);
        // Bộ lọc Sales: chỉ người có đơn bán, tạo yêu cầu đặt hàng hoặc đang giữ hàng (khớp điều kiện lọc ProductItem::salesFilterSql)
        $salesUsers = \App\Models\User::where(fn ($q) => $q
                ->whereIn('id', DB::table('sales')->select('user_id')->whereNotNull('user_id'))
                ->orWhereIn('id', DB::table('sale_order_requests')->select('created_by')->whereNotNull('created_by'))
                ->orWhereIn('name', DB::table('product_items')->select('borrower')->whereNotNull('borrower')->where('borrower', '!=', '')))
            ->orderBy('name')->get(['id', 'name', 'employee_code']);
        // Chỉ liệt kê dự án đang có hàng trong kho (và dự án đang lọc)
        $stockedOrders = fn () => DB::table('product_items as pi')
            ->join('imports as i', fn ($join) => $join->on('i.id', '=', 'pi.import_id')->where('i.reference_type', 'purchase_order'))
            ->where('pi.status', ProductItem::STATUS_IN_STOCK);
        $projectIds = $stockedOrders()
            ->join('purchase_order_items as poi', fn ($join) => $join->on('poi.purchase_order_id', '=', 'i.reference_id')->on('poi.product_id', '=', 'pi.product_id'))
            ->join('sale_order_request_items as sori', 'sori.id', '=', 'poi.sale_order_request_item_id')
            ->join('sale_order_requests as sor', 'sor.id', '=', 'sori.sale_order_request_id')
            ->join('sales as s', 's.id', '=', 'sor.sale_id')
            ->whereNotNull('s.project_id')->distinct()->pluck('s.project_id')
            ->merge($stockedOrders()
                ->join('purchase_orders as po', 'po.id', '=', 'i.reference_id')
                ->join('sales as s', 's.id', '=', 'po.sale_id')
                ->whereNotNull('s.project_id')->distinct()->pluck('s.project_id'))
            ->push((int) $request->project_id)
            ->unique();
        $projects = \App\Models\Project::whereIn('id', $projectIds)->orderBy('name')->get(['id', 'code', 'name']);

        return view('inventory.index', compact(
            'projectItems', 
            'runrateItems', 
            'licenseItems', 
            'rmodelItems', 
            'projectColumns', 
            'runrateColumns', 
            'licenseColumns', 
            'rmodelColumns', 
            'warehouses', 
            'vendors',
            'salesUsers',
            'projects',
            'canManageWarehouse',
            'autoSelectedTab',
            'activeTab',
            'tabCounts',
            'runrateView',
            'runrateModelRows',
            'filteredSummary'
        ));
    }

    /**
     * Các dòng tồn kho (sản phẩm / kho / Số PO) khớp bộ lọc, chỉ gồm cột nhẹ, nhóm theo kho và đã sắp thứ tự.
     *
     * Không đọc S/N, ghi chú ở đây: có lô license ghi cả danh sách S/N (hơn 30.000 ký tự) vào từng thiết bị,
     * đọc hết cho cả kho mất cả giây.
     */
    private function stockGroups($baseQuery, string $poKeySql, array $warehouseIds): \Illuminate\Support\Collection
    {
        return (clone $baseQuery)
            ->whereIn('product_items.warehouse_id', $warehouseIds)
            ->select(
                'product_items.product_id',
                'product_items.warehouse_id',
                DB::raw("MIN({$poKeySql}) as stock_po_key"),
                DB::raw('MAX(product_items.import_id) as import_id'),
                DB::raw('SUM(product_items.quantity) as quantity'),
                DB::raw('MAX(product_items.cost_usd) as cost_usd'),
                DB::raw('MAX(product_items.updated_at) as updated_at')
            )
            // Thêm khoá phụ để các dòng cùng thời điểm cập nhật không đổi chỗ giữa các trang
            ->orderByDesc('updated_at')
            ->orderBy('product_items.product_id')
            ->orderBy('stock_po_key')
            ->get()
            ->groupBy('warehouse_id');
    }

    /**
     * Trang hiện tại của danh sách tồn kho, kèm đầy đủ S/N, ghi chú, người giữ và các liên kết PO / đơn bán.
     */
    private function stockGroupPage(Request $request, $baseQuery, string $poKeySql, \Illuminate\Support\Collection $groups, string $pageName): \Illuminate\Pagination\LengthAwarePaginator
    {
        $perPage = 20;
        $page = $groups->isEmpty() ? 1 : \Illuminate\Pagination\Paginator::resolveCurrentPage($pageName);
        $pageGroups = $groups->forPage($page, $perPage);
        $items = collect();

        if ($pageGroups->isNotEmpty()) {
            $items = (clone $baseQuery)
                ->with([
                    'product',
                    'warehouse',
                    'import.supplier',
                    'import.items',
                    'import.purchaseOrder.supplier',
                    'import.purchaseOrder.currency',
                    'import.purchaseOrder.creator',
                    'import.purchaseOrder.items.saleOrderRequestItem.saleItem',
                    'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.creator',
                    'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.sale.user',
                    'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.sale.project.manager',
                    'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.sale.project.secondaryManager',
                    'import.purchaseOrder.sale.project.manager',
                    'import.purchaseOrder.sale.project.secondaryManager',
                    'import.purchaseOrder.sale.user',
                ])
                ->select(
                    'product_items.product_id',
                    // Several inbound batches belonging to the same PO are one
                    // operational stock row.  Keep one representative import only
                    // for loading the PO/vendor relations shown by the table.
                    DB::raw('MAX(product_items.import_id) as import_id'),
                    'product_items.warehouse_id',
                    DB::raw('SUM(product_items.quantity) as quantity'),
                    DB::raw('MAX(product_items.cost_usd) as cost_usd'),
                    DB::raw('GROUP_CONCAT(product_items.sku ORDER BY product_items.sku SEPARATOR ", ") as sku'),
                    DB::raw('GROUP_CONCAT(product_items.id) as item_ids'),
                    // id::S/N từng thiết bị, cho popup sửa Số PO riêng từng S/N
                    DB::raw("GROUP_CONCAT(CONCAT(product_items.id, '::', product_items.sku) ORDER BY product_items.sku SEPARATOR '||') as item_serial_pairs"),
                    // Mọi thiết bị trong dòng có cùng Số PO hiển thị (là khoá gom), lấy để accessor purchase_order_code dùng
                    DB::raw('MAX(product_items.po_code) as po_code'),
                    // One operational row per product / inbound lot / warehouse. The
                    // borrower is deliberately aggregated instead of becoming part of
                    // the grouping key, otherwise one PO is fragmented into many rows.
                    DB::raw("GROUP_CONCAT(CONCAT(COALESCE(NULLIF(product_items.borrower, ''), '__unallocated__'), '||', product_items.quantity) SEPARATOR ',') as borrower_allocations"),
                    DB::raw('MAX(product_items.comments) as comments'),
                    // Mọi ghi chú nhập khác nhau trong dòng (hàng cùng mã nhưng khác nguồn: CN / TW / ...)
                    DB::raw("GROUP_CONCAT(DISTINCT product_items.comments SEPARATOR '#;#') as import_comments"),
                    DB::raw('MAX(product_items.custom_fields) as custom_fields'),
                    DB::raw('MAX(product_items.updated_at) as updated_at')
                )
                ->where('product_items.warehouse_id', $pageGroups->first()->warehouse_id)
                ->whereIn('product_items.product_id', $pageGroups->pluck('product_id')->unique()->values())
                ->where(function ($query) use ($pageGroups, $poKeySql) {
                    foreach ($pageGroups as $group) {
                        // <=> vì khoá là NULL khi thiết bị không có cả Số PO lẫn phiếu nhập
                        $query->orWhereRaw("(product_items.product_id = ? AND {$poKeySql} <=> ?)", [$group->product_id, $group->stock_po_key]);
                    }
                })
                ->orderByDesc('updated_at')
                ->orderBy('product_items.product_id')
                ->orderByRaw("MIN({$poKeySql})")
                ->get();
        }

        return new \Illuminate\Pagination\LengthAwarePaginator($items, $groups->count(), $perPage, $page, [
            'path' => $request->url(),
            'pageName' => $pageName,
        ]);
    }

    /**
     * Resolve unit import price and currency flag for an inventory row.
     */
    private function resolveItemImportPrice($item): array
    {
        $costUsd = (float) ($item->cost_usd ?? 0);
        if ($costUsd > 0) {
            return [$costUsd, true];
        }

        $impItem = $item->import?->items?->firstWhere('product_id', $item->product_id);
        $po = $item->import?->purchaseOrder;
        $poPrice = (float) ($po?->items?->where('product_id', $item->product_id)->firstWhere('unit_price', '>', 0)?->unit_price ?? 0);

        // Hàng từ PO: lấy đơn giá trên PO, loại tiền theo PO::isVndPriced (PO cũ lưu VND nhưng giá là USD vẫn tính USD).
        // Không dùng giá trên phiếu nhập vì tuỳ luồng nhận hàng, giá đó lúc lưu theo tiền PO, lúc đã quy ra VND.
        if ($poPrice > 0) {
            return [$poPrice, !$po->isVndPriced()];
        }

        // Hàng không qua PO (nhập Excel / nhập tay): đơn giá < 100.000 là giá USD.
        $unitPrice = (float) ($impItem?->cost ?: ($impItem?->warehouse_price ?: 0));
        $isUsd = $unitPrice < PurchaseOrder::VND_PRICED_THRESHOLD;

        return [$unitPrice, $isUsd];
    }

    /**
     * Tồn Kho runrate theo model: tổng tồn, đã giữ, khả dụng; kèm chi tiết theo PO và người giữ.
     */
    private function runrateModelSummary(Request $request, int $runrateWarehouseId)
    {
        $poKey = "COALESCE(NULLIF(UPPER(TRIM(pi.po_code)), ''), NULLIF(UPPER(TRIM(i.po_code)), ''), UPPER(TRIM(po.code)), 'CHƯA GẮN PO')";
        $isHeld = "(pi.borrower IS NOT NULL AND pi.borrower <> '')";
        $heldQty = "SUM(CASE WHEN {$isHeld} THEN pi.quantity ELSE 0 END)";
        // Hàng yêu cầu CQ / dự án đặt riêng cho đơn bán (xem ProductItem::scopeCqLocked): không giữ / xuất chéo được
        $lockedTypes = "'" . implode("','", ProductItem::PO_LOCKED_DEAL_ITEM_TYPES) . "'";
        $poItemMatch = str_replace('product_items.', 'pi.', ProductItem::PO_ITEM_MATCH_SQL);
        $isCqLocked = "EXISTS (SELECT 1 FROM imports cq_i
            JOIN purchase_order_items cq_poi ON cq_poi.purchase_order_id = cq_i.reference_id AND {$poItemMatch}
            JOIN sale_order_request_items cq_sori ON cq_sori.id = cq_poi.sale_order_request_item_id
            JOIN sale_items cq_si ON cq_si.id = cq_sori.sale_item_id
            WHERE cq_i.id = pi.import_id AND cq_i.reference_type = 'purchase_order' AND cq_si.deal_item_type IN ({$lockedTypes}))";
        $cqQty = "SUM(CASE WHEN NOT {$isHeld} AND {$isCqLocked} THEN pi.quantity ELSE 0 END)";

        $base = fn () => DB::table('product_items as pi')
            ->join('products as p', 'p.id', '=', 'pi.product_id')
            ->leftJoin('imports as i', 'i.id', '=', 'pi.import_id')
            ->leftJoin('purchase_orders as po', function ($join) {
                $join->on('po.id', '=', 'i.reference_id')->where('i.reference_type', '=', 'purchase_order');
            })
            ->where('pi.warehouse_id', $runrateWarehouseId)
            ->where('pi.status', ProductItem::STATUS_IN_STOCK)
            ->when($request->filled('search'), fn ($q) => InventoryStockFilter::searchModel($q, $request->search))
            ->when($request->filled('po_code'), function ($q) use ($request) {
                $term = '%' . $request->po_code . '%';
                $q->where(fn ($w) => $w->where('pi.po_code', 'like', $term)->orWhere('i.po_code', 'like', $term)->orWhere('po.code', 'like', $term));
            })
            ->when($request->filled('vendor_id'), function ($q) use ($request) {
                $q->where(fn ($w) => $w->where('i.supplier_id', $request->vendor_id)->orWhere('po.supplier_id', $request->vendor_id));
            })
            ->when($request->filled('sales_id'), fn ($q) => $q->whereRaw(...ProductItem::salesFilterSql((int) $request->sales_id, 'pi')))
            ->when($request->filled('project_id'), fn ($q) => $q->whereRaw(...ProductItem::projectFilterSql((int) $request->project_id, 'pi')));

        $poPriceExpr = "(SELECT x.unit_price FROM purchase_order_items x WHERE x.purchase_order_id = po.id AND x.product_id = pi.product_id AND x.unit_price > 0 ORDER BY x.id LIMIT 1)";
        $importPriceExpr = "(SELECT COALESCE(NULLIF(ii.cost, 0), ii.warehouse_price, 0) FROM import_items ii WHERE ii.import_id = pi.import_id AND ii.product_id = pi.product_id LIMIT 1)";
        $unitPriceExpr = "COALESCE(NULLIF(pi.cost_usd, 0), {$poPriceExpr}, {$importPriceExpr}, 0)";
        // Cùng quy tắc với resolveItemImportPrice / PurchaseOrder::isVndPriced
        $baseCurrencyId = (int) Currency::getBaseCurrencyId();
        $vndThreshold = PurchaseOrder::VND_PRICED_THRESHOLD;
        $vndMinPrice = PurchaseOrder::VND_MIN_UNIT_PRICE;
        $poIsVndExpr = "(CASE WHEN po.price_currency IS NOT NULL THEN po.price_currency = 'VND' ELSE COALESCE(po.currency_id, {$baseCurrencyId}) = {$baseCurrencyId} AND COALESCE(po.exchange_rate, 0) <= 1
            AND COALESCE((SELECT MAX(x.unit_price) >= {$vndThreshold} AND MIN(x.unit_price) >= {$vndMinPrice}
                FROM purchase_order_items x WHERE x.purchase_order_id = po.id AND x.unit_price > 0), 0) = 1 END)";
        $isUsdExpr = "(COALESCE(pi.cost_usd, 0) > 0 OR (CASE WHEN {$poPriceExpr} IS NOT NULL THEN NOT {$poIsVndExpr} ELSE {$unitPriceExpr} < {$vndThreshold} END))";

        $allMatchingSummary = $base()
            ->select(
                DB::raw('COUNT(DISTINCT p.id) as total_rows'),
                DB::raw('COALESCE(SUM(pi.quantity), 0) as total_quantity'),
                DB::raw("COALESCE({$heldQty}, 0) as total_held_qty"),
                DB::raw("COALESCE({$cqQty}, 0) as total_cq_qty")
            )
            ->first();

        // Giá nhập giống nhau cho mọi thiết bị cùng sản phẩm / phiếu nhập / giá USD riêng: gom lại rồi mới tính giá,
        // khỏi chạy các truy vấn con lấy giá cho từng thiết bị
        $priceGroups = $base()
            ->groupBy('pi.product_id', 'pi.import_id', 'pi.cost_usd')
            ->select('pi.product_id', 'pi.import_id', 'pi.cost_usd', DB::raw('SUM(pi.quantity) as quantity'));
        $importTotals = DB::query()->fromSub($priceGroups, 'pi')
            ->leftJoin('imports as i', 'i.id', '=', 'pi.import_id')
            ->leftJoin('purchase_orders as po', function ($join) {
                $join->on('po.id', '=', 'i.reference_id')->where('i.reference_type', '=', 'purchase_order');
            })
            ->select(
                DB::raw("COALESCE(SUM(CASE WHEN {$isUsdExpr} THEN pi.quantity * {$unitPriceExpr} ELSE 0 END), 0) as total_import_usd"),
                DB::raw("COALESCE(SUM(CASE WHEN NOT {$isUsdExpr} THEN pi.quantity * {$unitPriceExpr} ELSE 0 END), 0) as total_import_vnd")
            )
            ->first();

        $summary = [
            'total_rows' => (int) ($allMatchingSummary->total_rows ?? 0),
            'total_quantity' => (int) ($allMatchingSummary->total_quantity ?? 0),
            'total_held_qty' => (int) ($allMatchingSummary->total_held_qty ?? 0),
            'total_available_qty' => (int) ($allMatchingSummary->total_quantity ?? 0) - (int) ($allMatchingSummary->total_held_qty ?? 0) - (int) ($allMatchingSummary->total_cq_qty ?? 0),
            'total_import_usd' => (float) ($importTotals->total_import_usd ?? 0),
            'total_import_vnd' => (float) ($importTotals->total_import_vnd ?? 0),
        ];

        // Chọn 20 model của trang trước, rồi mới tính giữ / CQ / giá cho riêng các model đó
        $pageName = 'page_runrate_model';
        $page = \Illuminate\Pagination\Paginator::resolveCurrentPage($pageName);
        $productIds = $base()
            ->groupBy('p.id', 'p.code')
            ->orderBy('p.code')
            ->forPage($page, 20)
            ->pluck('p.id')
            ->all();

        $rows = new \Illuminate\Pagination\LengthAwarePaginator(collect(), $summary['total_rows'], 20, $page, [
            'path' => $request->url(),
            'pageName' => $pageName,
        ]);
        $rows->withQueryString();
        if (empty($productIds)) {
            return [$rows, $summary];
        }

        $rows->setCollection($base()
            ->whereIn('pi.product_id', $productIds)
            ->groupBy('p.id', 'p.code', 'p.name')
            ->select(
                'p.id as product_id',
                'p.code as product_code',
                'p.name as product_name',
                DB::raw('SUM(pi.quantity) as total_qty'),
                DB::raw("{$heldQty} as held_qty"),
                DB::raw("{$cqQty} as cq_qty"),
                DB::raw("COUNT(DISTINCT {$poKey}) as po_count"),
                // Tách giá USD / VND, không lấy trung bình lẫn 2 loại tiền
                DB::raw("AVG(CASE WHEN {$isUsdExpr} THEN NULLIF({$unitPriceExpr}, 0) END) as avg_import_usd"),
                DB::raw("AVG(CASE WHEN NOT {$isUsdExpr} THEN NULLIF({$unitPriceExpr}, 0) END) as avg_import_vnd")
            )
            ->orderBy('p.code')
            ->get());

        // Tính PO từng dòng ở truy vấn con rồi mới gom: ONLY_FULL_GROUP_BY không nhận GROUP BY theo biểu thức COALESCE
        $perItem = $base()->whereIn('pi.product_id', $productIds)
            ->select(
                'pi.product_id',
                DB::raw("{$poKey} as po_code"),
                'pi.quantity',
                DB::raw("CASE WHEN {$isHeld} THEN pi.quantity ELSE 0 END as held_part"),
                DB::raw("CASE WHEN NOT {$isHeld} AND {$isCqLocked} THEN pi.quantity ELSE 0 END as cq_part")
            );
        $byPo = DB::query()->fromSub($perItem, 't')
            ->groupBy('t.product_id', 't.po_code')
            ->select('t.product_id', 't.po_code', DB::raw('SUM(t.quantity) as total_qty'), DB::raw('SUM(t.held_part) as held_qty'), DB::raw('SUM(t.cq_part) as cq_qty'))
            ->orderBy('t.po_code')
            ->get()
            ->groupBy('product_id');

        $byHolder = $base()->whereIn('pi.product_id', $productIds)
            ->whereNotNull('pi.borrower')->where('pi.borrower', '<>', '')
            ->groupBy('pi.product_id', 'pi.borrower')
            ->select('pi.product_id', 'pi.borrower', DB::raw('SUM(pi.quantity) as qty'))
            ->orderBy('pi.borrower')
            ->get()
            ->groupBy('product_id');

        // Ghi chú lúc nhập (CN / TW / ...) kèm SL: Sales phân biệt hàng cùng mã khi giữ hàng / xem tồn
        $byNote = $base()->whereIn('pi.product_id', $productIds)
            ->whereNotNull('pi.comments')->where('pi.comments', '<>', '')
            ->groupBy('pi.product_id', 'pi.comments')
            ->select('pi.product_id', 'pi.comments', DB::raw('SUM(pi.quantity) as qty'))
            ->get()
            ->groupBy('product_id')
            ->map(function ($group) {
                $counts = [];
                foreach ($group as $line) {
                    foreach (ProductItem::importNotes([$line->comments]) as $note) {
                        $counts[$note] = ($counts[$note] ?? 0) + (int) $line->qty;
                    }
                }

                return $counts;
            });

        $rows->getCollection()->transform(function ($row) use ($byPo, $byHolder, $byNote) {
            $row->import_notes = $byNote->get($row->product_id, []);
            $row->total_qty = (int) $row->total_qty;
            $row->held_qty = (int) $row->held_qty;
            $row->cq_qty = (int) $row->cq_qty;
            $row->available_qty = $row->total_qty - $row->held_qty - $row->cq_qty;
            $row->avg_import_usd = (float) ($row->avg_import_usd ?? 0);
            $row->avg_import_vnd = (float) ($row->avg_import_vnd ?? 0);
            $row->po_breakdown = $byPo->get($row->product_id, collect());
            $row->holders = $byHolder->get($row->product_id, collect());
            return $row;
        });

        return [$rows, $summary];
    }

    /**
     * Display the specified inventory.
     */
    public function show(Request $request, Inventory $inventory)
    {
        $this->authorize('view', $inventory);

        $inventory->load(['product', 'warehouse']);

        // Inventory is the aggregate balance. Product items provide the
        // operational trace: which import/PO brought it in and which sale or
        // project it is assigned or exported to.
        $traceItems = ProductItem::query()
            ->with([
                'import.supplier:id,name,code',
                'import.purchaseOrder:id,code,supplier_id,sale_id,created_by,order_date',
                'import.purchaseOrder.supplier:id,name,code',
                'import.purchaseOrder.creator:id,name',
                'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.creator:id,name',
                'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.sale:id,code,user_id,project_id,customer_id',
                'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.sale.user:id,name',
                'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.sale.project:id,code,name',
                'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.sale.customer:id,name',
                'import.purchaseOrder.sale:id,code,user_id,project_id,customer_id',
                'import.purchaseOrder.sale.user:id,name',
                'import.purchaseOrder.sale.project:id,code,name',
                'import.purchaseOrder.sale.customer:id,name',
                'export:id,code,reference_type,reference_id,project_id,customer_id,employee_id,date,status',
                'export.sale:id,code,user_id,project_id,customer_id',
                'export.sale.user:id,name',
                'export.project:id,code,name',
                'export.customer:id,name',
            ])
            ->where('product_id', $inventory->product_id)
            ->where('warehouse_id', $inventory->warehouse_id)
            ->latest('updated_at')
            ->limit(100)
            ->get();

        $backUrl = \App\Helpers\ListUrl::back('inventory.index');
        if ($request->boolean('from_warehouse') && (int) $request->input('warehouse_context') === (int) $inventory->warehouse_id) {
            $backUrl = route('warehouses.show', array_filter([
                'warehouse' => $inventory->warehouse_id,
                'search' => $request->input('return_search'),
                'stock_status' => $request->input('return_stock_status'),
            ], fn ($value) => $value !== null && $value !== ''));
        }

        return view('inventory.show', compact('inventory', 'traceItems', 'backUrl'));
    }

    /**
     * Display low stock items.
     */
    public function lowStock()
    {
        $this->authorize('viewAny', Inventory::class);

        $inventories = $this->inventoryService->getLowStockItems();

        return view('inventory.low-stock', compact('inventories'));
    }

    /**
     * Display expiring items.
     */
    public function expiringSoon()
    {
        $this->authorize('viewAny', Inventory::class);

        $inventories = $this->inventoryService->getExpiringItems(30);

        return view('inventory.expiring', compact('inventories'));
    }

    public function export(Request $request)
    {
        $this->authorize('export', Inventory::class);

        $filters = $request->only(['warehouse_id', 'product_id', 'tab', 'search', 'vendor_id', 'po_code', 'sales_id', 'project_id', 'runrate_view']);
        
        $tab = $filters['tab'] ?? 'runrate';
        $tabLabel = match($tab) {
            'project' => 'hang-du-an',
            'runrate' => 'hang-runrate',
            'license' => 'hang-license',
            'rmodel' => 'hang-bao-hanh',
            default => 'hang-runrate'
        };

        return \Excel::download(
            new \App\Exports\InventoryExport($filters), 
            'ton-kho-' . $tabLabel . '-' . date('Y-m-d') . '.xlsx'
        );
    }

    /**
     * Store a new custom column for a tab.
     */
    public function storeCustomColumn(Request $request)
    {
        $validated = $request->validate([
            'tab' => ['required', 'string', 'in:project,runrate,license,rmodel'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        $key = \Illuminate\Support\Str::slug($validated['name'], '_');

        // Check if key already exists for this tab
        $exists = InventoryCustomColumn::where('tab', $validated['tab'])
            ->where('key', $key)
            ->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'Cột với tên này đã tồn tại trong tab này.'
            ], 422);
        }

        $column = InventoryCustomColumn::create([
            'tab' => $validated['tab'],
            'name' => $validated['name'],
            'key' => $key,
        ]);

        return response()->json([
            'success' => true,
            'column' => $column,
            'message' => 'Thêm cột thành công.'
        ]);
    }

    /**
     * Delete a custom column and clean up values.
     */
    public function deleteCustomColumn($id)
    {
        $column = InventoryCustomColumn::findOrFail($id);
        $key = $column->key;

        DB::beginTransaction();
        try {
            // Delete column definition
            $column->delete();

            // Clean up values from product_items JSON custom_fields
            ProductItem::whereNotNull('custom_fields')
                ->update([
                    'custom_fields' => DB::raw("JSON_REMOVE(custom_fields, '$.\"$key\"')")
                ]);

            DB::commit();
            return response()->json([
                'success' => true,
                'message' => 'Xóa cột và dọn dẹp dữ liệu thành công.'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Có lỗi xảy ra: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update warehouse-managed custom fields only.
     * Borrower allocation must always go through the borrow-ticket workflow,
     * which records approval, notification and an audit trail.
     */
    /**
     * Quản trị viên sửa Số PO riêng cho từng thiết bị (S/N). Dùng khi phiếu nhập gồm nhiều hàng
     * (VD tồn đầu kỳ "FTN STOCK") và chỉ tìm được PO thật của một vài S/N. Để trống = bỏ Số PO riêng,
     * thiết bị quay về Số PO của phiếu nhập. Chỉ đổi Số PO hiển thị / gom tồn kho, không đổi liên kết PO gốc.
     */
    public function updateItemsPoCode(Request $request)
    {
        if (!$request->user()?->hasAnyRole(['super_admin', 'admin'])) {
            return response()->json(['success' => false, 'message' => 'Chỉ quản trị viên được sửa Số PO của thiết bị.'], 403);
        }

        $validated = $request->validate([
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'exists:product_items,id'],
            'po_code' => ['nullable', 'string', 'max:100'],
        ], [], ['item_ids' => 'S/N', 'po_code' => 'Số PO']);

        $newCode = trim((string) ($validated['po_code'] ?? ''));
        $items = ProductItem::with('import.purchaseOrder', 'import.shippingAllocation.purchaseOrder')
            ->whereIn('id', $validated['item_ids'])
            ->get();

        foreach ($items as $item) {
            $oldCode = $item->purchase_order_code ?: '-';
            // Trùng Số PO của phiếu nhập thì không cần lưu riêng
            $importCode = trim((string) $item->import?->po_code) ?: ($item->purchase_order?->code ?: '');
            $item->po_code = ($newCode !== '' && strcasecmp($newCode, $importCode) !== 0) ? $newCode : null;
            $item->save();

            Log::info('Inventory item PO code updated', [
                'product_item_id' => $item->id,
                'sku' => $item->sku,
                'from' => $oldCode,
                'to' => $item->purchase_order_code ?: '-',
                'user_id' => $request->user()->id,
            ]);
        }

        $display = $newCode ?: 'Số PO của phiếu nhập';
        return response()->json([
            'success' => true,
            'message' => "Đã cập nhật Số PO của {$items->count()} S/N thành: {$display}.",
        ]);
    }

    public function updateItem(Request $request, $id)
    {
        $user = $request->user();
        $canManageWarehouse = $user && (
            $user->hasAnyRole(['super_admin', 'admin', 'warehouse_manager', 'warehouse_staff']) ||
            $user->department === 'Warehouse'
        );

        if (!$canManageWarehouse) {
            return response()->json([
                'success' => false,
                'message' => 'Chỉ nhân sự kho được cập nhật thông tin vận hành kho.'
            ], 403);
        }

        $ids = explode(',', $id);
        $items = ProductItem::whereIn('id', $ids)->get();

        if ($items->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy thiết bị.'
            ], 404);
        }

        $validated = $request->validate([
            'custom_fields' => ['nullable', 'array'],
        ]);

        foreach ($items as $item) {
            if (isset($validated['custom_fields'])) {
                $currentFields = $item->custom_fields ?: [];
                // Merge custom fields
                foreach ($validated['custom_fields'] as $key => $value) {
                    if ($value === null || $value === '') {
                        unset($currentFields[$key]);
                    } else {
                        $currentFields[$key] = $value;
                    }
                }
                $item->custom_fields = $currentFields;
            }

            $item->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Cập nhật thành công.'
        ]);
    }
}
