<?php

namespace App\Http\Controllers;

use App\Models\SaleOrderRequest;
use App\Models\SaleOrderRequestItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\CurrencyService;
use App\Services\PurchaseOrderApprovalNotificationService;

class PurchaseOrderRequestController extends Controller
{
    protected $currencyService;
    protected PurchaseOrderApprovalNotificationService $purchaseOrderApprovalNotificationService;

    public function __construct(CurrencyService $currencyService, PurchaseOrderApprovalNotificationService $purchaseOrderApprovalNotificationService)
    {
        $this->currencyService = $currencyService;
        $this->purchaseOrderApprovalNotificationService = $purchaseOrderApprovalNotificationService;
    }

    /**
     * Danh sách PR cho PO
     */
    public function index(Request $request)
    {
        $status = $request->input('status');
        $sale_code = $request->input('sale_code');
        $note = $request->input('note');
        $source_type = $request->input('source_type');

        $query = SaleOrderRequest::with(['sale', 'creator', 'representativeUser', 'items.vendor', 'items.saleItem', 'items.purchaseOrderItems.purchaseOrder', 'attachments', 'ticket']);

        $user = auth()->user();
        $isAdmin = $user->hasRole('admin') || $user->hasRole('super_admin') || $user->hasRole('purchase_manager') || $user->hasRole('order_management');
        $myRequestsOnly = $request->boolean('my_requests');

        if ($myRequestsOnly || (!$user->can('view_all_sales') && !$user->can('view_all_purchase_orders') && !$user->can('view_pr_approvals'))) {
            // Strictly show ONLY requests created by this user or for their sales orders
            $query->where(function ($q) use ($user) {
                $q->where('created_by', $user->id)
                  ->orWhereHas('sale', fn($sq) => $sq->where('user_id', $user->id));
            });
        } elseif (!$isAdmin) {
            // Staff with view permissions: exclude PENDING_ADMIN requests created by others
            $query->where(function ($q) use ($user) {
                $q->where('status', '!=', SaleOrderRequest::STATUS_PENDING_ADMIN)
                  ->orWhere('created_by', $user->id)
                  ->orWhereHas('sale', fn($sq) => $sq->where('user_id', $user->id));
            });
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($sale_code) {
            $query->whereHas('sale', function ($q) use ($sale_code) {
                $q->where('code', 'like', '%' . $sale_code . '%');
            });
        }

        if ($note) {
            $query->where('note', 'like', '%' . $note . '%');
        }

        if ($source_type) {
            $query->where('source_type', $source_type);
        }

        // Tra cứu theo S/N, EU, SI, số PO (cả đơn đang xử lý và đã xử lý). Nhiều từ khoá (VD "PO - EU")
        // thì mỗi từ khoá phải khớp ít nhất một trường.
        $lookup = trim((string) $request->input('lookup', ''));
        if ($lookup !== '') {
            $terms = array_filter(preg_split('/\s+-\s+|\s*[,;]\s*/u', $lookup), fn ($t) => trim($t) !== '');
            foreach ($terms as $term) {
                $like = '%' . trim($term) . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('code', 'like', $like)
                        ->orWhereHas('sale', fn ($s) => $s->where('code', 'like', $like)
                            ->orWhere('eu_name', 'like', $like)
                            ->orWhere('eu_tax_code', 'like', $like))
                        ->orWhereHas('items', fn ($i) => $i->where('serial_number', 'like', $like)
                            ->orWhere('si_name', 'like', $like)
                            ->orWhere('eu_name_mst', 'like', $like)
                            ->orWhereHas('purchaseOrderItems', fn ($poi) => $poi->where('serial_number', 'like', $like)
                                ->orWhereHas('purchaseOrder', fn ($po) => $po->where('code', 'like', $like))));
                });
            }
        }

        $requests = $query->orderBy('created_at', 'desc')->paginate(20)->withQueryString();
        $statusLabels = SaleOrderRequest::getStatusLabels();
        $poTeamUsers = SaleOrderRequest::poTeamMembers();
        $pnlApprovalNotesBySale = $this->loadPnlApprovalNotesBySale($requests->pluck('sale_id'));

