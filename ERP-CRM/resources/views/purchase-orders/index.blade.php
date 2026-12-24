@extends('layouts.app')

@section('title', 'Đơn mua hàng')
@section('page-title', 'Quản lý đơn mua hàng (PO)')

@section('content')
<div class="space-y-6">
    <!-- Stats -->
    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
        <div class="bg-white rounded-lg shadow p-4">
            <p class="text-sm text-gray-500">Chờ đặt</p>
            <p class="text-2xl font-bold text-yellow-600">{{ $stats['pending'] }}</p>
        </div>
        <div class="bg-white rounded-lg shadow p-4">
            <p class="text-sm text-gray-500">Đã đặt</p>
            <p class="text-2xl font-bold text-blue-600">{{ $stats['sent'] }}</p>
        </div>
        <div class="bg-white rounded-lg shadow p-4">
            <p class="text-sm text-gray-500">Đã về – đủ hàng</p>
            <p class="text-2xl font-bold text-green-600">{{ $stats['received'] }}</p>
        </div>
    </div>
    @include('purchase-orders.partials.value-totals', [
        'values' => $stats['values'],
        'note' => 'Theo các PO đang lọc, không gồm PO đã hủy',
    ])

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-gray-600">Quản lý đơn đặt hàng gửi cho nhà cung cấp</p>
        </div>
        <div class="flex space-x-2">
            @canany(['create_purchase_orders', 'edit_purchase_orders'])
            <button type="button" onclick="document.getElementById('bulk-import-serial-file').click()"
                class="inline-flex items-center px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-colors">
                <i class="fas fa-file-upload mr-2"></i> Import Serial Excel
            </button>
            <form id="bulk-import-serial-form" action="{{ route('purchase-orders.import-serials-bulk') }}" method="POST" enctype="multipart/form-data" class="hidden">
                @csrf
                <input type="file" id="bulk-import-serial-file" name="serial_file" accept=".xlsx,.xls,.csv" onchange="this.form.submit()">
            </form>
            @endcanany
            @canany(['create_purchase_orders', 'edit_purchase_orders', 'view_purchase_orders'])
            <a href="{{ route('purchase-orders.import-serials-template') }}"
                class="inline-flex items-center px-4 py-2 bg-amber-500 text-white rounded-lg hover:bg-amber-600 transition-colors">
                <i class="fas fa-file-download mr-2"></i> Tải mẫu Import Serial
            </a>
            @endcanany
            @can('export_purchase_orders')
            <a href="{{ route('purchase-orders.export', request()->query()) }}" class="inline-flex items-center px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-emerald-600">
                <i class="fas fa-file-excel mr-2"></i> Xuất Excel
            </a>
            @endcan
            @canany(['create_purchase_orders', 'create'])
            <a href="{{ route('purchase-orders.create') }}" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors text-sm shadow">
                <i class="fas fa-plus mr-2"></i> Tạo PO
            </a>
            @endcanany
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-lg shadow p-4 border-b border-gray-200 bg-gray-50">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Mã PO, S/N, EU, SI, mã SO, Part Number... (PO - EU)" title="Tìm cả PO đang xử lý và đã xử lý. Nhập &quot;Số PO - EU&quot; để tra luồng Newbuy." 
                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500">
            <select name="status" onchange="this.form.submit()" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                <option value="">-- Tất cả trạng thái --</option>
                <option value="draft" {{ request('status') == 'draft' ? 'selected' : '' }}>Chờ đặt</option>
                <option value="pending_approval" {{ request('status') == 'pending_approval' ? 'selected' : '' }}>Chờ duyệt</option>
                <option value="hold" {{ request('status') == 'hold' ? 'selected' : '' }}>Đang Hold</option>
                <option value="approved" {{ request('status') == 'approved' ? 'selected' : '' }}>Đã đặt</option>
                <option value="sent" {{ request('status') == 'sent' ? 'selected' : '' }}>Đã gửi hãng</option>
                <option value="confirmed" {{ request('status') == 'confirmed' ? 'selected' : '' }}>Hãng xác nhận</option>
                <option value="shipping" {{ request('status') == 'shipping' ? 'selected' : '' }}>Đang về</option>
                <option value="partial_received" {{ request('status') == 'partial_received' ? 'selected' : '' }}>Về một phần</option>
                <option value="received" {{ request('status') == 'received' ? 'selected' : '' }}>Đã về – đủ hàng</option>
                <option value="cancelled" {{ request('status') == 'cancelled' ? 'selected' : '' }}>Đã hủy</option>

            </select>
            <select name="supplier_id" onchange="this.form.submit()" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                <option value="">-- Tất cả NCC --</option>
                @foreach($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" {{ request('supplier_id') == $supplier->id ? 'selected' : '' }}>{{ $supplier->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-colors">
                <i class="fas fa-search mr-2"></i> Lọc
            </button>
        </form>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-lg shadow overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full divide-y divide-gray-200 table-auto" style="min-width: 1600px;" data-module="purchase-orders" data-filter-mode="server">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="code" data-col-title="Mã PO">Mã PO</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="so_code" data-col-title="Mã SO">Mã SO</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="deal_type" data-col-title="Phân loại SP">Phân loại SP</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="partner" data-col-title="Partner">Partner</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="end_user" data-col-title="End user">End user</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="cpq" data-col-title="CPQ">CPQ</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="salesperson" data-col-title="Người tạo (Sales)">Người tạo (Sales)</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="order_date" data-col-title="Ngày đặt hàng" data-col-type="date">Ngày đặt hàng</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="expected_delivery" data-col-title="Ngày dự kiến hàng về kho" data-col-type="date">Ngày dự kiến hàng về kho</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="manufacturer_release_date" data-col-title="Shipment date" data-col-type="date">Shipment date</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="total" data-col-title="Tổng tiền" data-col-type="number">Tổng tiền</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase whitespace-nowrap" data-col="status" data-col-title="Trạng thái">Trạng thái</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase whitespace-nowrap no-filter no-sort">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($orders as $order)
                    @php
                        // Calculate order duration and status
                        $orderDate = $order->order_date;
                        $daysElapsed = $orderDate->diffInDays(now());
                        $weeksElapsed = floor($daysElapsed / 7);
                        
                        // Expected arrival: 4-6 weeks if not set
                        $expectedMinDate = $orderDate->copy()->addWeeks(4);
                        $expectedMaxDate = $orderDate->copy()->addWeeks(6);
                        
                        // Status indicators
                        $isOverdue = $order->expected_delivery && now()->startOfDay()->gt($order->expected_delivery) && $order->status !== 'received' && $order->status !== 'cancelled';
                        $isNearDelivery = $order->expected_delivery && now()->startOfDay()->diffInDays($order->expected_delivery, false) <= 7 && now()->startOfDay()->diffInDays($order->expected_delivery, false) >= 0 && $order->status !== 'received' && $order->status !== 'cancelled';
                        $isLongWaiting = $daysElapsed > 42 && $order->status !== 'received' && $order->status !== 'cancelled';
                        
                        // Row class
                        $rowClass = $isOverdue ? 'bg-red-50 hover:bg-red-100' : ($isLongWaiting ? 'bg-orange-50 hover:bg-orange-100' : ($isNearDelivery ? 'bg-green-50 hover:bg-green-100' : 'hover:bg-gray-50'));
                    @endphp
                    <tr class="{{ $rowClass }}">
                        <td class="px-4 py-3 font-medium text-primary whitespace-nowrap">
                            <a href="{{ route('purchase-orders.show', $order) }}" class="hover:underline">{{ $order->code }}</a>
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 whitespace-nowrap">
                            {{-- BS 13: PO Team mở SO liên kết (quyền xem kiểm tra ở SalePolicy::view) --}}
                            @forelse($order->linked_sales as $linkedSale)
                                <a href="{{ route('sales.show', $linkedSale->id) }}" target="_blank" class="text-blue-600 hover:underline">{{ $linkedSale->code }}</a>@if(!$loop->last), @endif
                            @empty
                                N/A
                            @endforelse
                        </td>
                        <td class="px-4 py-3 text-sm whitespace-nowrap">
                            <div class="flex flex-wrap gap-1">
                                @forelse($order->linked_deal_item_types as $dealType)
                                    {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($dealType) !!}
                                @empty
                                    <span class="text-gray-400 text-xs">-</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 max-w-xs truncate" title="{{ $order->linked_partner_names }}">
                            {{ $order->linked_partner_names }}
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 max-w-xs truncate" title="{{ $order->linked_end_user_names }}">
                            {{ $order->linked_end_user_names }}
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 whitespace-nowrap">
                            {{ $order->cpq_number }}
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 whitespace-nowrap">
                            {{ $order->linked_salesperson_names }}
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 whitespace-nowrap">{{ $order->order_date->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 w-40 min-w-[150px]">
                            <input type="date" 
                                value="{{ $order->expected_delivery ? $order->expected_delivery->format('Y-m-d') : '' }}"
                                {{ in_array($order->status, ['received', 'cancelled']) ? 'disabled' : '' }}
                                class="w-full text-xs border border-gray-300 rounded px-2 py-1 focus:ring-blue-500 focus:border-blue-500 bg-transparent update-expected-delivery disabled:bg-gray-100 disabled:text-gray-500"
                                data-id="{{ $order->id }}">
                        </td>
                        <td class="px-4 py-3 w-40 min-w-[150px]">
                            <input type="date" 
                                value="{{ $order->manufacturer_release_date ? $order->manufacturer_release_date->format('Y-m-d') : '' }}"
                                {{ in_array($order->status, ['received', 'cancelled']) ? 'disabled' : '' }}
                                class="w-full text-xs border border-gray-300 rounded px-2 py-1 focus:ring-blue-500 focus:border-blue-500 bg-transparent update-manufacturer-release-date disabled:bg-gray-100 disabled:text-gray-500"
                                data-id="{{ $order->id }}">
                        </td>
                        <td class="px-4 py-3 text-right font-medium">
                            @php 
                                $poValue = $order->valueAmounts();
                                $val = $poValue['is_vnd'] ? $poValue['vnd'] : ($order->total_foreign ?? ($order->exchange_rate > 1 ? $order->total / $order->exchange_rate : $order->total));
                                $decimals = $poValue['is_vnd'] || floor($val) == $val ? 0 : ($order->currency->decimal_places ?? 2);
                            @endphp
                            @if($poValue['is_vnd'])
                                <div class="text-gray-900 font-semibold">{{ number_format($val, 0, ',', '.') }}đ</div>
                            @else
                                <div class="text-gray-900 font-semibold">${{ number_format($val, $decimals) }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @php
                                $statuses = [
                                    'pending' => 'Chờ đặt', 
                                    'approved' => 'Đã đặt', 
                                    'shipping' => 'Đang về', 
                                    'received' => 'Đã về – đủ hàng'
                                ];
                                $currentKey = 'pending';
                                if (in_array($order->status, ['draft', 'pending_approval'])) $currentKey = 'pending';
                                elseif ($order->status == 'approved') $currentKey = 'approved';
                                elseif (in_array($order->status, ['shipping', 'partial_received'])) $currentKey = 'shipping';
                                elseif ($order->status == 'received') $currentKey = 'received';
                                elseif ($order->status == 'cancelled') $currentKey = 'cancelled';
                                
                                $currentIndex = array_search($currentKey, array_keys($statuses));
                                if ($currentIndex === false && $order->status !== 'cancelled') $currentIndex = 0;
                            @endphp

                            @if($order->status === 'cancelled')
                                <div class="text-center">
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-red-100 text-red-700 uppercase">
                                        <i class="fas fa-times-circle mr-1"></i>Hủy đơn
                                    </span>
                                </div>
                            @else
                                <div class="flex items-center justify-center mb-1">
                                    @foreach($statuses as $key => $label)
                                        @php $idx = array_search($key, array_keys($statuses)); @endphp
                                        <div class="flex items-center">
                                            <div class="w-3 h-3 rounded-full {{ $idx <= $currentIndex ? ($order->is_hold && $idx == $currentIndex ? 'bg-orange-500 animate-pulse ring-2 ring-orange-200' : 'bg-primary shadow-sm') : 'bg-gray-200' }}" 
                                                title="{{ $label }}"></div>
                                            @if(!$loop->last)
                                                <div class="w-4 h-0.5 {{ $idx < $currentIndex ? 'bg-primary' : 'bg-gray-100' }}"></div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                                <div class="text-center">
                                    @if($order->is_hold)
                                        <span class="text-[10px] font-bold text-orange-600 uppercase tracking-tighter animate-pulse flex items-center justify-center">
                                            <i class="fas fa-pause-circle mr-1"></i>HOLD
                                        </span>
                                    @elseif($order->status == 'pending_approval')
                                        <span class="text-[10px] font-bold text-yellow-600 uppercase tracking-tighter flex items-center justify-center">
                                            <i class="fas fa-hourglass-half mr-1"></i>Chờ duyệt
                                        </span>
                                    @else
                                        <span class="text-[10px] font-bold {{ $currentIndex == 0 ? 'text-yellow-600' : ($currentIndex == 1 ? 'text-blue-600' : ($currentIndex == 2 ? 'text-purple-600' : 'text-green-600')) }} uppercase tracking-tighter">
                                            {{ $order->status_label }}
                                        </span>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex items-center justify-center space-x-1">
                                <a href="{{ route('purchase-orders.show', $order) }}" class="inline-flex items-center justify-center w-8 h-8 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200 transition-all" title="Xem">
                                    <i class="fas fa-eye"></i>
                                </a>

                                @can('update', $order)
                                    @if($order->canEdit())
                                        <a href="{{ route('purchase-orders.edit', $order) }}" class="inline-flex items-center justify-center w-8 h-8 bg-yellow-100 text-yellow-600 rounded-lg hover:bg-yellow-200 transition-all" title="Sửa">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    @endif

                                    @if($order->canSubmitApproval())
                                        <form action="{{ route('purchase-orders.submit-approval', $order) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="inline-flex items-center justify-center w-8 h-8 bg-orange-100 text-orange-600 rounded-lg hover:bg-orange-200 transition-all" title="Gửi yêu cầu duyệt">
                                                <i class="fas fa-paper-plane"></i>
                                            </button>
                                        </form>
                                    @endif
                                @endcan

                                @can('approve', $order)
                                    @if($order->canApproveOrReject())
                                        <form action="{{ route('purchase-orders.approve', $order) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="inline-flex items-center justify-center w-8 h-8 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-all shadow-sm hover:shadow-md transform hover:scale-110" title="Duyệt: Xác nhận Đã đặt">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </form>
                                        <form action="{{ route('purchase-orders.reject', $order) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" onclick="return confirm('Từ chối đơn hàng này?')" class="inline-flex items-center justify-center w-8 h-8 bg-red-500 text-white rounded-lg hover:bg-red-600 transition-all shadow-sm hover:shadow-md transform hover:scale-110" title="Từ chối">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </form>
                                    @endif
                                @endcan

                                @can('update', $order)
                                    @if($order->canReturnToNeedsOrdering())
                                        <form action="{{ route('purchase-orders.return-to-needs-ordering', $order) }}" method="POST" class="inline" id="return-needs-ordering-form-{{ $order->id }}">
                                            @csrf
                                            <input type="hidden" name="reason" id="return_needs_ordering_reason_{{ $order->id }}">
                                            <button type="button"
                                                onclick="const r = prompt('Trả PO này về Gom đơn (Cần đặt hàng)?\nPO sẽ bị hủy, các sản phẩm quay lại danh sách Gom đơn để PO team gom lại. KHÔNG trả về Sales.\n\nNhập lý do (có thể bỏ trống):', 'Tick nhầm SO / tạo nhầm PO'); if (r !== null) { document.getElementById('return_needs_ordering_reason_{{ $order->id }}').value = r; document.getElementById('return-needs-ordering-form-{{ $order->id }}').submit(); }"
                                                class="inline-flex items-center justify-center w-8 h-8 bg-amber-500 text-white rounded-lg hover:bg-amber-600 transition-all shadow-sm hover:shadow-md transform hover:scale-110"
                                                title="Trả về Gom đơn (dùng khi PO team tick nhầm SO / tạo nhầm PO)">
                                                <i class="fas fa-undo-alt"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if($order->canShip())
                                        <form action="{{ route('purchase-orders.ship', $order) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="inline-flex items-center justify-center w-8 h-8 bg-purple-500 text-white rounded-lg hover:bg-purple-600 transition-all shadow-sm hover:shadow-md transform hover:scale-110" title="Chuyển sang Đang về">
                                                <i class="fas fa-truck-moving"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if($order->canConfirmReceived())
                                        <form action="{{ route('purchase-orders.confirm-received', $order) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" onclick="return confirm('Xác nhận nhận hàng cho tất cả sản phẩm đang ở trạng thái Đang về?')"
                                                class="inline-flex items-center justify-center w-8 h-8 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-all shadow-sm hover:shadow-md transform hover:scale-110" title="Xác nhận nhận hàng (các SP đang về)">
                                                <i class="fas fa-box-open"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if($order->canReceiveAll())
                                        <form action="{{ route('purchase-orders.receive-all', $order) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" onclick="return confirm('Xác nhận Đã về (Nhận hết tất cả sản phẩm còn lại của PO này)?')"
                                                class="inline-flex items-center justify-center w-8 h-8 bg-teal-500 text-white rounded-lg hover:bg-teal-600 transition-all shadow-sm hover:shadow-md transform hover:scale-110" title="Xác nhận Đã về (Nhận hết)">
                                                <i class="fas fa-check-double"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if($order->holdReturnsToSales() && !$order->is_hold)
                                        <a href="{{ route('purchase-orders.show', $order) }}?hold=1"
                                            class="inline-flex items-center justify-center w-8 h-8 bg-orange-500 text-white rounded-lg hover:bg-orange-600 transition-all shadow-sm transform hover:scale-110" title="Hold, trả về Sales chỉnh sửa (giữ PO)">
                                            <i class="fas fa-pause"></i>
                                        </a>
                                    @elseif($order->canToggleHold())
                                        <form action="{{ route('purchase-orders.toggle-hold', $order) }}" method="POST" class="inline" id="hold-form-{{ $order->id }}">
                                            @csrf
                                            <input type="hidden" name="hold_reason" id="hold_reason_{{ $order->id }}">
                                            @if($order->is_hold)
                                                <button type="submit" class="inline-flex items-center justify-center w-8 h-8 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition-all shadow-sm transform hover:scale-110" title="Gỡ Hold">
                                                    <i class="fas fa-play"></i>
                                                </button>
                                            @else
                                                <button type="button" onclick="const reason = prompt('Nhập lý do Hold đơn hàng:'); if(reason !== null) { document.getElementById('hold_reason_{{ $order->id }}').value = reason; document.getElementById('hold-form-{{ $order->id }}').submit(); }"
                                                    class="inline-flex items-center justify-center w-8 h-8 bg-orange-500 text-white rounded-lg hover:bg-orange-600 transition-all shadow-sm transform hover:scale-110" title="Hold đơn hàng">
                                                    <i class="fas fa-pause"></i>
                                                </button>
                                            @endif
                                        </form>
                                    @endif

                                    @if($order->canBeCancelled() && !$order->holdReplacesCancel())
                                        <form action="{{ route('purchase-orders.cancel', $order) }}" method="POST" class="inline delete-form">
                                            @csrf
                                            <input type="hidden" name="reason" value="">
                                            <button type="button" class="inline-flex items-center justify-center w-8 h-8 bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200 transition-all"
                                                title="Hủy đơn đặt hàng với hãng & hoàn trả về Sales"
                                                onclick="confirmCancelPo(this.parentElement)">
                                                <i class="fas fa-ban"></i>
                                            </button>
                                        </form>
                                    @endif
                                @endcan

                                @can('delete', $order)
                                    <form action="{{ route('purchase-orders.destroy', $order) }}" method="POST" class="inline delete-form">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button" class="inline-flex items-center justify-center w-8 h-8 bg-red-100 text-red-600 rounded-lg hover:bg-red-200 transition-all"
                                            title="Xóa đơn đặt hàng (kèm Nhập kho, Tồn kho, Xuất kho, Hóa đơn)"
                                            onclick="confirmDelete(this.parentElement, 'đơn đặt hàng và toàn bộ dữ liệu liên quan (Nhập kho, Tồn kho, Xuất kho, Hóa đơn)')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="13" class="px-4 py-8 text-center text-gray-500">Chưa có đơn mua hàng nào</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t">
            {{ $orders->links() }}
        </div>
    </div>
</div>
@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        let activeRequests = {};
        let debounceTimers = {};
        
        function saveDate(input) {
            const poId = input.dataset.id;
            const date = input.value;
            const originalValue = input.defaultValue;
            
            // If the value hasn't changed from the last saved default value, do nothing
            if (date === originalValue) {
                return;
            }
            
            const isReleaseDate = input.classList.contains('update-manufacturer-release-date');
            const url = isReleaseDate 
                ? `/purchase-orders/${poId}/update-manufacturer-release-date` 
                : `/purchase-orders/${poId}/update-expected-delivery`;
            
            const bodyData = isReleaseDate 
                ? { manufacturer_release_date: date } 
                : { expected_delivery: date };
                
            const successMsg = isReleaseDate 
                ? 'Cập nhật Shipment date thành công' 
                : 'Cập nhật ngày dự kiến hàng về kho thành công';
                
            const errorMsg = isReleaseDate 
                ? 'Có lỗi xảy ra khi cập nhật Shipment date' 
                : 'Có lỗi xảy ra khi cập nhật ngày dự kiến hàng về kho';

            // We need a unique key for activeRequests and debounceTimers to avoid collisions
            const requestKey = `${poId}_${isReleaseDate ? 'release' : 'delivery'}`;
            
            // Clear any pending debounce timer for this key
            if (debounceTimers[requestKey]) {
                clearTimeout(debounceTimers[requestKey]);
                delete debounceTimers[requestKey];
            }
            
            // Abort any ongoing fetch request for this key
            if (activeRequests[requestKey]) {
                activeRequests[requestKey].abort();
            }
            
            // Create a new AbortController for this request
            const controller = new AbortController();
            activeRequests[requestKey] = controller;
            
            // Show loading state (opacity) without disabling, so it doesn't lose focus
            input.classList.add('opacity-50');
            
            fetch(url, {
                method: 'POST',
                signal: controller.signal,
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify(bodyData)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    input.defaultValue = date;
                    if (window.Toast) {
                        Toast.fire({
                            icon: 'success',
                            title: successMsg
                        });
                    }
                } else {
                    alert(errorMsg);
                    input.value = originalValue;
                }
            })
            .catch(error => {
                if (error.name === 'AbortError') {
                    return; // Request was aborted, do nothing
                }
                console.error('Error:', error);
                alert(errorMsg);
                input.value = originalValue;
            })
            .finally(() => {
                if (activeRequests[requestKey] === controller) {
                    input.classList.remove('opacity-50');
                    delete activeRequests[requestKey];
                }
            });
        }
        
        // Gắn ở document: bảng lọc theo cột tải lại dòng bằng AJAX, input mới vẫn lưu được
        const isDateInput = el => el.matches && el.matches('.update-expected-delivery, .update-manufacturer-release-date');

        // When the user leaves the input (blur), save immediately
        document.addEventListener('focusout', function(e) {
            if (isDateInput(e.target)) saveDate(e.target);
        });

        // Save immediately on pressing Enter
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && isDateInput(e.target)) {
                e.target.blur(); // Triggers blur which will save immediately
            }
        });
    });
</script>
@endpush
@endsection
