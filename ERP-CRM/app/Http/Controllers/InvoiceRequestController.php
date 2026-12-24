<?php

namespace App\Http\Controllers;

use App\Models\InvoiceRequest;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class InvoiceRequestController extends Controller
{
    /**
     * Store a new invoice request
     */
    public function store(Request $request, Sale $sale)
    {
        if ($blockReason = $sale->invoiceRequestBlockReason()) {
            return back()->with('error', $blockReason);
        }

        if ($sale->isMissingBankGuaranteeLetter()) {
            return back()->with('error', Sale::MISSING_BANK_GUARANTEE_LETTER_MESSAGE);
        }

        $validated = $request->validate([
            'export_id' => 'nullable|exists:exports,id',
            'tax_name' => 'required|string|max:255',
            'tax_address' => 'required|string|max:500',
            'tax_code' => 'required|string|max:50',
            'billing_email' => 'nullable|email|max:255',
            'note' => 'nullable|string',
            'needs_draft' => 'nullable|boolean',
            
            // New fields
            'seller_name' => 'required|string|max:255',
            'seller_company' => 'required|string|max:255',
            'invoice_content_note' => 'nullable|string',
            'customer_email' => 'nullable|string|max:255',
            'delivery_address' => 'nullable|string|max:500',
            'delivery_contact' => 'nullable|string|max:255',
            'delivery_phone' => 'nullable|string|max:50',
            'payment_terms_note' => 'nullable|string',
            'item_descriptions' => 'nullable|array',
            'item_descriptions.*' => 'nullable|string',
        ]);

        $validated['needs_draft'] = $request->boolean('needs_draft');

        // Process partial items to invoice
        $requestedItems = [];
        $itemsInput = $request->input('items', []);

        if (!empty($itemsInput) && is_array($itemsInput)) {
            foreach ($sale->items as $saleItem) {
                $qtyInput = (float)($itemsInput[$saleItem->id]['quantity'] ?? 0);
                if ($qtyInput > 0) {
                    $maxQty = $saleItem->remaining_invoicable_quantity;
                    $actualQty = min($qtyInput, $maxQty > 0 ? $maxQty : $saleItem->quantity);
                    $customDesc = $request->input("item_descriptions.{$saleItem->id}") ?: ($saleItem->product_name ?: ($saleItem->product->name ?? ''));

                    $requestedItems[] = [
                        'sale_item_id' => $saleItem->id,
                        'product_id' => $saleItem->product_id,
                        'product_name' => $saleItem->product_name ?: ($saleItem->product->name ?? ''),
                        'product_code' => $saleItem->product->code ?? '',
                        'quantity' => $actualQty,
                        'price' => (float)$saleItem->price,
                        'vat' => (float)$saleItem->vat,
                        'is_service' => (bool)$saleItem->is_service,
                        'is_from_stock' => (bool)$saleItem->is_from_stock,
                        'custom_description' => $customDesc,
                    ];
                }
            }
        }

        if (empty($requestedItems)) {
            // Default to all items with their remaining invoicable quantities
            foreach ($sale->items as $saleItem) {
                $rem = $saleItem->remaining_invoicable_quantity;
                if ($rem <= 0 && $sale->invoiceRequests->isNotEmpty()) continue;
                $actualQty = $rem > 0 ? $rem : $saleItem->quantity;
                $customDesc = $request->input("item_descriptions.{$saleItem->id}") ?: ($saleItem->product_name ?: ($saleItem->product->name ?? ''));

                $requestedItems[] = [
                    'sale_item_id' => $saleItem->id,
                    'product_id' => $saleItem->product_id,
                    'product_name' => $saleItem->product_name ?: ($saleItem->product->name ?? ''),
                    'product_code' => $saleItem->product->code ?? '',
                    'quantity' => $actualQty,
                    'price' => (float)$saleItem->price,
                    'vat' => (float)$saleItem->vat,
                    'is_service' => (bool)$saleItem->is_service,
                    'is_from_stock' => (bool)$saleItem->is_from_stock,
                    'custom_description' => $customDesc,
                ];
            }
        }

        if (empty($requestedItems)) {
            return back()->with('error', 'Tất cả các sản phẩm trong đơn hàng đã được xuất hóa đơn đầy đủ.');
        }

        $secondaryUserId = $request->input('secondary_user_id', $sale->secondary_user_id);
        $secondaryUserId = $secondaryUserId ? (int)$secondaryUserId : null;
        if ($secondaryUserId === (int)$sale->user_id) {
            $secondaryUserId = null;
        }

        $marginBeneficiaryId = $sale->user_id;
        $primaryMarginPercent = 100.00;
        $secondaryMarginPercent = 0.00;

        if ($secondaryUserId) {
            $splitMode = $request->input('split_mode');
            if ($splitMode === 'secondary_100') {
                $marginBeneficiaryId = $secondaryUserId;
                $primaryMarginPercent = 0.00;
                $secondaryMarginPercent = 100.00;
            } elseif ($splitMode === 'percent' || ($request->filled('primary_margin_percent') && $request->filled('secondary_margin_percent'))) {
                $primaryMarginPercent = round((float)($request->input('primary_margin_percent', 100)), 2);
                $secondaryMarginPercent = round((float)($request->input('secondary_margin_percent', 0)), 2);
                $marginBeneficiaryId = ($secondaryMarginPercent > $primaryMarginPercent) ? $secondaryUserId : $sale->user_id;
            } elseif ($splitMode === 'primary_100') {
                $marginBeneficiaryId = $sale->user_id;
                $primaryMarginPercent = 100.00;
                $secondaryMarginPercent = 0.00;
            } else {
                $chosen = $request->input('margin_beneficiary_id');
                if ($chosen && (int)$chosen === $secondaryUserId) {
                    $marginBeneficiaryId = $secondaryUserId;
                    $primaryMarginPercent = 0.00;
                    $secondaryMarginPercent = 100.00;
                } else {
                    $marginBeneficiaryId = $sale->user_id;
                    $primaryMarginPercent = 100.00;
                    $secondaryMarginPercent = 0.00;
                }
            }
        }

        $invoiceRequest = new InvoiceRequest($validated);
        $invoiceRequest->sale_id = $sale->id;
        $invoiceRequest->requester_id = auth()->id();
        $invoiceRequest->secondary_user_id = $secondaryUserId;
        $invoiceRequest->margin_beneficiary_id = $marginBeneficiaryId;
        $invoiceRequest->primary_margin_percent = $primaryMarginPercent;
        $invoiceRequest->secondary_margin_percent = $secondaryMarginPercent;
        $invoiceRequest->status = 'pending';
        $invoiceRequest->requested_items = $requestedItems;
        $invoiceRequest->save();

        // Sync margin distribution back to sale
        $sale->update([
            'secondary_user_id' => $secondaryUserId,
            'margin_beneficiary_id' => $marginBeneficiaryId,
            'primary_margin_percent' => $primaryMarginPercent,
            'secondary_margin_percent' => $secondaryMarginPercent,
        ]);

        $itemSummary = implode(', ', array_map(function($i) {
            return ($i['product_name'] ?? 'SP') . ' (SL: ' . ($i['quantity'] ?? 0) . ')';
        }, $requestedItems));

        \App\Models\InvoiceRequestRevision::create([
            'invoice_request_id' => $invoiceRequest->id,
            'user_id' => auth()->id(),
            'version' => 1,
            'action' => 'created',
            'note' => ($invoiceRequest->needs_draft ? 'Khởi tạo yêu cầu xuất HĐ (Cần HĐ nháp)' : 'Khởi tạo yêu cầu xuất HĐ (Xuất trực tiếp)') . ' - Chi tiết mặt hàng: ' . $itemSummary,
        ]);

        // Báo Kế toán có yêu cầu xuất HĐ mới
        foreach (\App\Models\User::where('status', 'active')->whereHas('roles', fn ($q) => $q->where('slug', 'accountant'))->get() as $accountant) {
            \App\Models\Notification::create([
                'user_id' => $accountant->id,
                'type' => 'invoice_alert',
                'title' => 'Yêu cầu xuất hóa đơn mới - ' . $sale->code,
                'message' => auth()->user()->name . " gửi yêu cầu xuất hóa đơn #{$invoiceRequest->id} cho đơn {$sale->code}"
                    . ($invoiceRequest->needs_draft ? ' (cần HĐ nháp).' : ' (xuất trực tiếp).'),
                'link' => route('invoice-requests.show', $invoiceRequest->id),
                'icon' => 'fas fa-file-invoice-dollar',
                'color' => 'indigo',
            ]);
        }

        // Kho thấy ngay phiếu xuất để chuẩn bị hàng; chỉ duyệt xuất được sau khi Kế toán xuất HĐ
        $exportMessage = '';
        try {
            $export = DB::transaction(function () use ($invoiceRequest, $sale) {
                $items = $this->capToRemainingExportable($sale, $this->exportItemsFromRequest($invoiceRequest, $sale));
                if (empty($items)) {
                    return null;
                }
                $warehouseId = \App\Models\Warehouse::active()->value('id') ?: 1;

                return $this->createLinkedExport($invoiceRequest, $sale, $items, (int) $warehouseId, 'Kho chuẩn bị hàng, chờ Kế toán xuất hóa đơn.', 'pending_invoice');
            });
            if ($export) {
                $this->notifyWarehouseUsers(
                    $export,
                    'Chuẩn bị hàng - ' . $sale->code,
                    "Đơn {$sale->code} vừa gửi yêu cầu xuất hóa đơn. Phiếu xuất {$export->code} đang chờ Kế toán xuất HĐ, kho chuẩn bị hàng trước."
                );
                $exportMessage = " Đã tạo phiếu xuất kho {$export->code} (chờ Kế toán xuất HĐ) để kho chuẩn bị hàng.";
            }
        } catch (\Throwable $e) {
            report($e);
            $exportMessage = ' Chưa tạo được phiếu xuất kho, Admin tạo yêu cầu xuất hàng sau khi xuất HĐ.';
        }

        return back()->with('success', 'Đã gửi yêu cầu xuất hóa đơn thành công!' . $exportMessage);
    }

    /**
     * Update content of invoice request (general note & per-part descriptions)
     */
    public function updateContent(Request $request, InvoiceRequest $invoiceRequest)
    {
        $validated = $request->validate([
            'seller_name' => 'required|string|max:255',
            'seller_company' => 'required|string|max:255',
            'tax_name' => 'required|string|max:255',
            'tax_code' => 'required|string|max:100',
            'tax_address' => 'required|string|max:500',
            'billing_email' => 'nullable|string|max:255',
            'delivery_address' => 'nullable|string|max:500',
            'delivery_contact' => 'nullable|string|max:255',
            'delivery_phone' => 'nullable|string|max:50',
            'invoice_content_note' => 'nullable|string',
            'payment_terms_note' => 'nullable|string',
            'note' => 'nullable|string',
            'item_descriptions' => 'nullable|array',
            'item_descriptions.*' => 'nullable|string',
        ]);

        if ($request->has('margin_beneficiary_id') || $request->has('primary_margin_percent') || $request->has('secondary_user_id')) {
            $secId = $request->input('secondary_user_id', $invoiceRequest->secondary_user_id);
            $secId = $secId ? (int)$secId : null;
            if ($secId === (int)$invoiceRequest->sale->user_id) $secId = null;

            $pPercent = round((float)$request->input('primary_margin_percent', $invoiceRequest->primary_margin_percent ?? 100), 2);
            $sPercent = round((float)$request->input('secondary_margin_percent', $invoiceRequest->secondary_margin_percent ?? 0), 2);
            $benId = $request->input('margin_beneficiary_id', $invoiceRequest->margin_beneficiary_id ?? $invoiceRequest->sale->user_id);

            $validated['secondary_user_id'] = $secId;
            $validated['margin_beneficiary_id'] = $benId;
            $validated['primary_margin_percent'] = $pPercent;
            $validated['secondary_margin_percent'] = $sPercent;

            $invoiceRequest->sale->update([
                'secondary_user_id' => $secId,
                'margin_beneficiary_id' => $benId,
                'primary_margin_percent' => $pPercent,
                'secondary_margin_percent' => $sPercent,
            ]);
        }

        $invoiceRequest->update($validated);

        return back()->with('success', 'Cập nhật nội dung xuất hóa đơn thành công!');
    }

    /**
     * Upload / Re-import draft invoice (Accountant / Sales Admin)
     */
    public function issueDraft(Request $request, InvoiceRequest $invoiceRequest)
    {
        if (!auth()->user()->hasAnyRole(['super_admin', 'sales_manager', 'accountant'])) {
            return back()->with('error', 'Bạn không có quyền thực hiện thao tác này.');
        }
        $request->validate([
            'draft_file' => 'nullable|file|mimes:pdf,jpg,png,doc,docx|max:10240',
            'invoice_number' => 'nullable|string|max:100',
            'invoice_date' => 'nullable|date',
            'payment_due_date' => 'nullable|date',
            'note' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $path = $invoiceRequest->draft_path;
            if ($request->hasFile('draft_file')) {
                $path = $request->file('draft_file')->store('invoices/drafts', 'public');
                $invoiceRequest->draft_path = $path;
                $invoiceRequest->official_path = $path;
            }
            if ($request->filled('invoice_number')) {
                $invoiceRequest->invoice_number = trim((string) $request->invoice_number);
            }

            // Update invoice_date / payment_due_date on Sale if provided
            $dateUpdates = array_filter([
                'invoice_date' => $request->invoice_date,
                'payment_due_date' => $request->payment_due_date,
            ]);
            if (!empty($dateUpdates)) {
                $invoiceRequest->sale->update($dateUpdates);
            }

            $isReimport = ($invoiceRequest->status === 'rejected');
            $maxVersion = (int) $invoiceRequest->revisions()->max('version');
            $nextVersion = $maxVersion > 0 ? ($maxVersion + 1) : 1;
            $action = $isReimport ? 'reimported' : 'draft_uploaded';

            $invoiceRequest->update([
                'status' => 'draft_issued',
                'admin_id' => auth()->id(),
                'rejection_reason' => null,
            ]);

            \App\Models\InvoiceRequestRevision::create([
                'invoice_request_id' => $invoiceRequest->id,
                'user_id' => auth()->id(),
                'version' => $nextVersion,
                'action' => $action,
                'draft_path' => $path,
                'official_path' => $path,
                'note' => $request->note ?: ($isReimport ? "Kế toán import lại hóa đơn (Phiên bản v{$nextVersion})" : "Tải lên file hóa đơn (Phiên bản v{$nextVersion})"),
            ]);

            // Notify Sales requester
            \App\Models\Notification::create([
                'user_id' => $invoiceRequest->requester_id,
                'type' => 'invoice_draft_issued',
                'title' => $isReimport ? 'Hóa đơn đã được import lại' : 'Hóa đơn đã được tải lên',
                'message' => $isReimport 
                    ? "Kế toán đã import lại file hóa đơn (v{$nextVersion}) cho đơn hàng {$invoiceRequest->sale->code}. Vui lòng kiểm tra và xác nhận."
                    : "Hóa đơn cho đơn hàng {$invoiceRequest->sale->code} đã được tải lên. Vui lòng kiểm tra và xác nhận.",
                'link' => route('invoice-requests.show', $invoiceRequest->id),
                'icon' => 'fas fa-file-invoice',
                'color' => 'blue',
            ]);

            DB::commit();
            return back()->with('success', $isReimport ? 'Đã import lại file hóa đơn thành công!' : 'Đã import file hóa đơn thành công!');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Upload official invoice and delivery note (Finance Admin) - Retained for backward compatibility
     */
    public function issueOfficial(Request $request, InvoiceRequest $invoiceRequest)
    {
        if (!auth()->user()->hasAnyRole(['super_admin', 'accountant'])) {
            return back()->with('error', 'Bạn không có quyền thực hiện thao tác này.');
        }
        $request->validate([
            'invoice_number' => 'nullable|string|max:100',
            'invoice_date' => 'nullable|date',
            'payment_due_date' => 'nullable|date',
            'official_file' => 'nullable|file|mimes:pdf,jpg,png,doc,docx|max:10240',
            'delivery_note_file' => 'nullable|file|mimes:pdf,jpg,png,doc,docx|max:10240',
        ]);

        DB::beginTransaction();
        try {
            if ($request->filled('invoice_number')) {
                $invoiceRequest->invoice_number = trim((string) $request->invoice_number);
            }
            if ($request->filled('invoice_date')) {
                $invoiceRequest->invoiced_at = \Carbon\Carbon::parse($request->invoice_date);
                $invoiceRequest->is_invoiced = true;
            }
            $dateUpdates = array_filter([
                'invoice_date' => $request->invoice_date,
                'payment_due_date' => $request->payment_due_date,
            ]);
            if (!empty($dateUpdates) && $invoiceRequest->sale) {
                $invoiceRequest->sale->update($dateUpdates);
            }
            if ($request->hasFile('official_file')) {
                $invoiceRequest->official_path = $request->file('official_file')->store('invoices/official', 'public');
            }

            if ($request->hasFile('delivery_note_file')) {
                $invoiceRequest->delivery_note_path = $request->file('delivery_note_file')->store('invoices/delivery_notes', 'public');
            }

            $invoiceRequest->status = 'official_issued';
            $invoiceRequest->finance_id = auth()->id();
            $invoiceRequest->save();

            $currentVersion = (int) $invoiceRequest->revisions()->max('version') ?: 1;
            \App\Models\InvoiceRequestRevision::create([
                'invoice_request_id' => $invoiceRequest->id,
                'user_id' => auth()->id(),
                'version' => $currentVersion,
                'action' => 'official_issued',
                'draft_path' => $invoiceRequest->draft_path,
                'official_path' => $invoiceRequest->official_path ?: $invoiceRequest->draft_path,
                'delivery_note_path' => $invoiceRequest->delivery_note_path,
                'note' => 'Xác nhận và hoàn tất hóa đơn',
            ]);

            // Đã xuất HĐ: phiếu xuất chờ Kế toán chuyển sang chờ kho duyệt xuất
            $this->releaseLinkedExports($invoiceRequest);

            // Update invoice_date and payment_due_date on Sale if provided
            if ($request->filled('invoice_date') || $request->filled('payment_due_date')) {
                $invoiceRequest->sale->update(array_filter([
                    'invoice_date' => $request->invoice_date,
                    'payment_due_date' => $request->payment_due_date,
                ]));
            }

            DB::commit();
            return back()->with('success', 'Đã xác nhận hoàn tất hóa đơn!');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Sales confirms the attached invoice file is correct and completes the invoice flow.
     */
    public function confirm(Request $request, InvoiceRequest $invoiceRequest)
    {
        if (auth()->id() !== (int)$invoiceRequest->requester_id && auth()->id() !== (int)($invoiceRequest->sale->user_id ?? 0) && !auth()->user()->hasAnyRole(['super_admin', 'sales_manager'])) {
            return back()->with('error', 'Bạn không có quyền xác nhận hóa đơn cho yêu cầu này.');
        }
        if ($invoiceRequest->status !== 'draft_issued') {
            return back()->with('error', 'Chỉ có thể xác nhận hóa đơn đang ở trạng thái chờ Sales kiểm tra.');
        }

        DB::beginTransaction();
        try {
            $invoiceRequest->update([
                'status' => 'official_issued',
                'finance_id' => $invoiceRequest->admin_id ?? auth()->id(),
                'official_path' => $invoiceRequest->draft_path,
                // Ngày HĐ kế toán nhập lúc tải HĐ (lưu trên đơn) để báo cáo / công nợ có ngày xuất HĐ
                'is_invoiced' => true,
                'invoiced_at' => $invoiceRequest->invoiced_at ?? $invoiceRequest->sale->invoice_date ?? now(),
            ]);

            $currentVersion = (int) $invoiceRequest->revisions()->max('version') ?: 1;
            \App\Models\InvoiceRequestRevision::create([
                'invoice_request_id' => $invoiceRequest->id,
                'user_id' => auth()->id(),
                'version' => $currentVersion,
                'action' => 'official_issued',
                'draft_path' => $invoiceRequest->draft_path,
                'official_path' => $invoiceRequest->draft_path,
                'note' => 'Sales đã kiểm tra và xác nhận hóa đơn chính xác - Hoàn tất quy trình xuất HĐ.',
            ]);

            // Đã xuất HĐ: phiếu xuất chờ Kế toán chuyển sang chờ kho duyệt xuất
            $this->releaseLinkedExports($invoiceRequest);

            // Ensure invoice_date and payment_due_date on Sale are set
            $sale = $invoiceRequest->sale;
            $updates = [];
            if (empty($sale->invoice_date)) {
                $updates['invoice_date'] = now()->toDateString();
            }
            // Đơn có lộ trình thanh toán: hạn được tính theo từng đợt, không lấy công nợ KH
            if (empty($sale->payment_due_date) && !$sale->paymentSchedules()->exists()) {
                $debtDays = (int)($sale->customer->debt_days ?? 30);
                $baseDate = !empty($updates['invoice_date']) ? \Carbon\Carbon::parse($updates['invoice_date']) : ($sale->invoice_date ? \Carbon\Carbon::parse($sale->invoice_date) : now());
                $updates['payment_due_date'] = $baseDate->copy()->addDays($debtDays)->toDateString();
            }
            if (!empty($updates)) {
                $sale->update($updates);
            }

            // Notify Accountants / Finance
            $accountants = \App\Models\User::whereHas('roles', fn($q) => $q->whereIn('slug', ['accountant', 'super_admin', 'sales_manager']))->get();
            foreach ($accountants as $acc) {
                if ($acc->id !== auth()->id()) {
                    \App\Models\Notification::create([
                        'user_id' => $acc->id,
                        'type' => 'invoice_confirmed',
                        'title' => 'Sales đã xác nhận hoàn tất hóa đơn',
                        'message' => "Sales (" . auth()->user()->name . ") đã xác nhận hóa đơn cho đơn {$invoiceRequest->sale->code}. Quy trình hóa đơn đã hoàn tất.",
                        'link' => route('invoice-requests.show', $invoiceRequest->id),
                        'icon' => 'fas fa-check-circle',
                        'color' => 'green',
                    ]);
                }
            }

            DB::commit();
            return back()->with('success', 'Đã xác nhận hóa đơn thành công! Quy trình hóa đơn đã hoàn tất.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Reject draft invoice / Mark incorrect (Sales or Manager)
     */
    public function reject(Request $request, InvoiceRequest $invoiceRequest)
    {
        $request->validate([
            'reason' => 'required|string',
        ]);

        if (auth()->id() !== (int)$invoiceRequest->requester_id && auth()->id() !== (int)($invoiceRequest->sale->user_id ?? 0) && !auth()->user()->hasAnyRole(['super_admin', 'sales_manager'])) {
            return back()->with('error', 'Bạn không có quyền phản hồi hóa đơn cho yêu cầu này.');
        }

        DB::beginTransaction();
        try {
            $currentVersion = (int) $invoiceRequest->revisions()->max('version') ?: 1;

            $invoiceRequest->update([
                'status' => 'rejected',
                'rejection_reason' => $request->reason,
            ]);

            \App\Models\InvoiceRequestRevision::create([
                'invoice_request_id' => $invoiceRequest->id,
                'user_id' => auth()->id(),
                'version' => $currentVersion,
                'action' => 'draft_rejected',
                'draft_path' => $invoiceRequest->draft_path,
                'note' => $request->reason,
            ]);

            // Notify Accountants / Admins
            $accountants = \App\Models\User::whereHas('roles', fn($q) => $q->whereIn('slug', ['accountant', 'super_admin', 'sales_manager']))->get();
            foreach ($accountants as $acc) {
                if ($acc->id !== auth()->id()) {
                    \App\Models\Notification::create([
                        'user_id' => $acc->id,
                        'type' => 'invoice_draft_rejected',
                        'title' => 'Hóa đơn nháp bị phản hồi chưa chính xác',
                        'message' => "Sales (" . auth()->user()->name . ") báo HĐ nháp cho đơn {$invoiceRequest->sale->code} chưa chính xác. Lý do: {$request->reason}. Vui lòng kiểm tra và import lại.",
                        'link' => route('invoice-requests.show', $invoiceRequest->id),
                        'icon' => 'fas fa-exclamation-circle',
                        'color' => 'orange',
                    ]);
                }
            }

            DB::commit();
            return back()->with('success', 'Đã ghi nhận phản hồi chưa chính xác. Kế toán có thể import lại bản nháp từ yêu cầu này.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Cancel/Delete request
     */
    public function cancel(InvoiceRequest $invoiceRequest)
    {
        if ($invoiceRequest->status !== 'pending' && !auth()->user()->hasAnyRole(['super_admin', 'sales_manager'])) {
            return back()->with('error', 'Không thể hủy yêu cầu đã được xử lý.');
        }

        $sale = $invoiceRequest->sale;

        // Phiếu xuất kho do chính yêu cầu này tạo ra (notifyWarehouse) thì xóa kèm, trừ khi kho đã xuất xong
        $linkedExport = $invoiceRequest->export_id ? \App\Models\Export::find($invoiceRequest->export_id) : null;
        $ownsExport = $linkedExport && str_contains((string) $linkedExport->note, "yêu cầu hóa đơn #{$invoiceRequest->id} ");
        if ($ownsExport && $linkedExport->status === 'completed') {
            return back()->with('error', "Không thể xóa: phiếu xuất kho {$linkedExport->code} của yêu cầu này đã hoàn thành. Vui lòng xử lý nhập trả kho trước.");
        }

        DB::beginTransaction();
        try {
            if ($ownsExport) {
                \App\Models\InvoiceRequest::where('export_id', $linkedExport->id)
                    ->where('id', '!=', $invoiceRequest->id)
                    ->update(['export_id' => null]);
                $linkedExport->items()->delete();
                $linkedExport->delete();
            }

            $invoiceRequest->revisions()->delete();
            $invoiceRequest->delete();

            // Không còn đợt nào đã xuất HĐ thì gỡ ngày HĐ / hạn thanh toán đã tự điền khi duyệt
            if ($sale && !$sale->invoiceRequests()->where(fn ($q) => $q->where('status', 'official_issued')->orWhere('is_invoiced', true))->exists()) {
                $sale->update(['invoice_date' => null, 'payment_due_date' => null]);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }

        $message = 'Đã hủy yêu cầu xuất hóa đơn.' . ($ownsExport ? " Đã xóa kèm phiếu xuất kho {$linkedExport->code}." : '');
        return $sale
            ? redirect()->route('sales.show', $sale->id)->with('success', $message)
            : back()->with('success', $message);
    }

    public function show(InvoiceRequest $invoiceRequest)
    {
        $invoiceRequest->load(['sale.items.product', 'requester', 'export.items.product', 'revisions.user', 'secondaryUser', 'marginBeneficiary', 'sale.user', 'sale.secondaryUser']);
        $sale = $invoiceRequest->sale;

        // 1. HĐMB / Hợp đồng mua bán
        $hdmbFiles = $sale->attachments ?? collect();

        // 2. PNL attachments
        $pnlFiles = $sale->pnlAttachments ?? collect();

        // 3. UNC / Proof of payment
        $uncFiles = \App\Models\PaymentApprovalLog::where('sale_id', $sale->id)
            ->whereNotNull('attachment_path')
            ->get();

        // 4. E-licenses: chỉ license của dòng PO thuộc SO này (PO gom nhiều SO)
        $licenseFiles = $sale ? $sale->licenseFiles() : [];

        // Dropdown data for active warehouses
        $warehouses = \App\Models\Warehouse::where('status', 'active')->get();
        $salesUsers = \App\Models\User::orderBy('name')->get();

        return view('invoices.show', compact('invoiceRequest', 'sale', 'hdmbFiles', 'pnlFiles', 'uncFiles', 'licenseFiles', 'warehouses', 'salesUsers'));
    }

    /**
     * Tải file Excel nội dung yêu cầu xuất hóa đơn
     */
    public function downloadExcel(InvoiceRequest $invoiceRequest)
    {
        abort_unless($invoiceRequest->sale, 404);
        $this->authorize('view', $invoiceRequest->sale);

        $invoiceRequest->load(['sale.items.product', 'requester', 'export.items.product']);
        $export = new \App\Exports\InvoiceRequestExport($invoiceRequest);
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($export->build());

        return response()->streamDownload(fn () => $writer->save('php://output'), $export->fileName(), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Admin notifies Accountant to issue official invoice
     */
    public function notifyAccountant(Request $request, InvoiceRequest $invoiceRequest)
    {
        $sale = $invoiceRequest->sale;
        $note = $request->input('note', 'Admin đã yêu cầu Kế toán tiến hành xuất hóa đơn.');

        // Create revision log
        \App\Models\InvoiceRequestRevision::create([
            'invoice_request_id' => $invoiceRequest->id,
            'user_id' => auth()->id(),
            'version' => (int) $invoiceRequest->revisions()->max('version') ?: 1,
            'action' => 'admin_notified_accountant',
            'note' => $note,
        ]);

        // Send notifications to accountants
        $accountants = \App\Models\User::whereHas('roles', fn($q) => $q->whereIn('slug', ['accountant', 'super_admin']))->get();
        foreach ($accountants as $acc) {
            \App\Models\Notification::create([
                'user_id' => $acc->id,
                'type' => 'invoice_alert',
                'title' => 'Yêu cầu xuất hóa đơn cho đơn ' . $sale->code,
                'message' => "Admin (" . auth()->user()->name . ") đã yêu cầu xuất hóa đơn cho đơn hàng {$sale->code}. {$note}",
                'link' => route('invoice-requests.show', $invoiceRequest->id),
                'icon' => 'fas fa-file-invoice-dollar',
                'color' => 'indigo',
            ]);
        }

        return back()->with('success', 'Đã gửi thông báo yêu cầu Kế toán xuất hóa đơn thành công!');
    }

    /**
     * Admin notifies Warehouse to export goods and creates warehouse export slip if not yet created
     */
    public function notifyWarehouse(Request $request, InvoiceRequest $invoiceRequest)
    {
        $sale = $invoiceRequest->sale;
        $note = $request->input('note', 'Admin đã thông báo bộ phận Kho thực hiện xuất hàng.');
        $warehouseId = $request->input('warehouse_id') ?: (\App\Models\Warehouse::active()->value('id') ?: 1);

        if (!$invoiceRequest->is_invoiced && $invoiceRequest->status !== 'official_issued') {
            return back()->with('error', 'Kế toán chưa xuất hóa đơn cho yêu cầu này, chưa thể yêu cầu kho xuất hàng.');
        }

        DB::beginTransaction();
        try {
            $linkedExport = $invoiceRequest->export_id ? \App\Models\Export::find($invoiceRequest->export_id) : null;
            if ($linkedExport && in_array($linkedExport->status, ['completed', 'cancelled'], true)) {
                DB::rollBack();
                return back()->with('error', "Phiếu xuất kho {$linkedExport->code} của yêu cầu này đã {$linkedExport->status_label}.");
            }

            // Check if there are physical goods in this invoice request
            $itemsToExport = [];
            $customItemsInput = $request->input('items', []);

            if ($linkedExport) {
                $itemsToExport = $linkedExport->items->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'quantity' => (int) $item->quantity,
                    'product_name' => $item->product->name ?? '',
                ])->all();
            } elseif (!empty($customItemsInput) && is_array($customItemsInput)) {
                foreach ($customItemsInput as $pid => $itemData) {
                    $qty = (int)($itemData['quantity'] ?? 0);
                    if ($qty <= 0) continue;
                    // Dòng chưa liên kết mã hàng trong kho (product_id rỗng) không thể xuất kho
                    if ((int)$pid <= 0) continue;

                    $saleItem = $sale->items->where('product_id', $pid)->first();
                    if ($saleItem && $saleItem->is_service) continue; // Skip services

                    $itemsToExport[] = [
                        'product_id' => $pid,
                        'quantity' => $qty,
                        'unit_price' => $saleItem ? (float)$saleItem->price : 0,
                        'calculated_total' => $saleItem ? ((float)$saleItem->price * $qty) : 0,
                        'product_name' => $saleItem ? ($saleItem->product_name ?: ($saleItem->product->name ?? '')) : '',
                    ];
                }
            } else {
                $itemsToExport = $this->exportItemsFromRequest($invoiceRequest, $sale);
            }

            if (empty($itemsToExport)) {
                DB::rollBack();
                return back()->with('error', 'Đợt yêu cầu này không có sản phẩm vật lý nào có thể xuất kho (toàn bộ là hàng dịch vụ hoặc sản phẩm chưa liên kết mã hàng trong kho).');
            }

            // Chỉ yêu cầu xuất hàng khi hàng đã về / trong kho đủ hàng (tồn thực tế mọi kho)
            $notArrived = $this->itemsNotInStock($itemsToExport);
            if (!empty($notArrived)) {
                DB::rollBack();
                return back()->with('error', 'Hàng chưa về, chưa đủ hàng trong kho để xuất: ' . implode('; ', $notArrived) . '.' . ($linkedExport ? '' : ' Chưa tạo phiếu xuất kho.'));
            }

            // Không xuất vượt SL bán: trừ phần đã có phiếu xuất (kể cả phiếu tạo từ tab Kho & Giao nhận)
            if (!$linkedExport) {
                $requestedByProduct = [];
                foreach ($itemsToExport as $expItem) {
                    $requestedByProduct[$expItem['product_id']] = ($requestedByProduct[$expItem['product_id']] ?? 0) + $expItem['quantity'];
                }
                foreach ($requestedByProduct as $pid => $qty) {
                    $remaining = $this->remainingExportableQuantity($sale, (int) $pid);
                    if ($qty > $remaining) {
                        DB::rollBack();
                        $name = $sale->items->firstWhere('product_id', $pid)?->product_name ?? "ID {$pid}";
                        return back()->with('error', "Sản phẩm '{$name}': SL xuất ({$qty}) vượt quá SL còn lại chưa có phiếu xuất ({$remaining}). Kiểm tra các phiếu xuất đã tạo ở tab Kho & Giao nhận.");
                    }
                }
            }

            $exportCreated = $linkedExport
                ? null
                : $this->createLinkedExport($invoiceRequest, $sale, $itemsToExport, (int) $warehouseId, $note, 'pending');

            // Đã xuất HĐ: phiếu đang chờ Kế toán chuyển sang chờ kho duyệt xuất
            $this->releaseLinkedExports($invoiceRequest->fresh());
            $export = $exportCreated ?? $linkedExport?->fresh();

            // Create revision log
            \App\Models\InvoiceRequestRevision::create([
                'invoice_request_id' => $invoiceRequest->id,
                'user_id' => auth()->id(),
                'version' => (int) $invoiceRequest->revisions()->max('version') ?: 1,
                'action' => 'admin_notified_warehouse',
                'note' => $note . ($exportCreated ? " (Đã tạo phiếu xuất kho {$exportCreated->code})" : ($export ? " (Phiếu xuất kho {$export->code})" : '')),
            ]);

            $this->notifyWarehouseUsers(
                $export,
                'Yêu cầu xuất hàng - ' . $sale->code,
                auth()->user()->name . " yêu cầu xuất hàng cho đơn {$sale->code}." . ($export ? " Phiếu xuất: {$export->code}, vui lòng kiểm tra và duyệt xuất." : '') . " {$note}",
                $sale
            );

            DB::commit();
            return back()->with('success', 'Đã gửi yêu cầu xuất hàng tới bộ phận Kho thành công!' . ($export ? " Mã phiếu: {$export->code}" : ''));
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }

    /**
     * Hàng vật lý của yêu cầu xuất HĐ (bỏ dịch vụ và dòng chưa có mã hàng trong kho).
     *
     * @return array<int, array{product_id: int, quantity: int, unit_price: float, calculated_total: float, product_name: string}>
     */
    private function exportItemsFromRequest(InvoiceRequest $invoiceRequest, Sale $sale): array
    {
        $items = [];
        $requestedItems = $invoiceRequest->requested_items ?: [];

        if (!empty($requestedItems) && is_array($requestedItems)) {
            foreach ($requestedItems as $rItem) {
                if (!empty($rItem['is_service'])) {
                    continue;
                }
                $qty = (int) ($rItem['quantity'] ?? 0);
                $productId = ($rItem['product_id'] ?? null) ?: $sale->items->firstWhere('id', $rItem['sale_item_id'] ?? 0)?->product_id;
                if ($qty > 0 && !empty($productId)) {
                    $items[] = [
                        'product_id' => (int) $productId,
                        'quantity' => $qty,
                        'unit_price' => (float) ($rItem['price'] ?? 0),
                        'calculated_total' => (float) ($rItem['price'] ?? 0) * $qty,
                        'product_name' => $rItem['product_name'] ?? '',
                    ];
                }
            }

            return $items;
        }

        foreach ($sale->items as $sItem) {
            if ($sItem->is_service || !$sItem->product_id) {
                continue;
            }
            $rem = $sItem->remaining_exportable_quantity;
            $qty = (int) ($rem > 0 ? $rem : $sItem->quantity);
            if ($qty > 0) {
                $items[] = [
                    'product_id' => (int) $sItem->product_id,
                    'quantity' => $qty,
                    'unit_price' => (float) $sItem->price,
                    'calculated_total' => (float) $sItem->price * $qty,
                    'product_name' => $sItem->product_name ?: ($sItem->product->name ?? ''),
                ];
            }
        }

        return $items;
    }

    /** SL còn lại của sản phẩm chưa nằm trên phiếu xuất nào của đơn (trừ phiếu bị từ chối / hủy). */
    private function remainingExportableQuantity(Sale $sale, int $productId): float
    {
        $ordered = (float) $sale->items->where('product_id', $productId)->sum('quantity');
        $exported = (float) \App\Models\ExportItem::where('product_id', $productId)
            ->whereHas('export', fn ($q) => $q->where('reference_type', 'sale')->where('reference_id', $sale->id)
                ->whereNotIn('status', ['cancelled', 'rejected']))
            ->sum('quantity');

        return max(0, $ordered - $exported);
    }

    /** Bớt SL các dòng về phần còn lại chưa có phiếu xuất, bỏ dòng đã có phiếu đủ. */
    private function capToRemainingExportable(Sale $sale, array $items): array
    {
        $remaining = [];
        $result = [];
        foreach ($items as $item) {
            $pid = (int) $item['product_id'];
            $remaining[$pid] ??= $this->remainingExportableQuantity($sale, $pid);
            $qty = (int) min($item['quantity'], $remaining[$pid]);
            if ($qty <= 0) {
                continue;
            }
            $remaining[$pid] -= $qty;
            $item['quantity'] = $qty;
            $item['calculated_total'] = (float) $item['unit_price'] * $qty;
            $result[] = $item;
        }

        return $result;
    }

    /** Tạo phiếu xuất kho gắn với yêu cầu xuất HĐ (ghi chú theo mẫu để xóa kèm khi hủy yêu cầu). */
    private function createLinkedExport(InvoiceRequest $invoiceRequest, Sale $sale, array $items, int $warehouseId, string $note, string $status): \App\Models\Export
    {
        $export = \App\Models\Export::create([
            'code' => \App\Models\Export::generateCode(),
            'warehouse_id' => $warehouseId,
            'customer_id' => $sale->customer_id,
            'project_id' => $sale->project_id,
            'contact_id' => $sale->contact_id,
            'date' => now()->toDateString(),
            'employee_id' => auth()->id(),
            'total_qty' => array_sum(array_column($items, 'quantity')),
            'reference_type' => 'sale',
            'reference_id' => $sale->id,
            'note' => "Xuất kho theo yêu cầu hóa đơn #{$invoiceRequest->id} của đơn hàng {$sale->code}. {$note}",
            'status' => $status,
        ]);

        foreach ($items as $item) {
            \App\Models\ExportItem::create([
                'export_id' => $export->id,
                'product_id' => $item['product_id'],
                // Kho riêng từng dòng: license nằm ở Kho license dù đầu phiếu là Kho dự án
                'warehouse_id' => $sale->exportWarehouseIdForProduct((int) $item['product_id'], (int) $item['quantity'], $warehouseId),
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'] ?? 0,
                'total' => $item['calculated_total'] ?? 0,
            ]);
        }

        $invoiceRequest->update(['export_id' => $export->id]);

        // Gán sẵn hàng (S/N / không serial) cho phiếu để kho duyệt được ngay, không cần mở trang chi tiết trước
        app(\App\Services\SaleExportSyncService::class)->syncExportSerialsFromSale($sale);
        // Kho phiếu theo kho các dòng (license nằm Kho license, hàng dự án nằm Kho dự án → "Nhiều kho")
        $export->refresh()->syncWarehouseFromItems();

        return $export;
    }

    /** Đã xuất HĐ: phiếu xuất "Chờ KT xuất hóa đơn" của yêu cầu (hoặc của đơn, nếu yêu cầu chưa gắn phiếu) chuyển sang chờ kho duyệt. */
    private function releaseLinkedExports(InvoiceRequest $invoiceRequest): void
    {
        $query = \App\Models\Export::where('status', 'pending_invoice');
        if ($invoiceRequest->export_id) {
            $query->whereKey($invoiceRequest->export_id);
        } else {
            $query->where('reference_type', 'sale')->where('reference_id', $invoiceRequest->sale_id);
        }
        $query->get()->each(fn ($export) => $export->update(['status' => 'pending']));
    }

    private function notifyWarehouseUsers(?\App\Models\Export $export, string $title, string $message, ?Sale $sale = null): void
    {
        $users = \App\Models\User::where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->whereIn('slug', ['warehouse_manager', 'warehouse_staff']))
            ->get();
        foreach ($users as $user) {
            if ((int) $user->id === (int) auth()->id()) {
                continue;
            }
            \App\Models\Notification::create([
                'user_id' => $user->id,
                'type' => 'warehouse_alert',
                'title' => $title,
                'message' => $message,
                'link' => $export ? route('exports.show', $export->id) : route('sales.show', $sale?->id ?? $export?->reference_id),
                'icon' => 'fas fa-truck-loading',
                'color' => 'teal',
            ]);
        }
    }

    /**
     * Sản phẩm chưa đủ hàng trong kho (tồn còn trong kho ở mọi kho) so với số lượng cần xuất.
     *
     * @param  array<int, array{product_id: int|string, quantity: int, product_name?: string}>  $itemsToExport
     * @return array<int, string> mô tả từng sản phẩm thiếu
     */
    private function itemsNotInStock(array $itemsToExport): array
    {
        $needed = [];
        $names = [];
        foreach ($itemsToExport as $item) {
            $pid = (int) $item['product_id'];
            $needed[$pid] = ($needed[$pid] ?? 0) + (int) $item['quantity'];
            $names[$pid] = $names[$pid] ?? ($item['product_name'] ?? '');
        }

        $inventoryService = app(\App\Services\InventoryService::class);
        $missing = [];
        foreach ($needed as $pid => $qty) {
            $available = $inventoryService->calculateStockFromItems($pid);
            if ($available < $qty) {
                $name = $names[$pid] ?: (\App\Models\Product::whereKey($pid)->value('code') ?? "ID {$pid}");
                $missing[] = "{$name} cần {$qty}, trong kho có {$available}";
            }
        }

        return $missing;
    }

    /**
     * Accountant / Admin marks whether the invoice has been officially issued or not (1-click status update)
     */
    public function markInvoiced(Request $request, InvoiceRequest $invoiceRequest)
    {
        if (!auth()->user()->hasAnyRole(['super_admin', 'accountant', 'admin', 'director', 'sales_manager'])) {
            return back()->with('error', 'Chỉ có Kế toán hoặc Quản trị viên mới được thực hiện thao tác này.');
        }

        $isInvoiced = $request->has('is_invoiced') ? $request->boolean('is_invoiced') : true;
        if ($isInvoiced) {
            $request->validate([
                'invoice_number' => 'required|string|max:100',
                'invoice_date' => 'required|date',
            ], [
                'invoice_number.required' => 'Vui lòng nhập Số hóa đơn.',
                'invoice_date.required' => 'Vui lòng chọn Ngày hóa đơn.',
            ]);
        }

        DB::beginTransaction();
        try {
            $invoiceRequest->is_invoiced = $isInvoiced;
            if ($isInvoiced) {
                $invoiceRequest->invoiced_at = $request->filled('invoice_date') ? \Carbon\Carbon::parse($request->invoice_date) : now();
                if ($request->filled('invoice_number')) {
                    $invoiceRequest->invoice_number = trim((string) $request->invoice_number);
                }
                $invoiceRequest->status = 'official_issued';
                $invoiceRequest->finance_id = auth()->id();

                // Update sale invoice date
                $sale = $invoiceRequest->sale;
                $invDate = $request->filled('invoice_date') ? $request->invoice_date : now()->toDateString();
                $saleUpdates = ['invoice_date' => $invDate];
                // Đơn có lộ trình thanh toán: hạn được tính theo từng đợt, không lấy công nợ KH
                if (!$sale->paymentSchedules()->exists()) {
                    $debtDays = (int)($sale->customer->debt_days ?? 30);
                    $saleUpdates['payment_due_date'] = \Carbon\Carbon::parse($invDate)->addDays($debtDays)->toDateString();
                }
                $sale->update($saleUpdates);
                $invoiceRequest->save();
                $this->releaseLinkedExports($invoiceRequest);
            } else {
                $invoiceRequest->status = $invoiceRequest->needs_draft ? 'draft_issued' : 'pending';
            }
            $invoiceRequest->save();

            \App\Models\InvoiceRequestRevision::create([
                'invoice_request_id' => $invoiceRequest->id,
                'user_id' => auth()->id(),
                'version' => ((int) $invoiceRequest->revisions()->max('version') ?: 1) + 1,
                'action' => $isInvoiced ? 'accountant_marked_invoiced' : 'accountant_marked_uninvoiced',
                'note' => $isInvoiced ? 'Ghi nhận trạng thái: ĐÃ XUẤT HÓA ĐƠN' : 'Chuyển trạng thái về: CHƯA XUẤT HĐ',
            ]);

            // Notify Sales & Admin
            if ($invoiceRequest->requester_id) {
                \App\Models\Notification::create([
                    'user_id' => $invoiceRequest->requester_id,
                    'type' => 'invoice_status_update',
                    'title' => $isInvoiced ? 'Đã ghi nhận xuất hóa đơn' : 'Cập nhật trạng thái HĐ',
                    'message' => $isInvoiced 
                        ? "Đã ghi nhận xuất hóa đơn cho đợt #{$invoiceRequest->id} của đơn hàng {$invoiceRequest->sale->code}."
                        : "Cập nhật đơn {$invoiceRequest->sale->code} chưa xuất hóa đơn.",
                    'link' => route('sales.show', $invoiceRequest->sale_id),
                    'icon' => $isInvoiced ? 'fas fa-check-circle' : 'fas fa-clock',
                    'color' => $isInvoiced ? 'green' : 'amber',
                ]);
            }

            DB::commit();
            return back()->with('success', $isInvoiced ? 'Đã ghi nhận ĐÃ XUẤT HÓA ĐƠN thành công!' : 'Đã chuyển trạng thái về Chưa xuất HĐ.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Có lỗi xảy ra: ' . $e->getMessage());
        }
    }
}