        return view('purchasing.pr-list', compact('requests', 'statusLabels', 'poTeamUsers', 'pnlApprovalNotesBySale'));
    }

    /**
     * Duyệt hoặc trả về PR
     */
    public function verify(Request $request, $id)
    {
        $pr = SaleOrderRequest::findOrFail($id);
        $action = $request->input('action'); // approve or reject

        if ($action === 'approve') {
            $pr->status = SaleOrderRequest::STATUS_PROCESSING;
            $pr->rejection_note = null;
            foreach (SaleOrderRequest::resolveRepresentativePayload($request) as $k => $v) {
                $pr->{$k} = $v;
            }
            $pr->save();

            // Gửi thông báo cho Sales (người tạo PR) biết PR đã được duyệt
            $this->notifySalesPrStatusChanged($pr, 'approved');

            // PR từng bị trả về do hủy PO: đi Gom đơn tạo PO mới như yêu cầu bình thường
            $returnedNote = \App\Services\PurchaseOrderRevisionService::describe(
                app(\App\Services\PurchaseOrderRevisionService::class)->pullReturnedPurchaseOrders($pr)
            );

            // PO đang Hold chờ yêu cầu này: cập nhật thẳng vào PO và tự gỡ Hold
            $holdNote = app(\App\Services\PurchaseOrderHoldService::class)->onRequestApproved($pr);
            if ($holdNote !== '') {
                return back()->with('success', 'Đã duyệt yêu cầu #' . $pr->code . '. ' . $holdNote . ($returnedNote ? ' ' . $returnedNote : ''));
            }

            return back()->with('success', 'Đã duyệt yêu cầu #' . $pr->code . '. Các sản phẩm đã sẵn sàng để đặt hàng ở Gom đơn.' . ($returnedNote ? ' ' . $returnedNote : ''));
        } elseif ($action === 'reject') {
            $request->validate(['rejection_note' => 'required|string|max:1000']);
            $cancelTarget = $request->input('cancel_target', 'order_request');
            $note = $request->input('rejection_note');

            DB::beginTransaction();
            try {
                // Gỡ bỏ bất kỳ draft PO item nào liên quan đến PR này (nếu có)
                $prItemIds = $pr->items()->pluck('id');
                if ($prItemIds->isNotEmpty()) {
                    \App\Models\PurchaseOrderItem::whereIn('sale_order_request_item_id', $prItemIds)
                        ->whereHas('purchaseOrder', fn($q) => $q->where('status', 'draft'))
                        ->delete();
                }

                if ($cancelTarget === 'pnl' && $pr->sale) {
                    $sale = $pr->sale;
                    $sale->update([
                        'pl_status' => 'need_revision',
                        'status'    => 'pending',
                    ]);

                    \App\Models\ApprovalHistory::recordPnlRevision(
                        $sale,
                        auth()->user(),
                        "PO Team trả về từ bước gom đơn / duyệt yêu cầu để chỉnh lại P&L: {$note}"
                    );

                    $pr->status = SaleOrderRequest::STATUS_NEED_INFO;
                    $pr->rejection_note = "Yêu cầu chỉnh lại P&L: {$note}";
                    $pr->save();

                    if ($sale->user_id) {
                        Notification::create([
                            'user_id' => $sale->user_id,
                            'type'    => 'pnl_need_revision',
                            'title'   => 'P&L yêu cầu chỉnh sửa lại',
                            'message' => (auth()->user()->name ?? 'PO Team') . " đã yêu cầu chỉnh sửa lại P&L cho đơn hàng {$sale->code}. Lý do: \"{$note}\". Vui lòng chỉnh sửa P&L và gửi duyệt lại.",
                            'link'    => route('sales.show', $sale->id) . '#pnl',
                            'icon'    => 'fas fa-chart-line',
                            'color'   => 'orange',
                        ]);
                    }

                    if ($pr->created_by && $pr->created_by !== $sale->user_id) {
                        $this->notifySalesNeedInfo($pr);
                    }

                    DB::commit();
                    return back()->with('success', "Đã trả đơn #{$sale->code} về cho Sales để chỉnh lại P&L. Bảng P&L đã được mở lại.");
                } else {
                    $pr->status = SaleOrderRequest::STATUS_NEED_INFO;
                    $pr->rejection_note = $note;
                    $pr->save();

                    // Gửi thông báo cho Sales (người tạo PR) biết PR bị trả về
                    $this->notifySalesNeedInfo($pr);

                    DB::commit();
                    return back()->with('success', 'Đã trả yêu cầu đặt hàng #' . $pr->code . ' về cho bộ phận Sales để chỉnh sửa yêu cầu đặt hàng.');
                }
            } catch (\Exception $e) {
                DB::rollBack();
                Log::error('Error verifying PR: ' . $e->getMessage());
                return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
            }
        }

        return back()->with('error', 'Hành động không hợp lệ.');
    }

    /**
     * PO Team sửa thông tin End-User (EU) tại Đặt hàng, đồng bộ ngược về Đơn hàng bán
     * và mọi dòng yêu cầu đặt hàng của cùng đơn.
     */
    public function updateEu(Request $request, $id)
    {
        $user = auth()->user();
        $isPoTeam = $user->hasAnyRole(['super_admin', 'admin', 'purchase_manager', 'purchase_staff', 'order_management'])
            || in_array($user->department, ['PO', 'PO Team'], true);
        if (!$isPoTeam) {
            abort(403, 'Chỉ PO Team được sửa thông tin EU tại Đặt hàng.');
        }

        $pr = SaleOrderRequest::with('sale')->findOrFail($id);
        $validated = $request->validate([
            'eu_name' => 'required|string|max:255',
            'eu_mst' => 'nullable|string|max:100',
            'eu_address' => 'nullable|string|max:500',
        ], [], ['eu_name' => 'Tên End-User', 'eu_mst' => 'MST End-User', 'eu_address' => 'Địa chỉ End-User']);

        $euName = trim($validated['eu_name']);
        $euMst = trim((string) ($validated['eu_mst'] ?? ''));
        $euAddress = trim((string) ($validated['eu_address'] ?? ''));
        $euNameMst = $euMst !== '' ? "{$euName} - {$euMst}" : $euName;

        DB::transaction(function () use ($pr, $euName, $euMst, $euAddress, $euNameMst, $user) {
            $requestIds = $pr->sale_id
                ? SaleOrderRequest::where('sale_id', $pr->sale_id)->pluck('id')
                : collect([$pr->id]);

            $itemUpdate = ['eu_name_mst' => $euNameMst];
            if ($euAddress !== '') {
                $itemUpdate['address'] = $euAddress;
            }
            SaleOrderRequestItem::whereIn('sale_order_request_id', $requestIds)->update($itemUpdate);

            if ($sale = $pr->sale) {
                $old = $sale->getAttributes();
                $sale->update(array_filter([
                    'eu_name' => $euName,
                    'eu_tax_code' => $euMst ?: null,
                    'eu_address' => $euAddress ?: null,
                ], fn ($v) => $v !== null));
                app(\App\Services\ActivityLogService::class)->logUpdated($sale, $old, $sale->fresh()->getAttributes());

                foreach ($sale->salesRecipientIds($user->id) as $userId) {
                    Notification::create([
                        'user_id' => $userId,
                        'type' => 'order_request_eu_updated',
                        'title' => 'PO Team đã cập nhật thông tin End-User',
                        'message' => "{$user->name} đã cập nhật EU cho đơn {$sale->code}: {$euNameMst}" . ($euAddress ? " – {$euAddress}" : '') . '. Thông tin đã được đồng bộ về Đơn hàng bán và Yêu cầu đặt hàng.',
                        'link' => route('sales.show', $sale->id),
                        'icon' => 'fas fa-user-edit',
                        'color' => 'blue',
                    ]);
                }
            }
        });

        return back()->with('success', 'Đã cập nhật thông tin EU và đồng bộ về Đơn hàng bán / Yêu cầu đặt hàng.');
    }

    /**
     * PO Team sửa nội dung (tên gõ tay) của dòng sản phẩm tại Gom đơn, đồng bộ về dòng đơn bán và báo Sales.
     * Chỉ dòng tên gõ tay (Coterm...), chưa lên PO và đơn chưa có yêu cầu xuất hóa đơn.
     */
    public function updateItemName(Request $request, $itemId)
    {
        $user = auth()->user();
        if (!$user->hasAnyRole(['super_admin', 'admin', 'purchase_manager', 'purchase_staff', 'order_management'])
            && !in_array($user->department, ['PO', 'PO Team'], true)) {
            abort(403, 'Chỉ PO Team được sửa nội dung sản phẩm tại Đặt hàng.');
        }

        $validated = $request->validate(
            ['part_number' => 'required|string|max:191'],
            [],
            ['part_number' => 'Nội dung sản phẩm']
        );
        $newName = trim((string) preg_replace('/\s+/u', ' ', $validated['part_number']));

        $error = DB::transaction(function () use ($itemId, $newName, $user) {
            $item = SaleOrderRequestItem::with(['saleItem', 'product', 'saleOrderRequest.sale'])->lockForUpdate()->findOrFail($itemId);
            $sale = $item->saleOrderRequest?->sale;
            $saleItem = $item->saleItem;
            $oldName = trim((string) $item->part_number);

            if ($newName === $oldName) {
                return 'Nội dung sản phẩm chưa thay đổi.';
            }
            if ($item->is_cancelled) {
                return 'Sản phẩm này đã bị hủy, không thể sửa nội dung.';
            }
            if (!$item->hasFreeTextName()) {
                return "{$oldName} là mã hàng chuẩn, không sửa nội dung tại đây được. Vui lòng hoàn trả về Sales để đổi sản phẩm.";
            }

            // Mọi dòng yêu cầu còn hiệu lực của cùng dòng đơn bán phải cùng nội dung
            $requestItems = $saleItem
                ? SaleOrderRequestItem::where('sale_item_id', $saleItem->id)->where('is_cancelled', false)->get()
                : collect([$item]);
            if ($requestItems->contains(fn ($i) => $i->ordered_quantity_total > 0)) {
                return 'Sản phẩm đã lên PO, không thể sửa nội dung tại Gom đơn.';
            }
            if ($sale && $sale->invoiceRequests()->exists()) {
                return "Đơn {$sale->code} đã có yêu cầu xuất hóa đơn, không thể sửa nội dung sản phẩm.";
            }

            $productId = $this->productIdForRenamedItem($item, $requestItems->modelKeys(), $newName);
            foreach ($requestItems as $requestItem) {
                $requestItem->update(['part_number' => $newName, 'product_id' => $productId]);
            }

            if ($saleItem) {
                // Tên trên đơn bán có thể kèm ghi chú thêm (VD danh sách S/N): chỉ thay phần nội dung cũ
                $swap = function (?string $text) use ($oldName, $newName) {
                    $replaced = preg_replace_callback('/' . preg_quote($oldName, '/') . '/iu', fn () => $newName, (string) $text, -1, $count);

                    return $count > 0 ? $replaced : null;
                };
                $customFields = $saleItem->custom_fields;
                if (!empty($customFields['invoice_description']) && ($description = $swap($customFields['invoice_description']))) {
                    $customFields['invoice_description'] = $description;
                }
                $saleItem->update([
                    'product_name' => $swap($saleItem->product_name) ?? $newName,
                    'product_id' => $productId,
                    'custom_fields' => $customFields,
                ]);
            }

            if ($sale) {
                app(\App\Services\ActivityLogService::class)->log('updated', $sale, [
                    'old' => ['product_name' => $oldName],
                    'new' => ['product_name' => $newName],
                    'changes' => ['product_name' => ['old' => $oldName, 'new' => $newName]],
                ], "PO Team sửa nội dung sản phẩm trên đơn {$sale->code}: \"{$oldName}\" → \"{$newName}\"");

                foreach ($sale->salesRecipientIds($user->id) as $userId) {
                    Notification::create([
                        'user_id' => $userId,
                        'type' => 'order_request_item_renamed',
                        'title' => 'PO Team đã sửa nội dung sản phẩm',
                        'message' => "{$user->name} đã sửa sản phẩm trên đơn {$sale->code}: \"{$oldName}\" → \"{$newName}\". Đơn hàng bán đã được cập nhật theo.",
                        'link' => route('sales.show', $sale->id),
                        'icon' => 'fas fa-edit',
                        'color' => 'blue',
                    ]);
                }
            }

            return null;
        });

        return $error
            ? back()->with('error', $error)
            : back()->with('success', 'Đã cập nhật nội dung sản phẩm và đồng bộ về Đơn hàng bán.');
    }

    /**
     * Sản phẩm danh mục cho nội dung mới: đã có mã trùng thì dùng lại; mã gõ tay chỉ dòng này dùng thì đổi tên tại chỗ;
     * còn lại (đơn khác / kho / PO khác đang dùng) tạo mã mới để không đổi tên hàng của nơi khác.
     */
    private function productIdForRenamedItem(SaleOrderRequestItem $item, array $requestItemIds, string $newName): int
    {
        $product = $item->product;
        $existing = \App\Models\Product::where('code', mb_strtoupper($newName))->first();
        if ($existing && $existing->id !== $product?->id) {
            return $existing->id;
        }

        $isFreeTextCode = $product && preg_match('/\s/u', trim((string) $product->code)) === 1;
        if ($isFreeTextCode) {
            $usedElsewhere = SaleOrderRequestItem::where('product_id', $product->id)->whereNotIn('id', $requestItemIds)->exists()
                || \App\Models\SaleItem::where('product_id', $product->id)->when($item->sale_item_id, fn ($q, $id) => $q->where('id', '!=', $id))->exists();
            foreach (['purchase_order_items', 'product_items', 'inventories', 'import_items', 'export_items', 'ticket_items', 'transfer_items',
                'quotation_items', 'supplier_quotation_items', 'price_list_items', 'purchase_request_items', 'shipping_allocation_items', 'damaged_goods'] as $table) {
                $usedElsewhere = $usedElsewhere || DB::table($table)->where('product_id', $product->id)->exists();
            }
            if (!$usedElsewhere) {
                $product->update(['code' => $newName, 'name' => $newName]);

                return $product->id;
            }
        }

        return \App\Models\Product::create([
            'code' => $newName,
            'name' => $newName,
            'unit' => $item->unit ?: 'Cái',
            'category' => $isFreeTextCode ? ($product->category ?: 'Z') : 'Z',
            'brand' => $product?->brand,
        ])->id;
    }

    public function updateNote(Request $request, $id)
    {
        $pr = SaleOrderRequest::findOrFail($id);
        $request->validate(['note' => 'nullable|string|max:2000']);
        
        $pr->note = $request->input('note');
        $pr->save();

        return back()->with('success', 'Đã cập nhật ghi chú cho yêu cầu #' . $pr->code);
    }

    /**
     * 🔥 needsOrdering() (CORE)
     * Màn hình gom dữ liệu đặt hàng
     */
    public function needsOrdering(Request $request)
    {
        // Lấy các PR items từ các PR đang chờ xử lý (LOẠI BỎ items đã bị hủy)
        // Standard items (with SO)
        $items = SaleOrderRequestItem::whereHas('saleOrderRequest', function($q) {
                $q->where('status', SaleOrderRequest::STATUS_PROCESSING)
                  ->whereNotNull('sale_id');
            })
            ->where('is_cancelled', false)
            ->with(['saleOrderRequest.sale', 'saleOrderRequest.attachments', 'vendor', 'product', 'purchaseOrderItems', 'saleItem'])
            ->get();

        // Preload items (without SO)
        $preloadItems = SaleOrderRequestItem::whereHas('saleOrderRequest', function($q) {
                $q->where('status', SaleOrderRequest::STATUS_PROCESSING)
                  ->whereNull('sale_id');
            })
            ->where('is_cancelled', false)
            ->with(['saleOrderRequest.sale', 'saleOrderRequest.attachments', 'vendor', 'product', 'purchaseOrderItems', 'saleItem'])
            ->get();

        // Lấy các items đã bị hủy (để hiển thị riêng)
        $cancelledItems = SaleOrderRequestItem::whereHas('saleOrderRequest', function($q) {
                $q->whereIn('status', [SaleOrderRequest::STATUS_PROCESSING, SaleOrderRequest::STATUS_COMPLETED]);
            })
            ->where('is_cancelled', true)
            ->with(['saleOrderRequest.sale', 'vendor'])
            ->get();

        // Gom nhóm theo Vendor -> SaleOrderRequest
        $vendorGroups = [];
        $otherDistributorGroups = [];
        
        foreach ($items as $item) {
            $pr = $item->saleOrderRequest;
            $isOtherDist = (bool) ($pr?->is_license_from_other_distributor ?? false);

            $vName = $item->vendor?->name ?? $item->vendor ?? 'Unknown Vendor';
            $vId = $item->vendor_id;

            // Nếu đơn hàng mua license từ NPP khác trong nước, gom theo tên NPP khác để PO xử lý riêng
            if ($isOtherDist && !empty($pr->other_distributor_name)) {
                $vName = $pr->other_distributor_name . ' (NPP khác)';
                $foundDist = Supplier::where('name', $pr->other_distributor_name)->first();
                $vId = $foundDist ? $foundDist->id : 'dist-' . md5($pr->other_distributor_name);
            } elseif (!$vId) {
                $found = Supplier::where('name', $vName)->first();
                $vId = $found ? $found->id : 'name-' . md5($vName);
            }

            if ($isOtherDist) {
                if (!isset($otherDistributorGroups[$vId])) {
                    $otherDistributorGroups[$vId] = [
                        'id' => $vId,
                        'name' => $vName,
                        'is_other_distributor' => true,
                        'sales_orders' => []
                    ];
                }
                $currentGroup = &$otherDistributorGroups[$vId];
            } else {
                if (!isset($vendorGroups[$vId])) {
                    $vendorGroups[$vId] = [
                        'id' => $vId,
                        'name' => $vName,
                        'is_other_distributor' => false,
                        'sales_orders' => []
                    ];
                }
                $currentGroup = &$vendorGroups[$vId];
            }

            $soKey = $pr->id;

            if (!isset($currentGroup['sales_orders'][$soKey])) {
                // Lấy mã SO thực tế nếu có, không thì lấy mã PR
                $displayCode = ($pr->sale && $pr->sale->code) ? $pr->sale->code : $pr->code;
                $payStatus = $pr->sale ? $pr->sale->getPaymentConditionStatus() : null;
                
                $currentGroup['sales_orders'][$soKey] = [
                    'id' => $pr->id,
                    'code' => $displayCode,
                    'pr_code' => $pr->code, // Giữ lại mã PR để tham chiếu
                    'total_usd' => 0,
                    'requested' => 0,
                    'ordered' => 0,
                    'partner' => '',
                    'end_user' => '',
                    'note' => $pr->note, // Thêm ghi chú PR
                    'attachments' => $pr->attachments, // Thêm file đính kèm PR
                    'sale_id' => $pr->sale_id, // Thêm sale_id để tạo link
                    'sale' => $pr->sale,
                    'rejection_note' => $pr->rejection_note,
                    'is_license_vnet' => (bool) ($pr->sale?->is_license_vnet ?? false),
                    'trade_up_matrix' => $pr->sale?->trade_up_matrix ?? 'none',
                    'ohf_cost_added' => (bool) ($pr->sale?->ohf_cost_added ?? false),
                    'is_license_from_other_distributor' => $isOtherDist,
                    'other_distributor_name' => $pr->other_distributor_name ?? '',
                    'pay_status' => $payStatus,
                    'products' => []
                ];
            }

            // Accumulate Partner (Customer Name of SO or SI Name of PR item)
            $partnerName = $pr->sale?->customer_name ?: ($item->si_name ?: '');
            $partners = isset($currentGroup['sales_orders'][$soKey]['partners']) 
                ? $currentGroup['sales_orders'][$soKey]['partners'] 
                : [];
            if ($partnerName && !in_array($partnerName, $partners)) {
                $partners[] = $partnerName;
            }
            $currentGroup['sales_orders'][$soKey]['partners'] = $partners;
            $currentGroup['sales_orders'][$soKey]['partner'] = implode(', ', $partners);

            // Accumulate End User (EU Name of PR item or Sale EU Name or Project EU Name)
            $euName = $item->eu_name_mst ?: ($pr->sale?->eu_name ?: ($pr->sale?->project?->eu_name_vi ?? ''));
            $endUsers = isset($currentGroup['sales_orders'][$soKey]['end_users']) 
                ? $currentGroup['sales_orders'][$soKey]['end_users'] 
                : [];
            if ($euName && !in_array($euName, $endUsers)) {
                $endUsers[] = $euName;
            }
            $currentGroup['sales_orders'][$soKey]['end_users'] = $endUsers;
            $currentGroup['sales_orders'][$soKey]['end_user'] = implode(', ', $endUsers);

            $ordered = $item->ordered_quantity_total;
            $remaining = max(0, $item->quantity - $ordered);

            // Chỉ thêm sản phẩm nếu còn cần đặt hàng
            if ($remaining > 0.001) {
                // Tính unit price USD từ SaleItem
                $unitPriceUsd = 0;
                if ($item->saleItem) {
                    $si = $item->saleItem;
                    $rate = (float)($si->exchange_rate ?: ($pr->sale?->exchange_rate ?: 24500));
                    
                    if ($si->estimated_cost_usd > 0) {
                        $unitPriceUsd = (float)$si->estimated_cost_usd;
                    } elseif ($si->usd_price > 0) {
                        $unitPriceUsd = (float)($si->usd_price * (1 - (($si->discount_rate ?? 0) / 100)) * (1 + (($si->import_cost_rate ?? 0) / 100)));
                    } elseif ($si->cost_total > 0 && $item->quantity > 0) {
                        // Fallback: Back-calculate from VND cost
                        $unitPriceUsd = ($si->cost_total / $item->quantity) / $rate;
                    }
                }

                $currentGroup['sales_orders'][$soKey]['products'][] = [
                    'id' => $item->id,
                    'part_number' => $item->part_number,
                    'can_edit_name' => !$item->is_cancelled && $ordered <= 0 && $item->hasFreeTextName(),
                    'vendor_name' => $item->vendor?->name ?? $item->vendor ?? '',
                    'unit' => $item->unit,
                    'requested' => $item->quantity,
                    'ordered' => $ordered,
                    'remaining' => $remaining,
                    'unit_price_usd' => $unitPriceUsd,
                    'profit_percent' => $item->margin_percent,
                    'deal_item_type' => $item->saleItem?->deal_item_type ?: (($pr->sale?->is_license_vnet ?? false) ? 'license_vnet' : null),
                    'serial_number' => $item->serial_number ?: '',
                    'exp_date' => $item->exp_date_display,
                    'si_name' => $item->si_name ?: '',
                    'eu_name_mst' => $item->eu_name_mst ?: '',
                    'eu_address' => $item->address ?: '',
                    'eu_check' => $item->eu_check,
                    'note' => $item->note ?: '',
                    'is_cancelled' => (bool)$item->is_cancelled,
                ];

                $currentGroup['sales_orders'][$soKey]['total_usd'] += ($unitPriceUsd * $remaining);
                $currentGroup['sales_orders'][$soKey]['requested'] += $item->quantity;
                $currentGroup['sales_orders'][$soKey]['ordered'] += $ordered;
            }
            unset($currentGroup);
        }

        // Lọc bỏ các SO không còn sản phẩm nào cần đặt và sắp xếp
        foreach ($vendorGroups as $vId => &$vGroup) {
            $vGroup['sales_orders'] = array_filter($vGroup['sales_orders'], function($so) {
                return count($so['products']) > 0;
            });
            
            // Nếu Vendor không còn SO nào, đánh dấu để xóa
            if (empty($vGroup['sales_orders'])) {
                unset($vendorGroups[$vId]);
            }
        }
        unset($vGroup);

        foreach ($otherDistributorGroups as $vId => &$vGroup) {
            $vGroup['sales_orders'] = array_filter($vGroup['sales_orders'], function($so) {
                return count($so['products']) > 0;
            });
            
            if (empty($vGroup['sales_orders'])) {
                unset($otherDistributorGroups[$vId]);
            }
        }
        unset($vGroup);

        // Gom nhóm Preload theo Vendor -> SaleOrderRequest
        $preloadVendorGroups = [];
        foreach ($preloadItems as $item) {
            $vName = $item->vendor?->name ?? $item->vendor ?? 'Unknown Vendor';
            $vId = $item->vendor_id;

            if (!$vId) {
                $found = Supplier::where('name', $vName)->first();
                $vId = $found ? $found->id : 'name-' . md5($vName);
            }

            if (!isset($preloadVendorGroups[$vId])) {
                $preloadVendorGroups[$vId] = [
                    'id' => $vId,
                    'name' => $vName,
                    'sales_orders' => []
                ];
            }

            $pr = $item->saleOrderRequest;
            $soKey = $pr->id;

            if (!isset($preloadVendorGroups[$vId]['sales_orders'][$soKey])) {
                $preloadVendorGroups[$vId]['sales_orders'][$soKey] = [
                    'id' => $pr->id,
                    'code' => $pr->code, // PR code
                    'pr_code' => $pr->code,
                    'total_usd' => 0,
                    'requested' => 0,
                    'ordered' => 0,
                    'partner' => 'Preload Order',
                    'end_user' => 'Preload Order',
                    'note' => $pr->note,
                    'attachments' => $pr->attachments,
                    'sale_id' => null,
                    'sale' => null,
                    'is_license_vnet' => false,
                    'trade_up_matrix' => 'none',
                    'ohf_cost_added' => false,
                    'is_license_from_other_distributor' => (bool) ($pr->is_license_from_other_distributor ?? false),
                    'other_distributor_name' => $pr->other_distributor_name ?? '',
                    'rejection_note' => $pr->rejection_note,
                    'pay_status' => null,
                    'products' => []
                ];
            }

            $ordered = $item->ordered_quantity_total;
            $remaining = max(0, $item->quantity - $ordered);

            if ($remaining > 0.001) {
                $unitPriceUsd = 0;
                $latestItem = \App\Models\ProductItem::where('product_id', $item->product_id)->latest()->first();
                if ($latestItem) {
                    $unitPriceUsd = (float)$latestItem->cost_usd;
                }

                $preloadVendorGroups[$vId]['sales_orders'][$soKey]['products'][] = [
                    'id' => $item->id,
                    'part_number' => $item->part_number,
                    'can_edit_name' => !$item->is_cancelled && $ordered <= 0 && $item->hasFreeTextName(),
                    'vendor_name' => $item->vendor?->name ?? $item->vendor ?? '',
                    'unit' => $item->unit,
                    'requested' => $item->quantity,
                    'ordered' => $ordered,
                    'remaining' => $remaining,
                    'unit_price_usd' => $unitPriceUsd,
                    'profit_percent' => $item->saleItem?->profit_percent ?? 0,
                    'deal_item_type' => $item->saleItem?->deal_item_type,
                    'serial_number' => $item->serial_number ?: '',
                    'exp_date' => $item->exp_date_display,
                    'si_name' => $item->si_name ?: '',
                    'eu_name_mst' => $item->eu_name_mst ?: '',
                    'eu_check' => $item->eu_check,
                    'note' => $item->note ?: '',
                    'is_cancelled' => (bool)$item->is_cancelled,
                ];

                $preloadVendorGroups[$vId]['sales_orders'][$soKey]['total_usd'] += ($unitPriceUsd * $remaining);
                $preloadVendorGroups[$vId]['sales_orders'][$soKey]['requested'] += $item->quantity;
                $preloadVendorGroups[$vId]['sales_orders'][$soKey]['ordered'] += $ordered;
            }
        }

        foreach ($preloadVendorGroups as $vId => &$vGroup) {
            $vGroup['sales_orders'] = array_filter($vGroup['sales_orders'], function($so) {
                return count($so['products']) > 0;
            });
            if (empty($vGroup['sales_orders'])) {
                unset($preloadVendorGroups[$vId]);
            }
        }

        $currencies = \App\Models\Currency::where('is_active', 1)->get();
        $baseCurrencyId = \App\Models\Currency::getBaseCurrencyId();
        $draftPos = PurchaseOrder::where('status', 'draft')
            ->with(['supplier', 'items.saleOrderRequestItem.saleOrderRequest.sale', 'currency', 'creator'])
            ->orderBy('updated_at', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $allSuppliers = Supplier::orderBy('name')->get();
        $zyxelSuppliers = $allSuppliers;
        $salesUsers = \App\Models\User::orderBy('name')->get(['id', 'name', 'email']);
        $customers = Customer::orderBy('name')->get(['id', 'name', 'tax_code']);
        $searchKeyword = trim((string)$request->input('search', ''));
        $vendorFilter = trim((string)$request->input('vendor', ''));

        // Đơn bán đang chờ BOD duyệt hủy / đã hủy: khóa chọn để tạo PO
        $saleIdsForView = $items->map(fn ($i) => $i->saleOrderRequest?->sale_id);
        $saleCancelBlocked = \App\Services\SaleCancellationPurchaseGuard::blockedSales($saleIdsForView);
        $pnlApprovalNotesBySale = $this->loadPnlApprovalNotesBySale($saleIdsForView);

        return view('purchasing.needs-ordering', compact('saleCancelBlocked', 'pnlApprovalNotesBySale', 'vendorGroups', 'otherDistributorGroups', 'preloadVendorGroups', 'currencies', 'baseCurrencyId', 'cancelledItems', 'draftPos', 'zyxelSuppliers', 'allSuppliers', 'salesUsers', 'customers', 'searchKeyword', 'vendorFilter'));
    }

    /**
     * 🔥 storeFromPr() (QUAN TRỌNG)
     * Tạo PO từ danh sách đã gom
     */
    public function storeFromPr(Request $request)
    {
        $validated = $request->validate([
            'vendor_id' => 'required|exists:suppliers,id',
            'items' => 'required|array|min:1',
            'items.*.pr_item_id' => 'required|exists:sale_order_request_items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'note' => 'nullable|string|max:2000',
            'cpq_number' => 'required|string|max:255',
            'quote_id' => 'nullable|string|max:255',
            'tradeup_id' => 'nullable|string|max:255',
            'currency_id' => 'required|exists:currencies,id',
            'exchange_rate' => 'required|numeric|min:0',
            'payment_terms' => 'nullable|string|max:50',
        ], [], [
            'cpq_number' => 'CPQ đơn hàng',
        ]);

        // Chặn tạo PO cho đơn bán đang chờ BOD duyệt hủy / đã hủy
        if ($blockedMsg = $this->saleCancellationBlockMessage(array_column($validated['items'], 'pr_item_id'))) {
            return back()->with('error', $blockedMsg)->withInput();
        }

        DB::beginTransaction();
        try {
            $vendor = Supplier::findOrFail($validated['vendor_id']);
            
            // 0. Xác định tiền tệ ưu tiên (Mặc định các Hãng đặt theo USD)
            $poCurrencyId = $validated['currency_id'];
            $exchangeRate = (float)$validated['exchange_rate'];
            $usdCurrency = PurchaseOrder::usdCurrency();
            if ($usdCurrency && $poCurrencyId == Currency::getBaseCurrencyId()) {
                $poCurrencyId = $usdCurrency->id;
            }
            // Tỷ giá thiếu thì lấy theo chính loại tiền đã chọn (không mặc định tỷ giá USD cho EUR, JPY...)
            $exchangeRate = PurchaseOrder::rateForCurrency(Currency::find($poCurrencyId), $exchangeRate);

            // 0.1 Xác định điều khoản thanh toán: FTN mặc định 45 ngày (net45), Non-FTN mặc định 30 ngày (net30)
            $isFortinet = str_contains(strtolower($vendor->name), 'fortinet') || str_contains(strtolower($vendor->code ?? ''), 'ftn');
            $paymentTerms = $validated['payment_terms'] ?? ($isFortinet ? 'net45' : 'net30');

            // Fetch items for later use in price calculation
            $prItemIds = array_column($validated['items'], 'pr_item_id');
            $prItemsForCurrency = SaleOrderRequestItem::whereIn('id', $prItemIds)->with('saleItem', 'saleOrderRequest.sale')->get();

            // Validate that all linked Sales are eligible for ordering
            $ruleEngine = resolve(\App\Services\PaymentRuleEngine::class);
            foreach ($prItemsForCurrency as $prItem) {
                if ($prItem->saleOrderRequest && $prItem->saleOrderRequest->sale) {
                    $sale = $prItem->saleOrderRequest->sale;
                    $check = $ruleEngine->canSendPO($sale);
                    if (!$check['allowed']) {
                        $pendingList = implode(', ', $check['blocked_milestones']);
                        throw new \Exception("Đơn hàng {$sale->code} chưa đủ điều kiện thanh toán để đặt hàng do chưa thanh toán/Finance chưa xác nhận đợt: {$pendingList}");
                    }
                }
            }

            // 1. Tạo Purchase Order
            $po = PurchaseOrder::create([
                'code' => PurchaseOrder::generateCode($vendor->name),
                'cpq_number' => $validated['cpq_number'] ?? null,
                'quote_id' => PurchaseOrder::resolveQuoteId($validated, $prItemsForCurrency),
                'tradeup_id' => trim((string) ($validated['tradeup_id'] ?? '')) ?: null,
                'supplier_id' => $vendor->id,
                'order_date' => now(),
                'status' => 'pending_approval', // Chờ duyệt PO
                'created_by' => auth()->id(),
                'note' => $validated['note'],
                'currency_id' => $poCurrencyId,
                'exchange_rate' => $exchangeRate,
                'payment_terms' => $paymentTerms,
            ]);

            $affectedPrs = [];

            // 2. Xử lý từng item
            foreach ($validated['items'] as $itemData) {
                // 🔥 Concurrency Control: Lock PR item để tính toán chính xác
                $prItem = $prItemsForCurrency->firstWhere('id', $itemData['pr_item_id']);
                
                // Re-lock for safety if needed, or use the one from collection
                $prItem = SaleOrderRequestItem::where('id', $prItem->id)->lockForUpdate()->firstOrFail();

                // Tính toán lại Remaining thực tế
                $orderedTotal = $prItem->ordered_quantity_total;
                $remaining = $prItem->quantity - $orderedTotal;

                if ($itemData['quantity'] > $remaining + 0.001) {
                    throw new \Exception("Số lượng đặt hàng ({$itemData['quantity']}) vượt quá số lượng còn lại ({$remaining}) của mặt hàng {$prItem->part_number} trong PR #{$prItem->saleOrderRequest->code}");
                }

                // Tự động tính giá list và discount từ P&L nếu có
                $warehousePrice = 0;
                $discountPercent = 0;
                
                if ($prItem->saleItem) {
                    $saleItem = $prItem->saleItem;
                    
                    // Giá list gốc từ P&L
                    $warehousePrice = (float) ($saleItem->usd_price ?? 0);
                    // Discount gốc từ P&L
                    $discountPercent = (float) ($saleItem->discount_rate ?? 0);
                }

                // Giá mua thực tế mặc định = Giá list * (1 - Discount / 100)
                $unitPrice = round($warehousePrice * (1 - ($discountPercent / 100)), 2); // 2 số lẻ giống file PO của hãng

                // Tạo Purchase Order Item
                $itemTotal = round($itemData['quantity'] * $unitPrice, 2);

                $prSerials = [];
                if (!empty($prItem->serial_number)) {
                    $decoded = json_decode((string) $prItem->serial_number, true);
                    $rawList = is_array($decoded) ? $decoded : preg_split('/[\r\n,;]+/', (string) $prItem->serial_number, -1, PREG_SPLIT_NO_EMPTY);
                    $prSerials = \App\Models\ProductItem::normalizeSerials($rawList);
                }

                PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'sale_order_request_item_id' => $prItem->id,
                    'product_id' => $prItem->product_id,
                    'product_name' => $prItem->part_number,
                    'ordered_quantity' => $itemData['quantity'],
                    'quantity' => $itemData['quantity'], // quantity dùng cho nhập kho
                    'unit' => $prItem->unit ?? 'Cái',
                    'unit_price' => $unitPrice,
                    'warehouse_unit_price' => $warehousePrice,
                    'discount_percent' => $discountPercent,
                    'total' => $itemTotal,
                    'vat_percent' => 0,
                    'vat_amount' => 0,
                    'serial_number' => !empty($prSerials) ? json_encode(array_values($prSerials)) : null,
                    'status' => 'ordered',
                ]);

                $affectedPrs[$prItem->sale_order_request_id] = $prItem->saleOrderRequest;
            }

            // 3. Tính toán lại tổng tiền cho PO
            $po->load(['items', 'currency']);
            $po->calculateTotals();
            $po->updateDebt();
            $po->save();

            // 4. Cập nhật trạng thái cho các PR liên quan
            foreach ($affectedPrs as $pr) {
                $pr->checkAndUpdateStatus();
            }

            DB::commit();
            $this->purchaseOrderApprovalNotificationService->notifyApprovers($po);

            return redirect()->route('purchase-orders.index', ['status' => 'pending_approval'])
                ->with('success', 'Đã tạo Đơn đặt hàng ' . $po->code . ' thành công từ các yêu cầu.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating PO from PR: ' . $e->getMessage());
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * Tạo đơn hàng nháp MỚI từ danh sách đã gom (luôn tạo mới, không tự gộp theo hãng)
     */
    public function storeDraftFromPr(Request $request)
    {
        $validated = $request->validate([
            'vendor_id' => 'required|exists:suppliers,id',
            'items' => 'required|array|min:1',
            'items.*.pr_item_id' => 'required|exists:sale_order_request_items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'note' => 'nullable|string|max:2000',
            'cpq_number' => 'nullable|string|max:255',
            'quote_id' => 'nullable|string|max:255',
            'tradeup_id' => 'nullable|string|max:255',
            'currency_id' => 'required|exists:currencies,id',
            'exchange_rate' => 'required|numeric|min:0',
            'payment_terms' => 'nullable|string|max:50',
        ]);

        // Chặn tạo PO cho đơn bán đang chờ BOD duyệt hủy / đã hủy
        if ($blockedMsg = $this->saleCancellationBlockMessage(array_column($validated['items'], 'pr_item_id'))) {
            return back()->with('error', $blockedMsg)->withInput();
        }

        DB::beginTransaction();
        try {
            $vendor = Supplier::findOrFail($validated['vendor_id']);
            $isFortinet = str_contains(strtolower($vendor->name), 'fortinet') || str_contains(strtolower($vendor->code ?? ''), 'ftn');
            $paymentTerms = $validated['payment_terms'] ?? ($isFortinet ? 'net45' : 'net30');
            
            // Luôn tạo MỚI một đơn nháp (không tự gộp theo hãng)
            $prItemsForQuote = SaleOrderRequestItem::whereIn('id', array_column($validated['items'], 'pr_item_id'))
                ->with('saleItem', 'saleOrderRequest.sale')->get();
            $po = PurchaseOrder::create([
                'code' => PurchaseOrder::generateCode($vendor->name),
                'cpq_number' => $validated['cpq_number'] ?: 'CPQ/draft',
                'quote_id' => PurchaseOrder::resolveQuoteId($validated, $prItemsForQuote),
                'tradeup_id' => trim((string) ($validated['tradeup_id'] ?? '')) ?: null,
                'supplier_id' => $vendor->id,
                'order_date' => now(),
                'status' => 'draft',
                'created_by' => auth()->id(),
                'note' => $validated['note'],
                'currency_id' => $validated['currency_id'],
                'exchange_rate' => $validated['exchange_rate'],
                'payment_terms' => $paymentTerms,
            ]);

            $affectedPrs = [];
            $prItemIds = array_column($validated['items'], 'pr_item_id');
            $prItemsForCurrency = SaleOrderRequestItem::whereIn('id', $prItemIds)->with('saleItem')->get();

            // Xử lý từng item
            foreach ($validated['items'] as $itemData) {
                $prItem = $prItemsForCurrency->firstWhere('id', $itemData['pr_item_id']);
                $prItem = SaleOrderRequestItem::where('id', $prItem->id)->lockForUpdate()->firstOrFail();

                // Tính toán lại Remaining thực tế
                $orderedTotal = $prItem->ordered_quantity_total;
                $remaining = $prItem->quantity - $orderedTotal;

                if ($itemData['quantity'] > $remaining + 0.001) {
                    throw new \Exception("Số lượng đặt hàng ({$itemData['quantity']}) vượt quá số lượng còn lại ({$remaining}) của mặt hàng {$prItem->part_number} trong PR #{$prItem->saleOrderRequest->code}");
                }

                // Tính giá
                $warehousePrice = 0;
                $discountPercent = 0;
                if ($prItem->saleItem) {
                    $saleItem = $prItem->saleItem;
                    $warehousePrice = (float) ($saleItem->usd_price ?? 0);
                    $discountPercent = (float) ($saleItem->discount_rate ?? 0);
                }
                $unitPrice = round($warehousePrice * (1 - ($discountPercent / 100)), 2); // 2 số lẻ giống file PO của hãng
                $itemTotal = round($itemData['quantity'] * $unitPrice, 2);

                $prSerials = [];
                if (!empty($prItem->serial_number)) {
                    $decoded = json_decode((string) $prItem->serial_number, true);
                    $rawList = is_array($decoded) ? $decoded : preg_split('/[\r\n,;]+/', (string) $prItem->serial_number, -1, PREG_SPLIT_NO_EMPTY);
                    $prSerials = \App\Models\ProductItem::normalizeSerials($rawList);
                }

                PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'sale_order_request_item_id' => $prItem->id,
                    'product_id' => $prItem->product_id,
                    'product_name' => $prItem->part_number,
                    'ordered_quantity' => $itemData['quantity'],
                    'quantity' => $itemData['quantity'],
                    'unit' => $prItem->unit ?? 'Cái',
                    'unit_price' => $unitPrice,
                    'warehouse_unit_price' => $warehousePrice,
                    'discount_percent' => $discountPercent,
                    'total' => $itemTotal,
                    'vat_percent' => 0,
                    'vat_amount' => 0,
                    'serial_number' => !empty($prSerials) ? json_encode(array_values($prSerials)) : null,
                    'status' => 'ordered',
                ]);

                $affectedPrs[$prItem->sale_order_request_id] = $prItem->saleOrderRequest;
            }

            // Tính toán lại tổng tiền cho PO
            $po->load(['items', 'currency']);
            $po->calculateTotals();
            $po->updateDebt();
            $po->save();

            // Cập nhật trạng thái cho các PR liên quan
            foreach ($affectedPrs as $pr) {
                $pr->checkAndUpdateStatus();
            }

            DB::commit();
            
            return redirect()->route('purchase-requests.needs-ordering', ['tab' => 'drafts'])
                ->with('success', 'Đã tạo đơn nháp ' . $po->code . ' thành công từ các yêu cầu.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating Draft PO from PR: ' . $e->getMessage());
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * Xác nhận tạo PO chính thức từ đơn nháp
     */
    public function confirmDraftPo(Request $request, $id)
    {
        $validated = $request->validate([
            'cpq_number' => 'required|string|max:255',
            'quote_id' => 'nullable|string|max:255',
            'tradeup_id' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:2000',
            'payment_terms' => 'nullable|string|max:50',
            'item_ids' => 'nullable|array',
            'item_ids.*' => 'integer',
        ]);

        DB::beginTransaction();
        try {
            $po = PurchaseOrder::with('items.saleOrderRequestItem.saleOrderRequest.sale', 'supplier')->lockForUpdate()->findOrFail($id);
            if ($po->status !== 'draft') {
                DB::rollBack();
                return back()->with('error', 'Đơn hàng không ở trạng thái nháp!');
            }

            // Chỉ tạo PO từ một phần dòng đã chọn: tách các dòng đó sang PO mới, các dòng còn lại giữ trong đơn nháp
            $draftPo = null;
            $selectedIds = collect($validated['item_ids'] ?? [])->map(fn ($v) => (int) $v)->unique();
            if ($selectedIds->isNotEmpty()) {
                $selectedItems = $po->items->whereIn('id', $selectedIds->all());
                if ($selectedItems->isEmpty()) {
                    DB::rollBack();
                    return back()->with('error', 'Các dòng đã chọn không còn trong đơn nháp, vui lòng tải lại trang.');
                }
                if ($selectedItems->count() < $po->items->count()) {
                    $draftPo = $po;
                    $po = $draftPo->replicate(['code', 'subtotal', 'total', 'total_foreign', 'debt_amount', 'debt_amount_foreign']);
                    $po->code = PurchaseOrder::generateCode($draftPo->supplier->name ?? null);
                    $po->created_by = auth()->id() ?? $draftPo->created_by;
                    $po->save();
                    PurchaseOrderItem::whereIn('id', $selectedItems->pluck('id'))->update(['purchase_order_id' => $po->id]);
                    $po->load('items.saleOrderRequestItem.saleOrderRequest.sale');

                    $draftPo->load(['items', 'currency']);
                    $draftPo->calculateTotals();
                    $draftPo->updateDebt();
                    $draftPo->save();
                }
            }

            // Chặn xác nhận PO nháp có hàng của đơn bán đang chờ BOD duyệt hủy / đã hủy
            try {
                \App\Services\SaleCancellationPurchaseGuard::assertCanOrder(
                    \App\Services\SaleCancellationPurchaseGuard::linkedSaleIds($po)
                );
            } catch (\RuntimeException $e) {
                DB::rollBack();
                return back()->with('error', $e->getMessage());
            }

            // Check payment conditions of all linked sales
            $ruleEngine = resolve(\App\Services\PaymentRuleEngine::class);
            foreach ($po->items as $item) {
                if ($item->saleOrderRequestItem && $item->saleOrderRequestItem->saleOrderRequest && $item->saleOrderRequestItem->saleOrderRequest->sale) {
                    $sale = $item->saleOrderRequestItem->saleOrderRequest->sale;
                    $check = $ruleEngine->canSendPO($sale);
                    if (!$check['allowed']) {
                        $pendingList = implode(', ', $check['blocked_milestones']);
                        DB::rollBack();
                        return back()->with('error', "Không thể xác nhận PO nháp. Đơn hàng {$sale->code} chưa đủ điều kiện thanh toán để đặt hàng do chưa thanh toán/Finance chưa xác nhận đợt: {$pendingList}");
                    }
                }
            }

            // Cập nhật thông tin và đổi trạng thái sang pending_approval (chờ duyệt)
            $prItemsForQuote = $po->items->map(fn ($it) => $it->saleOrderRequestItem)->filter();
            $updateData = [
                'cpq_number' => $validated['cpq_number'],
                'quote_id' => PurchaseOrder::resolveQuoteId($validated, $prItemsForQuote) ?? $po->quote_id,
                'tradeup_id' => array_key_exists('tradeup_id', $validated)
                    ? (trim((string) ($validated['tradeup_id'] ?? '')) ?: null)
                    : $po->tradeup_id,
                'note' => $validated['note'] ?: $po->note,
                'status' => 'pending_approval',
                'order_date' => now(), // Đặt ngày đặt hàng thực tế khi xác nhận
            ];
            if (!empty($validated['payment_terms'])) {
                $updateData['payment_terms'] = $validated['payment_terms'];
            }
            $po->update($updateData);

            // Cập nhật lại công nợ và đặt lại created_at để PO chính thức nổi lên đầu danh sách
            $po->load('items');
            $po->calculateTotals();
            $po->updateDebt();
            $po->created_at = now();
            $po->save();

            DB::commit();
            $this->purchaseOrderApprovalNotificationService->notifyApprovers($po);

            if ($draftPo) {
                return redirect()->route('purchase-requests.needs-ordering', ['tab' => 'drafts'])
                    ->with('success', 'Đã tạo Đơn đặt hàng ' . $po->code . ' từ ' . $po->items->count() . ' dòng đã chọn và gửi vào danh sách chờ duyệt. '
                        . $draftPo->items->count() . ' dòng còn lại vẫn giữ trong đơn nháp ' . $draftPo->code . '.');
            }

            return redirect()->route('purchase-orders.index', ['status' => 'pending_approval'])
                ->with('success', 'Đã xác nhận tạo Đơn đặt hàng ' . $po->code . ' và gửi vào danh sách chờ duyệt.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error confirming Draft PO: ' . $e->getMessage());
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Gộp nhiều đơn nháp cùng hãng thành 1 đơn nháp duy nhất
     */
    public function mergeDraftPos(Request $request)
    {
        $validated = $request->validate([
            'draft_ids' => 'required|array|min:2',
            'draft_ids.*' => 'required|exists:purchase_orders,id',
        ]);

        DB::beginTransaction();
        try {
            $draftPos = PurchaseOrder::whereIn('id', $validated['draft_ids'])
                ->where('status', 'draft')
                ->orderBy('created_at', 'asc')
                ->get();

            if ($draftPos->count() < 2) {
                return back()->with('error', 'Cần chọn ít nhất 2 đơn nháp để gộp!');
            }

            // Kiểm tra tất cả phải cùng hãng (supplier)
            $supplierIds = $draftPos->pluck('supplier_id')->unique();
            if ($supplierIds->count() > 1) {
                return back()->with('error', 'Chỉ có thể gộp các đơn nháp cùng một Hãng!');
            }

            // Đơn nháp đầu tiên (cũ nhất) sẽ là đơn chính để gộp vào
            $mainPo = $draftPos->first();
            $mergedPoCodes = [];
            $mergedAt = now();

            // Gộp items từ các đơn còn lại vào đơn chính
            foreach ($draftPos->skip(1) as $otherPo) {
                $mergedPoCodes[] = $otherPo->code;

                foreach ($otherPo->items as $item) {
                    // Kiểm tra xem item (cùng sale_order_request_item_id) đã có trong đơn chính chưa
                    $existingItem = PurchaseOrderItem::where('purchase_order_id', $mainPo->id)
                        ->where('sale_order_request_item_id', $item->sale_order_request_item_id)
                        ->first();

                    if ($existingItem) {
                        // Gộp số lượng
                        $existingItem->update([
                            'ordered_quantity' => $existingItem->ordered_quantity + $item->ordered_quantity,
                            'quantity' => $existingItem->quantity + $item->quantity,
                            'total' => round(($existingItem->quantity + $item->quantity) * $existingItem->unit_price, 2),
                        ]);
                    } else {
                        // Chuyển item sang đơn chính, ghi lại đợt gộp để hiển thị lên đầu nháp
                        $item->update([
                            'purchase_order_id' => $mainPo->id,
                            'draft_added_at' => $mergedAt,
                            'merged_from_code' => $otherPo->code,
                        ]);
                    }
                }

                // Gộp ghi chú nếu có
                if ($otherPo->note) {
                    $mainPo->note = $mainPo->note 
                        ? trim($mainPo->note . "\n" . $otherPo->note) 
                        : $otherPo->note;
                }

                // Xóa đơn nháp đã gộp (items đã chuyển/gộp xong)
                // Xóa các items còn dính (đã gộp qty vào existing)
                $otherPo->items()->delete();
                $otherPo->delete();
            }

            // Cập nhật lại tổng tiền cho đơn chính và đánh dấu vừa gộp để nằm lên đầu danh sách (PUR-GRP-009)
            $mergeTag = '[Vừa gộp lúc ' . now()->format('d/m/Y H:i') . ' từ: ' . implode(', ', $mergedPoCodes) . ']';
            $mainPo->note = $mainPo->note ? trim($mergeTag . "\n" . $mainPo->note) : $mergeTag;
            $mainPo->load(['items', 'currency']);
            $mainPo->calculateTotals();
            $mainPo->updateDebt();
            $mainPo->updated_at = now();
            $mainPo->save();

            DB::commit();

            $mergedNames = implode(', ', $mergedPoCodes);
            return redirect()->route('purchase-requests.needs-ordering', ['tab' => 'drafts'])
                ->with('success', "Đã gộp {$mergedNames} vào đơn nháp {$mainPo->code} thành công!");
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error merging Draft POs: ' . $e->getMessage());
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Xóa hoàn toàn đơn nháp
     */
    public function destroyDraftPo($id)
    {
        DB::beginTransaction();
        try {
            $po = PurchaseOrder::findOrFail($id);
            if ($po->status !== 'draft') {
                return back()->with('error', 'Chỉ có thể xóa đơn hàng ở trạng thái nháp!');
            }

            // Thu thập các PR liên quan trước khi xóa items
            $affectedPrIds = $po->items()
                ->whereNotNull('sale_order_request_item_id')
                ->pluck('sale_order_request_item_id')
                ->unique();

            $affectedSorIds = [];
            if ($affectedPrIds->isNotEmpty()) {
                $affectedSorIds = \App\Models\SaleOrderRequestItem::whereIn('id', $affectedPrIds)
                    ->pluck('sale_order_request_id')
                    ->unique()
                    ->filter()
                    ->toArray();
            }

            // Xóa tất cả PO items ( cascadeOnDelete sẽ tự chạy ở DB, nhưng xóa tay ở đây để chắc chắn )
            $po->items()->delete();
            $po->delete();

            // Cập nhật lại trạng thái các PR liên quan
            foreach ($affectedSorIds as $sorId) {
                $sor = \App\Models\SaleOrderRequest::find($sorId);
                if ($sor) {
                    $sor->checkAndUpdateStatus();
                }
            }

            DB::commit();
            return redirect()->route('purchase-requests.needs-ordering', ['tab' => 'drafts'])
                ->with('success', 'Đã xóa đơn hàng nháp thành công! Các sản phẩm đã quay về danh sách cần đặt.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error deleting Draft PO: ' . $e->getMessage());
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Xóa một sản phẩm cụ thể khỏi đơn nháp
     */
    public function destroyDraftPoItem($id)
    {
        DB::beginTransaction();
        try {
            $item = PurchaseOrderItem::findOrFail($id);
            $po = $item->purchaseOrder;
            
            if ($po->status !== 'draft') {
                return back()->with('error', 'Chỉ có thể sửa đơn hàng ở trạng thái nháp!');
            }

            $prItemId = $item->sale_order_request_item_id;
            $item->delete();

            // Cập nhật lại trạng thái PR liên quan
            if ($prItemId) {
                $prItem = SaleOrderRequestItem::find($prItemId);
                if ($prItem && $prItem->saleOrderRequest) {
                    $prItem->saleOrderRequest->checkAndUpdateStatus();
                }
            }

            // Kiểm tra xem PO còn sản phẩm nào không
            $po->load('items');
            if ($po->items->isEmpty()) {
                $po->delete();
                $msg = 'Đã xóa sản phẩm khỏi đơn nháp. Đơn nháp trống đã tự động được xóa.';
            } else {
                // Tính toán lại tổng tiền
                $po->calculateTotals();
                $po->updateDebt();
                $po->save();
                $msg = 'Đã xóa sản phẩm khỏi đơn nháp thành công.';
            }

            DB::commit();
            return redirect()->route('purchase-requests.needs-ordering', ['tab' => 'drafts'])
                ->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error deleting Draft PO Item: ' . $e->getMessage());
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Thông báo lỗi nếu có dòng yêu cầu đặt hàng thuộc đơn bán đang chờ BOD duyệt hủy / đã hủy.
     */
    private function saleCancellationBlockMessage(array $prItemIds): ?string
    {
        $saleIds = SaleOrderRequestItem::whereIn('sale_order_request_items.id', $prItemIds)
            ->join('sale_order_requests', 'sale_order_requests.id', '=', 'sale_order_request_items.sale_order_request_id')
            ->pluck('sale_order_requests.sale_id');

        try {
            \App\Services\SaleCancellationPurchaseGuard::assertCanOrder($saleIds);
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * PUR-NOTE-001 & PUR-NOTE-002: Lấy ghi chú duyệt P&L (Legal / BOD) theo danh sách sale_id.
     */
    private function loadPnlApprovalNotesBySale(iterable $saleIds)
    {
        $ids = collect($saleIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return \App\Models\ApprovalHistory::where('document_type', 'sale_pnl')
            ->whereIn('document_id', $ids)
            ->where('action', 'approved')
            ->whereNotNull('comment')
            ->where('comment', '!=', '')
            ->orderBy('level')
            ->orderBy('id')
            ->get()
            ->filter(fn ($h) => filled(trim((string) $h->comment)))
            ->groupBy('document_id');
    }

    /**
     * Hủy sản phẩm ở Gom đơn
     */
    public function cancelItem(Request $request, $itemId)
    {
        $item = SaleOrderRequestItem::findOrFail($itemId);
        $pr = $item->saleOrderRequest;
        $reason = $request->input('cancel_reason', $request->input('reason'));
        $cancelTarget = $request->input('cancel_target', 'order_request');

        DB::beginTransaction();
        try {
            // Xóa tất cả PO items liên kết với item này (nếu có)
            $poItems = $item->purchaseOrderItems;
            foreach ($poItems as $poItem) {
                $po = $poItem->purchaseOrder;
                $poItem->delete();
                
                // Recalculate PO totals
                $po->load('items');
                if ($po->items->isEmpty()) {
                    $po->update(['status' => 'cancelled']);
                } else {
                    $po->calculateTotals();
                    $po->updateDebt();
                    $po->save();
                }
            }

            // Đánh dấu item là đã hủy và lưu lý do
            $item->update([
                'is_cancelled' => true,
                'cancel_reason' => $reason ?: null,
            ]);

            if ($cancelTarget === 'pnl' && $pr->sale) {
                $sale = $pr->sale;
                $sale->update([
                    'pl_status' => 'need_revision',
                    'status'    => 'pending',
                ]);

                \App\Models\ApprovalHistory::recordPnlRevision(
                    $sale,
                    auth()->user(),
                    "Hủy sản phẩm ({$item->part_number}) ở bước gom đơn và yêu cầu chỉnh lại P&L: {$reason}"
                );

                $pr->update([
                    'status'         => SaleOrderRequest::STATUS_NEED_INFO,
                    'rejection_note' => "Hủy sản phẩm ({$item->part_number}) và yêu cầu chỉnh lại P&L: {$reason}",
                ]);

                if ($sale->user_id) {
                    Notification::create([
                        'user_id' => $sale->user_id,
                        'type'    => 'pnl_need_revision',
                        'title'   => 'P&L yêu cầu chỉnh sửa lại (do hủy sản phẩm gom đơn)',
                        'message' => (auth()->user()->name ?? 'PO Team') . " đã hủy sản phẩm \"{$item->part_number}\" ở bước gom đơn và yêu cầu chỉnh lại P&L cho đơn {$sale->code}. Lý do: \"{$reason}\".",
                        'link'    => route('sales.show', $sale->id) . '#pnl',
                        'icon'    => 'fas fa-chart-line',
                        'color'   => 'orange',
                    ]);
                }
            } else {
                // Revert hoặc update PR status
                $pr->checkAndUpdateStatus();
            }

            // Gửi thông báo cho Sales phụ trách
            if ($pr->created_by) {
                $senderName = auth()->user()->name ?? 'Purchasing';
                $saleCode = $pr->sale?->code ?? $pr->code;
                $activeItemsCount = $pr->items()->where('is_cancelled', false)->count();

                if ($activeItemsCount === 0 || $cancelTarget === 'pnl') {
                    $this->notifySalesNeedInfo($pr);
                } else {
                    \App\Models\Notification::create([
                        'user_id' => $pr->created_by,
                        'type' => 'order_request_item_cancelled',
                        'title' => "Sản phẩm trong PR #{$pr->code} đã bị hủy",
                        'message' => "{$senderName} đã hủy sản phẩm \"{$item->part_number}\" trong đơn {$saleCode}." . ($reason ? " Lý do: \"{$reason}\"" : ''),
                        'link' => $pr->sale_id ? route('sales.show', $pr->sale_id) : route('purchase-requests.index'),
                        'icon' => 'fas fa-exclamation-triangle',
                        'color' => 'orange',
                    ]);
                }
            }

            DB::commit();

            if ($cancelTarget === 'pnl' && $pr->sale) {
                $msg = 'Đã hủy sản phẩm "' . $item->part_number . '" và mở lại bảng P&L của đơn hàng #' . $pr->sale->code . ' cho Sales chỉnh sửa lại.';
            } else {
                $msg = 'Đã hủy sản phẩm "' . $item->part_number . '".';
                if ($pr->status === SaleOrderRequest::STATUS_NEED_INFO) {
                    $msg .= ' Do toàn bộ sản phẩm đã bị hủy, yêu cầu đã được trả về trạng thái "Thiếu thông tin" cho Sales xử lý.';
                } else {
                    $msg .= ' Sản phẩm đã bị loại khỏi Gom đơn. Bạn có thể Khôi phục hoặc theo dõi tại danh sách Duyệt PR.';
                }
            }

            return back()->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error cancelling PR item: ' . $e->getMessage());
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Khôi phục sản phẩm đã hủy ở Gom đơn
     */
    public function restoreItem(Request $request, $itemId)
    {
        $item = SaleOrderRequestItem::findOrFail($itemId);
        $pr = $item->saleOrderRequest;

        DB::beginTransaction();
        try {
            $item->update([
                'is_cancelled' => false,
                'cancel_reason' => null,
            ]);

            $pr->checkAndUpdateStatus();

            DB::commit();
            return back()->with('success', 'Đã khôi phục sản phẩm "' . $item->part_number . '" về danh sách Gom đơn đặt hàng.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error restoring PR item: ' . $e->getMessage());
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Thông báo cho Sales về sản phẩm bị hủy / có vấn đề
     */
    public function notifySalesItemIssue(Request $request, $itemId)
    {
        $item = SaleOrderRequestItem::findOrFail($itemId);
        $pr = $item->saleOrderRequest;

        $message = $request->input('message');
        if (!$message) {
            return back()->with('error', 'Vui lòng nhập nội dung thông báo cho Sales.');
        }

        $creatorId = $pr->created_by;
        if ($creatorId) {
            $senderName = auth()->user()->name ?? 'Purchasing';
            $saleCode = $pr->sale?->code ?? $pr->code;
            \App\Models\Notification::create([
                'user_id' => $creatorId,
                'type' => 'order_request_item_issue',
                'title' => "Thông báo về sản phẩm {$item->part_number}",
                'message' => "{$senderName} thông báo về sản phẩm \"{$item->part_number}\" trong đơn {$saleCode}: \"{$message}\"",
                // Dẫn tới khung "Sản phẩm bị PO hủy" trên đơn bán để Sales biết đúng dòng cần đặt lại
                'link' => $pr->sale_id ? route('sales.show', $pr->sale_id) . ($item->is_cancelled ? '#cancelled-order-items' : '') : route('purchase-requests.index'),
                'icon' => 'fas fa-info-circle',
                'color' => 'blue',
            ]);
        }

        return back()->with('success', 'Đã gửi thông báo cho Sales phụ trách đơn hàng.');
    }

    /**
     * Xóa mềm PR (SaleOrderRequest)
     */
    public function destroy($id, Request $request)
    {
        $pr = SaleOrderRequest::findOrFail($id);
        
        $this->authorize('delete', $pr);

        if (!in_array($pr->status, [SaleOrderRequest::STATUS_DRAFT, SaleOrderRequest::STATUS_PENDING_ADMIN, SaleOrderRequest::STATUS_SUBMITTED, SaleOrderRequest::STATUS_NEED_INFO])) {
            return back()->with('error', 'Không thể xóa yêu cầu đặt hàng đã được duyệt hoặc đang xử lý!');
        }

        // Dòng đã nằm trên PO chưa hủy: xóa yêu cầu sẽ làm PO mất liên kết SO (PO "không có SO")
        $activePoCodes = \App\Models\PurchaseOrderItem::whereIn('sale_order_request_item_id', $pr->items()->pluck('id'))
            ->where('status', '!=', 'cancelled')
            ->whereHas('purchaseOrder', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->with('purchaseOrder:id,code')
            ->get()
            ->pluck('purchaseOrder.code')
            ->unique()
            ->implode(', ');
        if ($activePoCodes !== '') {
            return back()->with('error', "Không thể xóa yêu cầu #{$pr->code}: sản phẩm đã được đặt trên PO {$activePoCodes}. Hủy PO trước nếu thật sự cần xóa.");
        }

        DB::transaction(function () use ($pr, $request) {
            $pr->delete_reason = $request->input('reason');
            $pr->save(); // Save the delete reason to the database
            $pr->delete();
        });

        // Gửi thông báo cho Sales (người tạo PR) biết PR đã bị xóa
        $this->notifySalesPrStatusChanged($pr, 'deleted', $request->input('reason'));

        // Ở lại trang đang thao tác (danh sách Yêu cầu đặt hàng hoặc chi tiết đơn bán)
        return back()->with('success', 'Đã xóa yêu cầu đặt hàng #' . $pr->code . '! (Có thể khôi phục ở mục Yêu cầu đã xóa)');
    }

    /**
     * Danh sách PR đã bị xóa mềm
     */
    public function deletedList(Request $request)
    {
        $code = $request->input('code');
        $sale_code = $request->input('sale_code');
        $note = $request->input('note');

        $query = SaleOrderRequest::onlyTrashed()->with(['deleteLog', 'sale', 'creator', 'items.vendor', 'attachments']);

        if ($code) {
            $query->where('code', 'like', '%' . $code . '%');
        }

        if ($sale_code) {
            $query->whereHas('sale', function ($q) use ($sale_code) {
                $q->where('code', 'like', '%' . $sale_code . '%');
            });
        }

        if ($note) {
            $query->where('note', 'like', '%' . $note . '%');
        }

        $requests = $query->orderBy('deleted_at', 'desc')->paginate(20)->withQueryString();
        $statusLabels = SaleOrderRequest::getStatusLabels();

        return view('purchasing.pr-deleted-list', compact('requests', 'statusLabels'));
    }

    /**
     * Khôi phục PR đã bị xóa mềm
     */
    public function restore($id)
    {
        $pr = SaleOrderRequest::onlyTrashed()->findOrFail($id);
        
        $this->authorize('delete', $pr);

        DB::transaction(function () use ($pr) {
            // Xóa lý do xóa khi khôi phục
            $pr->delete_reason = null;
            $pr->save();
            $pr->restore();

            // Yêu cầu bị xóa khi mọi sản phẩm đã đặt đủ trên PO chưa hủy: chuyển Hoàn thành thay vì
            // để mãi "Thiếu thông tin". Còn dòng chưa đặt thì giữ nguyên để Sales sửa và gửi duyệt lại
            // (duyệt lại mới đưa sản phẩm về PO đang chờ chỉnh sửa).
            $activeItems = $pr->items()->where('is_cancelled', false)->get();
            if ($activeItems->isNotEmpty() && $activeItems->every(fn ($item) => $item->ordered_quantity_total >= $item->quantity)) {
                $pr->checkAndUpdateStatus();
            }

            // Ghi nhận audit log qua ActivityLogService
            app(\App\Services\ActivityLogService::class)->log(
                'restored',
                $pr,
                null,
                "Khôi phục Yêu cầu đặt hàng #{$pr->code}"
            );
        });

        return redirect()->route('purchase-requests.index')
            ->with('success', 'Đã khôi phục thành công yêu cầu đặt hàng #' . $pr->code . '!');
    }

    /**
     * Gửi thông báo cho Sales khi PR được duyệt hoặc bị xóa
     */
    private function notifySalesPrStatusChanged(SaleOrderRequest $pr, string $action, ?string $reason = null): void
    {
        $pr->load('sale');

        $approverName = auth()->user()->name ?? 'PO Team';
        $saleCode = $pr->sale->code ?? 'N/A';
        $link = $pr->sale ? route('sales.show', $pr->sale_id) : null;

        foreach ($this->prRecipientIds($pr) as $creatorId) {

        if ($action === 'approved') {
            Notification::create([
                'user_id' => $creatorId,
                'type' => 'order_request_approved',
                'title' => 'Yêu cầu đặt hàng đã được duyệt',
                'message' => "{$approverName} đã duyệt yêu cầu đặt hàng ({$pr->code}) cho đơn {$saleCode}. Các sản phẩm đã sẵn sàng để đặt hàng.",
                'link' => $link,
                'icon' => 'fas fa-check-circle',
                'color' => 'green',
            ]);
        } elseif ($action === 'deleted') {
            Notification::create([
                'user_id' => $creatorId,
                'type' => 'order_request_deleted',
                'title' => 'Yêu cầu đặt hàng đã bị xóa',
                'message' => "{$approverName} đã xóa yêu cầu đặt hàng ({$pr->code}) cho đơn {$saleCode}." . ($reason ? " Lý do: \"{$reason}\"" : ''),
                'link' => $link,
                'icon' => 'fas fa-trash',
                'color' => 'red',
            ]);
        }
        }
    }

    /**
     * Gửi thông báo cho Sales khi PR bị trả về "Thiếu thông tin"
     */
    private function notifySalesNeedInfo(SaleOrderRequest $pr)
    {
        $pr->load('sale');

        $approverName = auth()->user()->name ?? 'PO Team';
        $saleCode = $pr->sale->code ?? 'N/A';

        // Thông báo cho người tạo PR và Sales phụ trách đơn (P.I.C chính/phụ)
        foreach ($this->prRecipientIds($pr) as $creatorId) {
        \App\Models\Notification::create([
            'user_id' => $creatorId,
            'type' => 'order_request_need_info',
            'title' => 'Yêu cầu đặt hàng cần bổ sung thông tin',
            'message' => "{$approverName} đã trả yêu cầu đặt hàng ({$pr->code}) cho đơn {$saleCode} về vì: \"{$pr->rejection_note}\". Vui lòng chỉnh sửa và gửi lại.",
            'link' => $pr->sale ? route('sales.show', $pr->sale_id) : null,
            'icon' => 'fas fa-exclamation-triangle',
            'color' => 'orange',
        ]);
        }
    }

    /**
     * Người nhận thông báo của yêu cầu đặt hàng: người tạo PR + Sales phụ trách đơn.
     *
     * @return int[]
     */
    private function prRecipientIds(SaleOrderRequest $pr): array
    {
        return collect([$pr->created_by])
            ->merge($pr->sale ? $pr->sale->salesRecipientIds() : [])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => $id === (int) auth()->id())
            ->unique()
            ->values()
            ->all();
    }
}
