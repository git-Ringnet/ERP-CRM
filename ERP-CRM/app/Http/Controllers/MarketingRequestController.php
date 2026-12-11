<?php

namespace App\Http\Controllers;

use App\Models\MarketingEvent;
use App\Models\MarketingTicket;
use App\Models\MarketingRequest;
use App\Models\MarketingRequestComment;
use App\Models\MarketingItem;
use App\Models\MarketingItemTransaction;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\MarketingSupplierFund;
use App\Models\MarketingSupplierTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class MarketingRequestController extends Controller
{
    /**
     * Tạo Ticket mới và các Yêu cầu con
     */
    public function storeTicket(Request $request, MarketingEvent $marketingEvent)
    {
        $validated = $request->validate([
            'type' => 'required|in:internal_collaboration,business_trip,payment,others',
        ]);

        $ticketType = $validated['type'];

        // Xử lý chuẩn hóa tiền tệ trước khi validate
        $this->normalizeMoneyFields($request, ['amount']);

        if ($ticketType === 'internal_collaboration') {
            $reqsData = $request->input('requests', []);
            if (empty($reqsData)) {
                return back()->withInput()->with('error', 'Ticket phối hợp nội bộ phải chứa ít nhất 1 yêu cầu.');
            }
        } elseif ($ticketType === 'business_trip') {
            $request->validate([
                'departure_date'      => 'required|date',
                'departure_date_note' => 'nullable|string',
                'personnel_count'     => 'required|integer|min:1',
                'amount'              => 'required|numeric|min:0',
                'trip_files'          => 'nullable|array',
                'trip_files.*'        => 'file',
            ]);
        } elseif ($ticketType === 'payment') {
            // Danh sách khoản chi (nhiều nhà cung cấp): bỏ dòng trống, tổng tiền tự tính từ các dòng
            $paymentLines = [];
            foreach ((array) $request->input('payment_lines', []) as $line) {
                $line = is_array($line) ? $line : [];
                $lineCurrency = ($line['currency'] ?? 'VND') === 'USD' ? 'USD' : 'VND';
                $lineAmount = round(\App\Helpers\NumberHelper::parseMoney($line['amount'] ?? 0), $lineCurrency === 'USD' ? 2 : 0);
                $payee = trim((string) ($line['payee'] ?? ''));
                $content = trim((string) ($line['content'] ?? ''));
                if ($payee === '' && $content === '' && $lineAmount <= 0) {
                    continue;
                }
                $method = array_key_exists($line['method'] ?? '', MarketingRequest::PAYMENT_METHODS) ? $line['method'] : 'transfer';
                $paymentLines[] = [
                    'content'       => $content,
                    'payee'         => $payee,
                    'amount'        => $lineAmount,
                    'currency'      => $lineCurrency,
                    'category'      => array_key_exists($line['category'] ?? '', MarketingRequest::PAYMENT_CATEGORIES) ? $line['category'] : null,
                    'category_other' => ($line['category'] ?? '') === 'other' ? trim((string) ($line['category_other'] ?? '')) : '',
                    'method'        => $method,
                    'bank_info'     => $method === 'transfer' ? trim((string) ($line['bank_info'] ?? '')) : '',
                    'transfer_note' => $method === 'transfer' ? trim((string) ($line['transfer_note'] ?? '')) : '',
                ];
            }

            if (empty($paymentLines)) {
                return back()->withInput()->with('error', 'Vui lòng nhập ít nhất 1 khoản chi (người nhận / nhà cung cấp và số tiền).');
            }

            // Tổng VND và USD tách riêng. Phần USD chỉ quy ra VND khi Kế toán nhập tỷ giá lúc xác nhận đã chi,
            // nên "amount" lúc tạo ticket chỉ gồm phần VND.
            $linesByCurrency = collect($paymentLines)->groupBy('currency');
            $totalVnd = (float) ($linesByCurrency->get('VND')?->sum('amount') ?? 0);
            $totalUsd = round((float) ($linesByCurrency->get('USD')?->sum('amount') ?? 0), 2);
            $currency = $totalUsd > 0 ? ($totalVnd > 0 ? 'MIXED' : 'USD') : 'VND';
            if (!empty($paymentLines)) {
                $request->merge([
                    'amount' => (string) $totalVnd,
                    'payment_content' => trim((string) $request->input('payment_content')) ?: collect($paymentLines)
                        ->map(fn ($l) => trim(($l['payee'] ?: 'Khoản chi') . ($l['content'] ? ': ' . $l['content'] : '')))
                        ->implode('; '),
                ]);
            }

            $request->validate([
                'payment_request_type'   => 'required|in:' . implode(',', array_keys(MarketingRequest::PAYMENT_REQUEST_TYPES)),
                'payment_due_date'       => 'required|date',
                'payment_lines'          => 'required|array|min:1',
                'payment_content'        => 'required|string',
                'amount'                 => 'required|numeric|min:0',
                'amount_in_words'        => 'nullable|string',
                'reference_request_code' => 'nullable|string',
                'funding_source'         => 'nullable|string',
                'payment_files'          => 'nullable|array',
                'payment_files.*'        => 'file',
                'marketing_supplier_fund_id' => 'nullable|exists:marketing_supplier_funds,id',
                'funding_allocations'    => 'nullable',
            ], [
                'payment_request_type.required' => 'Vui lòng chọn loại yêu cầu (Đề xuất thanh toán / Tạm ứng / Hoàn ứng).',
                'payment_due_date.required'     => 'Vui lòng chọn hạn thanh toán.',
                'payment_lines.required'        => 'Vui lòng nhập ít nhất 1 khoản chi (người nhận / nhà cung cấp và số tiền).',
            ]);

            foreach ($paymentLines as $i => $line) {
                $no = $i + 1;
                if ($line['payee'] === '' || $line['amount'] <= 0 || !$line['category']) {
                    return back()->withInput()->with('error', "Khoản chi {$no}: vui lòng nhập đủ người nhận / nhà cung cấp, số tiền và hạng mục chi phí.");
                }
                if ($line['category'] === 'other' && $line['category_other'] === '') {
                    return back()->withInput()->with('error', "Khoản chi {$no}: hạng mục \"Khác\" cần ghi rõ là chi phí gì.");
                }
                if ($line['method'] === 'transfer' && $line['bank_info'] === '') {
                    return back()->withInput()->with('error', "Khoản chi {$no} ({$line['payee']}): chuyển khoản cần nhập thông tin ngân hàng.");
                }
            }
        } elseif ($ticketType === 'others') {
            $request->validate([
                'assigned_to' => 'required|exists:users,id',
                'description' => 'required|string',
                'other_files' => 'nullable|array',
                'other_files.*' => 'file',
            ]);
        }

        DB::beginTransaction();
        try {
            $ticket = MarketingTicket::create([
                'marketing_event_id' => $marketingEvent->id,
                'type' => $ticketType,
                'status' => 'pending',
                'created_by' => Auth::id(),
            ]);

            if ($ticketType === 'internal_collaboration') {
                $reqsData = $request->input('requests', []);
                foreach ($reqsData as $index => $req) {
                    $supportTeam = $req['support_team'] ?? 'technical';
                    if ($supportTeam === 'other' && !empty($req['support_team_other'])) {
                        $supportTeam = $req['support_team_other'];
                    }
                    $supportContent = $req['support_content'] ?? 'others';

                    // Lọc file upload tương ứng với request này
                    $uploadedFiles = [];
                    $fileKey = "request_files_{$index}";
                    if ($request->hasFile($fileKey)) {
                        foreach ($request->file($fileKey) as $file) {
                            $path = $file->store('marketing_requests', 'public');
                            $uploadedFiles[] = [
                                'name' => $file->getClientOriginalName(),
                                'path' => $path,
                                'url'  => asset('storage/' . $path)
                            ];
                        }
                    }

                    $createdRequest = MarketingRequest::create([
                        'marketing_ticket_id' => $ticket->id,
                        'marketing_event_id'  => $marketingEvent->id,
                        'support_team'        => $supportTeam,
                        'pic_type'            => $req['pic_type'] ?? 'all',
                        'support_content'     => $supportContent,
                        'support_content_other' => $req['support_content_other'] ?? null,
                        'description'         => $req['description'] ?? '',
                        'deadline'            => $req['deadline'] ?? null,
                        'status'              => 'received', // Mới tiếp nhận, chờ gán PIC
                        'attachment_path'     => $uploadedFiles,
                    ]);

                    // Gửi thông báo cho team được yêu cầu phối hợp (MKT-EVENT-006)
                    // Nếu yêu cầu chỉ định Lead/Assistant phân công → chỉ báo cho trưởng nhóm (người có thể thao tác),
                    // tránh thành viên nhận thông báo nhưng không thấy yêu cầu để xử lý.
                    $teamKey = strtolower($supportTeam);
                    $picType = $req['pic_type'] ?? 'all';

                    // Team Kỹ thuật: tạo Ticket kỹ thuật thật, Kỹ thuật xử lý & nhận thông báo theo luồng ticket kỹ thuật
                    if ($teamKey === 'technical') {
                        app(\App\Services\MarketingTechnicalTicketService::class)->createForRequest($createdRequest, Auth::user());
                        continue;
                    }

                    $recipients = isset(MarketingRequest::TEAM_ROLES[$teamKey])
                        ? MarketingRequest::notificationRecipients($teamKey, $picType, Auth::id())
                        : collect();
                    if ($recipients->isNotEmpty()) {
                        $teamLabel = match (strtolower($supportTeam)) {
                            'technical' => 'Kỹ thuật',
                            'sales' => 'Sales',
                            'accounting' => 'Kế toán',
                            'po', 'purchasing' => 'Mua hàng',
                            'warehouse' => 'Kho',
                            'marketing' => 'Marketing',
                            default => $supportTeam,
                        };
                        foreach ($recipients as $recipient) {
                            \App\Models\Notification::create([
                                'user_id' => $recipient->id,
                                'type'    => 'marketing_collaboration',
                                'title'   => "Sự kiện {$marketingEvent->title} cần {$teamLabel} phối hợp: {$createdRequest->support_content_label}",
                                'message' => "Sự kiện \"{$marketingEvent->title}\" cần team {$teamLabel} phối hợp: " . ($req['description'] ?: $supportContent)
                                    . (in_array($picType, ['lead', 'assistant'], true) ? ' — vui lòng phân công nhân sự.' : ' — thành viên có thể tự nhận việc.'),
                                'link'    => route('marketing-events.show', $marketingEvent->id) . '?tab=requests&request=' . $createdRequest->id,
                                'icon'    => 'fas fa-handshake',
                                'color'   => 'purple',
                            ]);
                        }
                    }
                }

                $ticket->update(['status' => 'in_progress']);

            } elseif ($ticketType === 'business_trip') {
                $uploadedFiles = [];
                if ($request->hasFile('trip_files')) {
                    foreach ($request->file('trip_files') as $file) {
                        $path = $file->store('marketing_requests', 'public');
                        $uploadedFiles[] = [
                            'name' => $file->getClientOriginalName(),
                            'path' => $path,
                            'url'  => asset('storage/' . $path)
                        ];
                    }
                }

                MarketingRequest::create([
                    'marketing_ticket_id' => $ticket->id,
                    'marketing_event_id'  => $marketingEvent->id,
                    'support_team'        => 'bod',
                    'description'         => 'Yêu cầu đi công tác tỉnh ngoài',
                    'departure_date'      => $request->departure_date,
                    'departure_date_note' => $request->departure_date_note,
                    'personnel_count'     => $request->personnel_count,
                    'amount'              => $request->amount,
                    'status'              => 'pending_approval',
                    'attachment_path'     => $uploadedFiles,
                ]);

            } elseif ($ticketType === 'payment') {
                $uploadedFiles = [];
                if ($request->hasFile('payment_files')) {
                    foreach ($request->file('payment_files') as $file) {
                        $path = $file->store('marketing_requests', 'public');
                        $uploadedFiles[] = [
                            'name' => $file->getClientOriginalName(),
                            'path' => $path,
                            'url'  => asset('storage/' . $path)
                        ];
                    }
                }

                // Process multi-fund allocations
                $rawAllocations = $request->input('funding_allocations', []);
                if (is_string($rawAllocations)) {
                    $rawAllocations = json_decode($rawAllocations, true) ?: [];
                }
                $cleanedAllocations = [];
                $firstFundId = $request->input('marketing_supplier_fund_id');
                $allocationNames = [];
                $hasAnyDebtChecked = $request->has('supplier_debt_checked');

                foreach ($rawAllocations as $alloc) {
                    if (empty($alloc)) continue;
                    $allocAmount = \App\Helpers\NumberHelper::parseMoney(($alloc['amount'] ?? 0));
                    $allocUsd = $totalUsd > 0 ? round(\App\Helpers\NumberHelper::parseMoney($alloc['amount_usd'] ?? 0), 2) : 0.0;
                    $fundId = !empty($alloc['fund_id']) ? (int)$alloc['fund_id'] : null;
                    $name = trim($alloc['name'] ?? '');
                    if ($fundId && !$name) {
                        $foundFund = MarketingSupplierFund::find($fundId);
                        if ($foundFund) {
                            $name = $foundFund->owner_name . ' - ' . $foundFund->name;
                        }
                    }
                    if ($name || $allocAmount > 0 || $allocUsd > 0 || $fundId) {
                        if (!$firstFundId && $fundId) {
                            $firstFundId = $fundId;
                        }
                        $debtChecked = !empty($alloc['debt_checked']) || !empty($alloc['supplier_debt_checked']);
                        // Quỹ Công đoàn không phải tiền hãng nên không phát sinh công nợ hãng
                        if ($debtChecked && $fundId && MarketingSupplierFund::whereKey($fundId)->where('fund_type', MarketingSupplierFund::TYPE_UNION)->exists()) {
                            $debtChecked = false;
                        }
                        if ($debtChecked) {
                            $hasAnyDebtChecked = true;
                        }
                        $cleanedAllocations[] = [
                            'fund_id'                => $fundId,
                            'source_type'            => $alloc['source_type'] ?? 'fund',
                            'name'                   => $name,
                            'amount'                 => $allocAmount,
                            'amount_usd'             => $allocUsd,
                            'supplier_debt_checked'  => $debtChecked,
                        ];
                        if ($name) {
                            $allocationNames[] = $name . ($allocAmount > 0 || $allocUsd > 0
                                ? ' (' . MarketingRequest::formatTotals(['VND' => $allocAmount, 'USD' => $allocUsd]) . ')' : '');
                        }
                    }
                }

                // Tổng phân bổ nguồn chi phải khớp số tiền thanh toán (tránh trừ quỹ sai số tiền)
                $paymentAmount = (float) $request->amount;
                if (count($cleanedAllocations) === 1) {
                    // 1 nguồn: số tiền chi của nguồn = số tiền thanh toán
                    $cleanedAllocations[0]['amount'] = $paymentAmount;
                    $cleanedAllocations[0]['amount_usd'] = $totalUsd;
                    $allocationNames = array_filter([
                        $cleanedAllocations[0]['name'] ? $cleanedAllocations[0]['name'] . ' (' . MarketingRequest::formatTotals(['VND' => $paymentAmount, 'USD' => $totalUsd]) . ')' : null,
                    ]);
                } elseif (count($cleanedAllocations) > 1) {
                    $allocTotal = array_sum(array_column($cleanedAllocations, 'amount'));
                    $allocTotalUsd = array_sum(array_column($cleanedAllocations, 'amount_usd'));
                    if (abs($allocTotal - $paymentAmount) >= 1 || abs($allocTotalUsd - $totalUsd) >= 0.01) {
                        DB::rollBack();
                        return back()->withInput()->with('error',
                            'Tổng phân bổ nguồn chi (' . MarketingRequest::formatTotals(['VND' => $allocTotal, 'USD' => $allocTotalUsd])
                            . ') phải bằng số tiền thanh toán (' . MarketingRequest::formatTotals(['VND' => $paymentAmount, 'USD' => $totalUsd]) . ').');
                    }
                }
                $paymentWithoutFund = collect($cleanedAllocations)->whereNotNull('fund_id')->isEmpty();

                $fundingSourceText = $request->input('funding_source');
                if (empty($fundingSourceText) && !empty($allocationNames)) {
                    $fundingSourceText = implode(', ', $allocationNames);
                }

                MarketingRequest::create([
                    'marketing_ticket_id'        => $ticket->id,
                    'marketing_event_id'         => $marketingEvent->id,
                    'support_team'               => 'accounting',
                    'support_content'            => 'others',
                    'support_content_other'      => MarketingRequest::PAYMENT_REQUEST_TYPES[$request->payment_request_type] ?? 'Thanh toán / Tạm ứng',
                    'description'                => $request->payment_content,
                    'amount'                     => $request->amount,
                    'amount_in_words'            => $request->amount_in_words,
                    'payment_request_type'       => $request->payment_request_type,
                    'payment_due_date'           => $request->payment_due_date,
                    'payment_currency'           => $currency,
                    'payment_exchange_rate'      => null,
                    'payment_lines'              => $paymentLines ?: null,
                    'reference_request_code'     => $request->reference_request_code,
                    'funding_source'             => $fundingSourceText,
                    'supplier_debt_checked'      => $hasAnyDebtChecked,
                    'marketing_supplier_fund_id' => $firstFundId,
                    'funding_allocations'        => !empty($cleanedAllocations) ? $cleanedAllocations : null,
                    'status'                     => 'pending_approval',
                    'attachment_path'            => $uploadedFiles,
                ]);

            } elseif ($ticketType === 'others') {
                $uploadedFiles = [];
                if ($request->hasFile('other_files')) {
                    foreach ($request->file('other_files') as $file) {
                        $path = $file->store('marketing_requests', 'public');
                        $uploadedFiles[] = [
                            'name' => $file->getClientOriginalName(),
                            'path' => $path,
                            'url'  => asset('storage/' . $path)
                        ];
                    }
                }

                MarketingRequest::create([
                    'marketing_ticket_id' => $ticket->id,
                    'marketing_event_id'  => $marketingEvent->id,
                    'support_team'        => 'others',
                    'assigned_to'         => $request->assigned_to,
                    'description'         => $request->description,
                    'status'              => 'in_progress', // Không cần duyệt, chuyển sang làm ngay
                    'attachment_path'     => $uploadedFiles,
                ]);

                $ticket->update(['status' => 'in_progress']);
            }

            DB::commit();
            $successMsg = 'Đã tạo Ticket yêu cầu thành công.';
            if (!empty($paymentWithoutFund)) {
                $successMsg .= ' Lưu ý: nguồn chi chưa chọn Quỹ hãng đã khai báo nên khi thanh toán sẽ không trừ vào Quỹ hãng.';
            }
            return back()->with('success', $successMsg);

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            return back()->withInput()->withErrors($e->validator)->with('error', 'Dữ liệu không hợp lệ: ' . $e->getMessage());
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Lỗi khi tạo Ticket: ' . $e->getMessage());
        }
    }

    /**
     * Gán người phụ trách (PIC) - Tech Lead / Sales Manager thực hiện
     */
    public function assignPic(Request $request, MarketingRequest $marketingRequest)
    {
        $request->validate([
            'assigned_to' => 'required|exists:users,id',
        ]);

        $user = Auth::user();
        $reqTeam = strtolower($marketingRequest->support_team);

        $canAssign = $user->hasAnyRole(['super_admin', 'director', 'marketing'])
            || MarketingRequest::userCoordinatesRequest($user, $reqTeam, $marketingRequest->pic_type);

        if (!$canAssign) {
            return back()->with('error', 'Bạn không có quyền gán nhân sự cho yêu cầu này.');
        }

        $assignee = User::find($request->assigned_to);

        // Payment / Công tác giữ nguyên trạng thái duyệt; các loại khác chuyển sang đang thực hiện
        $keepStatus = $marketingRequest->followsApprovalFlow();
        $marketingRequest->update(['assigned_to' => $assignee->id] + ($keepStatus ? [] : ['status' => 'in_progress']));

        // Tạo log comment tự động
        MarketingRequestComment::create([
            'marketing_request_id' => $marketingRequest->id,
            'user_id' => $user->id,
            'comment' => "Đã phân công xử lý cho: " . $assignee->name,
        ]);

        // Cập nhật trạng thái ticket
        if (!$keepStatus) {
            $marketingRequest->ticket->update(['status' => 'in_progress']);
        }

        // Thông báo cho nhân sự được giao
        if ($assignee->id !== $user->id && $marketingRequest->marketing_event_id) {
            $event = $marketingRequest->event ?? \App\Models\MarketingEvent::find($marketingRequest->marketing_event_id);
            \App\Models\Notification::create([
                'user_id' => $assignee->id,
                'type'    => 'marketing_collaboration',
                'title'   => 'Bạn được giao xử lý yêu cầu sự kiện ' . ($event->title ?? ''),
                'message' => $user->name . ' đã giao cho bạn: ' . ($marketingRequest->description ?: $marketingRequest->support_content),
                'link'    => route('marketing-events.show', $marketingRequest->marketing_event_id) . '?tab=requests&request=' . $marketingRequest->id,
                'icon'    => 'fas fa-user-check',
                'color'   => 'blue',
            ]);
        }

        return back()->with('success', 'Đã phân công nhân sự thành công.');
    }

    /**
     * Gửi thông báo về một yêu cầu phối hợp (mở thẳng yêu cầu trong trang sự kiện).
     */
    private function notifyRequestUser($userId, MarketingRequest $req, string $title, string $icon): void
    {
        if (!$userId || (int) $userId === (int) Auth::id() || !$req->marketing_event_id) {
            return;
        }

        \App\Models\Notification::create([
            'user_id' => $userId,
            'type'    => 'marketing_collaboration',
            'title'   => $title . ': ' . $req->support_content_label,
            'message' => 'Sự kiện "' . ($req->event->title ?? '') . '" · ' . $req->code,
            'link'    => route('marketing-events.show', $req->marketing_event_id) . '?tab=requests&request=' . $req->id,
            'icon'    => $icon,
            'color'   => 'purple',
        ]);
    }

    /**
     * Thành viên team tự nhận (pickup) yêu cầu phối hợp từ Marketing
     */
    public function pickup(MarketingRequest $marketingRequest)
    {
        $user = Auth::user();

        $picked = DB::transaction(function () use ($marketingRequest, $user) {
            // Khóa dòng để tránh 2 người nhận cùng lúc
            $req = MarketingRequest::whereKey($marketingRequest->id)->lockForUpdate()->first();
            if (!$req || !$req->canBePickedUpBy($user)) {
                return null;
            }

            $req->update([
                'assigned_to' => $user->id,
                'status'      => 'in_progress',
            ]);

            MarketingRequestComment::create([
                'marketing_request_id' => $req->id,
                'user_id'              => $user->id,
                'comment'              => "[Nhận việc] {$user->name} đã tự nhận và bắt đầu thực hiện yêu cầu.",
            ]);

            $req->ticket?->update(['status' => 'in_progress']);

            return $req;
        });

        if (!$picked) {
            $marketingRequest->refresh();
            $msg = $marketingRequest->assigned_to
                ? 'Yêu cầu này đã có người nhận: ' . ($marketingRequest->assignee->name ?? '') . '.'
                : 'Bạn không thể tự nhận yêu cầu này (yêu cầu cần trưởng nhóm phân công hoặc không thuộc team của bạn).';
            return back()->with('error', $msg);
        }

        // Báo cho người tạo ticket bên Marketing
        $creatorId = $picked->ticket->created_by ?? null;
        if ($creatorId && (int) $creatorId !== (int) $user->id) {
            \App\Models\Notification::create([
                'user_id' => $creatorId,
                'type'    => 'marketing_collaboration',
                'title'   => "{$user->name} đã nhận yêu cầu phối hợp",
                'message' => "Sự kiện \"" . ($picked->event->title ?? '') . "\": " . ($picked->description ?: $picked->support_content_label),
                'link'    => route('marketing-events.show', $picked->marketing_event_id) . '?tab=requests&request=' . $picked->id,
                'icon'    => 'fas fa-hand-paper',
                'color'   => 'blue',
            ]);
        }

        return back()->with('success', 'Bạn đã nhận yêu cầu. Trạng thái chuyển sang Đang thực hiện.');
    }

    /**
     * Nhân sự được gán xác nhận Accept yêu cầu
     */
    public function acceptRequest(MarketingRequest $marketingRequest)
    {
        if ($marketingRequest->assigned_to !== Auth::id()) {
            return back()->with('error', 'Bạn không phải là nhân sự được gán cho yêu cầu này.');
        }
        if ($marketingRequest->followsApprovalFlow()) {
            return back()->with('error', 'Yêu cầu thanh toán / công tác xử lý theo luồng duyệt, không cần bấm tiếp nhận.');
        }

        $marketingRequest->update(['status' => 'in_progress']);

        MarketingRequestComment::create([
            'marketing_request_id' => $marketingRequest->id,
            'user_id' => Auth::id(),
            'comment' => "Đã chấp nhận và bắt đầu thực hiện yêu cầu.",
        ]);

        return back()->with('success', 'Đã chuyển trạng thái sang Đang thực hiện.');
    }

    /**
     * Cập nhật trạng thái Yêu cầu (Duyệt, Thanh toán, Hoàn thành)
     */
    public function updateStatus(Request $request, MarketingRequest $marketingRequest)
    {
        $request->validate([
            'status' => 'required|in:completed,rejected,pending_payment,in_progress,pending_approval',
            'comment' => 'nullable|string|max:500',
        ]);

        $user = Auth::user();
        $targetStatus = $request->status;

        // Xử lý logic cụ thể theo loại yêu cầu
        if ($marketingRequest->ticket->type === 'business_trip') {
            // Chỉ BOD (director) mới được duyệt công tác
            if (!$user->hasRole('director') && !$user->hasRole('super_admin')) {
                return back()->with('error', 'Chỉ BOD mới có quyền duyệt yêu cầu đi công tác.');
            }

            if ($targetStatus === 'completed') {
                $marketingRequest->update([
                    'status' => 'completed',
                    'completed_at' => now()
                ]);
                MarketingRequestComment::create([
                    'marketing_request_id' => $marketingRequest->id,
                    'user_id' => $user->id,
                    'comment' => "BOD đã duyệt yêu cầu công tác. " . ($request->comment ? "Ghi chú: " . $request->comment : ''),
                ]);
            } elseif ($targetStatus === 'rejected') {
                $marketingRequest->update(['status' => 'rejected']);
                MarketingRequestComment::create([
                    'marketing_request_id' => $marketingRequest->id,
                    'user_id' => $user->id,
                    'comment' => "BOD đã từ chối yêu cầu công tác. Lý do: " . ($request->comment ?? 'Không có lý do chi tiết.'),
                ]);
            }

        } elseif ($marketingRequest->ticket->type === 'payment') {
            // Thanh toán có 2 bước duyệt:
            // Bước 1: BOD duyệt (Chuyển sang chờ thanh toán)
            // Bước 2: Kế toán thanh toán (Chuyển sang hoàn thành)

            if ($marketingRequest->status === 'pending_approval') {
                // Chỉ BOD duyệt bước 1
                if (!$user->hasRole('director') && !$user->hasRole('super_admin')) {
                    return back()->with('error', 'Chỉ BOD mới có quyền phê duyệt chi phí thanh toán.');
                }

                if ($targetStatus === 'pending_payment') {
                    $marketingRequest->update(['status' => 'pending_payment']);
                    MarketingRequestComment::create([
                        'marketing_request_id' => $marketingRequest->id,
                        'user_id' => $user->id,
                        'comment' => "BOD đã phê duyệt chi. Chuyển hồ sơ sang bộ phận Kế toán thanh toán.",
                    ]);

                    // Báo Kế toán vào chi: người được phân công, chưa phân công thì báo cả team Kế toán
                    $accountantIds = $marketingRequest->assigned_to
                        ? [$marketingRequest->assigned_to]
                        : User::whereHas('roles', fn ($q) => $q->whereIn('slug', MarketingRequest::TEAM_ROLES['accounting']))->pluck('id')->all();
                    foreach ($accountantIds as $accountantId) {
                        $this->notifyRequestUser($accountantId, $marketingRequest, 'BOD đã duyệt chi, chờ Kế toán thanh toán', 'fas fa-money-check-alt');
                    }
                } elseif ($targetStatus === 'rejected') {
                    $marketingRequest->update(['status' => 'rejected']);
                    MarketingRequestComment::create([
                        'marketing_request_id' => $marketingRequest->id,
                        'user_id' => $user->id,
                        'comment' => "BOD đã từ chối phê duyệt chi. Lý do: " . ($request->comment ?? 'Không có lý do.'),
                    ]);
                }
            } elseif ($marketingRequest->status === 'pending_payment') {
                // Chỉ kế toán (accountant) thanh toán bước 2
                if (!$user->hasRole('accountant') && !$user->hasRole('super_admin')) {
                    return back()->with('error', 'Chỉ bộ phận Kế toán mới được xác nhận đã thanh toán.');
                }

                if ($targetStatus === 'completed') {
                    // Có khoản USD: Kế toán nhập tỷ giá thực chi để quy ra VND, quỹ / công nợ / chi phí thực tế tính theo số này
                    $rateUpdate = [];
                    $rateNote = '';
                    if ($marketingRequest->needs_exchange_rate) {
                        $rate = \App\Helpers\NumberHelper::parseMoney($request->input('payment_exchange_rate'));
                        if ($rate < 1000) {
                            return back()->with('error', 'Ticket ' . $marketingRequest->code . ' có khoản USD: vui lòng nhập tỷ giá quy đổi ra VND (VD: 25,400).');
                        }
                        $totals = $marketingRequest->payment_totals;
                        $amountVnd = round($totals['VND'] + $totals['USD'] * $rate);
                        $rateUpdate = [
                            'payment_exchange_rate' => $rate,
                            'amount'                => $amountVnd,
                        ];

                        $allocs = is_array($marketingRequest->funding_allocations) ? $marketingRequest->funding_allocations : [];
                        if (!empty($allocs)) {
                            $lastUsdIdx = null;
                            foreach ($allocs as $i => $alloc) {
                                if ((float) ($alloc['amount_usd'] ?? 0) > 0) {
                                    $allocs[$i]['amount'] = round((float) ($alloc['amount'] ?? 0) + (float) $alloc['amount_usd'] * $rate);
                                    $lastUsdIdx = $i;
                                }
                            }
                            if ($lastUsdIdx !== null) {
                                // Lệch do làm tròn dồn vào nguồn cuối có USD
                                $allocs[$lastUsdIdx]['amount'] += $amountVnd - array_sum(array_column($allocs, 'amount'));
                            }
                            $rateUpdate['funding_allocations'] = $allocs;
                        }

                        $rateNote = ' ' . MarketingRequest::formatUsd($totals['USD']) . ' USD × tỷ giá ' . number_format($rate, fmod($rate, 1) == 0.0 ? 0 : 2)
                            . ', tổng chi ' . number_format($amountVnd) . ' VND.';
                    }

                    DB::beginTransaction();
                    try {
                        $marketingRequest->update($rateUpdate + [
                            'status' => 'completed',
                            'completed_at' => now()
                        ]);

                        // 1. Trừ tiền khỏi Quỹ Hãng (Hỗ trợ phân bổ đa quỹ hoặc quỹ đơn lẻ)
                        $allocations = $marketingRequest->funding_allocations;
                        if (!empty($allocations) && is_array($allocations)) {
                            foreach ($allocations as $alloc) {
                                $fundId = !empty($alloc['fund_id']) ? (int)$alloc['fund_id'] : null;
                                $allocAmount = (float)($alloc['amount'] ?? 0);
                                if ($fundId && $allocAmount > 0) {
                                    $fund = MarketingSupplierFund::find($fundId);
                                    if ($fund) {
                                        $fund->used_amount += $allocAmount;
                                        $fund->remaining_amount = $fund->amount - $fund->used_amount;
                                        $fund->save();

                                        MarketingSupplierTransaction::create([
                                            'supplier_id'                => $fund->supplier_id,
                                            'marketing_supplier_fund_id' => $fund->id,
                                            'marketing_event_id'         => $marketingRequest->marketing_event_id,
                                            'marketing_request_id'       => $marketingRequest->id,
                                            'type'                       => 'expense',
                                            'amount'                     => $allocAmount,
                                            'note'                       => "Chi phí thanh toán từ quỹ [{$fund->name}]: " . ($marketingRequest->description ?? ''),
                                            'created_by'                 => $user->id,
                                        ]);

                                        // Chỉ ghi công nợ cho đúng dòng quỹ hãng được tích "Hãng hoàn trả sau"
                                        if (!empty($alloc['supplier_debt_checked']) && !$fund->isUnion() && $fund->supplier_id) {
                                            MarketingSupplierTransaction::create([
                                                'supplier_id'                => $fund->supplier_id,
                                                'marketing_supplier_fund_id' => $fund->id,
                                                'marketing_event_id'         => $marketingRequest->marketing_event_id,
                                                'marketing_request_id'       => $marketingRequest->id,
                                                'type'                       => 'receivable',
                                                'amount'                     => $allocAmount,
                                                'status'                     => 'pending',
                                                'note'                       => "Công nợ hãng hỗ trợ sự kiện: " . ($marketingRequest->event->title ?? ''),
                                                'created_by'                 => $user->id,
                                            ]);
                                        }
                                    }
                                }
                            }
                        } else {
                            $fund = $marketingRequest->fund;
                            if ($fund) {
                                $fund->used_amount += $marketingRequest->amount;
                                $fund->remaining_amount = $fund->amount - $fund->used_amount;
                                $fund->save();

                                // Ghi nhận giao dịch chi phí quỹ
                                MarketingSupplierTransaction::create([
                                    'supplier_id'                => $fund->supplier_id,
                                    'marketing_supplier_fund_id' => $fund->id,
                                    'marketing_event_id'         => $marketingRequest->marketing_event_id,
                                    'marketing_request_id'       => $marketingRequest->id,
                                    'type'                       => 'expense',
                                    'amount'                     => $marketingRequest->amount,
                                    'note'                       => "Chi phí thanh toán từ quỹ: " . ($marketingRequest->description ?? $fund->name),
                                    'created_by'                 => $user->id,
                                ]);
                            }

                            // 2. Ghi nhận công nợ hãng phải thu nếu tích chọn supplier_debt_checked
                            if ($marketingRequest->supplier_debt_checked && !($fund && $fund->isUnion())) {
                                $supplierId = $fund->supplier_id ?? $marketingRequest->event->vendor_id;
                                if (!$supplierId) {
                                    $firstSup = \App\Models\Supplier::first();
                                    $supplierId = $firstSup ? $firstSup->id : 1;
                                }

                                MarketingSupplierTransaction::create([
                                    'supplier_id'                => $supplierId,
                                    'marketing_supplier_fund_id' => $marketingRequest->marketing_supplier_fund_id,
                                    'marketing_event_id'         => $marketingRequest->marketing_event_id,
                                    'marketing_request_id'       => $marketingRequest->id,
                                    'type'                       => 'receivable',
                                    'amount'                     => $marketingRequest->amount,
                                    'status'                     => 'pending',
                                    'note'                       => "Công nợ hãng hỗ trợ sự kiện: " . ($marketingRequest->event->title ?? ''),
                                    'created_by'                 => $user->id,
                                ]);
                            }
                        }

                        MarketingRequestComment::create([
                            'marketing_request_id' => $marketingRequest->id,
                            'user_id' => $user->id,
                            'comment' => "Kế toán đã hoàn tất thanh toán/tạm ứng tiền mặt/chuyển khoản." . $rateNote,
                        ]);

                        // Sự kiện đã nghiệm thu (đã trừ quỹ phần quyết toán) → tính lại để không trừ trùng với ticket này
                        $settledEvent = $marketingRequest->marketing_event_id ? MarketingEvent::find($marketingRequest->marketing_event_id) : null;
                        if ($settledEvent && $settledEvent->isCompleted()) {
                            app(\App\Services\MarketingFundSettlementService::class)->settle($settledEvent, $user->id);
                        }

                        DB::commit();
                    } catch (\Exception $e) {
                        DB::rollBack();
                        return back()->with('error', 'Lỗi khi hoàn thành thanh toán: ' . $e->getMessage());
                    }
                }
            }

        } else {
            // Yêu cầu phối hợp hoặc yêu cầu khác (Internal Collaboration & Others)
            $isMarketingOrAdmin = $user->hasRole('super_admin') || $user->hasRole('admin') || $user->hasRole('marketing') || $user->hasRole('marketing_manager') || $user->hasRole('director');

            // Xử lý riêng cho Ticket Quà tặng / Phối hợp trực tiếp từ Cơ hội (trừ trường hợp đang pending_approval chờ Marketing duyệt/từ chối)
            if (($marketingRequest->opportunity_id || strtolower($marketingRequest->support_team) === 'marketing') && $marketingRequest->status !== 'pending_approval') {
                if (!$isMarketingOrAdmin && $marketingRequest->assigned_to !== $user->id) {
                    return back()->with('error', 'Bạn không có quyền cập nhật trạng thái cho yêu cầu quà tặng này.');
                }

                if ($targetStatus === 'completed') {
                    $allocatedExportCount = $marketingRequest->allocated_item_transactions->where('type', 'export')->count();
                    if ($allocatedExportCount === 0) {
                        return back()->with('error', 'Ticket chưa được phân bổ quà tặng từ kho. Vui lòng thực hiện phân bổ quà trước khi bàn giao cho Sales!');
                    }
                }

                $marketingRequest->update([
                    'status' => $targetStatus,
                    'completed_at' => $targetStatus === 'completed' ? now() : null,
                ]);

                MarketingRequestComment::create([
                    'marketing_request_id' => $marketingRequest->id,
                    'user_id' => $user->id,
                    'comment' => $targetStatus === 'completed'
                        ? ("Marketing đã xác nhận hoàn thành bàn giao vật phẩm / quà tặng cho Sales. " . ($request->comment ? "Ghi chú: " . $request->comment : ''))
                        : ("Đã cập nhật trạng thái ticket sang: " . $marketingRequest->status_label . ". " . ($request->comment ? "Ghi chú: " . $request->comment : '')),
                ]);

                if ($marketingRequest->ticket) {
                    $marketingRequest->ticket->update(['status' => $targetStatus]);
                }

                return back()->with('success', 'Đã cập nhật trạng thái ticket quà tặng thành công.');
            }

            if ($marketingRequest->status === 'pending_approval') {
                // Trạng thái đang chờ duyệt, chỉ Marketing/Admin mới được duyệt/từ chối
                if (!$isMarketingOrAdmin) {
                    return back()->with('error', 'Chỉ bộ phận Marketing mới được quyền phê duyệt yêu cầu này.');
                }

                $request->validate([
                    'status' => 'required|in:completed,rejected',
                    'comment' => 'nullable|string|max:500',
                ]);

                if ($targetStatus === 'completed') {
                    $marketingRequest->update([
                        'status' => 'completed',
                        'completed_at' => now()
                    ]);
                    MarketingRequestComment::create([
                        'marketing_request_id' => $marketingRequest->id,
                        'user_id' => $user->id,
                        'comment' => "Marketing đã duyệt hoàn thành yêu cầu. " . ($request->comment ? "Ghi chú: " . $request->comment : ''),
                    ]);
                    $this->notifyRequestUser($marketingRequest->assigned_to, $marketingRequest, 'Marketing đã duyệt hoàn thành', 'fas fa-check-circle');
                } else {
                    // Từ chối -> đưa về in_progress để PIC làm lại
                    $marketingRequest->update([
                        'status' => 'in_progress'
                    ]);
                    MarketingRequestComment::create([
                        'marketing_request_id' => $marketingRequest->id,
                        'user_id' => $user->id,
                        'comment' => "Marketing đã từ chối kết quả và yêu cầu làm lại. Lý do: " . ($request->comment ?? 'Không có lý do chi tiết.'),
                    ]);
                    $this->notifyRequestUser($marketingRequest->assigned_to, $marketingRequest, 'Marketing yêu cầu làm lại', 'fas fa-undo');
                }
            } else {
                // Trạng thái khác (received, in_progress, overdue) -> PIC nộp báo cáo kết quả lên Marketing
                // Phải là người được gán thực hiện hoặc Lead của bộ phận phụ trách mới được nộp kết quả
                // Người được giao, trưởng nhóm / trợ lý điều phối của team, hoặc Marketing/Admin
                $canSubmit = $isMarketingOrAdmin
                    || (int) $marketingRequest->assigned_to === (int) $user->id
                    || MarketingRequest::userCoordinatesRequest($user, (string) $marketingRequest->support_team, $marketingRequest->pic_type);

                if (!$canSubmit) {
                    return back()->with('error', 'Bạn không có quyền gửi kết quả cho yêu cầu này.');
                }

                // Kiểm tra slide bắt buộc nếu là Speaker
                if ($marketingRequest->support_content === 'speaker') {
                    $hasFile = !empty($marketingRequest->attachment_path) || $request->hasFile('presentation_file');
                    if (!$hasFile) {
                        $hasCommentFile = MarketingRequestComment::where('marketing_request_id', $marketingRequest->id)
                            ->whereNotNull('attachment_path')
                            ->exists();
                        $hasFile = $hasCommentFile;
                    }
                    if (!$hasFile) {
                        return back()->with('error', 'Yêu cầu Speaker bắt buộc đính kèm file thuyết trình/tài liệu slide.');
                    }
                }

                // Đối với Sales Customer List: Bắt buộc đính kèm file Excel
                if ($marketingRequest->support_team === 'sales' && $marketingRequest->support_content === 'customer_list') {
                    $hasFile = !empty($marketingRequest->attachment_path) || $request->hasFile('presentation_file');
                    if (!$hasFile) {
                        return back()->with('error', 'Bắt buộc đính kèm file Excel danh sách khách hàng.');
                    }
                }

                // Upload file đính kèm kết quả
                if ($request->hasFile('presentation_file')) {
                    $file = $request->file('presentation_file');
                    $path = $file->store('marketing_requests', 'public');
                    $currentFiles = $marketingRequest->attachment_path ?? [];
                    $currentFiles[] = [
                        'name' => $file->getClientOriginalName(),
                        'path' => $path,
                        'url'  => asset('storage/' . $path)
                    ];
                    $marketingRequest->attachment_path = $currentFiles;
                }

                // Thay vì sang completed trực tiếp, chuyển sang pending_approval để chờ Marketing duyệt
                $marketingRequest->status = 'pending_approval';
                $marketingRequest->save();

                MarketingRequestComment::create([
                    'marketing_request_id' => $marketingRequest->id,
                    'user_id' => $user->id,
                    'comment' => "Đã nộp báo cáo kết quả thực hiện. Chờ Marketing duyệt hoàn thành. Ghi chú: " . ($request->comment ?? 'Không có ghi chú.'),
                ]);

                // Báo người tạo ticket bên Marketing vào duyệt kết quả
                $this->notifyRequestUser(
                    $marketingRequest->ticket->created_by ?? null,
                    $marketingRequest,
                    "{$user->name} đã nộp kết quả, chờ Marketing duyệt",
                    'fas fa-file-upload'
                );
            }
        }

        // Kiểm tra xem tất cả các request trong cùng 1 ticket đã hoàn thành chưa để hoàn tất ticket
        $ticket = $marketingRequest->ticket;
        $totalReqs = $ticket->requests()->count();
        $completedReqs = $ticket->requests()->where('status', 'completed')->count();
        if ($totalReqs === $completedReqs) {
            $ticket->update(['status' => 'completed']);
        }

        return back()->with('success', 'Đã cập nhật trạng thái thành công.');
    }

    /**
     * Thảo luận / Thêm phản hồi trao đổi
     */
    public function addComment(Request $request, MarketingRequest $marketingRequest)
    {
        $request->validate([
            'comment' => 'required|string',
            'attachment' => 'nullable|file',
        ]);

        $filePath = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $filePath = $file->store('marketing_comments', 'public');
        }

        $comment = MarketingRequestComment::create([
            'marketing_request_id' => $marketingRequest->id,
            'user_id' => Auth::id(),
            'comment' => $request->comment,
            'attachment_path' => $filePath,
        ]);

        try {
            $senderName = auth()->user()->name ?? 'Người dùng';
            $snippet = \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', $request->comment)), 100);
            $event = $marketingRequest->event;
            $link = $event ? route('marketing-events.show', ['marketing_event' => $event->id, 'request_id' => $marketingRequest->id]) : '#';
            $previousCommenters = $marketingRequest->comments()
                ->where('id', '!=', $comment->id)
                ->pluck('user_id')
                ->all();
            $recipientIds = array_unique(array_filter(array_merge(
                [$marketingRequest->assigned_to, $event?->created_by, $marketingRequest->ticket?->created_by],
                $previousCommenters
            )));
            $recipientIds = array_diff($recipientIds, [Auth::id()]);
            foreach ($recipientIds as $recId) {
                \App\Models\Notification::create([
                    'user_id' => (int)$recId,
                    'type' => 'marketing_request_comment',
                    'title' => "Trao đổi mới trong yêu cầu marketing: {$marketingRequest->title}",
                    'message' => "{$senderName}: \"{$snippet}\"",
                    'link' => $link,
                    'icon' => 'comments',
                    'color' => 'purple',
                    'is_read' => false,
                    'data' => [
                        'marketing_request_id' => $marketingRequest->id,
                        'marketing_event_id' => $marketingRequest->marketing_event_id,
                    ],
                ]);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Failed sending marketing comment notification: ' . $e->getMessage());
        }

        return back()->with('success', 'Đã gửi phản hồi.');
    }

    private function normalizeMoneyFields(Request $request, array $fields): void
    {
        $normalized = [];
        foreach ($fields as $field) {
            if (!$request->has($field)) {
                continue;
            }
            $raw = $request->input($field);
            if ($raw === null || trim((string) $raw) === '') {
                continue;
            }
            $clean = (string) \App\Helpers\NumberHelper::parseMoney($raw);
            $normalized[$field] = $clean;
        }
        if (!empty($normalized)) {
            $request->merge($normalized);
        }
    }

    /**
     * Phân bổ quà tặng / vật phẩm trực tiếp từ Ticket
     */
    public function allocateItems(Request $request, MarketingRequest $marketingRequest)
    {
        $user = auth()->user();
        $isMarketingOrAdmin = $user->hasAnyRole(['super_admin', 'admin', 'director', 'marketing', 'marketing_manager']);
        if (!$isMarketingOrAdmin && $marketingRequest->assigned_to !== $user->id) {
            return back()->with('error', 'Bạn không có quyền phân bổ quà tặng cho ticket này.');
        }

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|exists:marketing_items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'note' => 'nullable|string|max:500',
        ]);

        try {
            DB::transaction(function () use ($validated, $marketingRequest, $user) {
                $allocatedSummary = [];
                $ticketCode = $marketingRequest->ticket?->code ?: $marketingRequest->code;
                $targetName = $marketingRequest->opportunity?->name ?: $marketingRequest->event?->title ?: ('Ticket ' . $ticketCode);

                foreach ($validated['items'] as $itemData) {
                    $item = MarketingItem::lockForUpdate()->find($itemData['item_id']);
                    if (!$item || $item->stock_quantity < $itemData['quantity']) {
                        throw new \Exception("Vật phẩm '" . ($item?->name ?? 'Không xác định') . "' không đủ tồn kho (Còn: " . ($item?->stock_quantity ?? 0) . ", yêu cầu: " . $itemData['quantity'] . ").");
                    }

                    $newStock = $item->stock_quantity - $itemData['quantity'];
                    $item->update(['stock_quantity' => $newStock]);

                    MarketingItemTransaction::create([
                        'marketing_item_id'  => $item->id,
                        'type'               => 'export',
                        'quantity'           => $itemData['quantity'],
                        'remaining_stock'    => $newStock,
                        'opportunity_id'     => $marketingRequest->opportunity_id,
                        'marketing_event_id' => $marketingRequest->marketing_event_id,
                        'created_by'         => $user->id,
                        'reference_code'     => 'EXP-' . $ticketCode,
                        'note'               => $validated['note'] ?: ("Xuất quà cho Ticket " . $ticketCode . " - " . $targetName),
                    ]);

                    $allocatedSummary[] = "{$item->name} (x{$itemData['quantity']} {$item->unit})";
                }

                // Tự động chuyển trạng thái Ticket sang in_progress nếu đang là received / pending_approval
                if (in_array($marketingRequest->status, ['received', 'pending_approval', 'pending'])) {
                    $marketingRequest->update(['status' => 'in_progress']);
                    if ($marketingRequest->ticket) {
                        $marketingRequest->ticket->update(['status' => 'in_progress']);
                    }
                }

                // Ghi nhận lịch sử vào Trao đổi / Thảo luận
                MarketingRequestComment::create([
                    'marketing_request_id' => $marketingRequest->id,
                    'user_id'              => $user->id,
                    'comment'              => "Đã phân bổ vật phẩm quà tặng từ kho: " . implode(', ', $allocatedSummary) . ($validated['note'] ? " (Ghi chú: {$validated['note']})" : ""),
                ]);
            });

            return back()->with('success', 'Đã phân bổ quà tặng từ kho cho ticket thành công.');
        } catch (\Exception $e) {
            return back()->with('error', 'Lỗi khi phân bổ quà tặng: ' . $e->getMessage());
        }
    }

    /**
     * Hoàn trả vật phẩm quà tặng đã phân bổ về kho
     */
    public function removeItemTransaction(MarketingRequest $marketingRequest, MarketingItemTransaction $transaction)
    {
        $user = auth()->user();
        $isMarketingOrAdmin = $user->hasAnyRole(['super_admin', 'admin', 'director', 'marketing', 'marketing_manager']);
        if (!$isMarketingOrAdmin && $marketingRequest->assigned_to !== $user->id) {
            return back()->with('error', 'Bạn không có quyền hoàn tác phân bổ quà tặng.');
        }

        if ($transaction->type !== 'export') {
            return back()->with('error', 'Chỉ có thể hoàn tác giao dịch xuất quà.');
        }

        // Verify ownership
        if ($marketingRequest->opportunity_id && $transaction->opportunity_id != $marketingRequest->opportunity_id) {
            return back()->with('error', 'Giao dịch không thuộc về cơ hội của ticket này.');
        }
        if ($marketingRequest->marketing_event_id && $transaction->marketing_event_id != $marketingRequest->marketing_event_id) {
            return back()->with('error', 'Giao dịch không thuộc về sự kiện của ticket này.');
        }

        DB::transaction(function () use ($transaction, $marketingRequest, $user) {
            $item = MarketingItem::lockForUpdate()->find($transaction->marketing_item_id);
            if ($item) {
                $item->increment('stock_quantity', $transaction->quantity);
            }

            MarketingRequestComment::create([
                'marketing_request_id' => $marketingRequest->id,
                'user_id'              => $user->id,
                'comment'              => "Đã hoàn trả vật phẩm quà tặng về kho: " . ($item?->name ?? 'Vật phẩm') . " (x{$transaction->quantity})",
            ]);

            $transaction->delete();
        });

        return back()->with('success', 'Đã hoàn trả vật phẩm quà tặng về kho thành công.');
    }
}
