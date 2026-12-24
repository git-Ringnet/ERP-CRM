@extends('layouts.app')

@section('title', 'Quản lý Xuất kho')
@section('page-title', 'Quản lý Xuất kho')

@section('content')
    @php
        $canAdminApproveExport = auth()->user() && (
            auth()->user()->hasAnyRole(['super_admin', 'admin', 'purchase_manager'])
            || auth()->user()->can('approve_exports')
        );
    @endphp
    <div class="bg-white rounded-lg shadow-sm">
        <div class="p-4 border-b border-gray-200">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <h2 class="text-lg font-semibold text-gray-800">
                    <i class="fas fa-arrow-up text-orange-500 mr-2"></i>Danh sách phiếu xuất kho
                </h2>
                <div class="flex gap-2">

                    <a href="{{ route('exports.export', request()->query()) }}"
                        class="inline-flex items-center px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-colors">
                        <i class="fas fa-file-excel mr-2"></i>Xuất Excel
                    </a>
                    <a href="{{ route('exports.create') }}"
                        class="inline-flex items-center px-4 py-2 bg-orange-500 text-white rounded-lg hover:bg-orange-600 transition-colors">
                        <i class="fas fa-plus mr-2"></i>Tạo phiếu xuất
                    </a>
                </div>
            </div>
        </div>

        <div class="p-4 border-b border-gray-200 bg-gray-50">
            <form action="{{ route('exports.index') }}" method="GET">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-8 gap-x-4 gap-y-3 items-end">
                    <!-- Search -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Tìm kiếm</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                                <i class="fas fa-search text-xs"></i>
                            </span>
                            <input type="text" name="search" value="{{ request('search') }}" placeholder="Mã phiếu, SO, PO, HĐ, Khách hàng..."
                                style="padding-left: 2.5rem !important;"
                                class="w-full pr-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
                        </div>
                    </div>

                    <!-- Warehouse -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Kho xuất</label>
                        <select name="warehouse_id" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary outline-none transition-all appearance-none cursor-pointer bg-white">
                            <option value="">-- Tất cả kho --</option>
                            @foreach($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" {{ request('warehouse_id') == $warehouse->id ? 'selected' : '' }}>
                                    {{ $warehouse->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Project -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Dự án</label>
                        <select name="project_id" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary outline-none transition-all appearance-none cursor-pointer bg-white">
                            <option value="">-- Tất cả dự án --</option>
                            @foreach($projects as $project)
                                <option value="{{ $project->id }}" {{ request('project_id') == $project->id ? 'selected' : '' }}>
                                    {{ $project->code }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Customer -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Khách hàng</label>
                        <select name="customer_id" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary outline-none transition-all appearance-none cursor-pointer bg-white">
                            <option value="">-- Tất cả khách hàng --</option>
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}" {{ request('customer_id') == $customer->id ? 'selected' : '' }}>
                                    {{ $customer->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Tình trạng hóa đơn -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Hóa đơn</label>
                        <select name="invoice_status" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary outline-none bg-white">
                            <option value="">-- Tất cả --</option>
                            <option value="invoiced" @selected(request('invoice_status') === 'invoiced')>Đã xuất HĐ</option>
                            <option value="requested" @selected(request('invoice_status') === 'requested')>Đã yêu cầu xuất HĐ</option>
                            <option value="none" @selected(request('invoice_status') === 'none')>Chưa yêu cầu xuất HĐ</option>
                        </select>
                    </div>

                    <!-- Status -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Trạng thái</label>
                        <select name="status" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary outline-none transition-all appearance-none cursor-pointer bg-white">
                            <option value="">-- Tất cả trạng thái --</option>
                            <option value="draft" {{ request('status') == 'draft' ? 'selected' : '' }}>Nháp</option>
                            <option value="pending_admin" {{ request('status') == 'pending_admin' ? 'selected' : '' }}>Chờ Admin duyệt xuất</option>
                            <option value="pending_invoice" {{ request('status') == 'pending_invoice' ? 'selected' : '' }}>Chờ KT xuất hóa đơn</option>
                            <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Sẵn sàng xuất kho</option>
                            <option value="completed" {{ request('status') == 'completed' ? 'selected' : '' }}>Hoàn thành</option>
                            <option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>Đã từ chối</option>
                            <option value="cancelled" {{ request('status') == 'cancelled' ? 'selected' : '' }}>Đã hủy</option>
                        </select>
                    </div>

                    <!-- Hãng -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Hãng</label>
                        <select name="brand" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary outline-none bg-white">
                            <option value="">Tất cả hãng</option>
                            @foreach(($brands ?? []) as $brand)
                                <option value="{{ $brand }}" @selected(request('brand') === $brand)>{{ $brand }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Date From -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Từ ngày</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                                <i class="fas fa-calendar-alt text-xs"></i>
                            </span>
                            <input type="text" id="date_from" name="date_from" value="{{ request('date_from') }}" placeholder="d/m/Y"
                                class="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary outline-none transition-all">
                        </div>
                    </div>

                    <!-- Date To -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Đến ngày</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                                <i class="fas fa-calendar-alt text-xs"></i>
                            </span>
                            <input type="text" id="date_to" name="date_to" value="{{ request('date_to') }}" placeholder="d/m/Y"
                                class="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary outline-none transition-all">
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex gap-2 h-[38px]">
                        <button type="submit" class="flex-1 px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark transition-colors text-sm font-medium shadow-sm">
                            <i class="fas fa-filter mr-1"></i> Lọc
                        </button>
                        <a href="{{ route('exports.index') }}" class="px-3 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition-colors text-sm font-medium">
                            <i class="fas fa-redo"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>


        <div class="overflow-x-auto" x-data="{ expanded: null }">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="w-8 px-2 py-3"></th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Mã phiếu</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Đơn hàng SO / PO / HĐ</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Dự án / Khách hàng</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Ngày xuất</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Số lượng</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Tổng tiền</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Trạng thái</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nhân viên</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($exports as $export)
                        @php
                            $saleObj = $export->sale;
                            if (!$saleObj && str_starts_with($export->code, 'SO-')) {
                                $saleObj = \App\Models\Sale::with(['user', 'items.product', 'invoiceRequests', 'orderRequests.items.purchaseOrderItems.purchaseOrder.supplier', 'orderRequests.items.purchaseOrderItems.purchaseOrder.items.product'])
                                    ->where('code', $export->code)->first();
                            }
                            $linkedPos = $saleObj ? ($saleObj->all_purchase_orders ?? collect()) : collect();
                            // Kho không có quyền xem SO đầy đủ: mở SO rút gọn (không giá / P&L)
                            $saleUrl = $saleObj
                                ? (auth()->user()->can('view', $saleObj) ? route('sales.show', $saleObj) : route('exports.sale-summary', $saleObj))
                                : null;
                        @endphp
                        <tr class="hover:bg-gray-50 cursor-pointer"
                            @click="if (!$event.target.closest('a, button, form')) expanded = (expanded === {{ $export->id }} ? null : {{ $export->id }})">
                            <td class="px-2 py-3 text-center">
                                <button type="button" @click.stop="expanded = (expanded === {{ $export->id }} ? null : {{ $export->id }})" class="text-gray-400 hover:text-primary focus:outline-none" title="Xem nhanh chi tiết phiếu xuất, đơn hàng & PO">
                                    <i class="fas fa-chevron-right transition-transform duration-200" :class="expanded === {{ $export->id }} ? 'rotate-90 text-primary' : 'text-gray-400'"></i>
                                </button>
                            </td>
                            <td class="px-4 py-3">
                                <a href="{{ route('exports.show', $export) }}"
                                    class="text-orange-600 hover:text-orange-800 font-medium">
                                    {{ $export->code }}
                                </a>
                                @if($exportWarehouses = $export->lineWarehouseNames($warehouseNames))
                                    <div class="text-[11px] text-gray-500 mt-0.5" title="Kho xuất">
                                        <i class="fas fa-warehouse text-[10px] mr-1"></i>{{ $exportWarehouses }}
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-sm">
                                @if($saleObj)
                                    @php
                                        $custPo = $saleObj->po_number;
                                        $linkedPoCodes = $linkedPos->pluck('code')->filter()->implode(', ');
                                    @endphp
                                    <div class="flex flex-col gap-1">
                                        <!-- SO Code -->
                                        <a href="{{ $saleUrl }}" class="font-bold text-indigo-600 hover:underline text-xs flex items-center gap-1">
                                            <i class="fas fa-shopping-cart text-[10px]"></i> {{ $saleObj->code }}
                                        </a>

                                        <!-- PO Info (Customer PO & Linked POs) -->
                                        @if($custPo && !empty($linkedPoCodes) && $custPo !== $linkedPoCodes)
                                            <div class="text-[11px] font-bold text-blue-700 bg-blue-50 px-1.5 py-0.5 rounded border border-blue-200 w-fit" title="Mã PO Khách hàng">
                                                <i class="fas fa-file-contract text-[10px] text-blue-500 mr-1"></i>PO KH: {{ $custPo }}
                                            </div>
                                            <div class="text-[11px] font-bold text-purple-700 bg-purple-50 px-1.5 py-0.5 rounded border border-purple-200 w-fit" title="Mã PO Mua hàng">
                                                <i class="fas fa-truck-loading text-[10px] text-purple-500 mr-1"></i>PO Mua: {{ $linkedPoCodes }}
                                            </div>
                                        @elseif($custPo || !empty($linkedPoCodes))
                                            <div class="text-[11px] font-bold text-blue-700 bg-blue-50 px-1.5 py-0.5 rounded border border-blue-200 w-fit" title="Mã PO liên kết">
                                                <i class="fas fa-file-contract text-[10px] text-blue-500 mr-1"></i>PO: {{ $custPo ?: $linkedPoCodes }}
                                            </div>
                                        @else
                                            <div class="text-[10px] text-gray-400 italic">
                                                <i class="fas fa-file-contract text-[10px] mr-1"></i>PO: <span class="text-gray-400 font-normal">Chưa có</span>
                                            </div>
                                        @endif

                                        <!-- Invoice Request Badge -->
                                        @if($saleObj->invoiceRequests && $saleObj->invoiceRequests->count() > 0)
                                            @php $confirmedInv = $saleObj->invoiceRequests->where('status', 'official_issued')->first() ?: $saleObj->invoiceRequests->first(); @endphp
                                            <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200 inline-block w-fit">
                                                <i class="fas fa-file-invoice mr-1"></i>HĐ #{{ $confirmedInv->id }} ({{ $confirmedInv->status_label }})
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-gray-400 text-xs">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-sm">
                                @if($export->project)
                                    <div class="flex items-center gap-1">
                                        <span class="px-1.5 py-0.5 text-xs font-semibold bg-blue-100 text-blue-700 rounded">Dự
                                            án</span>
                                        <a href="{{ route('projects.show', $export->project) }}"
                                            class="text-blue-600 hover:text-blue-800 hover:underline">
                                            {{ $export->project->code }}
                                        </a>
                                    </div>
                                    <div class="text-xs text-gray-500 mt-0.5">{{ Str::limit($export->project->name, 30) }}</div>
                                @elseif($export->customer)
                                    <div class="flex items-center gap-1">
                                        <span
                                            class="px-1.5 py-0.5 text-xs font-semibold bg-green-100 text-green-700 rounded">KH</span>
                                        <a href="{{ route('customers.show', $export->customer) }}"
                                            class="text-green-600 hover:text-green-800 hover:underline">
                                            {{ $export->customer->code }}
                                        </a>
                                    </div>
                                    <div class="text-xs text-gray-500 mt-0.5">{{ Str::limit($export->customer->name, 30) }}</div>
                                @else
                                    <span class="text-gray-400">-</span>
                                @endif
                            </td>
                             <td class="px-4 py-3 text-sm text-gray-600">
                                {{ $export->date ? $export->date->format('d/m/Y') : '-' }}
                            </td>

                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-1 text-sm font-semibold bg-orange-100 text-orange-800 rounded">
                                    {{ number_format($export->total_qty) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <span class="text-sm font-bold text-blue-700">
                                    {{ number_format($export->total_amount, $export->total_amount == floor($export->total_amount) ? 0 : 2, '.', ',') }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-1 text-xs font-semibold rounded-full bg-{{ $export->status_color }}-100 text-{{ $export->status_color }}-800">
                                    {{ $export->status_label }}
                                </span>
                                @include('exports.partials.invoice-status', ['export' => $export])
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-600">{{ $export->employee->name ?? '-' }}</td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center justify-center gap-1">
                                    <a href="{{ route('exports.show', $export) }}"
                                        class="p-2 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200" title="Xem chi tiết">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{ route('exports.delivery-note', $export) }}" target="_blank"
                                        class="p-2 bg-teal-100 text-teal-700 rounded-lg hover:bg-teal-200" title="In biên bản giao hàng">
                                        <i class="fas fa-print"></i>
                                    </a>
                                    @if($export->status === 'pending_admin' && $canAdminApproveExport)
                                        <button
                                            onclick="confirmApprove('{{ route('exports.admin-approve', $export) }}', 'phiếu đề xuất xuất kho')"
                                            class="p-2 bg-green-100 text-green-600 rounded-lg hover:bg-green-200" title="Duyệt Admin">
                                            <i class="fas fa-check"></i>
                                        </button>
                                        <button onclick="confirmReject('{{ route('exports.admin-reject', $export) }}', 'phiếu đề xuất xuất kho')"
                                            class="p-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200" title="Từ chối">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    @elseif($export->status === 'pending')
                                        <a href="{{ route('exports.edit', $export) }}"
                                            class="p-2 bg-yellow-100 text-yellow-600 rounded-lg hover:bg-yellow-200"
                                            title="Chỉnh sửa">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <button
                                            onclick="confirmApprove('{{ route('exports.approve', $export) }}', 'phiếu xuất kho')"
                                            class="p-2 bg-green-100 text-green-600 rounded-lg hover:bg-green-200" title="Duyệt">
                                            <i class="fas fa-check"></i>
                                        </button>
                                        <button onclick="confirmReject('{{ route('exports.reject', $export) }}', 'phiếu xuất kho')"
                                            class="p-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200" title="Từ chối">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    @elseif($export->status === 'rejected')
                                        <form action="{{ route('exports.destroy', $export) }}" method="POST" class="inline-block">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button"
                                                onclick="confirmDelete(this.form, 'phiếu xuất kho {{ $export->code }}')"
                                                class="p-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200" title="Xóa">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    @elseif($export->status === 'completed' && \App\Http\Controllers\ExportController::canDeleteCompletedExport(auth()->user()))
                                        <form action="{{ route('exports.destroy', $export) }}" method="POST" class="inline-block">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button"
                                                onclick="confirmDelete(this.form, 'phiếu xuất đã duyệt {{ $export->code }} (hoàn tồn kho, trả S/N về kho)')"
                                                class="p-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200" title="Xóa phiếu đã duyệt (Admin)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        <!-- Expandable Quick Detail Row (Export Items + Sale Order + POs) -->
                        <tr x-show="expanded === {{ $export->id }}" x-cloak class="bg-gray-50">
                            <td colspan="10" class="px-6 py-4">
                                <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm space-y-4">
                                    <!-- 1. Sản phẩm trên phiếu xuất -->
                                    <div>
                                        <h4 class="font-bold text-xs uppercase tracking-wider mb-2 text-gray-700 flex items-center gap-1.5">
                                            <i class="fas fa-boxes text-orange-500"></i> Chi tiết sản phẩm xuất kho ({{ $export->items->count() }} dòng)
                                        </h4>
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-xs border-collapse">
                                                <thead class="bg-gray-100">
                                                    <tr>
                                                        <th class="border p-2 text-left">Sản phẩm</th>
                                                        <th class="border p-2 text-center">Hãng</th>
                                                        <th class="border p-2 text-center">Số lượng</th>
                                                        <th class="border p-2 text-right">Đơn giá</th>
                                                        <th class="border p-2 text-right">Thành tiền</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse($export->items as $item)
                                                        <tr>
                                                            <td class="border p-2 font-medium">{{ $item->product->name ?? 'N/A' }} <span class="text-gray-400">({{ $item->product->code ?? 'N/A' }})</span></td>
                                                            <td class="border p-2 text-center">{{ $item->product->brand ?? '-' }}</td>
                                                            <td class="border p-2 text-center font-semibold">{{ number_format($item->quantity) }}</td>
                                                            <td class="border p-2 text-right">{{ number_format($item->unit_price ?? 0, ($item->unit_price ?? 0) == floor($item->unit_price ?? 0) ? 0 : 2, '.', ',') }}</td>
                                                            <td class="border p-2 text-right text-blue-600 font-medium">{{ number_format($item->total ?? ($item->quantity * ($item->unit_price ?? 0)), 0, '.', ',') }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr><td colspan="5" class="border p-2 text-center text-gray-400 italic">Chưa có dòng sản phẩm</td></tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <!-- Thông tin người nhận / giao hàng (Admin gửi qua yêu cầu xuất hóa đơn) -->
                                    @include('exports.partials.delivery-info', ['export' => $export, 'deliverySale' => $saleObj])

                                    <!-- File license: xem / in / tải ngay tại danh sách -->
                                    @include('exports.partials.license-files', [
                                        'licenseFiles' => $saleObj ? $saleObj->licenseFiles() : [],
                                        'isLicenseExport' => $export->isLicenseExport($licenseWarehouseIds),
                                    ])

                                    <!-- 2. Thông tin cơ bản Đơn hàng bán (SO) & PO liên kết -->
                                    @if($saleObj || $linkedPos->isNotEmpty())
                                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                            @if($saleObj)
                                                <div class="border border-indigo-200 rounded-lg p-3 bg-indigo-50/40">
                                                    <div class="flex items-center justify-between mb-2">
                                                        <h5 class="font-bold text-xs text-indigo-900 flex items-center gap-1.5">
                                                            <i class="fas fa-shopping-cart text-indigo-600"></i>
                                                            Đơn hàng: <a href="{{ $saleUrl }}" class="underline hover:text-indigo-700">{{ $saleObj->code }}</a>
                                                        </h5>
                                                        <span class="px-2 py-0.5 text-[11px] font-semibold rounded-full {{ $saleObj->dashboard_status_color }}">
                                                            {{ $saleObj->dashboard_status_label }}
                                                        </span>
                                                    </div>
                                                    <div class="grid grid-cols-2 gap-x-3 gap-y-1 text-xs text-gray-700 mb-2">
                                                        <div><span class="text-gray-500">Khách hàng:</span> <span class="font-medium">{{ $saleObj->customer_name ?? $saleObj->customer?->name ?? '-' }}</span></div>
                                                        <div><span class="text-gray-500">Sales PIC:</span> <span class="font-medium">{{ $saleObj->user?->name ?? '-' }}</span></div>
                                                        <div><span class="text-gray-500">Ngày đơn:</span> <span class="font-medium">{{ $saleObj->date ? $saleObj->date->format('d/m/Y') : '-' }}</span></div>
                                                        <div><span class="text-gray-500">Tổng giá trị:</span> <span class="font-bold text-indigo-700">{{ number_format($saleObj->total ?? 0, 0, '.', ',') }}</span></div>
                                                    </div>
                                                    @if($saleObj->items && $saleObj->items->isNotEmpty())
                                                        <div class="max-h-36 overflow-y-auto border border-indigo-100 rounded bg-white">
                                                            <table class="w-full text-[11px]">
                                                                <thead class="bg-indigo-50 text-indigo-800">
                                                                    <tr>
                                                                        <th class="px-2 py-1 text-left">SP trong đơn hàng</th>
                                                                        <th class="px-2 py-1 text-center">SL</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody class="divide-y divide-gray-100">
                                                                    @foreach($saleObj->items as $si)
                                                                        <tr>
                                                                            <td class="px-2 py-1">{{ $si->product_name ?: ($si->product->name ?? 'N/A') }} @if($si->product?->code)<span class="text-gray-400">({{ $si->product->code }})</span>@endif</td>
                                                                            <td class="px-2 py-1 text-center font-semibold">{{ number_format($si->quantity) }}</td>
                                                                        </tr>
                                                                    @endforeach
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    @endif
                                                </div>
                                            @endif

                                            @if($linkedPos->isNotEmpty())
                                                <div class="border border-purple-200 rounded-lg p-3 bg-purple-50/40">
                                                    <h5 class="font-bold text-xs text-purple-900 mb-2 flex items-center gap-1.5">
                                                        <i class="fas fa-truck-loading text-purple-600"></i>
                                                        Đơn mua hàng liên kết ({{ $linkedPos->count() }} PO)
                                                    </h5>
                                                    <div class="space-y-2 max-h-52 overflow-y-auto">
                                                        @foreach($linkedPos as $po)
                                                            <div class="bg-white border border-purple-100 rounded p-2 text-xs">
                                                                <div class="flex items-center justify-between mb-1">
                                                                    <a href="{{ route('purchase-orders.show', $po->id) }}" class="font-bold text-purple-700 hover:underline">{{ $po->code }}</a>
                                                                    <span class="text-[11px] text-gray-500">{{ $po->supplier->name ?? '-' }} • <strong class="text-purple-800">{{ $po->status_label ?? $po->status }}</strong></span>
                                                                </div>
                                                                @if($po->items && $po->items->isNotEmpty())
                                                                    <table class="w-full text-[11px] border-t border-gray-100 mt-1">
                                                                        <tbody>
                                                                            @foreach($po->items as $pi)
                                                                                <tr>
                                                                                    <td class="py-0.5 pr-2">{{ $pi->product->name ?? $pi->product_name ?? 'N/A' }}</td>
                                                                                    <td class="py-0.5 text-right whitespace-nowrap text-gray-600">Đặt: <strong>{{ number_format($pi->quantity) }}</strong></td>
                                                                                </tr>
                                                                            @endforeach
                                                                        </tbody>
                                                                    </table>
                                                                @endif
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    @endif

                                    @if($export->note)
                                        <div class="p-2 bg-yellow-50 rounded border border-yellow-100 text-xs text-yellow-800">
                                            <strong>Ghi chú phiếu xuất:</strong> {{ $export->note }}
                                        </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-8 text-center text-gray-500">
                                <i class="fas fa-inbox text-4xl mb-2"></i>
                                <p>Chưa có phiếu xuất kho nào.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($exports->hasPages())
            <div class="p-4 border-t border-gray-200">
                {{ $exports->withQueryString()->links() }}
            </div>
        @endif
    </div>
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                if (document.getElementById('date_from')) {
                    flatpickr("#date_from", {
                        dateFormat: "Y-m-d",
                        altInput: true,
                        altFormat: "d/m/Y",
                        locale: "vn"
                    });
                }
                if (document.getElementById('date_to')) {
                    flatpickr("#date_to", {
                        dateFormat: "Y-m-d",
                        altInput: true,
                        altFormat: "d/m/Y",
                        locale: "vn"
                    });
                }
            });
        </script>
    @endpush
@endsection
