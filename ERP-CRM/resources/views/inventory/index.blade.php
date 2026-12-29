@extends('layouts.app')

@section('title', 'Tồn kho')
@section('page-title', 'Quản lý Tồn kho')

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.css" rel="stylesheet">
<style>
    .ts-wrapper.single .ts-control {
        padding: 6px 12px;
        border-radius: 0.5rem;
        border-color: #d1d5db;
        min-height: 38px;
        font-size: 0.875rem;
        background-color: #ffffff;
    }
    .ts-wrapper.single.focus .ts-control {
        border-color: #3b82f6;
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
    }
    .ts-dropdown {
        border-radius: 0.5rem;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        z-index: 50;
    }
    .ts-dropdown .option {
        padding: 8px 12px;
        font-size: 0.875rem;
    }
    .ts-dropdown .option.active {
        background-color: #eff6ff;
        color: #1d4ed8;
    }
</style>
@endpush

@section('content')
@php
    $activeTab = $activeTab ?? request('tab', 'runrate');
@endphp

    <div class="bg-white rounded-lg shadow-sm">
        <!-- Header & Filters -->
        <div class="p-3 sm:p-4 border-b border-gray-200 space-y-3">
            <div class="flex flex-col sm:flex-row gap-3">
                <!-- Search -->
                <div class="flex-1">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Tìm kiếm</label>
                    <div class="relative">
                        <form action="{{ route('inventory.index') }}" method="GET" class="flex gap-2">
                            <input type="text" name="search" value="{{ request('search') }}" placeholder="Tìm kiếm sản phẩm..."
                                class="w-full pl-10 pr-4 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent">
                            <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                            <input type="hidden" name="tab" value="{{ $activeTab }}">
                            <input type="hidden" name="vendor_id" value="{{ request('vendor_id') }}">
                            <input type="hidden" name="po_code" value="{{ request('po_code') }}">
                            <input type="hidden" name="sales_id" value="{{ request('sales_id') }}">
                            <input type="hidden" name="project_id" value="{{ request('project_id') }}">
                            <input type="hidden" name="runrate_view" value="{{ $runrateView ?? 'model' }}">
                            <input type="hidden" name="auto_switch_tab" value="1">
                            <button type="submit" class="inline-flex items-center justify-center px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark transition-colors text-sm font-medium whitespace-nowrap" title="Tìm kiếm">
                                <i class="fas fa-search mr-1.5"></i>Tìm
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <form action="{{ route('inventory.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-2">
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                <input type="hidden" name="search" value="{{ request('search') }}">
                <input type="hidden" name="warehouse_id" value="{{ request('warehouse_id') }}">
                <input type="hidden" name="runrate_view" value="{{ $runrateView ?? 'model' }}">
                <input type="hidden" name="auto_switch_tab" value="1">

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Hãng / nhà cung cấp</label>
                    <select id="filter_vendor_id" name="vendor_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
                        <option value="">Tất cả hãng</option>
                        @foreach($vendors as $vendor)
                            <option value="{{ $vendor->id }}" @selected((string) request('vendor_id') === (string) $vendor->id)>{{ $vendor->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Số PO</label>
                    <input name="po_code" value="{{ request('po_code') }}" placeholder="Nhập mã PO..." class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Sales PIC / người đặt / người giữ</label>
                    <select id="filter_sales_id" name="sales_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
                        <option value="">Tất cả Sales</option>
                        @php $duplicateSalesNames = $salesUsers->pluck('name')->duplicates()->all(); @endphp
                        @foreach($salesUsers as $user)
                            <option value="{{ $user->id }}" @selected((string) request('sales_id') === (string) $user->id)>{{ $user->name }}{{ $user->employee_code && in_array($user->name, $duplicateSalesNames, true) ? " ({$user->employee_code})" : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Dự án</label>
                    <select id="filter_project_id" name="project_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
                        <option value="">Tất cả dự án</option>
                        @foreach($projects as $project)
                            <option value="{{ $project->id }}" @selected((string) request('project_id') === (string) $project->id)>{{ $project->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-end gap-2">
                    <button type="submit" class="flex-1 px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark transition-colors text-sm font-medium"><i class="fas fa-filter mr-1"></i>Lọc</button>
                    <a href="{{ route('inventory.index', ['tab' => $activeTab]) }}" class="px-3 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200" title="Xóa bộ lọc"><i class="fas fa-undo"></i></a>
                </div>
            </form>

            <div class="flex flex-wrap justify-between items-center gap-2 pt-2">
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('inventory.export', request()->query()) }}"
                        class="inline-flex items-center justify-center px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-emerald-600 transition-colors text-sm">
                        <i class="fas fa-file-excel mr-2"></i>Xuất Excel
                    </a>
                    @if(auth()->user()->hasAnyRole(['super_admin', 'admin', 'warehouse_manager', 'warehouse_staff', 'sales_manager', 'sales_staff']) || in_array(auth()->user()->department, ['Warehouse', 'Sales'], true))
                        <a href="{{ route('tickets.hold-logs') }}"
                            class="inline-flex items-center justify-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors text-sm">
                            <i class="fas fa-user-lock mr-2"></i>Hàng đang giữ theo Sales
                        </a>
                    @endif
                </div>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <div class="border-b border-gray-200 bg-gray-50/50 flex flex-col sm:flex-row sm:justify-between sm:items-center pr-4">
            <nav class="-mb-px flex space-x-6 px-4" aria-label="Tabs">
                <a href="{{ route('inventory.index', array_merge(request()->except('auto_switch_tab'), ['tab' => 'project'])) }}"
                   class="{{ ($activeTab === 'project') ? 'border-primary text-primary border-b-2 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 font-medium' }} whitespace-nowrap py-3 px-1 text-sm transition-all flex items-center gap-1.5">
                    <span>Hàng dự án</span>
                    @if(isset($tabCounts['project']))
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-semibold {{ $activeTab === 'project' ? 'bg-primary text-white' : 'bg-gray-200 text-gray-700' }}">
                            {{ $tabCounts['project'] }}
                        </span>
                    @endif
                </a>
                <a href="{{ route('inventory.index', array_merge(request()->except('auto_switch_tab'), ['tab' => 'runrate'])) }}"
                   class="{{ ($activeTab === 'runrate') ? 'border-primary text-primary border-b-2 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 font-medium' }} whitespace-nowrap py-3 px-1 text-sm transition-all flex items-center gap-1.5">
                    <span>Hàng runrate</span>
                    @if(isset($tabCounts['runrate']))
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-semibold {{ $activeTab === 'runrate' ? 'bg-primary text-white' : 'bg-gray-200 text-gray-700' }}">
                            {{ $tabCounts['runrate'] }}
                        </span>
                    @endif
                </a>
                <a href="{{ route('inventory.index', array_merge(request()->except('auto_switch_tab'), ['tab' => 'license'])) }}"
                   class="{{ ($activeTab === 'license') ? 'border-primary text-primary border-b-2 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 font-medium' }} whitespace-nowrap py-3 px-1 text-sm transition-all flex items-center gap-1.5">
                    <span>Hàng license</span>
                    @if(isset($tabCounts['license']))
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-semibold {{ $activeTab === 'license' ? 'bg-primary text-white' : 'bg-gray-200 text-gray-700' }}">
                            {{ $tabCounts['license'] }}
                        </span>
                    @endif
                </a>
                <a href="{{ route('inventory.index', array_merge(request()->except('auto_switch_tab'), ['tab' => 'rmodel'])) }}"
                   class="{{ ($activeTab === 'rmodel') ? 'border-primary text-primary border-b-2 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 font-medium' }} whitespace-nowrap py-3 px-1 text-sm transition-all flex items-center gap-1.5">
                    <span>Hàng bảo hành</span>
                    @if(isset($tabCounts['rmodel']))
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-semibold {{ $activeTab === 'rmodel' ? 'bg-primary text-white' : 'bg-gray-200 text-gray-700' }}">
                            {{ $tabCounts['rmodel'] }}
                        </span>
                    @endif
                </a>
            </nav>
            @if(in_array($activeTab, ['project', 'runrate', 'license', 'rmodel']) && $canManageWarehouse)
                <div class="px-4 py-2 sm:py-0">
                    <button onclick="addCustomColumn('{{ $activeTab }}')" 
                            class="inline-flex items-center justify-center px-3 py-1.5 bg-blue-600 text-white rounded hover:bg-blue-700 transition-colors text-xs font-medium">
                        <i class="fas fa-plus mr-1"></i>Thêm cột cho {{ $activeTab === 'project' ? 'Hàng dự án' : ($activeTab === 'runrate' ? 'Hàng runrate' : ($activeTab === 'license' ? 'Hàng license' : 'Hàng bảo hành')) }}
                    </button>
                </div>
            @endif
        </div>

        @if(request()->filled('search') || request()->filled('vendor_id') || request()->filled('sales_id') || request()->filled('po_code') || request()->filled('project_id'))
            @php
                $otherTabsWithResults = collect($tabCounts ?? [])->filter(fn($c, $t) => $t !== $activeTab && $c > 0);
                $tabLabels = [
                    'project' => 'Hàng dự án',
                    'runrate' => 'Hàng runrate',
                    'license' => 'Hàng license',
                    'rmodel'  => 'Hàng bảo hành',
                ];
            @endphp
            @if($otherTabsWithResults->isNotEmpty())
                <div class="mx-4 mt-3 px-3.5 py-2.5 rounded-lg border border-amber-300 bg-amber-50 text-xs sm:text-sm text-amber-900 flex items-center justify-between flex-wrap gap-2 shadow-2xs">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-medium text-amber-800"><i class="fas fa-lightbulb text-amber-500 mr-1"></i>Có kết quả ở kho khác:</span>
                        @foreach($otherTabsWithResults as $tKey => $count)
                            <a href="{{ route('inventory.index', array_merge(request()->query(), ['tab' => $tKey])) }}" class="inline-flex items-center gap-1 font-semibold text-blue-700 hover:text-blue-900 bg-white border border-blue-200 rounded px-2.5 py-0.5 transition-colors shadow-2xs text-xs">
                                <i class="fas fa-arrow-right text-[10px] text-blue-500"></i> Xem {{ $tabLabels[$tKey] ?? $tKey }} ({{ $count }})
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        @endif

        @if($autoSelectedTab)
            @php
                $autoSelectedTabLabel = [
                    'project' => 'Hàng dự án',
                    'runrate' => 'Hàng runrate',
                    'license' => 'Hàng license',
                    'rmodel' => 'Hàng bảo hành',
                ][$autoSelectedTab];
            @endphp
            <div class="mx-4 mt-3 px-3 py-2 rounded-lg border border-blue-200 bg-blue-50 text-sm text-blue-800">
                <i class="fas fa-info-circle mr-1"></i>
                Không có kết quả ở tab ban đầu; hệ thống đã chuyển sang <strong>{{ $autoSelectedTabLabel }}</strong>, nơi có dữ liệu phù hợp.
            </div>
        @endif

        @if($activeTab === 'runrate')
            @include('inventory.partials.runrate-view-toggle')
        @endif

        @if(isset($filteredSummary))
            <div id="inventory-filtered-summary" class="mx-4 mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="bg-slate-50 border border-slate-200 rounded-lg px-3 py-2">
                    <p class="text-[11px] font-medium text-slate-500 uppercase">Tổng dòng (theo lọc)</p>
                    <p class="text-base font-bold text-slate-900">{{ number_format($filteredSummary['total_rows'] ?? 0) }}</p>
                </div>
                <div class="bg-blue-50 border border-blue-200 rounded-lg px-3 py-2">
                    <p class="text-[11px] font-medium text-blue-600 uppercase">Tổng SL tồn (theo lọc)</p>
                    <p class="text-base font-bold text-blue-900">{{ number_format($filteredSummary['total_quantity'] ?? 0) }}</p>
                </div>
                @if($activeTab === 'runrate' && ($runrateView ?? 'model') === 'model')
                    <div class="bg-teal-50 border border-teal-200 rounded-lg px-3 py-2">
                        <p class="text-[11px] font-medium text-teal-600 uppercase">Đã giữ / Khả dụng</p>
                        <p class="text-base font-bold text-teal-900">
                            <span class="text-orange-700">{{ number_format($filteredSummary['total_held_qty'] ?? 0) }}</span>
                            <span class="text-slate-400 mx-1">/</span>
                            <span class="text-teal-700">{{ number_format($filteredSummary['total_available_qty'] ?? 0) }}</span>
                        </p>
                    </div>
                @else
                    <div class="bg-indigo-50 border border-indigo-200 rounded-lg px-3 py-2">
                        <p class="text-[11px] font-medium text-indigo-600 uppercase">Tổng giá trị nhập (VND)</p>
                        <p class="text-base font-bold text-indigo-900">{{ number_format($filteredSummary['total_import_vnd'] ?? 0, 0, ',', '.') }}đ</p>
                    </div>
                @endif
                <div class="bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2">
                    <p class="text-[11px] font-medium text-emerald-600 uppercase">Tổng giá trị nhập (USD)</p>
                    <p class="text-base font-bold text-emerald-900">
                        ${{ number_format($filteredSummary['total_import_usd'] ?? 0, 2, ',', '.') }}
                        @if($activeTab === 'runrate' && ($runrateView ?? 'model') === 'model' && ($filteredSummary['total_import_vnd'] ?? 0) > 0)
                            <span class="block text-xs font-semibold text-emerald-700">{{ number_format($filteredSummary['total_import_vnd'], 0, ',', '.') }}đ</span>
                        @endif
                    </p>
                </div>
            </div>
        @endif

        @if($activeTab === 'runrate' && ($runrateView ?? 'model') === 'model' && $runrateModelRows)
            @include('inventory.partials.runrate-model-summary', ['rows' => $runrateModelRows])

        <!-- Tab 1 & 2 & 3: Project, Runrate and License detailed lists -->
        @elseif(in_array($activeTab, ['project', 'runrate', 'license']))
            @php
                $items = match($activeTab) {
                    'project' => $projectItems,
                    'runrate' => $runrateItems,
                    'license' => $licenseItems,
                };
                $cols = match($activeTab) {
                    'project' => $projectColumns,
                    'runrate' => $runrateColumns,
                    'license' => $licenseColumns,
                };
            @endphp
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr class="divide-x divide-gray-200">
                            <th class="px-3 py-2.5 text-center text-xs font-semibold text-gray-600 uppercase w-12">STT</th>
                            <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[200px]">Tên thiết bị</th>
                            <th class="px-3 py-2.5 text-center text-xs font-semibold text-gray-600 uppercase w-16">Số lượng</th>
                            <th class="px-3 py-2.5 text-right text-xs font-semibold text-gray-600 uppercase whitespace-nowrap">Giá nhập</th>
                            <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[120px]">Kho</th>
                            <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[150px]">Hãng / NCC</th>
                            <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Người đặt hàng</th>
                            <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Số PO</th>
                            <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">
                                <span class="inline-flex items-center gap-1 cursor-pointer" onclick="showProjectRuleHelp()" title="Click để xem chi tiết quy tắc hiển thị">
                                    Dự án
                                    <i class="fas fa-question-circle text-gray-400 hover:text-primary text-xs"></i>
                                </span>
                            </th>
                            @if($activeTab === 'project')
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[180px]">End User</th>
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[150px]" title="Đơn không gắn dự án thì hiện Sales phụ trách đơn">Người phụ trách dự án</th>
                            @endif
                            @if(in_array($activeTab, ['runrate', 'license']))
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[150px]">Người giữ thiết bị</th>
                            @endif
                            <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[200px]">Ghi chú hệ thống</th>
                            @if($activeTab === 'license')
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[130px]">Loại license</th>
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[180px]">File license</th>
                            @endif
                            @if(in_array($activeTab, ['runrate', 'license']))
                                <th class="px-3 py-2.5 text-center text-xs font-semibold text-gray-600 uppercase w-28">Thao tác</th>
                            @endif
                            
                            <!-- Custom columns headers -->
                            @foreach($cols as $col)
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[150px] relative group">
                                    <div class="flex items-center justify-between">
                                        <span>{{ $col->name }}</span>
                                        <button onclick="deleteCustomColumn({{ $col->id }}, '{{ $col->name }}')" 
                                                class="text-red-500 hover:text-red-700 opacity-0 group-hover:opacity-100 transition-opacity ml-1" 
                                                title="Xóa cột này">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        @php
                            $lastVendorKey = null;
                            $lastProjectStockGroupKey = null;
                            $columnCount = 10 + (in_array($activeTab, ['project', 'runrate', 'license']) ? 2 : 0) + ($activeTab === 'license' ? 2 : 0) + $cols->count();
                            $canEditItemPoCode = auth()->user()?->hasAnyRole(['super_admin', 'admin']);
                        @endphp
                        @forelse($items as $item)
                            @php
                                $vendor = $item->import?->supplier ?: $item->import?->purchaseOrder?->supplier;
                                $vendorKey = $vendor?->id ?: 'unknown';
                                $purchaseOrder = $item->purchase_order;
                                // PO gom nhiều SO không có sale_id: lấy SO qua yêu cầu đặt hàng của dòng PO (như project_name)
                                $sale = $item->sale_order_request_item?->saleOrderRequest?->sale ?: $purchaseOrder?->sale;
                                $project = $sale?->project;
                                $projectStockGroupKey = implode('|', [
                                    $project?->id ?: ($item->project_name ?: 'unknown-project'),
                                    $sale?->id ?: 'no-sales-order',
                                    $item->purchase_order_code ?: 'no-purchase-order',
                                ]);
                            @endphp
                            @if($activeTab === 'project' && $projectStockGroupKey !== $lastProjectStockGroupKey)
                                <tr class="bg-indigo-50/80 border-y border-indigo-100">
                                    <td colspan="{{ $columnCount }}" class="px-3 py-2 text-xs font-bold text-indigo-900">
                                        <i class="fas fa-folder-open mr-1"></i>
                                        {{ $project ? 'Dự án: ' . $project->name : ($item->project_name ? 'Chưa gắn dự án – ' . $item->project_name : 'Chưa xác định dự án') }}
                                        <span class="font-normal text-indigo-700">| Đơn Sales: {{ $sale?->code ?: 'Chưa liên kết' }}</span>
                                        <span class="font-normal text-indigo-700">| PO: {{ $item->purchase_order_code ?: 'Chưa xác định' }}</span>
                                    </td>
                                </tr>
                                @php $lastProjectStockGroupKey = $projectStockGroupKey; @endphp
                            @elseif($activeTab !== 'project' && $vendorKey !== $lastVendorKey)
                                <tr class="bg-blue-50/70 border-y border-blue-100">
                                    <td colspan="{{ $columnCount }}" class="px-3 py-2 text-xs font-bold text-blue-800">
                                        <i class="fas fa-building mr-1"></i>Hãng / nhà cung cấp: {{ $vendor?->name ?: 'Chưa xác định nguồn hàng' }}
                                    </td>
                                </tr>
                                @php $lastVendorKey = $vendorKey; @endphp
                            @endif
                            <tr class="hover:bg-gray-50 divide-x divide-gray-100">
                                <td class="px-3 py-2 text-center text-gray-500">
                                    {{ ($items->currentPage() - 1) * $items->perPage() + $loop->iteration }}
                                </td>
                                <td class="px-3 py-2">
                                    <div class="font-medium text-gray-900">{{ $item->product->name }}</div>
                                    @include('inventory.partials.import-notes', ['notes' => \App\Models\ProductItem::importNotes(explode('#;#', (string) $item->import_comments))])
                                    <div class="text-xs text-gray-500 flex flex-col gap-y-1 mt-1">
                                        <span>Mã: {{ $item->product->code }}</span>
                                        @php
                                             // Dòng gộp có thể vừa có serial thật vừa có thiết bị chưa có serial (mã tạm NOSERIAL):
                                             // vẫn hiện serial thật, chỉ ẩn mã tạm và ghi số lượng chưa có serial.
                                             $allSkus = array_filter(array_map('trim', explode(',', (string) $item->sku)));
                                             $serialsList = array_values(array_filter($allSkus, fn ($s) => !str_starts_with($s, \App\Models\ProductItem::NO_SKU_PREFIX) && !str_starts_with($s, \App\Models\ProductItem::OLD_NO_SKU_PREFIX)));
                                             $noSerialCount = max(0, (int) $item->quantity - count($serialsList));
                                        @endphp
                                        @if(count($serialsList) > 0)
                                            <div class="flex flex-wrap gap-1 items-center">
                                                <span class="text-xs text-gray-500 mr-1">S/N:</span>
                                                @if(count($serialsList) <= 3)
                                                    @foreach($serialsList as $serial)
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-800 border border-gray-200">
                                                            {{ $serial }}
                                                        </span>
                                                    @endforeach
                                                @else
                                                    @foreach(array_slice($serialsList, 0, 2) as $serial)
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-800 border border-gray-200">
                                                            {{ $serial }}
                                                        </span>
                                                    @endforeach
                                                    
                                                    @php $uniqueId = 'serials_p_' . uniqid(); @endphp
                                                    <span class="inline-flex items-center">
                                                        <button onclick="toggleSerials('{{ $uniqueId }}')" class="text-xs text-primary font-semibold hover:underline focus:outline-none">
                                                            + xem thêm {{ count($serialsList) - 2 }} SN
                                                        </button>
                                                    </span>
                                                    <div id="{{ $uniqueId }}" class="hidden w-full mt-1 flex flex-wrap gap-1">
                                                        @foreach(array_slice($serialsList, 2) as $serial)
                                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-800 border border-gray-200">
                                                                {{ $serial }}
                                                            </span>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </div>
                                            @if($noSerialCount > 0)
                                                <span class="text-gray-400">+ {{ $noSerialCount }} chưa có serial</span>
                                            @endif
                                        @else
                                            <span class="text-gray-400">Không serial</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 py-2 text-center text-gray-900 font-medium">
                                    {{ $item->quantity }}
                                </td>
                                <td class="px-3 py-2 text-right whitespace-nowrap text-gray-800 font-medium">
                                    @if(($item->unit_import_price ?? 0) > 0)
                                        @if($item->import_price_is_usd)
                                            ${{ number_format($item->unit_import_price, 2, ',', '.') }}
                                        @else
                                            {{ number_format($item->unit_import_price, 0, ',', '.') }}đ
                                        @endif
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-gray-700 font-medium">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-50 text-blue-700">
                                        {{ $item->warehouse->name ?? '-' }}
                                    </span>
                                </td>
                                <td class="px-3 py-2 text-gray-700">
                                    <span class="font-medium">{{ $vendor?->name ?: 'Chưa xác định' }}</span>
                                </td>
                                <td class="px-3 py-2 text-gray-700">
                                    {{ $item->order_creator_name ?: '-' }}
                                </td>
                                <td class="px-3 py-2 text-gray-700 font-mono text-xs">
                                    {{ $item->purchase_order_code ?: '-' }}
                                    @if($canEditItemPoCode)
                                        <button type="button" onclick="openItemPoCodeModal(this)"
                                                data-pairs="{{ $item->item_serial_pairs }}"
                                                data-po="{{ $item->purchase_order_code }}"
                                                data-product="{{ $item->product->code ?? '' }}"
                                                class="ml-1 text-blue-500 hover:text-blue-700" title="Sửa Số PO cho từng S/N của dòng này">
                                            <i class="fas fa-pen text-[10px]"></i>
                                        </button>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-gray-700">
                                    {{ ($activeTab === 'project' ? $item->linked_project_label : $item->project_name) ?: '-' }}
                                </td>
                                @if($activeTab === 'project')
                                    <td class="px-3 py-2 text-gray-700">{{ $item->end_user_name ?: '-' }}</td>
                                    <td class="px-3 py-2 text-gray-700">{{ $item->project_owner_name ?: '-' }}</td>
                                @endif
                                @if(in_array($activeTab, ['runrate', 'license']))
                                    <td class="px-3 py-1.5">
                                        @if($item->borrower_display)
                                            <span class="inline-flex items-center gap-1 text-sm font-medium text-amber-800 bg-amber-50 px-2 py-1 rounded"><i class="fas fa-user-clock text-amber-600"></i>{{ $item->borrower_display }}</span>
                                        @else
                                            <span class="text-sm text-gray-400">Chưa phân bổ</span>
                                        @endif
                                    </td>
                                @endif
                                <td class="px-3 py-1.5">
                                    @include('inventory.partials.system-comment', ['comment' => $item->comments])
                                </td>
                                @if($activeTab === 'license')
                                    @php
                                        // Loại license: kho chọn; nếu chưa chọn thì gợi ý theo phân loại SP trên đơn bán
                                        $licenseType = $item->custom_fields['license_type'] ?? null;
                                        $suggestedLicenseType = null;
                                        if (!$licenseType) {
                                            $dealType = $item->purchase_order?->items->firstWhere('product_id', $item->product_id)?->saleOrderRequestItem?->saleItem?->deal_item_type;
                                            $suggestedLicenseType = match (true) {
                                                $dealType === 'license_newbuy' => 'new_buy',
                                                in_array($dealType, ['license_renewal_ontime', 'license_renewal_overdue', 'license_vnet', 'coterm_invalid_sku', 'coterm_overdue'], true) => 'renewal',
                                                default => null,
                                            };
                                        }
                                        $shownLicenseType = $licenseType ?: $suggestedLicenseType;
                                    @endphp
                                    <td class="px-3 py-1.5">
                                        <select class="w-full text-xs border border-gray-200 rounded px-1.5 py-1 {{ $shownLicenseType === 'renewal' ? 'bg-blue-50 text-blue-800' : ($shownLicenseType === 'new_buy' ? 'bg-emerald-50 text-emerald-800' : 'bg-white') }}"
                                                data-item-id="{{ $item->item_ids }}" data-custom-key="license_type"
                                                data-last-value="{{ $licenseType ?? '' }}"
                                                @disabled(!$canManageWarehouse)
                                                onchange="saveItemField(this)">
                                            <option value="">-- Chọn --</option>
                                            <option value="new_buy" @selected($shownLicenseType === 'new_buy')>New buy</option>
                                            <option value="renewal" @selected($shownLicenseType === 'renewal')>Renewal</option>
                                        </select>
                                        @if(!$licenseType && $suggestedLicenseType)
                                            <span class="block text-[10px] text-gray-400 italic mt-0.5">Gợi ý theo đơn bán – chọn để lưu</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-1.5">
                                        @forelse($item->license_files as $lf)
                                            <div class="flex items-center gap-1.5 mb-1 last:mb-0">
                                                <span class="text-xs text-gray-700 truncate max-w-[140px]" title="{{ $lf['name'] }}"><i class="fas fa-file-alt text-indigo-500 mr-0.5"></i>{{ $lf['name'] }}</span>
                                                <a href="{{ route('purchase-orders.items.preview-license', [$lf['item_id'], $lf['index']]) }}" target="_blank"
                                                   class="px-1.5 py-0.5 text-[10px] font-bold rounded bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100" title="Xem / In">
                                                    <i class="fas fa-print"></i> Xem/In
                                                </a>
                                                <a href="{{ route('purchase-orders.items.download-license', [$lf['item_id'], $lf['index']]) }}"
                                                   class="px-1.5 py-0.5 text-[10px] font-bold rounded bg-gray-50 text-gray-700 border border-gray-200 hover:bg-gray-100" title="Tải về">
                                                    <i class="fas fa-download"></i>
                                                </a>
                                            </div>
                                        @empty
                                            <span class="text-xs text-gray-400 italic">Chưa có file</span>
                                        @endforelse
                                    </td>
                                @endif
                                @if(in_array($activeTab, ['runrate', 'license']))
                                    <td class="px-3 py-2 text-center whitespace-nowrap">
                                        <div class="flex items-center justify-center gap-1.5 flex-wrap">
                                            <a href="{{ route('tickets.create', ['product_id' => $item->product_id]) }}" class="inline-flex items-center px-2 py-1 bg-teal-50 text-teal-700 hover:bg-teal-100 hover:text-teal-800 rounded text-xs font-bold transition-all border border-teal-200" title="Yêu cầu giữ sản phẩm này">
                                                <i class="fas fa-people-arrows mr-1"></i> Giữ hàng
                                            </a>
                                            @php
                                                $currentUserName = auth()->user()?->name;
                                                $myHeldQty = 0;
                                                if ($currentUserName && isset($item->borrower_allocations_map[$currentUserName])) {
                                                    $myHeldQty = (int)$item->borrower_allocations_map[$currentUserName];
                                                }
                                            @endphp
                                            @if($myHeldQty > 0)
                                                <a href="{{ route('sales.create', ['from_stock_product_id' => $item->product_id, 'from_stock_qty' => $myHeldQty]) }}" class="inline-flex items-center px-2 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-xs font-bold transition-all shadow-xs" title="Tạo đơn hàng bán từ {{ $myHeldQty }} sản phẩm bạn đang giữ">
                                                    <i class="fas fa-file-invoice-dollar mr-1"></i> Tạo đơn bán ({{ $myHeldQty }})
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                @endif
                                
                                <!-- Custom columns inputs -->
                                @foreach($cols as $col)
                                    <td class="px-3 py-1.5">
                                        @php
                                            $val = $item->custom_fields[$col->key] ?? '';
                                        @endphp
                                        <input type="text" value="{{ $val }}" 
                                               placeholder="..." 
                                               class="w-full bg-transparent border border-transparent hover:border-gray-200 focus:border-primary focus:bg-white focus:ring-1 focus:ring-primary rounded px-2 py-1 text-sm transition-all"
                                               data-item-id="{{ $item->item_ids }}" data-custom-key="{{ $col->key }}"
                                               @readonly(!$canManageWarehouse)
                                               onblur="saveItemField(this)">
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $columnCount }}" class="px-4 py-8 text-center text-gray-500">
                                    <i class="fas fa-boxes text-4xl mb-2"></i>
                                    <p>Không có dữ liệu thiết bị nào</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            @if($items->hasPages())
                <div class="px-4 py-3 border-t border-gray-200">
                    {{ $items->appends(request()->query())->links() }}
                </div>
            @endif

        <!-- Tab 4: R & NFR Model (Hàng bảo hành) -->
        @elseif($activeTab === 'rmodel')
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr class="divide-x divide-gray-200">
                            <th class="px-3 py-2.5 text-center text-xs font-semibold text-gray-600 uppercase w-12">STT</th>
                            <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[200px]">Tên thiết bị</th>
                            <th class="px-3 py-2.5 text-center text-xs font-semibold text-gray-600 uppercase w-16">Số lượng</th>
                            <th class="px-3 py-2.5 text-right text-xs font-semibold text-gray-600 uppercase whitespace-nowrap">Giá nhập</th>
                            <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[120px]">Kho</th>
                            <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase">Người đặt hàng</th>

                            <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[200px]">Ghi chú hệ thống</th>
                            
                            <!-- Custom columns headers -->
                            @foreach($rmodelColumns as $col)
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase min-w-[150px] relative group">
                                    <div class="flex items-center justify-between">
                                        <span>{{ $col->name }}</span>
                                        <button onclick="deleteCustomColumn({{ $col->id }}, '{{ $col->name }}')" 
                                                class="text-red-500 hover:text-red-700 opacity-0 group-hover:opacity-100 transition-opacity ml-1" 
                                                title="Xóa cột này">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        @forelse($rmodelItems as $item)
                            <tr class="hover:bg-gray-50 divide-x divide-gray-100">
                                <td class="px-3 py-2 text-center text-gray-500">
                                    {{ ($rmodelItems->currentPage() - 1) * $rmodelItems->perPage() + $loop->iteration }}
                                </td>
                                <td class="px-3 py-2">
                                    <div class="font-medium text-gray-900">{{ $item->product->name }}</div>
                                    @include('inventory.partials.import-notes', ['notes' => \App\Models\ProductItem::importNotes(explode('#;#', (string) $item->import_comments))])
                                    <div class="text-xs text-gray-500 flex flex-col gap-y-1 mt-1">
                                        <span>Mã: {{ $item->product->code }}</span>
                                        @php
                                             // Dòng gộp có thể vừa có serial thật vừa có thiết bị chưa có serial (mã tạm NOSERIAL):
                                             // vẫn hiện serial thật, chỉ ẩn mã tạm và ghi số lượng chưa có serial.
                                             $allSkus = array_filter(array_map('trim', explode(',', (string) $item->sku)));
                                             $serialsList = array_values(array_filter($allSkus, fn ($s) => !str_starts_with($s, \App\Models\ProductItem::NO_SKU_PREFIX) && !str_starts_with($s, \App\Models\ProductItem::OLD_NO_SKU_PREFIX)));
                                             $noSerialCount = max(0, (int) $item->quantity - count($serialsList));
                                        @endphp
                                        @if(count($serialsList) > 0)
                                            <div class="flex flex-wrap gap-1 items-center">
                                                <span class="text-xs text-gray-500 mr-1">S/N:</span>
                                                @if(count($serialsList) <= 3)
                                                    @foreach($serialsList as $serial)
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-800 border border-gray-200">
                                                            {{ $serial }}
                                                        </span>
                                                    @endforeach
                                                @else
                                                    @foreach(array_slice($serialsList, 0, 2) as $serial)
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-800 border border-gray-200">
                                                            {{ $serial }}
                                                        </span>
                                                    @endforeach
                                                    
                                                    @php $uniqueId = 'serials_r_' . uniqid(); @endphp
                                                    <span class="inline-flex items-center">
                                                        <button onclick="toggleSerials('{{ $uniqueId }}')" class="text-xs text-primary font-semibold hover:underline focus:outline-none">
                                                            + xem thêm {{ count($serialsList) - 2 }} SN
                                                        </button>
                                                    </span>
                                                    <div id="{{ $uniqueId }}" class="hidden w-full mt-1 flex flex-wrap gap-1">
                                                        @foreach(array_slice($serialsList, 2) as $serial)
                                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-800 border border-gray-200">
                                                                {{ $serial }}
                                                            </span>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </div>
                                            @if($noSerialCount > 0)
                                                <span class="text-gray-400">+ {{ $noSerialCount }} chưa có serial</span>
                                            @endif
                                        @else
                                            <span class="text-gray-400">Không serial</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 py-2 text-center text-gray-900 font-medium">
                                    {{ $item->quantity }}
                                </td>
                                <td class="px-3 py-2 text-right whitespace-nowrap text-gray-800 font-medium">
                                    @if(($item->unit_import_price ?? 0) > 0)
                                        @if($item->import_price_is_usd)
                                            ${{ number_format($item->unit_import_price, 2, ',', '.') }}
                                        @else
                                            {{ number_format($item->unit_import_price, 0, ',', '.') }}đ
                                        @endif
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-gray-700 font-medium">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-50 text-blue-700">
                                        {{ $item->warehouse->name ?? '-' }}
                                    </span>
                                </td>
                                <td class="px-3 py-2 text-gray-700">
                                    {{ $item->r_model_orderer_info ?: '-' }}
                                </td>
                                <td class="px-3 py-1.5">
                                    @include('inventory.partials.system-comment', ['comment' => $item->comments])
                                </td>
                                
                                <!-- Custom columns inputs -->
                                @foreach($rmodelColumns as $col)
                                    <td class="px-3 py-1.5">
                                        @php
                                            $val = $item->custom_fields[$col->key] ?? '';
                                        @endphp
                                        <input type="text" value="{{ $val }}" 
                                               placeholder="..." 
                                               class="w-full bg-transparent border border-transparent hover:border-gray-200 focus:border-primary focus:bg-white focus:ring-1 focus:ring-primary rounded px-2 py-1 text-sm transition-all"
                                               data-item-id="{{ $item->item_ids }}" data-custom-key="{{ $col->key }}"
                                               @readonly(!$canManageWarehouse)
                                               onblur="saveItemField(this)">
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ 6 + count($rmodelColumns) }}" class="px-4 py-8 text-center text-gray-500">
                                    <i class="fas fa-boxes text-4xl mb-2"></i>
                                    <p>Không có dữ liệu thiết bị nào</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            @if($rmodelItems->hasPages())
                <div class="px-4 py-3 border-t border-gray-200">
                    {{ $rmodelItems->appends(request()->query())->links() }}
                </div>
            @endif
        @endif
    </div>

    @if(auth()->user()?->hasAnyRole(['super_admin', 'admin']))
        {{-- Quản trị viên sửa Số PO riêng cho từng S/N (VD hàng tồn "FTN STOCK" đã tìm được PO thật) --}}
        <div id="itemPoCodeModal" class="fixed inset-0 z-50 hidden flex items-center justify-center bg-black/40 p-4">
            <div class="bg-white rounded-xl shadow-xl w-full max-w-lg">
                <div class="px-5 py-4 border-b flex items-center justify-between">
                    <h3 class="font-semibold text-gray-800">Sửa Số PO theo S/N <span id="itemPoCodeProduct" class="text-blue-600"></span></h3>
                    <button type="button" onclick="closeItemPoCodeModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                </div>
                <div class="px-5 py-4 space-y-3">
                    <p class="text-xs text-gray-500">Số PO hiện tại: <span id="itemPoCodeCurrent" class="font-mono font-semibold text-gray-800"></span></p>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="text-xs font-semibold text-gray-700">Chọn S/N cần đổi</label>
                            <label class="text-xs text-gray-600 inline-flex items-center gap-1 cursor-pointer">
                                <input type="checkbox" id="itemPoCodeCheckAll" onchange="document.querySelectorAll('.item-po-code-check').forEach(cb => cb.checked = this.checked)"> Chọn tất cả
                            </label>
                        </div>
                        <div id="itemPoCodeSerials" class="max-h-56 overflow-y-auto border border-gray-200 rounded-lg p-2 grid grid-cols-2 gap-1"></div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Số PO mới</label>
                        <input type="text" id="itemPoCodeInput" list="itemPoCodeOptions" maxlength="100" placeholder="Nhập / chọn Số PO..."
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                        <datalist id="itemPoCodeOptions">
                            @foreach(\App\Models\PurchaseOrder::where('status', '!=', 'cancelled')->orderByDesc('id')->limit(300)->pluck('code') as $poOption)
                                <option value="{{ $poOption }}">
                            @endforeach
                        </datalist>
                        <p class="text-[11px] text-gray-500 mt-1">Để trống = bỏ Số PO riêng, S/N quay về Số PO của phiếu nhập. Chỉ đổi Số PO hiển thị / gom tồn kho, không đổi liên kết PO gốc.</p>
                    </div>
                </div>
                <div class="px-5 py-3 bg-gray-50 border-t flex justify-end gap-2 rounded-b-xl">
                    <button type="button" onclick="closeItemPoCodeModal()" class="px-4 py-2 text-sm bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Hủy</button>
                    <button type="button" id="itemPoCodeSaveBtn" onclick="saveItemPoCode()" class="px-4 py-2 text-sm font-semibold text-white bg-blue-600 rounded-lg hover:bg-blue-700">Lưu</button>
                </div>
            </div>
        </div>
    @endif

    <!-- Scripts for Searchable Dropdowns (TomSelect), Inline Editing & Custom Columns -->
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const selectConfigs = [
                { id: '#filter_vendor_id', placeholder: 'Tất cả hãng / NCC...' },
                { id: '#filter_sales_id', placeholder: 'Tất cả Sales...' },
                { id: '#filter_project_id', placeholder: 'Tất cả dự án...' }
            ];

            selectConfigs.forEach(cfg => {
                const el = document.querySelector(cfg.id);
                if (el && typeof TomSelect !== 'undefined') {
                    new TomSelect(el, {
                        placeholder: cfg.placeholder,
                        allowEmptyOption: true,
                        maxOptions: 500,
                        create: false,
                        render: {
                            no_results: function() {
                                return '<div class="no-results p-2 text-xs text-gray-500">Không tìm thấy kết quả</div>';
                            }
                        }
                    });
                }
            });
        });

        // === Sửa Số PO theo S/N ===
        function openItemPoCodeModal(btn) {
            const container = document.getElementById('itemPoCodeSerials');
            container.innerHTML = '';
            const pairs = (btn.dataset.pairs || '').split('||').filter(Boolean);
            pairs.forEach(pair => {
                const [id, sku] = pair.split('::');
                const isNoSerial = /^(NOSERIAL_|NOSKU)/.test(sku || '');
                const label = document.createElement('label');
                label.className = 'flex items-center gap-1.5 text-xs font-mono px-1.5 py-1 rounded hover:bg-gray-50 cursor-pointer';
                const cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.className = 'item-po-code-check';
                cb.value = id;
                cb.checked = pairs.length === 1;
                const text = document.createElement('span');
                text.textContent = isNoSerial ? '(Chưa có serial)' : sku;
                if (isNoSerial) text.className = 'text-gray-400 italic';
                label.append(cb, text);
                container.appendChild(label);
            });
            document.getElementById('itemPoCodeCheckAll').checked = pairs.length === 1;
            document.getElementById('itemPoCodeProduct').textContent = btn.dataset.product || '';
            document.getElementById('itemPoCodeCurrent').textContent = btn.dataset.po || '-';
            document.getElementById('itemPoCodeInput').value = '';
            document.getElementById('itemPoCodeModal').classList.remove('hidden');
        }

        function closeItemPoCodeModal() {
            document.getElementById('itemPoCodeModal').classList.add('hidden');
        }

        function saveItemPoCode() {
            const itemIds = Array.from(document.querySelectorAll('.item-po-code-check:checked')).map(cb => parseInt(cb.value, 10));
            if (!itemIds.length) {
                showToast('Vui lòng chọn ít nhất 1 S/N', 'error');
                return;
            }
            const btn = document.getElementById('itemPoCodeSaveBtn');
            btn.disabled = true;
            fetch(@json(route('inventory.items.po-code')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ item_ids: itemIds, po_code: document.getElementById('itemPoCodeInput').value.trim() })
            })
            .then(async response => {
                const data = await response.json();
                if (!response.ok || !data.success) {
                    throw new Error(data.message || 'Không thể cập nhật Số PO');
                }
                showToast(data.message, 'success');
                // Dòng tồn kho gom theo Số PO: tải lại để S/N chuyển sang đúng nhóm PO mới
                setTimeout(() => window.location.reload(), 800);
            })
            .catch(error => {
                btn.disabled = false;
                showToast(error.message, 'error');
            });
        }

        // Simple elegant Toast Notification
        function showToast(message, type = 'success') {
            const toast = document.createElement('div');
            toast.className = `fixed bottom-4 right-4 z-50 flex items-center px-4 py-3 rounded-lg shadow-lg text-white text-sm transition-all duration-300 transform translate-y-2 opacity-0 ${
                type === 'success' ? 'bg-green-600' : 'bg-red-600'
            }`;
            toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'} mr-2"></i> ${message}`;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.classList.remove('translate-y-2', 'opacity-0');
            }, 10);

            setTimeout(() => {
                toast.classList.add('opacity-0', 'translate-y-2');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // AJAX update for warehouse-managed custom fields only. Borrower
        // allocation is handled exclusively by the approved borrow-ticket flow.
        function saveItemField(element) {
            const itemId = element.getAttribute('data-item-id');
            const field = element.getAttribute('data-field');
            const customKey = element.getAttribute('data-custom-key');
            const value = element.value;

            // Only update if value changes
            if (element.getAttribute('data-last-value') === value) {
                return;
            }

            let payload = {};
            if (customKey) {
                payload['custom_fields'] = {};
                payload['custom_fields'][customKey] = value;
            } else {
                payload[field] = value;
            }

            // Highlight editing cell
            element.classList.add('bg-yellow-50');

            fetch(`/inventory/items/${itemId}`, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify(payload)
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    element.setAttribute('data-last-value', value);
                    element.classList.remove('bg-yellow-50');
                    element.classList.add('bg-green-50');
                    setTimeout(() => element.classList.remove('bg-green-50'), 1000);
                    showToast('Đã lưu thành công', 'success');
                } else {
                    throw new Error(data.message || 'Lỗi không xác định');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                element.classList.remove('bg-yellow-50');
                element.classList.add('bg-red-50');
                showToast('Không thể lưu giá trị', 'error');
            });
        }

        // Initialize last values to avoid duplicate updates
        document.querySelectorAll('input[data-item-id]').forEach(input => {
            input.setAttribute('data-last-value', input.value);
        });

        // Add custom column dialog
        function addCustomColumn(tab) {
            const columnName = prompt("Nhập tên cột mới cần thêm:");
            if (!columnName || columnName.trim() === '') {
                return;
            }

            fetch(`/inventory/custom-columns`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    tab: tab,
                    name: columnName.trim()
                })
            })
            .then(response => {
                if (!response.ok) {
                    return response.json().then(err => { throw new Error(err.message || 'Lỗi máy chủ') });
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    throw new Error(data.message || 'Lỗi không xác định');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert(error.message || 'Có lỗi xảy ra khi thêm cột.');
            });
        }

        // Delete custom column dialog
        function deleteCustomColumn(id, name) {
            if (!confirm(`Bạn có chắc chắn muốn xóa cột "${name}"? Tất cả dữ liệu của cột này trên toàn bộ thiết bị sẽ bị xóa vĩnh viễn khỏi database.`)) {
                return;
            }

            fetch(`/inventory/custom-columns/${id}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Không thể xóa cột');
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    throw new Error(data.message || 'Lỗi không xác định');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert(error.message || 'Có lỗi xảy ra khi xóa cột.');
            });
        }

        // Show Project / End User displaying rules SweetAlert
        function showProjectRuleHelp() {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Quy tắc hiển thị Dự án / End User',
                    html: `
                        <div class="text-left text-sm space-y-3" style="line-height: 1.6;">
                            <p><strong>1. Ưu tiên 1 (Dự án liên kết):</strong> Mã dự án - Tên dự án từ đơn SO tương ứng.<br><span class="text-xs text-blue-600 font-mono"></span></p>
                            <p><strong>2. Ưu tiên 2 (EU của Phiếu đặt hàng):</strong> Tên End-User/Mã số thuế của phiếu yêu cầu đặt hàng (SOR) nếu đơn SO không liên kết dự án.<br><span class="text-xs text-blue-600 font-mono"></span></p>
                            <p><strong>3. Ưu tiên 3 (Khách hàng đơn SO):</strong> Tên khách hàng của đơn SO làm phương án dự phòng cuối cùng.</p>
                            <p class="text-xs text-gray-600">Riêng tab <strong>Hàng dự án</strong>: cột Dự án chỉ hiện dự án liên kết, End User nằm ở cột riêng. Người phụ trách lấy theo dự án; đơn không gắn dự án thì hiện Sales phụ trách đơn.</p>
                        </div>
                    `,
                    icon: 'info',
                    confirmButtonText: 'Đã hiểu',
                    confirmButtonColor: '#2563eb'
                });
            }
        }

        // Toggle visibility of additional Serial Numbers
        function toggleComment(button) {
            const box = button.parentElement;
            const expanded = box.querySelector('.comment-full').classList.toggle('hidden') === false;
            box.querySelector('.comment-short').classList.toggle('hidden', expanded);
            button.textContent = expanded ? 'Thu gọn' : 'Xem thêm';
            button.setAttribute('aria-expanded', expanded);
        }

        function toggleSerials(id) {
            const el = document.getElementById(id);
            if (el) {
                el.classList.toggle('hidden');
                el.classList.toggle('flex');
            }
        }
    </script>
@endsection
