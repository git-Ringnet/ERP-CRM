@extends('layouts.app')

@section('title', 'Chi tiết phiếu xuất')
@section('page-title', 'Chi tiết Phiếu Xuất Kho')

@section('content')
<div class="bg-white rounded-lg shadow-sm">
    <div class="p-4 border-b border-gray-200 flex justify-between items-center">
        <h2 class="text-lg font-semibold text-gray-800">{{ $export->code }}</h2>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('exports.export-excel', $export) }}" class="inline-flex items-center px-4 py-2 bg-green-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-green-700 active:bg-green-900 focus:outline-none focus:border-green-900 focus:ring ring-green-300 disabled:opacity-25 transition ease-in-out duration-150">
                <i class="fas fa-file-excel mr-2"></i> Xuất Excel
            </a>
            <a href="{{ route('exports.delivery-note', $export) }}" target="_blank" class="inline-flex items-center px-4 py-2 bg-teal-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-teal-700 transition ease-in-out duration-150">
                <i class="fas fa-print mr-2"></i> In biên bản giao hàng
            </a>
            @if($export->status === 'draft')
                <form action="{{ route('exports.request-export', $export) }}" method="POST" class="inline">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 text-sm text-white bg-green-600 rounded-lg hover:bg-green-700">
                        <i class="fas fa-file-export mr-1"></i>Yêu cầu xuất kho
                    </button>
                </form>
            @endif

            {{-- Cùng các nút với danh sách phiếu xuất --}}
            @if($export->status === 'pending')
                <a href="{{ route('exports.edit', $export) }}"
                   class="px-3 py-1.5 text-sm text-white bg-blue-500 rounded-lg hover:bg-blue-600">
                    <i class="fas fa-edit mr-1"></i>Chỉnh sửa
                </a>
                <button onclick="confirmApprove('{{ route('exports.approve', $export) }}', 'phiếu xuất kho')"
                        class="px-3 py-1.5 text-sm text-white bg-green-500 hover:bg-green-600 rounded-lg">
                    <i class="fas fa-check mr-1"></i>Duyệt xuất kho
                </button>
                <button onclick="confirmReject('{{ route('exports.reject', $export) }}', 'phiếu xuất kho')"
                        class="px-3 py-1.5 text-sm text-white bg-red-500 hover:bg-red-600 rounded-lg">
                    <i class="fas fa-times mr-1"></i>Từ chối
                </button>
            @elseif($export->status === 'rejected')
                <form action="{{ route('exports.destroy', $export) }}" method="POST" class="inline">
                    @csrf
                    @method('DELETE')
                    <button type="button" onclick="confirmDelete(this.form, 'phiếu xuất kho {{ $export->code }}')"
                            class="px-3 py-1.5 text-sm text-white bg-red-500 hover:bg-red-600 rounded-lg">
                        <i class="fas fa-trash mr-1"></i>Xóa
                    </button>
                </form>
            @endif

            @php
                $user = auth()->user();
                $isAdmin = $user && (
                    $user->hasAnyRole(['super_admin', 'admin', 'purchase_manager'])
                    || $user->can('approve_exports')
                );
                $isAccountant = $user && $user->hasRole('accountant');
            @endphp

            @if($export->status === 'pending_admin' && $isAdmin)
                <button onclick="confirmApprove('{{ route('exports.admin-approve', $export) }}', 'phiếu đề xuất xuất kho')"
                        class="px-3 py-1.5 text-sm text-white bg-green-500 hover:bg-green-600 rounded-lg">
                    <i class="fas fa-check mr-1"></i>Duyệt xuất kho
                </button>
                <button onclick="confirmReject('{{ route('exports.admin-reject', $export) }}', 'phiếu đề xuất xuất kho')"
                        class="px-3 py-1.5 text-sm text-white bg-red-500 hover:bg-red-600 rounded-lg">
                    <i class="fas fa-times mr-1"></i>Từ chối
                </button>
            @endif

            @if($export->status === 'pending_invoice' && ($isAccountant || $user->hasRole('super_admin')))
                <button onclick="confirmApprove('{{ route('exports.approve', $export) }}', 'phiếu xuất kho')"
                        class="px-3 py-1.5 text-sm text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg">
                    <i class="fas fa-truck mr-1"></i>Xác nhận giao hàng & Trừ kho
                </button>
            @endif
            @if($export->status === 'completed' && \App\Http\Controllers\ExportController::canDeleteCompletedExport($user))
                <form action="{{ route('exports.destroy', $export) }}" method="POST" class="inline">
                    @csrf
                    @method('DELETE')
                    <button type="button"
                            onclick="confirmDelete(this.form, 'phiếu xuất đã duyệt {{ $export->code }} (hoàn tồn kho, trả S/N về kho)')"
                            class="px-3 py-1.5 text-sm text-white bg-red-500 hover:bg-red-600 rounded-lg">
                        <i class="fas fa-trash mr-1"></i>Xóa phiếu đã duyệt
                    </button>
                </form>
            @endif
            <a href="{{ \App\Helpers\ListUrl::previousOr('exports.index') }}"
               class="px-3 py-1.5 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">
                <i class="fas fa-arrow-left mr-1"></i>Quay lại
            </a>
        </div>
    </div>
    
    <div class="p-4">
        <!-- Status Badges -->
        <div class="mb-4 flex flex-wrap gap-2">
            <span class="px-3 py-1 text-sm font-semibold rounded-full bg-orange-100 text-orange-800">
                <i class="fas fa-arrow-up mr-1"></i>Xuất kho
            </span>
            @if($export->status === 'pending')
                <span class="px-3 py-1 text-sm font-semibold rounded-full bg-indigo-100 text-indigo-800">Sẵn sàng xuất kho (Chờ kho duyệt)</span>
            @elseif($export->status === 'draft')
                <span class="px-3 py-1 text-sm font-semibold rounded-full bg-gray-100 text-gray-800">Bản nháp</span>
            @elseif($export->status === 'pending_admin')
                <span class="px-3 py-1 text-sm font-semibold rounded-full bg-yellow-100 text-yellow-800">Chờ Admin duyệt xuất (Kho chuẩn bị hàng)</span>
            @elseif($export->status === 'pending_invoice')
                <span class="px-3 py-1 text-sm font-semibold rounded-full bg-orange-100 text-orange-800">Chờ KT xuất hóa đơn</span>
            @elseif($export->status === 'rejected')
                <span class="px-3 py-1 text-sm font-semibold rounded-full bg-red-100 text-red-800">Đã từ chối</span>
            @else
                @if($linkedSale && $linkedSale->delivery_date)
                    <span class="px-3 py-1 text-sm font-semibold rounded-full bg-green-100 text-green-800">Hoàn thành (Đã giao hàng & trừ kho)</span>
                @else
                    <span class="px-3 py-1 text-sm font-semibold rounded-full bg-blue-100 text-blue-800">Đã xuất kho (Chờ giao hàng thành công)</span>
                @endif
            @endif
        </div>

        @include('exports.partials.invoice-status', ['export' => $export, 'class' => '-mt-2 mb-4'])

        <!-- Info Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
            <div class="space-y-3">
                <div>
                    <label class="text-sm text-gray-500">Mã phiếu</label>
                    <p class="font-medium text-gray-900">{{ $export->code }}</p>
                </div>
                @if($export->project)
                <div>
                    <label class="text-sm text-gray-500">Dự án</label>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('projects.show', $export->project) }}" 
                           class="font-medium text-blue-600 hover:text-blue-800 hover:underline">
                            {{ $export->project->code }} - {{ $export->project->name }}
                        </a>
                    </div>
                    @if($export->project->customer_name)
                        <p class="text-xs text-gray-500 mt-1">Khách hàng: {{ $export->project->customer_name }}</p>
                    @endif
                </div>
                @endif
                @if($export->customer)
                <div>
                    <label class="text-sm text-gray-500">Khách hàng</label>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('customers.show', $export->customer) }}" 
                           class="font-medium text-blue-600 hover:text-blue-800 hover:underline">
                            {{ $export->customer->code }} - {{ $export->customer->name }}
                        </a>
                    </div>
                </div>
                @endif
            </div>
            
            <div class="space-y-3">
                <div>
                    <label class="text-sm text-gray-500">Ngày xuất / Ngày giao hàng thành công</label>
                    <p class="font-medium text-gray-900 flex items-center gap-2">
                        {{ $export->date->format('d/m/Y') }}
                        @if($export->status === 'completed')
                            <button onclick="openDeliveryModal()" class="text-xs text-indigo-650 hover:text-indigo-850 hover:underline">
                                <i class="fas fa-edit"></i> Thay đổi
                            </button>
                        @endif
                    </p>
                </div>
                <div>
                    <label class="text-sm text-gray-500">Nhân viên</label>
                    <p class="font-medium text-gray-900">{{ $export->employee?->name ?? '-' }}</p>
                </div>
                <div>
                    <label class="text-sm text-gray-500">Tổng số lượng</label>
                    <p class="text-xl font-bold text-orange-600">{{ number_format($export->total_qty) }}</p>
                </div>
                <div>
                    <label class="text-sm text-gray-500">Kho xuất hàng</label>
                    @if(in_array($export->status, ['draft', 'pending_admin', 'pending_invoice', 'pending', 'rejected']) && (auth()->user()->hasRole('admin') || auth()->user()->hasRole('super_admin') || auth()->user()->hasRole('warehouse_manager') || auth()->user()->hasRole('warehouse_staff')))
                        <form action="{{ route('exports.update-warehouse', $export->id) }}" method="POST" class="mt-1 flex items-center gap-2">
                            @csrf
                            <select name="warehouse_id" required class="text-xs border border-gray-300 rounded px-2 py-1 focus:ring-orange-500 focus:border-orange-500">
                                @if(!$export->warehouse_id)
                                    <option value="" selected disabled>Nhiều kho</option>
                                @endif
                                @foreach(\App\Models\Warehouse::where('status', 'active')->get() as $wh)
                                    <option value="{{ $wh->id }}" {{ $export->warehouse_id == $wh->id ? 'selected' : '' }}>
                                        {{ $wh->name }}
                                    </option>
                                @endforeach
                            </select>
                            <button type="submit" class="px-2 py-1 text-xs bg-orange-500 text-white rounded hover:bg-orange-600 font-bold shadow transition-all">
                                Cập nhật
                            </button>
                        </form>
                    @else
                        <p class="font-medium text-gray-900">{{ $export->warehouse->name ?? 'Nhiều kho' }}</p>
                    @endif
                </div>
            </div>
        </div>

        @if($export->note)
        <div class="mb-6">
            <label class="text-sm text-gray-500">Ghi chú</label>
            <p class="font-medium text-gray-900">{{ $export->note }}</p>
        </div>
        @endif

        <div class="mb-6">
            @include('exports.partials.delivery-info', ['export' => $export, 'deliverySale' => $linkedSale])
        </div>

        @if($linkedSale)
            @php
                $payStatus = $linkedSale->getPaymentConditionStatus();
            @endphp
            <div class="mb-6 bg-gray-50 p-4 rounded-xl border border-gray-200">
                <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-1.5">
                    <i class="fas fa-file-invoice-dollar text-teal-600"></i> Điều khoản & Trạng thái thanh toán của Đơn hàng (SO: <a href="{{ auth()->user()->can('view', $linkedSale) ? route('sales.show', $linkedSale) : route('exports.sale-summary', $linkedSale) }}" class="text-indigo-600 hover:underline">{{ $linkedSale->code }}</a>)
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
                    <div class="space-y-1.5 text-gray-600">
                        <div>Tổng tiền đơn hàng: <span class="font-semibold text-gray-800">{{ number_format($linkedSale->total, 0) }}đ</span></div>
                        <div>Đã thanh toán: <span class="font-semibold text-green-600">{{ number_format($linkedSale->paid_amount, 0) }}đ</span></div>
                        <div>Hình thức thanh toán: <span class="font-semibold text-gray-700">
                            {{ $linkedSale->payment_term_type === 'prepaid_100' ? 'Thanh toán trước 100%' : ($linkedSale->payment_term_type === 'postpaid' ? 'Thanh toán sau giao hàng' : ($linkedSale->payment_term_type === 'milestones' ? 'Thanh toán từng đợt' : ($linkedSale->payment_term_type === 'bod_exception' ? 'Ngoại lệ duyệt BOD' : $linkedSale->payment_term_type))) }}
                        </span></div>
                        <div class="flex items-center gap-1.5 mt-2">
                            <span>Điều kiện xuất kho:</span>
                            @if($payStatus['eligible_for_export'])
                                <span class="px-2 py-0.5 rounded-full bg-green-100 text-green-800 font-bold uppercase text-[9px]"><i class="fas fa-check mr-1"></i>ĐỦ ĐIỀU KIỆN</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full bg-red-100 text-red-800 font-bold uppercase text-[9px]"><i class="fas fa-ban mr-1"></i>CHƯA ĐỦ ĐIỀU KIỆN</span>
                            @endif
                            @if($payStatus['has_exception'])
                                <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold uppercase text-[9px]"><i class="fas fa-exclamation-circle mr-1"></i>NGOẠI LỆ BOD</span>
                            @endif
                        </div>
                    </div>
                    <div>
                        <h4 class="font-bold text-gray-700 mb-2">Chi tiết các đợt thanh toán:</h4>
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
                                                    'approved_preload' => 'Ngoại lệ',
                                                    'approved_export_before_payment' => 'Cho xuất',
                                                    'overdue' => 'Quá hạn',
                                                    'due' => 'Đến hạn',
                                                    'not_yet_due' => 'Chưa đến',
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
            </div>
        @endif

        <!-- Items Table - Grouped by Warehouse -->
        <div class="border-t border-gray-200 pt-4">
            <h3 class="text-lg font-semibold text-gray-800 mb-3">Chi tiết sản phẩm</h3>
            
            @php
                // Group items by warehouse_id
                // Note: warehouse_id is stored in transaction, but items can be from different warehouses
                // We need to get warehouse from ProductItem for each item
                $itemsByWarehouse = collect();
                
                foreach($export->items as $item) {
                    // New vouchers retain their source warehouse per line.
                    // Legacy vouchers derive it from the selected serial.
                    $warehouseId = $item->warehouse_id ?: $export->warehouse_id;
                    $warehouseName = \App\Models\Warehouse::find($warehouseId)?->name ?? ($export->warehouse->name ?? 'Chưa xác định kho');
                    
                    // Try to get warehouse from serials
                    if (!$item->warehouse_id && $export->status === 'completed') {
                        $firstSerial = ($exportedItems[$item->product_id] ?? collect())->first();
                        if ($firstSerial) {
                            $warehouseId = $firstSerial->warehouse_id;
                            $warehouseName = $firstSerial->warehouse->name ?? $warehouseName;
                        }
                    } elseif (!$item->warehouse_id) {
                        // For pending, get from serial_number JSON
                        if (!empty($item->serial_number)) {
                            $productItemIds = json_decode($item->serial_number, true);
                            if (is_array($productItemIds) && !empty($productItemIds)) {
                                $firstSerial = \App\Models\ProductItem::find($productItemIds[0]);
                                if ($firstSerial) {
                                    $warehouseId = $firstSerial->warehouse_id;
                                    $warehouseName = $firstSerial->warehouse->name ?? $warehouseName;
                                }
                            }
                        }
                    }
                    
                    if (!isset($itemsByWarehouse[$warehouseId])) {
                        $itemsByWarehouse[$warehouseId] = [
                            'name' => $warehouseName,
                            'items' => collect()
                        ];
                    }
                    
                    $itemsByWarehouse[$warehouseId]['items']->push($item);
                }
            @endphp
            
            @php $overallTotal = 0; @endphp
            @foreach($itemsByWarehouse as $warehouseId => $warehouseData)
                @php $subTotal = 0; $stt = 1; @endphp
            <div class="mb-6 {{ !$loop->last ? 'pb-6 border-b border-gray-200' : '' }}">
                <div class="overflow-x-auto">
                    <table class="w-full table-fixed">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase w-16">STT</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase w-32">Kho xuất</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase w-32">Mã sản phẩm</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tên sản phẩm</th>
                                <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase w-24">SL Yêu cầu</th>
                                <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase w-24">SL Thực xuất</th>
                                <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase w-32">Đơn giá</th>
                                <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase w-32">Thành tiền</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase w-48">Serial đã xuất</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase w-32">Ghi chú</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                             @foreach($warehouseData['items'] as $item)
                            @php
                                // Use stored price/total if available, fallback to avg_cost for legacy records
                                $displayUnitPrice = $item->unit_price ?? (\App\Models\Inventory::where('product_id', $item->product_id)
                                    ->where('warehouse_id', $item->warehouse_id ?? $warehouseId)
                                    ->first()->avg_cost ?? 0);
                                $displayTotal = $item->total ?? ($displayUnitPrice * $item->quantity);
                                $subTotal += $displayTotal;
                                $overallTotal += $displayTotal;
                                
                                // Get serials: from serial_number JSON (pending) or ProductItem (completed)
                                $serialsWithSku = collect();
                                $noSkuCount = 0;
                                
                                if ($export->status === 'completed') {
                                    // Completed: get from ProductItem
                                    $exportedSerials = $exportedItems[$item->product_id] ?? collect();
                                    $serialsWithSku = $exportedSerials->filter(fn($pi) => !str_starts_with($pi->sku, 'NOSKU') && !str_starts_with($pi->sku, 'NOSERIAL'));
                                    $noSkuCount = $exportedSerials->filter(fn($pi) => str_starts_with($pi->sku, 'NOSKU') || str_starts_with($pi->sku, 'NOSERIAL'))->count();
                                } else {
                                    // Pending: get from serial_number JSON (stores product_item_ids)
                                    if (!empty($item->serial_number)) {
                                        $productItemIds = json_decode($item->serial_number, true);
                                        if (is_array($productItemIds) && !empty($productItemIds)) {
                                            $serialsWithSku = \App\Models\ProductItem::whereIn('id', $productItemIds)->get();
                                        }
                                    }
                                    // Calculate noSkuCount for pending
                                    $noSkuCount = $item->quantity - $serialsWithSku->count();
                                }
                            @endphp
                            <tr>
                                <td class="px-4 py-3 text-center">
                                    <span class="text-sm font-medium text-gray-600">{{ $stt++ }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="text-sm font-medium text-gray-700 truncate block">{{ $warehouseData['name'] }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-mono text-sm font-medium text-blue-600 truncate block">{{ $item->product->code }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="text-sm font-medium text-gray-900 break-words">{{ $item->product->name }}</div>
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    @if($item->requested_quantity)
                                        <span class="px-3 py-1 text-sm font-medium bg-blue-100 text-blue-800 rounded-full">
                                            {{ number_format($item->requested_quantity) }}
                                        </span>
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span class="px-3 py-1 text-sm font-bold bg-orange-100 text-orange-800 rounded-full">
                                        {{ number_format($item->quantity) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-sm text-right whitespace-nowrap">
                                    @if($displayUnitPrice > 0)
                                        <span class="font-medium text-gray-800">{{ number_format($displayUnitPrice, $displayUnitPrice == floor($displayUnitPrice) ? 0 : 2, '.', ',') }} đ</span>
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-sm text-right whitespace-nowrap">
                                    @if($displayTotal > 0)
                                        <span class="font-semibold text-blue-700">{{ number_format($displayTotal, $displayTotal == floor($displayTotal) ? 0 : 2, '.', ',') }} đ</span>
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if($serialsWithSku->count() > 0)
                                        <div class="flex flex-wrap gap-1 max-w-md">
                                            @foreach($serialsWithSku as $serial)
                                                <span class="px-2 py-0.5 text-xs font-mono bg-blue-100 text-blue-700 rounded">
                                                    {{ $serial->sku }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                    @php
                                        $exportCovered = ($export->status === 'completed' ? ($exportedSerials ?? collect()) : collect())
                                            ->flatMap(fn ($pi) => $pi->covered_serials)->unique()->values();
                                    @endphp
                                    @if($exportCovered->isNotEmpty())
                                        <div class="text-[11px] font-semibold text-amber-700 mb-1"><i class="fas fa-key mr-1"></i>License · S/N thiết bị áp dụng ({{ $exportCovered->count() }}):</div>
                                        <div class="flex flex-wrap gap-1 max-w-md">
                                            @foreach($exportCovered as $coveredSerial)
                                                <span class="px-2 py-0.5 text-xs font-mono bg-amber-50 text-amber-800 border border-amber-200 rounded">{{ $coveredSerial }}</span>
                                            @endforeach
                                        </div>
                                    @elseif($noSkuCount > 0)
                                        <span class="text-xs text-gray-500 {{ $serialsWithSku->count() > 0 ? 'mt-1 block' : '' }}">
                                            + {{ $noSkuCount }} sản phẩm không serial
                                        </span>
                                    @endif
                                    @if($serialsWithSku->count() === 0 && $noSkuCount === 0)
                                        <span class="text-gray-400 text-sm">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-500">{{ $item->comments ?: '-' }}</td>
                            </tr>
                            @endforeach
                            <tr class="bg-gray-50 border-t border-gray-200">
                                <td colspan="7" class="px-4 py-3 text-right text-sm font-bold text-gray-700 uppercase">Cộng kho:</td>
                                <td class="px-4 py-3 text-right text-sm font-bold text-blue-700 whitespace-nowrap">
                                    {{ number_format($subTotal, $subTotal == floor($subTotal) ? 0 : 2, '.', ',') }} đ
                                </td>
                                <td colspan="2"></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            @endforeach
            
            @if(isset($overallTotal) && $overallTotal > 0)
            <div class="mt-6 p-4 bg-blue-50 rounded-lg border border-blue-100 flex justify-between items-center shadow-sm">
                <span class="text-sm font-bold text-blue-800 uppercase tracking-wider">Tổng cộng toàn bộ phiếu:</span>
                <span class="text-xl font-black text-blue-700">
                    {{ number_format($overallTotal, $overallTotal == floor($overallTotal) ? 0 : 2, '.', ',') }} đ
                </span>
            </div>
            @endif
        </div>

        <!-- File license của các dòng PO thuộc đơn: xem / in / tải -->
        @if(!empty($licenseFiles))
            <div class="mb-6 border border-purple-200 rounded-lg overflow-hidden">
                <div class="px-4 py-2.5 bg-purple-50 border-b border-purple-200 flex items-center justify-between">
                    <h3 class="text-sm font-bold text-purple-900"><i class="fas fa-key mr-1.5"></i>File license ({{ count($licenseFiles) }})</h3>
                    <span class="text-xs text-purple-700">Bấm <b>In</b> để mở file và in, hoặc <b>Tải</b> để lưu về máy</span>
                </div>
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 text-left">Sản phẩm</th>
                            <th class="px-4 py-2 text-left">PO</th>
                            <th class="px-4 py-2 text-left">File</th>
                            <th class="px-4 py-2 text-center w-40">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($licenseFiles as $lic)
                            <tr>
                                <td class="px-4 py-2 text-gray-800">{{ $lic['product_name'] }}</td>
                                <td class="px-4 py-2 text-gray-600 whitespace-nowrap">{{ $lic['po_code'] }}</td>
                                <td class="px-4 py-2 text-gray-700 break-all">{{ $lic['file_name'] }}</td>
                                <td class="px-4 py-2 text-center whitespace-nowrap">
                                    <button type="button" onclick="printLicenseFile(@js($lic['preview_url']))"
                                            class="px-2.5 py-1 text-xs font-semibold text-white bg-purple-600 hover:bg-purple-700 rounded">
                                        <i class="fas fa-print mr-1"></i>In
                                    </button>
                                    <a href="{{ $lic['download_url'] }}" class="px-2.5 py-1 text-xs font-semibold text-purple-700 bg-white border border-purple-300 hover:bg-purple-50 rounded">
                                        <i class="fas fa-download mr-1"></i>Tải
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <script>
                // Mở file license ở tab mới và bật hộp thoại in (PDF / ảnh); loại file trình duyệt không in được thì chỉ mở xem
                function printLicenseFile(url) {
                    const win = window.open(url, '_blank');
                    if (!win) return;
                    win.addEventListener('load', function () {
                        setTimeout(function () { try { win.focus(); win.print(); } catch (e) {} }, 400);
                    });
                }
            </script>
        @endif

        <!-- Timestamps -->
        <div class="mt-6 pt-4 border-t border-gray-200">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm text-gray-500">
                <div>
                    <label class="text-xs text-gray-400">Ngày tạo</label>
                    <p>{{ $export->created_at->format('d/m/Y H:i') }}</p>
                </div>
                <div>
                    <label class="text-xs text-gray-400">Cập nhật lần cuối</label>
                    <p>{{ $export->updated_at->format('d/m/Y H:i') }}</p>
                </div>
            </div>
        </div>
    </div>
    <!-- Delivery Date Modal -->
    <div id="deliveryModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-lg shadow-xl max-w-sm w-full mx-auto p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Cập nhật ngày giao hàng thành công</h3>
            <form action="{{ route('exports.updateDeliveryDate', $export->id) }}" method="POST">
                @csrf
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Ngày giao hàng thành công <span class="text-red-500">*</span></label>
                        <input type="date" name="delivery_date" value="{{ $export->date ? $export->date->format('Y-m-d') : date('Y-m-d') }}" required
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                    </div>
                </div>
                <div class="flex gap-2 mt-6">
                    <button type="button" onclick="closeDeliveryModal()"
                            class="flex-1 px-4 py-2 bg-gray-300 text-gray-700 rounded-lg hover:bg-gray-400 transition-colors text-sm font-medium">
                        Hủy
                    </button>
                    <button type="submit"
                            class="flex-1 px-4 py-2 bg-indigo-650 hover:bg-indigo-700 bg-indigo-600 text-white rounded-lg transition-colors text-sm font-medium">
                        Xác nhận
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function openDeliveryModal() {
        document.getElementById('deliveryModal').classList.remove('hidden');
    }
    function closeDeliveryModal() {
        document.getElementById('deliveryModal').classList.add('hidden');
    }
    </script>

@include('partials.activity-logs', ['subject' => $export, 'title' => 'Lịch sử thao tác & phê duyệt phiếu xuất kho'])
@include('accounting.journal._widget', ['journalType' => 'export', 'journalReferenceId' => $export->id])
@endsection
