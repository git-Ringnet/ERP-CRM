@extends('layouts.app')

@section('title', 'Quản lý dự án')
@section('page-title', 'Quản lý dự án')

@section('content')
    <div class="space-y-4">
        <!-- Header Actions -->
        <div class="flex flex-wrap gap-2 justify-end items-center">
            <div class="flex flex-wrap gap-2">
                @if(!request('team') || request('team') === 'po_team')
                <button type="button" onclick="openFtnImportModal()"
                    class="inline-flex items-center px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors">
                    <i class="fas fa-file-upload mr-2"></i> Cập nhật file FTN
                </button>
                @endif
                <a href="{{ route('projects.export', request()->query()) }}"
                    class="inline-flex items-center px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors">
                    <i class="fas fa-file-excel mr-2"></i> Xuất Excel
                </a>
                <a href="{{ route('projects.report') }}"
                    class="inline-flex items-center px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-colors">
                    <i class="fas fa-chart-bar mr-2"></i> Báo cáo
                </a>
                <a href="{{ route('projects.create') }}"
                    class="inline-flex items-center px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark transition-colors">
                    <i class="fas fa-plus mr-2"></i> Thêm dự án
                </a>
            </div>
        </div>

        <!-- Team Filter Tabs -->
        <div class="flex flex-wrap border-b border-gray-200 bg-white rounded-t-lg overflow-hidden px-4 pt-3 gap-2">
            <a href="{{ route('projects.index', array_merge(request()->query(), ['team' => ''])) }}"
               class="px-4 py-2 text-sm font-semibold border-b-2 transition-all {{ !request('team') ? 'border-primary text-primary bg-blue-50/50' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                <i class="fas fa-layer-group mr-1.5"></i> Tất cả dự án
            </a>
            <a href="{{ route('projects.index', array_merge(request()->query(), ['team' => 'po_team'])) }}"
               class="px-4 py-2 text-sm font-semibold border-b-2 transition-all {{ request('team') === 'po_team' ? 'border-purple-600 text-purple-700 bg-purple-50' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                <i class="fas fa-shield-alt mr-1.5 text-purple-600"></i> PO Team (FTN - Fortinet)
            </a>
            <a href="{{ route('projects.index', array_merge(request()->query(), ['team' => 'pm_team'])) }}"
               class="px-4 py-2 text-sm font-semibold border-b-2 transition-all {{ request('team') === 'pm_team' ? 'border-blue-600 text-blue-700 bg-blue-50' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                <i class="fas fa-briefcase mr-1.5 text-blue-600"></i> PM Team (Non-FTN)
            </a>
            <a href="{{ route('projects.index', array_merge(request()->query(), ['team' => 'active_forecast'])) }}"
               class="px-4 py-2 text-sm font-semibold border-b-2 transition-all {{ request('team') === 'active_forecast' ? 'border-emerald-600 text-emerald-700 bg-emerald-50' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                <i class="fas fa-chart-line mr-1.5 text-emerald-600"></i> Dự án Active (Forecast)
            </a>
            <a href="{{ route('projects.index', array_merge(request()->query(), ['team' => 'duplicate'])) }}"
               class="px-4 py-2 text-sm font-semibold border-b-2 transition-all flex items-center gap-1.5 {{ request('team') === 'duplicate' ? 'border-orange-600 text-orange-700 bg-orange-50' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                <i class="fas fa-copy text-orange-600"></i> Dự án trùng
                @if(isset($duplicateProjectsCount) && $duplicateProjectsCount > 0)
                    <span class="px-2 py-0.5 text-xs rounded-full font-bold {{ request('team') === 'duplicate' ? 'bg-orange-200 text-orange-900' : 'bg-gray-100 text-gray-600' }}">
                        {{ $duplicateProjectsCount }}
                    </span>
                @endif
            </a>
            <a href="{{ route('projects.index', array_merge(request()->except('page', 'registration_status'), ['team' => 'expired'])) }}"
               class="px-4 py-2 text-sm font-semibold border-b-2 transition-all flex items-center gap-1.5 {{ request('team') === 'expired' ? 'border-slate-600 text-slate-800 bg-slate-100' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                <i class="fas fa-hourglass-end text-slate-600"></i> Expired
                <span class="px-2 py-0.5 text-xs rounded-full font-bold bg-gray-100 text-gray-600">{{ $expiredProjectsCount ?? 0 }}</span>
            </a>
            <a href="{{ route('projects.index', array_merge(request()->except('page', 'registration_status'), ['team' => 'rejected'])) }}"
               class="px-4 py-2 text-sm font-semibold border-b-2 transition-all flex items-center gap-1.5 {{ request('team') === 'rejected' ? 'border-red-600 text-red-700 bg-red-50' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                <i class="fas fa-ban text-red-600"></i> Reject
                <span class="px-2 py-0.5 text-xs rounded-full font-bold bg-gray-100 text-gray-600">{{ $rejectedProjectsCount ?? 0 }}</span>
            </a>
        </div>

        <!-- Search & Filter -->
        <div class="bg-white rounded-b-lg shadow-sm p-4">
            <form method="GET" class="flex flex-wrap gap-3">
                <input type="hidden" name="team" value="{{ request('team') }}">
                <div class="flex-1 min-w-[200px]">
                    <input type="text" name="search" value="{{ request('search') }}"
                        placeholder="Tìm mã, tên dự án, tên tiếng Anh, MST..."
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                </div>
                <div class="w-44">
                    <select name="status"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary text-sm">
                        <option value="">-- Tình trạng dự án --</option>
                        <option value="planning" {{ request('status') == 'planning' ? 'selected' : '' }}>Lên kế hoạch</option>
                        <option value="in_progress" {{ request('status') == 'in_progress' ? 'selected' : '' }}>Đang thực hiện</option>
                        <option value="completed" {{ request('status') == 'completed' ? 'selected' : '' }}>Hoàn thành</option>
                        <option value="on_hold" {{ request('status') == 'on_hold' ? 'selected' : '' }}>Tạm dừng</option>
                        <option value="cancelled" {{ request('status') == 'cancelled' ? 'selected' : '' }}>Đã hủy</option>
                    </select>
                </div>
                <div class="w-44">
                    <select name="registration_status"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary text-sm">
                        <option value="">-- Trạng thái ĐKDA --</option>
                        <option value="submitted" {{ request('registration_status') == 'submitted' ? 'selected' : '' }}>Mới gửi ĐKDA</option>
                        <option value="vendor_processing" {{ request('registration_status') == 'vendor_processing' ? 'selected' : '' }}>Chờ Hãng phản hồi</option>
                        <option value="vendor_reminded" {{ request('registration_status') == 'vendor_reminded' ? 'selected' : '' }}>Đã nhắc Hãng</option>
                        <option value="vendor_quoted" {{ request('registration_status') == 'vendor_quoted' ? 'selected' : '' }}>Hãng đã báo giá</option>
                        <option value="update_status" {{ request('registration_status') == 'update_status' ? 'selected' : '' }}>Đang theo đuổi (Update status)</option>
                        <option value="closed_won" {{ request('registration_status') == 'closed_won' ? 'selected' : '' }}>Closed Won</option>
                        <option value="closed_lost" {{ request('registration_status') == 'closed_lost' ? 'selected' : '' }}>Closed Lost</option>
                        <option value="expired" {{ request('registration_status') == 'expired' ? 'selected' : '' }}>Expired (Hết hạn)</option>
                        <option value="vendor_rejected" {{ request('registration_status') == 'vendor_rejected' ? 'selected' : '' }}>Hãng từ chối (Reject)</option>
                    </select>
                </div>
                <div class="w-44">
                    <select name="forecast_stage"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary text-sm">
                        <option value="">-- Forecast Category --</option>
                        <option value="pipeline" {{ request('forecast_stage') == 'pipeline' ? 'selected' : '' }}>Pipeline</option>
                        <option value="best_case" {{ request('forecast_stage') == 'best_case' ? 'selected' : '' }}>Best Case</option>
                        <option value="commit" {{ request('forecast_stage') == 'commit' ? 'selected' : '' }}>Commit</option>
                        <option value="close_deal" {{ request('forecast_stage') == 'close_deal' ? 'selected' : '' }}>Close Deal</option>
                    </select>
                </div>
                <div class="w-48">
                    <select name="sla_alert"
                        class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary text-sm {{ request('sla_alert') ? 'border-red-400 bg-red-50 text-red-800 font-semibold' : 'border-gray-300' }}">
                        <option value="">-- Cảnh báo SLA --</option>
                        <option value="sales_update_overdue" {{ request('sla_alert') == 'sales_update_overdue' ? 'selected' : '' }}>Quá hạn cập nhật Status</option>
                        <option value="sales_update_due_soon" {{ request('sla_alert') == 'sales_update_due_soon' ? 'selected' : '' }}>Sắp tới hạn cập nhật Status</option>
                        <option value="expiring_soon" {{ request('sla_alert') == 'expiring_soon' ? 'selected' : '' }}>Sắp hết hạn (còn 5 ngày)</option>
                        <option value="expiry_passed" {{ request('sla_alert') == 'expiry_passed' ? 'selected' : '' }}>Đã quá Expired date</option>
                        <option value="needs_revision" {{ request('sla_alert') == 'needs_revision' ? 'selected' : '' }}>Bị trả về - Cần Sales điều chỉnh</option>
                    </select>
                </div>
                <div class="w-44">
                    <select name="vendor_id"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary text-sm">
                        <option value="">-- Tất cả Hãng --</option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" {{ request('vendor_id') == $supplier->id ? 'selected' : '' }}>
                                {{ $supplier->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="w-44">
                    <select name="manager_id"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary text-sm">
                        <option value="">-- Tất cả Sales --</option>
                        @foreach(($salespersons ?? []) as $sp)
                            <option value="{{ $sp->id }}" {{ request('manager_id') == $sp->id ? 'selected' : '' }}>
                                {{ $sp->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="submit"
                    class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                    <i class="fas fa-search mr-1"></i> Tìm
                </button>
                <a href="{{ route('projects.index') }}"
                    class="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors">
                    <i class="fas fa-redo mr-1"></i> Reset
                </a>
            </form>
        </div>

        <!-- Projects Table -->
        <div class="bg-white rounded-lg shadow-sm overflow-hidden border border-gray-200">
            <div class="overflow-x-auto">
                <table class="w-full" data-module="projects" data-filter-mode="server">
                    <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase tracking-wider">
                        <tr>
                            <th class="px-3 py-3 text-center w-10 no-filter no-sort">
                                <input type="checkbox" id="selectAllProjects" title="Chọn tất cả"
                                       class="rounded border-gray-300 text-primary focus:ring-primary h-4 w-4 cursor-pointer">
                            </th>
                            <th class="px-4 py-3 text-left whitespace-nowrap" data-col="code" data-col-title="Mã dự án">Mã dự án</th>
                            <th class="px-4 py-3 text-left" data-col="name" data-col-title="Tên dự án">Tên dự án (Vi/En)</th>
                            <th class="px-4 py-3 text-left" data-col="manager" data-col-title="Người đăng ký">Người đăng ký</th>
                            <th class="px-4 py-3 text-left" data-col="customer" data-col-title="End-User / MST">End-User / MST</th>
                            <th class="px-4 py-3 text-left" data-col="brand" data-col-title="Hãng / Team">Hãng / Team</th>
                            <th class="px-4 py-3 text-center whitespace-nowrap" data-col="status" data-col-title="Trạng thái">Trạng thái ĐKDA</th>
                            <th class="px-4 py-3 text-center whitespace-nowrap no-filter no-sort">Cảnh báo SLA</th>
                            <th class="px-4 py-3 text-center whitespace-nowrap no-filter no-sort">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-sm">
                        @forelse($projects as $project)
                            @php
                                $partnerName = $project->collaborateCustomer?->name_en ?: ($project->collaborate_company ?: ($project->collaborateCustomer?->name ?: ($project->customer?->name_en ?: ($project->customer?->name ?? $project->customer_name ?? 'Trống'))));
                                $partnerTax = $project->collaborate_tax_code ?: ($project->customer->tax_code ?? '');
                                $partnerId = $project->collaborate_customer_id ?: $project->customer_id;
                                $euName = $project->eu_name_en ?: ($project->eu_name_vi ?: ($project->customer?->name_en ?: ($project->customer_name ?? 'Trống')));
                                $euTax = $project->eu_tax_code ?? '';
                                $statusClass = match($project->status) {
                                    'in_progress' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'planning' => 'bg-blue-50 text-blue-700 border-blue-200',
                                    'completed' => 'bg-purple-50 text-purple-700 border-purple-200',
                                    'on_hold' => 'bg-amber-50 text-amber-700 border-amber-200',
                                    'cancelled' => 'bg-red-50 text-red-700 border-red-200',
                                    default => 'bg-gray-50 text-gray-700 border-gray-200',
                                };
                                $statusLabel = match($project->status) {
                                    'in_progress' => 'Đang thực hiện',
                                    'planning' => 'Lên kế hoạch',
                                    'completed' => 'Hoàn thành',
                                    'on_hold' => 'Tạm dừng',
                                    'cancelled' => 'Đã hủy',
                                    default => ucfirst($project->status ?: 'N/A'),
                                };
                            @endphp
                            <tr class="hover:bg-blue-50/30 transition-colors project-row" id="row-{{ $project->id }}">
                                <!-- Checkbox -->
                                <td class="px-3 py-3 text-center">
                                    <input type="checkbox" class="project-checkbox rounded border-gray-300 text-primary focus:ring-primary h-4 w-4 cursor-pointer"
                                           value="{{ $project->id }}"
                                           data-id="{{ $project->id }}"
                                           data-code="{{ $project->code }}"
                                           data-name="{{ $project->name }}"
                                           data-partner-name="{{ $partnerName }}"
                                           data-partner-tax="{{ $partnerTax }}"
                                           data-partner-id="{{ $partnerId }}"
                                           data-eu-name="{{ $euName }}"
                                           data-eu-tax="{{ $euTax }}"
                                           onchange="handleProjectCheckboxChange()">
                                </td>
                                <!-- 1. Mã dự án -->
                                <td class="px-4 py-3">
                                    <a href="{{ route('projects.show', $project->id) }}"
                                        class="font-mono font-bold text-primary hover:underline">
                                        {{ $project->code }}
                                    </a>
                                    <div class="flex flex-wrap items-center gap-1 mt-0.5">
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border {{ $statusClass }}">
                                            {{ $statusLabel }}
                                        </span>
                                        @if($project->po_code)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800" title="Đã có đơn hàng bán">
                                                <i class="fas fa-file-invoice-dollar mr-0.5"></i> {{ $project->po_code }}
                                            </span>
                                        @endif
                                    </div>
                                    <span class="block text-[11px] text-gray-400 mt-0.5">{{ $project->created_at ? $project->created_at->format('d/m/Y H:i') : '' }}</span>
                                    @if($project->is_resubmitted)
                                        <span class="block text-[11px] font-semibold text-purple-700 mt-0.5" title="Sales đã điều chỉnh và gửi đăng ký lại">
                                            <i class="fas fa-redo-alt text-[9px] mr-0.5"></i>Gửi lại: {{ $project->submitted_at->format('d/m/Y H:i') }}
                                        </span>
                                    @endif
                                </td>
                                <!-- 2. Tên dự án (Vi/En) -->
                                <td class="px-4 py-3">
                                    <a href="{{ route('projects.show', $project->id) }}" class="font-medium text-gray-900 hover:text-primary">
                                        {{ $project->name }}
                                    </a>
                                    @if($project->name_en)
                                        <span class="block text-xs text-gray-500 italic">{{ $project->name_en }}</span>
                                    @endif
                                    @if($project->registration_status === 'duplicate')
                                        @if($project->duplicate_sales_info)
                                            <span class="block text-[11px] text-orange-700 font-medium mt-0.5" title="Sales nội bộ trùng">
                                                <i class="fas fa-user-tag text-[10px]"></i> Trùng Sales: {{ \Illuminate\Support\Str::limit($project->duplicate_sales_info, 30) }}
                                            </span>
                                        @endif
                                        @if($project->duplicate_vendor_sales_info)
                                            <span class="block text-[11px] text-gray-500 font-medium mt-0.5" title="Sales Hãng trùng">
                                                <i class="fas fa-building text-[10px]"></i> Trùng Hãng: {{ \Illuminate\Support\Str::limit($project->duplicate_vendor_sales_info, 30) }}
                                            </span>
                                        @endif
                                        @if($project->intake_note)
                                            <span class="block text-[11px] text-amber-700 italic mt-0.5" title="Ghi chú trùng">
                                                <i class="fas fa-sticky-note text-[10px]"></i> {{ \Illuminate\Support\Str::limit($project->intake_note, 30) }}
                                            </span>
                                        @endif
                                    @endif
                                </td>
                                <!-- 2.5. Người đăng ký / P.I.C -->
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-1">
                                        <span class="inline-flex items-center px-1 py-0.2 text-[9px] font-bold rounded bg-blue-100 text-blue-700">Chính</span>
                                        <span class="font-medium text-gray-800 text-xs">{{ $project->manager->name ?? 'N/A' }}</span>
                                    </div>
                                    @if($project->secondaryManager)
                                        <div class="flex items-center gap-1 mt-1">
                                            <span class="inline-flex items-center px-1 py-0.2 text-[9px] font-bold rounded bg-purple-100 text-purple-700">Phụ</span>
                                            <span class="text-xs text-purple-900 font-medium">{{ $project->secondaryManager->name }}</span>
                                        </div>
                                    @endif
                                    @if($project->followers && $project->followers->isNotEmpty())
                                        <div class="flex items-center gap-1 mt-1" title="Người theo dõi: {{ $project->followers->pluck('name')->join(', ') }}">
                                            <span class="inline-flex items-center px-1.5 py-0.2 text-[9px] font-semibold rounded bg-teal-50 text-teal-700 border border-teal-200">
                                                <i class="fas fa-users text-[8px] mr-1 text-teal-500"></i>+{{ $project->followers->count() }} theo dõi
                                            </span>
                                        </div>
                                    @endif
                                </td>
                                <!-- 3. Partner / End-User / MST -->
                                <td class="px-4 py-3">
                                    @if($project->collaborate_type === 'partner')
                                        <div class="mb-1 pb-1 border-b border-gray-100">
                                            <span class="text-[10px] uppercase font-bold text-purple-700">Partner:</span>
                                            <span class="font-semibold text-gray-900 block text-xs">
                                                {{ $project->collaborateCustomer?->name_en ?: ($project->collaborate_company ?: ($project->collaborateCustomer?->name ?? 'N/A')) }}
                                            </span>
                                            @if($project->collaborateCustomer?->pos_id)
                                                <span class="inline-block px-1.5 py-0.2 bg-indigo-50 border border-indigo-200 text-indigo-700 rounded text-[9px] font-semibold">POS: {{ $project->collaborateCustomer->pos_id }}</span>
                                            @endif
                                        </div>
                                    @endif
                                    <div>
                                        @if($project->collaborate_type === 'partner')
                                            <span class="text-[10px] uppercase font-bold text-gray-500">EU:</span>
                                        @endif
                                        <span class="font-medium text-gray-800 block text-xs">
                                            {{ $project->eu_name_en ?: ($project->eu_name_vi ?: ($project->customer?->name_en ?: ($project->customer?->name ?? $project->customer_name ?? '-'))) }}
                                        </span>
                                        @if($project->eu_name_en && $project->eu_name_vi && $project->eu_name_en !== $project->eu_name_vi)
                                            <span class="block text-[11px] text-gray-400">({{ $project->eu_name_vi }})</span>
                                        @endif
                                        <span class="block text-xs font-mono text-gray-500">MST: {{ $project->eu_tax_code ?: ($project->customer?->tax_code ?? '-') }}</span>
                                    </div>
                                </td>
                                <!-- 4. Hãng / Team -->
                                <td class="px-4 py-3" data-filter-value="{{ $project->vendor->name ?? '' }}">
                                    <span class="font-semibold text-gray-900">{{ $project->vendor->name ?? '-' }}</span>
                                    <span class="block text-[11px] px-2 py-0.5 rounded w-max font-semibold {{ $project->assigned_team === 'po_team' ? 'bg-purple-100 text-purple-800' : 'bg-blue-100 text-blue-800' }}">
                                        {{ $project->assigned_team === 'po_team' ? 'PO Team (FTN)' : 'PM Team' }}
                                    </span>
                                </td>
                                <!-- 5. Trạng thái ĐKDA -->
                                <td class="px-4 py-3 text-center whitespace-nowrap" data-filter-value="{{ $project->registration_status_badge['label'] }}">
                                    <span class="inline-block px-2.5 py-1 text-xs font-semibold rounded-full whitespace-nowrap {{ $project->registration_status_badge['color'] }}">
                                        {{ $project->registration_status_badge['label'] }}
                                    </span>
                                    @if(request('team') === 'active_forecast' && $project->canUserEditForecast())
                                        @php
                                            $currForecast = $project->forecast_stage ?: 'pipeline';
                                        @endphp
                                        <div class="mt-1.5 space-y-1 text-left" style="white-space: normal; min-width: 150px;">
                                            <select class="forecast-inline-select block w-full text-[11px] border border-emerald-300 rounded px-1.5 py-1 bg-white"
                                                data-project-id="{{ $project->id }}"
                                                data-orig="{{ $currForecast }}">
                                                <option value="pipeline" {{ $currForecast === 'pipeline' ? 'selected' : '' }}>Pipeline</option>
                                                <option value="best_case" {{ $currForecast === 'best_case' ? 'selected' : '' }}>Best Case</option>
                                                <option value="commit" {{ $currForecast === 'commit' ? 'selected' : '' }}>Commit</option>
                                                {{-- Close Deal phải đóng dự án qua nút "Đóng dự án" trong chi tiết dự án --}}
                                                @if($currForecast === 'close_deal')
                                                    <option value="close_deal" selected disabled>Close Deal</option>
                                                @endif
                                            </select>
                                            <input type="date" class="close-date-inline-input block w-full text-[11px] border border-gray-300 rounded px-1.5 py-0.5 bg-white"
                                                data-project-id="{{ $project->id }}"
                                                data-orig="{{ $project->end_date ? $project->end_date->format('Y-m-d') : '' }}"
                                                value="{{ $project->end_date ? $project->end_date->format('Y-m-d') : '' }}"
                                                title="Expected Close Date">
                                        </div>
                                    @elseif($project->forecast_stage || $project->isActiveForecastEligible())
                                        @php
                                            $effStage = $project->forecast_stage ?: 'pipeline';
                                            $forecastBadge = match($effStage) {
                                                'commit' => ['label' => 'Commit', 'class' => 'bg-emerald-100 text-emerald-800 border-emerald-200'],
                                                'best_case' => ['label' => 'Best Case', 'class' => 'bg-amber-100 text-amber-800 border-amber-200'],
                                                'close_deal' => ['label' => 'Close Deal', 'class' => 'bg-indigo-100 text-indigo-800 border-indigo-200'],
                                                'pipeline' => ['label' => 'Pipeline', 'class' => 'bg-sky-50 text-sky-700 border-sky-200'],
                                                default => ['label' => $effStage, 'class' => 'bg-gray-100 text-gray-700 border-gray-200'],
                                            };
                                        @endphp
                                        <div class="mt-1">
                                            <span class="inline-block px-2 py-0.5 text-[10px] font-semibold rounded border {{ $forecastBadge['class'] }}">
                                                {{ $forecastBadge['label'] }}
                                            </span>
                                        </div>
                                    @endif
                                </td>
                                <!-- 6. Cảnh báo SLA -->
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    @php $daysToExpiry = $project->days_to_expiry; @endphp
                                    @if($daysToExpiry !== null && $daysToExpiry <= \App\Models\Project::EXPIRY_WARNING_DAYS)
                                        <span class="inline-block mb-1 px-2 py-1 text-xs font-bold bg-red-100 text-red-800 rounded-full border border-red-300 whitespace-nowrap"
                                            title="Expired date: {{ $project->expiry_date->format('d/m/Y') }}">
                                            ⏰ {{ $daysToExpiry < 0 ? 'Quá Expired date ' . abs($daysToExpiry) . ' ngày' : ($daysToExpiry === 0 ? 'Hết hạn hôm nay' : 'Còn ' . $daysToExpiry . ' ngày hết hạn') }}
                                        </span><br>
                                    @endif
                                    @if($project->registration_status === 'duplicate')
                                        <span class="px-2 py-1 text-xs font-bold bg-orange-100 text-orange-800 rounded-full border border-orange-300 whitespace-nowrap">
                                            ⚠️ Dự án trùng
                                        </span>
                                    @elseif($project->needs_sales_revision)
                                        <a href="{{ route('projects.show', $project->id) }}"
                                            class="inline-block px-2 py-1 text-xs font-bold bg-yellow-300 text-yellow-900 rounded-full border border-yellow-500 whitespace-nowrap hover:bg-yellow-400"
                                            title="{{ $project->intake_note ? 'Nội dung cần điều chỉnh: ' . $project->intake_note : 'PO/PM Team yêu cầu bổ sung thông tin' }}">
                                            ✏️ Cần điều chỉnh &amp; gửi lại
                                        </a>
                                    @elseif($project->intake_status === 'pending')
                                        <span class="px-2 py-1 text-xs font-bold rounded-full border whitespace-nowrap {{ $project->initial_sla_status['color'] }}">
                                            {{ $project->initial_sla_status['label'] }}
                                        </span>
                                    @elseif($project->is_vendor_overdue)
                                        <span class="px-2 py-1 text-xs font-bold bg-red-100 text-red-800 rounded-full border border-red-300 whitespace-nowrap">
                                            🔴 Quá hạn Hãng
                                        </span>
                                    @endif
                                    @if($project->is_sales_update_overdue)
                                        <span class="px-2 py-1 text-xs font-bold bg-amber-100 text-amber-800 rounded-full border border-amber-300 whitespace-nowrap">
                                            ⚠️ Cần Sales update
                                        </span>
                                    @elseif($project->is_sales_update_due_soon)
                                        <span class="px-2 py-1 text-xs font-bold bg-yellow-50 text-yellow-800 rounded-full border border-yellow-300 whitespace-nowrap">
                                            ⏳ Sắp tới hạn update (còn {{ 30 - $project->sales_update_days_since_anchor }} ngày)
                                        </span>
                                    @elseif($project->registration_status !== 'duplicate' && !$project->needs_sales_revision && $project->intake_status !== 'pending' && !$project->is_vendor_overdue)
                                        <span class="text-xs text-gray-400 whitespace-nowrap">Đúng SLA</span>
                                    @endif
                                </td>
                                <!-- 7. Thao tác -->
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <div class="flex justify-center gap-1">
                                        <a href="{{ route('technical-tickets.index', ['project_id' => $project->id]) }}"
                                            class="p-2 text-indigo-600 bg-indigo-50 rounded-lg hover:bg-indigo-100 hover:text-indigo-700 transition-colors"
                                            title="Ticket Kỹ thuật của dự án">
                                            <i class="fas fa-ticket-alt"></i>
                                        </a>
                                        <a href="{{ route('projects.show', $project->id) }}"
                                            class="p-2 text-blue-600 bg-blue-50 rounded-lg hover:bg-blue-100 hover:text-blue-700 transition-colors"
                                            title="Xem chi tiết">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="{{ route('projects.duplicate', $project->id) }}"
                                            class="p-2 text-emerald-600 bg-emerald-50 rounded-lg hover:bg-emerald-100 hover:text-emerald-700 transition-colors"
                                            title="Nhân bản ĐKDA">
                                            <i class="fas fa-copy"></i>
                                        </a>
                                        @php
                                            $currentUser = auth()->user();
                                            $isPoOrAdmin = $currentUser?->hasAnyRole(['admin', 'super_admin', 'pm', 'po']);
                                            $canDirectEdit = ($project->registration_status !== 'duplicate') && ($isPoOrAdmin || (in_array($project->registration_status, ['submitted', 'incomplete']) && $project->status !== 'cancelled'));
                                        @endphp
                                        @if($canDirectEdit)
                                            <a href="{{ route('projects.edit', $project->id) }}"
                                                class="p-2 text-yellow-600 bg-yellow-50 rounded-lg hover:bg-yellow-100 hover:text-yellow-700 transition-colors"
                                                title="Sửa">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                        @else
                                            <span class="p-2 text-gray-400 bg-gray-100 rounded-lg cursor-not-allowed opacity-60"
                                                title="{{ $project->registration_status === 'duplicate' ? 'Dự án trùng lặp - Đã khóa sửa' : 'Dự án đã duyệt/đăng ký hoặc đã đóng - Dùng chức năng Nhân bản nếu muốn điều chỉnh' }}">
                                                <i class="fas fa-lock"></i>
                                            </span>
                                        @endif
                                        <form action="{{ route('projects.destroy', $project) }}" method="POST" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button" onclick="confirmDelete(this.form, 'dự án {{ $project->name }}')"
                                                class="p-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200"
                                                title="Xóa">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-4 py-8 text-center text-gray-500">
                                    <i class="fas fa-folder-open text-4xl mb-2 text-gray-300"></i>
                                    <p>Không có dự án nào</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            @if(request('team') === 'active_forecast' && $projects->count() > 0)
                <div class="px-4 py-3 bg-emerald-50 border-t border-emerald-200 flex items-center justify-between">
                    <span class="text-xs text-emerald-800 font-medium">
                        <i class="fas fa-info-circle mr-1"></i>Chỉnh trực tiếp <strong>Forecast Category</strong> và <strong>Expected Close Date</strong> rồi bấm Lưu hàng loạt.
                    </span>
                    <button type="button" onclick="saveBulkForecastUpdates()"
                        class="px-4 py-2 bg-emerald-600 text-white text-xs font-bold rounded-lg hover:bg-emerald-700 shadow-sm">
                        <i class="fas fa-save mr-1"></i> Lưu thay đổi hàng loạt
                    </button>
                </div>
            @endif
            @if($projects->hasPages())
                <div class="px-4 py-3 border-t">
                    {{ $projects->withQueryString()->links() }}
                </div>
            @endif
        </div>
    </div>

    <!-- Floating Batch Action Bar -->
    <div id="batchActionBar" class="fixed bottom-6 left-1/2 transform -translate-x-1/2 z-40 bg-gray-900 text-white px-6 py-3.5 rounded-2xl shadow-2xl flex items-center space-x-4 border border-gray-700 hidden transition-all duration-300">
        <div class="flex items-center space-x-2">
            <span class="inline-flex items-center justify-center h-6 w-6 rounded-full bg-primary text-xs font-bold text-white" id="selectedCountBadge">0</span>
            <span class="text-sm font-medium">dự án đã chọn</span>
        </div>
        <div class="h-5 w-px bg-gray-700"></div>
        <button type="button" onclick="handleCreateOrderFromSelectedProjects()" class="inline-flex items-center px-4 py-2 bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white text-sm font-semibold rounded-xl shadow-md transition-all">
            <i class="fas fa-file-invoice-dollar mr-2"></i> Tạo đơn hàng từ các dự án đã chọn
        </button>
        <button type="button" onclick="deselectAllProjects()" class="text-gray-400 hover:text-white text-sm px-2 py-1">
            <i class="fas fa-times mr-1"></i> Bỏ chọn
        </button>
    </div>

    <!-- Mismatch Partner / End-User Confirmation Modal -->
    <div id="mismatchPartnerEuModal" class="fixed inset-0 z-50 overflow-y-auto hidden" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-center justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" onclick="closeMismatchModal()"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            
            <div class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full border border-gray-100">
                <div class="bg-amber-500 px-6 py-4 flex items-center justify-between text-white">
                    <div class="flex items-center space-x-2.5">
                        <i class="fas fa-exclamation-triangle text-xl"></i>
                        <h3 class="text-base font-bold" id="modal-title">Thông tin Partner / End-User không trùng khớp</h3>
                    </div>
                    <button type="button" onclick="closeMismatchModal()" class="text-white hover:text-gray-200">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                
                <div class="p-6 space-y-4 text-sm text-gray-700">
                    <p class="leading-relaxed">
                        Các dự án bạn đã chọn có thông tin <strong>Partner (SI)</strong> hoặc <strong>End-User (EU)</strong> khác nhau:
                    </p>

                    <div class="overflow-x-auto max-h-56 overflow-y-auto border border-gray-200 rounded-xl">
                        <table class="w-full text-xs">
                            <thead class="bg-gray-100 font-semibold text-gray-700 border-b border-gray-200">
                                <tr>
                                    <th class="px-3 py-2 text-left">Mã dự án</th>
                                    <th class="px-3 py-2 text-left">Tên dự án</th>
                                    <th class="px-3 py-2 text-left">Partner (SI)</th>
                                    <th class="px-3 py-2 text-left">End-User (EU)</th>
                                </tr>
                            </thead>
                            <tbody id="mismatchProjectTableBody" class="divide-y divide-gray-100">
                                <!-- Populated dynamically by JS -->
                            </tbody>
                        </table>
                    </div>

                    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3.5 space-y-2 text-xs text-amber-900">
                        <div class="font-bold flex items-center">
                            <i class="fas fa-info-circle mr-1.5 text-amber-600"></i> Bạn có muốn tiếp tục tạo đơn hàng không?
                        </div>
                        <p class="leading-relaxed text-amber-800">
                            👉 <strong>Nếu tiếp tục:</strong> Đơn hàng mới sẽ <strong>để trống thông tin SI và EU</strong> để Sales tự nhập lại. Các dự án đang đăng ký vẫn được <strong>giữ nguyên</strong> và sẽ hiển thị liên kết với mã đơn hàng sau khi lưu.
                        </p>
                    </div>
                </div>

                <div class="bg-gray-50 px-6 py-4 flex flex-wrap justify-end gap-3 border-t border-gray-100">
                    <button type="button" onclick="closeMismatchModal()"
                            class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-medium rounded-xl transition-colors">
                        Hủy bỏ
                    </button>
                    <button type="button" id="btnConfirmProceedMismatch"
                            class="px-5 py-2 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-xl shadow-md transition-colors">
                        <i class="fas fa-arrow-right mr-1.5"></i> Tiếp tục tạo đơn hàng
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Checkbox management
        const selectAllCheckbox = document.getElementById('selectAllProjects');
        const projectCheckboxes = document.querySelectorAll('.project-checkbox');
        const batchActionBar = document.getElementById('batchActionBar');
        const selectedCountBadge = document.getElementById('selectedCountBadge');

        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function () {
                projectCheckboxes.forEach(cb => {
                    cb.checked = selectAllCheckbox.checked;
                    updateRowHighlight(cb);
                });
                updateBatchActionBar();
            });
        }

        function handleProjectCheckboxChange() {
            updateBatchActionBar();
            // Update select all state
            const allChecked = Array.from(projectCheckboxes).length > 0 && Array.from(projectCheckboxes).every(cb => cb.checked);
            if (selectAllCheckbox) selectAllCheckbox.checked = allChecked;
        }

        function updateRowHighlight(cb) {
            const row = document.getElementById('row-' + cb.value);
            if (row) {
                if (cb.checked) {
                    row.classList.add('bg-blue-50/70');
                } else {
                    row.classList.remove('bg-blue-50/70');
                }
            }
        }

        function updateBatchActionBar() {
            const checked = Array.from(projectCheckboxes).filter(cb => cb.checked);
            checked.forEach(cb => updateRowHighlight(cb));
            Array.from(projectCheckboxes).filter(cb => !cb.checked).forEach(cb => updateRowHighlight(cb));

            if (checked.length > 0) {
                selectedCountBadge.textContent = checked.length;
                batchActionBar.classList.remove('hidden');
            } else {
                batchActionBar.classList.add('hidden');
            }
        }

        function deselectAllProjects() {
            projectCheckboxes.forEach(cb => {
                cb.checked = false;
                updateRowHighlight(cb);
            });
            if (selectAllCheckbox) selectAllCheckbox.checked = false;
            updateBatchActionBar();
        }

        function handleCreateOrderFromSelectedProjects() {
            const checked = Array.from(projectCheckboxes).filter(cb => cb.checked);
            if (checked.length === 0) {
                showToast('Vui lòng chọn ít nhất một dự án', 'error');
                return;
            }

            if (checked.length === 1) {
                // Single project redirect
                window.location.href = "{{ route('sales.create') }}?project_id=" + checked[0].value;
                return;
            }

            // Multi-project check: Partner and EU matching logic
            const projectsData = checked.map(cb => ({
                id: cb.value,
                code: cb.dataset.code || '',
                name: cb.dataset.name || '',
                partnerName: cb.dataset.partnerName || '',
                partnerTax: (cb.dataset.partnerTax || '').trim(),
                euName: cb.dataset.euName || '',
                euTax: (cb.dataset.euTax || '').trim(),
            }));

            // Partner key: use tax code if available, otherwise lowercase name
            const getPartnerKey = p => (p.partnerTax || p.partnerName || '').trim().toLowerCase();
            // EU key: use tax code if available, otherwise lowercase name
            const getEuKey = p => (p.euTax || p.euName || '').trim().toLowerCase();

            const firstPartnerKey = getPartnerKey(projectsData[0]);
            const firstEuKey = getEuKey(projectsData[0]);

            const isPartnerMatching = projectsData.every(p => getPartnerKey(p) === firstPartnerKey);
            const isEuMatching = projectsData.every(p => getEuKey(p) === firstEuKey);

            const projectIdsParams = projectsData.map(p => 'project_ids[]=' + encodeURIComponent(p.id)).join('&');

            if (isPartnerMatching && isEuMatching) {
                // All match -> retain info
                window.location.href = "{{ route('sales.create') }}?" + projectIdsParams;
            } else {
                // Mismatch -> show confirmation modal
                showMismatchPartnerEuModal(projectsData, projectIdsParams);
            }
        }

        function showMismatchPartnerEuModal(projectsData, projectIdsParams) {
            const tbody = document.getElementById('mismatchProjectTableBody');
            tbody.innerHTML = '';

            projectsData.forEach(p => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="px-3 py-2 font-mono font-bold text-primary">${p.code}</td>
                    <td class="px-3 py-2 font-medium text-gray-800">${p.name}</td>
                    <td class="px-3 py-2">
                        <span class="font-medium text-gray-900">${p.partnerName || '-'}</span>
                        ${p.partnerTax ? `<span class="block text-[11px] font-mono text-gray-500">MST: ${p.partnerTax}</span>` : ''}
                    </td>
                    <td class="px-3 py-2">
                        <span class="font-medium text-gray-900">${p.euName || '-'}</span>
                        ${p.euTax ? `<span class="block text-[11px] font-mono text-gray-500">MST: ${p.euTax}</span>` : ''}
                    </td>
                `;
                tbody.appendChild(tr);
            });

            const btnConfirm = document.getElementById('btnConfirmProceedMismatch');
            btnConfirm.onclick = function () {
                window.location.href = "{{ route('sales.create') }}?" + projectIdsParams + "&clear_partner_eu=1";
            };

            document.getElementById('mismatchPartnerEuModal').classList.remove('hidden');
        }

        function closeMismatchModal() {
            document.getElementById('mismatchPartnerEuModal').classList.add('hidden');
        }

        function updateProjectStatus(projectId, newStatus, selectEl) {
            const statusColors = {
                'planning': 'bg-yellow-100 text-yellow-800',
                'in_progress': 'bg-blue-100 text-blue-800',
                'completed': 'bg-green-100 text-green-800',
                'cancelled': 'bg-red-100 text-red-800',
                'on_hold': 'bg-gray-100 text-gray-800',
            };

            // Remove old color classes
            Object.values(statusColors).forEach(cls => {
                cls.split(' ').forEach(c => selectEl.classList.remove(c));
            });

            // Add new color classes
            const newClasses = statusColors[newStatus] || statusColors['planning'];
            newClasses.split(' ').forEach(c => selectEl.classList.add(c));

            // AJAX update
            fetch(`/projects/${projectId}/status`, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ status: newStatus })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                }
            })
            .catch(err => {
                console.error('Error:', err);
                showToast('Lỗi khi cập nhật trạng thái', 'error');
            });
        }

        function showToast(message, type = 'success') {
            const toast = document.createElement('div');
            toast.className = `fixed top-4 right-4 z-50 px-6 py-3 rounded-lg shadow-lg text-white text-sm font-medium transition-all transform ${type === 'success' ? 'bg-green-500' : 'bg-red-500'}`;
            toast.textContent = message;
            document.body.appendChild(toast);
            setTimeout(() => {
                toast.classList.add('opacity-0');
                setTimeout(() => toast.remove(), 300);
            }, 2500);
        }
    </script>

    <!-- Modal Upload & Preview FTN Deal Reg (SAL-PRJ-017..20) -->
    <div id="ftnImportModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
        <div class="bg-white rounded-xl shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between bg-indigo-50">
                <h3 class="text-base font-bold text-indigo-900">
                    <i class="fas fa-file-excel mr-2 text-indigo-600"></i>Cập nhật tiến độ từ file FTN Deal Reg
                </h3>
                <button type="button" onclick="closeFtnImportModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="p-5 space-y-4 overflow-y-auto flex-1">
                <div class="flex flex-wrap items-center gap-3">
                    <input type="file" id="ftnImportFile" accept=".xlsx,.xls,.csv" class="text-sm border border-gray-300 rounded-lg p-1.5 flex-1">
                    <button type="button" onclick="previewFtnFile()" class="px-4 py-2 bg-indigo-600 text-white text-sm font-semibold rounded-lg hover:bg-indigo-700">
                        <i class="fas fa-search mr-1"></i> Kiểm tra file
                    </button>
                    <a href="{{ route('projects.ftn-import.history') }}" class="px-4 py-2 border border-gray-300 text-gray-700 text-sm font-semibold rounded-lg hover:bg-gray-100">
                        <i class="fas fa-history mr-1"></i> Lịch sử import
                    </a>
                </div>
                <div id="ftnImportError" class="hidden p-3 rounded-lg bg-red-50 border border-red-200 text-sm text-red-700"></div>
                <div id="ftnImportSummary" class="hidden p-3 rounded-lg bg-gray-50 border border-gray-200 text-sm text-gray-800"></div>
                <div id="ftnImportInvalidWrap" class="hidden space-y-2">
                    <h4 class="text-xs font-bold uppercase text-amber-700">Dòng không khớp / thiếu thông tin (sẽ bỏ qua):</h4>
                    <div id="ftnImportInvalidList" class="text-xs bg-amber-50 border border-amber-200 rounded-lg p-3 space-y-1 max-h-36 overflow-y-auto"></div>
                </div>
                <div id="ftnImportNewWrap" class="hidden space-y-2">
                    <h4 class="text-xs font-bold uppercase text-indigo-700">Dự án mới sẽ tạo từ file (<span id="ftnNewCount">0</span>):</h4>
                    <div class="overflow-x-auto border border-indigo-200 rounded-lg max-h-56 overflow-y-auto">
                        <table class="w-full text-xs text-left">
                            <thead class="bg-indigo-50 border-b border-indigo-100">
                                <tr>
                                    <th class="px-3 py-2">Tab</th>
                                    <th class="px-3 py-2">Dòng</th>
                                    <th class="px-3 py-2">End User / MST</th>
                                    <th class="px-3 py-2">Tên dự án</th>
                                    <th class="px-3 py-2">Sales phụ trách</th>
                                    <th class="px-3 py-2">Tình trạng</th>
                                    <th class="px-3 py-2">Expired date</th>
                                    <th class="px-3 py-2">Next step</th>
                                </tr>
                            </thead>
                            <tbody id="ftnImportNewBody" class="divide-y"></tbody>
                        </table>
                    </div>
                </div>
                <div id="ftnImportValidWrap" class="hidden space-y-2">
                    <h4 class="text-xs font-bold uppercase text-emerald-700">Dự án cũ hợp lệ sẽ cập nhật (<span id="ftnValidCount">0</span>):</h4>
                    <div class="overflow-x-auto border border-gray-200 rounded-lg max-h-64 overflow-y-auto">
                        <table class="w-full text-xs text-left">
                            <thead class="bg-gray-50 border-b">
                                <tr>
                                    <th class="px-3 py-2">Tab</th>
                                    <th class="px-3 py-2">Dòng</th>
                                    <th class="px-3 py-2">Dự án</th>
                                    <th class="px-3 py-2">Tình trạng (Cũ → Mới)</th>
                                    <th class="px-3 py-2">Expired date (Cũ → Mới)</th>
                                    <th class="px-3 py-2">Next step</th>
                                </tr>
                            </thead>
                            <tbody id="ftnImportValidBody" class="divide-y"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="px-5 py-3 border-t border-gray-200 bg-gray-50 flex justify-end gap-2">
                <button type="button" onclick="closeFtnImportModal()" class="px-4 py-2 text-sm border border-gray-300 rounded-lg bg-white hover:bg-gray-100">Đóng</button>
                <button type="button" id="ftnConfirmBtn" onclick="confirmFtnUpdate()" disabled
                    class="px-4 py-2 text-sm font-semibold rounded-lg bg-emerald-600 text-white hover:bg-emerald-700 disabled:opacity-40 disabled:cursor-not-allowed">
                    Xác nhận cập nhật
                </button>
            </div>
        </div>
    </div>

    <script>
        let ftnPreviewToken = '';
        function openFtnImportModal() {
            const modal = document.getElementById('ftnImportModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }
        function closeFtnImportModal() {
            const modal = document.getElementById('ftnImportModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
        async function previewFtnFile() {
            const fileInput = document.getElementById('ftnImportFile');
            const errBox = document.getElementById('ftnImportError');
            const validWrap = document.getElementById('ftnImportValidWrap');
            const newWrap = document.getElementById('ftnImportNewWrap');
            const invalidWrap = document.getElementById('ftnImportInvalidWrap');
            const confirmBtn = document.getElementById('ftnConfirmBtn');
            errBox.classList.add('hidden');
            document.getElementById('ftnImportSummary').classList.add('hidden');
            validWrap.classList.add('hidden');
            newWrap.classList.add('hidden');
            invalidWrap.classList.add('hidden');
            confirmBtn.disabled = true;
            ftnPreviewToken = '';

            if (!fileInput.files.length) {
                errBox.textContent = 'Vui lòng chọn file Excel/CSV trước khi kiểm tra.';
                errBox.classList.remove('hidden');
                return;
            }

            const fd = new FormData();
            fd.append('ftn_file', fileInput.files[0]);

            const res = await fetch('{{ route("projects.ftn-import.preview") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json',
                },
                body: fd
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                errBox.textContent = data.error || data.message || 'File không đúng mẫu sheet FTN.';
                errBox.classList.remove('hidden');
                return;
            }

            ftnPreviewToken = data.token || '';
            // Dữ liệu lấy từ file người dùng tải lên: luôn escape trước khi đưa vào HTML
            const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const s = data.summary;
            if (s) {
                const line = (label, n, note = '') => n ? `<div>• ${label}: <strong>${n}</strong>${note}</div>` : '';
                document.getElementById('ftnImportSummary').innerHTML =
                    `<div class="flex flex-wrap items-start justify-between gap-3"><div class="space-y-1">
                        <div class="font-bold">File có ${s.total_rows} dòng: ${s.valid_rows} dòng cập nhật dự án cũ, ${s.new_projects || 0} dòng tạo dự án mới, ${s.total_rows - s.valid_rows - (s.new_projects || 0)} dòng bỏ qua</div>`
                    + line('Dự án cũ sẽ cập nhật', s.valid_projects, s.duplicated_projects ? ` (${s.duplicated_projects} dự án có nhiều dòng, lấy dòng có Timestamp mới nhất)` : '')
                    + line('Dự án mới sẽ tạo', s.new_projects)
                    + line('Không tạo/tìm được dự án (thiếu EU, thiếu MST, không khớp Sales)', s.unmatched)
                    + line('Khớp với nhiều dự án', s.ambiguous)
                    + line('AM trong file không khớp Sales / AM của dự án', s.am_mismatch)
                    + line('Giữ nguyên vì đã kết thúc / chưa tiếp nhận', s.protected)
                    + line('Dòng cũ hơn của dự án có nhiều dòng', s.older)
                    + line('Thiếu Expired date hoặc không thuộc FTN', s.other_invalid)
                    + line('Dự án FTN đang chạy trên hệ thống nhưng không khớp dòng nào trong file', s.missing)
                    + (s.skipped_tabs && s.skipped_tabs.length ? `<div class="text-red-700 font-semibold">• Không đọc được tab: ${esc(s.skipped_tabs.join(', '))} (không tìm thấy dòng tiêu đề)</div>` : '')
                    + `</div><a href="${esc(data.report_url)}" class="px-3 py-2 bg-green-600 text-white text-xs font-semibold rounded-lg hover:bg-green-700 whitespace-nowrap"><i class="fas fa-file-excel mr-1"></i> Tải file đối chiếu</a></div>`;
                document.getElementById('ftnImportSummary').classList.remove('hidden');
            }
            if (data.invalid && data.invalid.length) {
                document.getElementById('ftnImportInvalidList').innerHTML = data.invalid
                    .map(r => `<div>• <strong>[${esc(r.tab || 'Sheet')}]</strong> Dòng <strong>${r.row}</strong> (${esc(r.identifier)}${r.end_user ? ' - ' + esc(r.end_user) : ''}): <span class="text-red-700">${esc(r.reason)}</span></div>`)
                    .join('');
                invalidWrap.classList.remove('hidden');
            }
            const hasNew = Array.isArray(data.new_projects) && data.new_projects.length > 0;
            const hasValid = Array.isArray(data.valid) && data.valid.length > 0;
            if (hasNew) {
                document.getElementById('ftnNewCount').textContent = data.new_projects.length;
                document.getElementById('ftnImportNewBody').innerHTML = data.new_projects
                    .map(r => `<tr>
                        <td class="px-3 py-2"><span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold">${esc(r.tab || '-')}</span></td>
                        <td class="px-3 py-2">${r.row}</td>
                        <td class="px-3 py-2"><div class="font-medium">${esc(r.end_user)}</div><div class="text-[11px] text-gray-500">MST: ${esc(r.tax_code)}</div></td>
                        <td class="px-3 py-2 font-medium">${esc(r.project_name)}</td>
                        <td class="px-3 py-2">${esc(r.sales_name)} <span class="text-[11px] text-gray-500">(${esc(r.sales_email)})</span></td>
                        <td class="px-3 py-2"><strong class="text-indigo-700">${esc(r.new_status)}</strong></td>
                        <td class="px-3 py-2"><strong class="text-emerald-700">${r.new_expired_date_display}</strong></td>
                        <td class="px-3 py-2">${esc(r.new_next_step || '-')}</td>
                    </tr>`)
                    .join('');
                newWrap.classList.remove('hidden');
            }
            if (hasValid) {
                document.getElementById('ftnValidCount').textContent = data.valid.length;
                document.getElementById('ftnImportValidBody').innerHTML = data.valid
                    .map(r => `<tr>
                        <td class="px-3 py-2"><span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold">${esc(r.tab || '-')}</span></td>
                        <td class="px-3 py-2">${r.row}</td>
                        <td class="px-3 py-2 font-medium">${esc(r.project_code)} - ${esc(r.project_name)}</td>
                        <td class="px-3 py-2">${esc(r.old_status)} → <strong class="text-indigo-700">${esc(r.new_status)}</strong></td>
                        <td class="px-3 py-2">${r.old_expired_date} → <strong class="text-emerald-700">${r.new_expired_date_display}</strong></td>
                        <td class="px-3 py-2">${esc(r.new_next_step || '-')}</td>
                    </tr>`)
                    .join('');
                validWrap.classList.remove('hidden');
            }
            if (hasNew || hasValid) {
                confirmBtn.disabled = false;
            } else {
                errBox.textContent = 'Không có dòng dự án hợp lệ nào để cập nhật hoặc tạo mới.';
                errBox.classList.remove('hidden');
            }
        }
        async function confirmFtnUpdate() {
            if (!ftnPreviewToken) return;
            const res = await fetch('{{ route("projects.ftn-import.confirm") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ token: ftnPreviewToken })
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                showToast(data.error || 'Lỗi khi cập nhật dự án', 'error');
                return;
            }
            closeFtnImportModal();
            showToast(data.message, 'success');
            setTimeout(() => window.location.reload(), 900);
        }

        async function saveBulkForecastUpdates() {
            const selects = document.querySelectorAll('.forecast-inline-select');
            const rows = [];
            selects.forEach(sel => {
                const pid = sel.getAttribute('data-project-id');
                const dateInput = document.querySelector(`.close-date-inline-input[data-project-id="${pid}"]`);
                const origStage = sel.getAttribute('data-orig');
                const origDate = dateInput ? dateInput.getAttribute('data-orig') : '';
                const newStage = sel.value;
                const newDate = dateInput ? dateInput.value : '';
                if (newStage !== origStage || newDate !== origDate) {
                    rows.push({ project_id: Number(pid), forecast_stage: newStage, end_date: newDate || null });
                }
            });

            if (!rows.length) {
                showToast('Chưa có thay đổi nào để lưu', 'error');
                return;
            }

            const res = await fetch('{{ route("projects.bulk-forecast-update") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ rows })
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                showToast(data.message || 'Lỗi khi lưu Forecast hàng loạt', 'error');
                return;
            }
            showToast(data.message, 'success');
            setTimeout(() => window.location.reload(), 800);
        }
    </script>
@endsection
