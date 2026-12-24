<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleExpense;
use App\Models\SaleAttachment;
use App\Models\SaleOrderRequestItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Project;
use App\Models\Warehouse;
use App\Models\Currency;
use App\Models\Notification;
use App\Models\User;
use App\Models\Setting;
use App\Exports\SalesExport;
use App\Exports\SaleInvoiceExport;
use App\Services\SaleExportSyncService;
use App\Services\CurrencyService;
use App\Services\ApprovalService;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Services\SalePurchaseSyncService;
use App\Services\BomParserService;
use App\Models\ApprovalHistory;
use App\Services\SaleDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\PnlApprovalAttachment;

class SaleController extends Controller
{
    protected SaleExportSyncService $saleExportSyncService;
    protected CurrencyService $currencyService;
    protected ApprovalService $approvalService;

    public function __construct(SaleExportSyncService $saleExportSyncService, CurrencyService $currencyService, ApprovalService $approvalService)
    {
        $this->saleExportSyncService = $saleExportSyncService;
        $this->currencyService = $currencyService;
        $this->approvalService = $approvalService;
    }
    /**
     * Display a listing of sales with search and filter functionality.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Sale::class);

        session(['sales_list_url' => $request->fullUrl()]);

        $user = auth()->user();
        $query = Sale::forUser($user);

        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhereHas('orderRequests', function ($q2) use ($search) {
                        $q2->where('code', 'like', "%{$search}%")
                           ->orWhere('note', 'like', "%{$search}%");
                    })
                    // Tra cứu theo S/N: S/N Sales khai báo trên yêu cầu đặt hàng, S/N hãng giao trên PO
                    // và S/N hàng đã xuất kho cho đơn
                    ->orWhereHas('orderRequests.items', fn ($q2) => $q2->where('serial_number', 'like', "%{$search}%"))
                    // Ghi chú đơn (Sales hay ghi S/N vào đây)
                    ->orWhere('sales.note', 'like', "%{$search}%")
                    // Thông tin EU: khai trên đơn, trên Yêu cầu đặt hàng hoặc trên dự án (ĐKDA)
                    ->orWhere('sales.eu_name', 'like', "%{$search}%")
                    ->orWhere('sales.eu_tax_code', 'like', "%{$search}%")
                    ->orWhereHas('orderRequests.items', fn ($q2) => $q2->where('eu_name_mst', 'like', "%{$search}%"))
                    ->orWhereHas('project', fn ($q2) => $q2->where('eu_name_vi', 'like', "%{$search}%")
                        ->orWhere('eu_name_en', 'like', "%{$search}%")
                        ->orWhere('eu_name_abbr', 'like', "%{$search}%")
                        ->orWhere('eu_tax_code', 'like', "%{$search}%"))
                    ->orWhereIn('sales.id', function ($sub) use ($search) {
                        $sub->select('sor.sale_id')
                            ->from('purchase_order_items as poi')
                            ->join('sale_order_request_items as sori', 'sori.id', '=', 'poi.sale_order_request_item_id')
                            ->join('sale_order_requests as sor', 'sor.id', '=', 'sori.sale_order_request_id')
                            ->where('poi.serial_number', 'like', "%{$search}%");
                    })
                    ->orWhereIn('sales.id', function ($sub) use ($search) {
                        $sub->select('ex.reference_id')
                            ->from('product_items as pi')
                            ->join('exports as ex', 'ex.id', '=', 'pi.export_id')
                            ->where('ex.reference_type', 'sale')
                            ->where('pi.sku', 'like', "%{$search}%");
                    });
            });
        }

        // The filter uses the business/dashboard status shown to users, not
        // the raw `sales.status` field. Raw status alone cannot represent P&L,
        // PO, invoice and export stages, which previously caused empty lists.
        $dashboardStatusFilter = $request->input('status');

        // Filter by type
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->boolean('license_vnet')) {
            $query->where('is_license_vnet', true);
        }
        if ($request->boolean('trade_up')) {
            $query->whereIn('trade_up_matrix', ['correct', 'incorrect']);
        }

        // Filter by project
        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }

        // Filter by customer
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        // Filter by salesperson
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        // Filter by payment term / UNC approval / bank guarantee (SAL-FLT-004)
        if ($request->filled('payment_term_filter')) {
            match ($request->payment_term_filter) {
                'pending_unc' => $query->whereHas('paymentSchedules', fn ($q) => $q->where('status', 'pending_finance')),
                'bank_guarantee' => $query->where('has_bank_guarantee', true),
                'no_bank_guarantee' => $query->where(fn ($q) => $q->where('has_bank_guarantee', false)->orWhereNull('has_bank_guarantee')),
                default => null,
            };
        }

        // Filter by brand / vendor (SAL-FLT-001)
        if ($request->filled('brand')) {
            $brandFilter = $request->brand;
            $query->where(function ($q) use ($brandFilter) {
                $q->whereHas('items.product', fn ($p) => $p->where('brand', $brandFilter))
                  ->orWhereHas('orderRequests.items', fn ($i) => $i->where('vendor', $brandFilter));
            });
        }

        // Search by note
        if ($request->filled('note_search')) {
            $noteSearch = $request->note_search;
            $query->where(function($q) use ($noteSearch) {
                $q->where('note', 'like', "%{$noteSearch}%")
                  ->orWhereHas('orderRequests', function ($q2) use ($noteSearch) {
                      $q2->where('note', 'like', "%{$noteSearch}%");
                  });
            });
        }

        // Filter by specific date range
        if ($request->filled('date_from')) {
            try {
                $dateFrom = \Carbon\Carbon::createFromFormat('d/m/Y', $request->date_from)->startOfDay();
                $query->whereDate('date', '>=', $dateFrom);
            } catch (\Exception $e) {
                // Ignore invalid date format
            }
        }
        if ($request->filled('date_to')) {
            try {
                $dateTo = \Carbon\Carbon::createFromFormat('d/m/Y', $request->date_to)->endOfDay();
                $query->whereDate('date', '<=', $dateTo);
            } catch (\Exception $e) {
                // Ignore invalid date format
            }
        }

        $relations = [
            'project',
            'user',
            'customer',
            'quotation',
            'items.product',
            'paymentSchedules',
            'orderRequests.items.purchaseOrderItems.purchaseOrder:id,code,status,is_hold',
            'purchaseOrders:id,sale_id,code,status,is_hold',
            'exports:id,reference_id,reference_type,status',
            'invoiceRequests:id,sale_id,status',
        ];
        $query->with($relations);

        // Apply Excel table column filters & sorting
        $query = \App\Services\TableColumnFilterService::apply($query, $request, [
            'code' => 'sales.code',
            // Hãng: hãng của sản phẩm trên đơn + hãng khai trên Yêu cầu đặt hàng
            'brand' => function ($q, $op, $val) {
                if ($op === 'sort') {
                    return;
                }
                $has = fn ($w, \Closure $cond) => $w->whereHas('items.product', fn ($p) => $cond($p, 'brand'))
                    ->orWhereHas('orderRequests.items', fn ($i) => $cond($i, 'vendor'));
                $none = fn ($w) => $w->whereDoesntHave('items.product', fn ($p) => $p->whereNotNull('brand')->where('brand', '!=', ''))
                    ->whereDoesntHave('orderRequests.items', fn ($i) => $i->whereNotNull('vendor')->where('vendor', '!=', ''));

                if ($op === 'in') {
                    $values = array_values(array_filter((array) $val, fn ($v) => $v !== '(Trống / N/A)' && $v !== ''));
                    $hasEmpty = count($values) !== count((array) $val);
                    $q->where(function ($sub) use ($values, $hasEmpty, $has, $none) {
                        if ($values) {
                            $sub->where(fn ($w) => $has($w, fn ($x, $col) => $x->whereIn($col, $values)));
                        }
                        if ($hasEmpty) {
                            $sub->orWhere($none);
                        }
                    });
                    return;
                }
                if ($op === 'is_empty') {
                    $q->where($none);
                    return;
                }
                if ($op === 'is_not_empty') {
                    $q->whereNot($none);
                    return;
                }
                $needle = addcslashes(trim((string) $val), '%_');
                if ($needle === '') {
                    return;
                }
                $pattern = match ($op) {
                    'starts_with' => "{$needle}%",
                    'ends_with' => "%{$needle}",
                    'equals' => $needle,
                    default => "%{$needle}%",
                };
                $op === 'not_contains'
                    ? $q->whereNot(fn ($w) => $has($w, fn ($x, $col) => $x->where($col, 'like', $pattern)))
                    : $q->where(fn ($w) => $has($w, fn ($x, $col) => $x->where($col, 'like', $pattern)));
            },
            'eu' => function($q, $op, $val) {
                if ($op === 'sort') {
                    return;
                }
                if ($op === 'in') {
                    $q->where(function($sub) use ($val) {
                        $sub->whereHas('project', fn($p) => $p->whereIn('eu_name_vi', $val)->orWhereIn('eu_name_en', $val)->orWhereIn('eu_name_abbr', $val))
                            ->orWhereHas('orderRequests.items', fn($ori) => $ori->whereIn('eu_name_mst', $val))
                            ->orWhereIn('sales.eu_name', $val);
                    });
                } else {
                    $q->where(function($sub) use ($val) {
                        $sub->whereHas('project', fn($p) => $p->where('eu_name_vi', 'like', "%{$val}%")->orWhere('eu_name_en', 'like', "%{$val}%")->orWhere('eu_name_abbr', 'like', "%{$val}%"))
                            ->orWhereHas('orderRequests.items', fn($ori) => $ori->where('eu_name_mst', 'like', "%{$val}%"))
                            ->orWhere('sales.eu_name', 'like', "%{$val}%");
                    });
                }
            },
            'note' => function($q, $op, $val) {
                if ($op === 'sort') {
                    return;
                }
                // Note = ghi chú đơn bán; đơn chưa có ghi chú thì dùng ghi chú Yêu cầu đặt hàng
                $noteLike = function ($w, $pattern) {
                    $w->where('sales.note', 'like', $pattern)
                        ->orWhere(fn ($x) => $x->where(fn ($e) => $e->whereNull('sales.note')->orWhere('sales.note', ''))
                            ->whereHas('orderRequests', fn ($r) => $r->where('note', 'like', $pattern)));
                };
                $isEmpty = fn ($w) => $w->where(fn ($e) => $e->whereNull('sales.note')->orWhere('sales.note', ''))
                    ->whereDoesntHave('orderRequests', fn ($r) => $r->whereNotNull('note')->where('note', '!=', ''));

                $q->where(function ($sub) use ($op, $val, $noteLike, $isEmpty) {
                    if ($op === 'in') {
                        foreach ((array) $val as $v) {
                            if ($v === '(Trống / N/A)' || $v === '') {
                                $sub->orWhere($isEmpty);
                                continue;
                            }
                            // Giá trị hiển thị đã gộp xuống dòng thành khoảng trắng -> khớp mềm theo từng cụm chữ
                            $pattern = '%' . implode('%', preg_split('/\s+/', addcslashes($v, '%_'))) . '%';
                            $sub->orWhere(fn ($w) => $noteLike($w, $pattern));
                        }
                    } elseif (in_array($op, ['contains', 'equals', 'starts_with', 'ends_with'], true) && $val !== '') {
                        $sub->where(fn ($w) => $noteLike($w, '%' . addcslashes($val, '%_') . '%'));
                    } elseif ($op === 'not_contains' && $val !== '') {
                        $sub->whereNot(fn ($w) => $noteLike($w, '%' . addcslashes($val, '%_') . '%'));
                    } elseif ($op === 'is_empty') {
                        $sub->where($isEmpty);
                    } elseif ($op === 'is_not_empty') {
                        $sub->whereNot($isEmpty);
                    }
                });
            },
            // BS 13: Phân loại SP theo P&L (giá trị lọc là tên hiển thị -> đổi về mã deal_item_type)
            'deal_type' => function ($q, $op, $val) {
                if ($op === 'sort') {
                    return;
                }
                $nameToKey = collect(\App\Models\SaleItem::DEAL_ITEM_TYPES)->mapWithKeys(fn ($info, $key) => [mb_strtolower($info['name']) => $key]);
                $hasType = fn ($w, array $keys) => $w->whereHas('items', fn ($i) => $i->whereIn('deal_item_type', $keys))
                    ->orWhere(fn ($v) => in_array('license_vnet', $keys, true)
                        ? $v->where('sales.is_license_vnet', true)->whereDoesntHave('items', fn ($i) => $i->whereNotNull('deal_item_type')->where('deal_item_type', '!=', ''))
                        : $v->whereRaw('1 = 0'));
                $noType = fn ($w) => $w->whereDoesntHave('items', fn ($i) => $i->whereNotNull('deal_item_type')->where('deal_item_type', '!=', ''))
                    ->where(fn ($v) => $v->whereNull('sales.is_license_vnet')->orWhere('sales.is_license_vnet', false));

                $q->where(function ($sub) use ($op, $val, $nameToKey, $hasType, $noType) {
                    if ($op === 'in') {
                        $keys = [];
                        foreach ((array) $val as $v) {
                            if ($v === '(Trống / N/A)' || $v === '') {
                                $sub->orWhere($noType);
                                continue;
                            }
                            // Ô có nhiều phân loại hiển thị "A, B" -> khớp từng phân loại
                            foreach (preg_split('/\s*,\s*/', $v) as $name) {
                                if ($key = $nameToKey[mb_strtolower($name)] ?? null) {
                                    $keys[] = $key;
                                }
                            }
                        }
                        if ($keys) {
                            $sub->orWhere(fn ($w) => $hasType($w, array_values(array_unique($keys))));
                        }
                    } elseif (in_array($op, ['contains', 'equals', 'starts_with', 'ends_with', 'not_contains'], true) && $val !== '') {
                        $keys = $nameToKey->filter(fn ($key, $name) => str_contains($name, mb_strtolower($val)))->values()->all();
                        $match = fn ($w) => $keys ? $hasType($w, $keys) : $w->whereRaw('1 = 0');
                        $op === 'not_contains' ? $sub->whereNot($match) : $sub->where($match);
                    } elseif ($op === 'is_empty') {
                        $sub->where($noType);
                    } elseif ($op === 'is_not_empty') {
                        $sub->whereNot($noType);
                    }
                });
            },
            'type' => 'sales.type',
            'status' => 'sales.status',
            // Tổng tiền trước thuế (total - vat_amount); cột total_amount không tồn tại nên trước đây lọc/sắp xếp lỗi
            'total_amount' => function ($q, $op, $val1 = '', $val2 = '') {
                $expr = '(sales.total - COALESCE(sales.vat_amount, 0))';
                $num = fn ($v) => (float) preg_replace('/[^\d.-]/', '', (string) $v);
                match ($op) {
                    'sort' => $q->reorder()->orderByRaw($expr . ' ' . (strtolower((string) $val1) === 'asc' ? 'asc' : 'desc')),
                    'in' => $q->whereIn(\DB::raw('ROUND(' . $expr . ')'), array_map($num, (array) $val1)),
                    'gt' => $val1 !== '' ? $q->whereRaw($expr . ' > ?', [$num($val1)]) : null,
                    'gte' => $val1 !== '' ? $q->whereRaw($expr . ' >= ?', [$num($val1)]) : null,
                    'lt' => $val1 !== '' ? $q->whereRaw($expr . ' < ?', [$num($val1)]) : null,
                    'lte' => $val1 !== '' ? $q->whereRaw($expr . ' <= ?', [$num($val1)]) : null,
                    'equals' => $val1 !== '' ? $q->whereRaw('ROUND(' . $expr . ') = ?', [round($num($val1))]) : null,
                    'gt_0' => $q->whereRaw($expr . ' > 0'),
                    'eq_0' => $q->whereRaw('COALESCE(' . $expr . ', 0) = 0'),
                    'between' => ($val1 !== '' && $val2 !== '')
                        ? $q->whereRaw($expr . ' BETWEEN ? AND ?', [min($num($val1), $num($val2)), max($num($val1), $num($val2))]) : null,
                    default => null,
                };
            },
            'margin' => 'sales.margin',
            'date' => 'sales.date',
            'customer' => \App\Services\TableColumnFilterService::relationColumn('customer', 'name'),
            'user' => \App\Services\TableColumnFilterService::relationColumn('user', 'name'),
        ]);

        if (!$request->filled('col_sort') || empty($query->getQuery()->orders)) {
            $isPendingPnlSql = "sales.status = 'pending' AND sales.pl_status = 'pending'";
            $isLevel2Sql = "{$isPendingPnlSql} AND COALESCE(sales.current_approval_level, 0) >= 1";
            $isLevel1Sql = "{$isPendingPnlSql} AND COALESCE(sales.current_approval_level, 0) < 1";
            $isDraftSql = "sales.status = 'pending' AND (sales.pl_status IS NULL OR sales.pl_status IN ('draft', ''))";

            if ($user->hasRole('director')) {
                $query->orderByRaw("CASE WHEN {$isLevel2Sql} THEN 0 WHEN {$isLevel1Sql} THEN 1 WHEN {$isDraftSql} THEN 3 ELSE 2 END ASC");
            } elseif ($user->hasRole('legal_team')) {
                $query->orderByRaw("CASE WHEN {$isLevel1Sql} THEN 0 WHEN {$isLevel2Sql} THEN 1 WHEN {$isDraftSql} THEN 3 ELSE 2 END ASC");
            }
            // Các vai trò khác (Sales...): đơn mới tạo nhất lên đầu, kể cả đơn còn nháp P&L.
            // Chỉ BOD / Legal mới ưu tiên đơn chờ duyệt P&L theo mặc định.
            $query->orderBy('created_at', 'desc');
        }

        // Some filters are action queues rather than a single dashboard state.
        // Keep those in SQL via the model scope; comparing dashboard_status would
        // otherwise make the "waiting for Finance" / "waiting for export" lists
        // appear empty.
        if (in_array($dashboardStatusFilter, ['pending_payment', 'pending_export', 'pending_export_approval', 'bank_guarantee', 'pnl_pending', 'pnl_pending_level1', 'pnl_pending_level2'], true)) {
            $sales = $query->filterByStatus($dashboardStatusFilter)->paginate(10)->withQueryString();
        } elseif ($dashboardStatusFilter) {
            $allSales = $query->get()->filter(fn (Sale $sale) => $sale->dashboard_status === $dashboardStatusFilter)->values();
            $page = max(1, (int) $request->input('page', 1));
            $perPage = 10;
            $sales = new \Illuminate\Pagination\LengthAwarePaginator(
                $allSales->forPage($page, $perPage)->values(),
                $allSales->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $sales = $query->paginate(10)->withQueryString();
        }

        // Load payment transactions cho từng sale (để hiển thị % cọc/thanh toán)
        $saleCodes = $sales->pluck('code')->toArray();
        $paymentTransactions = \App\Models\FinancialTransaction::whereIn('reference_number', $saleCodes)
            ->where('type', 'income')
            ->orderBy('date', 'asc')
            ->get()
            ->groupBy('reference_number');

        // Gắn vào từng sale
        foreach ($sales as $sale) {
            $sale->payment_history = $paymentTransactions->get($sale->code, collect());
        }

        // Keep the project dropdown aligned with the selected Sales PIC.
        // Showing every project made the filter misleading and slow to use.
        $projectOwnerId = $request->input('user_id');
        $selectedProjectId = $request->input('project_id');
        $projects = Project::where(function($q) use ($selectedProjectId) {
                $q->whereHas('sales');
                if ($selectedProjectId) {
                    $q->orWhere('id', $selectedProjectId);
                }
            })
            ->when($projectOwnerId, fn ($projects) => $projects->where('manager_id', $projectOwnerId))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'eu_name_vi']);
        // Optimize: Cache customer & brand dropdowns to avoid full-table scans on every filter/search
        $customers = \Illuminate\Support\Facades\Cache::remember('sales_index_customers', 300, function () {
            return Customer::select('id', 'name')->orderBy('name')->get();
        });
        
        if ($user->can('view_all_sales') || $user->hasAnyRole(['super_admin', 'admin', 'director', 'accountant', 'order_management'])) {
            $salespersons = \App\Models\User::whereHas('sales')
                ->orderBy('name')
                ->get();
        } elseif ($user->hasRole('sales_manager') || $user->leadingGroups()->where('status', 'active')->exists() || $user->can('view_group_sales')) {
            $managedIds = $user->getLeadGroupMemberIds();
            $salespersons = \App\Models\User::whereIn('id', $managedIds)
                ->whereHas('sales')
                ->orderBy('name')
                ->get();
        } else {
            $salespersons = collect();
        }

        $brands = \Illuminate\Support\Facades\Cache::remember('sales_index_brands', 600, function () {
            return collect()
                ->merge(Product::whereNotNull('brand')->where('brand', '!=', '')->distinct()->pluck('brand'))
                ->merge(Supplier::orderBy('name')->pluck('name'))
                ->map(fn ($b) => trim((string) $b))
                ->filter()
                ->unique()
                ->sort()
                ->values();
        });

        return view('sales.index', compact('sales', 'projects', 'customers', 'salespersons', 'brands'));
    }

    /**
     * Show the form for creating a new sale.
     */
    public function create(Request $request)
    {
        $this->authorize('create', Sale::class);

        $customers = Customer::select('id', 'name', 'name_en', 'pos_id', 'tax_code', 'abv_name', 'debt_days', 'payment_terms')->orderBy('name')->get();
        
        // Không load sản phẩm nữa - sẽ dùng AJAX search
        $products = collect();
        
        // Chỉ lấy các dự án mà Sales tạo (manager_id), có tham gia (secondary_manager_id) hoặc liên quan (followers)
        $user = auth()->user();
        $isAdminOrBOD = $user->hasAnyRole(['super_admin', 'admin', 'director']);
        $projectSelectFields = [
            'id', 'code', 'name', 'customer_id', 'status', 'deal_type', 
            'secondary_manager_id', 'manager_id', 'eu_name_vi', 'eu_name_en', 'eu_name_abbr',
            'eu_tax_code', 'address', 'eu_province', 'sn_numbers', 'note', 
            'special_request_type', 'special_request_note'
        ];

        $userProjectsQuery = Project::select($projectSelectFields)
            ->with(['customer:id,name,tax_code,abv_name'])
            ->whereNotIn('status', ['cancelled'])
            ->where(function ($q) use ($user) {
                $q->where('manager_id', $user->id)
                  ->orWhere('secondary_manager_id', $user->id)
                  ->orWhereHas('followers', function ($f) use ($user) {
                      $f->where('users.id', $user->id);
                  });

                if ($user->hasRole('sales_manager') || $user->leadingGroups()->where('status', 'active')->exists()) {
                    $managedIds = $user->getLeadGroupMemberIds();
                    if (!empty($managedIds)) {
                        $q->orWhereIn('manager_id', $managedIds)
                          ->orWhereIn('secondary_manager_id', $managedIds);
                    }
                }
            });

        $userProjects = $userProjectsQuery->orderBy('code', 'desc')->get();

        if ($isAdminOrBOD) {
            $userProjectIds = $userProjects->pluck('id')->toArray();
            $otherProjects = Project::select($projectSelectFields)
                ->with(['customer:id,name,tax_code,abv_name'])
                ->whereNotIn('status', ['cancelled'])
                ->whereNotIn('id', $userProjectIds)
                ->orderBy('code', 'desc')
                ->get();
            $projects = $userProjects->merge($otherProjects);
        } else {
            $otherProjects = collect();
            $projects = $userProjects;
        }

        // Generate sale code
        $code = $this->generateSaleCode();

        // Pre-select project or multiple projects if passed
        $rawProjectIds = $request->input('project_ids', []);
        if (empty($rawProjectIds) && $request->filled('project_id')) {
            $rawProjectIds = [(int)$request->input('project_id')];
        } elseif (is_string($rawProjectIds)) {
            $rawProjectIds = explode(',', $rawProjectIds);
        }
        $projectIds = array_filter(array_map('intval', (array)$rawProjectIds));

        $selectedProjects = !empty($projectIds)
            ? Project::with(['customer', 'vendor', 'collaborateCustomer'])->whereIn('id', $projectIds)->get()
            : collect();

        $clearPartnerEu = $request->boolean('clear_partner_eu');
        $selectedProject = $selectedProjects->first();
        $selectedCustomerId = null;

        if (!$clearPartnerEu && $selectedProject) {
            $effectiveCust = $selectedProject->findOrCreateCustomerFromProject();
            $selectedCustomerId = $effectiveCust?->id;
            // Ensure newly created customer is in the list
            if ($effectiveCust && !$customers->contains('id', $effectiveCust->id)) {
                $customers = Customer::select('id', 'name', 'name_en', 'pos_id', 'tax_code', 'abv_name', 'debt_days', 'payment_terms')->orderBy('name')->get();
            }
        }

        // Multi-currency: load active currencies + today's VND base ID
        $currencies = $this->currencyService->getActiveCurrencies();
        $baseCurrencyId = Currency::getBaseCurrencyId();
        $suppliers = Supplier::select('id', 'code', 'name')->orderByRaw("CASE WHEN name = 'Other' THEN 1 ELSE 0 END, name")->get();
        $paymentTemplates = \App\Models\PaymentTemplate::with('items')->where('is_active', true)->get();

        // Parse BOM data from selected projects if available
        $bomParser = app(BomParserService::class);
        $prefilledProducts = $bomParser->parseFromProjects($selectedProjects);

        // Pre-fill from Held Stock (Inventory) if requested
        if ($request->filled('from_stock_product_id')) {
            $stockProduct = Product::find($request->input('from_stock_product_id'));
            if ($stockProduct) {
                $qty = max(1, (int)$request->input('from_stock_qty', 1));
                $sellingPrice = $stockProduct->calculated_selling_price ?: ($stockProduct->price ?? 0);
                $costPrice = $stockProduct->calculated_cost ?: ($stockProduct->cost ?? 0);
                $prefilledProducts[] = [
                    'product_id' => $stockProduct->id,
                    'name' => $stockProduct->name,
                    'code' => $stockProduct->code,
                    'unit' => $stockProduct->unit ?? 'Cái',
                    'quantity' => $qty,
                    'price' => (float)$sellingPrice,
                    'cost' => (float)$costPrice,
                    'vat' => 8,
                    'warranty_months' => $stockProduct->warranty_months ?? 12,
                    'is_from_stock' => 1,
                    'contractor_tax_enabled' => 0,
                    'cloud_tax_enabled' => 0,
                    'display_text' => '[' . ($stockProduct->code ?? '') . '] ' . ($stockProduct->name ?? ''),
                ];
            }
        }

        // Pre-fill from Borrow Ticket if requested
        if ($request->filled('from_ticket_id')) {
            $ticket = \App\Models\Ticket::with(['items.product'])->find($request->input('from_ticket_id'));
            if ($ticket && $ticket->status !== 'cancelled') {
                foreach ($ticket->items as $tItem) {
                    $prod = $tItem->product;
                    if ($prod) {
                        $sellingPrice = $prod->calculated_selling_price ?: ($prod->price ?? 0);
                        $costPrice = $prod->calculated_cost ?: ($prod->cost ?? 0);
                        $prefilledProducts[] = [
                            'product_id' => $prod->id,
                            'name' => $prod->name,
                            'code' => $prod->code,
                            'unit' => $prod->unit ?? 'Cái',
                            'quantity' => max(1, (int)$tItem->quantity),
                            'price' => (float)$sellingPrice,
                            'cost' => (float)$costPrice,
                            'vat' => 8,
                            'warranty_months' => $prod->warranty_months ?? 12,
                            'is_from_stock' => 1,
                            'contractor_tax_enabled' => 0,
                            'cloud_tax_enabled' => 0,
                            'display_text' => '[' . ($prod->code ?? '') . '] ' . ($prod->name ?? ''),
                        ];
                    }
                }
            }
        }

        $salesUsers = User::orderBy('name')->get();
        $prefilledSecondaryUserId = $selectedProject?->secondary_manager_id;

        return view('sales.create', compact(
            'customers', 'products', 'projects', 'code', 'selectedProject',
            'selectedProjects', 'clearPartnerEu', 'selectedCustomerId',
            'currencies', 'baseCurrencyId', 'suppliers', 'paymentTemplates',
            'prefilledProducts', 'salesUsers', 'prefilledSecondaryUserId',
            'userProjects', 'otherProjects'
        ));
    }

    /**
     * API/AJAX endpoint to parse BOM text or uploaded Excel file into structured products
     */
    public function parseBom(Request $request)
    {
        $projectId = $request->input('project_id');
        $bomParser = app(BomParserService::class);
        $fileName = null;

        if ($request->hasFile('file') || $request->hasFile('bom_file')) {
            $file = $request->file('file') ?? $request->file('bom_file');
            $request->validate([
                'file' => 'nullable|file|mimes:xlsx,xls,csv,txt|max:10240',
                'bom_file' => 'nullable|file|mimes:xlsx,xls,csv,txt|max:10240',
            ]);
            $items = $bomParser->parseSpreadsheetFile($file, $projectId ? (int)$projectId : null);
            $fileName = $file->getClientOriginalName();
        } else {
            $bomText = $request->input('bom_data', '');
            $items = $bomParser->parse($bomText, $projectId ? (int)$projectId : null);
        }

        return response()->json([
            'success' => true,
            'count' => count($items),
            'items' => $items,
            'filename' => $fileName,
        ]);
    }

    /**
     * Download Excel template for quick BOM import
     */
    public function downloadBomTemplate()
    {
        $filename = 'mau_nhap_nhanh_bom_' . date('Y-m-d') . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\BomTemplateExport(), $filename);
    }

    /**
     * Generate unique sale code
     */
    /**
     * Đồng bộ Tên tiếng Anh / POS-ID của Partner (SI) nhập trên đơn về danh mục Khách hàng,
     * để Đăng ký dự án và Yêu cầu đặt hàng dùng cùng dữ liệu.
     */
    private function syncSiInfoToCustomer(?Customer $customer, ?string $nameEn, ?string $posId): void
    {
        if (!$customer) {
            return;
        }
        $updates = [];
        if (($nameEn = trim((string) $nameEn)) !== '' && $nameEn !== (string) $customer->name_en) {
            $updates['name_en'] = $nameEn;
        }
        if (($posId = trim((string) $posId)) !== '' && $posId !== (string) $customer->pos_id) {
            $updates['pos_id'] = $posId;
        }
        if ($updates) {
            $customer->update($updates);
        }
    }

    /**
     * Đồng bộ Tên tiếng Anh (si_name) và POS-ID từ dòng Yêu cầu đặt hàng về Khách hàng của đơn bán.
     */
    private function syncOrderRequestSiToCustomer(Sale $sale, array $items): void
    {
        $customer = $sale->customer;
        if (!$customer) {
            return;
        }
        $syncNameEn = null;
        $syncPosId = null;
        foreach ($items as $item) {
            $siName = trim((string) ($item['si_name'] ?? ''));
            $posId = trim((string) ($item['pos_id'] ?? ''));
            if ($syncNameEn === null && $siName !== '') {
                $syncNameEn = $siName;
            }
            if ($posId !== '' && (strcasecmp($posId, 'New Partner') !== 0 || empty($customer->pos_id))) {
                if ($syncPosId === null || strcasecmp($syncPosId, 'New Partner') === 0) {
                    $syncPosId = $posId;
                }
            }
        }
        $this->syncSiInfoToCustomer($customer, $syncNameEn, $syncPosId);

        // Lưu SI theo đơn (khách là nhà phân phối thì mỗi đơn có SI riêng)
        $saleSi = array_filter([
            'si_name_en' => $syncNameEn,
            'si_pos_id' => $syncPosId,
        ], fn ($v) => $v !== null && $v !== '');
        if ($saleSi) {
            $sale->forceFill($saleSi)->saveQuietly();
        }
    }

    /**
     * Bổ sung thông tin EU nhập trên đơn sang Đăng ký dự án (chỉ điền các trường ĐKDA đang trống).
     */
    private function syncEuToProject($projectId, array $validated): void
    {
        $project = $projectId ? Project::find($projectId) : null;
        if (!$project) {
            return;
        }
        $euName = trim((string) ($validated['eu_name'] ?? ''));
        $updates = array_filter([
            // Tên EU không dấu -> tên tiếng Anh; có dấu -> tên tiếng Việt
            'eu_name_en' => (!$project->eu_name_en && $euName !== '' && !preg_match('/[^\x00-\x7F]/u', $euName)) ? $euName : null,
            'eu_name_vi' => (!$project->eu_name_vi && $euName !== '' && preg_match('/[^\x00-\x7F]/u', $euName)) ? $euName : null,
            'eu_tax_code' => !$project->eu_tax_code ? trim((string) ($validated['eu_tax_code'] ?? '')) : null,
            'address' => !$project->address ? trim((string) ($validated['eu_address'] ?? '')) : null,
        ], fn ($v) => $v !== null && $v !== '');
        if ($updates) {
            $project->update($updates);
        }
    }

    private function generateSaleCode()
    {
        return Sale::generateSaleCode();
    }

    /**
     * Store a newly created sale in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('create', Sale::class);

        // Convert price values from string to numeric (remove formatting)
        $products = $request->input('products', []);
        foreach ($products as $key => $product) {
            if (isset($product['price'])) {
                $products[$key]['price'] = is_numeric($product['price']) ? $product['price'] : preg_replace('/[^0-9]/', '', $product['price']);
            }
        }
        $request->merge(['products' => $products]);

        // Custom validation check for new products and existing products
        foreach ($products as $key => $prod) {
            if (isset($prod['product_id'])) {
                if ($prod['product_id'] === 'new') {
                    if (empty($prod['new_name']) && empty($prod['product_name'])) {
                        return back()->withInput()->withErrors(["products.{$key}.new_name" => "Tên sản phẩm mới không được để trống."]);
                    }
                } else {
                    if (!empty($prod['product_id']) && !\App\Models\Product::where('id', $prod['product_id'])->exists()) {
                        $prodByCode = \App\Models\Product::where('code', $prod['product_id'])->first();
                        if (!$prodByCode && empty($prod['new_name']) && empty($prod['product_name'])) {
                            return back()->withInput()->withErrors(["products.{$key}.product_id" => "Sản phẩm không hợp lệ hoặc không tồn tại."]);
                        }
                    }
                }
            }
        }

        $saleCode = $request->input('code');
        if (empty($saleCode) || Sale::where('code', $saleCode)->exists()) {
            $saleCode = $this->generateSaleCode();
        }
        $request->merge(['code' => $saleCode]);


        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:sales,code'],
            'type' => ['required', 'in:retail,project'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'secondary_user_id' => [
                'nullable',
                'exists:users,id',
                function ($attribute, $value, $fail) {
                    if ($value && (int)$value === (int)auth()->id()) {
                        $fail('Người phụ trách thứ 2 không được trùng với Người tạo đơn.');
                    }
                },
            ],
            'is_license_vnet' => ['nullable', 'boolean'],
            'is_fulfill' => ['nullable', 'boolean'],
            'trade_up_matrix' => ['required', 'in:none,correct,incorrect'],
            'ohf_cost_added' => ['nullable', 'boolean'],
            'customer_id' => ['required', 'exists:customers,id'],
            'contact_id' => ['required', 'exists:contacts,id'],
            'date' => ['required', 'date'],
            'delivery_address' => ['nullable', 'string'],
            // Thông tin EU và SI bắt buộc khi tạo / sửa đơn
            'eu_name' => ['required', 'string', 'max:500'],
            'eu_tax_code' => ['required', 'string', 'max:100'],
            'eu_address' => ['required', 'string', 'max:1000'],
            'si_name_en' => ['required', 'string', 'max:255'],
            'si_pos_id' => ['required', 'string', 'max:100'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vat' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string'],
            'products' => ['required', 'array', 'min:1'],
            'products.*.product_id' => ['required', 'string'],
            'products.*.new_name' => ['nullable', 'string', 'max:2000'],
            'products.*.new_code' => ['nullable', 'string', 'max:' . Product::CODE_MAX_LENGTH],
            'products.*.new_unit' => ['nullable', 'string', 'max:50'],
            'products.*.deal_item_type' => ['nullable', 'string', 'max:50'],
            'products.*.quantity' => ['required', 'integer', 'min:1'],
            'products.*.price' => ['required', 'numeric', 'min:0'],
            'products.*.vat' => ['nullable', 'numeric', 'min:-1'],
            'products.*.project_id' => ['nullable', 'exists:projects,id'],
            'multi_project_confirmed' => ['nullable', 'boolean'],
            'products.*.warranty_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'products.*.contractor_tax_enabled' => ['nullable', 'boolean'],
            'products.*.cloud_tax_enabled' => ['nullable', 'boolean'],
            'products.*.invoice_description' => ['nullable', 'string', 'max:2000'],
            'products.*.is_from_stock' => ['nullable', 'boolean'],
            'expenses' => ['nullable', 'array'],
            'expenses.*.type' => ['nullable', 'string', 'max:100'],
            'expenses.*.input_mode' => ['nullable', 'in:percent,fixed'],
            'expenses.*.percent_value' => ['nullable', 'numeric', 'min:0'],
            'expenses.*.description' => ['nullable', 'string'],
            'expenses.*.amount' => ['nullable', 'numeric'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'exchange_rate' => ['nullable', 'numeric', 'min:0.000001'],
            'payment_terms' => ['nullable', 'array'],
            'payment_terms.*.milestone_name' => ['nullable', 'string', 'max:255'],
            'payment_terms.*.percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_term' => ['nullable', 'string', 'max:1000'],
            'payment_term_type' => ['nullable', 'string', 'max:100'],
            'has_bank_guarantee' => ['nullable', 'boolean'],
            'bank_guarantee_note' => ['nullable', 'string', 'max:1000'],
            'payment_due_date' => ['nullable', 'date'],
            'payment_exception_file' => ['nullable', 'file', 'max:20480'],
        ], [
            'eu_name.required' => 'Vui lòng nhập Tên End-User (EU).',
            'eu_tax_code.required' => 'Vui lòng nhập Mã số thuế End-User (MST).',
            'eu_address.required' => 'Vui lòng nhập Địa chỉ End-User.',
            'si_name_en.required' => 'Vui lòng nhập Tên tiếng Anh của Partner/SI.',
            'si_pos_id.required' => 'Vui lòng nhập POS-ID của Partner/SI (đối tác mới nhập "New Partner").',
            'project_id.exists' => 'Dự án đã chọn không hợp lệ hoặc không tồn tại.',
        ]);

        DB::beginTransaction();
        try {
            $dealFlags = $this->resolveDealFlags($validated, $request);
            $processedProducts = [];
            foreach ($validated['products'] as $item) {
                if (($item['product_id'] ?? '') === 'new') {
                    $newCode = strtoupper(trim($item['new_code'] ?? ''));
                    $newName = trim($item['new_name'] ?? '');
                    $product = null;
                    if (!empty($newCode)) {
                        $product = Product::where('code', $newCode)->first();
                    }
                    if (!$product && !empty($newName)) {
                        $product = Product::where('name', $newName)->first();
                    }
                    $item['product_id'] = $product ? $product->id : null;
                } elseif (!empty($item['product_id']) && !is_numeric($item['product_id'])) {
                    $prodByCode = Product::where('code', $item['product_id'])->first();
                    $item['product_id'] = $prodByCode ? $prodByCode->id : null;
                }
                $processedProducts[] = $item;
            }
            $validated['products'] = $processedProducts;

            $code = $validated['code'];

            $customer = Customer::find($validated['customer_id']);
            $this->syncSiInfoToCustomer($customer, $validated['si_name_en'] ?? null, $validated['si_pos_id'] ?? null);
            $this->syncEuToProject($validated['project_id'] ?? null, $validated);

            // Calculate totals
            $subtotal = 0;
            $totalVatAmount = 0;
            $firstVat = null;
            $allSameVat = true;

            foreach ($validated['products'] as $item) {
                $itemSubtotal = round($item['quantity'] * $item['price'], 2);
                $subtotal += $itemSubtotal;

                // Calculate item VAT amount based on discount
                $itemDiscount = round($itemSubtotal * ($validated['discount'] ?? 0) / 100, 2);
                $itemVat = isset($item['vat']) ? (float)$item['vat'] : 8.0;
                $effectiveVat = $itemVat < 0 ? 0 : $itemVat;
                $itemBaseForVat = $itemSubtotal - $itemDiscount;
                $itemVatAmount = round($itemBaseForVat * $effectiveVat / 100, 2);
                $totalVatAmount += $itemVatAmount;

                if ($firstVat === null) {
                    $firstVat = $itemVat;
                } elseif ($firstVat !== $itemVat) {
                    $allSameVat = false;
                }
            }

            $discountAmount = round($subtotal * ($validated['discount'] ?? 0) / 100, 2);
            $total = round($subtotal - $discountAmount + $totalVatAmount, 2);

            // Determine currency
            $currencyId = $validated['currency_id'] ?? Currency::getBaseCurrencyId();
            $exchangeRate = $validated['exchange_rate'] ?? 1;
            $isForeign = $this->currencyService->isForeignTransaction($currencyId);

            // If foreign currency: total is in foreign, need to convert to VND
            // If VND: total_foreign = total, exchange_rate = 1
            $totalForeign = $total;
            if ($isForeign && $exchangeRate > 1) {
                // total in the form is calculated in foreign currency
                // Convert to VND base
                $total = $this->currencyService->toBase($totalForeign, $exchangeRate);
            }

            $representativeVat = $allSameVat ? ($firstVat ?? 0) : ($firstVat ?? 0);

            if ($paymentTermError = $this->validatePaymentTermPercentages($request->input('payment_terms', []))) {
                return back()->withInput()->with('error', $paymentTermError);
            }

            if ($paymentTermError = $this->validateLargeOrderPaymentTerms($request->input('payment_terms', []), $total)) {
                return back()->withInput()->with('error', $paymentTermError);
            }

            $user = auth()->user();
            $canCustomizePaymentTerms = $user && (
                $user->hasRole('super_admin') || 
                $user->hasRole('admin') || 
                $user->hasRole('director') || 
                $user->hasRole('accountant')
            );

            if (false && !$canCustomizePaymentTerms && (($validated['payment_term_type'] ?? null) === 'custom' || $request->input('milestone_preset') === 'custom')) {
                return back()->withInput()->with('error', 'Tài khoản Sales không có quyền tự tùy chỉnh cấu hình điều khoản thanh toán. Vui lòng chọn điều khoản mẫu cố định.');
            }

            $exceptionFilePath = null;
            $isPaymentException = false;
            if (($validated['payment_term_type'] ?? null) === 'bod_exception' && $request->hasFile('payment_exception_file')) {
                $exceptionFilePath = $request->file('payment_exception_file')->store('payment_exceptions', 'public');
                $isPaymentException = true;
            }

            $secondaryUserId = $request->input('secondary_user_id');
            if (empty($secondaryUserId) && !empty($validated['project_id'])) {
                $projectObj = Project::find($validated['project_id']);
                if ($projectObj && $projectObj->secondary_manager_id && (int)$projectObj->secondary_manager_id !== (int)auth()->id()) {
                    $secondaryUserId = $projectObj->secondary_manager_id;
                }
            }

            // Create sale
            $sale = Sale::create([
                'code' => $code,
                'type' => $validated['type'],
                'project_id' => $validated['project_id'] ?? null,
                'secondary_user_id' => $secondaryUserId ?: null,
                'margin_beneficiary_id' => auth()->id(),
                'primary_margin_percent' => 100.00,
                'secondary_margin_percent' => 0.00,
                ...$dealFlags,
                'customer_id' => $validated['customer_id'],
                'contact_id' => $validated['contact_id'],
                'customer_name' => $customer->name,
                'si_name_en' => trim((string) ($validated['si_name_en'] ?? '')) ?: null,
                'si_pos_id' => trim((string) ($validated['si_pos_id'] ?? '')) ?: null,
                'user_id' => auth()->id(),
                'date' => $validated['date'],
                'delivery_address' => $validated['delivery_address'],
                'eu_name' => $validated['eu_name'] ?? null,
                'eu_tax_code' => $validated['eu_tax_code'] ?? null,
                'eu_address' => $validated['eu_address'] ?? null,
                'subtotal' => $isForeign ? $this->currencyService->toBase($subtotal, $exchangeRate) : $subtotal,
                'discount' => $validated['discount'] ?? 0,
                'vat' => $representativeVat,
                'vat_amount' => $isForeign ? $this->currencyService->toBase($totalVatAmount, $exchangeRate) : $totalVatAmount,
                'total' => $total,
                'cost' => 0,
                'margin' => 0,
                'margin_percent' => 0,
                'paid_amount' => $validated['paid_amount'] ?? 0,
                'debt_amount' => 0,
                'payment_status' => 'unpaid',
                'status' => 'pending',
                'note' => $validated['note'],
                'currency_id' => $currencyId,
                'exchange_rate' => $exchangeRate,
                'total_foreign' => $totalForeign,
                'payment_terms' => $request->input('payment_terms'),
                'payment_term' => $validated['payment_term'] ?? null,
                'payment_term_type' => $validated['payment_term_type'] ?? null,
                'has_bank_guarantee' => $request->boolean('has_bank_guarantee'),
                'bank_guarantee_note' => $request->boolean('has_bank_guarantee') ? ($validated['bank_guarantee_note'] ?? null) : null,
                'payment_due_date' => $validated['payment_due_date'] ?? null,
                'is_payment_exception' => $isPaymentException,
                'payment_exception_file' => $exceptionFilePath,
            ]);

            // Create sale items with cost price and project
            foreach ($validated['products'] as $item) {
                $product = !empty($item['product_id']) ? Product::find($item['product_id']) : null;
                $costPrice = $product ? $product->calculated_cost : (float)($item['cost_price'] ?? 0);
                $quantity = $item['quantity'];

                // Inherit sale-level project_id
                $itemProjectId = $validated['project_id'] ?? null;

                // Get warranty: use input value if provided, otherwise use product default
                $warrantyMonths = isset($item['warranty_months']) && $item['warranty_months'] !== ''
                    ? (int) $item['warranty_months']
                    : ($product ? $product->warranty_months : 0);

                $itemSubtotal = round($quantity * $item['price'], 2);
                $itemDiscount = round($itemSubtotal * ($validated['discount'] ?? 0) / 100, 2);
                $itemVat = isset($item['vat']) ? (float)$item['vat'] : 8.0;
                $effectiveVat = $itemVat < 0 ? 0 : $itemVat;
                $itemBaseForVat = $itemSubtotal - $itemDiscount;
                $itemVatAmount = round($itemBaseForVat * $effectiveVat / 100, 2);

                $productName = $product ? $product->name : ($item['new_name'] ?? $item['product_name'] ?? 'Sản phẩm');

                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product ? $product->id : null,
                    'product_name' => $productName,
                    'project_id' => $itemProjectId,
                    'deal_item_type' => $item['deal_item_type'] ?? null,
                    'quantity' => $quantity,
                    'is_liquidation' => isset($item['is_liquidation']) ? (bool) $item['is_liquidation'] : false,
                    'price' => $item['price'],
                    'cost_price' => $costPrice,
                    'total' => $quantity * $item['price'],
                    'cost_total' => $quantity * $costPrice,
                    'warranty_months' => $warrantyMonths,
                    'warranty_start_date' => $warrantyMonths ? $validated['date'] : null,
                    'contractor_tax_enabled' => isset($item['contractor_tax_enabled']) ? (bool) $item['contractor_tax_enabled'] : false,
                    'cloud_tax_enabled' => isset($item['cloud_tax_enabled']) ? (bool) $item['cloud_tax_enabled'] : false,
                    'vat' => $itemVat,
                    'vat_amount' => $itemVatAmount,
                    'is_from_stock' => !empty($item['is_from_stock']),
                    // Nội dung xuất hóa đơn của dòng (giống mô tả dòng ở Báo giá)
                    'custom_fields' => !empty(trim((string) ($item['invoice_description'] ?? '')))
                        ? ['invoice_description' => trim($item['invoice_description'])]
                        : null,
                ]);
            }

            // Create sale expenses
            if (!empty($validated['expenses'])) {
                $uniqueExpenses = collect($validated['expenses'])
                    ->filter(fn($e) => !empty(trim($e['type'] ?? '')))
                    ->unique(fn($e) => trim($e['type']))
                    ->values();

                foreach ($uniqueExpenses as $expense) {
                    $inputMode = $expense['input_mode'] ?? 'fixed';
                    $amount = $inputMode === 'percent'
                        ? 0
                        : round(floatval($expense['amount'] ?? 0), 2);
                    $percentValue = $inputMode === 'percent'
                        ? round(floatval($expense['percent_value'] ?? 0), 2)
                        : null;

                    SaleExpense::create([
                        'sale_id' => $sale->id,
                        'type' => trim($expense['type']),
                        'input_mode' => $inputMode,
                        'percent_value' => $percentValue,
                        'description' => $expense['description'] ?? '',
                        'amount' => $amount,
                    ]);
                }
            }

            $this->syncOrderExpensesToPnlItems($sale);
            $sale->load(['items', 'expenses']);

            // Calculate margin and debt
            $sale->calculateMargin();
            $sale->updateDebt();
            $sale->save();

            // Xử lý Yêu cầu đặt hàng nếu có
            if ($request->has('order_request_items')) {
                $hasValidItems = collect($request->input('order_request_items'))
                    ->filter(fn($item) => !empty($item['vendor']) && !empty($item['part_number']))
                    ->isNotEmpty();

                if ($hasValidItems) {
                    $orderRequest = \App\Models\SaleOrderRequest::createWithGeneratedCode([
                        'sale_id' => $sale->id,
                        'created_by' => auth()->id(),
                        'note' => $request->input('order_request_note'),
                        'sent_at' => now(),
                        'status' => \App\Models\SaleOrderRequest::STATUS_PENDING_ADMIN,
                    ]);

                    foreach ($request->input('order_request_items') as $item) {
                        if (empty($item['vendor']) || empty($item['part_number'])) continue;
                        \App\Models\SaleOrderRequestItem::create([
                            'sale_order_request_id' => $orderRequest->id,
                            'vendor' => $item['vendor'],
                            'type' => $item['type'],
                            'part_number' => $item['part_number'],
                            'serial_number' => $item['serial_number'] ?? null,
                            'exp_date' => $item['exp_date'] ?? null,
                            'si_name' => $item['si_name'] ?? '',
                            'pos_id' => $item['pos_id'] ?? null,
                            'eu_name_mst' => !empty($item['eu_name']) && !empty($item['mst'])
                                ? trim($item['eu_name']) . ' - ' . trim($item['mst'])
                                : (trim($item['eu_name'] ?? '') ?: trim($item['eu_name_mst'] ?? '')),
                            'address' => $item['address'] ?? null,
                        ]);
                    }

                    // Upload files for order request
                    $this->syncOrderRequestSiToCustomer($sale, $validated['order_request_items'] ?? $request->input('order_request_items', []));

                    if ($request->hasFile('order_request_files')) {
                        foreach ($request->file('order_request_files') as $file) {
                            $path = $file->store('sale-order-requests/' . $orderRequest->id, 'public');
                            \App\Models\SaleOrderRequestAttachment::create([
                                'sale_order_request_id' => $orderRequest->id,
                                'file_name' => $file->getClientOriginalName(),
                                'file_path' => $path,
                                'mime_type' => $file->getMimeType(),
                                'file_size' => $file->getSize(),
                                'uploaded_by' => auth()->id(),
                            ]);
                        }
                    }

                    // Notify PO team
                    $this->notifyPoTeam($sale, $orderRequest);
                }
            }

            // Link all involved projects with this sale order
            $allProjectIds = collect($validated['products'])
                ->pluck('project_id')
                ->push($validated['project_id'] ?? null)
                ->filter()
                ->unique()
                ->values();

            foreach ($allProjectIds as $pId) {
                $p = Project::find($pId);
                if ($p) {
                    if (empty($p->po_code)) {
                        $p->update(['po_code' => $sale->code]);
                    }
                    app(\App\Services\ActivityLogService::class)->log(
                        'updated',
                        $p,
                        ['sale_id' => $sale->id, 'sale_code' => $sale->code, 'changes' => ['po_code' => ['old' => null, 'new' => $sale->code]]],
                        "Đã tạo đơn hàng bán: {$sale->code}"
                    );
                }
            }

            DB::commit();

            if ($sale->secondary_user_id && (int)$sale->secondary_user_id !== (int)auth()->id()) {
                \App\Models\Notification::create([
                    'user_id' => $sale->secondary_user_id,
                    'type' => 'sale_assigned_secondary',
                    'title' => 'Bạn được chỉ định làm P.I.C phụ đơn hàng',
                    'message' => "Bạn vừa được phân công làm người phụ trách thứ 2 (P.I.C phụ) cho đơn hàng [{$sale->code}]",
                    'link' => route('sales.show', $sale->id),
                    'icon' => 'user-plus',
                    'color' => 'blue',
                    'data' => [
                        'sale_id' => $sale->id,
                        'sale_code' => $sale->code,
                    ],
                ]);
            }

            return redirect()->route('sales.show', $sale->id)
                ->with('success', 'Đơn hàng đã được tạo thành công.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * Display the specified sale.
     */
    public function show(Sale $sale)
    {
        // Return 404 instead of 403 if user lacks permission to prevent information disclosure
        if (!auth()->user()->can('view', $sale)) {
            abort(404);
        }

        // BS 13: PO Team xem được toàn bộ đơn hàng bán (quyền xem đã kiểm tra ở SalePolicy::view)

        // Auto sync database status if completed
        if ($sale->dashboard_status === 'completed' && $sale->status !== 'completed') {
            $sale->update(['status' => 'completed']);
        } elseif ($sale->dashboard_status === 'invoiced' && $sale->status === 'approved') {
            $sale->update(['status' => 'shipping']);
        }

        $sale->load(['items.product', 'items.project', 'customer', 'expenses', 'project', 'orderRequests.items', 'orderRequests.attachments', 'user', 'secondaryUser', 'marginBeneficiary', 'paymentExceptionRequests.requester', 'paymentExceptionRequests.decider']);
        $currencies = $this->currencyService->getActiveCurrencies();
        $baseCurrencyId = Currency::getBaseCurrencyId();
        $suppliers = Supplier::select('id', 'code', 'name')->orderByRaw("CASE WHEN name = 'Other' THEN 1 ELSE 0 END, name")->get();
        $paymentTemplates = \App\Models\PaymentTemplate::with('items')->where('is_active', true)->get();
        $salesUsers = User::orderBy('name')->get();

        return view('sales.show', compact('sale', 'currencies', 'baseCurrencyId', 'suppliers', 'paymentTemplates', 'salesUsers'));
    }

    /**
     * Show the form for editing the specified sale.
     */
    public function edit(Sale $sale)
    {
        if ($sale->status === 'cancelled') {
            return redirect()->route('sales.show', $sale)
                ->with('error', 'Đơn hàng đã hủy, không thể chỉnh sửa.');
        }

        if ($sale->isEditLockedByPayment()) {
            return redirect()->route('sales.show', $sale)
                ->with('error', 'Đơn hàng đã có phát sinh thanh toán, không được phép chỉnh sửa thông tin đơn hàng và BOM.');
        }

        if ($sale->isPendingApproval()) {
            return redirect()->route('sales.show', $sale)
                ->with('error', 'Đơn hàng đang chờ duyệt P&L, không được phép chỉnh sửa.');
        }

        if ($sale->pl_status === 'approved' && !auth()->user()->can('editApprovedPnl', $sale)) {
            return redirect()->route('sales.show', $sale)
                ->with('error', 'Đơn hàng đã duyệt P&L, tài khoản không có quyền chỉnh sửa.');
        }

        $this->authorize('update', $sale);

        $sale->load([
            'items.product:id,code,name,description,unit,warranty_months',
            'expenses',
            'customer:id,name,name_en,pos_id,tax_code,abv_name,debt_days,payment_terms',
            'project:id,code,name,customer_id',
            'user',
            'secondaryUser',
            'marginBeneficiary',
        ]);
        $customers = Customer::select('id', 'name', 'name_en', 'pos_id', 'tax_code', 'abv_name', 'debt_days', 'payment_terms')->orderBy('name')->get();
        
        // Không load sản phẩm nữa - sẽ dùng AJAX search như trang create
        $products = collect();
        
        $user = auth()->user();
        $isAdminOrBOD = $user->hasAnyRole(['super_admin', 'admin', 'director']);
        $projectSelectFields = [
            'id', 'code', 'name', 'customer_id', 'status', 'deal_type', 
            'secondary_manager_id', 'manager_id', 'eu_name_vi', 'eu_name_en', 'eu_name_abbr',
            'eu_tax_code', 'address', 'eu_province', 'sn_numbers', 'note', 
            'special_request_type', 'special_request_note'
        ];

        $userProjectsQuery = Project::select($projectSelectFields)
            ->with(['customer:id,name,tax_code,abv_name'])
            ->where(function ($q) use ($sale) {
                $q->whereNotIn('status', ['cancelled']);
                if ($sale->project_id) {
                    $q->orWhere('id', $sale->project_id);
                }
            })
            ->where(function ($q) use ($user, $sale) {
                $q->where('manager_id', $user->id)
                  ->orWhere('secondary_manager_id', $user->id)
                  ->orWhereHas('followers', function ($f) use ($user) {
                      $f->where('users.id', $user->id);
                  });
                if ($sale->project_id) {
                    $q->orWhere('id', $sale->project_id);
                }

                if ($user->hasRole('sales_manager') || $user->leadingGroups()->where('status', 'active')->exists()) {
                    $managedIds = $user->getLeadGroupMemberIds();
                    if (!empty($managedIds)) {
                        $q->orWhereIn('manager_id', $managedIds)
                          ->orWhereIn('secondary_manager_id', $managedIds);
                    }
                }
            });

        $userProjects = $userProjectsQuery->orderBy('code', 'desc')->get();

        if ($isAdminOrBOD) {
            $userProjectIds = $userProjects->pluck('id')->toArray();
            $otherProjects = Project::select($projectSelectFields)
                ->with(['customer:id,name,tax_code,abv_name'])
                ->where(function ($q) use ($sale) {
                    $q->whereNotIn('status', ['cancelled']);
                    if ($sale->project_id) {
                        $q->orWhere('id', $sale->project_id);
                    }
                })
                ->whereNotIn('id', $userProjectIds)
                ->orderBy('code', 'desc')
                ->get();
            $projects = $userProjects->merge($otherProjects);
        } else {
            $otherProjects = collect();
            $projects = $userProjects;
        }

        $currencies = $this->currencyService->getActiveCurrencies();
        $baseCurrencyId = Currency::getBaseCurrencyId();
        $suppliers = Supplier::select('id', 'code', 'name')->orderByRaw("CASE WHEN name = 'Other' THEN 1 ELSE 0 END, name")->get();
        $paymentTemplates = \App\Models\PaymentTemplate::with('items')->where('is_active', true)->get();
        $salesUsers = User::orderBy('name')->get();

        return view('sales.edit', compact(
            'sale', 'customers', 'products', 'projects', 'currencies',
            'baseCurrencyId', 'suppliers', 'paymentTemplates', 'salesUsers',
            'userProjects', 'otherProjects'
        ));
    }

    /**
     * Update the specified sale in storage.
     */
    public function update(Request $request, Sale $sale)
    {
        if ($sale->status === 'cancelled') {
            return redirect()->route('sales.show', $sale)
                ->with('error', 'Đơn hàng đã hủy, không thể chỉnh sửa.');
        }

        if ($sale->isEditLockedByPayment()) {
            return redirect()->route('sales.show', $sale)
                ->with('error', 'Đơn hàng đã có phát sinh thanh toán, không được phép chỉnh sửa thông tin đơn hàng và BOM.');
        }

        if ($sale->pl_status === 'approved' && !auth()->user()->can('editApprovedPnl', $sale)) {
            return redirect()->route('sales.show', $sale)
                ->with('error', 'Đơn hàng đã duyệt P&L, tài khoản không có quyền chỉnh sửa.');
        }

        $this->authorize('update', $sale);

        if ($sale->isPendingApproval()) {
            return back()->with('error', 'Không thể sửa đơn hàng khi đang trong quá trình duyệt P&L.');
        }

        // Convert price values from string to numeric (remove formatting)
        $products = $request->input('products', []);
        foreach ($products as $key => $product) {
            if (isset($product['price'])) {
                $products[$key]['price'] = is_numeric($product['price']) ? $product['price'] : preg_replace('/[^0-9]/', '', $product['price']);
            }
        }
        $request->merge(['products' => $products]);

        // Custom validation check for new products and existing products
        foreach ($products as $key => $prod) {
            if (isset($prod['product_id'])) {
                if ($prod['product_id'] === 'new') {
                    if (empty($prod['new_name']) && empty($prod['product_name'])) {
                        return back()->withInput()->withErrors(["products.{$key}.new_name" => "Tên sản phẩm mới không được để trống."]);
                    }
                } else {
                    if (!empty($prod['product_id']) && !\App\Models\Product::where('id', $prod['product_id'])->exists()) {
                        $prodByCode = \App\Models\Product::where('code', $prod['product_id'])->first();
                        if (!$prodByCode && empty($prod['new_name']) && empty($prod['product_name'])) {
                            return back()->withInput()->withErrors(["products.{$key}.product_id" => "Sản phẩm không hợp lệ hoặc không tồn tại."]);
                        }
                    }
                }
            }
        }


        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('sales')->ignore($sale->id)],
            'type' => ['required', 'in:retail,project'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'secondary_user_id' => [
                'nullable',
                'exists:users,id',
                function ($attribute, $value, $fail) use ($sale) {
                    if ($value && (int)$value === (int)$sale->user_id) {
                        $fail('Người phụ trách thứ 2 không được trùng với Người tạo đơn.');
                    }
                },
            ],
            'is_license_vnet' => ['nullable', 'boolean'],
            'is_fulfill' => ['nullable', 'boolean'],
            'trade_up_matrix' => ['required', 'in:none,correct,incorrect'],
            'ohf_cost_added' => ['nullable', 'boolean'],
            'customer_id' => ['required', 'exists:customers,id'],
            'contact_id' => ['required', 'exists:contacts,id'],
            'date' => ['required', 'date'],
            'delivery_address' => ['nullable', 'string'],
            // Thông tin EU và SI bắt buộc khi tạo / sửa đơn
            'eu_name' => ['required', 'string', 'max:500'],
            'eu_tax_code' => ['required', 'string', 'max:100'],
            'eu_address' => ['required', 'string', 'max:1000'],
            'si_name_en' => ['required', 'string', 'max:255'],
            'si_pos_id' => ['required', 'string', 'max:100'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vat' => ['nullable', 'numeric', 'min:0'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'in:pending,approved,shipping,completed,cancelled'],
            'note' => ['nullable', 'string'],
            'products' => ['required', 'array', 'min:1'],
            'products.*.product_id' => ['required', 'string'],
            'products.*.new_name' => ['nullable', 'string', 'max:2000'],
            'products.*.new_code' => ['nullable', 'string', 'max:' . Product::CODE_MAX_LENGTH],
            'products.*.new_unit' => ['nullable', 'string', 'max:50'],
            'products.*.deal_item_type' => ['nullable', 'string', 'max:50'],
            'products.*.quantity' => ['required', 'integer', 'min:1'],
            'products.*.price' => ['required', 'numeric', 'min:0'],
            'products.*.vat' => ['nullable', 'numeric', 'min:-1'],
            'products.*.project_id' => ['nullable', 'exists:projects,id'],
            'multi_project_confirmed' => ['nullable', 'boolean'],
            'products.*.warranty_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'products.*.contractor_tax_enabled' => ['nullable', 'boolean'],
            'products.*.cloud_tax_enabled' => ['nullable', 'boolean'],
            'products.*.invoice_description' => ['nullable', 'string', 'max:2000'],
            'products.*.is_from_stock' => ['nullable', 'boolean'],
            'expenses' => ['nullable', 'array'],
            'expenses.*.type' => ['nullable', 'string', 'max:100'],
            'expenses.*.input_mode' => ['nullable', 'in:percent,fixed'],
            'expenses.*.percent_value' => ['nullable', 'numeric', 'min:0'],
            'expenses.*.description' => ['nullable', 'string'],
            'expenses.*.amount' => ['nullable', 'numeric'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'exchange_rate' => ['nullable', 'numeric', 'min:0.000001'],
            'payment_terms' => ['nullable', 'array'],
            'payment_terms.*.milestone_name' => ['nullable', 'string', 'max:255'],
            'payment_terms.*.percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_term' => ['nullable', 'string', 'max:1000'],
            'payment_term_type' => ['nullable', 'string', 'max:100'],
            'has_bank_guarantee' => ['nullable', 'boolean'],
            'bank_guarantee_note' => ['nullable', 'string', 'max:1000'],
            'payment_due_date' => ['nullable', 'date'],
            'payment_exception_file' => ['nullable', 'file', 'max:20480'],
        ], [
            'eu_name.required' => 'Vui lòng nhập Tên End-User (EU).',
            'eu_tax_code.required' => 'Vui lòng nhập Mã số thuế End-User (MST).',
            'eu_address.required' => 'Vui lòng nhập Địa chỉ End-User.',
            'si_name_en.required' => 'Vui lòng nhập Tên tiếng Anh của Partner/SI.',
            'si_pos_id.required' => 'Vui lòng nhập POS-ID của Partner/SI (đối tác mới nhập "New Partner").',
            'project_id.exists' => 'Dự án đã chọn không hợp lệ hoặc không tồn tại.',
        ]);

        $oldSecondaryId = $sale->secondary_user_id;

        DB::beginTransaction();
        try {
            $dealFlags = $this->resolveDealFlags($validated, $request);
            $processedProducts = [];
            foreach ($validated['products'] as $item) {
                if (($item['product_id'] ?? '') === 'new') {
                    $newCode = strtoupper(trim($item['new_code'] ?? ''));
                    $newName = trim($item['new_name'] ?? '');
                    $product = null;
                    if (!empty($newCode)) {
                        $product = Product::where('code', $newCode)->first();
                    }
                    if (!$product && !empty($newName)) {
                        $product = Product::where('name', $newName)->first();
                    }
                    $item['product_id'] = $product ? $product->id : null;
                } elseif (!empty($item['product_id']) && !is_numeric($item['product_id'])) {
                    $prodByCode = Product::where('code', $item['product_id'])->first();
                    $item['product_id'] = $prodByCode ? $prodByCode->id : null;
                }
                $processedProducts[] = $item;
            }
            $validated['products'] = $processedProducts;

            $customer = Customer::find($validated['customer_id']);
            $this->syncSiInfoToCustomer($customer, $validated['si_name_en'] ?? null, $validated['si_pos_id'] ?? null);
            $this->syncEuToProject($validated['project_id'] ?? null, $validated);

            // Calculate totals
            $subtotal = 0;
            $totalVatAmount = 0;
            $firstVat = null;
            $allSameVat = true;

            foreach ($validated['products'] as $item) {
                $itemSubtotal = round($item['quantity'] * $item['price'], 2);
                $subtotal += $itemSubtotal;

                $itemDiscount = round($itemSubtotal * ($validated['discount'] ?? 0) / 100, 2);
                $itemVat = isset($item['vat']) ? (float)$item['vat'] : 8.0;
                $effectiveVat = $itemVat < 0 ? 0 : $itemVat;
                $itemBaseForVat = $itemSubtotal - $itemDiscount;
                $itemVatAmount = round($itemBaseForVat * $effectiveVat / 100, 2);
                $totalVatAmount += $itemVatAmount;

                if ($firstVat === null) {
                    $firstVat = $itemVat;
                } elseif ($firstVat !== $itemVat) {
                    $allSameVat = false;
                }
            }

            $discountAmount = round($subtotal * ($validated['discount'] ?? 0) / 100, 2);
            $total = round($subtotal - $discountAmount + $totalVatAmount, 2);

            // Determine currency
            $currencyId = $validated['currency_id'] ?? Currency::getBaseCurrencyId();
            $exchangeRate = $validated['exchange_rate'] ?? 1;
            $isForeign = $this->currencyService->isForeignTransaction($currencyId);

            $totalForeign = $total;
            if ($isForeign && $exchangeRate > 1) {
                $total = $this->currencyService->toBase($totalForeign, $exchangeRate);
            }

            $representativeVat = $allSameVat ? ($firstVat ?? 0) : ($firstVat ?? 0);

            if ($paymentTermError = $this->validatePaymentTermPercentages($request->input('payment_terms', []))) {
                return back()->withInput()->with('error', $paymentTermError);
            }

            if ($paymentTermError = $this->validateLargeOrderPaymentTerms($request->input('payment_terms', []), $total)) {
                return back()->withInput()->with('error', $paymentTermError);
            }

            $user = auth()->user();
            $canCustomizePaymentTerms = $user && (
                $user->hasRole('super_admin') || 
                $user->hasRole('admin') || 
                $user->hasRole('director') || 
                $user->hasRole('accountant')
            );

            if (false && !$canCustomizePaymentTerms && (($validated['payment_term_type'] ?? null) === 'custom' || $request->input('milestone_preset') === 'custom')) {
                return back()->withInput()->with('error', 'Tài khoản Sales không có quyền tự tùy chỉnh cấu hình điều khoản thanh toán. Vui lòng chọn điều khoản mẫu cố định.');
            }

            $isPaymentException = $sale->is_payment_exception;
            $exceptionFilePath = $sale->payment_exception_file;
            $newPaymentTermType = $validated['payment_term_type'] ?? null;
            if ($request->hasFile('payment_exception_file')) {
                $exceptionFilePath = $request->file('payment_exception_file')->store('payment_exceptions', 'public');
                $isPaymentException = true;
            } elseif ($newPaymentTermType === 'bod_exception') {
                $isPaymentException = true;
            } elseif ($sale->is_payment_exception && $newPaymentTermType === $sale->payment_term_type) {
                // BOD đã duyệt ngoại lệ toàn đơn và điều khoản không đổi -> giữ nguyên duyệt khi sửa thông tin khác
            } else {
                $isPaymentException = false;
                $exceptionFilePath = null;
            }

            // Update sale
            $sale->update([
                'code' => $validated['code'],
                'type' => $validated['type'],
                'project_id' => $validated['project_id'] ?? null,
                'secondary_user_id' => $request->has('secondary_user_id') ? ($validated['secondary_user_id'] ? (int)$validated['secondary_user_id'] : null) : $sale->secondary_user_id,
                ...$dealFlags,
                'customer_id' => $validated['customer_id'],
                'contact_id' => $validated['contact_id'],
                'customer_name' => $customer->name,
                'si_name_en' => trim((string) ($validated['si_name_en'] ?? '')) ?: null,
                'si_pos_id' => trim((string) ($validated['si_pos_id'] ?? '')) ?: null,
                'date' => $validated['date'],
                'delivery_address' => $validated['delivery_address'],
                'eu_name' => $validated['eu_name'] ?? null,
                'eu_tax_code' => $validated['eu_tax_code'] ?? null,
                'eu_address' => $validated['eu_address'] ?? null,
                'subtotal' => $isForeign ? $this->currencyService->toBase($subtotal, $exchangeRate) : $subtotal,
                'discount' => $validated['discount'] ?? 0,
                'vat' => $representativeVat,
                'vat_amount' => $isForeign ? $this->currencyService->toBase($totalVatAmount, $exchangeRate) : $totalVatAmount,
                'total' => $total,
                'cost' => $validated['cost'] ?? 0,
                // Form sửa đơn không có ô "đã thanh toán": giữ số đã ghi nhận (đơn đã thanh toán được sửa khi P&L bị trả lại)
                'paid_amount' => $request->filled('paid_amount') ? $validated['paid_amount'] : $sale->paid_amount,
                'status' => $validated['status'] ?? $sale->status,
                'note' => $validated['note'],
                'currency_id' => $currencyId,
                'exchange_rate' => $exchangeRate,
                'total_foreign' => $totalForeign,
                'payment_terms' => $request->input('payment_terms'),
                'payment_term' => $validated['payment_term'] ?? null,
                'payment_term_type' => $validated['payment_term_type'] ?? null,
                'has_bank_guarantee' => $request->boolean('has_bank_guarantee'),
                'bank_guarantee_note' => $request->boolean('has_bank_guarantee') ? ($validated['bank_guarantee_note'] ?? null) : null,
                'payment_due_date' => $validated['payment_due_date'] ?? null,
                'is_payment_exception' => $isPaymentException,
                'payment_exception_file' => $exceptionFilePath,
            ]);

            // 1. Thu thập dữ liệu P&L từ request 'items' (đã thêm các input ẩn trong pnl-tab)
            $requestPnlItems = $request->input('items', []);
            $pnlMap = [];
            foreach ($requestPnlItems as $reqPnl) {
                if (isset($reqPnl['product_id'])) {
                    $pid = $reqPnl['product_id'];
                    if (!isset($pnlMap[$pid])) $pnlMap[$pid] = [];
                    $pnlMap[$pid][] = $reqPnl;
                }
            }

            // 2. Lưu dữ liệu P&L của items cũ để dự phòng trường hợp không có trong request (vd: tab P&L chưa load đủ)
            $oldPnlData = [];
            foreach ($sale->items as $oldItem) {
                $pid = $oldItem->product_id;
                if (!isset($oldPnlData[$pid])) $oldPnlData[$pid] = [];
                $oldPnlData[$pid][] = [
                    'cost_price' => $oldItem->cost_price,
                    'usd_price' => $oldItem->usd_price,
                    'exchange_rate' => $oldItem->exchange_rate,
                    'config_exchange_rate' => $oldItem->config_exchange_rate,
                    'discount_rate' => $oldItem->discount_rate,
                    'import_cost_rate' => $oldItem->import_cost_rate,
                    'estimated_cost_usd' => $oldItem->estimated_cost_usd,
                    'finance_cost_percent' => $oldItem->finance_cost_percent,
                    'overdue_interest_cost' => $oldItem->overdue_interest_cost,
                    'overdue_interest_percent' => $oldItem->overdue_interest_percent,
                    'management_cost_percent' => $oldItem->management_cost_percent,
                    'support_247_cost_percent' => $oldItem->support_247_cost_percent,
                    'other_support_cost' => $oldItem->other_support_cost,
                    'technical_poc_cost' => $oldItem->technical_poc_cost,
                    'technical_poc_percent' => $oldItem->technical_poc_percent,
                    'implementation_cost' => $oldItem->implementation_cost,
                    'implementation_cost_percent' => $oldItem->implementation_cost_percent,
                    'contractor_tax' => $oldItem->contractor_tax,
                    'contractor_tax_percent' => $oldItem->contractor_tax_percent,
                    'cloud_tax' => $oldItem->cloud_tax,
                    'cloud_tax_enabled' => $oldItem->cloud_tax_enabled,
                    'extra_expenses_data' => $oldItem->extra_expenses_data,
                    'custom_fields' => $oldItem->custom_fields,
                    'supplier_id' => $oldItem->supplier_id,
                    'is_service' => $oldItem->is_service,
                ];
            }

            // 3. Map chi phí cũ sang ID chi phí mới
            $oldExpenseTypes = $sale->expenses->pluck('type', 'id')->toArray();
            
            // Update sale expenses (Làm trước để có ID mới)
            $sale->expenses()->delete();
            $newExpensesMap = []; // oldId => newId
            
            if (!empty($validated['expenses'])) {
                $uniqueExpenses = collect($validated['expenses'])
                    ->filter(fn($e) => !empty(trim($e['type'] ?? '')))
                    ->unique(fn($e) => trim($e['type']))
                    ->values();

                foreach ($uniqueExpenses as $expense) {
                    $type = trim($expense['type']);
                    $inputMode = $expense['input_mode'] ?? 'fixed';
                    $amount = $inputMode === 'percent'
                        ? 0
                        : round(floatval($expense['amount'] ?? 0), 2);
                    $percentValue = $inputMode === 'percent'
                        ? round(floatval($expense['percent_value'] ?? 0), 2)
                        : null;

                    $newExp = SaleExpense::create([
                        'sale_id' => $sale->id,
                        'type' => $type,
                        'input_mode' => $inputMode,
                        'percent_value' => $percentValue,
                        'description' => $expense['description'] ?? '',
                        'amount' => $amount,
                    ]);
                    
                    $oldId = array_search($type, $oldExpenseTypes);
                    if ($oldId !== false) {
                        $newExpensesMap[$oldId] = $newExp->id;
                        unset($oldExpenseTypes[$oldId]); // Đã map xong thì xóa đi để tránh trùng
                    }
                }
            }

            // 4. Xóa dữ liệu PNL cũ của các chi phí (Standard) đã bị người dùng xóa
            $newExpenseTypes = array_column($validated['expenses'] ?? [], 'type');
            $activeStandardFields = [];
            $standardExpenseMapping = [
                'Chi phí Tài chính' => ['finance_cost_percent'],
                'Lãi vay phát sinh do nợ quá hạn' => ['overdue_interest_cost', 'overdue_interest_percent'],
                'Chi phí Quản lí, Back Office & kỹ thuật' => ['management_cost_percent'],
                '24x7 Support cost' => ['support_247_cost_percent'],
                'Other Support' => ['other_support_cost'],
                'Technical support/POC' => ['technical_poc_cost', 'technical_poc_percent'],
                'Technical support/POC 30%' => ['technical_poc_cost', 'technical_poc_percent'],
                'Chi phí triển khai hợp đồng' => ['implementation_cost', 'implementation_cost_percent'],
                'Thuế nhà thầu' => ['contractor_tax', 'contractor_tax_percent'],
                'Thuế cloud' => ['cloud_tax'],
            ];
            foreach ($standardExpenseMapping as $type => $fields) {
                if (in_array($type, $newExpenseTypes)) {
                    foreach ($fields as $field) {
                        $activeStandardFields[$field] = true;
                    }
                }
            }
            foreach ($oldPnlData as &$pnlItemsForProduct) {
                foreach ($pnlItemsForProduct as &$pnlItem) {
                    $allStandardFields = [
                        'finance_cost_percent', 'overdue_interest_cost', 'overdue_interest_percent', 
                        'management_cost_percent', 'support_247_cost_percent', 'other_support_cost', 
                        'technical_poc_cost', 'technical_poc_percent', 'implementation_cost', 
                        'implementation_cost_percent', 'contractor_tax', 'contractor_tax_percent',
                        'cloud_tax'
                    ];
                    foreach ($allStandardFields as $field) {
                        if (!isset($activeStandardFields[$field])) {
                            $pnlItem[$field] = null;
                        }
                    }
                }
                unset($pnlItem);
            }
            unset($pnlItemsForProduct);

            // Delete old items and create new ones with cost price and project
            $sale->items()->delete();

            foreach ($validated['products'] as $item) {
                $product = !empty($item['product_id']) ? Product::find($item['product_id']) : null;
                $costPrice = $product ? $product->calculated_cost : (float)($item['cost_price'] ?? 0);
                // Đơn cũ giữ giá: dòng đã có trước đó giữ giá vốn đã lưu, không lấy lại theo bảng giá mới
                $previousCost = (!empty($item['product_id']) && !empty($oldPnlData[$item['product_id']]))
                    ? ($oldPnlData[$item['product_id']][0]['cost_price'] ?? null)
                    : null;
                if ($previousCost !== null && (float) $previousCost > 0) {
                    $costPrice = (float) $previousCost;
                }
                $quantity = $item['quantity'];

                // Inherit sale-level project_id
                $itemProjectId = $validated['project_id'] ?? null;

                // Get warranty: use input value if provided, otherwise use product default
                $warrantyMonths = isset($item['warranty_months']) && $item['warranty_months'] !== ''
                    ? (int) $item['warranty_months']
                    : ($product ? $product->warranty_months : 0);

                // Lấy dữ liệu P&L: Ưu tiên dữ liệu từ form P&L (items[]), sau đó mới tới Data cũ, cuối cùng là mặc định
                $reqPnl = [];
                if (!empty($item['product_id']) && !empty($pnlMap[$item['product_id']])) {
                    $reqPnl = array_shift($pnlMap[$item['product_id']]);
                }

                $oldPnl = [];
                if (!empty($item['product_id']) && !empty($oldPnlData[$item['product_id']])) {
                    $oldPnl = array_shift($oldPnlData[$item['product_id']]);
                }

                // Helper xử lý giá trị NULL/0/NA
                $getVal = function($fieldReq, $fieldOld, $fallback = null, $naField = null) use ($reqPnl, $oldPnl) {
                    // Nếu có flag N/A trong request -> ép về 0
                    if ($naField && isset($reqPnl[$naField]) && $reqPnl[$naField] == '1') {
                        return 0;
                    }
                    if (isset($reqPnl[$fieldReq]) && $reqPnl[$fieldReq] !== '') {
                        return $reqPnl[$fieldReq];
                    }
                    return $oldPnl[$fieldOld] ?? $fallback;
                };

                $getPercentVal = function($fieldReq, $fieldOld, $naField = null) use ($reqPnl, $oldPnl) {
                    // Nếu có flag N/A trong request -> ép về 0
                    if ($naField && isset($reqPnl[$naField]) && $reqPnl[$naField] == '1') {
                        return 0;
                    }
                    if (isset($reqPnl[$fieldReq]) && $reqPnl[$fieldReq] !== '') {
                        return $reqPnl[$fieldReq];
                    }
                    return (isset($oldPnl[$fieldOld]) && $oldPnl[$fieldOld] !== '') ? $oldPnl[$fieldOld] : null;
                };

                $oldExtraData = $oldPnl['extra_expenses_data'] ?? [];
                $newExtraData = [];
                if (is_array($oldExtraData)) {
                    foreach ($oldExtraData as $oldId => $val) {
                        if (isset($newExpensesMap[$oldId])) {
                            $newExtraData[(string) $newExpensesMap[$oldId]] = $val;
                        }
                    }
                }

                $itemSubtotal = round($quantity * $item['price'], 2);
                $itemDiscount = round($itemSubtotal * ($validated['discount'] ?? 0) / 100, 2);
                $itemVat = isset($item['vat']) ? (float)$item['vat'] : 8.0;
                $effectiveVat = $itemVat < 0 ? 0 : $itemVat;
                $itemBaseForVat = $itemSubtotal - $itemDiscount;
                $itemVatAmount = round($itemBaseForVat * $effectiveVat / 100, 2);

                $productName = $product ? $product->name : ($item['new_name'] ?? $item['product_name'] ?? 'Sản phẩm');

                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product ? $product->id : null,
                    'product_name' => $productName,
                    'project_id' => $itemProjectId,
                    'quantity' => $quantity,
                    'is_liquidation' => isset($item['is_liquidation']) ? (bool) $item['is_liquidation'] : false,
                    'price' => $item['price'],
                    'cost_price' => $costPrice,
                    'total' => $quantity * $item['price'],
                    'cost_total' => $quantity * $costPrice,
                    'warranty_months' => $warrantyMonths,
                    'warranty_start_date' => $warrantyMonths ? $validated['date'] : null,
                    'vat' => $itemVat,
                    'vat_amount' => $itemVatAmount,
                    // Khôi phục & Cập nhật dữ liệu P&L
                    'usd_price' => $getVal('usd_price', 'usd_price', 0),
                    'exchange_rate' => $getVal('exchange_rate', 'exchange_rate', ($exchangeRate ?: 1)),
                    'config_exchange_rate' => $oldPnl['config_exchange_rate'] ?? null,
                    'discount_rate' => $getVal('discount_rate', 'discount_rate', 0),
                    'import_cost_rate' => $getVal('import_cost_rate', 'import_cost_rate', 0),
                    'estimated_cost_usd' => $oldPnl['estimated_cost_usd'] ?? 0,
                    'finance_cost_percent' => $getPercentVal('finance_cost_percent', 'finance_cost_percent', 'finance_na'),
                    'overdue_interest_cost' => $getVal('overdue_interest_cost', 'overdue_interest_cost', 0, 'overdue_na'),
                    'overdue_interest_percent' => $getPercentVal('overdue_interest_percent', 'overdue_interest_percent', 'overdue_na'),
                    'management_cost_percent' => $getPercentVal('management_cost_percent', 'management_cost_percent', 'management_na'),
                    'support_247_cost_percent' => $getPercentVal('support_247_cost_percent', 'support_247_cost_percent', 'support_na'),
                    'other_support_cost' => $getPercentVal('other_support_cost', 'other_support_cost', 'other_na'),
                    'technical_poc_cost' => $getVal('technical_poc_cost', 'technical_poc_cost', 0),
                    'technical_poc_percent' => $getPercentVal('technical_poc_percent', 'technical_poc_percent'),
                    'implementation_cost' => $getVal('implementation_cost', 'implementation_cost', 0),
                    'implementation_cost_percent' => $getPercentVal('implementation_cost_percent', 'implementation_cost_percent'),
                    'contractor_tax' => $getVal('contractor_tax', 'contractor_tax', 0),
                    'contractor_tax_percent' => $getPercentVal('contractor_tax_percent', 'contractor_tax_percent'),
                    'extra_expenses_data' => !empty($newExtraData) ? $newExtraData : null,
                    'contractor_tax_enabled' => isset($item['contractor_tax_enabled']) 
                        ? (bool) $item['contractor_tax_enabled'] 
                        : (isset($reqPnl['contractor_tax_enabled']) 
                            ? (bool) $reqPnl['contractor_tax_enabled'] 
                            : (isset($oldPnl['contractor_tax_enabled']) ? (bool) $oldPnl['contractor_tax_enabled'] : false)),
                    'cloud_tax' => $getVal('cloud_tax', 'cloud_tax', 0),
                    'cloud_tax_enabled' => isset($item['cloud_tax_enabled'])
                        ? (bool) $item['cloud_tax_enabled']
                        : (isset($reqPnl['cloud_tax_enabled'])
                            ? (bool) $reqPnl['cloud_tax_enabled']
                            : (isset($oldPnl['cloud_tax_enabled']) ? (bool) $oldPnl['cloud_tax_enabled'] : false)),
                    'supplier_id' => $getVal('supplier_id', 'supplier_id', null),
                    'deal_item_type' => $getVal('deal_item_type', 'deal_item_type', null),
                    'is_service' => (bool)$getVal('is_service', 'is_service', false),
                    'is_from_stock' => !empty($item['is_from_stock']) || (bool)$getVal('is_from_stock', 'is_from_stock', false),
                    'custom_fields' => (function () use ($item, $oldPnl) {
                        $fields = is_array($oldPnl['custom_fields'] ?? null) ? $oldPnl['custom_fields'] : [];
                        if (array_key_exists('invoice_description', $item)) {
                            $desc = trim((string) $item['invoice_description']);
                            if ($desc !== '') {
                                $fields['invoice_description'] = $desc;
                            } else {
                                unset($fields['invoice_description']);
                            }
                        }
                        return $fields ?: null;
                    })(),
                ]);
            }

            $this->syncOrderExpensesToPnlItems($sale);
            $sale->load(['items', 'expenses']);

            // Calculate margin and debt AFTER creating new items
            $sale->calculateMargin();
            $sale->updateDebt();
            $sale->save();

            // Xử lý Yêu cầu đặt hàng nếu có
            if ($request->has('order_request_items')) {
                $hasValidItems = collect($request->input('order_request_items'))
                    ->filter(fn($item) => !empty($item['vendor']) && !empty($item['part_number']))
                    ->isNotEmpty();

                if ($hasValidItems) {
                    // Delete old order request if updating
                    $existingRequest = $sale->orderRequests()->first();
                    // Keep old attachments, only add new ones. Dòng cũ xóa sau khi chuyển liên kết PO.
                    $oldRequestItems = $existingRequest ? $existingRequest->items()->get() : collect();
                    $newRequestItems = collect();

                    $orderRequest = $existingRequest ?? \App\Models\SaleOrderRequest::createWithGeneratedCode([
                        'sale_id' => $sale->id,
                        'created_by' => auth()->id(),
                        'sent_at' => now(),
                    ]);

                    $orderRequest->update([
                        'note' => $request->input('order_request_note'),
                        'status' => \App\Models\SaleOrderRequest::STATUS_PENDING_ADMIN,
                    ]);

                    // Recreate items
                    foreach ($request->input('order_request_items') as $item) {
                        if (empty($item['vendor']) || empty($item['part_number'])) continue;
                        $newRequestItems[] = \App\Models\SaleOrderRequestItem::create([
                            'sale_order_request_id' => $orderRequest->id,
                            'vendor' => $item['vendor'],
                            'type' => $item['type'],
                            'part_number' => $item['part_number'],
                            'serial_number' => $item['serial_number'] ?? null,
                            'exp_date' => $item['exp_date'] ?? null,
                            'si_name' => $item['si_name'] ?? '',
                            'pos_id' => $item['pos_id'] ?? null,
                            'eu_name_mst' => !empty($item['eu_name']) && !empty($item['mst'])
                                ? trim($item['eu_name']) . ' - ' . trim($item['mst'])
                                : (trim($item['eu_name'] ?? '') ?: trim($item['eu_name_mst'] ?? '')),
                            'address' => $item['address'] ?? null,
                        ]);
                    }
                    \App\Models\SaleOrderRequestItem::finishReplacement($orderRequest, $oldRequestItems, collect($newRequestItems));

                    // Upload new files
                    $this->syncOrderRequestSiToCustomer($sale, $validated['order_request_items'] ?? $request->input('order_request_items', []));

                    if ($request->hasFile('order_request_files')) {
                        foreach ($request->file('order_request_files') as $file) {
                            $path = $file->store('sale-order-requests/' . $orderRequest->id, 'public');
                            \App\Models\SaleOrderRequestAttachment::create([
                                'sale_order_request_id' => $orderRequest->id,
                                'file_name' => $file->getClientOriginalName(),
                                'file_path' => $path,
                                'mime_type' => $file->getMimeType(),
                                'file_size' => $file->getSize(),
                                'uploaded_by' => auth()->id(),
                            ]);
                        }
                    }
                }
            }

            // Dòng hàng vừa được tạo lại → nối lại liên kết của Yêu cầu đặt hàng (margin, phân loại SP ở Gom đơn)
            \App\Models\SaleOrderRequestItem::relinkForSale($sale);

            DB::commit();

            $newSecondaryId = $sale->fresh()->secondary_user_id;
            if ($newSecondaryId && (int)$newSecondaryId !== (int)$oldSecondaryId && (int)$newSecondaryId !== (int)auth()->id()) {
                \App\Models\Notification::create([
                    'user_id' => $newSecondaryId,
                    'type' => 'sale_assigned_secondary',
                    'title' => 'Bạn được chỉ định làm P.I.C phụ đơn hàng',
                    'message' => "Bạn vừa được phân công làm người phụ trách thứ 2 (P.I.C phụ) cho đơn hàng [{$sale->code}]",
                    'link' => route('sales.show', $sale->id),
                    'icon' => 'user-plus',
                    'color' => 'blue',
                    'data' => [
                        'sale_id' => $sale->id,
                        'sale_code' => $sale->code,
                    ],
                ]);
            }

            return redirect()->route('sales.show', $sale->id)
                ->with('success', 'Đơn hàng đã được cập nhật thành công.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * Remove the specified sale from storage.
     * Quản trị viên (super_admin, admin) có quyền xóa đơn hàng ở tất cả trạng thái và xóa cascade toàn bộ dữ liệu liên quan.
     */
    public function destroy(Sale $sale, SaleDeletionService $deletionService)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasAnyRole(['super_admin', 'admin']);

        if (!$isAdmin) {
            if ($sale->pl_status === 'approved' && !$user->can('deleteApprovedPnl', $sale)) {
                return back()->with('error', 'Đơn hàng đã duyệt P&L, tài khoản không có quyền xóa.');
            }

            $this->authorize('delete', $sale);

            // Chặn xóa nếu đơn hàng đã phát sinh thanh toán
            if ($sale->hasPayment()) {
                return back()->with('error', 'Không thể xóa đơn hàng đã phát sinh thanh toán.');
            }

            // Chặn xóa nếu đơn hàng đã hoàn tất xuất kho
            if ($sale->exports()->where('status', 'completed')->exists()) {
                return back()->with('error', 'Không thể xóa đơn hàng đã hoàn tất xuất kho.');
            }

            // Chặn xóa nếu đơn hàng đã duyệt hoặc ở các trạng thái sau đó (trừ khi có quyền xóa đơn đã duyệt P&L)
            $canDeleteApprovedPnl = $sale->pl_status === 'approved' && $user->can('deleteApprovedPnl', $sale);
            if ($sale->status !== 'pending' && !$canDeleteApprovedPnl) {
                return back()->with('error', 'Không thể xóa đơn hàng đã duyệt hoặc đang trong quá trình thực hiện.');
            }
        } else {
            $this->authorize('delete', $sale);
        }

        // Đơn đã có PO đặt hãng (chưa hủy): xóa đơn sẽ xóa luôn PO/phiếu nhập (admin) hoặc làm PO mất SO,
        // tạo lại đơn thì hàng bị đặt trùng. Áp dụng cả admin; PO nháp chưa gửi hãng thì cho xóa.
        $activePoCodes = $sale->ownPurchaseOrderItems()
            ->filter(fn ($item) => $item->status !== 'cancelled'
                && !in_array($item->purchaseOrder?->status, ['cancelled', 'draft'], true))
            ->pluck('purchaseOrder.code')
            ->unique()
            ->implode(', ');
        if ($activePoCodes !== '') {
            return back()->with('error', "Không thể xóa đơn {$sale->code}: đã đặt hàng theo PO {$activePoCodes}. Cần sửa đơn thì chỉnh sửa trực tiếp, hoặc hủy PO trước nếu thật sự cần xóa.");
        }

        try {
            $saleCode = $sale->code;
            $deletionService->deleteSaleCascade($sale, $isAdmin);

            return redirect()->route('sales.index')
                ->with('success', $isAdmin
                    ? "Đã xóa toàn bộ đơn hàng bán {$saleCode} và các dữ liệu liên quan (Yêu cầu đặt hàng, Gom đơn, Đặt hàng hãng, Nhập kho, Xuất kho, Tồn kho)."
                    : "Đơn hàng {$saleCode} đã được xóa thành công.");
        } catch (\Exception $e) {
            Log::error('Error deleting sale ' . $sale->id . ': ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            return back()->with('error', 'Có lỗi xảy ra khi xóa đơn hàng: ' . $e->getMessage());
        }
    }

    /**
     * Export sales to Excel
     */
    public function export(Request $request)
    {
        $this->authorize('export', Sale::class);

        $filters = $request->only(['search', 'status', 'type', 'project_id', 'customer_id', 'date_from', 'date_to', 'license_vnet', 'trade_up']);
        $filename = 'don-hang-ban-' . date('Y-m-d') . '.xlsx';

        return Excel::download(new SalesExport($filters), $filename);
    }

    /**
     * Generate PDF/print invoice
     */
    public function generatePdf(Sale $sale, Request $request)
    {
        // Return 404 instead of 403 if user lacks permission
        if (!auth()->user()->can('view', $sale)) {
            abort(404);
        }

        $sale->load('items.product', 'customer', 'expenses', 'project', 'currency');
        
        $isDraft = $request->has('is_draft') || $sale->invoiceRequests()->where('status', 'draft_issued')->exists();

        return view('sales.invoice', compact('sale', 'isDraft'));
    }

    /**
     * Export invoice to Excel (GTGT format)
     */
    public function exportInvoiceExcel(Sale $sale)
    {
        if (!auth()->user()->can('view', $sale)) {
            abort(404);
        }

        $sale->load(['items.product', 'customer', 'expenses', 'project', 'currency']);

        return \Excel::download(
            new SaleInvoiceExport($sale),
            'hoa-don-' . $sale->code . '.xlsx'
        );
    }

    /**
     * Send invoice via email
     */
    public function sendEmail(Sale $sale, Request $request)
    {
        // Return 404 instead of 403 if user lacks permission
        if (!auth()->user()->can('view', $sale)) {
            abort(404);
        }

        if ($sale->status === 'cancelled') {
            return back()->with('error', 'Không thể gửi email cho đơn hàng đã hủy.');
        }

        $sale->load('items', 'customer');

        $toEmail = $request->input('to_email') ?: ($sale->customer->email ?? null);
        if (!$toEmail) {
            return back()->with('error', 'Khách hàng không có email.');
        }

        // Find linked official invoice request file
        $attachmentPath = null;
        $invoiceRequest = \App\Models\InvoiceRequest::where('sale_id', $sale->id)
            ->where('status', 'official_issued')
            ->orderBy('id', 'desc')
            ->first();
        if ($invoiceRequest && $invoiceRequest->official_path) {
            $attachmentPath = $invoiceRequest->official_path;
        }

        try {
            \Mail::to($toEmail)->send(new \App\Mail\SaleInvoiceMail($sale, $attachmentPath));

            return back()->with('success', 'Đã gửi hóa đơn qua email đến ' . $toEmail);
        } catch (\Exception $e) {
            return back()->with('error', 'Không thể gửi email: ' . $e->getMessage());
        }
    }

    /**
     * Send multiple invoices via email
     */
    public function sendBulkEmail(Request $request)
    {
        $this->authorize('export', Sale::class);

        $validated = $request->validate([
            'sale_ids' => ['required', 'array', 'min:1'],
            'sale_ids.*' => ['exists:sales,id'],
        ]);

        $sales = Sale::with(['items', 'customer'])->whereIn('id', $validated['sale_ids'])->get();

        $sent = 0;
        $failed = 0;
        $noEmail = 0;
        $errors = [];

        foreach ($sales as $sale) {
            if (!$sale->customer || !$sale->customer->email) {
                $noEmail++;
                $errors[] = "{$sale->code}: Khách hàng không có email";
                continue;
            }

            try {
                Mail::to($sale->customer->email)->send(new \App\Mail\SaleInvoiceMail($sale));
                $sent++;
            } catch (\Exception $e) {
                $failed++;
                $errors[] = "{$sale->code}: " . $e->getMessage();
            }
        }

        $message = "Đã gửi {$sent} hóa đơn thành công.";
        if ($noEmail > 0) {
            $message .= " {$noEmail} đơn không có email.";
        }
        if ($failed > 0) {
            $message .= " {$failed} đơn gửi thất bại.";
        }

        if ($failed > 0 || $noEmail > 0) {
            return back()->with('warning', $message)->with('bulk_errors', $errors);
        }

        return back()->with('success', $message);
    }

    /**
     * Record payment
     */
    public function recordPayment(Request $request, Sale $sale)
    {
        $this->authorize('update', $sale);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'exchange_rate' => ['nullable', 'numeric', 'min:0.000001'],
            'payment_date' => ['required', 'date'],
            'payment_method' => ['required', 'string'],
            'payment_label' => ['nullable', 'string', 'max:100'],
            'payment_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'note' => ['nullable', 'string'],
            'proof_file' => ['required', 'file', 'max:20480'], // Yêu cầu UNC
        ]);

        if (!$request->hasFile('proof_file')) {
            return back()->with('error', 'Vui lòng tải lên chứng từ UNC.');
        }

        DB::beginTransaction();
        try {
            $amountVnd = $validated['amount'];
            $paymentCurrencyId = $validated['currency_id'] ?? $sale->currency_id;
            $paymentRate = $validated['exchange_rate'] ?? 1;

            $isBase = $paymentCurrencyId == \App\Models\Currency::getBaseCurrencyId();
            $actualAmountVnd = $isBase ? $amountVnd : round($amountVnd * $paymentRate, 0);

            // Tải lên file
            $file = $request->file('proof_file');
            $path = $file->store('payment-proofs/' . $sale->id, 'public');

            // Tìm hoặc tạo Milestone tương ứng
            $label = $validated['payment_label'] ?: 'Khác';
            $schedule = $sale->paymentSchedules()->where('milestone_name', $label)->first();
            if ($schedule && $schedule->status === 'paid') {
                DB::rollBack();
                return back()->with('error', 'Đợt "' . $label . '" đã thu đủ. Vui lòng chọn đợt khác.');
            }

            if (!$schedule) {
                // Tạo một mốc thanh toán ad-hoc nếu không tìm thấy tên phù hợp
                $schedule = $sale->paymentSchedules()->create([
                    'sale_id' => $sale->id,
                    'milestone_name' => $label,
                    'percentage' => $validated['payment_percent'] ?? 0,
                    'amount' => $actualAmountVnd,
                    'trigger_type' => 'MANUAL',
                    'due_base' => 'contract_date',
                    'status' => 'pending_finance',
                    'proof_file_path' => $path,
                ]);
            } else {
                $schedule->status = 'pending_finance';
                $schedule->proof_file_path = $path;
                $schedule->save();
            }

            // Tạo chứng từ PaymentEvidence
            \App\Models\PaymentEvidence::create([
                'schedule_id' => $schedule->id,
                'doc_type' => 'unc',
                'reference_number' => $sale->code,
                'amount' => $actualAmountVnd,
                'file_path' => $path,
                'uploaded_by' => auth()->id(),
                'status' => 'pending',
                'notes' => $validated['note'] ?? null,
            ]);

            // Ghi log phê duyệt thanh toán
            \App\Models\PaymentApprovalLog::create([
                'schedule_id' => $schedule->id,
                'sale_id' => $sale->id,
                'action' => 'proof_uploaded',
                'old_value' => 'pending',
                'new_value' => 'pending_finance',
                'reason' => 'Sales ghi nhận thanh toán kèm UNC qua modal. Ghi chú: ' . ($validated['note'] ?? ''),
                'attachment_path' => $path,
                'performed_by' => auth()->id(),
                'performed_at' => now(),
            ]);

            // Gửi thông báo cho Kế toán / Admin
            $accountants = User::whereHas('roles', function ($q) {
                $q->whereIn('slug', ['accountant', 'admin', 'super_admin']);
            })->get();

            $senderName = auth()->user()->name ?? 'Sales';
            foreach ($accountants as $acc) {
                \App\Models\Notification::create([
                    'user_id' => $acc->id,
                    'type' => 'payment_alert',
                    'title' => 'Yêu cầu xác nhận thanh toán',
                    'message' => "{$senderName} đã upload UNC ghi nhận thanh toán đợt \"" . ($schedule->milestone_name) . "\" của đơn {$sale->code}.",
                    'link' => route('sales.show', $sale->id),
                    'icon' => 'fas fa-file-invoice-dollar',
                    'color' => 'yellow',
                ]);
            }

            DB::commit();
            return back()->with('success', 'Đã tải lên UNC và gửi yêu cầu xác nhận thanh toán đến phòng Tài chính/Kế toán.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Update sale status
     * Auto-creates export when status changes to 'approved'
     */
    public function updateStatus(Request $request, Sale $sale)
    {
        $this->authorize('approve', $sale);

        $validated = $request->validate([
            'status' => ['required', 'in:pending,approved,shipping,completed,cancelled'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'cancellation_reason' => ['nullable', 'string', 'min:10', 'max:1000'],
        ]);

        $oldStatus = $sale->status;
        $newStatus = $validated['status'];

        // Validate status transitions
        $allowedTransitions = [
            'pending' => ['approved', 'cancelled'],
            'approved' => ['shipping', 'cancelled'],
            'shipping' => ['completed'],
            'completed' => [],
            'cancelled' => [],
        ];

        if (!in_array($newStatus, $allowedTransitions[$oldStatus] ?? [])) {
            return back()->with('error', 'Không thể chuyển trạng thái từ "' . $sale->status_label . '" sang trạng thái này.');
        }

        // Once any payment or purchased item has been received, cancellation is not allowed directly
        if ($newStatus === 'cancelled') {
            if (!auth()->user()->hasAnyRole(\App\Models\SaleCancelRequest::REVIEWER_ROLES)) {
                return back()->with('error', 'Sales không thể tự hủy đơn hàng trực tiếp. Vui lòng gửi yêu cầu hủy đơn để BOD duyệt.');
            }
            if ($sale->hasPayment()) {
                return back()->with('error', 'Không thể hủy đơn hàng đã có thanh toán. Vui lòng hoàn tất hoặc xử lý hoàn tiền trước.');
            }

            $hasGoodsReceived = $sale->all_purchase_orders
                ->contains(fn ($purchaseOrder) => in_array($purchaseOrder->status, ['partial_received', 'received'], true));
            if ($hasGoodsReceived) {
                return back()->with('error', 'Không thể hủy đơn hàng đã có hàng về. Vui lòng thực hiện quy trình trả hàng/điều chỉnh kho để đảm bảo tồn kho và công nợ đúng.');
            }
            if ($hasGoodsReceived && !auth()->user()->hasAnyRole(['super_admin', 'admin', 'director'])) {
                abort(403, 'Đơn hàng đã có hàng về chỉ BOD mới được phép hủy.');
            }
            if ($hasGoodsReceived && blank($validated['cancellation_reason'] ?? null)) {
                return back()->with('error', 'Cần nhập lý do hủy đơn đã có hàng về để lưu vết xử lý.');
            }
        }

        // Logic Check: Prevent Shipping/Completed if Export is not completed
        if (in_array($newStatus, ['shipping', 'completed'])) {
            // Check if goods are fully received for procurement-dependent items (only for project sales)
            if ($sale->type !== 'retail' && !$sale->isFullyReceived()) {
                return back()->with('error', "Hàng chưa về đủ theo yêu cầu đặt hàng. Không thể thực hiện giao hàng.");
            }

            $export = $this->saleExportSyncService->getExport($sale);
            
            // Bị vô hiệu hóa: quy trình mới yêu cầu tạo xuất kho thủ công/từng phần
            if (!$export) {
                return back()->with('error', "Đơn hàng chưa có phiếu xuất kho liên kết. Vui lòng thực hiện yêu cầu xuất kho trước.");
            }

            if ($export && $export->status !== 'completed') {
                return back()->with('error', "Không thể giao hàng. Vui lòng duyệt phiếu xuất kho {$export->code} để xác nhận trừ tồn kho trước.");
            }
            
            if (!$export && $newStatus === 'completed') {
                return back()->with('error', "Đơn hàng chưa có phiếu xuất kho liên kết. Vui lòng tạo phiếu xuất kho trước.");
            }
        }

        DB::beginTransaction();
        try {
            $sale->status = $newStatus;
            if ($newStatus === 'cancelled' && filled($validated['cancellation_reason'] ?? null)) {
                $sale->note = trim(($sale->note ? $sale->note . "\n" : '') . '[Hủy đơn - ' . auth()->user()->name . ']: ' . $validated['cancellation_reason']);
            }
            
            // Ngày hóa đơn/công nợ chỉ được Finance ghi khi phát hành hóa đơn
            // chính thức. Không được suy diễn từ trạng thái giao hay hoàn thành.

            $sale->save();

            // Notify purchasing department when sale is approved
            if ($newStatus === 'approved' && $oldStatus === 'pending') {
                $this->notifyPurchasingDepartment($sale);
            }

            // Auto-cancel export/restore stock when sale is cancelled
            if ($newStatus === 'cancelled') {
                try {
                    $this->saleExportSyncService->cancelExportFromSale($sale);
                } catch (\Exception $e) {
                    // Log error but generally we might want to fail the cancellation if stock return fails?
                    // For now, let's just log it to avoid blocking user flow if something minor breaks.
                    // But technically, if stock return fails, we should probably rollback and tell user.
                    // Let's re-throw to trigger rollback in the main catch block.
                    throw new \Exception("Không thể hủy phiếu xuất kho liên quan: " . $e->getMessage());
                }
            }

            DB::commit();

            $statusLabels = [
                'pending' => 'Chờ duyệt',
                'approved' => 'Đã duyệt',
                'shipping' => 'Đang giao hàng',
                'completed' => 'Hoàn thành',
                'cancelled' => 'Đã hủy',
            ];

            return back()->with('success', 'Đã cập nhật trạng thái đơn hàng thành "' . $statusLabels[$newStatus] . '"');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Update secondary PIC (P.I.C phụ) and margin split distribution at any point in sale lifecycle.
     */
    public function updateSecondaryPic(Request $request, Sale $sale)
    {
        $user = auth()->user();
        if (!$user->can('update', $sale) && !$user->hasAnyRole(['admin', 'super_admin', 'director', 'accountant'])) {
            abort(403, 'Bạn không có quyền cập nhật người phụ trách cho đơn hàng này.');
        }

        $validated = $request->validate([
            'secondary_user_id' => [
                'nullable',
                'exists:users,id',
                function ($attribute, $value, $fail) use ($sale) {
                    if ($value && (int)$value === (int)$sale->user_id) {
                        $fail('Người phụ trách thứ 2 không được trùng với Người tạo đơn.');
                    }
                },
            ],
            'margin_beneficiary_id' => ['nullable', 'exists:users,id'],
            'primary_margin_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'secondary_margin_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'split_mode' => ['nullable', 'in:single,percent,primary_100,secondary_100'],
        ], [
            'split_mode.in' => 'Hình thức phân bổ margin không hợp lệ.',
            'secondary_user_id.exists' => 'Nhân viên phụ trách thứ 2 không tồn tại.',
            'primary_margin_percent.numeric' => 'Tỷ lệ margin người chính phải là chữ số.',
            'secondary_margin_percent.numeric' => 'Tỷ lệ margin người phụ phải là chữ số.',
        ]);

        $oldSecondaryId = $sale->secondary_user_id;
        $newSecondaryId = !empty($validated['secondary_user_id']) ? (int)$validated['secondary_user_id'] : null;

        $updateData = [
            'secondary_user_id' => $newSecondaryId,
        ];

        if (!$newSecondaryId) {
            // Reset to 100% primary
            $updateData['margin_beneficiary_id'] = $sale->user_id;
            $updateData['primary_margin_percent'] = 100.00;
            $updateData['secondary_margin_percent'] = 0.00;
        } else {
            $splitMode = $validated['split_mode'] ?? 'primary_100';
            if ($splitMode === 'secondary_100') {
                $updateData['margin_beneficiary_id'] = $newSecondaryId;
                $updateData['primary_margin_percent'] = 0.00;
                $updateData['secondary_margin_percent'] = 100.00;
            } elseif ($splitMode === 'percent') {
                $pPercent = round((float)($validated['primary_margin_percent'] ?? 100), 2);
                $sPercent = round((float)($validated['secondary_margin_percent'] ?? (100 - $pPercent)), 2);
                
                $updateData['primary_margin_percent'] = $pPercent;
                $updateData['secondary_margin_percent'] = $sPercent;
                $updateData['margin_beneficiary_id'] = ($sPercent > $pPercent) ? $newSecondaryId : $sale->user_id;
            } elseif ($splitMode === 'primary_100') {
                $updateData['margin_beneficiary_id'] = $sale->user_id;
                $updateData['primary_margin_percent'] = 100.00;
                $updateData['secondary_margin_percent'] = 0.00;
            } else {
                $beneficiaryId = !empty($validated['margin_beneficiary_id']) ? (int)$validated['margin_beneficiary_id'] : $sale->user_id;
                if ($beneficiaryId === $newSecondaryId) {
                    $updateData['margin_beneficiary_id'] = $newSecondaryId;
                    $updateData['primary_margin_percent'] = 0.00;
                    $updateData['secondary_margin_percent'] = 100.00;
                } else {
                    $updateData['margin_beneficiary_id'] = $sale->user_id;
                    $updateData['primary_margin_percent'] = 100.00;
                    $updateData['secondary_margin_percent'] = 0.00;
                }
            }
        }

        $oldAttributes = [
            'secondary_user_id' => $sale->secondary_user_id,
            'margin_beneficiary_id' => $sale->margin_beneficiary_id,
            'primary_margin_percent' => $sale->primary_margin_percent,
            'secondary_margin_percent' => $sale->secondary_margin_percent,
        ];

        $sale->update($updateData);

        // Also sync to active invoice request if exists
        $invoiceRequest = $sale->invoiceRequests()->latest()->first();
        if ($invoiceRequest) {
            $invoiceRequest->update([
                'secondary_user_id' => $updateData['secondary_user_id'],
                'margin_beneficiary_id' => $updateData['margin_beneficiary_id'],
                'primary_margin_percent' => $updateData['primary_margin_percent'],
                'secondary_margin_percent' => $updateData['secondary_margin_percent'],
            ]);
        }

        $newAttributes = [
            'secondary_user_id' => $sale->secondary_user_id,
            'margin_beneficiary_id' => $sale->margin_beneficiary_id,
            'primary_margin_percent' => $sale->primary_margin_percent,
            'secondary_margin_percent' => $sale->secondary_margin_percent,
        ];

        $oldUser = $oldSecondaryId ? \App\Models\User::find($oldSecondaryId)?->name : 'Chưa có';
        $newUser = $newSecondaryId ? \App\Models\User::find($newSecondaryId)?->name : 'Bỏ chọn';

        app(\App\Services\ActivityLogService::class)->logUpdated(
            $sale,
            $oldAttributes,
            $newAttributes,
            "Cập nhật Người phụ trách thứ 2 (P.I.C phụ) từ '{$oldUser}' sang '{$newUser}' / Phân bổ Margin: {$updateData['primary_margin_percent']}% (Chính) - {$updateData['secondary_margin_percent']}% (Phụ)"
        );

        if ($newSecondaryId && (int)$newSecondaryId !== (int)$oldSecondaryId && (int)$newSecondaryId !== (int)auth()->id()) {
            \App\Models\Notification::create([
                'user_id' => $newSecondaryId,
                'type' => 'sale_assigned_secondary',
                'title' => 'Bạn được chỉ định làm P.I.C phụ đơn hàng',
                'message' => "Bạn vừa được phân công làm người phụ trách thứ 2 (P.I.C phụ) cho đơn hàng [{$sale->code}]",
                'link' => route('sales.show', $sale->id),
                'icon' => 'user-plus',
                'color' => 'blue',
                'data' => [
                    'sale_id' => $sale->id,
                    'sale_code' => $sale->code,
                ],
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Cập nhật Người phụ trách thứ 2 và tỷ lệ Margin thành công!',
                'sale' => $sale->fresh(['user', 'secondaryUser', 'marginBeneficiary']),
            ]);
        }

        return back()->with('success', 'Cập nhật Người phụ trách thứ 2 và tỷ lệ Margin thành công!');
    }

    /**
     * Notify purchasing department when a sale is approved
     */
    private function notifyPurchasingDepartment(Sale $sale): void
    {
        try {
            // Find users with purchase order creation permission
            $purchaseUsers = User::withPermission('create_purchase_orders')->get();

            foreach ($purchaseUsers as $user) {
                // Verify user can view this sale before notifying
                if (!\Illuminate\Support\Facades\Gate::forUser($user)->allows('view', $sale)) {
                    continue;
                }

                Notification::create([
                    'user_id' => $user->id,
                    'type' => 'sale_approved',
                    'title' => 'Đơn bán hàng cần đặt mua',
                    'message' => "Đơn hàng {$sale->code} ({$sale->customer_name}) đã được duyệt. Vui lòng tiến hành đặt hàng với NCC.",
                    'link' => route('sales.show', $sale->id),
                    'icon' => 'fas fa-shopping-cart',
                    'color' => 'blue',
                    'data' => ['sale_id' => $sale->id, 'sale_code' => $sale->code],
                ]);
            }
        } catch (\Exception $e) {
            Log::warning('Failed to notify purchasing: ' . $e->getMessage());
        }
    }

    /**
     * Upload file attachment for a sale
     */
    public function uploadAttachment(Request $request, Sale $sale)
    {
        $this->authorize('update', $sale);

        $request->validate([
            'file' => ['required', 'file', 'max:20480'], // 20MB max
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $file = $request->file('file');
        $path = $file->store('sale-attachments/' . $sale->id, 'public');

        SaleAttachment::create([
            'sale_id' => $sale->id,
            'uploaded_by' => auth()->id(),
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'note' => $request->note,
        ]);

        return back()->with('success', 'Đã tải lên file: ' . $file->getClientOriginalName());
    }

    /**
     * Sales phụ trách / quản lý được quản lý thư bảo lãnh, kể cả khi đơn đã duyệt P&L
     * (thư thường có sau khi ký hợp đồng, lúc đơn đã khóa sửa).
     */
    private function canManageBankGuaranteeLetter(Sale $sale): bool
    {
        $user = auth()->user();

        return $sale->user_id === $user->id
            || ($sale->secondary_user_id && (int) $sale->secondary_user_id === (int) $user->id)
            || $user->hasAnyRole(['sales_manager', 'director', 'admin', 'super_admin']);
    }

    /**
     * Upload thư bảo lãnh — bắt buộc với đơn có bảo lãnh trước khi yêu cầu xuất hóa đơn.
     */
    public function uploadBankGuaranteeLetter(Request $request, Sale $sale)
    {
        if (!$this->canManageBankGuaranteeLetter($sale)) {
            abort(403, 'Chỉ Sales phụ trách đơn hàng hoặc quản lý được tải thư bảo lãnh.');
        }
        if (!$sale->has_bank_guarantee) {
            return back()->with('error', 'Đơn hàng không có bảo lãnh thanh toán.');
        }

        $request->validate([
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['file', 'max:20480'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $names = [];
        foreach ($request->file('files') as $file) {
            SaleAttachment::create([
                'sale_id' => $sale->id,
                'type' => SaleAttachment::TYPE_BANK_GUARANTEE,
                'uploaded_by' => auth()->id(),
                'file_name' => $file->getClientOriginalName(),
                'file_path' => $file->store('sale-attachments/' . $sale->id . '/bank-guarantee', 'public'),
                'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
                'note' => $request->note,
            ]);
            $names[] = $file->getClientOriginalName();
        }

        return back()->with('success', 'Đã tải lên thư bảo lãnh: ' . implode(', ', $names));
    }

    public function deleteBankGuaranteeLetter(Sale $sale, SaleAttachment $attachment)
    {
        if (!$this->canManageBankGuaranteeLetter($sale)) {
            abort(403, 'Chỉ Sales phụ trách đơn hàng hoặc quản lý được xóa thư bảo lãnh.');
        }
        if ($attachment->sale_id !== $sale->id || $attachment->type !== SaleAttachment::TYPE_BANK_GUARANTEE) {
            abort(404);
        }

        Storage::disk('public')->delete($attachment->file_path);
        $attachment->delete();

        return back()->with('success', 'Đã xóa thư bảo lãnh.');
    }

    /**
     * Delete file attachment
     */
    public function deleteAttachment(Sale $sale, SaleAttachment $attachment)
    {
        $this->authorize('update', $sale);

        if ($attachment->sale_id !== $sale->id) {
            abort(404);
        }

        Storage::disk('public')->delete($attachment->file_path);
        $attachment->delete();

        return back()->with('success', 'Đã xóa file đính kèm.');
    }

    /**
     * Download file attachment
     */
    public function downloadAttachment(Sale $sale, SaleAttachment $attachment)
    {
        if (!auth()->user()->can('view', $sale)) {
            abort(404);
        }

        if ($attachment->sale_id !== $sale->id) {
            abort(404);
        }

        return Storage::disk('public')->download($attachment->file_path, $attachment->file_name);
    }

    /**
     * Get linked export for a sale
     */
    /**
     * Get linked export for a sale
     */
    public function getExport(Sale $sale)
    {
        // Return 404 instead of 403 if user lacks permission
        if (!auth()->user()->can('view', $sale)) {
            abort(404);
        }

        $export = $this->saleExportSyncService->getExport($sale);

        if (!$export) {
            return back()->with('error', 'Chưa có phiếu xuất kho liên kết với đơn hàng này.');
        }

        return redirect()->route('exports.show', $export);
    }

    /**
     * Update P&L details for the sale
     */
    public function updatePnL(Request $request, Sale $sale)
    {
        // Decode JSON payload if sent from frontend to prevent max_input_vars limit issues
        if ($request->has('items_json') && is_string($request->input('items_json'))) {
            $decoded = json_decode($request->input('items_json'), true);
            if (is_array($decoded)) {
                $request->merge(['items' => $decoded]);
            }
        }
        if ($request->has('expenses_json') && is_string($request->input('expenses_json'))) {
            $decoded = json_decode($request->input('expenses_json'), true);
            if (is_array($decoded)) {
                $request->merge(['expenses' => $decoded]);
            }
        }
        if ($request->has('new_expenses_json') && is_string($request->input('new_expenses_json'))) {
            $decoded = json_decode($request->input('new_expenses_json'), true);
            if (is_array($decoded)) {
                $request->merge(['new_expenses' => $decoded]);
            }
        }
        if ($request->has('pnl_extra_expenses_json') && is_string($request->input('pnl_extra_expenses_json'))) {
            $decoded = json_decode($request->input('pnl_extra_expenses_json'), true);
            if (is_array($decoded)) {
                $request->merge(['pnl_extra_expenses' => $decoded]);
            }
        }

        \Illuminate\Support\Facades\Log::info('updatePnL called', [
            'sale_id' => $sale->id,
            'user_id' => auth()->id(),
            'request' => $request->all(),
        ]);

        if ($sale->pl_status === 'approved' && !auth()->user()->can('editApprovedPnl', $sale)) {
            return back()->with('error', 'P&L đã được duyệt, bạn không có quyền chỉnh sửa.');
        }

        $this->authorize('editPnl', $sale);

        // Quản trị viên điều chỉnh P&L đã duyệt: giữ nguyên trạng thái duyệt và đồng bộ các chứng từ liên quan
        $isApprovedAdjustment = $sale->pl_status === 'approved';

        if ($sale->pl_status === 'pending') {
            return back()->with('error', 'P&L đang trong quá trình chờ duyệt, không thể chỉnh sửa.');
        }

        $itemsPayload = $request->input('items', []);
        foreach ($itemsPayload as $i => $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach (['technical_poc_percent', 'implementation_cost_percent', 'contractor_tax_percent'] as $pctField) {
                if (array_key_exists($pctField, $row) && $row[$pctField] === '') {
                    $itemsPayload[$i][$pctField] = null;
                }
            }
        }
        $request->merge(['items' => $itemsPayload]);

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'items' => ['required', 'array'],
            'items.*.id' => ['required', 'exists:sale_items,id'],
            'items.*.product_id' => ['nullable', 'exists:products,id'],
            'items.*.supplier_id' => ['nullable', 'exists:suppliers,id'],
            'items.*.is_service' => ['nullable', 'boolean'],
            'items.*.deal_item_type' => ['nullable', 'string', 'max:50'],
            'items.*.product_name' => ['nullable', 'string', 'max:1000'],            'items.*.finance_na' => ['nullable', 'boolean'],
            'items.*.overdue_na' => ['nullable', 'boolean'],
            'items.*.management_na' => ['nullable', 'boolean'],
            'items.*.support_na' => ['nullable', 'boolean'],
            'items.*.other_na' => ['nullable', 'boolean'],
            'items.*.finance_cost_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.overdue_interest_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.overdue_interest_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.management_cost_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.support_247_cost_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.other_support_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.technical_poc_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.technical_poc_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.implementation_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.implementation_cost_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.contractor_tax' => ['nullable', 'numeric', 'min:0'],
            'items.*.contractor_tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.contractor_tax_enabled' => ['nullable', 'boolean'],
            'items.*.cloud_tax' => ['nullable', 'numeric', 'min:0'],
            'items.*.cloud_tax_enabled' => ['nullable', 'boolean'],
            'items.*.usd_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.import_cost_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.estimated_cost_usd' => ['nullable', 'numeric', 'min:0'],
            'items.*.exchange_rate' => ['nullable', 'numeric', 'min:0'],
            'items.*.price' => ['nullable', 'numeric', 'min:0'],
            'items.*.cost_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.cost_total' => ['nullable', 'numeric', 'min:0'],
            'items.*.total' => ['nullable', 'numeric', 'min:0'],
            'expenses' => ['nullable', 'array'],
            'expenses.*.id' => ['nullable', 'exists:sale_expenses,id'],
            'expenses.*.type' => ['nullable', 'string'],
            'expenses.*.input_mode' => ['nullable', 'in:percent,fixed'],
            'expenses.*.percent_value' => ['nullable', 'numeric', 'min:0'],
            'expenses.*.amount' => ['nullable', 'numeric', 'min:0'],
            'expenses.*.description' => ['nullable', 'string'],
            'items.*.extra_expenses_data' => ['nullable', 'array'],
            'items.*.extra_expenses_data.*' => ['nullable', 'numeric', 'min:0'],
            'new_expenses' => ['nullable', 'array'],
            'new_expenses.*.type' => ['nullable', 'string', 'max:200'],
            'new_expenses.*.input_mode' => ['nullable', 'in:percent,fixed'],
            'new_expenses.*.percent_value' => ['nullable', 'numeric', 'min:0'],
            'new_expenses.*.amount' => ['nullable', 'numeric', 'min:0'],
            'new_expenses.*.description' => ['nullable', 'string', 'max:500'],
            'pnl_extra_expenses' => ['nullable', 'array'],
            'pnl_extra_expenses.*.id' => ['required', 'exists:sale_expenses,id'],
            'pnl_extra_expenses.*.input_mode' => ['required', 'in:percent,fixed'],
            'pnl_extra_expenses.*.percent_value' => ['nullable', 'numeric', 'min:0'],
            'pnl_extra_expenses.*.amount' => ['nullable', 'numeric', 'min:0'],
            'pnl_extra_expenses.*.description' => ['nullable', 'string', 'max:500'],
            'pnl_attachments' => ['nullable', 'array'],
            'pnl_attachments.*' => ['file', 'max:20480'],
            'is_license_vnet' => ['nullable', 'boolean'],
            'is_fulfill' => ['nullable', 'boolean'],
            'trade_up_matrix' => ['required', 'in:none,correct,incorrect'],
            'ohf_cost_added' => ['nullable', 'boolean'],
            'payment_term' => ['nullable', 'string', 'max:100'],
            'payment_due_date' => ['nullable', 'date'],
            'has_bank_guarantee' => ['nullable', 'boolean'],
            'bank_guarantee_note' => ['nullable', 'string', 'max:1000'],
            'pnl_adjust_reason' => [$isApprovedAdjustment ? 'required' : 'nullable', 'string', 'max:1000'],
        ], [
            'pnl_adjust_reason.required' => 'Vui lòng nhập lý do điều chỉnh P&L đã duyệt.',
        ]);

        if ($validator->fails()) {
            $errorDetails = [];
            foreach ($validator->errors()->toArray() as $field => $messages) {
                $errorDetails[] = $field . ': ' . implode(', ', $messages);
            }
            $errorMsg = 'Lỗi xác thực dữ liệu: ' . implode('; ', $errorDetails);

            Log::error('Validation failed in updatePnL:', [
                'errors' => $validator->errors()->toArray()
            ]);

            return back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', $errorMsg)
                ->withFragment('pnl');
        }

        $validated = $validator->validated();

        $submitForApproval = $request->input('_submit_for_approval') == '1' && !$isApprovedAdjustment;
        if ($submitForApproval) {
            foreach ($validated['items'] as $itemData) {
                if (empty($itemData['supplier_id']) && empty($itemData['is_service'])) {
                    return back()
                        ->withInput()
                        ->with('error', 'Vui lòng chọn Hãng (Vendor) cho tất cả các sản phẩm trong bảng P&L trước khi gửi duyệt.')
                        ->withFragment('pnl');
                }
                if (empty($itemData['deal_item_type']) && empty($itemData['is_service'])) {
                    return back()
                        ->withInput()
                        ->with('error', 'Vui lòng chọn Phân loại sản phẩm (PLSP) cho tất cả các sản phẩm trong bảng P&L trước khi gửi duyệt.')
                        ->withFragment('pnl');
                }
            }
        }

        // Ảnh chụp dữ liệu P&L trước khi sửa — dùng để đồng bộ chứng từ liên quan khi điều chỉnh P&L đã duyệt
        $oldMarginPercent = (float) ($sale->margin_percent ?? 0);
        $oldItemSnapshots = $isApprovedAdjustment
            ? $sale->items()->get(['id', 'supplier_id', 'usd_price', 'discount_rate', 'price'])->keyBy('id')
            : collect();

        DB::beginTransaction();
        try {
            $dealFlags = $this->resolveDealFlags($validated, $request, $sale->project_id);
            $sale->fill($dealFlags);
            if ($request->has('payment_term')) {
                $sale->payment_term = $validated['payment_term'] ?? null;
            }
            if ($request->has('payment_due_date')) {
                $sale->payment_due_date = $validated['payment_due_date'] ?? null;
            }
            if ($request->has('has_bank_guarantee')) {
                $sale->has_bank_guarantee = $request->boolean('has_bank_guarantee');
                $sale->bank_guarantee_note = $sale->has_bank_guarantee ? ($validated['bank_guarantee_note'] ?? null) : null;
            }

            $pnlConfigRate = $sale->pnlConfigRate();
            $rateDeviations = [];

            foreach ($validated['items'] as $itemData) {
                $item = SaleItem::where('id', $itemData['id'])->where('sale_id', $sale->id)->firstOrFail();

                // Đảm bảo các trường không được NULL (NOT NULL) trong DB luôn có giá trị mặc định an toàn nếu request gửi lên trống hoặc null
                $nonNullFieldsWithDefaults = [
                    'usd_price' => 0,
                    'exchange_rate' => 1,
                    'discount_rate' => 0,
                    'import_cost_rate' => 0,
                    'estimated_cost_usd' => 0,
                    'cost_price' => 0,
                    'total' => 0,
                    'cost_total' => 0,
                    'contractor_tax_enabled' => 0,
                    'cloud_tax_enabled' => 0,
                    'is_service' => 0,
                ];
                // Trường không gửi lên / để trống: GIỮ giá trị đang lưu (không ghi đè về 0 -> tránh mất giá vốn),
                // chỉ dùng mặc định khi dòng hàng cũng chưa có giá trị. Muốn đặt 0 thì nhập rõ số 0.
                foreach ($nonNullFieldsWithDefaults as $field => $defaultVal) {
                    if (!array_key_exists($field, $itemData) || is_null($itemData[$field]) || $itemData[$field] === '') {
                        $itemData[$field] = $item->getRawOriginal($field) ?? $defaultVal;
                    }
                }

                // Dòng hàng (không phải dịch vụ) đang có giá vốn mà request gửi giá vốn = 0 cùng doanh thu > 0:
                // coi là lỗi dữ liệu form (dòng P&L chưa tải đủ), giữ giá vốn cũ.
                if (!(bool) $itemData['is_service'] && (float) $itemData['total'] > 0
                    && (float) $itemData['cost_total'] <= 0 && (float) $item->cost_total > 0
                    && (float) $itemData['cost_price'] <= 0) {
                    \Log::warning("updatePnL: bỏ qua giá vốn = 0 cho sale_item {$item->id} (sale {$sale->code}), giữ giá vốn cũ {$item->cost_total}.");
                    $itemData['cost_price'] = $item->cost_price;
                    $itemData['cost_total'] = $item->cost_total;
                }

                // N/A từ UI thường gửi chuỗi rỗng; ép về giá trị an toàn theo schema DB.
                // - Các cột percent có thể null
                // - Các cột amount dạng decimal NOT NULL phải về 0
                $nullablePercentFields = [
                    'finance_cost_percent' => 'finance_na',
                    'overdue_interest_percent' => 'overdue_na',
                    'management_cost_percent' => 'management_na',
                    'support_247_cost_percent' => 'support_na',
                    'other_support_cost' => 'other_na',
                    'technical_poc_percent' => null,
                    'implementation_cost_percent' => null,
                    'contractor_tax_percent' => null,
                ];
                $nonNullAmountFields = [
                    'overdue_interest_cost' => 'overdue_na',
                    'technical_poc_cost' => null,
                    'implementation_cost' => null,
                    'contractor_tax' => null,
                ];

                foreach ($nullablePercentFields as $field => $naField) {
                    if ($naField && isset($itemData[$naField]) && $itemData[$naField] == '1') {
                        $itemData[$field] = 0;
                    } elseif (array_key_exists($field, $itemData) && $itemData[$field] === '') {
                        $itemData[$field] = null;
                    }
                }
                foreach ($nonNullAmountFields as $field => $naField) {
                    if ($naField && isset($itemData[$naField]) && $itemData[$naField] == '1') {
                        $itemData[$field] = 0;
                    } elseif (!array_key_exists($field, $itemData) || $itemData[$field] === '' || is_null($itemData[$field])) {
                        $itemData[$field] = 0;
                    }
                }

                unset($itemData['id']);

                // Process extra_expenses_data: convert nested array to clean JSON
                if (isset($itemData['extra_expenses_data']) && is_array($itemData['extra_expenses_data'])) {
                    $cleanExtra = [];
                    foreach ($itemData['extra_expenses_data'] as $expenseId => $amount) {
                        $amt = (float) ($amount ?? 0);
                        if ($amt > 0) {
                            $cleanExtra[(string) $expenseId] = $amt;
                        }
                    }
                    $itemData['extra_expenses_data'] = !empty($cleanExtra) ? $cleanExtra : null;
                }

                $itemData['contractor_tax_enabled'] = (bool)($itemData['contractor_tax_enabled'] ?? false);

                // Thuế cloud: luôn tính lại phía server theo giá vốn dòng khi được chọn
                $itemData['cloud_tax_enabled'] = (bool)($itemData['cloud_tax_enabled'] ?? false);
                $itemData['cloud_tax'] = $itemData['cloud_tax_enabled']
                    ? \App\Models\SaleItem::calculateCloudTax((float) ($itemData['cost_total'] ?? $item->cost_total))
                    : 0;

                // Tên hàng hóa sửa trên P&L (nháp / bị trả lại); để trống thì giữ tên cũ
                $newName = trim((string) ($itemData['product_name'] ?? ''));
                if ($newName === '') {
                    unset($itemData['product_name']);
                } else {
                    $itemData['product_name'] = $newName;
                }

                // Chụp tỷ giá chuẩn của dòng; điền khác thì vẫn lưu nhưng báo Kế toán (mỗi lần đổi báo 1 lần)
                $referenceRate = $item->referenceExchangeRate($pnlConfigRate);
                $itemData['config_exchange_rate'] = $referenceRate;
                $newRate = round((float) $itemData['exchange_rate'], 2);
                $alreadyReported = (float) $item->usd_price > 0 && abs($newRate - (float) $item->exchange_rate) < 0.01;
                if ($referenceRate && (float) $itemData['usd_price'] > 0
                    && abs($newRate - $referenceRate) >= 0.01 && !$alreadyReported) {
                    $rateDeviations[] = ($item->product->code ?? $item->product_name) . ': '
                        . \App\Models\ExchangeRatePeriod::formatRate($newRate) . ' (chuẩn ' . \App\Models\ExchangeRatePeriod::formatRate($referenceRate) . ')';
                }

                $item->update($itemData);
            }

            $this->notifyAccountantsOfRateDeviation($sale, $rateDeviations);

            // Xử lý upload file đính kèm P&L
            $this->handlePnlAttachmentsUpload($request, $sale);

            // Simple update for general expenses if provided
            if (isset($validated['expenses'])) {
                foreach ($validated['expenses'] as $expenseData) {
                    if (!empty($expenseData['id'])) {
                        $expense = SaleExpense::where('id', $expenseData['id'])->where('sale_id', $sale->id)->first();
                        if (!$expense) continue;
                        $inputMode = $expenseData['input_mode'] ?? $expense->input_mode ?? 'fixed';
                        $pctVal = (isset($expenseData['percent_value']) && $expenseData['percent_value'] !== '') ? (float) $expenseData['percent_value'] : 0;
                        $amtVal = (isset($expenseData['amount']) && $expenseData['amount'] !== '') ? (float) $expenseData['amount'] : 0;
                        $expense->update([
                            'type' => $expenseData['type'] ?? $expense->type,
                            'input_mode' => $inputMode,
                            'percent_value' => $inputMode === 'percent' ? $pctVal : null,
                            'amount' => $inputMode === 'fixed' ? $amtVal : 0,
                            'description' => $expenseData['description'] ?? ($expense->description ?? ''),
                        ]);
                    }
                }
            }

            // Sync per-item extra expense totals back to sale_expenses.amount
            $sale->load('items');
            if (isset($validated['expenses'])) {
                foreach ($validated['expenses'] as $expenseData) {
                    if (!empty($expenseData['id'])) {
                        $expenseId = $expenseData['id'];
                        $expense = SaleExpense::where('id', $expenseId)->where('sale_id', $sale->id)->first();
                        if ($expense && $expense->input_mode === 'fixed') {
                            // Sum per-item values for this expense
                            $totalFromItems = 0;
                            foreach ($sale->items as $saleItem) {
                                $extraData = $saleItem->extra_expenses_data ?? [];
                                $totalFromItems += (float) ($extraData[(string) $expenseId] ?? 0);
                            }
                            if ($totalFromItems > 0) {
                                $expense->update(['amount' => round($totalFromItems, 2)]);
                            }
                        }
                    }
                }
            }

            $sale->load(['items', 'expenses']);
            $this->syncPnlItemsToOrderExpenses($sale);

            // Xử lý chi phí bổ sung PNL — tạo mới
            $standardTypes = SaleExpense::PNL_STANDARD_TYPES;

            foreach ($validated['new_expenses'] ?? [] as $newExpense) {
                $type = trim($newExpense['type'] ?? '');
                if (empty($type)) continue;

                $inputMode = $newExpense['input_mode'] ?? 'fixed';
                $pctVal = (isset($newExpense['percent_value']) && $newExpense['percent_value'] !== '') ? (float) $newExpense['percent_value'] : 0;
                $amtVal = (isset($newExpense['amount']) && $newExpense['amount'] !== '') ? (float) $newExpense['amount'] : 0;

                $sale->expenses()->create([
                    'type' => $type,
                    'input_mode' => $inputMode,
                    'percent_value' => $inputMode === 'percent' ? $pctVal : null,
                    'amount' => $inputMode === 'fixed' ? $amtVal : 0,
                    'description' => $newExpense['description'] ?? '',
                ]);
            }

            // Xử lý chi phí bổ sung PNL — cập nhật existing
            foreach ($validated['pnl_extra_expenses'] ?? [] as $extraData) {
                $expense = SaleExpense::where('id', $extraData['id'])->where('sale_id', $sale->id)->first();
                if (!$expense) continue;
                // Chỉ cập nhật loại ngoài standard
                if (in_array($expense->type, $standardTypes)) continue;

                $inputMode = $extraData['input_mode'] ?? $expense->input_mode;
                $pctVal = (isset($extraData['percent_value']) && $extraData['percent_value'] !== '') ? (float) $extraData['percent_value'] : 0;
                $amtVal = (isset($extraData['amount']) && $extraData['amount'] !== '') ? (float) $extraData['amount'] : 0;

                $expense->update([
                    'input_mode' => $inputMode,
                    'percent_value' => $inputMode === 'percent' ? $pctVal : null,
                    'amount' => $inputMode === 'fixed' ? $amtVal : 0,
                    'description' => $extraData['description'] ?? ($expense->description ?? ''),
                ]);
            }

            $sale->load('expenses');

            // Đồng bộ trạng thái is_license_vnet cấp đơn hàng dựa trên phân loại sản phẩm
            $sale->is_license_vnet = $sale->items()->where('deal_item_type', 'license_vnet')->exists();

            // Quản trị viên điều chỉnh P&L đã duyệt → giữ trạng thái "Đã duyệt", đồng bộ chứng từ liên quan
            if ($isApprovedAdjustment) {
                $sale->calculateMargin();
                $sale->save();

                $syncSummary = $this->syncApprovedPnlDependents($sale, $oldItemSnapshots);

                $comment = 'Điều chỉnh P&L sau duyệt. Lý do: ' . trim($validated['pnl_adjust_reason'])
                    . sprintf(' | Margin: %s%% → %s%%', number_format($oldMarginPercent, 2), number_format((float) $sale->margin_percent, 2));
                if (!empty($syncSummary)) {
                    $comment .= ' | Đồng bộ: ' . implode('; ', $syncSummary);
                }

                $lastPnlHistory = ApprovalHistory::where('document_type', 'sale_pnl')
                    ->where('document_id', $sale->id)
                    ->whereIn('action', ['approved', 'adjusted'])
                    ->orderByDesc('id')
                    ->first();

                $adjustHistory = ApprovalHistory::create([
                    'document_type' => 'sale_pnl',
                    'document_id'   => $sale->id,
                    'level'         => $lastPnlHistory->level ?? 0,
                    'level_name'    => 'Quản trị viên điều chỉnh',
                    'approver_id'   => auth()->id(),
                    'approver_name' => auth()->user()->name ?? 'Quản trị viên',
                    'action'        => 'adjusted',
                    'comment'       => mb_substr($comment, 0, 2000),
                    'action_at'     => now(),
                ]);

                // File đính kèm tải lên trong lần điều chỉnh này gắn vào bản ghi lịch sử điều chỉnh
                PnlApprovalAttachment::where('sale_id', $sale->id)
                    ->whereNull('approval_history_id')
                    ->update(['approval_history_id' => $adjustHistory->id]);

                DB::commit();

                // Thông báo cho Sales phụ trách đơn hàng
                $recipientIds = array_unique(array_filter([$sale->user_id, $sale->secondary_user_id]));
                foreach ($recipientIds as $recipientId) {
                    if ((int) $recipientId === (int) auth()->id()) {
                        continue;
                    }
                    Notification::create([
                        'user_id' => $recipientId,
                        'type'    => 'pnl_adjusted',
                        'title'   => 'P&L đã duyệt được điều chỉnh',
                        'message' => "P&L của đơn hàng {$sale->code} đã được Quản trị viên " . (auth()->user()->name ?? '') . ' điều chỉnh. Lý do: "' . trim($validated['pnl_adjust_reason']) . '"',
                        'link'    => route('sales.show', $sale->id) . '#pnl',
                        'icon'    => 'fas fa-pen-square',
                        'color'   => 'purple',
                    ]);
                }

                $successMsg = 'Đã điều chỉnh P&L (giữ trạng thái Đã duyệt).';
                if (!empty($syncSummary)) {
                    $successMsg .= ' Đã đồng bộ: ' . implode('; ', $syncSummary) . '.';
                }

                return redirect()->route('sales.show', $sale->id)->with('success', $successMsg)->withFragment('pnl');
            }

            // Nếu có flag gửi duyệt → chuyển thẳng sang quy trình duyệt thay vì lưu nháp
            if ($submitForApproval && in_array($sale->pl_status, [null, '', 'draft', 'rejected', 'need_revision', 'pending'], true)) {
                // Tính margin trước khi gửi duyệt
                $sale->calculateMargin();
                $sale->save();

                // Xóa lịch sử duyệt đang chờ cũ để tránh xung đột
                ApprovalHistory::where('document_type', 'sale_pnl')
                    ->where('document_id', $sale->id)
                    ->where('action', 'pending')
                    ->delete();

                $result = $this->approvalService->submit($sale, 'sale_pnl');

                if ($result['success'] || !str_contains($result['message'] ?? '', 'Lỗi hệ thống')) {
                    $submitComment = trim((string) $request->input('comment', ''));
                    ApprovalHistory::create([
                        'document_type' => 'sale_pnl',
                        'document_id' => $sale->id,
                        'level' => 0,
                        'level_name' => 'Yêu cầu duyệt',
                        'approver_id' => auth()->id(),
                        'approver_name' => auth()->user()->name,
                        'action' => 'submitted',
                        'comment' => $submitComment !== '' ? $submitComment : 'Gửi duyệt P&L',
                        'action_at' => now(),
                    ]);
                    // File đính kèm giữ nguyên approval_history_id = NULL
                    // → hiển thị trong "Hồ sơ đính kèm" khi đang chờ duyệt
                    // → sẽ được gán vào bản ghi lịch sử khi cấp duyệt phê duyệt/từ chối
                }

                if (!$result['success']) {
                    $isSystemError = str_contains($result['message'] ?? '', 'Lỗi hệ thống');
                    if (!$isSystemError) {
                        $sale->update(['pl_status' => 'pending']);
                        DB::commit();
                        return redirect()->route('sales.show', $sale->id)
                            ->with('warning', 'Đã lưu P&L. Chưa cấu hình quy trình duyệt — đã chuyển sang chờ duyệt thủ công.')
                            ->withFragment('pnl');
                    }
                    DB::commit();
                    return back()->with('error', 'Đã lưu P&L nhưng lỗi khi gửi duyệt: ' . $result['message']);
                }

                // Đồng bộ pl_status theo kết quả
                $sale->refresh();
                if (isset($result['auto_approved']) && $result['auto_approved']) {
                    $sale->update([
                        'pl_status'      => 'approved',
                        'pl_approved_at' => now(),
                        'pl_approved_by' => auth()->id(),
                    ]);
                } else {
                    $sale->update(['pl_status' => 'pending']);
                }

                DB::commit();
                return redirect()->route('sales.show', $sale->id)
                    ->with('success', 'Đã lưu và ' . ($result['message'] ?? 'gửi duyệt P&L thành công.'))
                    ->withFragment('pnl');
            }

            // Lưu nháp thông thường hoặc lưu khi đang chờ duyệt.
            // P&L đang "Cần chỉnh sửa"/"Từ chối" giữ nguyên trạng thái (kèm lý do) tới khi Sales gửi duyệt lại.
            if (!in_array($sale->pl_status, ['pending', 'need_revision', 'rejected'], true)) {
                $sale->pl_status = 'draft';
            }
            $sale->calculateMargin();
            $sale->save();

            DB::commit();
            
            // Redirect to same page with hash to stay on P&L tab
            $successMsg = $sale->pl_status === 'pending'
                ? 'Đã cập nhật chi tiết P&L thành công.'
                : 'Đã cập nhật chi tiết P&L. Vui lòng nhấn "Gửi duyệt" để hoàn tất.';
            return redirect()->route('sales.show', $sale->id)->with('success', $successMsg)->withFragment('pnl');
        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('QueryException in updatePnL: ' . $e->getMessage(), [
                'sale_id' => $sale->id,
                'trace' => $e->getTraceAsString(),
            ]);
            $msg = $e->getMessage();
            if (str_contains($msg, '22003') || str_contains($msg, 'Out of range')) {
                return back()->with('error', 'Lỗi: Giá trị nhập vào vượt quá giới hạn cho phép của hệ thống. Vui lòng kiểm tra lại các con số (đặc biệt là phần trăm).')->withFragment('pnl');
            }
            return back()->with('error', 'Lỗi cơ sở dữ liệu khi cập nhật P&L: ' . $msg)->withFragment('pnl');
        } catch (\Exception $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('Exception in updatePnL: ' . $e->getMessage(), [
                'sale_id' => $sale->id,
                'trace' => $e->getTraceAsString(),
            ]);
            return back()->with('error', 'Lỗi khi cập nhật P&L: ' . $e->getMessage())->withFragment('pnl');
        }
    }

    /**
     * Báo Kế toán khi tỷ giá điền trên P&L khác tỷ giá chuẩn của đơn.
     */
    private function notifyAccountantsOfRateDeviation(Sale $sale, array $deviations): void
    {
        if (empty($deviations)) {
            return;
        }

        $lines = implode('; ', array_slice($deviations, 0, 3));
        if (count($deviations) > 3) {
            $lines .= '; và ' . (count($deviations) - 3) . ' dòng khác';
        }

        $accountants = User::whereHas('roles', fn ($q) => $q->where('slug', 'accountant'))
            ->where('id', '!=', auth()->id())
            ->get();
        foreach ($accountants as $accountant) {
            Notification::create([
                'user_id' => $accountant->id,
                'type'    => 'pnl_rate_deviation',
                'title'   => 'Tỷ giá P&L khác tỷ giá cấu hình',
                'message' => (auth()->user()->name ?? 'Sales') . " điền tỷ giá khác trên P&L đơn {$sale->code}: {$lines}.",
                'link'    => route('sales.show', $sale->id) . '#pnl',
                'icon'    => 'fas fa-exclamation-triangle',
                'color'   => 'orange',
            ]);
        }
    }

    /**
     * Delete a PNL extra expense (AJAX) — only non-standard types allowed.
     */
    public function deletePnlExpense(Request $request, Sale $sale, SaleExpense $expense)
    {
        $this->authorize('editPnl', $sale);

        if ($expense->sale_id !== $sale->id) {
            return response()->json(['success' => false, 'message' => 'Chi phí không thuộc đơn hàng này.'], 404);
        }

        $canAdjustApproved = $sale->pl_status === 'approved' && auth()->user()->can('editApprovedPnl', $sale);
        if (!$sale->isPlEditable() && !$canAdjustApproved && !auth()->user()->hasAnyRole(['super_admin', 'sales_manager'])) {
            return response()->json(['success' => false, 'message' => 'P&L hiện không thể chỉnh sửa.'], 403);
        }

        // Cho phép xóa tất cả chi phí (bao gồm cả chi phí tiêu chuẩn) từ PNL

        // Xóa per-item extra_expenses_data cho expense này
        foreach ($sale->items as $item) {
            $extraData = $item->extra_expenses_data ?? [];
            if (isset($extraData[(string) $expense->id])) {
                unset($extraData[(string) $expense->id]);
                $item->update(['extra_expenses_data' => !empty($extraData) ? $extraData : null]);
            }
        }

        $expense->delete();

        // Recalculate margin
        $sale->load(['items', 'expenses']);
        $sale->calculateMargin();
        $sale->save();

        return response()->json(['success' => true, 'message' => 'Đã xóa chi phí.']);
    }

    /**
     * Đồng bộ các chứng từ phụ thuộc sau khi Quản trị viên điều chỉnh P&L đã duyệt.
     * - Yêu cầu đặt hàng (PR): cập nhật Hãng nếu dòng chưa được đặt PO.
     * - PO chưa đặt (draft / pending_approval): cập nhật giá list, discount, đơn giá và tổng PO
     *   (chỉ các dòng còn giữ nguyên giá lấy từ P&L cũ, không ghi đè giá Mua hàng đã tự sửa).
     * - Theo dõi doanh số (sales_revenues): cập nhật ListPrice / Discount / Giá bán.
     * Margin, chi phí đơn hàng và các màn hình đọc trực tiếp từ sale_items tự cập nhật theo.
     *
     * @param \Illuminate\Support\Collection $oldItems snapshot sale_items trước khi sửa, key theo id
     * @return array<string> mô tả ngắn các thay đổi đã đồng bộ
     */
    private function syncApprovedPnlDependents(Sale $sale, \Illuminate\Support\Collection $oldItems): array
    {
        $sale->load('items');

        $isSame = fn ($a, $b) => abs((float) $a - (float) $b) < 0.0001;
        $editablePoStatuses = ['draft', 'pending_approval'];

        $sorUpdated = 0;
        $poItemsUpdated = 0;
        $revenuesUpdated = 0;
        $touchedPoIds = [];
        $lockedPoCodes = [];

        foreach ($sale->items as $item) {
            $old = $oldItems->get($item->id);
            if (!$old) {
                continue;
            }

            $supplierChanged = (int) $old->supplier_id !== (int) $item->supplier_id;
            $priceChanged = !$isSame($old->usd_price, $item->usd_price)
                || !$isSame($old->discount_rate, $item->discount_rate);
            $sellingChanged = !$isSame($old->price, $item->price);

            if (!$supplierChanged && !$priceChanged && !$sellingChanged) {
                continue;
            }

            $sorItems = SaleOrderRequestItem::where('sale_item_id', $item->id)
                ->where(fn ($q) => $q->where('is_cancelled', false)->orWhereNull('is_cancelled'))
                ->with('purchaseOrderItems.purchaseOrder')
                ->get();

            foreach ($sorItems as $sorItem) {
                $activePoItems = $sorItem->purchaseOrderItems
                    ->filter(fn ($poItem) => $poItem->purchaseOrder && $poItem->purchaseOrder->status !== 'cancelled');

                // 1. Hãng trên Yêu cầu đặt hàng — chỉ đổi khi chưa đặt PO và đang theo Hãng cũ của P&L
                if ($supplierChanged && $item->supplier_id && $activePoItems->isEmpty()
                    && (empty($sorItem->vendor_id) || (int) $sorItem->vendor_id === (int) $old->supplier_id)) {
                    $sorItem->update([
                        'vendor_id' => $item->supplier_id,
                        'vendor'    => Supplier::find($item->supplier_id)?->name ?? $sorItem->vendor,
                    ]);
                    $sorUpdated++;
                }

                // 2. Giá trên PO
                if (!$priceChanged) {
                    continue;
                }
                foreach ($activePoItems as $poItem) {
                    $po = $poItem->purchaseOrder;
                    $followsOldPnl = $isSame($poItem->warehouse_unit_price, $old->usd_price)
                        && $isSame($poItem->discount_percent, $old->discount_rate);
                    if (!$followsOldPnl) {
                        continue;
                    }

                    if (!in_array($po->status, $editablePoStatuses, true)) {
                        $lockedPoCodes[$po->id] = $po->code;
                        continue;
                    }

                    $warehousePrice = (float) ($item->usd_price ?? 0);
                    $discountPercent = (float) ($item->discount_rate ?? 0);
                    $unitPrice = round($warehousePrice * (1 - ($discountPercent / 100)), 4);
                    $qty = (float) ($poItem->ordered_quantity ?: $poItem->quantity);

                    $poItem->update([
                        'warehouse_unit_price' => $warehousePrice,
                        'discount_percent'     => $discountPercent,
                        'unit_price'           => $unitPrice,
                        'total'                => round($qty * $unitPrice, 2),
                    ]);
                    $poItemsUpdated++;
                    $touchedPoIds[$po->id] = true;
                }
            }

            // 3. Theo dõi doanh số
            $revenuePayload = ['selling_price' => $item->price];
            if ($item->usd_price > 0) {
                $revenuePayload['list_price'] = $item->usd_price;
            }
            if ($item->discount_rate > 0) {
                $revenuePayload['discount_percent'] = $item->discount_rate;
            }
            $revenuesUpdated += \App\Models\SalesRevenue::where('sale_item_id', $item->id)->update($revenuePayload);
        }

        foreach (array_keys($touchedPoIds) as $poId) {
            $po = PurchaseOrder::with(['items', 'currency'])->find($poId);
            if (!$po) {
                continue;
            }
            $po->calculateTotals();
            $po->updateDebt();
            $po->save();
        }

        $summary = [];
        if ($sorUpdated > 0) {
            $summary[] = "{$sorUpdated} dòng Yêu cầu đặt hàng (Hãng)";
        }
        if ($poItemsUpdated > 0) {
            $summary[] = "{$poItemsUpdated} dòng trên " . count($touchedPoIds) . ' PO chưa đặt';
        }
        if ($revenuesUpdated > 0) {
            $summary[] = "{$revenuesUpdated} dòng Theo dõi doanh số";
        }
        if (!empty($lockedPoCodes)) {
            $summary[] = 'PO đã đặt không tự đổi giá, cần Mua hàng kiểm tra: ' . implode(', ', array_unique($lockedPoCodes));
        }

        return $summary;
    }

    /**
     * Normalize expense type for robust matching (case/diacritics/spacing insensitive).
     */
    private function normalizeExpenseType(?string $type): string
    {
        $normalized = Str::ascii((string) $type);
        $normalized = Str::lower($normalized);
        $normalized = preg_replace('/[^a-z0-9]+/u', '', $normalized) ?? '';

        return $normalized;
    }

    /**
     * Find first sale_expenses row matching any of the given type labels.
     */
    private function findOrderExpenseByTypes(Sale $sale, array $types): ?SaleExpense
    {
        $orderedExpenses = $sale->expenses->sortByDesc('id')->values();

        foreach ($types as $type) {
            $expense = $orderedExpenses->firstWhere('type', $type);
            if ($expense) {
                return $expense;
            }
        }

        $normalizedNeedles = array_map(fn ($type) => $this->normalizeExpenseType($type), $types);
        foreach ($orderedExpenses as $expense) {
            $normalizedExpenseType = $this->normalizeExpenseType($expense->type);
            if (in_array($normalizedExpenseType, $normalizedNeedles, true)) {
                return $expense;
            }
        }

        return null;
    }

    /**
     * Push aggregated P&L item fields into sale_expenses so "Chi phí đơn hàng" stays in sync.
     */
    private function syncPnlItemsToOrderExpenses(Sale $sale): void
    {
        $items = $sale->items;
        if ($items->isEmpty()) {
            return;
        }

        $upsert = function (array $typeKeys, string $defaultType, string $inputMode, ?float $percent, float $amount) use ($sale) {
            $existing = $this->findOrderExpenseByTypes($sale, $typeKeys);
            $type = $existing?->type ?? $defaultType;
            $payload = [
                'input_mode' => $inputMode,
                'percent_value' => $inputMode === 'percent' ? round((float) $percent, 4) : null,
                'amount' => $inputMode === 'fixed' ? round((float) $amount, 2) : 0,
                'description' => $existing?->description ?? '',
            ];
            if ($existing) {
                $existing->update($payload);
            } elseif ($amount > 0 || ($percent !== null && $percent > 0)) {
                SaleExpense::create(array_merge([
                    'sale_id' => $sale->id,
                    'type' => $type,
                ], $payload));
            }
        };

        $syncPercentExpense = function (array $typeKeys, string $defaultType, float $maxPercent) use ($sale, $upsert) {
            $existing = $this->findOrderExpenseByTypes($sale, $typeKeys);

            if ($maxPercent > 0) {
                $upsert($typeKeys, $defaultType, 'percent', $maxPercent, 0);
                return;
            }

            // Không ép fixed -> percent(0) khi lưu nháp P&L.
            if ($existing && ($existing->input_mode ?? 'fixed') === 'fixed') {
                return;
            }

            if (! $existing) {
                return;
            }

            $upsert($typeKeys, $defaultType, 'percent', 0, 0);
        };

        $maxFinance = (float) $items->max(fn ($i) => (float) ($i->finance_cost_percent ?? 0));
        $syncPercentExpense(['Chi phí Tài chính'], 'Chi phí Tài chính', $maxFinance);

        $maxOverdueP = (float) $items->max(fn ($i) => (float) ($i->overdue_interest_percent ?? 0));
        $sumOverdueC = (float) $items->sum(fn ($i) => (float) ($i->overdue_interest_cost ?? 0));
        if ($maxOverdueP > 0) {
            $upsert(['Lãi vay phát sinh do nợ quá hạn'], 'Lãi vay phát sinh do nợ quá hạn', 'percent', $maxOverdueP, 0);
        } else {
            $upsert(['Lãi vay phát sinh do nợ quá hạn'], 'Lãi vay phát sinh do nợ quá hạn', 'fixed', null, $sumOverdueC);
        }

        $maxMgmt = (float) $items->max(fn ($i) => (float) ($i->management_cost_percent ?? 0));
        $syncPercentExpense(['Chi phí Quản lí, Back Office & kỹ thuật'], 'Chi phí Quản lí, Back Office & kỹ thuật', $maxMgmt);

        $max247 = (float) $items->max(fn ($i) => (float) ($i->support_247_cost_percent ?? 0));
        $syncPercentExpense(['24x7 Support cost'], '24x7 Support cost', $max247);

        $maxOther = (float) $items->max(fn ($i) => (float) ($i->other_support_cost ?? 0));
        $syncPercentExpense(['Other Support'], 'Other Support', $maxOther);

        $maxPocP = (float) $items->max(fn ($i) => (float) ($i->technical_poc_percent ?? 0));
        $sumPoc = (float) $items->sum(fn ($i) => (float) ($i->technical_poc_cost ?? 0));
        $pocExisting = $this->findOrderExpenseByTypes($sale, ['Technical support/POC 30%', 'Technical support/POC']);
        $pocType = $pocExisting?->type ?? 'Technical support/POC 30%';
        if ($maxPocP > 0) {
            $upsert(['Technical support/POC 30%', 'Technical support/POC'], $pocType, 'percent', $maxPocP, 0);
        } else {
            $upsert(['Technical support/POC 30%', 'Technical support/POC'], $pocType, 'fixed', null, $sumPoc);
        }

        $maxImplP = (float) $items->max(fn ($i) => (float) ($i->implementation_cost_percent ?? 0));
        $sumImpl = (float) $items->sum(fn ($i) => (float) ($i->implementation_cost ?? 0));
        if ($maxImplP > 0) {
            $upsert(['Chi phí triển khai hợp đồng'], 'Chi phí triển khai hợp đồng', 'percent', $maxImplP, 0);
        } else {
            $upsert(['Chi phí triển khai hợp đồng'], 'Chi phí triển khai hợp đồng', 'fixed', null, $sumImpl);
        }

        $maxTaxP = (float) $items->max(fn ($i) => (float) ($i->contractor_tax_percent ?? 0));
        $sumTax = (float) $items->sum(fn ($i) => (float) ($i->contractor_tax ?? 0));
        if ($maxTaxP > 0) {
            $upsert(['Thuế nhà thầu'], 'Thuế nhà thầu', 'percent', $maxTaxP, 0);
        } else {
            $upsert(['Thuế nhà thầu'], 'Thuế nhà thầu', 'fixed', null, $sumTax);
        }

        $sumCloudTax = (float) $items->sum(fn ($i) => (float) ($i->cloud_tax ?? 0));
        $upsert(['Thuế cloud'], 'Thuế cloud', 'fixed', null, $sumCloudTax);

        $sale->load('expenses');
    }

    /**
     * Sync order-level expenses to item-level P&L fields.
     */
    private function syncOrderExpensesToPnlItems(Sale $sale): void
    {
        // Sau khi items()->delete() + create lại (update đơn), quan hệ items có thể vẫn là collection cũ;
        // loadMissing không nạp lại → đồng bộ chi phí ghi nhầm và item đã xóa, P&L không đổi theo kiểu %/VND.
        $sale->unsetRelation('items');
        $sale->unsetRelation('expenses');
        $sale->load(['items', 'expenses']);
        $items = $sale->items;
        if ($items->isEmpty()) {
            return;
        }

        $totalCostBase = (float) $items->sum(fn ($item) => (float) ($item->cost_total ?? 0));
        $totalRevenueBase = (float) $items->sum(fn ($item) => (float) ($item->total ?? 0));
        $itemCount = $items->count();

        $getExpense = fn (array $types) => $this->findOrderExpenseByTypes($sale, $types);

        $finance = $getExpense(['Chi phí Tài chính']);
        $overdue = $getExpense(['Lãi vay phát sinh do nợ quá hạn']);
        $management = $getExpense(['Chi phí Quản lí, Back Office & kỹ thuật']);
        $support247 = $getExpense(['24x7 Support cost']);
        $otherSupport = $getExpense(['Other Support']);
        $technicalPoc = $getExpense(['Technical support/POC', 'Technical support/POC 30%']);
        $implementation = $getExpense(['Chi phí triển khai hợp đồng']);
        $contractorTax = $getExpense(['Thuế nhà thầu']);
        $cloudTaxExpense = $getExpense(['Thuế cloud']);

        foreach ($items as $index => $item) {
            $costTotal = (float) ($item->cost_total ?? 0);
            $revenueTotal = (float) ($item->total ?? 0);

            $share = 0.0;
            if ($itemCount === 1) {
                $share = 1.0;
            } elseif ($totalCostBase > 0 && $costTotal > 0) {
                $share = $costTotal / $totalCostBase;
            } elseif ($totalRevenueBase > 0 && $revenueTotal > 0) {
                $share = $revenueTotal / $totalRevenueBase;
            } elseif ($index === 0) {
                $share = 1.0;
            }

            // Finance Cost
            if (is_null($item->finance_cost_percent)) {
                $item->finance_cost_percent = ($finance && $finance->input_mode === 'percent')
                    ? (float) ($finance->percent_value ?? 0)
                    : null;
            }

            // Overdue Interest
            if (is_null($item->overdue_interest_percent) && is_null($item->overdue_interest_cost)) {
                if ($overdue && $overdue->input_mode === 'percent') {
                    $item->overdue_interest_percent = (float) ($overdue->percent_value ?? 0);
                    $item->overdue_interest_cost = 0;
                } elseif ($overdue && $overdue->input_mode === 'fixed') {
                    $item->overdue_interest_percent = null;
                    $item->overdue_interest_cost = round(((float) ($overdue->amount ?? 0)) * $share, 2);
                } else {
                    $item->overdue_interest_percent = null;
                    $item->overdue_interest_cost = 0;
                }
            }

            // Management Cost
            if (is_null($item->management_cost_percent)) {
                $item->management_cost_percent = ($management && $management->input_mode === 'percent')
                    ? (float) ($management->percent_value ?? 0)
                    : null;
            }

            // Support 24/7 Cost
            if (is_null($item->support_247_cost_percent)) {
                $item->support_247_cost_percent = ($support247 && $support247->input_mode === 'percent')
                    ? (float) ($support247->percent_value ?? 0)
                    : null;
            }

            // Other Support Cost
            if (is_null($item->other_support_cost)) {
                $item->other_support_cost = ($otherSupport && $otherSupport->input_mode === 'percent')
                    ? (float) ($otherSupport->percent_value ?? 0)
                    : 0;
            }

            // Technical POC - Respect manual override
            if (is_null($item->technical_poc_percent) && is_null($item->technical_poc_cost)) {
                if ($technicalPoc && $technicalPoc->input_mode === 'percent') {
                     $item->technical_poc_percent = (float) ($technicalPoc->percent_value ?? 0);
                     $item->technical_poc_cost = 0;
                } elseif ($technicalPoc && $technicalPoc->input_mode === 'fixed') {
                     $item->technical_poc_percent = null;
                     $item->technical_poc_cost = round(((float) ($technicalPoc->amount ?? 0)) * $share, 2);
                } else {
                     $item->technical_poc_percent = null;
                     $item->technical_poc_cost = 0;
                }
            }

            // Implementation Cost - Respect manual override
            if (is_null($item->implementation_cost_percent) && is_null($item->implementation_cost)) {
                if ($implementation && $implementation->input_mode === 'percent') {
                    $item->implementation_cost_percent = (float) ($implementation->percent_value ?? 0);
                    $item->implementation_cost = 0;
                } elseif ($implementation && $implementation->input_mode === 'fixed') {
                    $item->implementation_cost_percent = null;
                    $item->implementation_cost = round(((float) ($implementation->amount ?? 0)) * $share, 2);
                } else {
                    $item->implementation_cost_percent = null;
                    $item->implementation_cost = 0;
                }
            }

            // Contractor Tax - Use fixed formula only if contractor_tax_enabled is true
            if ($item->contractor_tax_enabled && $contractorTax) {
                if (is_null($item->contractor_tax) || $item->contractor_tax == 0) {
                    $item->contractor_tax_percent = null;
                    $item->contractor_tax = round($costTotal / 0.9 * 0.1);
                }
            } else {
                $item->contractor_tax_percent = null;
                $item->contractor_tax = 0;
            }

            // Thuế cloud: Giá vốn dòng / (1 - 5% - 10%) * 5%, chỉ khi dòng được chọn
            $item->cloud_tax = ($item->cloud_tax_enabled && $cloudTaxExpense)
                ? \App\Models\SaleItem::calculateCloudTax((float) $costTotal)
                : 0;

            $item->save();
        }
    }

    /**
     * Tải bảng P&L ra Excel đúng như đang hiển thị: trang gửi lên các ô của bảng (đã lấy giá trị ô nhập),
     * server ghi ra .xlsx, giữ ô gộp của tiêu đề.
     */
    public function exportPnlExcel(Request $request, Sale $sale)
    {
        $this->authorize('view', $sale);
        $data = json_decode((string) $request->input('payload'), true);
        $rows = is_array($data['rows'] ?? null) ? array_slice($data['rows'], 0, 2000) : [];
        $merges = is_array($data['merges'] ?? null) ? array_slice($data['merges'], 0, 2000) : [];
        $headerRows = max(0, min(10, (int) ($data['header_rows'] ?? 0)));
        if (empty($rows)) {
            return back()->with('error', 'Không đọc được bảng P&L để xuất Excel.');
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('P&L');
        $sheet->setCellValue('A1', 'BẢNG PHÂN TÍCH HIỆU QUẢ KINH DOANH (P&L) - ' . $sale->code);
        $sheet->setCellValue('A2', 'Khách hàng: ' . ($sale->customer_name ?: ($sale->customer->name ?? '')) . '   |   Trạng thái P&L: ' . $sale->pl_status_label . '   |   Ngày xuất file: ' . now()->format('d/m/Y H:i'));
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $offset = 3; // bảng bắt đầu từ dòng 4

        $maxCols = 0;
        foreach ($rows as $r => $cells) {
            $cells = is_array($cells) ? array_slice($cells, 0, 200) : [];
            $maxCols = max($maxCols, count($cells));
            foreach ($cells as $c => $value) {
                $value = trim((string) $value);
                if ($value === '') {
                    continue;
                }
                $coord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c + 1) . ($r + 1 + $offset);
                $isHeader = $r < $headerRows;
                // Số hiển thị kiểu 1,234,567.89 hoặc 12.5% → ghi dạng số để tính được trong Excel
                if (!$isHeader && preg_match('/^-?\d{1,3}(,\d{3})*(\.\d+)?%?$|^-?\d+(\.\d+)?%?$/', $value)) {
                    $isPercent = str_ends_with($value, '%');
                    $number = (float) str_replace([',', '%'], '', $value);
                    $sheet->setCellValueExplicit($coord, $isPercent ? $number / 100 : $number, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
                    $sheet->getStyle($coord)->getNumberFormat()->setFormatCode($isPercent ? '0.00%' : (str_contains($value, '.') ? '#,##0.00' : '#,##0'));
                } else {
                    $sheet->setCellValueExplicit($coord, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }
        }

        foreach ($merges as $m) {
            if (!is_array($m) || count($m) !== 4) {
                continue;
            }
            [$r1, $c1, $r2, $c2] = array_map('intval', $m);
            if ($r1 < 0 || $c1 < 0 || $r2 < $r1 || $c2 < $c1 || ($r1 === $r2 && $c1 === $c2) || $c2 >= 200) {
                continue;
            }
            $range = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c1 + 1) . ($r1 + 1 + $offset)
                . ':' . \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c2 + 1) . ($r2 + 1 + $offset);
            try {
                $sheet->mergeCells($range);
            } catch (\Throwable $e) {
                // bỏ qua ô gộp chồng nhau
            }
        }

        if ($maxCols > 0) {
            $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($maxCols);
            $tableRange = 'A' . (1 + $offset) . ':' . $lastCol . (count($rows) + $offset);
            $sheet->getStyle($tableRange)->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
            $sheet->getStyle($tableRange)->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)->setWrapText(true);
            if ($headerRows > 0) {
                $headerRange = 'A' . (1 + $offset) . ':' . $lastCol . ($headerRows + $offset);
                $sheet->getStyle($headerRange)->getFont()->setBold(true);
                $sheet->getStyle($headerRange)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle($headerRange)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FACC15');
            }
            $lastRowRange = 'A' . (count($rows) + $offset) . ':' . $lastCol . (count($rows) + $offset);
            $sheet->getStyle($lastRowRange)->getFont()->setBold(true);
            for ($c = 1; $c <= $maxCols; $c++) {
                $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c))->setWidth($c <= 3 ? 30 : 16);
            }
            $sheet->freezePane('A' . ($headerRows + 1 + $offset));
        }

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $fileName = 'PnL-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $sale->code) . '.xlsx';

        return response()->streamDownload(fn () => $writer->save('php://output'), $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Submit P&L for approval – tích hợp ApprovalWorkflow
     */
    public function submitPnL(Sale $sale)
    {
        $this->authorize('update', $sale);

        $user = auth()->user();
        $maySubmitPnl = $sale->user_id === $user->id
            || $user->hasAnyRole(['sales_manager', 'admin', 'super_admin', 'director']);
        if (!$maySubmitPnl) {
            abort(403, 'Chỉ Sales phụ trách hoặc quản lý được gửi P&L duyệt.');
        }

        // Allow re-submission if pending (to fix stuck cases), draft, rejected or need_revision
        if (!in_array($sale->pl_status, [null, '', 'draft', 'rejected', 'need_revision', 'pending'], true)) {
            return back()->with('error', 'P&L đã được duyệt.');
        }

        if ($sale->return_undo_snapshot !== null) {
            $sale->update(['return_undo_snapshot' => null]);
        }

        if ($sale->project?->deal_type === 'trade_up' && $sale->trade_up_matrix === 'none') {
            return back()->with('error', 'Đơn từ ĐKDA Trade up phải chọn đúng hoặc không đúng matrix trước khi gửi duyệt P&L.');
        }

        if (request()->has('has_bank_guarantee')) {
            $sale->has_bank_guarantee = request()->boolean('has_bank_guarantee');
            $sale->bank_guarantee_note = $sale->has_bank_guarantee ? (request()->input('bank_guarantee_note') ?? null) : null;
            $sale->save();
        }

        // Validate payment terms before P&L submission
        if (!$sale->payment_term_type) {
            return back()->with('error', 'Vui lòng chọn loại điều khoản thanh toán trước khi gửi duyệt P&L.');
        }

        $milestones = $sale->payment_terms ?? [];
        if (empty($milestones)) {
            return back()->with('error', 'Vui lòng thiết lập ít nhất một mốc thanh toán trước khi gửi duyệt P&L.');
        }

        $totalPercent = collect($milestones)->sum(function($ms) {
            return (float) ($ms['percentage'] ?? ($ms['percent'] ?? 0));
        });

        if (abs($totalPercent - 100) > 0.01) {
            return back()->with('error', 'Tổng tỷ lệ phần trăm các đợt thanh toán phải bằng chính xác 100% (Hiện tại: ' . $totalPercent . '%).');
        }

        // Validate vendor/supplier selection for all items before P&L submission
        $itemsWithoutVendor = $sale->items->filter(function($item) {
            return empty($item->supplier_id) && !$item->is_service;
        });
        if ($itemsWithoutVendor->isNotEmpty()) {
            return back()->with('error', 'Vui lòng chọn Hãng (Vendor) cho tất cả các sản phẩm trong bảng P&L trước khi gửi duyệt.');
        }

        // Validate deal_item_type (PLSP) selection for all items before P&L submission
        $itemsWithoutDealType = $sale->items->filter(function($item) {
            return empty($item->deal_item_type) && !$item->is_service;
        });
        if ($itemsWithoutDealType->isNotEmpty()) {
            return back()->with('error', 'Vui lòng chọn Phân loại sản phẩm (PLSP) cho tất cả các sản phẩm trong bảng P&L trước khi gửi duyệt.');
        }

        // Xóa lịch sử duyệt đang chờ cũ để tránh xung đột
        ApprovalHistory::where('document_type', 'sale_pnl')
            ->where('document_id', $sale->id)
            ->where('action', 'pending')
            ->delete();

        // Thử dùng ApprovalWorkflow nếu đã cấu hình
        $result = $this->approvalService->submit($sale, 'sale_pnl');

        if ($result['success'] || !str_contains($result['message'] ?? '', 'Lỗi hệ thống')) {
            // Tạo bản ghi history cho sự kiện Gửi duyệt
            $submitHistory = ApprovalHistory::create([
                'document_type' => 'sale_pnl',
                'document_id' => $sale->id,
                'level' => 0,
                'level_name' => 'Yêu cầu duyệt',
                'approver_id' => auth()->id(),
                'approver_name' => auth()->user()->name,
                'action' => 'submitted',
                'comment' => request()->input('comment') ?: 'Gửi duyệt P&L',
                'action_at' => now(),
            ]);

            // Liên kết các file đính kèm nháp hiện tại với bản ghi gửi duyệt này
            PnlApprovalAttachment::where('sale_id', $sale->id)
                ->whereNull('approval_history_id')
                ->update(['approval_history_id' => $submitHistory->id]);
        }

        if (!$result['success']) {
            $isSystemError = str_contains($result['message'] ?? '', 'Lỗi hệ thống');
            
            // Nếu là lỗi cấu hình thì mới chuyển sang thủ công
            if (!$isSystemError) {
                $sale->update(['pl_status' => 'pending']);
                return redirect()->route('sales.show', $sale->id)
                    ->with('warning', 'Chưa cấu hình quy trình duyệt P&L. Đã chuyển sang chờ duyệt thủ công.')
                    ->withFragment('pnl');
            }

            return back()->with('error', 'Lỗi khi gửi duyệt P&L: ' . $result['message']);
        }

        // Đồng bộ pl_status theo kết quả
        $sale->refresh();
        if (isset($result['auto_approved']) && $result['auto_approved']) {
            $sale->update([
                'pl_status'      => 'approved',
                'pl_approved_at' => now(),
                'pl_approved_by' => auth()->id(),
            ]);
        } else {
            $sale->update(['pl_status' => 'pending']);
        }

        return redirect()->route('sales.show', $sale->id)
            ->with('success', $result['message'])
            ->withFragment('pnl');
    }

    /**
     * Approve P&L via ApprovalService
     */
    public function approvePnL(Request $request, Sale $sale)
    {
        $this->authorize('approvePnl', $sale);

        $request->validate(['comment' => 'nullable|string|max:500']);

        $result = $this->approvalService->approve($sale, 'sale_pnl', $request->comment);

        if (!$result['success']) {
            return back()->with('error', $result['message']);
        }

        // Liên kết file đính kèm nháp với bản ghi duyệt mới nhất (approved) của cấp này
        $latestApproveHistory = ApprovalHistory::where('document_type', 'sale_pnl')
            ->where('document_id', $sale->id)
            ->where('action', 'approved')
            ->orderByDesc('id')
            ->first();
        if ($latestApproveHistory) {
            PnlApprovalAttachment::where('sale_id', $sale->id)
                ->whereNull('approval_history_id')
                ->update(['approval_history_id' => $latestApproveHistory->id]);
        }

        // Đồng bộ pl_status (sửa bug: dùng $sale->pl_status thay vì $sale->status)
        $sale->refresh();
        if ($sale->pl_status !== 'approved') {
            $checkDone = !\App\Models\ApprovalHistory::where('document_type', 'sale_pnl')
                ->where('document_id', $sale->id)
                ->where('action', 'pending')
                ->exists();
            if ($checkDone) {
                $sale->update([
                    'pl_status'      => 'approved',
                    'pl_approved_at' => now(),
                    'pl_approved_by' => auth()->id(),
                    'status'         => 'approved', // Đồng bộ trạng thái đơn hàng chính
                ]);

                // Tự động tạo PO nháp cho bộ phận mua hàng qua Service - Đã loại bỏ theo yêu cầu
                // app(SalePurchaseSyncService::class)->createPurchaseOrderFromSale($sale);
            }
        }

        return redirect()->route('sales.show', $sale->id)
            ->with('success', $result['message'])
            ->withFragment('pnl');
    }

    /**
     * Reject P&L via ApprovalService
     */
    public function rejectPnL(Request $request, Sale $sale)
    {
        $this->authorize('approvePnl', $sale);

        $request->validate(['comment' => 'required|string|min:3|max:500']);

        $result = $this->approvalService->reject($sale, 'sale_pnl', $request->comment);

        if (!$result['success']) {
            return back()->with('error', $result['message']);
        }

        // Liên kết file đính kèm nháp với bản ghi từ chối mới nhất của cấp này
        $latestRejectHistory = ApprovalHistory::where('document_type', 'sale_pnl')
            ->where('document_id', $sale->id)
            ->where('action', 'rejected')
            ->orderByDesc('id')
            ->first();
        if ($latestRejectHistory) {
            PnlApprovalAttachment::where('sale_id', $sale->id)
                ->whereNull('approval_history_id')
                ->update(['approval_history_id' => $latestRejectHistory->id]);
        }

        $snapshot = [
            'pl_status' => $sale->pl_status,
            'status' => $sale->status,
            'current_approval_level' => $sale->current_approval_level,
            'returned_by' => auth()->id(),
            'returned_at' => now()->toIso8601String(),
        ];

        $sale->update([
            'pl_status' => 'rejected',
            'status'    => 'pending',  // Đồng bộ: trả trạng thái đơn hàng về "Chờ duyệt" khi PNL bị từ chối
            'return_undo_snapshot' => $snapshot,
        ]);

        // Gửi thông báo cho người tạo đơn (Sales) biết P&L bị từ chối
        $this->notifyPnlStatusChanged($sale, 'rejected', $request->comment);

        return redirect()->route('sales.show', $sale->id)
            ->with('success', 'P&L đã bị từ chối.')
            ->withFragment('pnl');
    }

    /**
     * Request revision for P&L (Yêu cầu chỉnh sửa - softer than reject)
     */
    public function requestRevisionPnL(Request $request, Sale $sale)
    {
        $this->authorize('approvePnl', $sale);

        $request->validate(['comment' => 'required|string|min:3|max:500']);

        $result = $this->approvalService->reject($sale, 'sale_pnl', $request->comment);

        if (!$result['success']) {
            return back()->with('error', $result['message']);
        }

        // Liên kết file đính kèm nháp với bản ghi yêu cầu chỉnh sửa mới nhất
        $latestHistory = ApprovalHistory::where('document_type', 'sale_pnl')
            ->where('document_id', $sale->id)
            ->where('action', 'rejected')
            ->orderByDesc('id')
            ->first();

        if ($latestHistory) {
            // Cập nhật action thành need_revision để phân biệt với rejected
            $latestHistory->update(['action' => 'need_revision']);

            PnlApprovalAttachment::where('sale_id', $sale->id)
                ->whereNull('approval_history_id')
                ->update(['approval_history_id' => $latestHistory->id]);
        }

        $snapshot = [
            'pl_status' => $sale->pl_status,
            'status' => $sale->status,
            'current_approval_level' => $sale->current_approval_level,
            'returned_by' => auth()->id(),
            'returned_at' => now()->toIso8601String(),
        ];

        $sale->update([
            'pl_status' => 'need_revision',
            'status'    => 'pending',  // Đồng bộ: trả trạng thái đơn hàng về "Chờ duyệt"
            'return_undo_snapshot' => $snapshot,
        ]);

        // Gửi thông báo cho người tạo đơn (Sales) biết P&L cần chỉnh sửa
        $this->notifyPnlStatusChanged($sale, 'need_revision', $request->comment);

        return redirect()->route('sales.show', $sale->id)
            ->with('success', 'P&L đã được yêu cầu chỉnh sửa.')
            ->withFragment('pnl');
    }

    /**
     * Hoàn tác thao tác trả về đơn hàng bán (SO) cho Sales (PUR-UNDO-002).
     */
    public function undoReturn(Request $request, Sale $sale)
    {
        $user = auth()->user();
        if (!$user || !$user->hasAnyRole(['super_admin', 'admin', 'director', 'purchase_manager', 'order_management', 'po_staff', 'sales_manager'])) {
            abort(403, 'Bạn không có quyền hoàn tác trả về đơn hàng.');
        }

        $snapshot = $sale->return_undo_snapshot;
        if (empty($snapshot) || !is_array($snapshot) || !in_array($sale->pl_status, ['need_revision', 'rejected'], true)) {
            return back()->with('error', 'Không thể hoàn tác trả về vì Sales đã chỉnh sửa hoặc gửi lại đơn hàng.');
        }

        $oldSaleAttrs = $sale->getAttributes();
        $sale->update([
            'pl_status' => $snapshot['pl_status'] ?? 'pending',
            'status' => $snapshot['status'] ?? 'pending',
            'current_approval_level' => $snapshot['current_approval_level'] ?? 0,
            'return_undo_snapshot' => null,
        ]);

        if (!empty($snapshot['order_request_id']) && !empty($snapshot['order_request_status'])) {
            $orderReq = \App\Models\SaleOrderRequest::find($snapshot['order_request_id']);
            if ($orderReq && $orderReq->status === \App\Models\SaleOrderRequest::STATUS_NEED_INFO) {
                $orderReq->update(['status' => $snapshot['order_request_status']]);
            }
        }

        \App\Models\ApprovalHistory::create([
            'document_type' => 'sale_pnl',
            'document_id' => $sale->id,
            'level' => (int) ($snapshot['current_approval_level'] ?? 0),
            'approver_id' => $user->id,
            'action' => 'undo_return',
            'comment' => 'Hoàn tác thao tác trả về đơn hàng cho Sales.',
            'action_at' => now(),
        ]);
        app(\App\Services\ActivityLogService::class)->logUpdated($sale, $oldSaleAttrs, $sale->fresh()->getAttributes());

        if ($sale->user_id && (int) $sale->user_id !== (int) $user->id) {
            Notification::create([
                'user_id' => $sale->user_id,
                'type' => 'sale_return_undone',
                'title' => "Đã thu hồi thao tác trả về đơn hàng {$sale->code}",
                'message' => "{$user->name} đã thu hồi thao tác trả về đơn hàng {$sale->code} về trạng thái trước đó.",
                'link' => route('sales.show', $sale->id),
                'icon' => 'fas fa-undo',
                'color' => 'blue',
            ]);
        }

        return redirect()->route('sales.show', $sale->id)
            ->with('success', 'Đã hoàn tác trả về và khôi phục trạng thái trước đó của đơn hàng.');
    }

    /**
     * Gửi thông báo cho người tạo đơn khi P&L bị Rejected hoặc Need Revision
     */
    private function notifyPnlStatusChanged(Sale $sale, string $action, ?string $comment): void
    {
        $approverName = auth()->user()->name ?? 'Người duyệt';
        $link = route('sales.show', $sale->id) . '#pnl';

        $payload = match ($action) {
            'rejected' => [
                'type' => 'pnl_rejected',
                'title' => 'P&L bị từ chối',
                'message' => "{$approverName} đã từ chối P&L cho đơn hàng {$sale->code}." . ($comment ? " Lý do: \"{$comment}\"" : ''),
                'icon' => 'fas fa-times-circle',
                'color' => 'red',
            ],
            'need_revision' => [
                'type' => 'pnl_need_revision',
                'title' => 'P&L cần chỉnh sửa',
                'message' => "{$approverName} yêu cầu chỉnh sửa P&L cho đơn hàng {$sale->code}." . ($comment ? " Ghi chú: \"{$comment}\"" : '') . ' Vui lòng chỉnh sửa và gửi duyệt lại.',
                'icon' => 'fas fa-edit',
                'color' => 'orange',
            ],
            default => null,
        };
        if (!$payload) {
            return;
        }

        // Gửi cho P.I.C chính và P.I.C phụ (trừ chính người duyệt)
        foreach ($sale->salesRecipientIds(auth()->id()) as $userId) {
            Notification::create(array_merge($payload, ['user_id' => $userId, 'link' => $link]));
        }
    }

    /**
     * Notify PO team about a new order request
     */
    private function notifyPoTeam(Sale $sale, \App\Models\SaleOrderRequest $orderRequest)
    {
        $poUsers = User::whereHas('roles', function ($q) {
            $q->where('slug', 'admin')
              ->orWhere('slug', 'purchase_manager')
              ->orWhere('slug', 'order_management');
        })->get();

        if ($poUsers->isEmpty()) {
            $poUsers = User::whereHas('roles', function ($q) {
                $q->where('slug', 'admin');
            })->get();
        }

        $senderName = auth()->user()->name ?? 'Sales';
        foreach ($poUsers as $user) {
            if ($user->id === auth()->id()) continue;
            // Verify user can view this sale before notifying
            if (!\Illuminate\Support\Facades\Gate::forUser($user)->allows('view', $sale)) {
                continue;
            }

            Notification::create([
                'user_id' => $user->id,
                'type' => 'order_request',
                'title' => 'Yêu cầu đặt hàng mới',
                'message' => "{$senderName} đã gửi yêu cầu đặt hàng ({$orderRequest->code}) cho đơn {$sale->code}",
                'link' => route('sales.show', $sale->id),
                'icon' => 'fas fa-cart-plus',
                'color' => 'blue',
            ]);
        }
    }

    public function createOrderRequest(Sale $sale)
    {
        if ($sale->status === 'cancelled') {
            return back()->with('error', 'Đơn hàng đã hủy, không thể tạo yêu cầu đặt hàng.');
        }

        if ($sale->pl_status !== 'approved') {
            return back()->with('error', 'Yêu cầu đặt hàng chỉ được tạo sau khi P&L đã được duyệt.');
        }

        $status = $sale->getPaymentConditionStatus();
        if (!$status['eligible_for_order']) {
            $pendingList = implode(', ', $status['pending_order_milestones']);
            return back()->with('error', 'Đơn hàng chưa đủ điều kiện đặt hàng do chưa có UNC hoặc chưa được Finance xác nhận đợt: ' . $pendingList);
        }

        // Kiểm tra xem tất cả các sản phẩm đã được chọn Hãng ở P&L chưa
        $itemsWithoutVendor = $sale->items->filter(function($item) {
            return empty($item->supplier_id) && !$item->is_service;
        });
        if ($itemsWithoutVendor->isNotEmpty()) {
            return back()->with('error', 'Đơn hàng có sản phẩm chưa được chọn Hãng ở bảng P&L. Vui lòng cập nhật bảng P&L trước khi tạo yêu cầu đặt hàng.');
        }

        // Kiểm tra xem tất cả các sản phẩm đã được chọn Phân loại sản phẩm (PLSP) ở P&L chưa
        $itemsWithoutDealType = $sale->items->filter(function($item) {
            return empty($item->deal_item_type) && !$item->is_service;
        });
        if ($itemsWithoutDealType->isNotEmpty()) {
            return back()->with('error', 'Đơn hàng có sản phẩm chưa được chọn Phân loại sản phẩm (PLSP) ở bảng P&L. Vui lòng cập nhật bảng P&L trước khi tạo yêu cầu đặt hàng.');
        }

        // Tạo yêu cầu cho đúng các dòng bán chỉ định (VD dòng bị PO hủy cần đặt lại)
        $onlySaleItemIds = collect(explode(',', (string) request('sale_items')))
            ->map(fn ($id) => (int) $id)->filter()
            ->intersect($sale->items->pluck('id'))
            ->values()->all();

        // Kiểm tra xem đơn hàng đã có yêu cầu đặt hàng bị hoàn trả (need_info) hoặc bản nháp (draft) chưa
        // (bỏ qua khi tạo yêu cầu cho dòng chỉ định: phiếu cũ có thể chứa dòng đã đặt ở PO khác)
        $existingNeedInfo = empty($onlySaleItemIds) ? $sale->orderRequests()
            ->whereIn('status', [\App\Models\SaleOrderRequest::STATUS_NEED_INFO, \App\Models\SaleOrderRequest::STATUS_DRAFT])
            ->latest()
            ->first() : null;
        if ($existingNeedInfo) {
            return redirect()->route('sales.order-request.edit', [$sale->id, $existingNeedInfo->id])
                ->with('info', "Đơn hàng đang có yêu cầu đặt hàng (#{$existingNeedInfo->code}) cần chỉnh sửa / bổ sung. Đã chuyển sang màn hình chỉnh sửa.");
        }

        $sale->load(['items.product', 'items.supplier', 'items.project.collaborateCustomer', 'customer', 'project.collaborateCustomer']);
        $suppliers = \App\Models\Supplier::orderByRaw("CASE WHEN name = 'Other' THEN 1 ELSE 0 END, name")->get();
        $customers = Customer::select('id', 'name', 'name_en', 'pos_id', 'tax_code', 'address')->orderBy('name')->get();

        return view('sales.order-request-create', compact('sale', 'suppliers', 'customers', 'onlySaleItemIds'));
    }

    public function editOrderRequest(Sale $sale, \App\Models\SaleOrderRequest $orderRequest)
    {
        $user = auth()->user();
        $isAdmin = $user->hasRole('super_admin') || $user->hasRole('admin') || $user->hasRole('purchase_manager') || $user->hasRole('order_management');

        if (!in_array($orderRequest->status, [\App\Models\SaleOrderRequest::STATUS_DRAFT, \App\Models\SaleOrderRequest::STATUS_NEED_INFO]) && !$isAdmin) {
            return back()->with('error', 'Chỉ có thể chỉnh sửa yêu cầu ở trạng thái "Bản nháp" hoặc "Thiếu thông tin".');
        }

        $sale->load(['items.product', 'items.supplier', 'items.project.collaborateCustomer', 'customer', 'project.collaborateCustomer']);
        $orderRequest->load(['items.vendor', 'attachments']);
        $suppliers = Supplier::orderByRaw("CASE WHEN name = 'Other' THEN 1 ELSE 0 END, name")->get();
        $customers = Customer::select('id', 'name', 'name_en', 'pos_id', 'tax_code', 'address')->orderBy('name')->get();

        return view('sales.order-request-create', compact('sale', 'orderRequest', 'suppliers', 'customers'));
    }

    /**
     * Store a new order request (Yêu cầu đặt hàng) from Sales to PO team
     */
    public function storeOrderRequest(Request $request, Sale $sale)
    {
        if ($sale->status === 'cancelled') {
            return back()->with('error', 'Đơn hàng đã hủy, không thể tạo yêu cầu đặt hàng.');
        }

        if ($sale->pl_status !== 'approved') {
            return back()->with('error', 'Yêu cầu đặt hàng chỉ được tạo sau khi P&L đã được duyệt.');
        }

        $isDraft = $request->input('action_type') === 'draft';

        if (!$isDraft) {
            $status = $sale->getPaymentConditionStatus();
            if (!$status['eligible_for_order']) {
                $pendingList = implode(', ', $status['pending_order_milestones']);
                return back()->with('error', 'Đơn hàng chưa đủ điều kiện đặt hàng do chưa có UNC hoặc chưa được Finance xác nhận đợt: ' . $pendingList);
            }
        }

        $this->unpackOrderRequestSerials($request);
        \Log::info('storeOrderRequest raw input: ' . json_encode($request->all()));
        try {
            $validated = $request->validate([
                'order_request_items' => 'required|array|min:1',
                'order_request_items.*.vendor_id' => $isDraft ? 'nullable' : 'required|exists:suppliers,id',
                'order_request_items.*.type' => $isDraft ? 'nullable|string' : 'required|string|max:100',
                'order_request_items.*.needs_cq' => 'nullable|boolean',
                'order_request_items.*.part_number' => $isDraft ? 'nullable|string' : 'required|string|max:255',
                'order_request_items.*.product_id' => 'nullable|exists:products,id',
                'order_request_items.*.sale_item_id' => 'nullable|exists:sale_items,id',
                'order_request_items.*.quantity' => 'required|integer|min:1',
                'order_request_items.*.unit' => 'nullable|string|max:50',
                'order_request_items.*.serial_number' => 'nullable',
                'order_request_items.*.serial_expiry_dates' => 'nullable|array',
                'order_request_items.*.serial_expiry_dates.*' => 'nullable|date',
                'order_request_items.*.exp_date' => 'nullable|date',
                'order_request_items.*.si_name' => $isDraft ? 'nullable|string' : 'required|string|max:255',
                'order_request_items.*.pos_id' => $isDraft ? 'nullable|string|max:255' : 'required|string|max:255',
                'order_request_items.*.eu_name' => 'nullable|string|max:255',
                'order_request_items.*.mst' => 'nullable|string|max:255',
                'order_request_items.*.address' => 'nullable|string|max:500',
                'order_request_note' => 'nullable|string|max:2000',
                'is_license_from_other_distributor' => 'nullable|boolean',
                'other_distributor_name' => $isDraft ? 'nullable|string|max:255' : 'nullable|required_if:is_license_from_other_distributor,1|string|max:255',
                'order_request_files' => $isDraft ? 'nullable|array' : 'required|array|min:1',
                'order_request_files.*' => 'file|max:20480',
            ], $this->orderRequestValidationMessages(), $this->orderRequestValidationAttributes($request));
        } catch (\Illuminate\Validation\ValidationException $e) {
            \Log::error('storeOrderRequest validation failed: ' . json_encode($e->errors()));
            throw $e;
        }

        $this->validateTradeUpOrderRequestSerials($sale, $validated['order_request_items'], $isDraft);

        DB::beginTransaction();
        try {
            $orderRequest = \App\Models\SaleOrderRequest::createWithGeneratedCode([
                'sale_id' => $sale->id,
                'created_by' => auth()->id(),
                'note' => $request->input('order_request_note'),
                'is_license_from_other_distributor' => $request->boolean('is_license_from_other_distributor'),
                'other_distributor_name' => $this->resolveOtherDistributorName($request),
                'sent_at' => $isDraft ? null : now(),
                'status' => $isDraft ? \App\Models\SaleOrderRequest::STATUS_DRAFT : \App\Models\SaleOrderRequest::STATUS_PENDING_ADMIN,
            ]);

            foreach ($validated['order_request_items'] as $item) {
                $supplier = !empty($item['vendor_id']) ? \App\Models\Supplier::find($item['vendor_id']) : null;
                $isFortinet = $supplier && stripos($supplier->name, 'Fortinet') !== false;
                $isHW = ($item['type'] ?? '') === 'HW';
                $needsCq = ($isFortinet && $isHW) ? !empty($item['needs_cq']) : true;
                
                if (!$isDraft && $needsCq && (empty($item['eu_name']) || empty($item['mst']))) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'order_request_items' => ['EU Name và MST bắt buộc khi cần cấp CQ riêng cho sản phẩm ' . ($item['part_number'] ?? '')]
                    ]);
                }
                
                $euNameMst = '';
                if (!empty($item['eu_name']) && !empty($item['mst'])) {
                    $euNameMst = trim($item['eu_name']) . ' - ' . trim($item['mst']);
                } elseif (!empty($item['eu_name'])) {
                    $euNameMst = trim($item['eu_name']);
                }

                $rawSn = $item['serial_number'] ?? null;
                $snStr = null;
                if (is_array($rawSn)) {
                    $cleanSerials = array_filter(array_map('trim', $rawSn), fn($v) => $v !== '');
                    $snStr = !empty($cleanSerials) ? implode(', ', $cleanSerials) : null;
                } elseif (is_string($rawSn) && trim($rawSn) !== '') {
                    $snStr = trim($rawSn);
                }
                $serialExpiryDates = $this->buildSerialExpiryDates(
                    $rawSn,
                    $item['serial_expiry_dates'] ?? [],
                    $item['exp_date'] ?? null
                );
                
                \App\Models\SaleOrderRequestItem::create([
                    'sale_order_request_id' => $orderRequest->id,
                    'vendor_id' => $item['vendor_id'] ?? null,
                    'vendor' => $supplier?->name ?? '',
                    'type' => $item['type'] ?? 'HW',
                    'needs_cq' => $needsCq,
                    'part_number' => $item['part_number'] ?? '',
                    'product_id' => $item['product_id'] ?? null,
                    'sale_item_id' => $item['sale_item_id'] ?? null,
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? null,
                    'serial_number' => $snStr,
                    'serial_expiry_dates' => $serialExpiryDates,
                    'exp_date' => $item['exp_date'] ?? null,
                    'si_name' => $item['si_name'] ?? '',
                    'pos_id' => $item['pos_id'] ?? null,
                    'eu_name_mst' => $euNameMst,
                    'address' => $item['address'] ?? null,
                ]);
            }

            $this->syncOrderRequestSiToCustomer($sale, $validated['order_request_items']);

            if ($request->hasFile('order_request_files')) {
                foreach ($request->file('order_request_files') as $file) {
                    $path = $file->store('sale-order-requests/' . $orderRequest->id, 'public');
                    \App\Models\SaleOrderRequestAttachment::create([
                        'sale_order_request_id' => $orderRequest->id,
                        'file_name' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'mime_type' => $file->getMimeType(),
                        'file_size' => $file->getSize(),
                        'uploaded_by' => auth()->id(),
                    ]);
                }
            }

            if (!$isDraft) {
                $poUsers = User::whereHas('roles', fn($q) => $q->whereIn('slug', ['admin', 'purchase_manager', 'order_management']))->get();
                $senderName = auth()->user()->name ?? 'Sales';
                foreach ($poUsers as $user) {
                    if ($user->id === auth()->id()) continue;
                    Notification::create([
                        'user_id' => $user->id,
                        'type' => 'order_request',
                        'title' => 'Yêu cầu đặt hàng mới',
                        'message' => "{$senderName} đã gửi yêu cầu đặt hàng ({$orderRequest->code}) cho đơn {$sale->code}",
                        'link' => route('sales.show', $sale->id),
                        'icon' => 'fas fa-cart-plus',
                        'color' => 'blue',
                    ]);
                }
            }

            DB::commit();

            $msg = $isDraft 
                ? "Đã lưu nháp yêu cầu đặt hàng ({$orderRequest->code}) thành công!" 
                : "Đã gửi yêu cầu đặt hàng ({$orderRequest->code}) thành công!";
            return redirect()->route('sales.show', $sale->id)->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Store order request failed: ' . $e->getMessage());
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Update and resubmit an order request
     */
    public function updateOrderRequest(Request $request, Sale $sale, \App\Models\SaleOrderRequest $orderRequest)
    {
        $user = auth()->user();
        $isAdmin = $user->hasRole('super_admin') || $user->hasRole('admin') || $user->hasRole('purchase_manager') || $user->hasRole('order_management');
        
        if (!$isAdmin && auth()->id() !== $orderRequest->created_by && auth()->id() !== $sale->user_id) {
            return back()->with('error', 'Bạn không có quyền chỉnh sửa yêu cầu này.');
        }

        if (!in_array($orderRequest->status, [\App\Models\SaleOrderRequest::STATUS_DRAFT, \App\Models\SaleOrderRequest::STATUS_NEED_INFO]) && !$isAdmin) {
            return back()->with('error', 'Chỉ có thể chỉnh sửa yêu cầu ở trạng thái "Bản nháp" hoặc "Thiếu thông tin".');
        }

        $isDraft = $request->input('action_type') === 'draft';

        if (!$isDraft) {
            if ($sale->pl_status !== 'approved') {
                return back()->with('error', 'P&L của đơn hàng đang trong quá trình chỉnh sửa / chờ duyệt. Vui lòng hoàn tất duyệt P&L trước khi gửi lại yêu cầu đặt hàng.');
            }

            $status = $sale->getPaymentConditionStatus();
            if (!$status['eligible_for_order']) {
                $pendingList = implode(', ', $status['pending_order_milestones']);
                return back()->with('error', 'Đơn hàng chưa đủ điều kiện đặt hàng do chưa có UNC hoặc chưa được Finance xác nhận đợt: ' . $pendingList);
            }
        }

        $this->unpackOrderRequestSerials($request);

        $validated = $request->validate([
            'order_request_items' => 'required|array|min:1',
            'order_request_items.*.vendor_id' => $isDraft ? 'nullable' : 'required|exists:suppliers,id',
            'order_request_items.*.type' => $isDraft ? 'nullable|string' : 'required|string|max:100',
            'order_request_items.*.needs_cq' => 'nullable|boolean',
            'order_request_items.*.part_number' => $isDraft ? 'nullable|string' : 'required|string|max:255',
            'order_request_items.*.product_id' => 'nullable|exists:products,id',
            'order_request_items.*.sale_item_id' => 'nullable|exists:sale_items,id',
            'order_request_items.*.quantity' => 'required|integer|min:1',
            'order_request_items.*.unit' => 'nullable|string|max:50',
                'order_request_items.*.serial_number' => 'nullable',
                'order_request_items.*.serial_expiry_dates' => 'nullable|array',
                'order_request_items.*.serial_expiry_dates.*' => 'nullable|date',
                'order_request_items.*.exp_date' => 'nullable|date',
            'order_request_items.*.si_name' => $isDraft ? 'nullable|string' : 'required|string|max:255',
            'order_request_items.*.pos_id' => $isDraft ? 'nullable|string|max:255' : 'required|string|max:255',
            'order_request_items.*.eu_name' => 'nullable|string|max:255',
            'order_request_items.*.mst' => 'nullable|string|max:255',
            'order_request_items.*.address' => 'nullable|string|max:500',
            'order_request_note' => 'nullable|string|max:2000',
            'is_license_from_other_distributor' => 'nullable|boolean',
            'other_distributor_name' => $isDraft ? 'nullable|string|max:255' : 'nullable|required_if:is_license_from_other_distributor,1|string|max:255',
            'order_request_files' => ($isDraft || $orderRequest->attachments()->count() > 0) ? 'nullable|array' : 'required|array|min:1',
            'order_request_files.*' => 'file|max:20480',
        ], $this->orderRequestValidationMessages(), $this->orderRequestValidationAttributes($request));

        $this->validateTradeUpOrderRequestSerials($sale, $validated['order_request_items'], $isDraft);

        DB::beginTransaction();
        try {
            $oldOrderRequestAttrs = $orderRequest->getAttributes();
            $newStatus = $isDraft ? \App\Models\SaleOrderRequest::STATUS_DRAFT : \App\Models\SaleOrderRequest::STATUS_PENDING_ADMIN;
            $orderRequest->update([
                'note' => $request->input('order_request_note'),
                'is_license_from_other_distributor' => $request->boolean('is_license_from_other_distributor'),
                'other_distributor_name' => $this->resolveOtherDistributorName($request),
                'status' => $newStatus,
                'sent_at' => $isDraft ? null : now(),
                'rejection_note' => $orderRequest->rejection_note,
            ]);
            app(\App\Services\ActivityLogService::class)->logUpdated($orderRequest, $oldOrderRequestAttrs, $orderRequest->fresh()->getAttributes());

            // Không xóa dòng cũ ngay: tạo dòng mới, chuyển liên kết PO sang rồi mới xóa
            // (xóa trước làm PO đã đặt / đã hủy mất SO và hàng hiện lại ở Gom đơn)
            $oldRequestItems = $orderRequest->items()->get();
            $newRequestItems = collect();

            foreach ($validated['order_request_items'] as $item) {
                $supplier = !empty($item['vendor_id']) ? \App\Models\Supplier::find($item['vendor_id']) : null;
                $isFortinet = $supplier && stripos($supplier->name, 'Fortinet') !== false;
                $isHW = ($item['type'] ?? '') === 'HW';
                $needsCq = ($isFortinet && $isHW) ? !empty($item['needs_cq']) : true;

                if (!$isDraft && $needsCq && (empty($item['eu_name']) || empty($item['mst']))) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'order_request_items' => ['EU Name và MST bắt buộc khi cần cấp CQ riêng cho sản phẩm ' . ($item['part_number'] ?? '')]
                    ]);
                }

                $euNameMst = '';
                if (!empty($item['eu_name']) && !empty($item['mst'])) {
                    $euNameMst = trim($item['eu_name']) . ' - ' . trim($item['mst']);
                } elseif (!empty($item['eu_name'])) {
                    $euNameMst = trim($item['eu_name']);
                }

                $rawSn = $item['serial_number'] ?? null;
                $snStr = null;
                if (is_array($rawSn)) {
                    $cleanSerials = array_filter(array_map('trim', $rawSn), fn($v) => $v !== '');
                    $snStr = !empty($cleanSerials) ? implode(', ', $cleanSerials) : null;
                } elseif (is_string($rawSn) && trim($rawSn) !== '') {
                    $snStr = trim($rawSn);
                }
                $serialExpiryDates = $this->buildSerialExpiryDates(
                    $rawSn,
                    $item['serial_expiry_dates'] ?? [],
                    $item['exp_date'] ?? null
                );

                $newRequestItems->push(\App\Models\SaleOrderRequestItem::create([
                    'sale_order_request_id' => $orderRequest->id,
                    'vendor_id' => $item['vendor_id'] ?? null,
                    'vendor' => $supplier?->name ?? '',
                    'type' => $item['type'] ?? 'HW',
                    'needs_cq' => $needsCq,
                    'part_number' => $item['part_number'] ?? '',
                    'product_id' => $item['product_id'] ?? null,
                    'sale_item_id' => $item['sale_item_id'] ?? null,
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? null,
                    'serial_number' => $snStr,
                    'serial_expiry_dates' => $serialExpiryDates,
                    'exp_date' => $item['exp_date'] ?? null,
                    'si_name' => $item['si_name'] ?? '',
                    'pos_id' => $item['pos_id'] ?? null,
                    'eu_name_mst' => $euNameMst,
                    'address' => $item['address'] ?? null,
                ]));
            }

            \App\Models\SaleOrderRequestItem::finishReplacement($orderRequest, $oldRequestItems, $newRequestItems);

            $this->syncOrderRequestSiToCustomer($sale, $validated['order_request_items']);

            if ($request->hasFile('order_request_files')) {
                foreach ($request->file('order_request_files') as $file) {
                    $path = $file->store('sale-order-requests/' . $orderRequest->id, 'public');
                    \App\Models\SaleOrderRequestAttachment::create([
                        'sale_order_request_id' => $orderRequest->id,
                        'file_name' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'mime_type' => $file->getMimeType(),
                        'file_size' => $file->getSize(),
                        'uploaded_by' => auth()->id(),
                    ]);
                }
            }

            if (!$isDraft) {
                $poUsers = User::whereHas('roles', fn($q) => $q->whereIn('slug', ['admin', 'purchase_manager', 'order_management']))->get();
                $senderName = auth()->user()->name ?? 'Sales';
                foreach ($poUsers as $user) {
                    if ($user->id === auth()->id()) continue;
                    Notification::create([
                        'user_id' => $user->id,
                        'type' => 'order_request',
                        'title' => 'Yêu cầu đặt hàng đã gửi',
                        'message' => "{$senderName} đã chỉnh sửa và gửi yêu cầu đặt hàng ({$orderRequest->code}) cho đơn {$sale->code}",
                        'link' => route('sales.show', $sale->id),
                        'icon' => 'fas fa-paper-plane',
                        'color' => 'blue',
                    ]);
                }
            }

            DB::commit();

            $msg = $isDraft 
                ? "Đã lưu nháp yêu cầu đặt hàng ({$orderRequest->code}) thành công!" 
                : "Đã gửi yêu cầu đặt hàng ({$orderRequest->code}) thành công!";
            return redirect()->route('sales.show', $sale->id)->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Update order request failed: ' . $e->getMessage());
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Admin approves a purchase request
     */
    public function approveOrderRequestByAdmin(Request $request, Sale $sale, \App\Models\SaleOrderRequest $orderRequest)
    {
        $user = auth()->user();
        if (!$user || !$user->hasAnyRole(['admin', 'super_admin', 'director', 'purchase_manager', 'sales_manager', 'order_management'])) {
            return back()->with('error', 'Bạn không có quyền thực hiện hành động này.');
        }

        if ($orderRequest->status !== \App\Models\SaleOrderRequest::STATUS_PENDING_ADMIN) {
            return back()->with('error', 'Yêu cầu không ở trạng thái Chờ Admin duyệt.');
        }

        $orderRequest->update(array_merge([
            'status' => \App\Models\SaleOrderRequest::STATUS_PROCESSING,
            'rejection_note' => null,
        ], \App\Models\SaleOrderRequest::resolveRepresentativePayload($request)));
        // PO Team có thể đã đặt / gắn PO cho yêu cầu trước khi duyệt: tính lại để
        // yêu cầu đã đặt đủ chuyển thẳng sang Hoàn thành thay vì kẹt ở Đang xử lý.
        $orderRequest->refresh()->checkAndUpdateStatus();

        // PO đang Hold chờ yêu cầu này: cập nhật thẳng vào PO, tự gỡ Hold và báo PO Team
        $holdNote = app(\App\Services\PurchaseOrderHoldService::class)->onRequestApproved($orderRequest);

        // Yêu cầu từng bị trả về do hủy PO: đi Gom đơn tạo PO mới (PO cũ đã hủy hẳn).
        // Báo rõ cho PO Team đây là đơn làm lại, kèm mã PO cũ và lý do đã trả.
        $returnedPos = app(\App\Services\PurchaseOrderRevisionService::class)->pullReturnedPurchaseOrders($orderRequest);
        $returnedNote = \App\Services\PurchaseOrderRevisionService::describe($returnedPos);

        // Notify PO Team (Purchase managers / purchase staff) + người tạo PO đã trả về
        $poUsers = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['purchase_manager', 'purchase_staff']);
        })->get();
        if (!empty($returnedPos)) {
            $returnedCreatorIds = \App\Models\PurchaseOrder::whereIn('code', array_column($returnedPos, 'code'))
                ->whereNotNull('created_by')->pluck('created_by');
            $poUsers = $poUsers->merge(User::whereIn('id', $returnedCreatorIds)->get())->unique('id');
        }

        // Đã vào hết PO đang Hold thì không còn gì để gom, PO Team đã nhận thông báo gỡ Hold
        if ($holdNote !== '' && $orderRequest->fresh()->status === \App\Models\SaleOrderRequest::STATUS_COMPLETED) {
            $poUsers = collect();
        }

        $adminName = $user->name;
        foreach ($poUsers as $poUser) {
            Notification::create([
                'user_id' => $poUser->id,
                'type' => 'order_request',
                'title' => $returnedNote ? 'Yêu cầu đặt hàng đã chỉnh sửa xong - cần gom lại' : 'Yêu cầu đặt hàng mới đã được duyệt',
                'message' => "Admin {$adminName} đã duyệt yêu cầu đặt hàng ({$orderRequest->code}) cho đơn {$sale->code}. Sẵn sàng để gom hàng." . ($returnedNote ? ' ' . $returnedNote : ''),
                'link' => route('purchase-requests.needs-ordering'),
                'icon' => 'fas fa-cart-plus',
                'color' => $returnedNote ? 'orange' : 'blue',
            ]);
        }

        // Notify creator (Salesperson)
        if ($orderRequest->created_by) {
            Notification::create([
                'user_id' => $orderRequest->created_by,
                'type' => 'order_request',
                'title' => 'Yêu cầu đặt hàng đã được duyệt',
                'message' => "Yêu cầu đặt hàng ({$orderRequest->code}) của bạn đã được Admin duyệt.",
                'link' => route('sales.show', $sale->id),
                'icon' => 'fas fa-check-circle',
                'color' => 'green',
            ]);
        }

        return back()->with('success', 'Đã duyệt yêu cầu đặt hàng #' . $orderRequest->code . ($returnedNote ? '. Yêu cầu đã chuyển sang Gom đơn để PO Team tạo PO mới.' : '') . ($holdNote !== '' ? '. ' . $holdNote : ''));
    }

    /**
     * Admin rejects/requests info for a purchase request
     */
    public function rejectOrderRequestByAdmin(Request $request, Sale $sale, \App\Models\SaleOrderRequest $orderRequest)
    {
        $user = auth()->user();
        if (!$user || !$user->hasAnyRole(['admin', 'super_admin', 'director', 'purchase_manager', 'sales_manager', 'order_management'])) {
            return back()->with('error', 'Bạn không có quyền thực hiện hành động này.');
        }

        if ($orderRequest->status !== \App\Models\SaleOrderRequest::STATUS_PENDING_ADMIN) {
            return back()->with('error', 'Yêu cầu không ở trạng thái Chờ Admin duyệt.');
        }

        $request->validate(['rejection_note' => 'required|string|max:1000']);
        $cancelTarget = $request->input('cancel_target', 'order_request');
        $note = $request->input('rejection_note');

        DB::beginTransaction();
        try {
            if ($cancelTarget === 'pnl') {
                $snapshot = [
                    'pl_status' => $sale->pl_status,
                    'status' => $sale->status,
                    'current_approval_level' => $sale->current_approval_level,
                    'order_request_id' => $orderRequest->id,
                    'order_request_status' => $orderRequest->status,
                    'returned_by' => $user->id,
                    'returned_at' => now()->toIso8601String(),
                ];

                // 1. Mở lại P&L của đơn hàng để chỉnh sửa
                $sale->update([
                    'pl_status' => 'need_revision',
                    'status'    => 'pending',
                    'return_undo_snapshot' => $snapshot,
                ]);

                \App\Models\ApprovalHistory::recordPnlRevision(
                    $sale,
                    $user,
                    "Admin trả về từ bước duyệt yêu cầu đặt hàng để chỉnh lại P&L: {$note}"
                );

                // 2. Chuyển yêu cầu đặt hàng về trạng thái Thiếu thông tin
                $orderRequest->update([
                    'status'         => \App\Models\SaleOrderRequest::STATUS_NEED_INFO,
                    'rejection_note' => "Yêu cầu chỉnh lại P&L: {$note}",
                ]);

                // 3. Thông báo cho Sales phụ trách
                if ($sale->user_id) {
                    Notification::create([
                        'user_id' => $sale->user_id,
                        'type'    => 'pnl_need_revision',
                        'title'   => 'P&L yêu cầu chỉnh sửa lại',
                        'message' => "{$user->name} đã yêu cầu chỉnh sửa lại P&L cho đơn hàng {$sale->code}. Lý do: \"{$note}\". Vui lòng chỉnh sửa P&L và gửi duyệt lại.",
                        'link'    => route('sales.show', $sale->id) . '#pnl',
                        'icon'    => 'fas fa-chart-line',
                        'color'   => 'orange',
                    ]);
                }

                if ($orderRequest->created_by && $orderRequest->created_by !== $sale->user_id) {
                    Notification::create([
                        'user_id' => $orderRequest->created_by,
                        'type'    => 'order_request',
                        'title'   => 'Yêu cầu đặt hàng cần chỉnh lại P&L',
                        'message' => "{$user->name} đã yêu cầu chỉnh lại P&L cho đơn {$sale->code}. Sau khi P&L được duyệt lại, bạn có thể gửi tiếp yêu cầu đặt hàng.",
                        'link'    => route('sales.show', $sale->id),
                        'icon'    => 'fas fa-exclamation-triangle',
                        'color'   => 'orange',
                    ]);
                }

                DB::commit();
                return back()->with('success', "Đã yêu cầu chỉnh lại P&L cho đơn hàng #{$sale->code}. Bảng P&L đã được mở lại cho Sales.");
            } else {
                // Chỉnh lại yêu cầu đặt hàng như hiện tại
                $orderRequest->update([
                    'status'         => \App\Models\SaleOrderRequest::STATUS_NEED_INFO,
                    'rejection_note' => $note,
                ]);

                $recipientIds = collect([$orderRequest->created_by])
                    ->merge($sale->salesRecipientIds())
                    ->filter()->unique()->reject(fn ($id) => (int) $id === (int) $user->id);
                foreach ($recipientIds as $recipientId) {
                    Notification::create([
                        'user_id' => $recipientId,
                        'type'    => 'order_request',
                        'title'   => 'Yêu cầu đặt hàng bị trả về',
                        'message' => "Yêu cầu đặt hàng ({$orderRequest->code}) của bạn bị Admin trả về vì: \"{$note}\". Vui lòng chỉnh sửa lại yêu cầu đặt hàng.",
                        'link'    => route('sales.show', $sale->id),
                        'icon'    => 'fas fa-exclamation-triangle',
                        'color'   => 'orange',
                    ]);
                }

                DB::commit();
                return back()->with('success', 'Đã trả yêu cầu đặt hàng #' . $orderRequest->code . ' về cho bộ phận Sales để chỉnh sửa yêu cầu đặt hàng.');
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Resubmit order request directly without changing items
     */
    public function resubmitOrderRequest(Request $request, Sale $sale, \App\Models\SaleOrderRequest $orderRequest)
    {
        $user = auth()->user();
        if ($user->id !== $orderRequest->created_by && $user->id !== $sale->user_id && !$user->hasAnyRole(['admin', 'super_admin'])) {
            return back()->with('error', 'Bạn không có quyền thực hiện hành động này.');
        }

        if ($orderRequest->status !== \App\Models\SaleOrderRequest::STATUS_NEED_INFO) {
            return back()->with('error', 'Chỉ có thể gửi lại yêu cầu ở trạng thái Cần bổ sung thông tin.');
        }

        if ($sale->pl_status !== 'approved') {
            return back()->with('error', 'P&L của đơn hàng chưa được duyệt lại. Vui lòng hoàn tất duyệt P&L trước khi gửi yêu cầu đặt hàng.');
        }

        $status = $sale->getPaymentConditionStatus();
        if (!$status['eligible_for_order']) {
            $pendingList = implode(', ', $status['pending_order_milestones']);
            return back()->with('error', 'Đơn hàng chưa đủ điều kiện đặt hàng do chưa có UNC hoặc chưa được Finance xác nhận đợt: ' . $pendingList);
        }

        $orderRequest->update([
            'status'         => \App\Models\SaleOrderRequest::STATUS_PENDING_ADMIN,
            'sent_at'        => now(),
        ]);

        // Notify Admins / PO team
        $poUsers = User::whereHas('roles', fn($q) => $q->whereIn('slug', ['admin', 'purchase_manager', 'order_management']))->get();
        $senderName = auth()->user()->name ?? 'Sales';
        foreach ($poUsers as $u) {
            if ($u->id === auth()->id()) continue;
            Notification::create([
                'user_id' => $u->id,
                'type'    => 'order_request',
                'title'   => 'Yêu cầu đặt hàng đã gửi lại',
                'message' => "{$senderName} đã gửi lại yêu cầu đặt hàng ({$orderRequest->code}) cho đơn {$sale->code}.",
                'link'    => route('sales.show', $sale->id),
                'icon'    => 'fas fa-paper-plane',
                'color'   => 'blue',
            ]);
        }

        return back()->with('success', 'Đã gửi lại yêu cầu đặt hàng #' . $orderRequest->code . ' đến Admin/PO duyệt.');
    }

    /**
     * Download order request attachment
     */
    public function downloadOrderRequestAttachment(Sale $sale, \App\Models\SaleOrderRequestAttachment $attachment)
    {
        if (!auth()->user()->can('view', $sale)) {
            abort(404);
        }

        if (!Storage::disk('public')->exists($attachment->file_path)) {
            return back()->with('error', 'File không tồn tại.');
        }

        return Storage::disk('public')->download($attachment->file_path, $attachment->file_name);
    }

    /**
     * Preview order request attachment
     */
    public function previewOrderRequestAttachment(Sale $sale, \App\Models\SaleOrderRequestAttachment $attachment)
    {
        if (!auth()->user()->can('view', $sale)) {
            abort(404);
        }

        $path = Storage::disk('public')->path($attachment->file_path);

        if (!file_exists($path)) {
            return back()->with('error', 'File không tồn tại.');
        }

        return response()->file($path);
    }

    /**
     * Tải file Excel mẫu để import số S/N cho yêu cầu đặt hàng của sales
     */
    public function downloadOrderRequestSerialsTemplate()
    {
        $filename = 'mau_import_sn_yeu_cau_dat_hang_' . date('Y-m-d') . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\OrderRequestSerialTemplateExport(), $filename);
    }

    /**
     * Chuẩn hoá hạn S/N về Y-m-d (ô ngày trên form chỉ nhận định dạng này).
     * Hỗ trợ: ngày dạng số của Excel, Y-m-d, d/m/Y, d-m-Y, d.m.Y (ưu tiên ngày/tháng/năm kiểu VN).
     * Không đọc được thì trả về chuỗi rỗng.
     */
    private function normalizeSerialExpDate($raw): string
    {
        if ($raw instanceof \DateTimeInterface) {
            return $raw->format('Y-m-d');
        }
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }

        // Ô ngày trong Excel được đọc ra dạng số ngày (VD 47118 = 2028-12-31)
        if (is_numeric($raw)) {
            $num = (float) $raw;
            if ($num > 20000 && $num < 80000) {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($num)->format('Y-m-d');
            }
            return '';
        }

        // Bỏ phần giờ nếu có (VD "2028-12-31 00:00:00")
        $datePart = preg_split('/[\sT]+/', $raw)[0];

        // Bắt đầu bằng 4 chữ số → năm trước (Y-m-d); còn lại là ngày/tháng/năm kiểu VN
        $formats = preg_match('/^\d{4}[-\/.]/', $datePart)
            ? ['Y-m-d', 'Y/m/d', 'Y.m.d']
            : ['d/m/Y', 'd-m-Y', 'd.m.Y', 'j/n/Y', 'j-n-Y'];
        foreach ($formats as $fmt) {
            $dt = \DateTime::createFromFormat('!' . $fmt, $datePart);
            $errors = \DateTime::getLastErrors();
            if ($dt && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                // Năm 2 chữ số (31/12/28): định dạng Y đọc ra năm 0028 → đổi thành 2028
                if ((int) $dt->format('Y') < 100) {
                    $dt->modify('+2000 years');
                }
                return $dt->format('Y-m-d');
            }
        }

        try {
            return \Carbon\Carbon::parse($raw)->format('Y-m-d');
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * Parse file Excel, CSV, TXT hoặc nội dung dán trực tiếp để lấy danh sách số S/N và hạn dùng cho yêu cầu đặt hàng
     */
    public function parseOrderRequestSerials(Request $request)
    {
        $targetPart = trim((string)$request->input('target_part_number', ''));
        $targetPartUpper = $targetPart ? strtoupper($targetPart) : null;

        $parsedRows = [];
        $fileName = null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $request->validate([
                'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
            ]);
            $fileName = $file->getClientOriginalName();
            $ext = strtolower($file->getClientOriginalExtension());

            if (in_array($ext, ['xlsx', 'xls', 'csv'])) {
                try {
                    $sheets = \Maatwebsite\Excel\Facades\Excel::toArray(new class {}, $file);
                    if (!empty($sheets) && !empty($sheets[0])) {
                        $rows = $sheets[0];
                        if (count($rows) >= 1) {
                            $headers = $rows[0];
                            $partIdx = false;
                            $serialIdx = false;
                            $expIdx = false;

                            foreach ($headers as $idx => $h) {
                                // mb_strtoupper: strtoupper không đổi chữ có dấu ("Hạn" -> "HạN") nên không khớp "HẠN"
                                $hClean = mb_strtoupper(trim(preg_replace('/[\x00-\x1F\x7F\xEF\xBB\xBF\xC2\xA0]/u', '', (string)$h)), 'UTF-8');
                                if ($partIdx === false && (str_contains($hClean, 'PART') || str_contains($hClean, 'P/N') || str_contains($hClean, 'MODEL') || str_contains($hClean, 'MÃ SP') || str_contains($hClean, 'PRODUCT') || str_contains($hClean, 'MÃ HÀNG'))) {
                                    $partIdx = $idx;
                                }
                                if ($serialIdx === false && (str_contains($hClean, 'SERIAL') || str_contains($hClean, 'S/N') || str_contains($hClean, 'SN') || str_contains($hClean, 'SERI') || str_contains($hClean, 'SỐ MÁY'))) {
                                    $serialIdx = $idx;
                                }
                                if ($expIdx === false && (str_contains($hClean, 'EXP') || str_contains($hClean, 'HẠN') || str_contains($hClean, 'DATE') || str_contains($hClean, 'NGÀY') || str_contains($hClean, 'BẢO HÀNH'))) {
                                    $expIdx = $idx;
                                }
                            }

                            // Nếu không có header rõ ràng (ví dụ file chỉ có 1 hoặc 2 cột dữ liệu ngay dòng đầu)
                            $startRow = 1;
                            if ($serialIdx === false && count($rows) > 0) {
                                $firstVal = trim((string)($rows[0][0] ?? ''));
                                if (preg_match('/[A-Za-z0-9]/', $firstVal)) {
                                    $serialIdx = 0;
                                    $startRow = 0;
                                }
                            }

                            for ($r = $startRow; $r < count($rows); $r++) {
                                $row = $rows[$r];
                                if (empty($row)) continue;

                                $sn = '';
                                if ($serialIdx !== false && isset($row[$serialIdx])) {
                                    $sn = trim((string)$row[$serialIdx]);
                                } elseif (isset($row[0])) {
                                    $sn = trim((string)$row[0]);
                                }

                                if (empty($sn)) continue;

                                $pn = '';
                                if ($partIdx !== false && isset($row[$partIdx])) {
                                    $pn = trim((string)$row[$partIdx]);
                                }
                                if (empty($pn) && $targetPartUpper) {
                                    $pn = $targetPartUpper;
                                }

                                $exp = '';
                                if ($expIdx !== false && isset($row[$expIdx])) {
                                    $exp = $this->normalizeSerialExpDate($row[$expIdx]);
                                }

                                $parsedRows[] = [
                                    'part_number' => strtoupper($pn),
                                    'serial' => $sn,
                                    'exp_date' => $exp,
                                ];
                            }
                        }
                    }
                } catch (\Exception $e) {
                    \Log::warning('Error parsing excel for order request serials: ' . $e->getMessage());
                }
            } else {
                // txt or csv plain read
                $content = file_get_contents($file->getRealPath());
                $lines = preg_split('/[\r\n]+/', $content);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (empty($line)) continue;
                    $parts = preg_split('/[\t,;]+/', $line);
                    $parts = array_map('trim', $parts);

                    if (count($parts) >= 2 && !empty($parts[0]) && !empty($parts[1])) {
                        $parsedRows[] = [
                            'part_number' => strtoupper($parts[0]),
                            'serial' => $parts[1],
                            'exp_date' => isset($parts[2]) ? $this->normalizeSerialExpDate($parts[2]) : '',
                        ];
                    } elseif (count($parts) === 1 && !empty($parts[0])) {
                        $parsedRows[] = [
                            'part_number' => $targetPartUpper ?: '',
                            'serial' => $parts[0],
                            'exp_date' => '',
                        ];
                    }
                }
            }
        } elseif ($request->filled('serials_text')) {
            $text = $request->input('serials_text');
            $lines = preg_split('/[\r\n]+/', $text);
            foreach ($lines as $line) {
                $line = trim($line);
                if (empty($line)) continue;
                $parts = preg_split('/[\t,;]+/', $line);
                $parts = array_map('trim', $parts);

                if (count($parts) >= 2 && !empty($parts[0]) && !empty($parts[1])) {
                    $parsedRows[] = [
                        'part_number' => strtoupper($parts[0]),
                        'serial' => $parts[1],
                        'exp_date' => isset($parts[2]) ? $this->normalizeSerialExpDate($parts[2]) : '',
                    ];
                } elseif (count($parts) === 1 && !empty($parts[0])) {
                    $parsedRows[] = [
                        'part_number' => $targetPartUpper ?: '',
                        'serial' => $parts[0],
                        'exp_date' => '',
                    ];
                }
            }
        }

        // Nhóm các S/N theo part_number
        $byPart = [];
        $unassigned = [];
        $cleanSerials = [];

        foreach ($parsedRows as $item) {
            $p = $item['part_number'];
            $s = $item['serial'];
            $d = $item['exp_date'];

            if ($s === '') continue;

            $cleanSerials[] = $item;

            if (!empty($p)) {
                if (!isset($byPart[$p])) {
                    $byPart[$p] = [];
                }
                $byPart[$p][] = [
                    'serial' => $s,
                    'exp_date' => $d,
                ];
            } else {
                $unassigned[] = [
                    'serial' => $s,
                    'exp_date' => $d,
                ];
            }
        }

        if (empty($cleanSerials)) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy số S/N nào từ file hoặc nội dung đã nhập. Vui lòng kiểm tra lại định dạng file hoặc nội dung dán danh sách S/N.',
                'total' => 0,
                'by_part' => [],
                'unassigned' => [],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'total' => count($cleanSerials),
            'filename' => $fileName,
            'by_part' => $byPart,
            'unassigned' => $unassigned,
            'raw_items' => $cleanSerials,
        ]);
    }

    public function orderTracking(Request $request)
    {
        $this->authorize('viewAny', Sale::class);
        $canViewPoPrices = $request->user()->can('viewPrices', \App\Models\PurchaseOrder::class);

        $query = SaleOrderRequestItem::where('is_cancelled', false)
            ->whereHas('saleOrderRequest', function($q) {
                $q->whereIn('status', [
                    \App\Models\SaleOrderRequest::STATUS_SUBMITTED,
                    \App\Models\SaleOrderRequest::STATUS_PROCESSING,
                    \App\Models\SaleOrderRequest::STATUS_COMPLETED
                ]);
            })
            ->with(['saleOrderRequest.sale', 'vendor', 'purchaseOrderItems.purchaseOrder']);

        $user = auth()->user();
        if (!$user->can('view_all_sales')) {
            $query->whereHas('saleOrderRequest.sale', function($q) use ($user) {
                $q->where('user_id', $user->id);
            });
        }

        // Filter by Sales Order Code
        if ($request->filled('sale_code')) {
            $query->whereHas('saleOrderRequest.sale', function($q) use ($request) {
                $q->where('code', 'like', '%' . $request->sale_code . '%');
            });
        }

        // Filter by Part Number
        if ($request->filled('part_number')) {
            $query->where('part_number', 'like', '%' . $request->part_number . '%');
        }

        // Filter by Vendor
        if ($request->filled('vendor_id')) {
            $query->where('vendor_id', $request->vendor_id);
        }

        // Filter by Status (auto-computed)
        $statusFilter = $request->input('status_filter');

        $allItems = $query->latest()->get();

        // 🔥 Group theo Sale Order + Product (part_number)
        $grouped = [];
        foreach ($allItems as $item) {
            $saleCode = $item->saleOrderRequest->sale->code ?? 'N/A';
            $saleId = $item->saleOrderRequest->sale_id ?? 0;
            $key = $saleId . '-' . ($item->part_number ?? 'no-pn');

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'sale_id' => $saleId,
                    'sale_code' => $saleCode,
                    'part_number' => $item->part_number,
                    'vendor_name' => $item->vendor->name ?? $item->vendor ?? 'N/A',
                    'requested' => 0,
                    'ordered' => 0,
                    'received' => 0,
                    'pr_codes' => [],
                    'po_links' => [], // [{id, code, status_label}]
                    'created_at' => $item->created_at,
                    'po_items_raw' => [],
                    'sale_raw' => $item->saleOrderRequest->sale ?? null,
                    'pr_created_at' => $item->created_at,
                ];
            }

            $ordered = $item->ordered_quantity_total;
            $received = $item->received_quantity_total;

            $grouped[$key]['requested'] += $item->quantity;
            $grouped[$key]['ordered'] += $ordered;
            $grouped[$key]['received'] += $received;

            // Thu thập mã PR (không trùng)
            $prCode = $item->saleOrderRequest->code ?? '';
            if ($prCode && !in_array($prCode, $grouped[$key]['pr_codes'])) {
                $grouped[$key]['pr_codes'][] = $prCode;
            }

            // Thu thập link PO (không trùng) và raw items
            foreach ($item->purchaseOrderItems as $poItem) {
                $poId = $poItem->purchase_order_id;
                $po = $poItem->purchaseOrder;
                if ($po && !isset($grouped[$key]['po_links'][$poId])) {
                    $grouped[$key]['po_links'][$poId] = [
                        'id' => $poId,
                        'code' => $po->code ?? '',
                        'status' => $po->status ?? '',
                        'status_label' => $po->status_label ?? '',
                        'order_date' => $po->order_date ? $po->order_date->format('d/m/Y') : '--',
                        'supplier_name' => $po->supplier->name ?? 'N/A',
                        'cpq_number' => $po->cpq_number ?? '--',
                        'etd' => $po->manufacturer_release_date ? $po->manufacturer_release_date->format('d/m/Y') : '--',
                        'eta' => $po->expected_arrival_date ? $po->expected_arrival_date->format('d/m/Y') : '--',
                        'actual_delivery' => $po->actual_delivery ? $po->actual_delivery->format('d/m/Y') : '--',
                        // Giá trị PO là thông tin nội bộ PO Team: chỉ gửi cho người có quyền xem giá
                        'total_usd' => $canViewPoPrices
                            ? number_format($po->total_foreign ?: ($po->total / max(1, $po->exchange_rate ?: 1)), 2)
                            : null,
                        'payment_terms' => $po->payment_terms_label ?? $po->payment_terms ?? 'Net 30',
                        'note' => $po->note ?? '',
                        'hold_reason' => $po->hold_reason ?? '',
                    ];
                }
                $grouped[$key]['po_items_raw'][] = $poItem;
            }

            // Giữ ngày sớm nhất
            if ($item->created_at && $item->created_at->lt($grouped[$key]['created_at'])) {
                $grouped[$key]['created_at'] = $item->created_at;
            }
        }

        // Tính auto status và đếm thống kê cho mỗi nhóm
        $statsCounts = [
            'pr' => 0,
            'po' => 0,
            'vendor_confirm' => 0,
            'production' => 0,
            'mfg_export' => 0,
            'transit' => 0,
            'arrived_vn' => 0,
            'warehouse_received' => 0,
            'delivered_sales' => 0,
        ];

        foreach ($grouped as &$row) {
            $row['po_links'] = array_values($row['po_links']);
            $row['remaining'] = max(0, $row['requested'] - $row['received']);

            $row['completion_percent'] = $row['requested'] > 0 ? min(100, round(($row['received'] / $row['requested']) * 100)) : 0;
            $row['ordered_percent'] = $row['requested'] > 0 ? min(100, round(($row['ordered'] / $row['requested']) * 100)) : 0;

            // Compute 9-step timeline details
            $row['timeline'] = $this->calculateTimeline(
                $row['requested'],
                $row['ordered'],
                $row['received'],
                $row['po_items_raw'],
                $row['sale_raw'],
                $row['pr_created_at']
            );

            // Find current active step in the timeline
            $currentStatusStep = 'pr';
            $stepOrder = ['pr', 'po', 'vendor_confirm', 'production', 'mfg_export', 'transit', 'arrived_vn', 'warehouse_received', 'delivered_sales'];
            foreach ($stepOrder as $stepKey) {
                if ($row['timeline'][$stepKey]['status'] !== 'pending') {
                    $currentStatusStep = $stepKey;
                }
            }

            // Determine the status label based on the active step and PO status
            $statusLabel = 'N/A';
            $statusColor = 'bg-gray-100 text-gray-600';
            $statusIcon = 'fas fa-info-circle';

            $representativePo = null;
            if (!empty($row['po_items_raw'])) {
                $statusWeights = [
                    'draft' => 0,
                    'pending_approval' => 1,
                    'approved' => 2,
                    'sent' => 3,
                    'confirmed' => 4,
                    'shipping' => 5,
                    'partial_received' => 6,
                    'received' => 7,
                ];
                $maxStatusWeight = -1;
                foreach ($row['po_items_raw'] as $poItem) {
                    $po = $poItem instanceof \App\Models\PurchaseOrder ? $poItem : ($poItem->purchaseOrder ?? null);
                    if ($po) {
                        $weight = $statusWeights[$po->status] ?? 0;
                        if ($weight > $maxStatusWeight) {
                            $maxStatusWeight = $weight;
                            $representativePo = $po;
                        }
                    }
                }
            }

            // Timeline mốc thời gian ETA/ETD/Actual Arrival
            $row['etd'] = $representativePo && $representativePo->manufacturer_release_date ? $representativePo->manufacturer_release_date->format('d/m/Y') : null;
            $row['eta'] = $representativePo && $representativePo->expected_arrival_date ? $representativePo->expected_arrival_date->format('d/m/Y') : null;
            $row['actual_arrival'] = $representativePo && $representativePo->actual_delivery ? $representativePo->actual_delivery->format('d/m/Y') : null;

            // Phân tích nguyên nhân thiếu hàng (nếu còn thiếu)
            $shortageReason = null;
            if ($row['remaining'] > 0) {
                if ($row['ordered'] <= 0) {
                    $shortageReason = 'Chưa tạo đơn mua hàng (PO) với nhà cung cấp';
                } elseif ($representativePo) {
                    if ($representativePo->is_hold) {
                        $shortageReason = 'PO đang tạm hoãn: ' . ($representativePo->hold_reason ?: 'Cần kiểm tra lại');
                    } elseif ($representativePo->status === 'draft') {
                        $shortageReason = 'PO mới ở dạng nháp, chưa gửi duyệt';
                    } elseif ($representativePo->status === 'pending_approval') {
                        $shortageReason = 'PO đang chờ cấp quản lý phê duyệt';
                    } elseif (in_array($representativePo->status, ['approved', 'sent'])) {
                        $shortageReason = 'Đã gửi PO, chờ nhà cung cấp xác nhận đơn';
                    } elseif ($representativePo->status === 'confirmed') {
                        $releaseStr = $representativePo->manufacturer_release_date ? $representativePo->manufacturer_release_date->format('d/m/Y') : 'chưa rõ';
                        $shortageReason = "Hãng đang sản xuất (Dự kiến xong ETD: {$releaseStr})";
                    } elseif (in_array($representativePo->status, ['shipping', 'partial_received'])) {
                        $arrivalStr = $representativePo->expected_arrival_date ? $representativePo->expected_arrival_date->format('d/m/Y') : 'chưa rõ';
                        $shortageReason = "Hàng đang trên đường vận chuyển về VN (Dự kiến ETA: {$arrivalStr})";
                    }
                }
            }
            $row['shortage_reason'] = $shortageReason;

            if ($currentStatusStep === 'pr') {
                $statusLabel = 'Chờ đặt hàng';
                $statusColor = 'bg-gray-100 text-gray-600';
                $statusIcon = 'fas fa-clock';
            } elseif ($currentStatusStep === 'po') {
                $poStatusVal = $representativePo ? $representativePo->status : '';
                if ($poStatusVal === 'draft') {
                    $statusLabel = 'PO Nháp';
                    $statusColor = 'bg-yellow-100 text-yellow-800';
                    $statusIcon = 'fas fa-file-signature';
                } elseif ($poStatusVal === 'pending_approval') {
                    $statusLabel = 'Chờ duyệt PO';
                    $statusColor = 'bg-orange-100 text-orange-800';
                    $statusIcon = 'fas fa-user-clock';
                } elseif ($poStatusVal === 'approved') {
                    $statusLabel = 'Đã duyệt PO';
                    $statusColor = 'bg-indigo-100 text-indigo-800';
                    $statusIcon = 'fas fa-check-double';
                } elseif ($poStatusVal === 'sent') {
                    $statusLabel = 'Đã gửi NCC';
                    $statusColor = 'bg-blue-100 text-blue-800';
                    $statusIcon = 'fas fa-paper-plane';
                } else {
                    $statusLabel = 'Đang đặt hàng';
                    $statusColor = 'bg-blue-100 text-blue-800';
                    $statusIcon = 'fas fa-shopping-cart';
                }
            } elseif ($currentStatusStep === 'vendor_confirm') {
                $statusLabel = 'Hãng xác nhận';
                $statusColor = 'bg-cyan-100 text-cyan-800';
                $statusIcon = 'fas fa-user-check';
            } elseif ($currentStatusStep === 'production') {
                $statusLabel = 'Đang sản xuất';
                $statusColor = 'bg-purple-100 text-purple-800';
                $statusIcon = 'fas fa-industry';
            } elseif ($currentStatusStep === 'mfg_export') {
                $statusLabel = 'Xuất kho hãng';
                $statusColor = 'bg-pink-100 text-pink-800';
                $statusIcon = 'fas fa-sign-out-alt';
            } elseif ($currentStatusStep === 'transit') {
                $statusLabel = 'Đang vận chuyển';
                $statusColor = 'bg-amber-100 text-amber-800';
                $statusIcon = 'fas fa-shipping-fast';
            } elseif ($currentStatusStep === 'arrived_vn') {
                $statusLabel = 'Đã về VN';
                $statusColor = 'bg-teal-100 text-teal-800';
                $statusIcon = 'fas fa-plane-arrival';
            } elseif ($currentStatusStep === 'warehouse_received') {
                if ($row['received'] < $row['requested']) {
                    $statusLabel = 'Nhập kho 1 phần';
                    $statusColor = 'bg-emerald-100 text-emerald-800';
                    $statusIcon = 'fas fa-warehouse';
                } else {
                    $statusLabel = 'Đã nhập kho';
                    $statusColor = 'bg-emerald-200 text-emerald-950';
                    $statusIcon = 'fas fa-warehouse';
                }
            } elseif ($currentStatusStep === 'delivered_sales') {
                $statusLabel = 'Đã giao Sales';
                $statusColor = 'bg-green-100 text-green-800';
                $statusIcon = 'fas fa-check-circle';
            }

            $row['status'] = $currentStatusStep;
            $row['status_label'] = $statusLabel;
            $row['status_color'] = $statusColor;
            $row['status_icon'] = $statusIcon;

            // Đếm thống kê
            if (isset($statsCounts[$currentStatusStep])) {
                $statsCounts[$currentStatusStep]++;
            }
        }
        unset($row);

        // Filter by status nếu có
        if ($statusFilter) {
            $grouped = array_filter($grouped, fn($r) => $r['status'] === $statusFilter);
        }

        // Sort: chưa xong trước, đã xong cuối
        $statusOrder = [
            'pr' => 0,
            'po' => 1,
            'vendor_confirm' => 2,
            'production' => 3,
            'mfg_export' => 4,
            'transit' => 5,
            'arrived_vn' => 6,
            'warehouse_received' => 7,
            'delivered_sales' => 8,
        ];
        uasort($grouped, function($a, $b) use ($statusOrder) {
            return ($statusOrder[$a['status']] ?? 99) <=> ($statusOrder[$b['status']] ?? 99);
        });

        // Paginate thủ công
        $page = $request->input('page', 1);
        $perPage = 20;
        $total = count($grouped);
        $items = collect(array_slice($grouped, ($page - 1) * $perPage, $perPage));
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $items, $total, $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $vendors = \App\Models\Supplier::orderBy('name')->get();

        return view('sales.order-tracking', [
            'rows' => $paginator,
            'vendors' => $vendors,
            'statsCounts' => $statsCounts,
        ]);
    }

    /**
     * Upload PNL attachment dynamically
     */
    public function uploadPnlAttachment(Request $request, Sale $sale)
    {
        $this->authorize('editPnl', $sale);

        $request->validate([
            'file' => 'required|file|max:20480',
        ]);

        if ($request->hasFile('file') && $request->file('file')->isValid()) {
            $file = $request->file('file');
            $originalName = $file->getClientOriginalName();
            $path = $file->storeAs(
                'pnl-attachments/' . $sale->id,
                time() . '_' . Str::random(5) . '_' . $originalName,
                'public'
            );

            $attachment = PnlApprovalAttachment::create([
                'sale_id' => $sale->id,
                'uploaded_by' => auth()->id(),
                'file_name' => $originalName,
                'file_path' => $path,
                'mime_type' => $file->getClientMimeType(),
                'file_size' => $file->getSize(),
            ]);

            return response()->json([
                'success' => true,
                'attachment' => [
                    'id' => $attachment->id,
                    'file_name' => $attachment->file_name,
                    'size' => $attachment->file_size_human,
                    'icon' => $attachment->file_icon,
                    'download_url' => route('sales.pnl-attachments.download', [$sale, $attachment]),
                    'delete_url' => route('sales.pnl-attachments.delete', [$sale, $attachment]),
                ]
            ]);
        }

        return response()->json(['success' => false, 'message' => 'File không hợp lệ.'], 400);
    }

    /**
     * Delete PNL attachment
     */
    public function deletePnlAttachment(Sale $sale, PnlApprovalAttachment $attachment)
    {
        $this->authorize('editPnl', $sale);

        if ($attachment->sale_id !== $sale->id) {
            abort(403);
        }

        // Không cho phép xóa tệp đã gửi duyệt (thuộc lịch sử duyệt)
        if ($attachment->approval_history_id !== null) {
            if (request()->ajax()) {
                return response()->json(['success' => false, 'message' => 'Không thể xóa tệp đã gửi duyệt trong lịch sử.'], 403);
            }
            return back()->with('error', 'Không thể xóa tệp đã gửi duyệt trong lịch sử.');
        }

        // Xóa file vật lý
        if (Storage::disk('public')->exists($attachment->file_path)) {
            Storage::disk('public')->delete($attachment->file_path);
        }

        $attachment->delete();

        if (request()->ajax()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Đã xóa file đính kèm P&L thành công.');
    }

    /**
     * Download PNL attachment
     */
    public function downloadPnlAttachment(Sale $sale, PnlApprovalAttachment $attachment)
    {
        // Ai được quyền xem đơn hàng hoặc duyệt P&L thì được download
        $this->authorize('view', $sale);

        if ($attachment->sale_id !== $sale->id) {
            abort(403);
        }

        if (!Storage::disk('public')->exists($attachment->file_path)) {
            abort(404, 'File không tồn tại.');
        }

        return Storage::disk('public')->download($attachment->file_path, $attachment->file_name);
    }

    /**
     * Preview PNL attachment (serve raw file for in-browser preview)
     */
    public function previewPnlAttachment(Sale $sale, PnlApprovalAttachment $attachment)
    {
        $this->authorize('view', $sale);

        if ($attachment->sale_id !== $sale->id) {
            abort(403);
        }

        $path = Storage::disk('public')->path($attachment->file_path);

        if (!file_exists($path)) {
            abort(404, 'File không tồn tại.');
        }

        return response()->file($path);
    }

    /**
     * Helper to handle bulk upload of P&L attachments in main P&L form save
     */
    private function handlePnlAttachmentsUpload(Request $request, Sale $sale): void
    {
        if ($request->hasFile('pnl_attachments')) {
            foreach ($request->file('pnl_attachments') as $file) {
                if ($file->isValid()) {
                    $originalName = $file->getClientOriginalName();
                    $path = $file->storeAs(
                        'pnl-attachments/' . $sale->id,
                        time() . '_' . Str::random(5) . '_' . $originalName,
                        'public'
                    );

                    PnlApprovalAttachment::create([
                        'sale_id' => $sale->id,
                        'uploaded_by' => auth()->id(),
                        'file_name' => $originalName,
                        'file_path' => $path,
                        'mime_type' => $file->getClientMimeType(),
                        'file_size' => $file->getSize(),
                    ]);
                }
            }
        }
    }

    /**
     * BOD approves payment exception for the whole Sale
     */
    public function approvePaymentException(Request $request, Sale $sale)
    {
        $user = auth()->user();
        // Chỉ BOD / người được ủy quyền duyệt; Sales gửi yêu cầu qua requestPaymentException
        if (!$sale->canApprovePaymentException($user)) {
            return back()->with('error', 'Chỉ BOD hoặc người được BOD ủy quyền mới duyệt được ngoại lệ thanh toán. Sales vui lòng dùng nút "Gửi BOD duyệt".');
        }

        if (!$sale->isPnlApproved()) {
            return back()->with('error', Sale::PNL_NOT_APPROVED_PAYMENT_MESSAGE);
        }

        $request->validate([
            'reason' => 'nullable|string|max:1000',
            'note' => 'nullable|string|max:1000',
            'payment_exception_file' => 'nullable|file|max:20480',
            'payment_exception_files' => 'nullable|array',
            'payment_exception_files.*' => 'file|max:20480',
        ]);

        $paths = [];
        if ($request->hasFile('payment_exception_file')) {
            $paths[] = $request->file('payment_exception_file')->store('payment-exceptions/' . $sale->id, 'public');
        }
        if ($request->hasFile('payment_exception_files')) {
            foreach ($request->file('payment_exception_files') as $file) {
                $paths[] = $file->store('payment-exceptions/' . $sale->id, 'public');
            }
        }

        $note = trim((string)($request->input('note') ?? $request->input('reason') ?? ''));
        // Duyệt theo yêu cầu Sales đã gửi: dùng lý do và tệp của yêu cầu (BOD có thể ghi chú thêm)
        $pendingRequest = $sale->paymentExceptionRequests()->whereNull('schedule_id')->pending()->first();
        $decisionNote = $note;
        if ($pendingRequest) {
            $paths = array_merge($pendingRequest->attachment_paths ?? [], $paths);
            $note = trim($pendingRequest->reason . ($decisionNote !== '' ? ' | BOD: ' . $decisionNote : ''));
        }
        if (empty($paths) && empty($note)) {
            return back()->with('error', 'Vui lòng nhập ghi chú lý do duyệt ngoại lệ hoặc đính kèm tệp phê duyệt.');
        }

        $sale->is_payment_exception = true;
        $sale->payment_exception_file = empty($paths) ? null : (count($paths) === 1 ? $paths[0] : json_encode($paths));
        $sale->save();

        // Ghi log Audit Trail
        $logReason = !empty($note) 
            ? 'Duyệt ngoại lệ/preload toàn đơn. Lý do: ' . $note . ' (Người thực hiện: ' . $user->name . ')'
            : 'Đã duyệt ngoại lệ toàn đơn hàng. Người thực hiện: ' . $user->name;

        \App\Models\PaymentApprovalLog::create([
            'sale_id' => $sale->id,
            'action' => 'bod_exception_approved',
            'new_value' => 'exception_approved',
            'reason' => $logReason,
            'attachment_path' => empty($paths) ? null : (count($paths) === 1 ? $paths[0] : json_encode($paths)),
            'performed_by' => $user->id,
            'performed_at' => now(),
        ]);

        if ($pendingRequest) {
            $this->closePaymentExceptionRequest($pendingRequest, \App\Models\PaymentExceptionRequest::STATUS_APPROVED, $decisionNote);
        }

        // Create notification for Sales
        $salesPerson = $sale->user;
        if ($salesPerson) {
            \App\Models\Notification::create([
                'user_id' => $salesPerson->id,
                'type' => 'payment_alert',
                'title' => 'Đơn hàng được duyệt ngoại lệ',
                'message' => "Đơn hàng {$sale->code} đã được duyệt ngoại lệ thanh toán.",
                'link' => route('sales.show', $sale->id),
                'icon' => 'fas fa-shield-alt',
                'color' => 'blue',
            ]);
        }

        return back()->with('success', 'Đã duyệt ngoại lệ thanh toán cho đơn hàng thành công!');
    }

    /**
     * Sales uploads UNC/Proof for a specific milestone
     */
    public function submitMilestoneProof(Request $request, Sale $sale, $index)
    {
        $user = auth()->user();
        $mayUploadProof = $sale->user_id === $user->id
            || ($sale->secondary_user_id && (int)$sale->secondary_user_id === (int)$user->id)
            || $user->hasRole('sales_manager')
            || $user->hasRole('admin')
            || $user->hasRole('super_admin');

        if (!$mayUploadProof) {
            abort(403, 'Chỉ Sales phụ trách đơn hàng hoặc quản lý Sales được tải UNC/chứng từ.');
        }

        // Kiểm tra nếu đơn hàng đã xuất hóa đơn
        $isSaleInvoiced = $sale->invoiceRequests()->where('status', 'official_issued')->exists() || !empty($sale->invoice_date);
        if ($isSaleInvoiced && !$user->hasRole('accountant') && !$user->hasRole('admin') && !$user->hasRole('super_admin')) {
            return back()->with('error', 'Đơn hàng đã xuất hóa đơn. Việc theo dõi và thu hồi công nợ sau khi xuất hóa đơn do Kế toán phụ trách.');
        }

        $request->validate([
            'proof_file' => 'nullable|file|max:20480',
        ]);

        $schedule = $sale->paymentSchedules()->skip($index)->first();
        if (!$schedule) {
            return back()->with('error', 'Mốc thanh toán không tồn tại.');
        }
        if ($schedule->status === 'paid') {
            return back()->with('error', 'Đợt "' . $schedule->milestone_name . '" đã thu đủ, không cần tải thêm UNC. Vui lòng tải lại trang.');
        }

        $hasFile = $request->hasFile('proof_file');
        $path = $hasFile ? $request->file('proof_file')->store('payment-proofs/' . $sale->id, 'public') : null;

        $oldStatus = $schedule->status;
        $schedule->status = 'pending_finance';
        if ($path) {
            $schedule->proof_file_path = $path;
        }
        $schedule->save();

        if ($path) {
            \App\Models\PaymentEvidence::create([
                'schedule_id' => $schedule->id,
                'doc_type' => $schedule->required_docs !== 'none' ? $schedule->required_docs : 'unc',
                'reference_number' => $request->input('reference_number'),
                'amount' => $schedule->amount,
                'file_path' => $path,
                'uploaded_by' => auth()->id(),
                'status' => 'pending',
            ]);
        }

        \App\Models\PaymentApprovalLog::create([
            'schedule_id' => $schedule->id,
            'sale_id' => $sale->id,
            'action' => $path ? 'proof_uploaded' : 'deposit_reported',
            'old_value' => $oldStatus,
            'new_value' => 'pending_finance',
            'reason' => $path ? 'Sales uploaded proof document.' : 'Sales reported deposit/payment without UNC.',
            'attachment_path' => $path,
            'performed_by' => auth()->id(),
            'performed_at' => now(),
        ]);

        // Notify Finance/Accountants
        $accountants = User::whereHas('roles', function ($q) {
            $q->where('slug', 'accountant')
              ->orWhere('slug', 'admin')
              ->orWhere('slug', 'super_admin');
        })->get();

        $senderName = auth()->user()->name ?? 'Sales';
        $notifyMsg = $path
            ? "{$senderName} đã upload UNC cho đợt " . ($schedule->milestone_name) . " của đơn {$sale->code}."
            : "{$senderName} đã báo đã cọc/thanh toán cho đợt " . ($schedule->milestone_name) . " của đơn {$sale->code} (chưa đính kèm UNC, vui lòng kiểm tra).";

        foreach ($accountants as $acc) {
            \App\Models\Notification::create([
                'user_id' => $acc->id,
                'type' => 'payment_alert',
                'title' => 'Yêu cầu xác nhận thanh toán',
                'message' => $notifyMsg,
                'link' => route('sales.show', $sale->id),
                'icon' => 'fas fa-file-invoice-dollar',
                'color' => 'yellow',
            ]);
        }

        return back()->with('success', $path
            ? 'Đã tải lên chứng từ thanh toán thành công. Chờ Finance xác nhận.'
            : 'Đã báo đã cọc/thanh toán thành công. Kế toán đã nhận thông báo để kiểm tra.');
    }

    /**
     * Finance confirms payment for a milestone
     */
    public function confirmMilestonePayment(Request $request, Sale $sale, $index)
    {
        $user = auth()->user();
        $isAuthorized = $user->hasRole('accountant') || 
                        $user->hasRole('director') || 
                        $user->hasRole('super_admin') || 
                        $user->hasRole('admin');

        if (!$isAuthorized) {
            return back()->with('error', 'Bạn không có quyền xác nhận thanh toán.');
        }

        if (!$sale->isPnlApproved()) {
            return back()->with('error', Sale::PNL_NOT_APPROVED_PAYMENT_MESSAGE);
        }

        $schedule = $sale->paymentSchedules()->skip($index)->first();
        if (!$schedule) {
            return back()->with('error', 'Mốc thanh toán không tồn tại.');
        }

        // Chặn xác nhận trùng (VD 2 người mở trang cùng lúc, người sau bấm khi đợt đã thu đủ)
        if ($schedule->status === 'paid') {
            return back()->with('error', 'Đợt "' . $schedule->milestone_name . '" đã được ' . ($schedule->confirmed_by ?: 'người khác') . ' xác nhận thu đủ' . ($schedule->confirmed_at ? ' lúc ' . $schedule->confirmed_at->format('H:i d/m/Y') : '') . '. Vui lòng tải lại trang.');
        }

        $isSaleInvoiced = $sale->invoiceRequests()->where('status', 'official_issued')->exists() || !empty($sale->invoice_date);

        // Bắt buộc upload UNC hoặc Sales đã báo đã cọc (pending_finance) trước khi xác nhận (trừ khi đã xuất hóa đơn)
        $hasProof = !empty($schedule->evidence_path)
                    || !empty($schedule->proof_file_path)
                    || $schedule->evidences()->whereIn('status', ['pending', 'verified'])->exists()
                    || in_array($schedule->status, ['pending_finance', 'partially_paid'], true);

        if (!$isSaleInvoiced && !$hasProof) {
            return back()->with('error', 'Bắt buộc phải Upload UNC (Ủy nhiệm chi / Chứng từ thanh toán) trước khi xác nhận thanh toán.');
        }

        $request->validate([
            'amount' => 'required',
            'payment_date' => 'required|date',
            'payment_method' => 'required|in:bank_transfer,cash,card,other',
        ], [
            'amount.required' => 'Vui lòng nhập số tiền thanh toán.',
            'payment_date.required' => 'Vui lòng chọn ngày thanh toán.',
            'payment_method.required' => 'Vui lòng chọn phương thức thanh toán.',
        ]);

        $paymentType = $request->input('payment_type', 'official');
        if (!in_array($paymentType, ['official', 'unofficial'])) {
            $paymentType = 'official';
        }

        $rawAmount = str_replace(['.', ',', ' '], '', (string)$request->input('amount'));
        $amount = is_numeric($rawAmount) ? (float)$rawAmount : 0;
        if ($amount <= 0) {
            return back()->with('error', 'Số tiền thanh toán phải lớn hơn 0.');
        }

        $remainingSaleDebt = max(0, (float) $sale->total - (float) $sale->paid_amount);
        if ($remainingSaleDebt > 0 && $amount > $remainingSaleDebt + 0.01) {
            return back()->with('error', 'Số tiền thanh toán không được vượt quá công nợ còn lại (' . number_format($remainingSaleDebt) . ' đ).');
        }

        $oldStatus = $schedule->status;
        $currentPaid = (float)($schedule->paid_amount ?? 0);
        $newSchedulePaid = $currentPaid + $amount;
        $scheduleTotal = (float)$schedule->amount;

        if ($newSchedulePaid >= $scheduleTotal) {
            $schedule->status = 'paid';
            $schedule->paid_amount = $scheduleTotal;
        } else {
            $schedule->status = 'partially_paid';
            $schedule->paid_amount = $newSchedulePaid;
        }

        $schedule->payment_type = $paymentType;
        $schedule->confirmed_by = $user->name;
        $schedule->confirmed_at = now();
        $schedule->save();

        // Update PaymentEvidence status
        $evidence = $schedule->evidences()->where('status', 'pending')->latest()->first();
        if ($evidence) {
            $evidence->update([
                'status' => 'verified',
                'verified_by' => $user->name,
                'verified_at' => now(),
            ]);
        }

        // Tạo bản ghi PaymentHistory để đồng bộ quản lý công nợ khách hàng
        \App\Models\PaymentHistory::create([
            'sale_id' => $sale->id,
            'customer_id' => $sale->customer_id,
            'amount' => $amount,
            'payment_method' => $request->input('payment_method', 'bank_transfer'),
            'reference_number' => $request->input('reference_number'),
            'payment_date' => $request->input('payment_date', now()->toDateString()),
            'payment_type' => $paymentType,
            'note' => $request->input('note') ?: ('Xác nhận thanh toán đợt "' . $schedule->milestone_name . '" (' . ($paymentType === 'official' ? 'Chính thức' : 'Chưa chính thức') . ')'),
            'created_by' => $user->name,
        ]);

        // Ghi log
        \App\Models\PaymentApprovalLog::create([
            'schedule_id' => $schedule->id,
            'sale_id' => $sale->id,
            'action' => 'finance_confirmed',
            'old_value' => $oldStatus,
            'new_value' => $schedule->status,
            'reason' => 'Finance confirmed payment (' . ($paymentType === 'official' ? 'Chính thức' : 'Chưa chính thức') . ').',
            'performed_by' => $user->id,
            'performed_at' => now(),
        ]);
        
        // Recalculate total paid amount based on paid milestones and payment histories
        $schedulesPaid = (float)$sale->paymentSchedules()->sum('paid_amount');
        $historiesPaid = (float)\App\Models\PaymentHistory::where('sale_id', $sale->id)->sum('amount');
        $totalPaid = max($schedulesPaid, $historiesPaid);
        $sale->paid_amount = $totalPaid;
        $sale->updateDebt();
        $sale->save();
        $sale->checkAndAutoRecordCompletion();

        // Create financial transaction
        try {
            $financialService = app(\App\Services\FinancialTransactionService::class);
            $enrichedNote = "Xác nhận thanh toán đợt \"" . $schedule->milestone_name . "\" [" . ($paymentType === 'official' ? 'Chính thức' : 'Chưa chính thức') . "]";
            if ($schedule->percentage > 0) {
                $enrichedNote .= " ({$schedule->percentage}%)";
            }
            
            $financialService->createFromSale(
                $sale,
                $amount,
                $request->input('payment_method', 'bank_transfer'),
                $enrichedNote,
                $sale->currency_id ?: \App\Models\Currency::getBaseCurrencyId(),
                $sale->exchange_rate ?: 1
            );
        } catch (\Exception $ex) {
            \Illuminate\Support\Facades\Log::warning('Could not create financial transaction for confirmed milestone: ' . $ex->getMessage());
        }

        // Notify Sales
        $salesPerson = $sale->user;
        if ($salesPerson) {
            \App\Models\Notification::create([
                'user_id' => $salesPerson->id,
                'type' => 'payment_alert',
                'title' => 'Thanh toán đã được xác nhận',
                'message' => "Finance đã xác nhận thanh toán cho đợt " . ($schedule->milestone_name) . " của đơn {$sale->code}.",
                'link' => route('sales.show', $sale->id),
                'icon' => 'fas fa-check-circle',
                'color' => 'green',
            ]);
        }

        // Also notify PO/Logistics if blocking was cleared
        if ($schedule->blocking_stage) {
            $notifyRoles = [];
            if ($schedule->blocking_stage === 'BLOCK_PO_SEND') {
                $notifyRoles = ['po', 'buyer', 'admin', 'super_admin'];
            } elseif ($schedule->blocking_stage === 'BLOCK_WAREHOUSE_EXPORT') {
                $notifyRoles = ['warehouse', 'logistics', 'admin', 'super_admin'];
            }

            if (!empty($notifyRoles)) {
                $recipientUsers = User::whereHas('roles', function($q) use ($notifyRoles) {
                    $q->whereIn('slug', $notifyRoles);
                })->get();

                foreach ($recipientUsers as $ru) {
                    \App\Models\Notification::create([
                        'user_id' => $ru->id,
                        'type' => 'payment_alert',
                        'title' => 'Mở khóa đơn hàng',
                        'message' => "Đơn hàng {$sale->code} đã được mở khóa {$schedule->blocking_stage} sau khi Finance xác nhận thanh toán đợt {$schedule->milestone_name}.",
                        'link' => route('sales.show', $sale->id),
                        'icon' => 'fas fa-unlock',
                        'color' => 'indigo',
                    ]);
                }
            }
        }

        return back()->with('success', 'Xác nhận thanh toán đợt thành công!');
    }

    /**
     * Finance rejects payment for a milestone
     */
    public function rejectMilestonePayment(Request $request, Sale $sale, $index)
    {
        $user = auth()->user();
        $isAuthorized = $user->hasRole('accountant') || 
                        $user->hasRole('super_admin') || 
                        $user->hasRole('admin');

        if (!$isAuthorized) {
            return back()->with('error', 'Bạn không có quyền từ chối thanh toán.');
        }

        $request->validate([
            'reason' => 'required|string|max:1000',
        ]);

        $schedule = $sale->paymentSchedules()->skip($index)->first();
        if (!$schedule) {
            return back()->with('error', 'Mốc thanh toán không tồn tại.');
        }

        $oldStatus = $schedule->status;
        $reason = $request->input('reason');

        // Update PaymentEvidence status to rejected
        $evidence = $schedule->evidences()->where('status', 'pending')->latest()->first();
        if ($evidence) {
            $evidence->update([
                'status' => 'rejected',
                'notes' => $reason,
                'verified_by' => $user->name,
                'verified_at' => now(),
            ]);
        }

        // Revert schedule status: đợt đã thu 1 phần trước đó thì giữ "Đã thu 1 phần", không về "Chưa thanh toán"
        $schedule->status = (float)$schedule->paid_amount > 0 ? 'partially_paid' : 'unpaid';
        $schedule->proof_file_path = null; // Clear proof path so they can upload again
        $schedule->save();

        // Ghi log
        \App\Models\PaymentApprovalLog::create([
            'schedule_id' => $schedule->id,
            'sale_id' => $sale->id,
            'action' => 'finance_rejected',
            'old_value' => $oldStatus,
            'new_value' => $schedule->status,
            'reason' => $reason,
            'performed_by' => $user->id,
            'performed_at' => now(),
        ]);
        
        // Notify Salesperson
        if ($sale->user_id) {
            \App\Models\Notification::create([
                'user_id' => $sale->user_id,
                'type' => 'payment_alert',
                'title' => 'Chứng từ thanh toán bị từ chối',
                'message' => "Finance đã từ chối UNC cho đợt \"{$schedule->milestone_name}\" của đơn {$sale->code}. Lý do: {$reason}",
                'link' => route('sales.show', $sale->id),
                'icon' => 'fas fa-times-circle',
                'color' => 'red',
            ]);
        }

        return back()->with('success', 'Đã từ chối chứng từ thanh toán của đợt này.');
    }

    /**
     * Kế toán ghi nhận thanh toán sau khi xuất HĐ (hoặc thanh toán công nợ trực tiếp)
     */
    public function recordAccountantPayment(Request $request, Sale $sale)
    {
        $user = auth()->user();
        $isAuthorized = $user->hasRole('accountant') || 
                        $user->hasRole('director') || 
                        $user->hasRole('super_admin') || 
                        $user->hasRole('admin');

        if (!$isAuthorized) {
            return back()->with('error', 'Chỉ Kế toán hoặc Quản trị viên mới có quyền ghi nhận thanh toán.');
        }

        $request->validate([
            'amount' => 'required',
            'payment_type' => 'required|in:official,unofficial',
            'payment_date' => 'required|date',
            'payment_method' => 'required|in:bank_transfer,cash,card,other',
            'reference_number' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:500',
            'schedule_id' => 'nullable|exists:sale_payment_schedules,id',
        ], [
            'payment_date.required' => 'Vui lòng chọn ngày thanh toán.',
            'payment_method.required' => 'Vui lòng chọn phương thức thanh toán.',
        ]);

        $rawAmount = str_replace(['.', ',', ' '], '', (string)$request->input('amount'));
        $amount = is_numeric($rawAmount) ? (float)$rawAmount : 0;
        if ($amount <= 0) {
            return back()->with('error', 'Số tiền thanh toán phải lớn hơn 0.');
        }

        $remainingDebt = max(0, (float) $sale->total - (float) $sale->paid_amount);
        if ($amount > $remainingDebt + 0.01) {
            return back()->with('error', 'Số tiền thanh toán không được vượt quá công nợ còn lại (' . number_format($remainingDebt) . ' đ).');
        }

        $paymentType = $request->input('payment_type', 'official');
        $scheduleId = $request->input('schedule_id');

        if ($scheduleId && ($target = $sale->paymentSchedules()->find($scheduleId)) && $target->status === 'paid') {
            return back()->with('error', 'Đợt "' . $target->milestone_name . '" đã được ' . ($target->confirmed_by ?: 'người khác') . ' xác nhận thu đủ. Vui lòng tải lại trang.');
        }

        // Tạo bản ghi PaymentHistory
        \App\Models\PaymentHistory::create([
            'sale_id' => $sale->id,
            'customer_id' => $sale->customer_id,
            'amount' => $amount,
            'payment_method' => $request->input('payment_method', 'bank_transfer'),
            'reference_number' => $request->input('reference_number'),
            'payment_date' => $request->input('payment_date'),
            'payment_type' => $paymentType,
            'note' => $request->input('note') ?: ('Kế toán ghi nhận thanh toán (' . ($paymentType === 'official' ? 'Chính thức' : 'Chưa chính thức') . ')'),
            'created_by' => $user->name,
        ]);

        if ($scheduleId) {
            $schedule = $sale->paymentSchedules()->find($scheduleId);
            if ($schedule) {
                $oldStatus = $schedule->status;
                $currentPaid = (float)($schedule->paid_amount ?? 0);
                $newSchedulePaid = $currentPaid + $amount;
                $scheduleTotal = (float)$schedule->amount;

                if ($newSchedulePaid >= $scheduleTotal) {
                    $schedule->status = 'paid';
                    $schedule->paid_amount = $scheduleTotal;
                } else {
                    $schedule->status = 'partially_paid';
                    $schedule->paid_amount = $newSchedulePaid;
                }

                $schedule->payment_type = $paymentType;
                $schedule->confirmed_by = $user->name;
                $schedule->confirmed_at = now();
                $schedule->save();

                \App\Models\PaymentApprovalLog::create([
                    'schedule_id' => $schedule->id,
                    'sale_id' => $sale->id,
                    'action' => 'finance_confirmed',
                    'old_value' => $oldStatus,
                    'new_value' => $schedule->status,
                    'reason' => 'Kế toán ghi nhận thanh toán mốc ' . $schedule->milestone_name . ' (' . ($paymentType === 'official' ? 'Chính thức' : 'Chưa chính thức') . ').',
                    'performed_by' => $user->id,
                    'performed_at' => now(),
                ]);
            }
        } else {
            // Tự động phân bổ vào các mốc chưa thanh toán đủ
            $rem = $amount;
            foreach ($sale->paymentSchedules()->where('status', '!=', 'paid')->orderBy('sort_order')->get() as $sch) {
                if ($rem <= 0) break;
                $schDue = (float)$sch->amount - (float)($sch->paid_amount ?? 0);
                if ($schDue <= 0) continue;

                $allocated = min($rem, $schDue);
                $sch->paid_amount = (float)($sch->paid_amount ?? 0) + $allocated;
                $sch->payment_type = $paymentType;
                if ($sch->paid_amount >= (float)$sch->amount) {
                    $sch->status = 'paid';
                    $sch->confirmed_by = $user->name;
                    $sch->confirmed_at = now();
                } else {
                    $sch->status = 'partially_paid';
                    $sch->confirmed_by = $user->name;
                    $sch->confirmed_at = now();
                }
                $sch->save();
                $rem -= $allocated;
            }
        }

        // Cập nhật paid_amount và công nợ của đơn hàng
        $schedulesPaid = (float)$sale->paymentSchedules()->sum('paid_amount');
        $historiesPaid = (float)\App\Models\PaymentHistory::where('sale_id', $sale->id)->sum('amount');
        $totalPaid = max($schedulesPaid, $historiesPaid);
        $sale->paid_amount = $totalPaid;
        $sale->updateDebt();
        $sale->save();
        $sale->checkAndAutoRecordCompletion();

        // Tạo giao dịch tài chính nếu cần
        try {
            $financialService = app(\App\Services\FinancialTransactionService::class);
            $enrichedNote = "Kế toán ghi nhận thanh toán [" . ($paymentType === 'official' ? 'Chính thức' : 'Chưa chính thức') . "]: " . ($request->input('note') ?: $sale->code);
            $financialService->createFromSale(
                $sale,
                $amount,
                $request->input('payment_method', 'bank_transfer'),
                $enrichedNote,
                $sale->currency_id ?: \App\Models\Currency::getBaseCurrencyId(),
                $sale->exchange_rate ?: 1
            );
        } catch (\Exception $ex) {
            \Illuminate\Support\Facades\Log::warning('Could not create financial transaction for accountant payment: ' . $ex->getMessage());
        }

        return back()->with('success', 'Kế toán đã ghi nhận thanh toán ' . number_format($amount) . ' VNĐ (' . ($paymentType === 'official' ? 'Chính thức' : 'Chưa chính thức') . ') thành công!');
    }

    /**
     * Tạo SO nhanh cho Hãng/Vendor (Stock / Runrate) không qua P&L
     * Hỗ trợ tất cả các Hãng phân phối (Zyxel, Sangfor, Ruijie, Cambium, Fortinet, v.v.)
     */
    public function storeFastVendorSo(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            abort(403);
        }

        $validated = $request->validate([
            'requester_type' => 'required|in:sales,vendor',
            'sales_user_id' => 'nullable|exists:users,id',
            'vendor_requester_name' => 'nullable|string|max:255',
            'customer_id' => 'nullable|exists:customers,id',
            'supplier_id' => 'required|exists:suppliers,id',
            'order_date' => 'required|date',
            'note' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable',
            'items.*.part_number' => 'required|string|max:255',
            'items.*.product_name' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.unit' => 'nullable|string|max:50',
        ]);

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            $supplier = \App\Models\Supplier::findOrFail($validated['supplier_id']);
            $vendorName = $supplier->name;

            // Xác định khách hàng (nếu không chọn thì dùng/tạo khách hàng Kho nội bộ runrate theo Hãng)
            if (!empty($validated['customer_id'])) {
                $customer = \App\Models\Customer::findOrFail($validated['customer_id']);
                $contact = $customer->contacts()->first();
            } else {
                $taxCode = 'STOCK-' . strtoupper(\Illuminate\Support\Str::slug($vendorName));
                $customerName = 'KHO NỘI BỘ (RUNRATE / STOCK ' . mb_strtoupper($vendorName) . ')';
                $customer = \App\Models\Customer::firstOrCreate(
                    ['tax_code' => $taxCode],
                    [
                        'name' => $customerName,
                        'email' => 'stock@ringnet.vn',
                        'phone' => '02812345678',
                        'address' => 'Kho Ringnet',
                        'status' => 'active',
                    ]
                );
                $contact = $customer->contacts()->first();
                if (!$contact) {
                    $contact = $customer->contacts()->create([
                        'name' => 'Quản lý kho / Admin',
                        'phone' => '02812345678',
                        'is_primary' => true,
                    ]);
                }
            }

            // Đơn giá nhập theo USD; SO lưu theo VNĐ (quy đổi bằng tỷ giá USD tại ngày đặt hàng)
            $usdCurrency = \App\Models\Currency::where('code', 'USD')->first();
            $usdRate = $usdCurrency
                ? \App\Models\ExchangeRate::getRateValue($usdCurrency->id, \Carbon\Carbon::parse($validated['order_date']))
                : 0;
            if ($usdCurrency && $usdRate <= 1) {
                // Ngày đặt hàng cũ hơn mọi tỷ giá đã lưu → dùng tỷ giá mới nhất hiện có
                $usdRate = \App\Models\ExchangeRate::getRateValue($usdCurrency->id, now()->addYear());
            }
            if ($usdRate <= 1) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->withInput()->with('error', 'Chưa có tỷ giá USD trong hệ thống (Cài đặt → Tiền tệ & Tỷ giá). Vui lòng cập nhật tỷ giá trước khi tạo đơn.');
            }
            $baseCurrencyId = \App\Models\Currency::getBaseCurrencyId();

            $assignedUserId = ($validated['requester_type'] === 'sales' && !empty($validated['sales_user_id']))
                ? $validated['sales_user_id']
                : $user->id;

            $requesterNote = $validated['requester_type'] === 'vendor'
                ? ("Theo yêu cầu Hãng/Vendor: " . (($validated['vendor_requester_name'] ?? null) ?: ($vendorName . ' Rep')))
                : ("Gán cho Sales: " . (\App\Models\User::find($assignedUserId)?->name ?? 'Sales'));

            $rateText = number_format($usdRate, 0, ',', '.');
            $fullNote = "[Đơn {$vendorName} Runrate/Stock không qua P&L - {$requesterNote} - Tỷ giá USD: {$rateText}] " . ($validated['note'] ?? '');

            // Tính toán tổng tiền: quy đổi từng dòng USD → VNĐ rồi cộng lại (khớp với tổng các dòng hàng)
            $subtotalVnd = 0;
            foreach ($validated['items'] as $item) {
                $subtotalVnd += (float)$item['quantity'] * $this->currencyService->toBase((float)$item['unit_price'], $usdRate);
            }
            $subtotalVnd = round($subtotalVnd, 2);

            // 1. Tạo Sale
            $sale = Sale::create([
                'code' => $this->generateSaleCode(),
                'type' => 'retail',
                'customer_id' => $customer->id,
                'contact_id' => $contact ? $contact->id : null,
                'customer_name' => $customer->name,
                'user_id' => $assignedUserId,
                'date' => $validated['order_date'],
                'subtotal' => $subtotalVnd,
                'discount' => 0,
                'vat' => 0,
                'vat_amount' => 0,
                'total' => $subtotalVnd,
                'cost' => $subtotalVnd,
                'margin' => 0,
                'margin_percent' => 0,
                'paid_amount' => 0,
                'debt_amount' => $subtotalVnd,
                'payment_status' => 'unpaid',
                'status' => 'approved',
                'pl_status' => 'approved',
                'pl_approved_at' => now(),
                'pl_approved_by' => $user->id,
                'trade_up_matrix' => 'none',
                // SO theo VNĐ (đã thống nhất với người dùng), không hiển thị dạng USD
                'currency_id' => $baseCurrencyId,
                'exchange_rate' => 1,
                'total_foreign' => $subtotalVnd,
                'note' => $fullNote,
            ]);

            // 2. Tạo SaleOrderRequest (PR) tự duyệt để các item vào ngay Gom đơn cần đặt
            $orderRequest = \App\Models\SaleOrderRequest::createWithGeneratedCode([
                'sale_id' => $sale->id,
                'created_by' => $user->id,
                'note' => $fullNote,
                'sent_at' => now(),
                'status' => \App\Models\SaleOrderRequest::STATUS_PROCESSING,
            ]);

            // 3. Tạo SaleItem và SaleOrderRequestItem
            foreach ($validated['items'] as $item) {
                $partNumber = trim($item['part_number']);
                $productName = trim($item['product_name'] ?? '') ?: $partNumber;
                $unit = trim($item['unit'] ?? '') ?: 'Cái';
                $quantity = (float)$item['quantity'];
                $unitPrice = (float)$item['unit_price'];

                // Tìm sản phẩm nếu đã có trong Master Data, KHÔNG tự ý tạo mới trong bảng products
                $productId = !empty($item['product_id']) ? $item['product_id'] : null;
                $product = null;

                if ($productId) {
                    $product = \App\Models\Product::find($productId);
                }
                if (!$product && !empty($partNumber)) {
                    $product = \App\Models\Product::where('code', $partNumber)->first();
                }

                $finalProductId = $product ? $product->id : null;
                $finalProductName = $product ? $product->name : $productName;

                // SO theo VNĐ: giá dòng hàng lưu VNĐ đã quy đổi; giữ giá USD gốc + tỷ giá
                // để màn Gom đơn cần đặt / PO lấy đúng đơn giá USD đặt Hãng.
                $unitPriceVnd = $this->currencyService->toBase($unitPrice, $usdRate);

                $saleItem = \App\Models\SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $finalProductId,
                    'product_name' => $finalProductName,
                    'quantity' => $quantity,
                    'price' => $unitPriceVnd,
                    'cost_price' => $unitPriceVnd,
                    'total' => $quantity * $unitPriceVnd,
                    'cost_total' => $quantity * $unitPriceVnd,
                    'usd_price' => $unitPrice,
                    'estimated_cost_usd' => $unitPrice,
                    'exchange_rate' => $usdRate,
                    'supplier_id' => $supplier->id,
                    'is_service' => false,
                    'is_from_stock' => false,
                ]);

                \App\Models\SaleOrderRequestItem::create([
                    'sale_order_request_id' => $orderRequest->id,
                    'sale_item_id' => $saleItem->id,
                    'product_id' => $finalProductId,
                    'vendor_id' => $supplier->id,
                    'vendor' => $supplier->name,
                    'part_number' => $partNumber,
                    'quantity' => $quantity,
                    'unit' => $unit,
                    'type' => 'goods',
                    'si_name' => $customer->name,
                    'eu_name_mst' => $customer->name,
                    'is_cancelled' => false,
                ]);
            }

            \Illuminate\Support\Facades\DB::commit();

            return redirect()->route('purchase-requests.needs-ordering')
                ->with('success', "Đã tạo thành công Đơn hàng đặt Hãng {$vendorName} {$sale->code} (Yêu cầu đặt hàng #{$orderRequest->code}). Các sản phẩm đã sẵn sàng trong danh sách cần đặt!");

        } catch (\Throwable $e) {
            // Bắt cả \Error (TypeError, ValueError...) và tránh để lỗi rollback/log làm sập request thành trang 500
            try {
                if (\Illuminate\Support\Facades\DB::transactionLevel() > 0) {
                    \Illuminate\Support\Facades\DB::rollBack();
                }
            } catch (\Throwable $rollbackError) {
                // Kết nối có thể đã mất / transaction đã bị MySQL tự rollback (deadlock, lock timeout)
            }
            try {
                \Illuminate\Support\Facades\Log::error('Error creating Fast Vendor SO: ' . $e->getMessage(), [
                    'exception' => $e,
                    'user_id' => $user->id,
                    'supplier_id' => $request->input('supplier_id'),
                ]);
            } catch (\Throwable $logError) {
                // Không ghi được log (quyền thư mục storage/logs) thì vẫn trả thông báo cho người dùng
            }
            return back()->withInput()->with('error', 'Có lỗi xảy ra khi tạo SO đặt hàng Hãng: ' . \Illuminate\Support\Str::limit($e->getMessage(), 500));
        }
    }

    /**
     * Backward-compatibility alias for storeFastVendorSo
     */
    public function storeZyxelFastSo(Request $request)
    {
        return $this->storeFastVendorSo($request);
    }

    /**
     * Delete an ad-hoc manual payment milestone
     */
    public function deleteMilestone(Sale $sale, $index)
    {
        $user = auth()->user();
        $isAuthorized = $user->hasRole('accountant') || 
                        $user->hasRole('super_admin') || 
                        $user->hasRole('admin') || 
                        ($sale->user_id === $user->id);

        if (!$isAuthorized) {
            return back()->with('error', 'Bạn không có quyền xóa mốc thanh toán này.');
        }

        $schedule = $sale->paymentSchedules()->skip($index)->first();
        if (!$schedule) {
            return back()->with('error', 'Mốc thanh toán không tồn tại.');
        }

        if ($schedule->trigger_type !== 'MANUAL') {
            return back()->with('error', 'Chỉ có thể xóa các mốc thanh toán được thêm thủ công (MANUAL).');
        }

        if ($schedule->status === 'paid') {
            return back()->with('error', 'Không thể xóa mốc thanh toán đã hoàn thành.');
        }

        // Delete evidences and logs first
        $schedule->evidences()->delete();
        $schedule->logs()->delete();
        $schedule->delete();

        // Recalculate sale's paid_amount and debt
        $totalPaid = $sale->paymentSchedules()->where('status', 'paid')->sum('amount');
        $sale->paid_amount = $totalPaid;
        $sale->updateDebt();
        $sale->save();

        return back()->with('success', 'Đã xóa mốc thanh toán thủ công thành công.');
    }

    /**
     * Update BOM directly from sale detail page (show.blade.php)
     */
    public function updateBom(Request $request, Sale $sale)
    {
        if ($sale->isEditLockedByPayment()) {
            return back()->with('error', 'Đơn hàng đã có thanh toán, không thể điều chỉnh BOM.');
        }

        if (!$sale->isPlEditable()) {
            $statusText = $sale->pl_status === 'approved' ? 'đã được phê duyệt' : 'đang chờ duyệt';
            return back()->with('error', "Không thể điều chỉnh BOM sản phẩm khi P&L {$statusText}.");
        }

        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable',
            'items.*.product_name' => 'nullable|string|max:2000',
            'items.*.new_name' => 'nullable|string|max:2000',
            'items.*.new_code' => 'nullable|string|max:' . Product::CODE_MAX_LENGTH,
            'items.*.new_unit' => 'nullable|string|max:50',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.price' => 'required',
            'items.*.vat' => 'nullable',
            'items.*.warranty_months' => 'nullable|integer',
            'items.*.is_service' => 'nullable|boolean',
            'items.*.is_from_stock' => 'nullable|boolean',
        ]);

        DB::beginTransaction();
        try {
            $isForeign = $sale->currency && !$sale->currency->is_base;
            $rate = $sale->exchange_rate ?: 1;

            $sale->items()->delete();

            $subtotal = 0;
            $vatAmount = 0;
            $costTotal = 0;

            foreach ($request->input('items') as $idx => $itemData) {
                if (empty($itemData['product_id']) && empty($itemData['product_name']) && empty($itemData['new_name'])) {
                    continue;
                }

                $qty = (float)$itemData['quantity'];
                $rawPrice = str_replace(['.', ','], ['', ''], (string)($itemData['price'] ?? 0));
                $price = (float)$rawPrice;
                $vatRate = isset($itemData['vat']) ? (float)$itemData['vat'] : 8;
                $effectiveVatRate = $vatRate < 0 ? 0 : $vatRate;

                $product = null;
                if (!empty($itemData['product_id']) && is_numeric($itemData['product_id'])) {
                    $product = \App\Models\Product::find($itemData['product_id']);
                }

                $rawProductName = trim($itemData['product_name'] ?? '');
                $newName = trim($itemData['new_name'] ?? '');
                $newCode = trim($itemData['new_code'] ?? '');

                // If product not found by numeric ID, check if existing product matches by code or name
                if (!$product && (($itemData['product_id'] ?? '') === 'new' || !empty($rawProductName) || !empty($newName) || !empty($newCode))) {
                    $searchCode = preg_replace('/^\[SP Mới\]\s*/u', '', $newCode ?: $rawProductName);
                    $searchName = preg_replace('/^\[SP Mới\]\s*/u', '', $newName ?: $rawProductName);

                    if (!empty($searchCode) || !empty($searchName)) {
                        $product = \App\Models\Product::where('code', $searchCode)
                            ->orWhere('name', $searchName)
                            ->first();
                    }
                }

                $productName = $product ? $product->name : ($rawProductName ?: 'Sản phẩm ' . ($idx + 1));
                $unitCost = $product ? ($product->calculated_cost ?: ($product->cost ?: 0)) : 0;
                $lineSubtotal = $qty * $price;
                $lineVat = $lineSubtotal * ($effectiveVatRate / 100);

                \App\Models\SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product ? $product->id : null,
                    'product_name' => $productName,
                    'quantity' => $qty,
                    'price' => $price,
                    'cost_price' => $unitCost,
                    'total' => $lineSubtotal,
                    'cost_total' => $qty * $unitCost,
                    'vat' => $vatRate,
                    'vat_amount' => $lineVat,
                    'warranty_months' => $itemData['warranty_months'] ?? ($product->warranty_months ?? 12),
                    'warranty_start_date' => (!empty($itemData['warranty_months']) || ($product && $product->warranty_months)) ? $sale->date : null,
                    'is_service' => !empty($itemData['is_service']),
                    'is_from_stock' => !empty($itemData['is_from_stock']),
                ]);

                $subtotal += $lineSubtotal;
                $vatAmount += $lineVat;
                $costTotal += ($qty * $unitCost);
            }

            $discountRate = (float)($sale->discount ?: 0);
            $discountAmount = $subtotal * ($discountRate / 100);
            $total = $subtotal - $discountAmount + $vatAmount;
            $grossProfit = $subtotal - $discountAmount - $costTotal;
            $grossProfitMargin = $subtotal > 0 ? round(($grossProfit / $subtotal) * 100, 2) : 0;

            $sale->update([
                'subtotal' => $subtotal,
                'vat_amount' => $vatAmount,
                'total' => $total,
                'cost_total' => $costTotal,
                'gross_profit' => $grossProfit,
                'gross_profit_margin' => $grossProfitMargin,
            ]);

            $sale->updateDebt();
            \App\Models\SaleOrderRequestItem::relinkForSale($sale);

            DB::commit();
            return back()->with('success', 'Đã cập nhật BOM sản phẩm của đơn hàng thành công!');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi khi cập nhật BOM: ' . $e->getMessage());
        }
    }

    /**
     * Add manual milestone / payment term directly from show page
     */
    public function addMilestone(Request $request, Sale $sale)
    {
        $request->validate([
            'milestone_name' => 'required|string|max:255',
            'percentage' => 'nullable|numeric|min:0|max:100',
            'amount' => 'nullable|string',
            'blocking_stage' => 'nullable|string|in:BLOCK_PO_SEND,BLOCK_WAREHOUSE_EXPORT,NONE',
            'due_days' => 'nullable|integer|min:0',
            'required_docs' => 'nullable|string|max:255',
        ]);

        $percentage = (float)($request->input('percentage') ?: 0);
        $rawAmount = str_replace(['.', ','], ['', ''], (string)$request->input('amount'));
        $amount = (float)$rawAmount;

        if ($percentage > 0 && $amount <= 0) {
            $amount = round($sale->total * ($percentage / 100));
        } elseif ($amount > 0 && $percentage <= 0 && $sale->total > 0) {
            $percentage = round(($amount / $sale->total) * 100, 2);
        }

        $nextSort = ($sale->paymentSchedules()->max('sort_order') ?: 0) + 1;

        $schedule = \App\Models\SalePaymentSchedule::create([
            'sale_id' => $sale->id,
            'sort_order' => $nextSort,
            'milestone_name' => $request->input('milestone_name'),
            'percentage' => $percentage,
            'amount' => $amount,
            'trigger_type' => 'MANUAL',
            'blocking_stage' => $request->input('blocking_stage') ?: 'NONE',
            'due_base' => $request->input('due_base') ?: 'contract_date',
            'due_days' => (int)($request->input('due_days') ?: 0),
            'required_docs' => $request->input('required_docs') ?: 'UNC',
            'status' => 'unpaid',
        ]);

        return back()->with('success', 'Đã thêm điều khoản thanh toán "' . $schedule->milestone_name . '" thành công!');
    }

    /**
     * Add external expense directly from show page
     */
    public function addExpense(Request $request, Sale $sale)
    {
        $request->validate([
            'type' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'input_mode' => 'required|in:fixed,percent',
            'percent_value' => 'nullable|numeric|min:0',
            'amount' => 'nullable|string',
        ]);

        $rawAmount = str_replace(['.', ','], ['', ''], (string)$request->input('amount'));
        $amount = (float)$rawAmount;
        $percentValue = (float)$request->input('percent_value');

        if ($request->input('input_mode') === 'percent' && $percentValue > 0) {
            $amount = round($sale->subtotal * ($percentValue / 100));
        }

        \App\Models\SaleExpense::create([
            'sale_id' => $sale->id,
            'type' => $request->input('type'),
            'description' => $request->input('description'),
            'input_mode' => $request->input('input_mode'),
            'percent_value' => $percentValue,
            'amount' => $amount,
        ]);

        return back()->with('success', 'Đã thêm chi phí ngoài thành công!');
    }

    /**
     * Apply predefined payment template to sale milestones
     */
    public function applyPaymentTemplate(Request $request, Sale $sale)
    {
        $request->validate([
            'template_id' => 'required|exists:payment_templates,id',
        ]);

        $template = \App\Models\PaymentTemplate::with('items')->findOrFail($request->template_id);
        
        $hasPaid = $sale->paymentSchedules()->where('status', 'paid')->exists();
        if ($hasPaid) {
            return back()->with('error', 'Đơn hàng đã có đợt thanh toán hoàn tất, không thể thay đổi toàn bộ mẫu lộ trình.');
        }

        $sale->paymentSchedules()->delete();

        foreach ($template->items as $idx => $item) {
            $percentage = (float) $item->percentage;
            $amount = round($sale->total * ($percentage / 100));

            \App\Models\SalePaymentSchedule::create([
                'sale_id' => $sale->id,
                'template_id' => $template->id,
                'template_version' => $template->version ?? 1,
                'sort_order' => $idx + 1,
                'milestone_name' => $item->milestone_name,
                'percentage' => $percentage,
                'amount' => $amount,
                'trigger_type' => $item->trigger_type ?? 'MANUAL',
                'blocking_stage' => $item->blocking_stage ?? 'NONE',
                'due_base' => $item->due_base ?: 'contract_date',
                'due_days' => (int) ($item->due_days ?? 0),
                'required_docs' => $item->required_docs ?? 'UNC',
                'status' => 'unpaid',
            ]);
        }

        $sale->update([
            'payment_term_type' => 'template_' . $template->id,
            'payment_term' => $template->name . ($template->description ? ': ' . $template->description : ''),
        ]);

        return back()->with('success', 'Đã áp dụng mẫu điều khoản thanh toán "' . $template->name . '" thành công!');
    }

    /**
     * Save/Sync all milestones directly from show page
     */
    public function syncMilestones(Request $request, Sale $sale)
    {
        if ($sale->pl_status === 'approved' && !auth()->user()->can('editApprovedPnl', $sale)) {
            return back()->with('error', 'Đơn hàng đã được duyệt P&L, bạn không có quyền thay đổi điều khoản thanh toán.');
        }

        $hasPaid = $sale->paymentSchedules()->where('status', 'paid')->exists();
        if ($hasPaid) {
            return back()->with('error', 'Đơn hàng đã có đợt thanh toán hoàn tất, không thể thay đổi toàn bộ mẫu lộ trình.');
        }

        $validated = $request->validate([
            'template_id' => 'nullable|string',
            'milestones' => 'required|array|min:1',
            'milestones.*.milestone_name' => 'required|string|max:255',
            'milestones.*.percentage' => 'nullable|numeric|min:0|max:100',
            'milestones.*.amount' => 'nullable',
            'milestones.*.timing' => 'nullable|string',
            'milestones.*.required_before' => 'nullable|string',
            'milestones.*.is_blocking' => 'nullable|string',
            'milestones.*.due_days' => 'nullable|integer|min:0',
            'milestones.*.required_docs' => 'nullable|string',
            'milestones.*.status' => 'nullable|string',
            'milestones.*.confirmed_by' => 'nullable|string',
            'milestones.*.confirmed_at' => 'nullable|string',
            'milestones.*.proof_file_path' => 'nullable|string',
            'milestones.*.bod_approval_file_path' => 'nullable|string',
            'milestones.*.delegated_to_id' => 'nullable|integer',
        ]);

        $milestones = $validated['milestones'];
        
        // Recalculate amounts if needed
        foreach ($milestones as &$ms) {
            $pct = (float)($ms['percentage'] ?? 0);
            // Giữ số tiền đã nhập (syncPaymentSchedules chỉ tính lại khi lệch quá phạm vi làm tròn %)
            $enteredAmount = \App\Helpers\NumberHelper::parseMoney($ms['amount'] ?? 0);
            $ms['amount'] = $enteredAmount > 0 ? $enteredAmount : ($pct > 0 ? round($sale->total * ($pct / 100)) : 0);
        }
        unset($ms);

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            $sale->syncPaymentSchedules($milestones);

            $templateId = $request->input('template_id');
            if ($templateId && str_starts_with($templateId, 'template_')) {
                $rawId = str_replace('template_', '', $templateId);
                $tpl = \App\Models\PaymentTemplate::find($rawId);
                if ($tpl) {
                    $sale->update([
                        'payment_term_type' => 'template_' . $tpl->id,
                        'payment_term' => $tpl->name . ($tpl->description ? ': ' . $tpl->description : ''),
                    ]);
                }
            } elseif ($templateId === 'customer_default') {
                $sale->update(['payment_term_type' => 'customer_default']);
            } else {
                $sale->update(['payment_term_type' => 'custom']);
            }

            \Illuminate\Support\Facades\DB::commit();
            return back()->with('success', 'Đã lưu và áp dụng điều khoản thanh toán thành công!');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Add default expenses to sale
     */
    public function addDefaultExpenses(Sale $sale)
    {
        $defaults = \App\Models\SaleExpense::defaultExpenses();
        $added = 0;

        foreach ($defaults as $def) {
            $exists = $sale->expenses()->where('type', $def['type'])->exists();
            if (!$exists) {
                $sale->expenses()->create([
                    'type' => $def['type'],
                    'input_mode' => $def['input_mode'] ?? 'fixed',
                    'percent_value' => $def['percent_value'] ?? null,
                    'amount' => $def['amount'] ?? 0,
                    'description' => $def['description'] ?? '',
                ]);
                $added++;
            }
        }

        $sale->load('expenses');
        $this->syncOrderExpensesToPnlItems($sale);
        $sale->calculateMargin();
        $sale->save();

        return back()->with('success', "Đã thêm {$added} chi phí mặc định vào đơn hàng thành công!");
    }

    /**
     * Update/sync all expenses directly from show page
     */
    public function syncExpenses(Request $request, Sale $sale)
    {
        if (!$sale->isPlEditable()) {
            $statusText = $sale->pl_status === 'approved' ? 'đã được phê duyệt' : 'đang chờ duyệt';
            return back()->with('error', "Không thể chỉnh sửa chi phí đơn hàng khi P&L {$statusText}.");
        }

        $validated = $request->validate([
            'expenses' => 'nullable|array',
            'expenses.*.type' => 'required|string|max:255',
            'expenses.*.input_mode' => 'required|in:fixed,percent',
            'expenses.*.percent_value' => 'nullable|numeric|min:0',
            'expenses.*.amount' => 'nullable|numeric|min:0',
            'expenses.*.description' => 'nullable|string|max:500',
        ]);

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            $oldExpenseTypes = $sale->expenses()->pluck('type', 'id')->toArray();
            $sale->expenses()->delete();
            $newExpensesMap = [];

            if (!empty($validated['expenses'])) {
                $uniqueExpenses = collect($validated['expenses'])
                    ->filter(fn($e) => !empty(trim($e['type'] ?? '')))
                    ->unique(fn($e) => trim($e['type']))
                    ->values();

                foreach ($uniqueExpenses as $expense) {
                    $type = trim($expense['type']);
                    $inputMode = $expense['input_mode'] ?? 'fixed';
                    $amount = $inputMode === 'percent'
                        ? 0
                        : round(floatval($expense['amount'] ?? 0), 2);
                    $percentValue = $inputMode === 'percent'
                        ? round(floatval($expense['percent_value'] ?? 0), 2)
                        : null;

                    $newExp = \App\Models\SaleExpense::create([
                        'sale_id' => $sale->id,
                        'type' => $type,
                        'input_mode' => $inputMode,
                        'percent_value' => $percentValue,
                        'description' => $expense['description'] ?? '',
                        'amount' => $amount,
                    ]);

                    $oldId = array_search($type, $oldExpenseTypes);
                    if ($oldId !== false) {
                        $newExpensesMap[$oldId] = $newExp->id;
                        unset($oldExpenseTypes[$oldId]);
                    }
                }
            }

            // Sync order expenses to P&L items & calculate margin
            $sale->load('expenses', 'items.product');
            $this->syncOrderExpensesToPnlItems($sale);
            $sale->calculateMargin();
            $sale->save();

            \Illuminate\Support\Facades\DB::commit();
            return back()->with('success', 'Đã lưu và cập nhật toàn bộ chi phí đơn hàng thành công!');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return back()->with('error', 'Có lỗi khi cập nhật chi phí: ' . $e->getMessage());
        }
    }

    /**
     * Delete an expense from sale
     */
    public function deleteExpense(Sale $sale, \App\Models\SaleExpense $expense)
    {
        if ((int)$expense->sale_id !== (int)$sale->id) {
            abort(403);
        }

        $expense->delete();
        $sale->load('expenses');
        $this->syncOrderExpensesToPnlItems($sale);
        $sale->calculateMargin();
        $sale->save();

        return back()->with('success', 'Đã xóa chi phí thành công!');
    }

    /**
     * BOD approves exception for a specific milestone
     */
    public function approveMilestoneException(Request $request, Sale $sale, $index)
    {
        $user = auth()->user();
        $schedule = $sale->paymentSchedules()->skip($index)->first();
        if (!$schedule) {
            return back()->with('error', 'Mốc thanh toán không tồn tại.');
        }

        // Chỉ BOD / người được ủy quyền (cho đơn hoặc đợt này) duyệt; Sales gửi yêu cầu qua requestMilestoneException
        if (!$sale->canApprovePaymentException($user, $schedule)) {
            return back()->with('error', 'Chỉ BOD hoặc người được BOD ủy quyền mới duyệt được ngoại lệ thanh toán. Sales vui lòng dùng nút "Gửi BOD duyệt".');
        }

        if (!$sale->isPnlApproved()) {
            return back()->with('error', Sale::PNL_NOT_APPROVED_PAYMENT_MESSAGE);
        }

        $request->validate([
            'exception_reason' => 'nullable|string|max:1000',
            'reason' => 'nullable|string|max:1000',
            'bod_approval_file' => 'nullable|file|max:20480',
            'bod_approval_files' => 'nullable|array',
            'bod_approval_files.*' => 'file|max:20480',
        ]);

        $paths = [];
        if ($request->hasFile('bod_approval_file')) {
            $paths[] = $request->file('bod_approval_file')->store('milestone-exceptions/' . $sale->id, 'public');
        }
        if ($request->hasFile('bod_approval_files')) {
            foreach ($request->file('bod_approval_files') as $file) {
                $paths[] = $file->store('milestone-exceptions/' . $sale->id, 'public');
            }
        }

        $note = trim((string)($request->input('exception_reason') ?? $request->input('reason') ?? ''));
        // Duyệt theo yêu cầu Sales đã gửi cho đợt này: dùng lý do và tệp của yêu cầu (BOD có thể ghi chú thêm)
        $pendingRequest = $sale->paymentExceptionRequests()->where('schedule_id', $schedule->id)->pending()->first();
        $decisionNote = $note;
        if ($pendingRequest) {
            $paths = array_merge($pendingRequest->attachment_paths ?? [], $paths);
            $note = trim($pendingRequest->reason . ($decisionNote !== '' ? ' | BOD: ' . $decisionNote : ''));
        }
        if (empty($paths) && empty($note)) {
            return back()->with('error', 'Vui lòng nhập ghi chú lý do duyệt ngoại lệ hoặc đính kèm tệp phê duyệt.');
        }

        $oldStatus = $schedule->status;
        $schedule->status = 'exception_approved';
        $schedule->bod_approval_file_path = empty($paths) ? null : (count($paths) === 1 ? $paths[0] : json_encode($paths));
        $schedule->save();

        // Ghi log
        $logReason = !empty($note)
            ? 'Duyệt ngoại lệ đợt "' . $schedule->milestone_name . '". Lý do: ' . $note . ' (Người thực hiện: ' . $user->name . ')'
            : 'Đã duyệt ngoại lệ cho đợt: ' . $schedule->milestone_name . '. Người thực hiện: ' . $user->name;

        \App\Models\PaymentApprovalLog::create([
            'schedule_id' => $schedule->id,
            'sale_id' => $sale->id,
            'action' => 'bod_exception_approved',
            'old_value' => $oldStatus,
            'new_value' => 'exception_approved',
            'reason' => $logReason,
            'attachment_path' => empty($paths) ? null : (count($paths) === 1 ? $paths[0] : json_encode($paths)),
            'performed_by' => $user->id,
            'performed_at' => now(),
        ]);

        if ($pendingRequest) {
            $this->closePaymentExceptionRequest($pendingRequest, \App\Models\PaymentExceptionRequest::STATUS_APPROVED, $decisionNote);
        }

            // Notify Sales
            $salesPerson = $sale->user;
            if ($salesPerson) {
                \App\Models\Notification::create([
                    'user_id' => $salesPerson->id,
                    'type' => 'payment_alert',
                    'title' => 'Đợt thanh toán được duyệt ngoại lệ',
                    'message' => "Đợt " . ($schedule->milestone_name) . " của đơn {$sale->code} đã được duyệt ngoại lệ.",
                    'link' => route('sales.show', $sale->id),
                    'icon' => 'fas fa-unlock-alt',
                    'color' => 'blue',
                ]);
            }

            // Also notify PO/Logistics
            if ($schedule->blocking_stage) {
                $notifyRoles = [];
                if ($schedule->blocking_stage === 'BLOCK_PO_SEND') {
                    $notifyRoles = ['po', 'buyer', 'admin', 'super_admin'];
                } elseif ($schedule->blocking_stage === 'BLOCK_WAREHOUSE_EXPORT') {
                    $notifyRoles = ['warehouse', 'logistics', 'admin', 'super_admin'];
                }

                if (!empty($notifyRoles)) {
                    $recipientUsers = User::whereHas('roles', function($q) use ($notifyRoles) {
                        $q->whereIn('slug', $notifyRoles);
                    })->get();

                    foreach ($recipientUsers as $ru) {
                        \App\Models\Notification::create([
                            'user_id' => $ru->id,
                            'type' => 'payment_alert',
                            'title' => 'Ngoại lệ được phê duyệt',
                            'message' => "Đơn hàng {$sale->code} đã được mở khóa ngoại lệ cho giai đoạn {$schedule->blocking_stage}.",
                            'link' => route('sales.show', $sale->id),
                            'icon' => 'fas fa-shield-alt',
                            'color' => 'purple',
                        ]);
                    }
                }
            }

            return back()->with('success', 'Đã duyệt ngoại lệ thanh toán đợt thành công!');
    }

    /**
     * Sales gửi yêu cầu BOD duyệt ngoại lệ thanh toán toàn đơn (preload / xuất hàng trước thanh toán).
     */
    public function requestPaymentException(Request $request, Sale $sale)
    {
        if ($sale->is_payment_exception) {
            return back()->with('error', 'Đơn hàng đã được duyệt ngoại lệ thanh toán.');
        }

        return $this->storePaymentExceptionRequest($request, $sale, null);
    }

    /**
     * Sales gửi yêu cầu BOD duyệt ngoại lệ cho một đợt thanh toán.
     */
    public function requestMilestoneException(Request $request, Sale $sale, $index)
    {
        $schedule = $sale->paymentSchedules()->skip($index)->first();
        if (!$schedule) {
            return back()->with('error', 'Mốc thanh toán không tồn tại.');
        }
        if (in_array($schedule->status, ['paid', 'waived', 'exception_approved'], true)) {
            return back()->with('error', 'Đợt "' . $schedule->milestone_name . '" đã thanh toán hoặc đã được duyệt ngoại lệ.');
        }

        return $this->storePaymentExceptionRequest($request, $sale, $schedule);
    }

    private function storePaymentExceptionRequest(Request $request, Sale $sale, ?\App\Models\SalePaymentSchedule $schedule)
    {
        $user = auth()->user();
        if (!$sale->canRequestPaymentException($user) && !$sale->canApprovePaymentException($user, $schedule)) {
            return back()->with('error', 'Chỉ Sales phụ trách đơn hoặc quản lý Sales mới gửi được yêu cầu duyệt ngoại lệ.');
        }
        if (!$sale->isPnlApproved()) {
            return back()->with('error', Sale::PNL_NOT_APPROVED_PAYMENT_MESSAGE);
        }

        // Dùng chung form cũ: toàn đơn (note, payment_exception_files[]), từng đợt (exception_reason, bod_approval_files[])
        $request->validate([
            'note' => 'nullable|string|max:1000',
            'exception_reason' => 'nullable|string|max:1000',
            'payment_exception_files' => 'nullable|array',
            'payment_exception_files.*' => 'file|max:20480',
            'bod_approval_files' => 'nullable|array',
            'bod_approval_files.*' => 'file|max:20480',
        ]);
        $reason = trim((string) ($request->input('note') ?? $request->input('exception_reason') ?? ''));
        if ($reason === '') {
            return back()->with('error', 'Vui lòng nhập lý do cần duyệt ngoại lệ để BOD xem xét.');
        }

        $exists = $sale->paymentExceptionRequests()->pending()
            ->when($schedule, fn ($q) => $q->where('schedule_id', $schedule->id), fn ($q) => $q->whereNull('schedule_id'))
            ->exists();
        if ($exists) {
            return back()->with('error', 'Đã có yêu cầu duyệt ngoại lệ đang chờ BOD xử lý.');
        }

        $paths = [];
        foreach (array_merge($request->file('payment_exception_files', []), $request->file('bod_approval_files', [])) as $file) {
            $paths[] = $file->store('payment-exception-requests/' . $sale->id, 'public');
        }

        $exceptionRequest = $sale->paymentExceptionRequests()->create([
            'schedule_id' => $schedule?->id,
            'requested_by' => $user->id,
            'reason' => $reason,
            'attachment_paths' => $paths ?: null,
            'status' => \App\Models\PaymentExceptionRequest::STATUS_PENDING,
        ]);

        $target = $schedule ? 'đợt "' . $schedule->milestone_name . '"' : 'toàn đơn';
        \App\Models\PaymentApprovalLog::create([
            'schedule_id' => $schedule?->id,
            'sale_id' => $sale->id,
            'action' => 'exception_requested',
            'new_value' => 'pending',
            'reason' => "Gửi BOD duyệt ngoại lệ {$target}. Lý do: {$reason}",
            'attachment_path' => $paths ? (count($paths) === 1 ? $paths[0] : json_encode($paths)) : null,
            'performed_by' => $user->id,
            'performed_at' => now(),
        ]);

        foreach ($sale->paymentExceptionApproverIds($schedule) as $approverId) {
            if ($approverId === (int) $user->id) {
                continue;
            }
            \App\Models\Notification::create([
                'user_id' => $approverId,
                'type' => 'payment_exception_request',
                'title' => "Yêu cầu duyệt ngoại lệ thanh toán ({$sale->code})",
                'message' => "{$user->name} gửi yêu cầu duyệt ngoại lệ {$target} của đơn {$sale->code}: \"{$reason}\"",
                'link' => route('sales.show', $sale->id),
                'icon' => 'fas fa-shield-alt',
                'color' => 'red',
            ]);
        }

        return back()->with('success', 'Đã gửi yêu cầu duyệt ngoại lệ cho BOD. Đơn sẽ được mở khóa khi BOD duyệt.');
    }

    /**
     * BOD / người được ủy quyền từ chối yêu cầu duyệt ngoại lệ của Sales.
     */
    public function rejectPaymentExceptionRequest(Request $request, \App\Models\PaymentExceptionRequest $exceptionRequest)
    {
        $sale = $exceptionRequest->sale;
        $schedule = $exceptionRequest->schedule;
        if (!$sale->canApprovePaymentException(auth()->user(), $schedule)) {
            return back()->with('error', 'Chỉ BOD hoặc người được BOD ủy quyền mới từ chối được yêu cầu duyệt ngoại lệ.');
        }
        if ($exceptionRequest->status !== \App\Models\PaymentExceptionRequest::STATUS_PENDING) {
            return back()->with('error', 'Yêu cầu này đã được xử lý.');
        }

        $validated = $request->validate(['rejection_reason' => 'required|string|max:1000'], [
            'rejection_reason.required' => 'Vui lòng nhập lý do từ chối để Sales biết.',
        ]);

        $target = $schedule ? 'đợt "' . $schedule->milestone_name . '"' : 'toàn đơn';
        \App\Models\PaymentApprovalLog::create([
            'schedule_id' => $schedule?->id,
            'sale_id' => $sale->id,
            'action' => 'bod_exception_rejected',
            'old_value' => 'pending',
            'new_value' => 'rejected',
            'reason' => "Từ chối duyệt ngoại lệ {$target}. Lý do: {$validated['rejection_reason']}",
            'performed_by' => auth()->id(),
            'performed_at' => now(),
        ]);

        $this->closePaymentExceptionRequest($exceptionRequest, \App\Models\PaymentExceptionRequest::STATUS_REJECTED, $validated['rejection_reason']);

        return back()->with('success', 'Đã từ chối yêu cầu duyệt ngoại lệ và báo cho Sales.');
    }

    /**
     * Chốt yêu cầu (duyệt / từ chối) và báo cho người gửi + Sales phụ trách.
     */
    private function closePaymentExceptionRequest(\App\Models\PaymentExceptionRequest $exceptionRequest, string $status, ?string $note): void
    {
        $exceptionRequest->update([
            'status' => $status,
            'decided_by' => auth()->id(),
            'decided_at' => now(),
            'decision_note' => $note !== '' ? $note : null,
        ]);

        $sale = $exceptionRequest->sale;
        $target = $exceptionRequest->schedule ? 'đợt "' . $exceptionRequest->schedule->milestone_name . '"' : 'toàn đơn';
        $approved = $status === \App\Models\PaymentExceptionRequest::STATUS_APPROVED;
        $recipients = array_unique(array_filter(array_map('intval', [$exceptionRequest->requested_by, $sale->user_id])));
        foreach ($recipients as $userId) {
            // Sales phụ trách đã có thông báo "được duyệt ngoại lệ" riêng
            if ($userId === (int) auth()->id() || ($approved && $userId === (int) $sale->user_id)) {
                continue;
            }
            \App\Models\Notification::create([
                'user_id' => $userId,
                'type' => 'payment_exception_request',
                'title' => $approved ? "BOD đã duyệt ngoại lệ ({$sale->code})" : "BOD từ chối duyệt ngoại lệ ({$sale->code})",
                'message' => ($approved ? "Yêu cầu duyệt ngoại lệ {$target} của đơn {$sale->code} đã được duyệt." : "Yêu cầu duyệt ngoại lệ {$target} của đơn {$sale->code} bị từ chối.")
                    . ($note ? " Ghi chú: \"{$note}\"" : ''),
                'link' => route('sales.show', $sale->id),
                'icon' => $approved ? 'fas fa-check-circle' : 'fas fa-times-circle',
                'color' => $approved ? 'green' : 'red',
            ]);
        }
    }

    /**
     * BOD delegates exception approval of the whole sale to a specific user
     */
    public function delegateSaleException(Request $request, Sale $sale)
    {
        $user = auth()->user();
        if (!$user->hasRole('director') && !$user->hasRole('super_admin') && !$user->hasRole('admin')) {
            return back()->with('error', 'Chỉ BOD mới có quyền ủy quyền duyệt ngoại lệ.');
        }

        $request->validate([
            'delegate_user_id' => 'nullable|exists:users,id',
        ]);

        $delegateUserId = $request->input('delegate_user_id');
        $sale->payment_exception_delegated_to = $delegateUserId;
        $sale->save();

        if ($delegateUserId) {
            $delegateUser = User::find($delegateUserId);
            \App\Models\PaymentApprovalLog::create([
                'sale_id' => $sale->id,
                'action' => 'delegated',
                'new_value' => $delegateUser->name,
                'reason' => 'BOD delegated exception approval of this sale to ' . $delegateUser->name,
                'performed_by' => $user->id,
                'performed_at' => now(),
            ]);

            \App\Models\Notification::create([
                'user_id' => $delegateUserId,
                'type' => 'payment_alert',
                'title' => 'Bạn được ủy quyền duyệt ngoại lệ',
                'message' => "BOD đã ủy quyền cho bạn duyệt ngoại lệ thanh toán cho đơn hàng {$sale->code}.",
                'link' => route('sales.show', $sale->id),
                'icon' => 'fas fa-user-shield',
                'color' => 'indigo',
            ]);

            return back()->with('success', 'Đã ủy quyền duyệt ngoại lệ đơn hàng cho ' . $delegateUser->name . ' thành công!');
        } else {
            \App\Models\PaymentApprovalLog::create([
                'sale_id' => $sale->id,
                'action' => 'delegation_revoked',
                'reason' => 'BOD revoked exception approval delegation of this sale.',
                'performed_by' => $user->id,
                'performed_at' => now(),
            ]);

            return back()->with('success', 'Đã hủy ủy quyền duyệt ngoại lệ đơn hàng.');
        }
    }

    /**
     * BOD delegates exception approval of a specific milestone to a specific user
     */
    public function delegateMilestoneException(Request $request, Sale $sale, $index)
    {
        $user = auth()->user();
        if (!$user->hasRole('director') && !$user->hasRole('super_admin') && !$user->hasRole('admin')) {
            return back()->with('error', 'Chỉ BOD mới có quyền ủy quyền duyệt ngoại lệ.');
        }

        $request->validate([
            'delegate_user_id' => 'nullable|exists:users,id',
        ]);

        $schedule = $sale->paymentSchedules()->skip($index)->first();
        if (!$schedule) {
            return back()->with('error', 'Mốc thanh toán không tồn tại.');
        }

        $delegateUserId = $request->input('delegate_user_id');
        $schedule->delegated_to_id = $delegateUserId;
        $schedule->save();

        if ($delegateUserId) {
            $delegateUser = User::find($delegateUserId);
            \App\Models\PaymentApprovalLog::create([
                'schedule_id' => $schedule->id,
                'sale_id' => $sale->id,
                'action' => 'delegated',
                'new_value' => $delegateUser->name,
                'reason' => 'BOD delegated exception approval of milestone ' . $schedule->milestone_name . ' to ' . $delegateUser->name,
                'performed_by' => $user->id,
                'performed_at' => now(),
            ]);

            \App\Models\Notification::create([
                'user_id' => $delegateUserId,
                'type' => 'payment_alert',
                'title' => 'Bạn được ủy quyền duyệt ngoại lệ đợt',
                'message' => "BOD đã ủy quyền cho bạn duyệt ngoại lệ đợt {$schedule->milestone_name} cho đơn hàng {$sale->code}.",
                'link' => route('sales.show', $sale->id),
                'icon' => 'fas fa-user-shield',
                'color' => 'indigo',
            ]);

            return back()->with('success', 'Đã ủy quyền duyệt ngoại lệ đợt cho ' . $delegateUser->name . ' thành công!');
        } else {
            \App\Models\PaymentApprovalLog::create([
                'schedule_id' => $schedule->id,
                'sale_id' => $sale->id,
                'action' => 'delegation_revoked',
                'reason' => 'BOD revoked exception approval delegation of milestone ' . $schedule->milestone_name . '.',
                'performed_by' => $user->id,
                'performed_at' => now(),
            ]);

            return back()->with('success', 'Đã hủy ủy quyền duyệt ngoại lệ đợt.');
        }
    }

    /**
     * Update delivery date
     */
    public function updateDeliveryDate(Request $request, Sale $sale)
    {
        $request->validate([
            'delivery_date' => 'required|date',
        ]);

        $date = $request->input('delivery_date');
        $sale->update(['delivery_date' => $date]);
        $sale->updateMilestoneDueDates();
        
        $sale->checkAndAutoRecordCompletion();
        if ($sale->status === 'approved') {
            $sale->update(['status' => 'shipping']);
        }

        // Also update any completed export voucher linked to this sale
        $completedExport = \App\Models\Export::where('reference_id', $sale->id)
            ->where('reference_type', 'sale')
            ->where('status', 'completed')
            ->latest()
            ->first();
        if ($completedExport) {
            $completedExport->update(['date' => $date]);
        }

        return back()->with('success', 'Đã cập nhật ngày giao hàng thành công và tính lại các hạn thanh toán.');
    }

    public function createPartialExport(Request $request, Sale $sale)
    {
        $this->authorize('update', $sale);

        if ($sale->status !== 'approved' && $sale->status !== 'shipping') {
            return back()->with('error', 'Đơn hàng bán chưa được duyệt. Không thể tạo yêu cầu xuất kho.');
        }

        // Cho phép Sales tạo yêu cầu xuất kho song song với tiến trình xuất hóa đơn.
        // Việc kiểm tra hóa đơn đã phát hành hay chưa sẽ do Admin kiểm soát ở bước duyệt phiếu xuất kho.

        $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'items' => 'required|array',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|integer|min:0',
        ]);

        $itemsToExport = [];
        $totalQty = 0;

        DB::beginTransaction();
        try {
            foreach ($request->items as $itemData) {
                $productId = $itemData['product_id'];
                $qty = (int)$itemData['qty'];

                if ($qty <= 0) continue;

                // Tính số lượng tối đa có thể xuất cho sản phẩm này
                $totalOrdered = \App\Models\SaleItem::where('sale_id', $sale->id)
                    ->where('product_id', $productId)
                    ->sum('quantity');

                $totalExported = \App\Models\ExportItem::whereHas('export', function ($q) use ($sale) {
                        $q->where('reference_type', 'sale')
                          ->where('reference_id', $sale->id)
                          ->whereNotIn('status', ['cancelled', 'rejected']);
                    })
                    ->where('product_id', $productId)
                    ->sum('quantity');

                $remaining = $totalOrdered - $totalExported;

                if ($qty > $remaining) {
                    throw new \Exception("Số lượng xuất cho sản phẩm ID {$productId} ({$qty}) vượt quá số lượng còn lại có thể xuất ({$remaining}).");
                }

                $salespersonName = $sale->employee?->name ?? $sale->user?->name;
                $saleItem = \App\Models\SaleItem::where('sale_id', $sale->id)
                    ->where('product_id', $productId)
                    ->first();

                $isFromStock = $saleItem ? (bool) $saleItem->is_from_stock : false;
                // Giữ hàng áp dụng cho Kho runrate và Kho license. Hàng tồn ở kho khác (VD tồn cũ kho dự án) không giữ được
                // nên xuất theo số lượng khả dụng (hàng dự án đặt riêng cho đơn khác vẫn bị loại).
                $holdableIds = \App\Models\Warehouse::holdableIds();
                $runrateWarehouseId = \App\Models\Warehouse::where('code', 'WH_RUNRATE')->value('id');
                $requiresHold = in_array((int) $request->warehouse_id, $holdableIds, true)
                    && ($isFromStock || ($runrateWarehouseId && (int) $request->warehouse_id === (int) $runrateWarehouseId));

                if ($requiresHold) {
                    $heldBySales = \App\Models\ProductItem::where('product_id', $productId)
                        ->where('warehouse_id', $request->warehouse_id)
                        ->where('status', \App\Models\ProductItem::STATUS_IN_STOCK)
                        ->where('borrower', $salespersonName)
                        ->sum('quantity');

                    if ($qty > $heldBySales) {
                        $productName = $saleItem ? $saleItem->product_name : "ID: {$productId}";
                        throw new \Exception("Sản phẩm '{$productName}' là hàng bán có sẵn trong kho, nhưng Sales ({$salespersonName}) chỉ đang giữ {$heldBySales}/{$qty} cái trong kho này. Vui lòng tạo 'Yêu cầu giữ hàng' để giữ hàng trước khi xuất.");
                    }
                } else {
                    $availableForSales = \App\Models\ProductItem::where('product_id', $productId)
                        ->where('warehouse_id', $request->warehouse_id)
                        ->where('status', \App\Models\ProductItem::STATUS_IN_STOCK)
                        ->notCqLockedForOthers($sale->id) // Hàng yêu cầu CQ đặt riêng cho đơn khác
                        ->where(function ($q) use ($salespersonName) {
                            $q->whereNull('borrower')->orWhere('borrower', '');
                            if ($salespersonName) {
                                $q->orWhere('borrower', $salespersonName);
                            }
                        })
                        ->sum('quantity');

                    if ($qty > $availableForSales) {
                        $productName = $saleItem ? $saleItem->product_name : "ID: {$productId}";
                        $heldByOthersCount = \App\Models\ProductItem::where('product_id', $productId)
                            ->where('warehouse_id', $request->warehouse_id)
                            ->where('status', \App\Models\ProductItem::STATUS_IN_STOCK)
                            ->whereNotNull('borrower')
                            ->where('borrower', '!=', '')
                            ->when($salespersonName, fn($q) => $q->where('borrower', '!=', $salespersonName))
                            ->sum('quantity');

                        $msg = "Số lượng xuất cho sản phẩm '{$productName}' ({$qty}) vượt quá số lượng khả dụng trong kho được chọn ({$availableForSales}).";
                        if ($heldByOthersCount > 0) {
                            $msg .= " (Hiện có {$heldByOthersCount} sản phẩm đang được Sales khác giữ. Vui lòng tạo yêu cầu giữ hàng trước nếu cần xuất hàng này).";
                        }
                        throw new \Exception($msg);
                    }
                }

                $itemsToExport[] = [
                    'product_id' => $productId,
                    'quantity' => $qty,
                    'unit_price' => $saleItem ? $saleItem->price : 0,
                    'total' => $saleItem ? ($saleItem->price * $qty) : 0,
                    'is_liquidation' => $saleItem ? $saleItem->is_liquidation : false,
                    'product_name' => $saleItem ? $saleItem->product_name : '',
                ];

                $totalQty += $qty;
            }

            if (empty($itemsToExport)) {
                return back()->with('error', 'Vui lòng chọn số lượng xuất lớn hơn 0 cho ít nhất một sản phẩm.');
            }

            // Tạo mã code cho phiếu xuất
            $dateStr = date('Ymd');
            $prefix = 'EXP-' . $dateStr . '-';
            $lastExport = \App\Models\Export::where('code', 'like', $prefix . '%')
                ->orderBy('code', 'desc')
                ->first();
            if ($lastExport) {
                $parts = explode('-', $lastExport->code);
                $lastSeq = (int) end($parts);
                $nextSeq = $lastSeq + 1;
            } else {
                $nextSeq = 1;
            }
            $exportCode = $prefix . sprintf('%04d', $nextSeq);

            $export = \App\Models\Export::create([
                'code' => $exportCode,
                'warehouse_id' => $request->warehouse_id,
                'project_id' => $sale->project_id,
                'customer_id' => $sale->customer_id,
                'date' => now(),
                'employee_id' => auth()->id(),
                'total_qty' => $totalQty,
                'reference_type' => 'sale',
                'reference_id' => $sale->id,
                'note' => $request->note ?? "Yêu cầu xuất kho (một phần) từ đơn hàng {$sale->code}",
                'status' => 'draft',
            ]);

            foreach ($itemsToExport as $item) {
                \App\Models\ExportItem::create([
                    'export_id' => $export->id,
                    'product_id' => $item['product_id'],
                    'warehouse_id' => $request->warehouse_id, // Kho đã kiểm tra tồn ở trên
                    'quantity' => $item['quantity'],
                    'requested_quantity' => $item['quantity'],
                    'is_liquidation' => $item['is_liquidation'],
                    'unit_price' => $item['unit_price'],
                    'total' => $item['total'],
                    'comments' => "Yêu cầu xuất cho sản phẩm {$item['product_name']} (Số lượng: {$item['quantity']})",
                ]);
            }

            DB::commit();

            $export->update(['status' => 'pending_admin']);

            // Thông báo cho Admin/Sales Manager
            $admins = \App\Models\User::whereHas('roles', function($q) {
                $q->whereIn('slug', ['super_admin', 'admin', 'sales_manager']);
            })->get();
            foreach ($admins as $admin) {
                \App\Models\Notification::create([
                    'user_id' => $admin->id,
                    'type' => 'export_request',
                    'title' => 'Yêu cầu xuất kho mới',
                    'message' => auth()->user()->name . " đã gửi yêu cầu xuất kho {$export->code} chờ duyệt.",
                    'link' => route('exports.show', $export->id),
                    'icon' => 'fas fa-file-export',
                    'color' => 'blue',
                ]);
            }

            return back()->with('success', "Đã tạo yêu cầu xuất kho {$export->code} và gửi duyệt Admin thành công!");

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Lỗi khi tạo yêu cầu xuất: ' . $e->getMessage());
        }
    }

    private function calculateTimeline($requested, $ordered, $received, $poItems, $sale = null, $prCreatedAt = null)
    {
        $statusWeights = [
            'draft' => 0,
            'pending_approval' => 1,
            'approved' => 2,
            'sent' => 3,
            'confirmed' => 4,
            'shipping' => 5,
            'partial_received' => 6,
            'received' => 7,
        ];

        $representativePo = null;
        $maxStatusWeight = -1;

        foreach ($poItems as $poItem) {
            $po = $poItem instanceof \App\Models\PurchaseOrder ? $poItem : ($poItem->purchaseOrder ?? null);
            if ($po) {
                $weight = $statusWeights[$po->status] ?? 0;
                if ($weight > $maxStatusWeight) {
                    $maxStatusWeight = $weight;
                    $representativePo = $po;
                }
            }
        }

        $timeline = [];

        // 1. PR
        $timeline['pr'] = [
            'label' => 'Yêu cầu (PR)',
            'status' => 'completed',
            'date' => $prCreatedAt ? \Carbon\Carbon::parse($prCreatedAt)->format('d/m/Y') : null,
            'details' => $prCreatedAt ? 'Yêu cầu mua hàng (PR) đã được tạo.' : 'Đơn hàng mua trực tiếp (không qua PR).'
        ];

        // 2. PO
        $poStatus = 'pending';
        $poDate = null;
        $poDetails = 'Chưa đặt hàng (PO).';
        if ($ordered > 0) {
            $poDate = $representativePo ? ($representativePo->order_date ? $representativePo->order_date->format('d/m/Y') : null) : null;
            if ($ordered >= $requested) {
                $poStatus = 'completed';
                $poDetails = "Đã đặt đủ số lượng ({$ordered}/{$requested}).";
            } else {
                $poStatus = 'active';
                $poDetails = "Đang đặt hàng ({$ordered}/{$requested}).";
            }
        }
        $timeline['po'] = [
            'label' => 'Đặt hàng (PO)',
            'status' => $poStatus,
            'date' => $poDate,
            'details' => $poDetails
        ];

        // 3. Vendor Confirm
        $vcStatus = 'pending';
        $vcDate = null;
        $vcDetails = 'Nhà cung cấp chưa xác nhận.';
        if ($representativePo) {
            $confirmedAt = $representativePo->confirmed_at;
            $poStatusVal = $representativePo->status;
            if (in_array($poStatusVal, ['confirmed', 'shipping', 'partial_received', 'received']) || $confirmedAt) {
                $vcStatus = 'completed';
                $vcDate = $confirmedAt ? $confirmedAt->format('d/m/Y') : null;
                $vcDetails = 'Nhà cung cấp đã xác nhận đơn hàng.';
            } elseif ($poStatusVal === 'sent') {
                $vcStatus = 'active';
                $vcDetails = 'Đang chờ nhà cung cấp xác nhận.';
            }
        }
        $timeline['vendor_confirm'] = [
            'label' => 'Vendor Confirm',
            'status' => $vcStatus,
            'date' => $vcDate,
            'details' => $vcDetails
        ];

        // 4. Sản xuất
        $prodStatus = 'pending';
        $prodDate = null;
        $prodDetails = 'Chưa bắt đầu sản xuất.';
        if ($vcStatus === 'completed' && $representativePo) {
            $releaseDate = $representativePo->manufacturer_release_date;
            $poStatusVal = $representativePo->status;
            if (in_array($poStatusVal, ['shipping', 'partial_received', 'received'])) {
                $prodStatus = 'completed';
                $prodDate = $releaseDate ? $releaseDate->format('d/m/Y') : null;
                $prodDetails = 'Đã sản xuất xong.';
            } else {
                $prodStatus = 'active';
                $prodDate = $releaseDate ? $releaseDate->format('d/m/Y') : null;
                $prodDetails = $releaseDate ? 'Dự kiến sản xuất xong ngày ' . $releaseDate->format('d/m/Y') . '.' : 'Đang sản xuất.';
            }
        }
        $timeline['production'] = [
            'label' => 'Sản xuất',
            'status' => $prodStatus,
            'date' => $prodDate,
            'details' => $prodDetails
        ];

        // 5. Xuất kho hãng
        $mfgExportStatus = 'pending';
        $mfgExportDate = null;
        $mfgExportDetails = 'Hãng chưa xuất kho.';
        if ($prodStatus === 'completed' && $representativePo) {
            $releaseDate = $representativePo->manufacturer_release_date;
            $poStatusVal = $representativePo->status;
            if (in_array($poStatusVal, ['shipping', 'partial_received', 'received']) || ($releaseDate && $releaseDate->isPast())) {
                $mfgExportStatus = 'completed';
                $mfgExportDate = $releaseDate ? $releaseDate->format('d/m/Y') : null;
                $mfgExportDetails = 'Hãng đã xuất kho.';
            } else {
                $mfgExportStatus = 'active';
                $mfgExportDetails = 'Chờ hãng xuất kho.';
            }
        }
        $timeline['mfg_export'] = [
            'label' => 'Xuất kho hãng',
            'status' => $mfgExportStatus,
            'date' => $mfgExportDate,
            'details' => $mfgExportDetails
        ];

        // 6. Đang vận chuyển
        $transStatus = 'pending';
        $transDate = null;
        $transDetails = 'Chưa vận chuyển.';
        if ($mfgExportStatus === 'completed' && $representativePo) {
            $arrivalDate = $representativePo->expected_arrival_date;
            $poStatusVal = $representativePo->status;
            if (in_array($poStatusVal, ['shipping', 'partial_received'])) {
                $transStatus = 'active';
                $transDate = $arrivalDate ? $arrivalDate->format('d/m/Y') : null;
                $transDetails = $arrivalDate ? 'Dự kiến về VN ngày ' . $arrivalDate->format('d/m/Y') . '.' : 'Đang trên đường vận chuyển.';
            } elseif ($poStatusVal === 'received') {
                $transStatus = 'completed';
                $transDetails = 'Vận chuyển đã hoàn tất.';
            } else {
                $transStatus = 'active';
                $transDetails = 'Đang xử lý vận chuyển.';
            }
        }
        $timeline['transit'] = [
            'label' => 'Đang vận chuyển',
            'status' => $transStatus,
            'date' => $transDate,
            'details' => $transDetails
        ];

        // 7. Đã về VN
        $vnStatus = 'pending';
        $vnDate = null;
        $vnDetails = 'Chưa về VN.';
        if ($representativePo) {
            $arrivalDate = $representativePo->expected_arrival_date;
            $actualDelivery = $representativePo->actual_delivery;
            $poStatusVal = $representativePo->status;

            if ($actualDelivery || in_array($poStatusVal, ['partial_received', 'received'])) {
                $vnStatus = 'completed';
                $vnDate = $actualDelivery ? $actualDelivery->format('d/m/Y') : ($arrivalDate ? $arrivalDate->format('d/m/Y') : null);
                $vnDetails = 'Hàng đã về Việt Nam.';
            } elseif ($transStatus === 'active') {
                if ($arrivalDate && $arrivalDate->isPast()) {
                    $vnStatus = 'active';
                    $vnDetails = 'Đang làm thủ tục thông quan tại VN.';
                }
            }
        }
        $timeline['arrived_vn'] = [
            'label' => 'Đã về VN',
            'status' => $vnStatus,
            'date' => $vnDate,
            'details' => $vnDetails
        ];

        // 8. Đã nhập kho
        $whStatus = 'pending';
        $whDate = null;
        $whDetails = 'Chưa nhập kho.';
        if ($received > 0) {
            $whDate = $representativePo ? ($representativePo->actual_delivery ? $representativePo->actual_delivery->format('d/m/Y') : null) : null;
            if ($received >= $requested) {
                $whStatus = 'completed';
                $whDetails = "Đã nhập kho đủ ({$received}/{$requested}).";
            } else {
                $whStatus = 'active';
                $whDetails = "Đã nhập kho một phần ({$received}/{$requested}).";
            }
        } elseif ($vnStatus === 'completed') {
            $whStatus = 'active';
            $whDetails = 'Đang chờ thủ tục nhập kho.';
        }
        $timeline['warehouse_received'] = [
            'label' => 'Đã nhập kho',
            'status' => $whStatus,
            'date' => $whDate,
            'details' => $whDetails
        ];

        // 9. Đã giao Sales
        $saleStatus = 'pending';
        $saleDate = null;
        $saleDetails = 'Chưa bàn giao.';
        if ($sale) {
            $saleStatusVal = $sale->status;
            $deliveryDate = $sale->delivery_date;
            if ($saleStatusVal === 'completed' || ($deliveryDate && $deliveryDate->isPast())) {
                $saleStatus = 'completed';
                $saleDate = $deliveryDate ? $deliveryDate->format('d/m/Y') : null;
                $saleDetails = 'Đã bàn giao cho Sales/Khách hàng.';
            } elseif ($whStatus === 'completed' || $saleStatusVal === 'shipping') {
                $saleStatus = 'active';
                $saleDetails = 'Đang chuẩn bị bàn giao.';
            }
        }
        $timeline['delivered_sales'] = [
            'label' => 'Đã giao Sales',
            'status' => $saleStatus,
            'date' => $saleDate,
            'details' => $saleDetails
        ];

        return $timeline;
    }

    /**
     * A sales header can point to one project while individual items point to
     * others.  This is allowed, but must be an explicit user decision because
     * it affects Partner/EU and downstream PO grouping.
     */
    private function hasMultipleProjects(array $products, mixed $headerProjectId): bool
    {
        $projectIds = collect($products)
            ->map(fn (array $product) => $product['project_id'] ?? $headerProjectId)
            ->filter(fn ($projectId) => filled($projectId))
            ->map(fn ($projectId) => (int) $projectId)
            ->unique();

        return $projectIds->count() > 1;
    }

    /**
     * Persist an expiry date per serial while retaining the legacy shared
     * expiry date as a fallback for existing order requests.
     */
    /**
     * Form yêu cầu đặt hàng gom S/N + hạn của mỗi dòng thành JSON (serial_number_json, serial_expiry_dates_json)
     * để đơn số lượng lớn không vượt max_input_vars của PHP. Giải nén lại về mảng trước khi validate.
     */
    private function unpackOrderRequestSerials(Request $request): void
    {
        $items = $request->input('order_request_items');
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $key => $item) {
            if (!is_array($item)) {
                continue;
            }
            foreach (['serial_number', 'serial_expiry_dates'] as $field) {
                if (!array_key_exists($field . '_json', $item)) {
                    continue;
                }
                $decoded = json_decode((string) $item[$field . '_json'], true);
                $items[$key][$field] = is_array($decoded) ? $decoded : [];
                unset($items[$key][$field . '_json']);
            }

            // Cột số lượng là decimal nên form sửa gửi lại "2.00", validate integer sẽ từ chối
            $quantity = $item['quantity'] ?? null;
            if (is_numeric($quantity) && floor((float) $quantity) == (float) $quantity) {
                $items[$key]['quantity'] = (int) $quantity;
            }
        }

        $request->merge(['order_request_items' => $items]);
    }

    private function orderRequestValidationMessages(): array
    {
        return [
            'order_request_items.required' => 'Yêu cầu đặt hàng phải có ít nhất 1 sản phẩm.',
            'order_request_items.min' => 'Yêu cầu đặt hàng phải có ít nhất 1 sản phẩm.',
            'order_request_items.*.vendor_id.required' => ':attribute chưa được chọn.',
            'order_request_items.*.vendor_id.exists' => ':attribute không còn trong danh sách, vui lòng chọn lại.',
            'order_request_items.*.type.required' => ':attribute chưa được chọn.',
            'order_request_items.*.quantity.integer' => ':attribute phải là số nguyên.',
            'order_request_items.*.quantity.min' => ':attribute phải từ 1 trở lên.',
            'order_request_items.*.pos_id.required' => ':attribute không được để trống (trường hợp mới có thể nhập "New Partner").',
            'other_distributor_name.required_if' => 'Đã tick "License từ NPP khác" thì phải nhập tên Nhà phân phối (VD: VIETNET) để PO gom đúng nhóm NPP khác.',
            'order_request_files.required' => 'Bắt buộc đính kèm ít nhất 1 file khi gửi yêu cầu đặt hàng.',
            'order_request_files.min' => 'Bắt buộc đính kèm ít nhất 1 file khi gửi yêu cầu đặt hàng.',
            'order_request_files.*.max' => 'File đính kèm không được vượt quá 20MB.',
        ];
    }

    /** Tên cột theo từng dòng để lỗi hiện "Dòng 4 (FG-100F): Type ..." thay vì tên biến. */
    private function orderRequestValidationAttributes(Request $request): array
    {
        $attributes = [
            'order_request_items' => 'Danh sách sản phẩm',
            'order_request_note' => 'Ghi chú',
            'other_distributor_name' => 'Tên Nhà phân phối',
            'order_request_files' => 'File đính kèm',
            'order_request_files.*' => 'File đính kèm',
        ];
        $columns = [
            'vendor_id' => 'Vendor', 'type' => 'Type', 'needs_cq' => 'Cấp CQ', 'part_number' => 'Part Number',
            'product_id' => 'Sản phẩm', 'sale_item_id' => 'Sản phẩm trên đơn bán', 'quantity' => 'Qty', 'unit' => 'Unit',
            'serial_number' => 'S/N', 'serial_expiry_dates' => 'Hạn S/N', 'exp_date' => 'Exp date', 'si_name' => 'SI Name',
            'pos_id' => 'POS ID', 'eu_name' => 'EU Name', 'mst' => 'MST', 'address' => 'Address',
        ];

        $items = $request->input('order_request_items');
        $row = 0;
        // Đếm theo thứ tự trên bảng, vì chỉ số có thể bị cách quãng khi đã xóa dòng
        foreach (is_array($items) ? $items : [] as $index => $item) {
            $partNumber = is_array($item) && is_string($item['part_number'] ?? null) ? trim($item['part_number']) : '';
            $label = 'Dòng ' . ++$row . ($partNumber !== '' ? " ({$partNumber})" : '') . ': ';
            foreach ($columns as $field => $name) {
                $attributes["order_request_items.{$index}.{$field}"] = $label . $name;
            }
            $expiryDates = is_array($item) ? ($item['serial_expiry_dates'] ?? null) : null;
            foreach (is_array($expiryDates) ? array_keys($expiryDates) : [] as $position => $key) {
                $attributes["order_request_items.{$index}.serial_expiry_dates.{$key}"] = $label . 'Hạn S/N thứ ' . ($position + 1);
            }
        }

        return $attributes;
    }

    private function buildSerialExpiryDates(mixed $serials, mixed $expiryDates, mixed $sharedExpiry): array
    {
        $serials = is_array($serials)
            ? $serials
            : (blank($serials) ? [] : preg_split('/\s*,\s*/', (string) $serials));
        $expiryDates = is_array($expiryDates) ? $expiryDates : [];
        $result = [];

        foreach ($serials as $index => $serial) {
            $serial = trim((string) $serial);
            if ($serial === '') {
                continue;
            }

            $result[$serial] = filled($expiryDates[$index] ?? null)
                ? $expiryDates[$index]
                : $sharedExpiry;
        }

        return $result;
    }

    /** Build trusted deal flags. Trade up is inherited from its registered project. */
    private function resolveDealFlags(array $validated, Request $request, ?int $projectId = null): array
    {
        $projectId = $projectId ?? ($validated['project_id'] ?? null);
        $project = !empty($projectId)
            ? Project::select('id', 'deal_type')->find($projectId)
            : null;
        $matrix = $validated['trade_up_matrix'] ?? 'none';
        $isProjectTradeUp = $project?->deal_type === 'trade_up';

        $isFulfill = $request->boolean('is_fulfill');

        // Trade up không bắt buộc gán dự án (VD: trade up runrate theo quy định hãng không cần ĐKDA).

        if ($isProjectTradeUp && $matrix === 'none') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'trade_up_matrix' => 'Đơn tạo từ ĐKDA Trade up phải chọn đúng hoặc không đúng matrix.',
            ]);
        }

        $isLicenseVnet = $request->boolean('is_license_vnet');
        if (!$isLicenseVnet) {
            $items = $request->input('items', $request->input('products', []));
            if (is_array($items)) {
                $isLicenseVnet = collect($items)->contains(fn($it) => ($it['deal_item_type'] ?? '') === 'license_vnet');
            }
        }

        return [
            'is_license_vnet' => $isLicenseVnet,
            'is_fulfill' => $isFulfill,
            'trade_up_matrix' => $matrix,
            'ohf_cost_added' => $matrix === 'incorrect' && $request->boolean('ohf_cost_added'),
        ];
    }

    /**
     * Tên NPP khác cấp license: chuẩn hóa theo danh mục Nhà cung cấp để mọi đơn cùng NPP gom chung
     * ở Gom đơn (không phân biệt hoa/thường, khoảng trắng: "vietnet " = "Viet Net" = "VietNet").
     * NPP chưa có trong danh mục thì tự tạo Nhà cung cấp mới (để PO team tạo PO cho NPP đó được).
     */
    private function resolveOtherDistributorName(Request $request): ?string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $request->input('other_distributor_name')));
        if (!$request->boolean('is_license_from_other_distributor') || $name === '') {
            return $name !== '' ? $name : null;
        }

        $key = mb_strtolower(preg_replace('/\s+/u', '', $name));
        if ($key === 'vnet') {
            $name = 'VIETNET';
            $key = 'vietnet';
        }
        $supplier = \App\Models\Supplier::whereRaw("LOWER(REPLACE(name, ' ', '')) = ?", [$key])->first();

        if (!$supplier) {
            $lastNo = \App\Models\Supplier::where('code', 'like', 'SUP%')->pluck('code')
                ->map(fn ($c) => (int) preg_replace('/\D/', '', $c))->max() ?? 0;
            $supplier = \App\Models\Supplier::create([
                'code' => 'SUP' . str_pad((string) ($lastNo + 1), 4, '0', STR_PAD_LEFT),
                'name' => mb_substr($name, 0, 255),
                'email' => '',
                'phone' => '',
                'note' => 'Tự tạo từ yêu cầu đặt hàng (license từ NPP khác) bởi ' . (auth()->user()->name ?? 'hệ thống'),
            ]);
        }

        return $supplier->name;
    }

    /** Trade up requires one serial per hardware item before an order request can be sent. */
    private function validateTradeUpOrderRequestSerials(Sale $sale, array $items, bool $isDraft): void
    {
        if ($isDraft || $sale->trade_up_matrix === 'none') {
            return;
        }

        foreach ($items as $index => $item) {
            // Mã kết thúc bằng -R không thuộc diện trade up nên không cần S/N thiết bị cũ
            if (strtoupper((string) ($item['type'] ?? '')) !== 'HW'
                || preg_match('/-R$/i', trim((string) ($item['part_number'] ?? '')))) {
                continue;
            }

            $serials = is_array($item['serial_number'] ?? null)
                ? $item['serial_number']
                : preg_split('/\s*,\s*/', (string) ($item['serial_number'] ?? ''));
            $count = count(array_filter($serials, fn ($serial) => trim((string) $serial) !== ''));
            $quantity = (int) ($item['quantity'] ?? 0);

            if ($quantity < 1 || $count !== $quantity) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "order_request_items.{$index}.serial_number" => "Đơn Trade up yêu cầu nhập đủ {$quantity} S/N cho dòng HW " . ($item['part_number'] ?? '') . '.',
                ]);
            }
        }
    }

    /** Ensure a saved payment schedule always represents the whole order. */
    private function validatePaymentTermPercentages(array $paymentTerms): ?string
    {
        if (empty($paymentTerms)) {
            return null;
        }

        $totalPercent = collect($paymentTerms)
            ->filter(fn ($term) => is_array($term) && filled($term['milestone_name'] ?? null))
            ->sum(fn ($term) => (float) ($term['percentage'] ?? 0));

        return abs($totalPercent - 100) > 0.01
            ? 'Tổng tỷ lệ các đợt thanh toán phải bằng 100%.'
            : null;
    }

    /**
     * Orders worth at least the configured large order threshold (default 1 billion VND)
     * may not be configured as a single 100% payment collected only after delivery.
     * Splitting the schedule or collecting a pre-order/pre-export milestone remains allowed.
     */
    private function validateLargeOrderPaymentTerms(array $paymentTerms, float $total): ?string
    {
        $threshold = (float) Setting::get('large_order_post_delivery_threshold', 1000000000);
        if ($threshold <= 0 || $total < $threshold || empty($paymentTerms)) {
            return null;
        }

        $totalPercent = collect($paymentTerms)->sum(fn ($term) => (float) ($term['percentage'] ?? $term['percent'] ?? 0));
        $allAfterDelivery = collect($paymentTerms)->every(function ($term) {
            $timing = $term['timing'] ?? null;
            $requiredBefore = $term['required_before'] ?? null;

            return in_array($timing, ['after_delivery', 'after_invoice'], true)
                || $requiredBefore === 'after_delivery';
        });

        $formattedThreshold = $threshold >= 1_000_000_000
            ? rtrim(rtrim(number_format($threshold / 1_000_000_000, 2, '.', ''), '0'), '.') . ' tỷ đồng'
            : number_format($threshold, 0, ',', '.') . ' VNĐ';

        return $totalPercent >= 99.99 && $allAfterDelivery
            ? "Đơn hàng từ {$formattedThreshold} không được áp dụng thanh toán 100% sau giao hàng. Vui lòng thiết lập ít nhất một đợt thanh toán trước đặt hàng hoặc trước xuất hàng."
            : null;
    }
}
