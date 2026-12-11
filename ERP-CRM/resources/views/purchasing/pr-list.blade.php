@extends('layouts.app')

@section('content')
    <div class="">
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-800">
                    {{ request('my_requests') ? 'Yêu cầu đặt hàng của tôi' : 'Danh sách Yêu cầu đặt hàng (PR)' }}
                </h1>
                <p class="text-sm text-gray-600">
                    {{ request('my_requests') ? 'Theo dõi danh sách các đơn đặt hàng do bạn gửi' : 'Quản lý các yêu cầu từ bộ phận Sales' }}
                </p>
            </div>
            @if(!request('my_requests'))
            <div class="flex gap-3">
                <a href="{{ route('purchase-requests.needs-ordering') }}"
                    class="bg-teal-600 text-white px-4 py-2 rounded-lg hover:bg-teal-700 transition-colors flex items-center shadow-md">
                    <i class="fas fa-layer-group mr-2"></i> Gom đơn đặt hàng (CORE)
                </a>
            </div>
            @endif
        </div>

        <!-- Filter Bar -->
        <div class="bg-white p-4 rounded-xl shadow-sm border border-gray-100 mb-6">
            <form action="{{ route('purchase-requests.index') }}" method="GET" class="flex flex-wrap gap-4 items-end">
                @if(request('my_requests'))
                    <input type="hidden" name="my_requests" value="1">
                @endif
                <div class="min-w-[260px] flex-1">
                    <label class="block text-xs font-medium text-gray-500 mb-1 uppercase">Tra cứu S/N, EU, SI, số PO</label>
                    <input type="text" name="lookup" value="{{ request('lookup') }}" placeholder="VD: FGT60F..., tên EU, PO 9600 - EU..."
                        title="Tìm cả đơn đang xử lý và đã xử lý. Nhập 'Số PO - EU' để tra luồng Newbuy."
                        class="w-full border-gray-300 rounded-lg text-sm focus:ring-teal-500 focus:border-teal-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1 uppercase">Mã SO</label>
                    <input type="text" name="sale_code" value="{{ request('sale_code') }}" placeholder="SO..."
                        class="border-gray-300 rounded-lg text-sm focus:ring-teal-500 focus:border-teal-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1 uppercase">Note / P.I.C</label>
                    <input type="text" name="note" value="{{ request('note') }}" placeholder="Tìm trong ghi chú..."
                        class="border-gray-300 rounded-lg text-sm focus:ring-teal-500 focus:border-teal-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1 uppercase">Trạng thái</label>
                    <select name="status"
                        class="border-gray-300 rounded-lg text-sm focus:ring-teal-500 focus:border-teal-500">
                        <option value="">Tất cả</option>
                        @foreach($statusLabels as $val => $label)
                            @if($val !== \App\Models\SaleOrderRequest::STATUS_DRAFT)
                                <option value="{{ $val }}" {{ request('status') == $val ? 'selected' : '' }}>{{ $label }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1 uppercase">Nguồn</label>
                    <select name="source_type"
                        class="border-gray-300 rounded-lg text-sm focus:ring-teal-500 focus:border-teal-500">
                        <option value="">Tất cả</option>
                        <option value="sale_order" {{ request('source_type') === 'sale_order' ? 'selected' : '' }}>Từ SO</option>
                        <option value="ticket" {{ request('source_type') === 'ticket' ? 'selected' : '' }}>Từ Ticket</option>
                    </select>
                </div>
                <button type="submit"
                    class="bg-teal-600 text-white px-4 py-2 rounded-lg hover:bg-teal-700 transition-colors text-sm shadow-sm">
                    <i class="fas fa-search mr-1"></i> Lọc dữ liệu
                </button>
                <a href="{{ route('purchase-requests.index', request('my_requests') ? ['my_requests' => 1] : []) }}"
                    class="bg-gray-100 text-gray-600 px-4 py-2 rounded-lg hover:bg-gray-200 transition-colors text-sm">
                    Xóa lọc
                </a>
                <a href="{{ route('purchase-requests.deleted') }}"
                    class="bg-red-50 text-red-600 border border-red-200 px-4 py-2 rounded-lg hover:bg-red-100 transition-colors text-sm flex items-center shadow-sm ml-auto">
                    <i class="fas fa-trash-alt mr-2"></i> PR đã xóa
                </a>
            </form>
        </div>

        <!-- PR Table -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="px-6 py-4 text-xs font-bold text-gray-500 uppercase tracking-wider">Đơn hàng (mã SO)</th>
                        <th class="px-6 py-4 text-xs font-bold text-gray-500 uppercase tracking-wider">Phân loại SP</th>
                        <th class="px-6 py-4 text-xs font-bold text-gray-500 uppercase tracking-wider">Nguồn</th>
                        <th class="px-6 py-4 text-xs font-bold text-gray-500 uppercase tracking-wider">Hãng</th>
                        <th class="px-6 py-4 text-xs font-bold text-gray-500 uppercase tracking-wider">Người yêu cầu (Sales)
                        </th>
                        <th class="px-6 py-4 text-xs font-bold text-gray-500 uppercase tracking-wider">Ngày gửi</th>
                        <th class="px-6 py-4 text-xs font-bold text-gray-500 uppercase tracking-wider">Note</th>
                        <th class="px-6 py-4 text-xs font-bold text-gray-500 uppercase tracking-wider text-center">Trạng
                            thái</th>
                        <th
                            class="px-6 py-4 text-xs font-bold text-gray-500 uppercase tracking-wider text-right sticky right-0 bg-gray-50 z-20 shadow-[-8px_0_10px_-8px_rgba(0,0,0,0.15)]">
                            Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($requests as $request)
                        <tr class="hover:bg-gray-50 transition-colors group">
                            <td class="px-6 py-4">
                                @if($request->sale_id)
                                    <a href="{{ route('sales.show', $request->sale_id) }}"
                                        class="text-blue-600 hover:underline font-medium">
                                        {{ $request->sale->code ?? 'N/A' }}
                                    </a>
                                @else
                                    <span class="text-gray-400 font-medium">N/A</span>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                {{-- BS 13: phân loại SP lấy từ dòng SO / P&L liên kết --}}
                                @php
                                    $distinctDealTypes = $request->items->map(function($it) use ($request) {
                                        return $it->saleItem?->deal_item_type ?: ($request->sale?->is_license_vnet ? 'license_vnet' : null);
                                    })->filter()->unique();
                                @endphp
                                <div class="flex flex-wrap gap-1">
                                    @forelse($distinctDealTypes as $dt)
                                        {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($dt) !!}
                                    @empty
                                        <span class="text-gray-400 text-xs">-</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                @if($request->source_type === 'ticket')
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold bg-purple-50 text-purple-700 border border-purple-100">
                                        <i class="fas fa-ticket-alt mr-1.5 text-[10px]"></i>
                                        @if($request->ticket)
                                            <a href="{{ route('tickets.show', $request->ticket) }}" class="hover:underline">
                                                {{ $request->ticket->code }}
                                            </a>
                                        @else
                                            Ticket
                                        @endif
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-100">
                                        <i class="fas fa-file-contract mr-1.5 text-[10px]"></i> SO
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex flex-col gap-1">
                                    @php
                                        $uniqueVendors = $request->items->pluck('vendor')->unique()->filter();
                                        if ($uniqueVendors->isEmpty()) {
                                            $uniqueVendors = $request->items->map(fn($i) => $i->vendor->name ?? null)->unique()->filter();
                                        }
                                    @endphp
                                    <div class="text-sm font-medium text-gray-800">
                                        {{ $uniqueVendors->implode(', ') ?: 'N/A' }}
                                    </div>
                                    @if($request->is_license_from_other_distributor)
                                        <div class="mt-0.5">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-300 w-fit shadow-2xs" title="Có License từ NPP khác: {{ $request->other_distributor_name }}">
                                                <i class="fas fa-certificate text-amber-600"></i> License: {{ \Illuminate\Support\Str::limit($request->other_distributor_name ?: 'NPP khác', 18) }}
                                            </span>
                                        </div>
                                    @endif
                                    @if($request->attachments->count() > 0)
                                        <div class="flex flex-wrap gap-1 mt-1">
                                            @foreach($request->attachments as $attachment)
                                                <a href="javascript:void(0)"
                                                    onclick="openFilePreviewModal('{{ route('sales.order-request.attachment.preview', ['sale' => $request->sale_id, 'attachment' => $attachment->id]) }}', '{{ $attachment->file_name }}')"
                                                    class="inline-flex items-center text-[10px] bg-blue-50 text-blue-600 px-1.5 py-0.5 rounded hover:bg-blue-100 transition-colors"
                                                    title="{{ $attachment->file_name }}">
                                                    <i class="fas fa-eye mr-1"></i>
                                                    {{ \Illuminate\Support\Str::limit($attachment->file_name, 15) }}
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-6 py-4 text-sm">
                                <div>{{ $request->creator->name }}</div>
                                @if($request->representative_display)
                                    <div class="mt-1">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200" title="Người đại diện xử lý (PO Team)">
                                            <i class="fas fa-user-tie text-[9px]"></i> {{ $request->representative_display }}
                                        </span>
                                    </div>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-500">
                                {{ $request->sent_at ? $request->sent_at->format('d/m/Y H:i') : 'N/A' }}</td>
                            <td class="px-6 py-4 text-sm max-w-xs">
                                <div class="flex items-center group">
                                    <div class="truncate text-gray-600 mr-2" title="{{ $request->note }}">
                                        {{ $request->note ?: '-' }}
                                    </div>
                                    <button type="button"
                                        onclick="showNoteModal(this)"
                                        data-id="{{ $request->id }}"
                                        data-code="{{ $request->code }}"
                                        data-note="{{ $request->note }}"
                                        class="text-teal-500 hover:text-teal-700 opacity-0 group-hover:opacity-100 transition-opacity"
                                        title="Chỉnh sửa ghi chú">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <span
                                    class="px-2.5 py-1 rounded-full text-xs font-bold bg-{{ $request->status_color }}-100 text-{{ $request->status_color }}-700 uppercase"
                                    @if($request->rejection_note) title="Lý do: {{ $request->rejection_note }}" @endif>
                                    {{ $request->status_label }}
                                </span>
                                @php
                                    $cancelledCount = $request->items->where('is_cancelled', true)->count();
                                @endphp
                                @if($cancelledCount > 0)
                                    <div class="mt-1">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-red-50 text-red-600 border border-red-200">
                                            <i class="fas fa-exclamation-circle text-[9px]"></i> {{ $cancelledCount }} món đã hủy
                                        </span>
                                    </div>
                                @endif
                                @if(in_array($request->status, [\App\Models\SaleOrderRequest::STATUS_NEED_INFO, \App\Models\SaleOrderRequest::STATUS_PENDING_ADMIN], true) && $request->rejection_note)
                                    <div class="mt-1 text-[11px] text-amber-700 font-medium truncate max-w-[200px] mx-auto cursor-help" title="{{ $request->rejection_note }}">
                                        <i class="fas fa-exclamation-triangle text-[10px] text-amber-600"></i> {{ \Illuminate\Support\Str::limit($request->rejection_note, 28) }}
                                    </div>
                                @endif
                            </td>
                            <td
                                class="px-6 py-4 text-right sticky right-0 bg-white group-hover:bg-gray-50 z-10 shadow-[-8px_0_10px_-8px_rgba(0,0,0,0.15)] transition-colors">
                                <div class="flex justify-end gap-2">
                                    @php
                                        $currentUser = auth()->user();
                                        $canApproveAdmin = $currentUser && ($currentUser->hasAnyRole(['admin', 'super_admin', 'director', 'purchase_manager', 'sales_manager', 'order_management']));
                                        // Vai trò nhân viên mua hàng là purchase_staff ('purchaser' không tồn tại nên PO Team không thấy nút)
                                        $canApprovePurchasing = $currentUser && ($currentUser->hasAnyRole(['admin', 'super_admin', 'director', 'purchase_manager', 'purchase_staff', 'order_management'])
                                            || in_array($currentUser->department, ['PO', 'PO Team'], true));
                                    @endphp

                                    @if($request->status === \App\Models\SaleOrderRequest::STATUS_PENDING_ADMIN && $canApproveAdmin)
                                        <button type="button"
                                            onclick="openApprovePrModal('{{ route('sales.order-request.admin-approve', [$request->sale_id, $request->id]) }}', '{{ $request->code }}', false, '{{ $request->representative_user_id }}', @js($request->representative_name))"
                                            class="text-green-600 hover:text-green-800 p-1" title="Duyệt PR">
                                            <i class="fas fa-check-circle text-lg"></i>
                                        </button>
                                        <button type="button"
                                            onclick="showAdminRejectModal('{{ $request->id }}', '{{ $request->code }}', '{{ $request->sale_id }}')"
                                            class="text-red-600 hover:text-red-800 p-1" title="Trả về Sales">
                                            <i class="fas fa-times-circle text-lg"></i>
                                        </button>
                                    @endif

                                    @if($request->status === \App\Models\SaleOrderRequest::STATUS_SUBMITTED && $canApprovePurchasing)
                                        <button type="button"
                                            onclick="openApprovePrModal('{{ route('purchase-requests.verify', $request->id) }}', '{{ $request->code }}', true, '{{ $request->representative_user_id }}', @js($request->representative_name))"
                                            class="text-green-600 hover:text-green-800 p-1" title="Duyệt">
                                            <i class="fas fa-check-circle text-lg"></i>
                                        </button>
                                        <button type="button"
                                            onclick="showRejectModal('{{ $request->id }}', '{{ $request->code }}')"
                                            class="text-red-600 hover:text-red-800 p-1" title="Trả về">
                                            <i class="fas fa-times-circle text-lg"></i>
                                        </button>
                                    @endif

                                    @if($request->status === \App\Models\SaleOrderRequest::STATUS_PROCESSING && $canApprovePurchasing)
                                        <button type="button"
                                            onclick="showRejectModal('{{ $request->id }}', '{{ $request->code }}')"
                                            class="text-amber-600 hover:text-amber-800 p-1" title="Trả về Sales (nếu không đặt được / cần chỉnh sửa)">
                                            <i class="fas fa-undo-alt text-lg"></i>
                                        </button>
                                    @endif

                                    @if(in_array($request->status, [\App\Models\SaleOrderRequest::STATUS_DRAFT, \App\Models\SaleOrderRequest::STATUS_NEED_INFO]) && $request->sale_id)
                                        <a href="{{ route('sales.order-request.edit', [$request->sale_id, $request->id]) }}"
                                            class="text-blue-600 hover:text-blue-800 p-1" title="{{ $request->status === 'draft' ? 'Chỉnh sửa / Gửi đặt hàng' : 'Chỉnh sửa bổ sung thông tin' }}">
                                            <i class="fas fa-edit text-lg"></i>
                                        </a>
                                    @endif

                                    @can('delete', $request)
                                        @if(in_array($request->status, [\App\Models\SaleOrderRequest::STATUS_DRAFT, \App\Models\SaleOrderRequest::STATUS_SUBMITTED, \App\Models\SaleOrderRequest::STATUS_NEED_INFO]))
                                            <form action="{{ route('purchase-requests.destroy', $request->id) }}" method="POST"
                                                class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="button" onclick="confirmDeleteWithReason(this.form, 'yêu cầu đặt hàng')"
                                                    class="text-red-600 hover:text-red-800 p-1" title="Xóa PR">
                                                    <i class="fas fa-trash-alt text-lg"></i>
                                                </button>
                                            </form>
                                        @endif
                                    @endcan

                                    <button type="button" onclick="toggleDetails('{{ $request->id }}')"
                                        class="text-gray-400 hover:text-gray-600 p-1">
                                        <i class="fas fa-chevron-down"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <!-- Details Row (Hidden by default) -->
                        <tr id="details-{{ $request->id }}" class="hidden bg-gray-50">
                            <td colspan="9" class="px-6 py-4">
                                <div class="bg-white p-4 rounded-lg border border-gray-200">
                                    <h4 class="font-bold text-sm mb-3 text-gray-700">Chi tiết sản phẩm yêu cầu:</h4>
                                    <div class="mb-3 flex flex-wrap items-center gap-2">
                                        @php
                                            $distinctDealTypes = $request->items->map(function($it) use ($request) {
                                                return $it->saleItem?->deal_item_type ?: ($request->sale?->is_license_vnet ? 'license_vnet' : null);
                                            })->filter()->unique();
                                        @endphp
                                        @foreach($distinctDealTypes as $dType)
                                            {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($dType) !!}
                                        @endforeach
                                        @if(($request->sale?->trade_up_matrix ?? 'none') !== 'none')
                                            <span class="rounded {{ $request->sale->trade_up_matrix === 'incorrect' ? 'bg-amber-100 text-amber-800' : 'bg-teal-100 text-teal-800' }} px-2 py-1 text-xs font-semibold">Trade up {{ $request->sale->trade_up_matrix === 'correct' ? 'đúng matrix' : 'không đúng matrix' }}</span>
                                            @if($request->sale->trade_up_matrix === 'incorrect')<span class="text-xs {{ $request->sale->ohf_cost_added ? 'text-green-700' : 'text-red-700' }}">{{ $request->sale->ohf_cost_added ? 'Đã xác nhận OHF' : 'Chưa xác nhận OHF' }}</span>@endif
                                        @endif
                                        @if($request->is_license_from_other_distributor)
                                            <span class="rounded bg-amber-100 border border-amber-300 px-2.5 py-1 text-xs font-bold text-amber-900 inline-flex items-center gap-1.5 shadow-2xs">
                                                <i class="fas fa-certificate text-amber-600 text-sm"></i>
                                                <span>License từ NPP khác: <strong class="text-amber-950 underline">{{ $request->other_distributor_name ?: 'Đã xác nhận' }}</strong></span>
                                            </span>
                                        @endif
                                    </div>
                                    @if($request->rejection_note)
                                        <div class="mb-3 p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-900 flex items-start gap-2">
                                            <i class="fas fa-exclamation-triangle text-amber-600 mt-0.5"></i>
                                            <div>
                                                <strong class="font-bold">Lý do hoàn trả / Thiếu thông tin:</strong>
                                                <div class="mt-0.5 font-medium italic text-amber-950">{{ $request->rejection_note }}</div>
                                            </div>
                                        </div>
                                    @endif
                                    @include('purchasing.partials.pnl-approval-notes', ['notes' => $pnlApprovalNotesBySale[$request->sale_id] ?? collect()])
                                    @php
                                        $canEditEu = auth()->user()->hasAnyRole(['super_admin', 'admin', 'purchase_manager', 'purchase_staff', 'order_management'])
                                            || in_array(auth()->user()->department, ['PO', 'PO Team'], true);
                                        $firstEuItem = $request->items->first();
                                        $euParts = explode(' - ', (string) ($firstEuItem->eu_name_mst ?? ''), 2);
                                    @endphp
                                    @if($canEditEu)
                                        <div class="mb-2 flex justify-end">
                                            <button type="button" class="px-2.5 py-1 text-[11px] font-semibold rounded bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100"
                                                onclick="openEditEuModal({{ $request->id }}, @js($euParts[0] ?? ''), @js($euParts[1] ?? ''), @js($firstEuItem->address ?? ''))">
                                                <i class="fas fa-user-edit mr-1"></i> Sửa thông tin EU (đồng bộ về đơn hàng)
                                            </button>
                                        </div>
                                    @endif
                                    <table class="w-full text-[10px] border-collapse border border-gray-200">
                                        <thead class="bg-yellow-100">
                                            <tr class="border-b border-gray-300">
                                                <th class="border-r border-gray-300 p-2 text-left">Hãng</th>
                                                <th class="border-r border-gray-300 p-2 text-left">Sản phẩm</th>
                                                <th class="border-r border-gray-300 p-2 text-center">Phân loại SP</th>
                                                <th class="border-r border-gray-300 p-2 text-center">Số lượng</th>
                                                <th class="border-r border-gray-300 p-2 text-center" title="Margin của đơn hàng theo P&L">% Margin (P&L)</th>
                                                <th class="border-r border-gray-300 p-2 text-left">S/N (Nếu có)</th>
                                                <th class="border-r border-gray-300 p-2 text-left">Ngày Exp (Nếu có)</th>
                                                <th class="border-r border-gray-300 p-2 text-left">SI Name</th>
                                                <th class="border-r border-gray-300 p-2 text-left">EU Name</th>
                                                <th class="border-r border-gray-300 p-2 text-left">Note</th>
                                                <th class="p-2 text-center w-36">Thao tác</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($request->items as $item)
                                                <tr class="border-b border-gray-200 hover:bg-gray-50 {{ $item->is_cancelled ? 'bg-red-50/40' : '' }}">
                                                    <td class="border-r border-gray-200 p-2">
                                                        {{ $item->vendor->name ?? $item->vendor }}</td>
                                                    <td class="border-r border-gray-200 p-2 font-medium {{ $item->is_cancelled ? 'text-gray-500' : 'text-teal-700' }}">
                                                        <div class="flex items-center flex-wrap gap-1">
                                                            <span class="{{ $item->is_cancelled ? 'line-through' : '' }}">{{ $item->part_number }}</span>
                                                            @if($item->is_cancelled)
                                                                <span class="px-1.5 py-0.5 text-[8px] bg-red-100 text-red-600 rounded font-bold uppercase">ĐÃ HỦY</span>
                                                            @endif
                                                        </div>
                                                        @if($item->is_cancelled && $item->cancel_reason)
                                                            <div class="text-[9px] text-red-500 font-normal italic mt-0.5 flex items-center gap-1">
                                                                <i class="fas fa-info-circle text-[8px]"></i> Lý do hủy: {{ $item->cancel_reason }}
                                                            </div>
                                                        @endif
                                                        @php $linkedPos = $item->purchaseOrderItems->pluck('purchaseOrder')->filter()->unique('id'); @endphp
                                                        @foreach($linkedPos as $linkedPo)
                                                            <a href="{{ route('purchase-orders.show', $linkedPo->id) }}" target="_blank"
                                                                class="inline-flex items-center gap-1 mt-0.5 text-[10px] font-semibold text-purple-700 hover:underline">
                                                                <i class="fas fa-truck-loading text-[9px]"></i>PO: {{ $linkedPo->code }}
                                                            </a>
                                                        @endforeach
                                                    </td>
                                                    <td class="border-r border-gray-200 p-2 text-center">
                                                        {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($item->saleItem?->deal_item_type ?: ($request->sale?->is_license_vnet ? 'license_vnet' : null)) !!}
                                                    </td>
                                                    <td class="border-r border-gray-200 p-2 text-center font-bold {{ $item->is_cancelled ? 'text-gray-400 line-through' : '' }}">
                                                        {{ $item->quantity + 0 }}</td>
                                                    <td class="border-r border-gray-200 p-2 text-center text-blue-600">
                                                        {{ number_format($item->margin_percent, 1) }}%
                                                    </td>
                                                    <td class="border-r border-gray-200 p-2 text-gray-500">
                                                        {{ $item->serial_number ?: '-' }}</td>
                                                    <td class="border-r border-gray-200 p-2 text-gray-500 whitespace-pre-line">{{ $item->exp_date_display ?: '-' }}</td>
                                                    <td class="border-r border-gray-200 p-2 text-gray-700">{{ $item->si_name }}</td>
                                                    <td class="border-r border-gray-200 p-2 text-gray-600">{{ $item->eu_name_mst }}
                                                        @php $euCheck = $item->eu_check; @endphp
                                                        @if($euCheck)
                                                            <div class="mt-0.5 inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[9px] font-semibold {{ $euCheck['level'] === 'ok' ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                                                <i class="fas {{ $euCheck['level'] === 'ok' ? 'fa-check-circle' : 'fa-exclamation-triangle' }}"></i> {{ $euCheck['message'] }}
                                                            </div>
                                                        @endif
                                                    </td>
                                                    <td class="border-r border-gray-200 p-2 text-gray-500">{{ $item->note ?: '-' }}</td>
                                                    <td class="p-2 text-center">
                                                        @if($item->is_cancelled)
                                                            <div class="flex items-center justify-center gap-1">
                                                                @if($canApprovePurchasing)
                                                                    <form action="{{ route('purchase-requests.items.restore', $item->id) }}" method="POST" class="inline"
                                                                        onsubmit="return confirm('Khôi phục sản phẩm &quot;{{ $item->part_number }}&quot; trở lại danh sách Gom đơn đặt hàng?')">
                                                                        @csrf
                                                                        <button type="submit" class="inline-flex items-center gap-1 px-1.5 py-1 bg-green-50 hover:bg-green-100 text-green-700 border border-green-300 rounded text-[9px] font-bold shadow-2xs transition" title="Khôi phục vào Gom đơn">
                                                                            <i class="fas fa-undo"></i> Khôi phục
                                                                        </button>
                                                                    </form>
                                                                    <button type="button"
                                                                        onclick="showNotifySalesModal(this)"
                                                                        data-id="{{ $item->id }}"
                                                                        data-part-number="{{ $item->part_number }}"
                                                                        data-reason="{{ $item->cancel_reason }}"
                                                                        class="inline-flex items-center gap-1 px-1.5 py-1 bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-300 rounded text-[9px] font-bold shadow-2xs transition" title="Báo cho Sales">
                                                                        <i class="fas fa-bell"></i> Báo Sales
                                                                    </button>
                                                                @else
                                                                    <span class="text-red-500 font-semibold text-[9px]">Đã hủy</span>
                                                                @endif
                                                            </div>
                                                        @else
                                                            <span class="text-gray-400 italic text-[9px]">-</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>

                                    @if($request->sale)
                                        @php
                                            $payStatus = $request->sale->getPaymentConditionStatus();
                                        @endphp
                                        <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4 bg-gray-50/50 p-3 rounded-lg border border-gray-200/80 text-xs">
                                            <div>
                                                <h5 class="font-bold text-gray-700 mb-2 flex items-center gap-1">
                                                    <i class="fas fa-file-invoice-dollar text-teal-600"></i> Điều khoản & Trạng thái thanh toán (SO: {{ $request->sale->code }})
                                                </h5>
                                                <div class="space-y-1 text-gray-600">
                                                    <div>Tổng tiền đơn hàng: <span class="font-semibold text-gray-800">{{ number_format($request->sale->total, 0) }}đ</span></div>
                                                    <div>Đã thanh toán: <span class="font-semibold text-green-600">{{ number_format($request->sale->paid_amount, 0) }}đ</span></div>
                                                    <div>Hình thức: <span class="font-semibold text-gray-700">
                                                        {{ $request->sale->payment_term_type === 'prepaid_100' ? 'Thanh toán trước 100%' : ($request->sale->payment_term_type === 'postpaid' ? 'Thanh toán sau giao hàng' : ($request->sale->payment_term_type === 'milestones' ? 'Thanh toán từng đợt' : ($request->sale->payment_term_type === 'bod_exception' ? 'Ngoại lệ duyệt BOD' : $request->sale->payment_term_type))) }}
                                                    </span></div>
                                                    <div class="flex items-center gap-1.5 mt-1.5">
                                                        <span>Điều kiện đặt hàng:</span>
                                                        @if($payStatus['eligible_for_order'])
                                                            <span class="px-2 py-0.5 rounded-full bg-green-100 text-green-800 font-bold uppercase text-[9px]"><i class="fas fa-check mr-1"></i>ĐỦ ĐIỀU KIỆN</span>
                                                        @else
                                                            <span class="px-2 py-0.5 rounded-full bg-red-100 text-red-800 font-bold uppercase text-[9px]"><i class="fas fa-ban mr-1"></i>CHƯA ĐỦ ĐIỀU KIỆN</span>
                                                        @endif
                                                        @if($payStatus['has_exception'])
                                                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold uppercase text-[9px]"><i class="fas fa-exclamation-circle mr-1"></i>NGOẠI LỆ BOD</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                            <div>
                                                <h5 class="font-bold text-gray-700 mb-2">Chi tiết các đợt thanh toán:</h5>
                                                @if(empty($payStatus['milestones']))
                                                    <p class="text-gray-400 italic">Không có đợt thanh toán nào được cấu hình.</p>
                                                @else
                                                    <div class="space-y-2 max-h-36 overflow-y-auto pr-1">
                                                        @foreach($payStatus['milestones'] as $ms)
                                                            <div class="flex items-start justify-between border-b border-gray-100 pb-1.5">
                                                                <div>
                                                                    <div class="font-medium text-gray-800">{{ $ms['milestone_name'] }} ({{ $ms['percentage'] }}% - {{ number_format($ms['amount'], 0) }}đ)</div>
                                                                    <div class="text-[10px] text-gray-500">
                                                                        Chặn: <span class="font-medium text-red-600">
                                                                            {{ $ms['required_before'] === 'before_order' ? 'Trước khi đặt hàng' : ($ms['required_before'] === 'before_export' ? 'Trước khi xuất kho' : ($ms['required_before'] === 'after_delivery' ? 'Sau khi giao hàng' : $ms['required_before'])) }}
                                                                        </span>
                                                                    </div>
                                                                </div>
                                                                <div class="text-right">
                                                                    @php
                                                                        $colorMap = [
                                                                            'paid' => 'bg-green-100 text-green-800',
                                                                            'approved_preload' => 'bg-amber-100 text-amber-800',
                                                                            'approved_export_before_payment' => 'bg-purple-100 text-purple-800',
                                                                            'overdue' => 'bg-red-100 text-red-800',
                                                                            'due' => 'bg-orange-100 text-orange-800',
                                                                            'not_yet_due' => 'bg-gray-100 text-gray-800',
                                                                            'unpaid' => 'bg-gray-100 text-gray-600',
                                                                        ];
                                                                        $labelMap = [
                                                                            'paid' => 'Đã thu',
                                                                            'approved_preload' => 'BOD Ngoại lệ',
                                                                            'approved_export_before_payment' => 'BOD Cho xuất',
                                                                            'overdue' => 'Quá hạn',
                                                                            'due' => 'Đến hạn',
                                                                            'not_yet_due' => 'Chưa đến hạn',
                                                                            'unpaid' => 'Chưa thu',
                                                                        ];
                                                                        $badgeClass = $colorMap[$ms['status']] ?? 'bg-gray-100 text-gray-600';
                                                                        $badgeLabel = $labelMap[$ms['status']] ?? $ms['status'];
                                                                    @endphp
                                                                    <span class="px-2 py-0.5 rounded text-[9px] font-bold uppercase {{ $badgeClass }}">{{ $badgeLabel }}</span>
                                                                    @if(isset($ms['proof_file_path']) && $ms['proof_file_path'])
                                                                        <div class="mt-1">
                                                                            <a href="{{ asset('storage/' . $ms['proof_file_path']) }}" target="_blank" class="text-[10px] text-blue-600 hover:underline"><i class="fas fa-file-download mr-0.5"></i> UNC</a>
                                                                        </div>
                                                                    @endif
                                                                    @if(isset($ms['bod_approval_file_path']) && $ms['bod_approval_file_path'])
                                                                        <div class="mt-1">
                                                                            <a href="{{ asset('storage/' . $ms['bod_approval_file_path']) }}" target="_blank" class="text-[10px] text-amber-600 hover:underline"><i class="fas fa-file-download mr-0.5"></i> Phê duyệt BOD</a>
                                                                        </div>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    @endif

                                    @if($request->is_license_from_other_distributor)
                                        <div class="mt-3 p-3 bg-amber-50 rounded-lg border border-amber-300 text-xs text-amber-900 flex items-start gap-2.5 shadow-2xs">
                                            <div class="w-6 h-6 rounded-full bg-amber-200 flex items-center justify-center shrink-0 text-amber-700 mt-0.5">
                                                <i class="fas fa-certificate text-xs"></i>
                                            </div>
                                            <div>
                                                <strong class="uppercase text-amber-950 tracking-wider">License từ Nhà Phân Phối (NPP) khác:</strong>
                                                <div class="mt-0.5 font-semibold text-gray-800">
                                                    Tên NPP cấp License: <span class="text-amber-900 underline font-bold">{{ $request->other_distributor_name ?: 'Đã xác nhận có License' }}</span>
                                                </div>
                                                <p class="text-[11px] text-amber-700 mt-0.5 italic">* Sales đã đính kèm file license trong danh sách tài liệu đính kèm bên trên.</p>
                                            </div>
                                        </div>
                                    @endif

                                    @if($request->note)
                                        <div class="mt-3 p-2 bg-yellow-50 rounded border border-yellow-100 text-xs text-yellow-800">
                                            <strong>Ghi chú từ Sales:</strong> {{ $request->note }}
                                        </div>
                                    @endif
                                    @if($request->rejection_note)
                                        <div class="mt-3 p-2 bg-red-50 rounded border border-red-100 text-xs text-red-800">
                                            <strong>Lý do trả về:</strong> {{ $request->rejection_note }}
                                        </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-12 text-center text-gray-400">
                                <i class="fas fa-inbox text-4xl mb-3"></i>
                                <p>Không có yêu cầu đặt hàng nào cần xử lý.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4">
        {{ $requests->links() }}
    </div>
    </div>

    <!-- Reject Modal -->
    <div id="rejectModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <h3 class="text-lg font-bold mb-3">Trả về yêu cầu <span id="rejectPrCode"></span></h3>
            <form id="rejectForm" method="POST">
                @csrf
                <input type="hidden" name="action" value="reject">

                <div class="mb-3">
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1.5">Hình thức xử lý khi hủy / trả về:</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <label class="flex items-start p-2.5 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50 transition">
                            <input type="radio" name="cancel_target" value="order_request" checked class="mt-0.5 text-blue-600 focus:ring-blue-500">
                            <div class="ml-2 text-xs">
                                <span class="font-bold text-gray-800 block">Chỉnh lại yêu cầu đặt hàng</span>
                                <span class="text-gray-500 text-[11px] block mt-0.5">Trả về để Sales chỉnh sửa/bổ sung thông tin đặt hàng.</span>
                            </div>
                        </label>
                        <label class="flex items-start p-2.5 border border-amber-200 bg-amber-50/50 rounded-lg cursor-pointer hover:bg-amber-50 transition">
                            <input type="radio" name="cancel_target" value="pnl" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                            <div class="ml-2 text-xs">
                                <span class="font-bold text-amber-900 block">Chỉnh lại P&L</span>
                                <span class="text-amber-700 text-[11px] block mt-0.5">Mở lại bảng P&L & chi phí để Sales chỉnh sửa và gửi duyệt lại.</span>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Lý do (Yêu cầu Sales bổ sung thông tin gì?)</label>
                    <textarea name="rejection_note" required rows="3"
                        class="w-full border-gray-300 rounded-lg text-xs focus:ring-red-500 focus:border-red-500"
                        placeholder="Ví dụ: Cần tính toán lại chi phí trong P&L, thiếu SI Name..."></textarea>
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closeRejectModal()"
                        class="px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-800">Hủy</button>
                    <button type="submit"
                        class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 text-sm font-bold shadow-sm">Xác nhận trả về</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Note/PIC Modal -->
    <div id="noteModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-bold">Cập nhật Ghi chú / P.I.C <span id="notePrCode" class="text-teal-600"></span>
                </h3>
                <button type="button" onclick="closeNoteModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <form id="noteForm" method="POST">
                @csrf
                @method('PATCH')
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Thông tin Ghi chú / P.I.C</label>
                    <textarea name="note" id="noteTextarea" rows="4"
                        class="w-full border-gray-300 rounded-lg focus:ring-teal-500 focus:border-teal-500"
                        placeholder="Nhập thông tin người phụ trách hoặc ghi chú khác..."></textarea>
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closeNoteModal()"
                        class="px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-800">Hủy</button>
                    <button type="submit"
                        class="px-4 py-2 bg-teal-600 text-white rounded-lg hover:bg-teal-700 text-sm font-bold shadow-md">Lưu
                        thay đổi</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Admin Reject Modal -->
    <div id="adminRejectModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <h3 class="text-lg font-bold mb-3">Trả yêu cầu <span id="adminRejectPrCode"></span> về cho Sales</h3>
            <form id="adminRejectForm" method="POST">
                @csrf
                <div class="mb-3">
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1.5">Hình thức xử lý khi hủy / trả về:</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <label class="flex items-start p-2.5 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50 transition">
                            <input type="radio" name="cancel_target" value="order_request" checked class="mt-0.5 text-blue-600 focus:ring-blue-500">
                            <div class="ml-2 text-xs">
                                <span class="font-bold text-gray-800 block">Chỉnh lại yêu cầu đặt hàng</span>
                                <span class="text-gray-500 text-[11px] block mt-0.5">Trả về để Sales chỉnh sửa/bổ sung thông tin đặt hàng.</span>
                            </div>
                        </label>
                        <label class="flex items-start p-2.5 border border-amber-200 bg-amber-50/50 rounded-lg cursor-pointer hover:bg-amber-50 transition">
                            <input type="radio" name="cancel_target" value="pnl" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                            <div class="ml-2 text-xs">
                                <span class="font-bold text-amber-900 block">Chỉnh lại P&L</span>
                                <span class="text-amber-700 text-[11px] block mt-0.5">Mở lại bảng P&L & chi phí để Sales chỉnh sửa và gửi duyệt lại.</span>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Lý do trả về (bắt buộc):</label>
                    <textarea name="rejection_note" required rows="3"
                        class="w-full border-gray-300 rounded-lg text-xs focus:ring-red-500 focus:border-red-500"
                        placeholder="Ví dụ: Điều khoản thanh toán chưa hợp lý, cần bổ sung UNC hoặc làm lại P&L..."></textarea>
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closeAdminRejectModal()"
                        class="px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-800">Hủy</button>
                    <button type="submit"
                        class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 text-sm font-bold shadow-sm">Xác nhận trả về</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Notify Sales Modal for Item -->
    <div id="notifySalesModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex justify-between items-center mb-3">
                <h3 class="text-base font-bold text-gray-800">
                    <i class="fas fa-bell text-amber-500 mr-1.5"></i>Báo Sales về sản phẩm <span id="notifyPartNumber" class="text-red-600"></span>
                </h3>
                <button type="button" onclick="closeNotifySalesModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>
            <form id="notifySalesForm" method="POST">
                @csrf
                <div class="mb-4">
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Nội dung thông báo cho Sales phụ trách:</label>
                    <textarea name="message" id="notifySalesMessage" required rows="4"
                        class="w-full border-gray-300 rounded-lg text-xs focus:ring-amber-500 focus:border-amber-500 p-2.5"
                        placeholder="Ví dụ: Hàng này bên hãng đã hết / NCC báo giá mới, nhờ Sales làm việc lại với khách hàng nhé..."></textarea>
                    <p class="text-[11px] text-gray-500 mt-1.5">
                        <i class="fas fa-info-circle mr-1 text-gray-400"></i>Sales tạo PR sẽ nhận được thông báo chuông kèm liên kết đến đơn hàng SO.
                    </p>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="closeNotifySalesModal()"
                        class="px-3 py-1.5 text-xs font-semibold text-gray-600 hover:text-gray-800">Hủy</button>
                    <button type="submit"
                        class="px-4 py-1.5 bg-amber-600 text-white rounded-lg hover:bg-amber-700 text-xs font-bold shadow-sm">
                        <i class="fas fa-paper-plane mr-1"></i> Gửi thông báo
                    </button>
                </div>
            </form>
        </div>
    </div>

    @push('scripts')
        <script>
            function toggleDetails(id) {
                const row = document.getElementById('details-' + id);
                row.classList.toggle('hidden');
            }

            function showRejectModal(id, code) {
                document.getElementById('rejectPrCode').innerText = '#' + code;
                document.getElementById('rejectForm').action = `/purchase-requests/${id}/verify`;
                document.getElementById('rejectModal').classList.remove('hidden');
            }

            function closeRejectModal() {
                document.getElementById('rejectModal').classList.add('hidden');
            }

            function showAdminRejectModal(id, code, saleId) {
                document.getElementById('adminRejectPrCode').innerText = '#' + code;
                document.getElementById('adminRejectForm').action = `/sales/${saleId}/order-request/${id}/admin-reject`;
                document.getElementById('adminRejectModal').classList.remove('hidden');
            }

            function closeAdminRejectModal() {
                document.getElementById('adminRejectModal').classList.add('hidden');
            }

            function showNoteModal(el, code, note) {
                let id = el;
                if (typeof el === 'object' && el !== null) {
                    id = el.getAttribute('data-id');
                    code = el.getAttribute('data-code');
                    note = el.getAttribute('data-note') || '';
                }
                document.getElementById('notePrCode').innerText = '#' + (code || '');
                document.getElementById('noteTextarea').value = note || '';
                document.getElementById('noteForm').action = `/purchase-requests/${id}/update-note`;
                document.getElementById('noteModal').classList.remove('hidden');
            }

            function closeNoteModal() {
                document.getElementById('noteModal').classList.add('hidden');
            }

            function showNotifySalesModal(el, partNumber, reason) {
                let itemId = el;
                if (typeof el === 'object' && el !== null) {
                    itemId = el.getAttribute('data-id');
                    partNumber = el.getAttribute('data-part-number') || '';
                    reason = el.getAttribute('data-reason') || '';
                }
                document.getElementById('notifyPartNumber').innerText = partNumber;
                let defaultMsg = `Sản phẩm "${partNumber}" không thể đặt hàng được.`;
                if (reason) {
                    defaultMsg = `Sản phẩm "${partNumber}" đã bị hủy ở bước gom đơn đặt hàng. Lý do: "${reason}". Vui lòng kiểm tra và hỗ trợ cập nhật lại đơn hàng SO.`;
                }
                document.getElementById('notifySalesMessage').value = defaultMsg;
                document.getElementById('notifySalesForm').action = `/purchase-requests/items/${itemId}/notify-sales`;
                document.getElementById('notifySalesModal').classList.remove('hidden');
            }

            function closeNotifySalesModal() {
                document.getElementById('notifySalesModal').classList.add('hidden');
            }
        </script>
    @endpush

<form id="approvePrForm" method="POST" class="hidden">
    @csrf
    <input type="hidden" name="action" value="approve">
    <input type="hidden" name="representative_user_id">
    <input type="hidden" name="representative_name">
</form>
<form id="editEuForm" method="POST" class="hidden">
    @csrf
    <input type="hidden" name="eu_name"><input type="hidden" name="eu_mst"><input type="hidden" name="eu_address">
</form>
<script>
    const PO_TEAM_USERS = @js(($poTeamUsers ?? collect())->map(fn ($u) => ['id' => (string) $u->id, 'name' => $u->name])->values());
    function openApprovePrModal(actionUrl, prCode, includeVerifyAction, curUserId, curName) {
        const esc = (s) => String(s || '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
        const opts = ['<option value="">-- Không chỉ định / Chọn sau --</option>']
            .concat(PO_TEAM_USERS.map(u => `<option value="${u.id}" ${String(curUserId) === u.id ? 'selected' : ''}>${esc(u.name)}</option>`))
            .concat([`<option value="other" ${(!curUserId && curName) ? 'selected' : ''}>Other (Khác - nhập tên)</option>`])
            .join('');
        const showOther = (!curUserId && curName) ? '' : 'hidden';
        Swal.fire({
            title: `Duyệt PR ${esc(prCode)}`,
            html: `<div class="text-left space-y-3">`
                + `<label class="block text-xs font-semibold text-gray-700">Người đại diện xử lý (PO Team)</label>`
                + `<select id="pr_rep_select" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">${opts}</select>`
                + `<div id="pr_rep_other_wrap" class="${showOther}">`
                + `<input id="pr_rep_other_input" type="text" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Nhập tên người đại diện khác..." value="${esc((!curUserId && curName) ? curName : '')}">`
                + `</div></div>`,
            showCancelButton: true,
            confirmButtonText: 'Xác nhận duyệt',
            cancelButtonText: 'Hủy',
            didOpen: () => {
                const sel = document.getElementById('pr_rep_select');
                const wrap = document.getElementById('pr_rep_other_wrap');
                sel.addEventListener('change', () => wrap.classList.toggle('hidden', sel.value !== 'other'));
            },
            preConfirm: () => {
                const sel = document.getElementById('pr_rep_select').value;
                const other = document.getElementById('pr_rep_other_input').value.trim();
                if (sel === 'other' && !other) {
                    Swal.showValidationMessage('Vui lòng nhập tên người đại diện khác');
                    return false;
                }
                return { repUserId: sel, repName: other };
            }
        }).then((r) => {
            if (!r.isConfirmed) return;
            const form = document.getElementById('approvePrForm');
            form.action = actionUrl;
            const actionInput = form.querySelector('[name=action]');
            actionInput.disabled = !includeVerifyAction;
            form.querySelector('[name=representative_user_id]').value = r.value.repUserId;
            form.querySelector('[name=representative_name]').value = r.value.repName;
            form.submit();
        });
    }
</script>
<script>
    function openEditEuModal(prId, name, mst, address) {
        const esc = (s) => String(s || '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
        Swal.fire({
            title: 'Sửa thông tin End-User (EU)',
            html: '<p class="text-xs text-gray-500 mb-2">Áp dụng cho mọi dòng yêu cầu đặt hàng của đơn và đồng bộ về Đơn hàng bán.</p>'
                + '<input id="eu_f_name" class="swal2-input" placeholder="Tên End-User (tiếng Anh) *" value="' + esc(name) + '">'
                + '<input id="eu_f_mst" class="swal2-input" placeholder="MST" value="' + esc(mst) + '">'
                + '<input id="eu_f_address" class="swal2-input" placeholder="Địa chỉ" value="' + esc(address) + '">',
            showCancelButton: true,
            confirmButtonText: 'Lưu & đồng bộ',
            cancelButtonText: 'Hủy',
            preConfirm: () => {
                const v = { eu_name: document.getElementById('eu_f_name').value.trim(), eu_mst: document.getElementById('eu_f_mst').value.trim(), eu_address: document.getElementById('eu_f_address').value.trim() };
                if (!v.eu_name) { Swal.showValidationMessage('Vui lòng nhập Tên End-User'); return false; }
                return v;
            }
        }).then((r) => {
            if (!r.isConfirmed) return;
            const form = document.getElementById('editEuForm');
            form.action = @js(route('purchase-requests.update-eu', ['id' => '__ID__'])).replace('__ID__', prId);
            form.querySelector('[name=eu_name]').value = r.value.eu_name;
            form.querySelector('[name=eu_mst]').value = r.value.eu_mst;
            form.querySelector('[name=eu_address]').value = r.value.eu_address;
            form.submit();
        });
    }
</script>
@endsection

@push('scripts')
    @include('purchasing.partials.keep-position')
@endpush
