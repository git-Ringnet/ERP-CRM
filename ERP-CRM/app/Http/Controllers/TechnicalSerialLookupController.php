<?php

namespace App\Http\Controllers;

use App\Exports\TechnicalSerialLookupExport;
use App\Models\Customer;
use App\Models\ProductItem;
use App\Models\TechnicalTicket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * TECH 13: Tra cứu Serial Number và license đã bán cho bộ phận kỹ thuật.
 * - Leader kỹ thuật / Quản trị: xem toàn bộ.
 * - Kỹ sư: chỉ xem dữ liệu liên quan ticket / khách hàng được giao.
 * - Chỉ hiển thị thông tin phục vụ hỗ trợ, không hiển thị thông tin thương mại (giá, chi phí, lợi nhuận).
 */
class TechnicalSerialLookupController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        [$query, $isLeader, $scope] = $this->buildQuery($request);

        $items = $query->orderByDesc('product_items.updated_at')->paginate(25)->withQueryString();

        $customers = Customer::query()
            ->when($scope !== null, fn ($q) => $q->whereIn('id', $scope['customer_ids'] ?: [0]))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('technical.serial_lookup.index', compact('items', 'customers', 'isLeader'));
    }

    /**
     * Xuất Excel theo bộ lọc hiện tại: Company (EU), Serial Number, Reseller (SI), Model Name, AM.
     */
    public function export(Request $request)
    {
        [$query] = $this->buildQuery($request);
        $items = $query->orderByDesc('product_items.updated_at')->get();

        return Excel::download(new TechnicalSerialLookupExport($items), 'Tra_cuu_SN_' . now()->format('Ymd_His') . '.xlsx');
    }

    /** @return array{0: \Illuminate\Database\Eloquent\Builder, 1: bool, 2: ?array} */
    protected function buildQuery(Request $request): array
    {
        $user = auth()->user();
        if (!TechnicalTicket::canUserLookupSerials($user)) {
            abort(403, 'Bạn không có quyền tra cứu Serial Number / license.');
        }

        $isLeader = TechnicalTicket::isTechnicalLeader($user);
        $scope = $isLeader ? null : $this->engineerScope($user);

        $query = ProductItem::query()
            ->select('product_items.*')
            ->whereNotNull('product_items.export_id')
            ->with([
                'product:id,code,name',
                'export:id,code,date,customer_id,project_id,reference_type,reference_id,status',
                'export.customer:id,name',
                'export.project:id,code,name,customer_id',
                'export.sale:id,code,customer_id,customer_name,user_id,secondary_user_id,project_id,si_name_en,eu_name,eu_tax_code',
                'export.sale.user:id,name',
                'export.sale.secondaryUser:id,name',
                'import:id,code,reference_type,reference_id,po_code',
                'import.purchaseOrder:id,code',
                'import.purchaseOrder.items:id,purchase_order_id,product_id,license_file,sale_order_request_item_id',
                'import.purchaseOrder.items.saleOrderRequestItem:id,serial_number,si_name,eu_name_mst',
            ]);

        if ($scope !== null) {
            $query->where(function ($q) use ($scope) {
                $q->whereHas('export', function ($eq) use ($scope) {
                    $eq->whereIn('customer_id', $scope['customer_ids'] ?: [0])
                        ->orWhereIn('project_id', $scope['project_ids'] ?: [0])
                        ->orWhere(function ($sq) use ($scope) {
                            $sq->where('reference_type', 'sale')->whereIn('reference_id', $scope['sale_ids'] ?: [0]);
                        });
                });
                if (!empty($scope['serials'])) {
                    $q->orWhereIn('product_items.sku', $scope['serials']);
                }
            });
        }

        $search = trim((string) $request->input('q'));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('product_items.sku', 'like', "%{$search}%")
                    // License áp dụng cho thiết bị: tìm theo S/N thiết bị (lưu trong mô tả / custom_fields)
                    ->orWhere('product_items.description', 'like', "%{$search}%")
                    ->orWhereHas('product', fn ($pq) => $pq->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                    // S/N thiết bị Sales điền trên yêu cầu đặt hàng (dòng PO đã nhận item)
                    ->orWhereExists(function ($sq) use ($search) {
                        $sq->select(DB::raw(1))
                            ->from('imports as sl_i')
                            ->join('purchase_order_items as cq_poi', 'cq_poi.purchase_order_id', '=', 'sl_i.reference_id')
                            ->whereRaw(ProductItem::PO_ITEM_MATCH_SQL)
                            ->join('sale_order_request_items as sl_sori', 'sl_sori.id', '=', 'cq_poi.sale_order_request_item_id')
                            ->whereColumn('sl_i.id', 'product_items.import_id')
                            ->where('sl_i.reference_type', 'purchase_order')
                            ->where('sl_sori.serial_number', 'like', "%{$search}%");
                    });
            });
        }
        if ($request->filled('customer_id')) {
            $customerId = (int) $request->input('customer_id');
            $query->whereHas('export', fn ($eq) => $eq->where('customer_id', $customerId)
                ->orWhereHas('sale', fn ($sq) => $sq->where('customer_id', $customerId)));
        }
        if ($request->input('type') === 'license') {
            $query->where(function ($q) {
                $q->whereNotNull('product_items.custom_fields->license_type')
                    ->orWhereHas('product', fn ($pq) => $pq->where('code', 'like', '%-12')->orWhere('code', 'like', '%-24')
                        ->orWhere('code', 'like', '%-36')->orWhere('code', 'like', '%-48')->orWhere('code', 'like', '%-60')
                        ->orWhere('name', 'like', '%license%')->orWhere('name', 'like', '%subscription%'));
            });
        } elseif ($request->input('type') === 'serial') {
            $query->hasSerial();
        }

        return [$query, $isLeader, $scope];
    }

    /**
     * Phạm vi dữ liệu của kỹ sư: khách hàng / dự án / đơn hàng / S/N trên các ticket được giao
     * (đang phụ trách, đã bàn giao, hoặc là Lead của ticket).
     */
    protected function engineerScope(User $user): array
    {
        $userId = (int) $user->id;
        $tickets = TechnicalTicket::query()
            ->with('project:id,customer_id')
            ->where(function ($q) use ($userId) {
                $q->where('assigned_to', $userId)
                    ->orWhere('team_lead_id', $userId)
                    ->orWhereJsonContains('co_lead_ids', $userId)
                    ->orWhereJsonContains('co_lead_ids', (string) $userId)
                    ->orWhereHas('assignedEngineers', fn ($eq) => $eq->where('users.id', $userId));
            })
            ->get(['id', 'customer_id', 'project_id', 'sale_id', 'ticket_details']);

        $serials = [];
        foreach ($tickets as $ticket) {
            $raw = (string) ($ticket->ticket_details['after_sales_serial'] ?? '');
            foreach (preg_split('/[\s,;]+/', $raw) as $sn) {
                if (($sn = trim($sn)) !== '') {
                    $serials[] = $sn;
                }
            }
        }

        return [
            'customer_ids' => $tickets->pluck('customer_id')
                ->merge($tickets->pluck('project.customer_id'))
                ->filter()->unique()->values()->all(),
            'project_ids' => $tickets->pluck('project_id')->filter()->unique()->values()->all(),
            'sale_ids' => $tickets->pluck('sale_id')->filter()->unique()->values()->all(),
            'serials' => array_values(array_unique($serials)),
        ];
    }
}
