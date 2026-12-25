<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Notification;
use App\Models\PaymentExceptionRequest;
use App\Models\PnlReopenRequest;
use App\Models\Sale;
use App\Models\SaleCancelRequest;
use App\Models\User;
use App\Services\SaleCancellationPurchaseGuard;
use App\Services\SaleExportSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sales gửi yêu cầu BOD duyệt hủy đơn hàng bán (kèm lý do).
 * BOD duyệt -> đơn chuyển "Đã hủy" (cancelled), lưu vết lý do hủy & thông báo Sales.
 * BOD từ chối -> đơn giữ nguyên trạng thái trước khi gửi hủy, thông báo Sales kèm lý do từ chối.
 */
class SaleCancelRequestController extends Controller
{
    public function __construct(
        protected SaleExportSyncService $saleExportSyncService,
        protected SaleCancellationPurchaseGuard $purchaseGuard
    ) {}

    public function store(Request $request, Sale $sale)
    {
        // BOD hủy ngay: vẫn bắt nhập lý do, xử lý như một yêu cầu hủy đã duyệt
        if ($request->boolean('direct')) {
            return $this->cancelDirectly($request, $sale);
        }

        $user = auth()->user();
        $isSalesOfOrder = in_array($user->id, $sale->salesRecipientIds(), true);
        if (!$isSalesOfOrder && !$user->hasAnyRole(['sales_manager', 'admin', 'super_admin'])) {
            return back()->with('error', 'Chỉ Sales phụ trách đơn hàng được gửi yêu cầu hủy đơn.');
        }

        if (in_array($sale->status, ['cancelled', 'completed'], true)) {
            return back()->with('error', 'Không thể gửi yêu cầu hủy cho đơn hàng đã hủy hoặc đã hoàn thành.');
        }

        $hasLegalApprovedOrAfter = $sale->pl_status === 'approved'
            || ($sale->pl_status === 'pending' && (int) $sale->current_approval_level >= 1)
            || $sale->status !== 'pending';

        if (!$hasLegalApprovedOrAfter) {
            return back()->with('error', 'Đơn hàng chưa được Legal duyệt P&L; vui lòng dùng chức năng Xóa đơn nếu cần hủy nháp.');
        }

        if ($sale->cancelRequests()->where('status', SaleCancelRequest::STATUS_PENDING)->exists()) {
            return back()->with('error', 'Đơn hàng đang có yêu cầu hủy chờ BOD duyệt.');
        }

        $cancelRequest = $sale->cancelRequests()->create([
            'requested_by' => $user->id,
            'reason' => $this->validatedReason($request),
            'status' => SaleCancelRequest::STATUS_PENDING,
        ]);

        $this->recordActivityLog(
            $user,
            'sale_cancel_requested',
            "{$user->name} gửi yêu cầu hủy đơn hàng {$sale->code}. Lý do: \"{$cancelRequest->reason}\"",
            $sale
        );

        // Báo PO Team, tự Hold các PO chỉ chứa hàng của đơn này
        $this->purchaseGuard->onCancelRequested($cancelRequest);

        $reviewers = User::whereHas('roles', fn ($q) => $q->whereIn('slug', SaleCancelRequest::REVIEWER_ROLES))
            ->where('id', '!=', $user->id)
            ->get();

        foreach ($reviewers as $reviewer) {
            Notification::create([
                'user_id' => $reviewer->id,
                'type' => 'sale_cancel_request',
                'title' => 'Yêu cầu hủy đơn hàng bán',
                'message' => "{$user->name} yêu cầu hủy đơn hàng {$sale->code}. Lý do: \"{$cancelRequest->reason}\"",
                'link' => route('sales.show', $sale->id),
                'icon' => 'fas fa-ban',
                'color' => 'red',
            ]);
        }

        return back()->with('success', 'Đã gửi yêu cầu hủy đơn hàng tới BOD duyệt.');
    }

