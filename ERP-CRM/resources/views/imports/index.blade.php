@extends('layouts.app')

@section('title', 'Quản lý Nhập kho')
@section('page-title', 'Quản lý Nhập kho')

@section('content')
    {{-- Lỗi kiểm tra file import Excel (sai định dạng, quá dung lượng...) – layout chỉ hiện session error --}}
    @if($errors->any())
        <div class="mb-4 bg-red-100 border border-red-400 text-red-700 px-3 sm:px-4 py-3 rounded-lg relative" role="alert">
            <span class="block sm:inline text-sm">Import thất bại: {{ implode(' ', $errors->all()) }}</span>
            <button type="button" class="absolute top-0 bottom-0 right-0 px-3 sm:px-4 py-3 focus:outline-none"
                onclick="this.parentElement.remove()">
                <i class="fas fa-times"></i>
            </button>
        </div>
    @endif

    <div class="bg-white rounded-lg shadow-sm">
        <!-- Header -->
        <div class="p-4 border-b border-gray-200">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <h2 class="text-lg font-semibold text-gray-800">
                    <i class="fas fa-arrow-down text-blue-500 mr-2"></i>Danh sách phiếu nhập kho
                </h2>
                <div class="flex gap-2">

                    <a href="{{ route('imports.export', request()->query()) }}"
                        class="inline-flex items-center px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-emerald-600 transition-colors">
                        <i class="fas fa-file-excel mr-2"></i>Xuất Excel
                    </a>
                    <button type="button" onclick="openImportModal()"
                        class="inline-flex items-center px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-colors">
                        <i class="fas fa-file-import mr-2"></i>Import từ Excel
                    </button>
                    <a href="{{ route('imports.create') }}"
                        class="inline-flex items-center px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-colors">
                        <i class="fas fa-plus mr-2"></i>Tạo phiếu nhập
                    </a>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="p-4 border-b border-gray-200 bg-gray-50">
            <form action="{{ route('imports.index') }}" method="GET">
                <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-8 gap-x-4 gap-y-3 items-end">
                    <!-- Search -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Tìm kiếm</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                                <i class="fas fa-search text-xs"></i>
                            </span>
                            <input type="text" name="search" value="{{ request('search') }}" 
                                placeholder="Tìm theo mã phiếu, mã PO, S/N..."
                                style="padding-left: 2.5rem !important;"
                                class="w-full pr-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all">
                        </div>
                    </div>

                    <!-- Warehouse -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Kho nhập</label>
                        <select name="warehouse_id" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all appearance-none cursor-pointer">
                            <option value="">-- Tất cả kho --</option>
                            @foreach($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" {{ request('warehouse_id') == $warehouse->id ? 'selected' : '' }}>
                                    {{ $warehouse->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Supplier -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Hãng / nhà cung cấp</label>
                        <select name="supplier_id" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all appearance-none cursor-pointer">
                            <option value="">-- Tất cả NCC --</option>
                            @foreach($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" {{ request('supplier_id') == $supplier->id ? 'selected' : '' }}>
                                    {{ $supplier->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Employee -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Nhân viên nhập</label>
                        <select name="employee_id" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all appearance-none cursor-pointer">
                            <option value="">-- Tất cả nhân viên --</option>
                            @foreach($employees as $employee)
                                <option value="{{ $employee->id }}" {{ request('employee_id') == $employee->id ? 'selected' : '' }}>
                                    {{ $employee->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Status -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Trạng thái</label>
                        <select name="status" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all appearance-none cursor-pointer">
                            <option value="">-- Tất cả trạng thái --</option>
                            <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Chờ xử lý</option>
                            <option value="completed" {{ request('status') == 'completed' ? 'selected' : '' }}>Hoàn thành</option>
                            <option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>Đã từ chối</option>
                        </select>
                    </div>

                    <!-- Date From -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Từ ngày</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                                <i class="fas fa-calendar-alt text-xs"></i>
                            </span>
                            <input type="text" id="date_from" name="date_from" value="{{ request('date_from') }}"
                                class="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all" 
                                placeholder="d/m/Y">
                        </div>
                    </div>

                    <!-- Date To -->
                    <div class="flex flex-col">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Đến ngày</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                                <i class="fas fa-calendar-alt text-xs"></i>
                            </span>
                            <input type="text" id="date_to" name="date_to" value="{{ request('date_to') }}"
                                class="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all" 
                                placeholder="d/m/Y">
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex gap-2 h-[38px]">
                        <button type="submit" class="flex-1 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors text-sm font-medium shadow-sm">
                            <i class="fas fa-filter mr-1"></i> Lọc
                        </button>
                        <a href="{{ route('imports.index') }}" class="px-3 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition-colors text-sm font-medium">
                            <i class="fas fa-redo"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>


        @php
            // Ô chọn chỉ hiện khi có quyền duyệt và trang đang xem có phiếu chờ xử lý
            $canBulkApprove = auth()->user()->can('approve', new \App\Models\Import())
                && $imports->contains(fn ($i) => $i->status === 'pending');
            $columnCount = $canBulkApprove ? 11 : 10;
        @endphp

        @if($canBulkApprove)
            <div class="px-4 py-3 border-b border-gray-200 flex flex-wrap items-center gap-3">
                <button type="button" id="bulkApproveBtn" onclick="bulkApproveImports()" disabled
                    class="inline-flex items-center px-4 py-2 text-sm font-medium bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="fas fa-check-double mr-2"></i>Duyệt các phiếu đã chọn (<span id="bulkApproveCount">0</span>)
                </button>
                <span class="text-xs text-gray-500">Tích chọn các phiếu chờ xử lý trên trang này để duyệt cùng lúc.</span>
            </div>
        @endif

        <!-- Table -->
        <div class="overflow-x-auto" x-data="{ expanded: null }">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        @if($canBulkApprove)
                            <th class="pl-4 py-3 text-center w-10">
                                <input type="checkbox" id="bulkSelectAll" title="Chọn tất cả phiếu chờ xử lý trên trang" aria-label="Chọn tất cả phiếu chờ xử lý trên trang"
                                    class="w-4 h-4 rounded border-gray-300 text-green-600 cursor-pointer">
                            </th>
                        @endif
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider w-10"></th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap w-32">Mã phiếu</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap">Mã PO</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider min-w-[200px]">Nhà cung cấp</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap">Kho nhập</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap">Ngày nhập</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap">Số lượng</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap">Trạng thái</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider min-w-[150px]">Nhân viên</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap w-32">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($imports as $import)
                        <tr class="hover:bg-gray-50 cursor-pointer" @click="expanded === {{ $import->id }} ? expanded = null : expanded = {{ $import->id }}">
                            @if($canBulkApprove)
                                <td class="pl-4 py-3 text-center" @click.stop>
                                    @if($import->status === 'pending')
                                        <input type="checkbox" class="bulk-import-checkbox w-4 h-4 rounded border-gray-300 text-green-600 cursor-pointer"
                                            data-url="{{ route('imports.approve', $import) }}" data-code="{{ $import->code }}" data-qty="{{ (int) $import->total_qty }}"
                                            aria-label="Chọn phiếu {{ $import->code }}">
                                    @endif
                                </td>
                            @endif
                            <td class="px-4 py-3 text-center">
                                <i class="fas fa-chevron-right transition-transform duration-200" :class="expanded === {{ $import->id }} ? 'rotate-90 text-primary' : 'text-gray-400'"></i>
                            </td>
                            <td class="px-4 py-3">
                                <a href="{{ route('imports.show', $import) }}"
                                    class="text-blue-600 hover:text-blue-800 font-medium">
                                    {{ $import->code }}
                                </a>
                            </td>
                            <td class="px-4 py-3 text-sm">
                                @if($import->reference_type === 'purchase_order' && $import->purchaseOrder)
                                    <a href="{{ route('purchase-orders.show', $import->purchaseOrder) }}"
                                        class="text-blue-600 hover:underline font-medium" @click.stop>
                                        {{ $import->purchaseOrder->code }}
                                    </a>
                                @elseif($import->shippingAllocation?->purchaseOrder)
                                    <a href="{{ route('purchase-orders.show', $import->shippingAllocation->purchaseOrder) }}"
                                        class="text-blue-600 hover:underline font-medium" @click.stop>
                                        {{ $import->shippingAllocation->purchaseOrder->code }}
                                    </a>
                                @elseif(!empty($import->po_code))
                                    <span class="font-medium text-gray-800">{{ $import->po_code }}</span>
                                @else
                                    <span class="text-gray-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-600">
                                @if($import->supplier)
                                    <a href="{{ route('suppliers.show', $import->supplier) }}"
                                        class="text-blue-600 hover:underline" @click.stop>
                                        {{ $import->supplier->name }}
                                    </a>
                                @else
                                    <span class="text-gray-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-600">{{ $import->warehouse->name ?? 'Nhiều kho' }}</td>
                            <td class="px-4 py-3 text-sm text-gray-600">
                                {{ $import->date ? $import->date->format('d/m/Y') : '-' }}
                            </td>

                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-1 text-sm font-semibold bg-blue-100 text-blue-800 rounded">
                                    {{ number_format($import->total_qty) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if($import->status === 'pending')
                                    <span class="px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">Chờ xử lý</span>
                                @elseif($import->status === 'rejected')
                                    <span class="px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">Đã từ chối</span>
                                @else
                                    <span class="px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">Hoàn thành</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-600">{{ $import->employee->name ?? '-' }}</td>
                            <td class="px-4 py-3 text-center" @click.stop>
                                <div class="flex items-center justify-center gap-1">
                                    <a href="{{ route('imports.show', $import) }}"
                                        class="p-2 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200" title="Xem chi tiết">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{ route('imports.export-misa-single', $import) }}"
                                        class="p-2 bg-green-100 text-green-600 rounded-lg hover:bg-green-200" title="Xuất Excel">
                                        <i class="fas fa-file-excel"></i>
                                    </a>
                                    @if($import->status === 'pending')
                                        <a href="{{ route('imports.edit', $import) }}"
                                            class="p-2 bg-yellow-100 text-yellow-600 rounded-lg hover:bg-yellow-200"
                                            title="Chỉnh sửa">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <button
                                            onclick="confirmApprove('{{ route('imports.approve', $import) }}', 'phiếu nhập kho')"
                                            class="p-2 bg-green-100 text-green-600 rounded-lg hover:bg-green-200" title="Duyệt">
                                            <i class="fas fa-check"></i>
                                        </button>
                                        <button onclick="confirmReject('{{ route('imports.reject', $import) }}', 'phiếu nhập kho')"
                                            class="p-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200" title="Từ chối">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    @elseif($import->status === 'rejected')
                                        <form action="{{ route('imports.destroy', $import) }}" method="POST" class="inline-block">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button"
                                                onclick="confirmDelete(this.form, 'phiếu nhập kho {{ $import->code }}')"
                                                class="p-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200" title="Xóa">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    @elseif($import->status === 'completed' && \App\Http\Controllers\ExportController::canDeleteCompletedExport(auth()->user()))
                                        <form action="{{ route('imports.destroy', $import) }}" method="POST" class="inline-block">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button"
                                                onclick="confirmDelete(this.form, 'phiếu nhập đã duyệt {{ $import->code }} (xóa thiết bị, trừ tồn kho)')"
                                                class="p-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200" title="Xóa phiếu đã duyệt (Admin)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        <!-- Details Row (Hidden by default) -->
                        <tr x-show="expanded === {{ $import->id }}" x-cloak class="bg-gray-50">
                            <td colspan="{{ $columnCount }}" class="px-8 py-4">
                                <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                                    <h4 class="font-bold text-sm mb-3 text-gray-700">Chi tiết sản phẩm nhập kho:</h4>
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-xs border-collapse">
                                            <thead class="bg-gray-100">
                                                <tr>
                                                    <th class="border p-2 text-left">Sản phẩm</th>
                                                    <th class="border p-2 text-center">Số lượng</th>
                                                    <th class="border p-2 text-right">Đơn giá</th>
                                                    <th class="border p-2 text-right">Thành tiền</th>
                                                    <th class="border p-2 text-center">HSD</th>
                                                    <th class="border p-2 text-center">Bảo hành</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($import->items as $item)
                                                <tr>
                                                    <td class="border p-2 font-medium">{{ $item->product->name ?? 'N/A' }} ({{ $item->product->code ?? 'N/A' }})</td>
                                                    <td class="border p-2 text-center">{{ number_format($item->quantity) }}</td>
                                                    <td class="border p-2 text-right">{{ number_format($item->cost, 2) }} $</td>
                                                    <td class="border p-2 text-right text-blue-600 font-medium">{{ number_format($item->quantity * $item->cost, 2) }} $</td>
                                                    <td class="border p-2 text-center">{{ $item->expiry_date ? $item->expiry_date->format('d/m/Y') : '-' }}</td>
                                                    <td class="border p-2 text-center">{{ $item->warranty_months ? $item->warranty_months . ' tháng' : '-' }}</td>
                                                </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    @if($import->note)
                                    <div class="mt-3 p-2 bg-yellow-50 rounded border border-yellow-100 text-xs text-yellow-800">
                                        <strong>Ghi chú:</strong> {{ $import->note }}
                                    </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $columnCount }}" class="px-4 py-8 text-center text-gray-500">
                                <i class="fas fa-inbox text-4xl mb-2"></i>
                                <p>Chưa có phiếu nhập kho nào.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($imports->hasPages())
            <div class="p-4 border-t border-gray-200">
                {{ $imports->withQueryString()->links() }}
            </div>
        @endif
    </div>
    <!-- Import Excel Modal -->
    <div id="importModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50 flex items-center justify-center">
        <div class="bg-white rounded-lg shadow-xl max-w-2xl w-full mx-4 max-h-[90vh] overflow-y-auto">
            <div class="p-6 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-semibold text-gray-900">
                        <i class="fas fa-file-excel text-green-600 mr-2"></i>Import Dữ Liệu từ Excel
                    </h3>
                    <button type="button" onclick="closeImportModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>

            <div class="p-6">
                <!-- Import Type Selector -->
                <div class="mb-6">
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        Chọn loại dữ liệu import <span class="text-red-500">*</span>
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label id="modalTypeProductsLabel" class="relative flex items-center p-3.5 border-2 border-blue-500 bg-blue-50/40 rounded-xl cursor-pointer transition-all">
                            <input type="radio" name="modal_import_type" value="products" checked onchange="switchModalImportType('products')" class="mr-3 text-blue-600 focus:ring-blue-500">
                            <div class="flex-1">
                                <div class="flex items-center">
                                    <i class="fas fa-box text-blue-600 text-xl mr-2.5"></i>
                                    <div>
                                        <div class="font-semibold text-gray-900 text-sm">Nhập kho sản phẩm</div>
                                        <div class="text-xs text-gray-500">Tạo phiếu nhập & tăng tồn kho</div>
                                    </div>
                                </div>
                            </div>
                        </label>
                        
                        <label id="modalTypeSerialsLabel" class="relative flex items-center p-3.5 border-2 border-gray-200 hover:border-emerald-400 rounded-xl cursor-pointer transition-all">
                            <input type="radio" name="modal_import_type" value="update_serials" onchange="switchModalImportType('update_serials')" class="mr-3 text-emerald-600 focus:ring-emerald-500">
                            <div class="flex-1">
                                <div class="flex items-center">
                                    <i class="fas fa-barcode text-emerald-600 text-xl mr-2.5"></i>
                                    <div>
                                        <div class="font-semibold text-gray-900 text-sm">Cập nhật Serial tồn kho</div>
                                        <div class="text-xs text-gray-500">Gán Serial cho hàng tồn (NOSERIAL)</div>
                                    </div>
                                </div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Template Download Products -->
                <div id="modalInfoProducts" class="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-xl">
                    <div class="flex items-start">
                        <i class="fas fa-info-circle text-blue-600 mt-1 mr-3"></i>
                        <div class="flex-1">
                            <h4 class="font-medium text-blue-900 mb-1">Mẫu Nhập kho sản phẩm</h4>
                            <p class="text-xs text-blue-700 mb-2">
                                Tự động tạo phiếu nhập kho và thêm số lượng sản phẩm vào kho theo cột <strong>Kho</strong> trong file.
                            </p>
                            <p class="text-xs text-blue-600 mb-3">
                                <i class="fas fa-lightbulb mr-1"></i> Có thể nhập nhiều Serial trên 1 dòng (cách nhau bởi dấu phẩy, chấm phẩy hoặc xuống dòng <code>Alt + Enter</code>).
                            </p>
                            <a href="{{ route('excel-import.template', 'products') }}"
                                class="inline-flex items-center px-4 py-2 text-xs font-semibold bg-blue-600 text-white rounded-lg hover:bg-blue-700 shadow-sm transition">
                                <i class="fas fa-download mr-1.5"></i> Tải file mẫu Nhập kho
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Template Download Update Serials -->
                <div id="modalInfoSerials" class="mb-6 p-4 bg-emerald-50 border border-emerald-200 rounded-xl hidden">
                    <div class="flex items-start">
                        <i class="fas fa-info-circle text-emerald-600 mt-1 mr-3"></i>
                        <div class="flex-1">
                            <h4 class="font-medium text-emerald-900 mb-1">Mẫu Cập nhật Serial tồn kho</h4>
                            <p class="text-xs text-emerald-700 mb-2">
                                Gán số Serial cho các sản phẩm <strong>chưa có serial đang tồn kho</strong>. Hệ thống <strong>KHÔNG</strong> tạo phiếu nhập mới và <strong>KHÔNG</strong> làm tăng số lượng tồn.
                            </p>
                            <p class="text-xs text-emerald-600 mb-3">
                                <i class="fas fa-lightbulb mr-1"></i> Cột <strong>Kho</strong> và <strong>Part Number</strong> cần khớp với mã SP có hàng chưa có serial trong kho.
                            </p>
                            <a href="{{ route('excel-import.template', 'update_serials') }}"
                                class="inline-flex items-center px-4 py-2 text-xs font-semibold bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 shadow-sm transition">
                                <i class="fas fa-download mr-1.5"></i> Tải file mẫu Cập nhật Serial
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Upload Form -->
                <form action="{{ route('excel-import.store') }}" method="POST" enctype="multipart/form-data"
                    id="importForm">
                    @csrf
                    <input type="hidden" name="type" id="modalImportType" value="products">

                    <!-- File Upload -->
                    <div class="mb-6">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Chọn file Excel <span class="text-red-500">*</span>
                        </label>

                        <div class="border-2 border-dashed border-gray-300 rounded-lg p-6 text-center hover:border-blue-500 transition-colors"
                            id="dropZone">
                            <input type="file" name="file" id="fileInput" accept=".xlsx,.xls" required class="hidden">

                            <div id="dropZoneContent">
                                <i class="fas fa-cloud-upload-alt text-4xl text-gray-400 mb-3"></i>
                                <p class="text-gray-600 mb-2">
                                    Kéo thả file vào đây hoặc
                                    <label for="fileInput"
                                        class="text-blue-600 hover:text-blue-700 cursor-pointer font-medium">
                                        chọn file
                                    </label>
                                </p>
                                <p class="text-sm text-gray-500">
                                    Hỗ trợ: .xlsx, .xls (Tối đa 10MB)
                                </p>
                            </div>

                            <div id="fileInfo" class="hidden">
                                <i class="fas fa-file-excel text-4xl text-green-600 mb-3"></i>
                                <p class="text-gray-900 font-medium" id="fileName"></p>
                                <p class="text-sm text-gray-500" id="fileSize"></p>
                                <button type="button" onclick="clearFile()"
                                    class="mt-3 text-sm text-red-600 hover:text-red-700">
                                    <i class="fas fa-times mr-1"></i>Xóa file
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <div class="flex justify-end gap-3">
                        <button type="button" onclick="closeImportModal()"
                            class="px-6 py-2 text-sm text-gray-700 bg-gray-200 rounded-lg hover:bg-gray-300">
                            <i class="fas fa-times mr-1"></i> Hủy
                        </button>
                        <button type="submit" id="submitBtn" disabled
                            class="px-6 py-2 text-sm text-white bg-green-600 rounded-lg hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed">
                            <i class="fas fa-upload mr-1"></i> Bắt đầu Import
                        </button>
                    </div>
                </form>
            </div>
        </div>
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

            // ===== Duyệt hàng loạt phiếu nhập =====
            const bulkBoxes = () => Array.from(document.querySelectorAll('.bulk-import-checkbox'));

            function refreshBulkApprove() {
                const btn = document.getElementById('bulkApproveBtn');
                if (!btn) return;
                const boxes = bulkBoxes();
                const checked = boxes.filter(b => b.checked).length;
                document.getElementById('bulkApproveCount').textContent = checked;
                btn.disabled = checked === 0;
                const all = document.getElementById('bulkSelectAll');
                all.checked = boxes.length > 0 && checked === boxes.length;
                all.indeterminate = checked > 0 && checked < boxes.length;
            }

            document.getElementById('bulkSelectAll')?.addEventListener('change', function () {
                bulkBoxes().forEach(b => b.checked = this.checked);
                refreshBulkApprove();
            });
            bulkBoxes().forEach(b => b.addEventListener('change', refreshBulkApprove));
            // Trình duyệt có thể giữ lại ô đã tích khi quay lại trang
            window.addEventListener('pageshow', refreshBulkApprove);

            async function bulkApproveImports() {
                const escapeHtml = s => String(s).replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';');
                const slips = bulkBoxes().filter(b => b.checked)
                    .map(b => ({ url: b.dataset.url, code: b.dataset.code, qty: Number(b.dataset.qty) }));
                if (slips.length === 0) return;

                const listHtml = slips.map(s => `<li>${escapeHtml(s.code)} (SL: ${s.qty.toLocaleString('vi-VN')})</li>`).join('');
                const confirmed = await Swal.fire({
                    title: `Duyệt ${slips.length} phiếu nhập kho?`,
                    html: `<ul style="text-align:left;max-height:220px;overflow:auto;list-style:disc;padding-left:1.5rem">${listHtml}</ul>
                           <p style="margin-top:12px">Hàng trong các phiếu này sẽ được nhập vào kho.</p>`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#27ae60',
                    cancelButtonColor: '#95a5a6',
                    confirmButtonText: `Duyệt ${slips.length} phiếu`,
                    cancelButtonText: 'Hủy'
                });
                if (!confirmed.isConfirmed) return;

                Swal.fire({
                    title: 'Đang duyệt...',
                    html: `<span id="bulkApproveProgress">0/${slips.length}</span><p>Vui lòng không đóng trang.</p>`,
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: () => Swal.showLoading()
                });

                // Duyệt lần lượt: các phiếu có thể cùng một PO nên không gửi song song
                const failed = [];
                for (let i = 0; i < slips.length; i++) {
                    const progress = document.getElementById('bulkApproveProgress');
                    if (progress) progress.textContent = `${i + 1}/${slips.length}: ${slips[i].code}`;
                    try {
                        const response = await fetch(slips[i].url, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                'Content-Type': 'application/json',
                                'Accept': 'application/json'
                            }
                        });
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok || !data.success) {
                            throw new Error(data.message || `Lỗi máy chủ (${response.status})`);
                        }
                    } catch (error) {
                        failed.push({ code: slips[i].code, message: error.message });
                    }
                }

                const okCount = slips.length - failed.length;
                const failedHtml = failed.map(f => `<li><strong>${escapeHtml(f.code)}</strong>: ${escapeHtml(f.message)}</li>`).join('');
                await Swal.fire({
                    title: failed.length === 0 ? 'Thành công!' : `Duyệt được ${okCount}/${slips.length} phiếu`,
                    html: failed.length === 0
                        ? `Đã duyệt ${okCount} phiếu nhập kho.`
                        : `<p>Các phiếu chưa duyệt được:</p><ul style="text-align:left;max-height:260px;overflow:auto;list-style:disc;padding-left:1.5rem">${failedHtml}</ul>`,
                    icon: failed.length === 0 ? 'success' : (okCount > 0 ? 'warning' : 'error'),
                    confirmButtonColor: '#27ae60'
                });
                window.location.reload();
            }

            function openImportModal() {

                document.getElementById('importModal').classList.remove('hidden');
            }

            function closeImportModal() {
                document.getElementById('importModal').classList.add('hidden');
                clearFile();
            }

            function switchModalImportType(type) {
                const typeInput = document.getElementById('modalImportType');
                const infoProducts = document.getElementById('modalInfoProducts');
                const infoSerials = document.getElementById('modalInfoSerials');
                const labelProducts = document.getElementById('modalTypeProductsLabel');
                const labelSerials = document.getElementById('modalTypeSerialsLabel');

                typeInput.value = type;

                if (type === 'products') {
                    infoProducts.classList.remove('hidden');
                    infoSerials.classList.add('hidden');
                    labelProducts.classList.add('border-blue-500', 'bg-blue-50/40');
                    labelProducts.classList.remove('border-gray-200');
                    labelSerials.classList.remove('border-emerald-500', 'bg-emerald-50/40');
                    labelSerials.classList.add('border-gray-200');
                } else {
                    infoProducts.classList.add('hidden');
                    infoSerials.classList.remove('hidden');
                    labelProducts.classList.remove('border-blue-500', 'bg-blue-50/40');
                    labelProducts.classList.add('border-gray-200');
                    labelSerials.classList.add('border-emerald-500', 'bg-emerald-50/40');
                    labelSerials.classList.remove('border-gray-200');
                }
            }


            const dropZone = document.getElementById('dropZone');
            const fileInput = document.getElementById('fileInput');
            const submitBtn = document.getElementById('submitBtn');
            const dropZoneContent = document.getElementById('dropZoneContent');
            const fileInfo = document.getElementById('fileInfo');

            fileInput.addEventListener('change', function (e) {
                if (this.files.length > 0) {
                    displayFileInfo(this.files[0]);
                }
            });

            // Drag and drop
            dropZone.addEventListener('dragover', function (e) {
                e.preventDefault();
                this.classList.add('border-blue-500', 'bg-blue-50');
            });

            dropZone.addEventListener('dragleave', function (e) {
                e.preventDefault();
                this.classList.remove('border-blue-500', 'bg-blue-50');
            });

            dropZone.addEventListener('drop', function (e) {
                e.preventDefault();
                this.classList.remove('border-blue-500', 'bg-blue-50');

                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    fileInput.files = files;
                    displayFileInfo(files[0]);
                }
            });

            function displayFileInfo(file) {
                const fileName = document.getElementById('fileName');
                const fileSize = document.getElementById('fileSize');

                fileName.textContent = file.name;
                fileSize.textContent = formatFileSize(file.size);

                dropZoneContent.classList.add('hidden');
                fileInfo.classList.remove('hidden');
                submitBtn.disabled = false;
            }

            function clearFile() {
                fileInput.value = '';
                dropZoneContent.classList.remove('hidden');
                fileInfo.classList.add('hidden');
                submitBtn.disabled = true;
            }

            function formatFileSize(bytes) {
                if (bytes === 0) return '0 Bytes';
                const k = 1024;
                const sizes = ['Bytes', 'KB', 'MB', 'GB'];
                const i = Math.floor(Math.log(bytes) / Math.log(k));
                return Math.round(bytes / Math.pow(k, i) * 100) / 100 + ' ' + sizes[i];
            }

            // Close modal on outside click
            document.getElementById('importModal').addEventListener('click', function (e) {
                if (e.target === this) {
                    closeImportModal();
                }
            });
        </script>
    @endpush
@endsection