    public function approve(Request $request, SaleCancelRequest $cancelRequest)
    {
        $user = auth()->user();
        if (!$user->hasAnyRole(SaleCancelRequest::REVIEWER_ROLES)) {
            return back()->with('error', 'Chỉ BOD mới có quyền duyệt hủy đơn hàng.');
        }

        if ($cancelRequest->status !== SaleCancelRequest::STATUS_PENDING) {
            return back()->with('error', 'Yêu cầu hủy đơn này đã được xử lý.');
        }

        $sale = $cancelRequest->sale;
        $note = trim((string) $request->input('review_note', ''));

        $this->cancelSale($cancelRequest, $note);

        return back()->with('success', "Đã duyệt hủy đơn hàng {$sale->code}.");
    }

    public function reject(Request $request, SaleCancelRequest $cancelRequest)
    {
        $user = auth()->user();
        if (!$user->hasAnyRole(SaleCancelRequest::REVIEWER_ROLES)) {
            return back()->with('error', 'Chỉ BOD mới có quyền từ chối yêu cầu hủy đơn hàng.');
        }

        if ($cancelRequest->status !== SaleCancelRequest::STATUS_PENDING) {
            return back()->with('error', 'Yêu cầu hủy đơn này đã được xử lý.');
        }

        $validated = $request->validate([
            'review_note' => 'required|string|min:3|max:1000',
        ], [
            'review_note.required' => 'Vui lòng nhập lý do từ chối hủy đơn.',
            'review_note.min' => 'Lý do từ chối cần ít nhất 3 ký tự.',
        ]);

        $sale = $cancelRequest->sale;
        $cancelRequest->update([
            'status' => SaleCancelRequest::STATUS_REJECTED,
            'reviewed_by' => $user->id,
            'review_note' => trim($validated['review_note']),
            'reviewed_at' => now(),
        ]);

        // Gỡ Hold các PO do hệ thống tự Hold khi Sales gửi yêu cầu hủy
        $this->purchaseGuard->onCancelRejected($cancelRequest);

        $this->recordActivityLog(
            $user,
            'sale_cancel_rejected',
            "{$user->name} đã từ chối yêu cầu hủy đơn hàng {$sale->code}. Lý do: \"{$cancelRequest->review_note}\"",
            $sale
        );

        $this->notifySales(
            $cancelRequest,
            $sale,
            'BOD từ chối hủy đơn hàng',
            "{$user->name} đã từ chối yêu cầu hủy đơn hàng {$sale->code}. Lý do: \"{$cancelRequest->review_note}\"",
            'fas fa-times-circle',
            'orange'
        );

        return back()->with('success', "Đã từ chối yêu cầu hủy đơn hàng {$sale->code}.");
    }

    private function validatedReason(Request $request): string
    {
        return trim($request->validate([
            'reason' => 'required|string|min:3|max:1000',
        ], [
            'reason.required' => 'Vui lòng nhập lý do hủy đơn hàng.',
            'reason.min' => 'Lý do hủy cần ít nhất 3 ký tự.',
        ])['reason']);
    }

    /**
     * BOD hủy đơn ngay, không qua bước gửi yêu cầu. Vẫn lưu một yêu cầu hủy đã duyệt để giữ lý do và lịch sử.
     */
    private function cancelDirectly(Request $request, Sale $sale)
    {
        $user = auth()->user();
        $reason = $this->validatedReason($request);

        $error = DB::transaction(function () use ($sale, $user, $reason) {
            // Khóa dòng đơn để hai người bấm cùng lúc không hủy hai lần
            $locked = Sale::lockForUpdate()->findOrFail($sale->id);
            if ($blocked = $locked->directCancelBlockedReason($user)) {
                return $blocked;
            }

            $cancelRequest = $locked->cancelRequests()->create([
                'requested_by' => $user->id,
                'reason' => $reason,
                'status' => SaleCancelRequest::STATUS_PENDING,
            ]);
            $this->cancelSale($cancelRequest, '', true);

            return null;
        });

        return $error ? back()->with('error', $error) : back()->with('success', "Đã hủy đơn hàng {$sale->code}.");
    }

    /**
     * Chuyển đơn sang Đã hủy theo yêu cầu đã được BOD duyệt: hủy phiếu xuất, xử lý PO, ghi nhật ký, báo Sales.
     */
    private function cancelSale(SaleCancelRequest $cancelRequest, string $note, bool $direct = false): void
    {
        $user = auth()->user();
        $sale = $cancelRequest->sale;

        DB::transaction(function () use ($cancelRequest, $sale, $user, $note, $direct) {
            $cancelRequest->update([
                'status' => SaleCancelRequest::STATUS_APPROVED,
                'reviewed_by' => $user->id,
                'review_note' => $note ?: null,
                'reviewed_at' => now(),
            ]);

            $sale->status = 'cancelled';
            $reasonLine = "[Hủy đơn (BOD duyệt - {$user->name})]: {$cancelRequest->reason}" . ($note ? " | Ghi chú BOD: {$note}" : '');
            $sale->note = trim(($sale->note ? $sale->note . "\n" : '') . $reasonLine);
            $sale->save();

            // Đơn đã hủy thì đóng luôn các yêu cầu khác đang chờ BOD (mở lại P&L, ngoại lệ thanh toán)
            $closedNote = 'Tự đóng vì đơn hàng đã hủy.';
            $sale->pnlReopenRequests()->where('status', PnlReopenRequest::STATUS_PENDING)
                ->update(['status' => PnlReopenRequest::STATUS_REJECTED, 'reviewed_by' => $user->id, 'review_note' => $closedNote, 'reviewed_at' => now()]);
            $sale->paymentExceptionRequests()->where('status', PaymentExceptionRequest::STATUS_PENDING)
                ->update(['status' => PaymentExceptionRequest::STATUS_REJECTED, 'decided_by' => $user->id, 'decision_note' => $closedNote, 'decided_at' => now()]);

            $this->saleExportSyncService->cancelExportFromSale($sale);

            // Chuyển sản phẩm sang mục "Sản phẩm đã hủy" ở Gom đơn & báo PO Team xử lý PO
            $direct ? $this->purchaseGuard->onCancelledDirectly($cancelRequest) : $this->purchaseGuard->onCancelApproved($cancelRequest);

            $this->recordActivityLog(
                $user,
                'sale_cancel_approved',
                "{$user->name} đã " . ($direct ? 'hủy' : 'duyệt hủy') . " đơn hàng {$sale->code}. Lý do: \"{$cancelRequest->reason}\"",
                $sale
            );

            $this->notifySales(
                $cancelRequest,
                $sale,
                $direct ? 'BOD đã hủy đơn hàng' : 'BOD đã duyệt hủy đơn hàng',
                ($direct
                    ? "{$user->name} đã hủy đơn hàng {$sale->code}. Lý do: \"{$cancelRequest->reason}\"."
                    : "{$user->name} đã duyệt yêu cầu hủy đơn hàng {$sale->code}. Đơn đã chuyển trạng thái Đã hủy.") . ($note ? " Ghi chú: \"{$note}\"" : ''),
                'fas fa-ban',
                'red'
            );
        });
    }

    private function recordActivityLog(User $user, string $action, string $description, Sale $sale): void
    {
        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'action' => $action,
            'description' => $description,
            'subject_type' => Sale::class,
            'subject_id' => $sale->id,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }

    private function notifySales(SaleCancelRequest $cancelRequest, Sale $sale, string $title, string $message, string $icon, string $color): void
    {
        $recipientIds = collect([$cancelRequest->requested_by])
            ->merge($sale->salesRecipientIds())
            ->filter()
            ->unique()
            ->reject(fn ($id) => (int) $id === (int) auth()->id());

        foreach ($recipientIds as $userId) {
            Notification::create([
                'user_id' => $userId,
                'type' => 'sale_cancel_result',
                'title' => $title,
                'message' => $message,
                'link' => route('sales.show', $sale->id),
                'icon' => $icon,
                'color' => $color,
            ]);
        }
    }
}
