@extends('layouts.app')

@section('content')
    @php
        // Cùng điều kiện với PurchaseOrderRequestController@updateEu
        $canEditEu = auth()->user()->hasAnyRole(['super_admin', 'admin', 'purchase_manager', 'purchase_staff', 'order_management'])
            || in_array(auth()->user()->department, ['PO', 'PO Team'], true);
    @endphp
    <div class="">
        <div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
                    <a href="{{ route('purchase-requests.index') }}" class="hover:text-teal-600">Danh sách PR</a>
                    <i class="fas fa-chevron-right text-[10px]"></i>
                    <span class="text-gray-800 font-medium">Gom đơn đặt hàng</span>
                </div>
                <h1 class="text-2xl font-bold text-gray-800">Danh sách cần đặt hàng (Aggregated)</h1>
                <p class="text-sm text-gray-600">Dữ liệu được gom theo Hãng và Sản phẩm từ các yêu cầu đang chờ xử lý</p>
            </div>
            <div class="flex items-center gap-3">
                <button type="button" onclick="openFastVendorSoModal()"
                    class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2.5 rounded-lg text-sm font-bold shadow-md hover:shadow-lg flex items-center gap-2 transition-all transform hover:scale-[1.02] active:scale-95"
                    title="Tạo đơn hàng đặt Hãng trực tiếp không qua P&L cho bất kỳ Hãng nào">
                    <i class="fas fa-bolt text-yellow-300"></i> Đơn hàng (Không PNL)
                </button>
            </div>
        </div>

        <!-- Toolbar Tìm kiếm & Lọc Gom đơn cần đặt -->
        <div class="bg-white rounded-xl shadow-xs border border-gray-200 p-4 mb-6 transition-all hover:shadow-sm">
            <div class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
                <!-- Thanh tìm kiếm từ khóa -->
                <div class="relative flex-1">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-gray-400">
                        <i class="fas fa-search text-sm text-teal-600"></i>
                    </span>
                    <input type="text" id="needsOrderingSearchInput"
                        placeholder="Tìm kiếm theo Mã SO, Mã PR, Part Number, Hãng, Partner, End-User, S/N..."
                        value="{{ request('search', $searchKeyword ?? '') }}"
                        class="w-full pl-10 pr-9 py-2.5 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:border-teal-500 focus:outline-none transition-all shadow-2xs bg-gray-50/50 hover:bg-white focus:bg-white">
                    <button type="button" id="clearNeedsOrderingSearchBtn"
                        class="hidden absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600 transition-colors"
                        title="Xóa tìm kiếm">
                        <i class="fas fa-times-circle text-sm"></i>
                    </button>
                </div>

                <!-- Lọc theo Hãng / Nhà cung cấp -->
                <div class="flex items-center gap-2">
                    <div class="relative min-w-[210px]">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-gray-400">
                            <i class="fas fa-building text-xs text-purple-600"></i>
                        </span>
                        <select id="needsOrderingVendorFilter"
                            class="w-full pl-8 pr-8 py-2.5 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:border-teal-500 focus:outline-none bg-white transition-all shadow-2xs cursor-pointer">
                            <option value="">-- Tất cả Hãng / NCC --</option>
                            @php
                                $uniqueVendors = [];
                                foreach(array_merge(array_values($vendorGroups ?? []), array_values($otherDistributorGroups ?? []), array_values($preloadVendorGroups ?? [])) as $vg) {
                                    if (!empty($vg['name']) && !in_array($vg['name'], $uniqueVendors)) {
                                        $uniqueVendors[] = $vg['name'];
                                    }
                                }
                                foreach(($draftPos ?? []) as $dp) {
                                    if (!empty($dp->supplier?->name) && !in_array($dp->supplier->name, $uniqueVendors)) {
                                        $uniqueVendors[] = $dp->supplier->name;
                                    }
                                }
                                sort($uniqueVendors);
                            @endphp
                            @foreach($uniqueVendors as $vName)
                                <option value="{{ $vName }}" {{ request('vendor', $vendorFilter ?? '') === $vName ? 'selected' : '' }}>{{ $vName }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Nút Đặt lại bộ lọc -->
                    <button type="button" id="resetNeedsOrderingFiltersBtn"
                        class="px-3.5 py-2.5 text-sm font-medium text-gray-600 hover:text-red-600 hover:bg-red-50 border border-gray-300 hover:border-red-200 rounded-lg transition-all flex items-center gap-1.5 shrink-0"
                        title="Đặt lại bộ lọc tìm kiếm">
                        <i class="fas fa-undo-alt text-xs"></i>
                        <span class="hidden sm:inline">Đặt lại</span>
                    </button>
                </div>
            </div>

            <!-- Thanh thống kê & trạng thái tìm kiếm -->
            <div id="searchFilterStatsBar" class="hidden mt-3 pt-3 border-t border-gray-100 flex flex-wrap items-center justify-between text-xs text-gray-500 gap-2">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-teal-50 text-teal-700 font-semibold border border-teal-200">
                        <i class="fas fa-filter text-[10px]"></i>
                        <span id="searchResultCountText">Đang lọc kết quả...</span>
                    </span>
                    <span id="searchQueryBadge" class="hidden inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-gray-100 text-gray-700 border border-gray-200">
                        <span>Từ khóa: <strong class="text-gray-900" id="searchQueryText"></strong></span>
                        <button type="button" onclick="clearSearchQueryOnly()" class="text-gray-400 hover:text-red-500 ml-0.5"><i class="fas fa-times text-[10px]"></i></button>
                    </span>
                    <button type="button" id="draftMatchHint" onclick="switchTab('drafts'); this.classList.add('hidden')" class="hidden inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-300 font-semibold hover:bg-amber-100">
                        <i class="fas fa-file-signature text-[10px]"></i>
                        <span id="draftMatchHintText"></span>
                    </button>
                    <span id="searchVendorBadge" class="hidden inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-purple-50 text-purple-700 border border-purple-200">
                        <span>Hãng: <strong id="searchVendorText"></strong></span>
                        <button type="button" onclick="clearVendorFilterOnly()" class="text-purple-400 hover:text-red-500 ml-0.5"><i class="fas fa-times text-[10px]"></i></button>
                    </span>
                </div>
                <div class="text-gray-400 italic text-[11px] flex items-center gap-1">
                    <i class="fas fa-info-circle text-teal-500"></i>
                    <span>Tự động mở chi tiết đơn hàng khi sản phẩm bên trong khớp từ khóa</span>
                </div>
            </div>
        </div>

        <!-- Tabs Navigation -->
        @php
            $activeTab = request('tab', 'needs-ordering');
        @endphp
        <div class="mb-6 border-b border-gray-200">
            <nav class="-mb-px flex space-x-8" aria-label="Tabs">
                <button type="button" onclick="switchTab('needs-ordering')" id="tab-needs-ordering-btn"
                    class="{{ $activeTab === 'needs-ordering' ? 'border-teal-500 text-teal-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }} whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm transition-all flex items-center gap-2">
                    <i class="fas fa-list mr-1.5"></i> Cần đặt Hãng
                    @if(!empty($vendorGroups))
                        <span class="bg-teal-100 text-teal-800 text-xs font-semibold px-2 py-0.5 rounded-full">
                            {{ count($vendorGroups) }}
                        </span>
                    @endif
                </button>
                <button type="button" onclick="switchTab('other-distributor')" id="tab-other-distributor-btn"
                    class="{{ $activeTab === 'other-distributor' ? 'border-amber-500 text-amber-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }} whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm flex items-center gap-2 transition-all">
                    <i class="fas fa-store-alt mr-1.5 text-amber-500"></i> Đặt qua NPP khác
                    @if(!empty($otherDistributorGroups))
                        <span class="bg-amber-100 text-amber-800 text-xs font-semibold px-2 py-0.5 rounded-full">
                            {{ count($otherDistributorGroups) }}
                        </span>
                    @endif
                </button>
                <button type="button" onclick="switchTab('preload')" id="tab-preload-btn"
                    class="{{ $activeTab === 'preload' ? 'border-teal-500 text-teal-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }} whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm flex items-center gap-2 transition-all">
                    <i class="fas fa-ticket-alt mr-1.5"></i> Đơn Ticket
                </button>
                <button type="button" onclick="switchTab('drafts')" id="tab-drafts-btn"
                    class="{{ $activeTab === 'drafts' ? 'border-teal-500 text-teal-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }} whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm flex items-center gap-2 transition-all">
                    <i class="fas fa-file-signature mr-1.5"></i> Danh sách nháp
                    @if($draftPos->count() > 0)
                        <span class="bg-amber-100 text-amber-800 text-xs font-semibold px-2.5 py-0.5 rounded-full">
                            {{ $draftPos->count() }}
                        </span>
                    @endif
                </button>
            </nav>
        </div>

        <!-- Tab 1: Cần đặt hàng -->
        <div id="tab-needs-ordering" class="tab-content {{ $activeTab === 'needs-ordering' ? '' : 'hidden' }}">
            @if(empty($vendorGroups))
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-12 text-center text-gray-400">
                    <i class="fas fa-check-circle text-5xl mb-4 text-green-100"></i>
                    <p class="text-lg font-medium text-gray-600">Tuyệt vời! Hiện tại không còn mặt hàng nào cần đặt mới.</p>
                    <a href="{{ route('purchase-requests.index') }}" class="text-teal-600 hover:underline mt-2 inline-block">Quay lại danh sách PR</a>
                </div>
            @else

                <!-- Thông báo tìm kiếm trống cho Tab 1 -->
                <div class="needs-ordering-no-search-results hidden bg-white rounded-xl shadow-xs border border-gray-200 p-12 text-center text-gray-500 mb-6">
                    <div class="w-14 h-14 bg-teal-50 text-teal-600 rounded-full flex items-center justify-center mx-auto mb-3 text-xl">
                        <i class="fas fa-search"></i>
                    </div>
                    <h3 class="text-base font-bold text-gray-800 mb-1">Không tìm thấy đơn hàng phù hợp</h3>
                    <p class="text-xs text-gray-500 mb-4 max-w-md mx-auto">Không có đơn hàng nào khớp với từ khóa tìm kiếm hoặc bộ lọc Hãng trong tab này.</p>
                    <button type="button" onclick="resetNeedsOrderingFilters()" class="inline-flex items-center gap-1.5 px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold rounded-lg transition-colors">
                        <i class="fas fa-times"></i> Xóa bộ lọc tìm kiếm
                    </button>
                </div>

                <div class="grid grid-cols-1 gap-8" x-data="{ expandedSo: null, currentVendor: null }">
                    @foreach($vendorGroups as $vId => $vendor)
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden vendor-section"
                            data-vendor-id="{{ $vId }}" data-vendor-name="{{ $vendor['name'] }}">
                            <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 flex justify-between items-center">
                                <div class="flex items-center gap-3">
                                    <div
                                        class="w-10 h-10 bg-teal-100 text-teal-700 rounded-full flex items-center justify-center font-bold">
                                        {{ substr($vendor['name'], 0, 1) }}
                                    </div>
                                    <div>
                                        <h2 class="text-lg font-bold text-gray-800">{{ $vendor['name'] }}</h2>
                                        <p class="text-xs text-gray-500"><span class="vendor-matching-so-count font-semibold text-teal-700">{{ count($vendor['sales_orders']) }}</span> Sales Order cần xử lý
                                        </p>
                                    </div>
                                </div>
                                @canany(['create_purchase_orders', 'create_needs_ordering'])
                                <button type="button" onclick="preparePo('{{ $vId }}')"
                                    class="bg-teal-600 text-white px-4 py-2 rounded-lg hover:bg-teal-700 transition-colors text-sm font-bold shadow-sm">
                                    <i class="fas fa-plus mr-2"></i> Tạo PO cho Hãng này
                                </button>
                                @endcanany
                            </div>

                            <div class="overflow-x-auto">
                                <table class="w-full text-left">
                                    <thead>
                                        <tr
                                            class="text-[11px] font-bold text-gray-400 uppercase tracking-wider border-b border-gray-100">
                                            <th class="px-6 py-3 w-10 text-center">
                                                <input type="checkbox"
                                                    class="rounded text-teal-600 focus:ring-teal-500 vendor-check-all"
                                                    data-vendor-id="{{ $vId }}">
                                            </th>
                                            <th class="px-6 py-3">Mã SO</th>
                                            <th class="px-6 py-3">Phân loại SP</th>
                                            <th class="px-6 py-3">Partner</th>
                                            <th class="px-6 py-3">End user</th>
                                            <th class="px-6 py-3 text-center">Total Giá nhập USD</th>
                                            <th class="px-6 py-3 text-center">Đã đặt</th>
                                            <th class="px-6 py-3 text-center">Còn thiếu</th>
                                            <th class="px-6 py-3 text-center w-28">Thao tác</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50">
                                        @foreach($vendor['sales_orders'] as $soId => $so)
                                            @php
                                                $soRemaining = $so['requested'] - $so['ordered'];
                                                $pSearchCombined = '';
                                                foreach ($so['products'] as $p) {
                                                    $pSearchCombined .= ' ' . ($p['part_number'] ?? '') . ' ' . ($p['serial_number'] ?? '') . ' ' . ($p['si_name'] ?? '') . ' ' . ($p['eu_name_mst'] ?? '') . ' ' . ($p['note'] ?? '');
                                                }
                                                $soSearchStr = Str::slug($so['code'] . ' ' . $so['pr_code'] . ' ' . ($so['partner'] ?? '') . ' ' . ($so['end_user'] ?? '') . ' ' . ($vendor['name'] ?? '') . $pSearchCombined, ' ')
                                                    . ' ' . mb_strtolower($so['code'] . ' ' . $so['pr_code'] . ' ' . ($so['partner'] ?? '') . ' ' . ($so['end_user'] ?? '') . ' ' . ($vendor['name'] ?? '') . $pSearchCombined);
                                            @endphp
                                            <tr class="hover:bg-teal-50/30 transition-colors cursor-pointer so-row"
                                                data-so-id="{{ $soId }}"
                                                data-vendor-id="{{ $vId }}"
                                                data-search="{{ $soSearchStr }}"
                                                @click="expandedSo === '{{ $soId }}' ? expandedSo = null : expandedSo = '{{ $soId }}'">
                                                <td class="px-6 py-4 text-center" @click.stop>
                                                    @if(($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null))
                                                    <span class="inline-flex text-red-500" title="{{ ($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null) === 'pending' ? 'Đơn bán đang chờ BOD duyệt hủy, tạm thời không tạo PO' : 'Đơn bán đã hủy' }}"><i class="fas fa-lock"></i></span>
                                                    @else
                                                    <input type="checkbox" class="rounded text-teal-600 focus:ring-teal-500 so-checkbox"
                                                        data-vendor-id="{{ $vId }}" data-so-id="{{ $soId }}">
                                                    @endif
                                                </td>
                                                <td class="px-6 py-4">
                                                    <div class="flex items-center gap-3">
                                                        <i class="fas fa-chevron-right text-gray-400 text-[10px] transition-transform duration-200"
                                                            :class="expandedSo === '{{ $soId }}' ? 'rotate-90 text-teal-600' : ''"></i>
                                                        <div>
                                                            @if(!empty($so['sale_id']))
                                                                <a href="{{ route('sales.show', $so['sale_id']) }}" target="_blank" class="font-bold text-teal-600 hover:underline hover:text-teal-700" @click.stop>
                                                                    {{ $so['code'] }}
                                                                </a>
                                                            @else
                                                                <div class="font-bold text-gray-800">{{ $so['code'] }}</div>
                                                            @endif
                                                            <div class="text-[10px] text-gray-400">{{ $so['pr_code'] }}</div>
@if(($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null) === 'pending')<span class="mt-1 inline-block rounded bg-red-100 border border-red-200 px-1.5 py-0.5 text-[10px] font-bold text-red-700"><i class="fas fa-hourglass-half"></i> Chờ BOD duyệt hủy</span>@elseif(($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null) === 'cancelled')<span class="mt-1 inline-block rounded bg-red-100 border border-red-200 px-1.5 py-0.5 text-[10px] font-bold text-red-700"><i class="fas fa-ban"></i> Đơn bán đã hủy</span>@endif
                                                            @if($so['trade_up_matrix'] !== 'none')<span class="mt-1 inline-block rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">Trade up {{ $so['trade_up_matrix'] === 'correct' ? 'đúng matrix' : 'không đúng matrix' }}</span>@endif
                                                            @if(!empty($so['is_license_from_other_distributor']))
                                                                <span class="mt-1 inline-flex items-center gap-1 rounded bg-amber-100 border border-amber-300 px-2 py-0.5 text-[10px] font-bold text-amber-900 shadow-2xs" title="License từ NPP khác: {{ $so['other_distributor_name'] }}">
                                                                    <i class="fas fa-certificate text-amber-600"></i> License NPP khác: {{ $so['other_distributor_name'] ?: 'Đã xác nhận' }}
                                                                </span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4">
                                                    {{-- BS 13: phân loại SP lấy từ dòng SO / P&L liên kết --}}
                                                    @php
                                                        $soDealTypes = collect($so['products'])->pluck('deal_item_type')->filter()->unique();
                                                    @endphp
                                                    <div class="flex flex-wrap gap-1">
                                                        @if($soDealTypes->isNotEmpty())
                                                            @foreach($soDealTypes as $dt)
                                                                {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($dt) !!}
                                                            @endforeach
                                                        @elseif(!empty($so['is_license_vnet']))
                                                            <span class="inline-block rounded bg-indigo-100 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-800">License VNET</span>
                                                        @else
                                                            <span class="text-gray-400 text-xs">-</span>
                                                        @endif
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-700">
                                                    {{ $so['partner'] ?: '-' }}
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-700">
                                                    {{ $so['end_user'] ?: '-' }}
                                                </td>
                                                <td class="px-6 py-4 text-center font-bold text-teal-700">
                                                    ${{ number_format($so['total_usd'], 2) }}
                                                </td>
                                                <td class="px-6 py-4 text-center text-blue-600 text-sm">
                                                    {{ number_format($so['ordered'], 0) }}</td>
                                                <td class="px-6 py-4 text-center font-bold text-red-500 text-sm">
                                                    {{ number_format($soRemaining, 0) }}</td>
                                                <td class="px-6 py-4 text-center" @click.stop>
                                                    <button type="button"
                                                        onclick="cancelSoOrderRequest({{ $so['id'] }}, '{{ addslashes($so['code']) }}')"
                                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-red-600 hover:text-white bg-red-50 hover:bg-red-600 border border-red-200 rounded-lg transition-all shadow-2xs"
                                                        title="Hủy đơn SO này khỏi Gom đơn & hoàn trả về Sales">
                                                        <i class="fas fa-undo-alt text-[10px]"></i>
                                                        <span>Hủy SO</span>
                                                    </button>
                                                </td>
                                            </tr>
 
                                             <!-- Expandable Product Detail Row -->
                                            <tr x-show="expandedSo === '{{ $soId }}'" x-cloak class="bg-gray-50/50 so-detail-row" data-detail-for-so="{{ $soId }}">
                                                <td colspan="9" class="px-6 py-4">
                                                    <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                                                        <div class="flex items-center justify-between mb-3">
                                                            <h4 class="font-bold text-sm text-gray-700">Chi tiết sản phẩm yêu cầu:</h4>
                                                            <div class="flex flex-wrap items-center gap-2">
                                                            @if($canEditEu)
                                                                @php
                                                                    $euFirst = collect($so['products'])->first(fn ($p) => !empty($p['eu_name_mst'])) ?? [];
                                                                    $euRaw = (string) ($euFirst['eu_name_mst'] ?? '');
                                                                    // "Tên EU - MST": tách MST ở cuối (tên EU có thể chứa " - ")
                                                                    [$euNamePart, $euMstPart] = preg_match('/^(.*\S)\s+-\s+([0-9][0-9\-]{7,})$/u', $euRaw, $m)
                                                                        ? [$m[1], $m[2]] : [$euRaw, ''];
                                                                @endphp
                                                                <button type="button"
                                                                    onclick="openEditEuModal({{ $so['id'] }}, @js($euNamePart), @js($euMstPart), @js($euFirst['eu_address'] ?? ''), @js($so['code']))"
                                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-blue-700 hover:text-white bg-blue-50 hover:bg-blue-600 border border-blue-200 rounded-lg transition-all shadow-2xs">
                                                                    <i class="fas fa-user-edit"></i>
                                                                    <span>Sửa thông tin EU (đồng bộ về đơn hàng)</span>
                                                                </button>
                                                            @endif
                                                            <button type="button"
                                                                onclick="cancelSoOrderRequest({{ $so['id'] }}, '{{ addslashes($so['code']) }}')"
                                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-red-600 hover:text-white bg-red-50 hover:bg-red-600 border border-red-200 rounded-lg transition-all shadow-2xs">
                                                                <i class="fas fa-undo-alt"></i>
                                                                <span>Hủy đơn SO này (Hoàn trả về Sales)</span>
                                                            </button>
                                                            </div>
                                                        </div>
                                                        <div class="mb-3 flex flex-wrap items-center gap-2">
                                                            @php
                                                                $soDealTypes = collect($so['products'])->pluck('deal_item_type')->filter()->unique();
                                                            @endphp
                                                            @foreach($soDealTypes as $dt)
                                                                {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($dt) !!}
                                                            @endforeach
                                                            @if(!empty($so['is_license_vnet']) && !$soDealTypes->contains('license_vnet'))
                                                                <span class="rounded bg-indigo-100 px-2 py-1 text-xs font-semibold text-indigo-800">License VNET</span>
                                                            @endif
                                                            @if(($so['trade_up_matrix'] ?? 'none') !== 'none')
                                                                <span class="rounded {{ $so['trade_up_matrix'] === 'incorrect' ? 'bg-amber-100 text-amber-800' : 'bg-teal-100 text-teal-800' }} px-2 py-1 text-xs font-semibold">
                                                                    Trade up {{ $so['trade_up_matrix'] === 'correct' ? 'đúng matrix' : 'không đúng matrix' }}
                                                                </span>
                                                                @if($so['trade_up_matrix'] === 'incorrect')
                                                                    <span class="text-xs {{ !empty($so['ohf_cost_added']) ? 'text-green-700' : 'text-red-700' }}">
                                                                        {{ !empty($so['ohf_cost_added']) ? 'Đã xác nhận OHF' : 'Chưa xác nhận OHF' }}
                                                                    </span>
                                                                @endif
                                                            @endif
                                                            @if(!empty($so['is_license_from_other_distributor']))
                                                                <span class="rounded bg-amber-100 border border-amber-300 px-2.5 py-1 text-xs font-bold text-amber-900 inline-flex items-center gap-1.5 shadow-2xs">
                                                                    <i class="fas fa-certificate text-amber-600 text-sm"></i>
                                                                    <span>License từ NPP khác: <strong class="text-amber-950 underline">{{ $so['other_distributor_name'] ?: 'Đã xác nhận' }}</strong></span>
                                                                </span>
                                                            @endif
                                                        </div>

                                                        @if(!empty($so['rejection_note']))
                                                            <div class="mb-3 p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-900 flex items-start gap-2">
                                                                <i class="fas fa-exclamation-triangle text-amber-600 mt-0.5"></i>
                                                                <div>
                                                                    <strong class="font-bold">Lý do hoàn trả / Thiếu thông tin:</strong>
                                                                    <div class="mt-0.5 font-medium italic text-amber-950">{{ $so['rejection_note'] }}</div>
                                                                </div>
                                                            </div>
                                                        @endif

                                                        <div class="overflow-x-auto">
                                                            <table class="w-full text-[10px] border-collapse border border-gray-200">
                                                                <thead class="bg-yellow-100">
                                                                    <tr class="border-b border-gray-300">
                                                                        <th class="border-r border-gray-300 p-2 text-center w-8"></th>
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
                                                                        <th class="p-2 text-center w-8"></th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    @foreach($so['products'] as $product)
                                                                        @php
                                                                            $pSearchStr = Str::slug(($product['part_number'] ?? '') . ' ' . ($product['serial_number'] ?? '') . ' ' . ($product['si_name'] ?? '') . ' ' . ($product['eu_name_mst'] ?? '') . ' ' . ($product['note'] ?? ''), ' ')
                                                                                . ' ' . mb_strtolower(($product['part_number'] ?? '') . ' ' . ($product['serial_number'] ?? '') . ' ' . ($product['si_name'] ?? '') . ' ' . ($product['eu_name_mst'] ?? '') . ' ' . ($product['note'] ?? ''));
                                                                        @endphp
                                                                        <tr class="border-b border-gray-200 hover:bg-gray-50 product-item-row"
                                                                            data-product-id="{{ $product['id'] }}"
                                                                            data-search="{{ $pSearchStr }}">
                                                                            <td class="border-r border-gray-200 p-2 text-center" @click.stop>
                                                                                @if(($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null))
                                                                                <span class="inline-flex text-red-500" title="{{ ($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null) === 'pending' ? 'Đơn bán đang chờ BOD duyệt hủy, tạm thời không tạo PO' : 'Đơn bán đã hủy' }}"><i class="fas fa-lock"></i></span>
                                                                                @else
                                                                                <input type="checkbox"
                                                                                    class="rounded text-teal-600 focus:ring-teal-500 item-checkbox"
                                                                                    data-vendor-id="{{ $vId }}" data-so-id="{{ $soId }}"
                                                                                    data-product-id="{{ $product['id'] }}">
                                                                                @endif
                                                                            </td>
                                                                            <td class="border-r border-gray-200 p-2">
                                                                                {{ $product['vendor_name'] ?: ($vendor['name'] ?? '-') }}
                                                                            </td>
                                                                            <td class="border-r border-gray-200 p-2 font-medium text-teal-700">
                                                                                {{ $product['part_number'] }}
                                                                                @if(!empty($product['is_cancelled']))
                                                                                    <span class="ml-1 px-1.5 py-0.5 text-[8px] bg-red-100 text-red-600 rounded font-bold">ĐÃ HỦY</span>
                                                                                @endif
                                                                                @if(!empty($product['unit']))
                                                                                    <span class="text-gray-400 font-normal text-[9px]">({{ $product['unit'] }})</span>
                                                                                @endif
                                                                                @if($canEditEu && !empty($product['can_edit_name']))
                                                                                    <button type="button" @click.stop onclick="event.stopPropagation(); openEditItemNameModal({{ $product['id'] }}, @js($product['part_number']))"
                                                                                        class="ml-1 text-blue-500 hover:text-blue-700" title="Sửa nội dung sản phẩm (đồng bộ về đơn hàng)">
                                                                                        <i class="fas fa-pen text-[10px]"></i>
                                                                                    </button>
                                                                                @endif
                                                                            </td>
                                                                            <td class="border-r border-gray-200 p-2 text-center">
                                                                                {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($product['deal_item_type'] ?? null) !!}
                                                                            </td>
                                                                            <td class="border-r border-gray-200 p-2 text-center font-bold">
                                                                                {{ $product['remaining'] + 0 }}
                                                                                @if($product['ordered'] > 0)
                                                                                    <div class="text-[8px] text-gray-400 font-normal">(tổng: {{ $product['requested'] + 0 }})</div>
                                                                                @endif
                                                                            </td>
                                                                            <td class="border-r border-gray-200 p-2 text-center text-blue-600">
                                                                                {{ number_format($product['profit_percent'] ?? 0, 1) }}%
                                                                            </td>
                                                                            <td class="border-r border-gray-200 p-2 text-gray-500">
                                                                                {{ $product['serial_number'] ?: '-' }}
                                                                            </td>
                                                                            <td class="border-r border-gray-200 p-2 text-gray-500 whitespace-pre-line">
                                                                                {{ $product['exp_date'] ?: '-' }}
                                                                            </td>
                                                                            <td class="border-r border-gray-200 p-2 text-gray-700">
                                                                                {{ $product['si_name'] ?: '-' }}
                                                                            </td>
                                                                            <td class="border-r border-gray-200 p-2 text-gray-600">
                                                                                {{ $product['eu_name_mst'] ?: '-' }}
                                                                                @if(!empty($product['eu_check']) && $product['eu_check']['level'] !== 'ok')
                                                                                    <div class="mt-0.5 text-[9px] font-semibold text-amber-700"><i class="fas fa-exclamation-triangle"></i> {{ $product['eu_check']['message'] }}</div>
                                                                                @endif
                                                                            </td>
                                                                            <td class="border-r border-gray-200 p-2 text-gray-500">
                                                                                {{ $product['note'] ?: '-' }}
                                                                                <input type="number" name="items_data[{{ $product['id'] }}]"
                                                                                    value="{{ $product['remaining'] }}"
                                                                                    class="order-qty-input hidden" disabled
                                                                                    data-pr-item-id="{{ $product['id'] }}">
                                                                            </td>
                                                                            <td class="p-2 text-center" @click.stop>
                                                                                <button type="button"
                                                                                    onclick="cancelPrItem({{ $product['id'] }}, '{{ addslashes($product['part_number']) }}')"
                                                                                    class="text-red-400 hover:text-red-600 transition-colors"
                                                                                    title="Hủy sản phẩm">
                                                                                    <i class="fas fa-times-circle text-sm"></i>
                                                                                </button>
                                                                            </td>
                                                                        </tr>
                                                                    @endforeach
                                                                </tbody>
                                                            </table>
                                                        </div>

                                                        @php
                                                            $sale = $so['sale'] ?? null;
                                                            $payStatus = $so['pay_status'] ?? ($sale ? $sale->getPaymentConditionStatus() : null);
                                                        @endphp
                                                        @if($sale && $payStatus)
                                                            <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4 bg-gray-50/50 p-3 rounded-lg border border-gray-200/80 text-xs">
                                                                <div>
                                                                    <h5 class="font-bold text-gray-700 mb-2 flex items-center gap-1">
                                                                        <i class="fas fa-file-invoice-dollar text-teal-600"></i> Điều khoản & Trạng thái thanh toán (SO: {{ $sale->code ?? $so['code'] }})
                                                                    </h5>
                                                                    <div class="space-y-1 text-gray-600">
                                                                        <div>Tổng tiền đơn hàng: <span class="font-semibold text-gray-800">{{ number_format($sale->total ?? 0, 0) }}đ</span></div>
                                                                        <div>Đã thanh toán: <span class="font-semibold text-green-600">{{ number_format($sale->paid_amount ?? 0, 0) }}đ</span></div>
                                                                        <div>Hình thức: <span class="font-semibold text-gray-700">
                                                                            {{ ($sale->payment_term_type ?? '') === 'prepaid_100' ? 'Thanh toán trước 100%' : (($sale->payment_term_type ?? '') === 'postpaid' ? 'Thanh toán sau giao hàng' : (($sale->payment_term_type ?? '') === 'milestones' ? 'Thanh toán từng đợt' : (($sale->payment_term_type ?? '') === 'bod_exception' ? 'Ngoại lệ duyệt BOD' : ($sale->payment_term_type ?? '-')))) }}
                                                                        </span></div>
                                                                        <div class="flex items-center gap-1.5 mt-1.5">
                                                                            <span>Điều kiện đặt hàng:</span>
                                                                            @if(!empty($payStatus['eligible_for_order']))
                                                                                <span class="px-2 py-0.5 rounded-full bg-green-100 text-green-800 font-bold uppercase text-[9px]"><i class="fas fa-check mr-1"></i>ĐỦ ĐIỀU KIỆN</span>
                                                                            @else
                                                                                <span class="px-2 py-0.5 rounded-full bg-red-100 text-red-800 font-bold uppercase text-[9px]"><i class="fas fa-ban mr-1"></i>CHƯA ĐỦ ĐIỀU KIỆN</span>
                                                                            @endif
                                                                            @if(!empty($payStatus['has_exception']))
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
                                                                                                <a href="{{ asset('storage/' . $ms['proof_file_path']) }}" target="_blank"
                                                                                                    class="text-[10px] text-blue-600 hover:underline flex items-center gap-1 justify-end" title="Tải UNC">
                                                                                                    <i class="fas fa-file-invoice"></i> UNC
                                                                                                </a>
                                                                                            </div>
                                                                                        @endif
                                                                                        @if(isset($ms['bod_approval_file_path']) && $ms['bod_approval_file_path'])
                                                                                            <div class="mt-1">
                                                                                                <a href="{{ asset('storage/' . $ms['bod_approval_file_path']) }}" target="_blank"
                                                                                                    class="text-[10px] text-amber-600 hover:underline flex items-center gap-1 justify-end" title="Tải phê duyệt BOD">
                                                                                                    <i class="fas fa-shield-alt"></i> BOD
                                                                                                </a>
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

                                                        {{-- PR Notes and Attachments --}}
                                                        <div class="mt-3 pt-3 border-t border-gray-100 grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                                                            <div>
                                                                <h5 class="font-bold text-gray-600 uppercase text-[10px] mb-1">Ghi chú yêu cầu (PR)</h5>
                                                                @if(!empty($so['note']))
                                                                    <p class="text-xs text-gray-700 whitespace-pre-line">{{ $so['note'] }}</p>
                                                                @else
                                                                    <p class="text-gray-400 italic">Không có ghi chú</p>
                                                                @endif
                                                            </div>
                                                            <div>
                                                                <h5 class="font-bold text-gray-600 uppercase text-[10px] mb-1">Tài liệu PR đính kèm</h5>
                                                                @if(isset($so['attachments']) && $so['attachments']->count() > 0)
                                                                    <div class="space-y-1.5">
                                                                        @foreach($so['attachments'] as $att)
                                                                            <div class="flex items-center justify-between bg-white px-2.5 py-1.5 rounded border border-gray-200 text-xs">
                                                                                <div class="flex items-center gap-2 overflow-hidden">
                                                                                    <i class="{{ $att->file_icon }} text-sm text-teal-600"></i>
                                                                                    <span class="truncate font-medium text-gray-700" title="{{ $att->file_name }}">{{ $att->file_name }}</span>
                                                                                </div>
                                                                                @if(!empty($so['sale_id']))
                                                                                    <a href="{{ route('sales.order-request.attachment.download', [$so['sale_id'], $att->id]) }}" 
                                                                                       class="text-teal-600 hover:text-teal-700 font-bold shrink-0 ml-2" @click.stop>
                                                                                        Tải về
                                                                                    </a>
                                                                                @endif
                                                                            </div>
                                                                        @endforeach
                                                                    </div>
                                                                @else
                                                                    <p class="text-gray-400 italic">Không có tệp đính kèm</p>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endforeach
                </div>


        @endif

        {{-- Danh sách sản phẩm đã hủy --}}
        @if(isset($cancelledItems) && $cancelledItems->count() > 0)
            <div class="mt-8" x-data="{ showCancelled: false }">
                <button type="button" @click="showCancelled = !showCancelled"
                    class="flex items-center gap-2 text-sm text-gray-500 hover:text-gray-700 transition-colors mb-3">
                    <i class="fas fa-chevron-right text-[10px] transition-transform duration-200"
                        :class="showCancelled ? 'rotate-90' : ''"></i>
                    <i class="fas fa-ban text-red-400"></i>
                    Sản phẩm đã hủy ({{ $cancelledItems->count() }})
                </button>
                <div x-show="showCancelled" x-cloak class="bg-white rounded-xl shadow-sm border border-red-100 overflow-hidden">
                    <div class="bg-red-50 px-6 py-3 border-b border-red-100">
                        <h3 class="text-sm font-bold text-red-700">
                            <i class="fas fa-ban mr-2"></i>Sản phẩm đã hủy — không tham gia đặt hàng
                        </h3>
                    </div>
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">
                                <th class="px-6 py-2">Sản phẩm</th>
                                <th class="px-6 py-2">Hãng</th>
                                <th class="px-6 py-2">Mã SO</th>
                                <th class="px-6 py-2 text-center">Số lượng</th>
                                <th class="px-6 py-2 text-center">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($cancelledItems as $ci)
                                <tr class="hover:bg-gray-50 text-gray-400">
                                    <td class="px-6 py-3">
                                        <span class="line-through">{{ $ci->part_number }}</span>
                                        <span class="ml-2 px-1.5 py-0.5 text-[9px] font-bold bg-red-100 text-red-600 rounded">ĐÃ
                                            HỦY</span>
                                    </td>
                                    <td class="px-6 py-3">{{ $ci->vendor?->name ?? $ci->vendor }}</td>
                                    <td class="px-6 py-3">
                                        {{ $ci->saleOrderRequest?->sale?->code ?? $ci->saleOrderRequest?->code ?? 'N/A' }}</td>
                                    <td class="px-6 py-3 text-center">{{ $ci->quantity + 0 }}</td>
                                    <td class="px-6 py-3 text-center">
                                        <form action="{{ route('purchase-requests.items.restore', $ci->id) }}" method="POST"
                                            class="inline">
                                            @csrf
                                            <button type="submit"
                                                onclick="return confirm('Khôi phục sản phẩm này về danh sách cần đặt?')"
                                                class="text-teal-500 hover:text-teal-700 transition-colors text-xs font-bold">
                                                <i class="fas fa-undo mr-1"></i>Khôi phục
                                             </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
        </div>
    <!-- Tab 3: Đơn Ticket -->
    <div id="tab-preload" class="tab-content {{ $activeTab === 'preload' ? '' : 'hidden' }}">
        @if(empty($preloadVendorGroups))
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-12 text-center text-gray-400">
                <i class="fas fa-ticket-alt text-5xl mb-4 text-gray-300"></i>
                <p class="text-lg font-medium text-gray-600">Tuyệt vời! Hiện tại không có yêu cầu từ Ticket nào cần đặt mới.</p>
            </div>
        @else
            <!-- Thông báo tìm kiếm trống cho Tab 3 -->
            <div class="needs-ordering-no-search-results hidden bg-white rounded-xl shadow-xs border border-gray-200 p-12 text-center text-gray-500 mb-6">
                <div class="w-14 h-14 bg-teal-50 text-teal-600 rounded-full flex items-center justify-center mx-auto mb-3 text-xl">
                    <i class="fas fa-search"></i>
                </div>
                <h3 class="text-base font-bold text-gray-800 mb-1">Không tìm thấy yêu cầu Ticket phù hợp</h3>
                <p class="text-xs text-gray-500 mb-4 max-w-md mx-auto">Không có yêu cầu Ticket nào khớp với từ khóa tìm kiếm hoặc bộ lọc Hãng trong tab này.</p>
                <button type="button" onclick="resetNeedsOrderingFilters()" class="inline-flex items-center gap-1.5 px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold rounded-lg transition-colors">
                    <i class="fas fa-times"></i> Xóa bộ lọc tìm kiếm
                </button>
            </div>

            <div class="grid grid-cols-1 gap-8" x-data="{ expandedSo: null }">
                @foreach($preloadVendorGroups as $vId => $vendor)
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden vendor-section"
                        data-vendor-id="{{ $vId }}" data-vendor-name="{{ $vendor['name'] }}">
                        <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 flex justify-between items-center">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 bg-teal-100 text-teal-700 rounded-full flex items-center justify-center font-bold">
                                    {{ substr($vendor['name'], 0, 1) }}
                                </div>
                                <div>
                                    <h2 class="text-lg font-bold text-gray-800">{{ $vendor['name'] }}</h2>
                                    <p class="text-xs text-gray-500"><span class="vendor-matching-so-count font-semibold text-teal-700">{{ count($vendor['sales_orders']) }}</span> Yêu cầu Ticket cần xử lý</p>
                                </div>
                            </div>
                            @canany(['create_purchase_orders', 'create_needs_ordering'])
                            <button type="button" onclick="preparePo('{{ $vId }}')"
                                class="bg-teal-600 text-white px-4 py-2 rounded-lg hover:bg-teal-700 transition-colors text-sm font-bold shadow-sm">
                                <i class="fas fa-plus mr-2"></i> Tạo PO cho Hãng này
                            </button>
                            @endcanany
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left">
                                <thead>
                                    <tr class="text-[11px] font-bold text-gray-400 uppercase tracking-wider border-b border-gray-100">
                                        <th class="px-6 py-3 w-10 text-center">
                                            <input type="checkbox"
                                                class="rounded text-teal-600 focus:ring-teal-500 vendor-check-all"
                                                data-vendor-id="{{ $vId }}">
                                        </th>
                                        <th class="px-6 py-3">Mã yêu cầu Ticket</th>
                                        <th class="px-6 py-3 text-center">Ghi chú</th>
                                        <th class="px-6 py-3 text-center">Đã đặt</th>
                                        <th class="px-6 py-3 text-center">Còn thiếu</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-50">
                                    @foreach($vendor['sales_orders'] as $soId => $so)
                                        @php
                                            $soRemaining = $so['requested'] - $so['ordered'];
                                            $pSearchCombined = '';
                                            foreach ($so['products'] as $p) {
                                                $pSearchCombined .= ' ' . ($p['part_number'] ?? '') . ' ' . ($p['serial_number'] ?? '') . ' ' . ($p['si_name'] ?? '') . ' ' . ($p['eu_name_mst'] ?? '') . ' ' . ($p['note'] ?? '');
                                            }
                                            $soSearchStr = Str::slug($so['code'] . ' ' . ($so['note'] ?? '') . ' ' . ($vendor['name'] ?? '') . $pSearchCombined, ' ')
                                                . ' ' . mb_strtolower($so['code'] . ' ' . ($so['note'] ?? '') . ' ' . ($vendor['name'] ?? '') . $pSearchCombined);
                                        @endphp
                                        <tr class="hover:bg-teal-50/30 transition-colors cursor-pointer so-row"
                                            data-so-id="{{ $soId }}"
                                            data-vendor-id="{{ $vId }}"
                                            data-search="{{ $soSearchStr }}"
                                            @click="expandedSo === '{{ $soId }}' ? expandedSo = null : expandedSo = '{{ $soId }}'">
                                            <td class="px-6 py-4 text-center" @click.stop>
                                                @if(($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null))
                                                <span class="inline-flex text-red-500" title="{{ ($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null) === 'pending' ? 'Đơn bán đang chờ BOD duyệt hủy, tạm thời không tạo PO' : 'Đơn bán đã hủy' }}"><i class="fas fa-lock"></i></span>
                                                @else
                                                <input type="checkbox" class="rounded text-teal-600 focus:ring-teal-500 so-checkbox"
                                                    data-vendor-id="{{ $vId }}" data-so-id="{{ $soId }}">
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 font-semibold text-gray-900">
                                                <div class="flex items-center gap-2">
                                                    <i class="fas fa-chevron-right text-gray-300 text-xs transition-transform duration-200"
                                                        :class="expandedSo === '{{ $soId }}' ? 'rotate-90' : ''"></i>
                                                    {{ $so['code'] }}
                                                </div>
                                                @php
                                                    $soDealTypes = collect($so['products'])->pluck('deal_item_type')->filter()->unique();
                                                @endphp
                                                @if($soDealTypes->isNotEmpty())
                                                    <div class="mt-1 flex flex-wrap gap-1">
                                                        @foreach($soDealTypes as $dt)
                                                            {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($dt) !!}
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 text-gray-500 text-sm">
                                                {{ Str::limit($so['note'], 50) }}
                                            </td>
                                            <td class="px-6 py-4 text-center font-medium text-gray-500">
                                                {{ number_format($so['ordered'], 0) }}
                                            </td>
                                            <td class="px-6 py-4 text-center font-bold text-teal-600">
                                                {{ number_format($soRemaining, 0) }}
                                            </td>
                                        </tr>

                                        <!-- Expandable Product Detail Row -->
                                        <tr x-show="expandedSo === '{{ $soId }}'" x-cloak class="bg-gray-50/50 so-detail-row" data-detail-for-so="{{ $soId }}">
                                            <td colspan="5" class="px-6 py-4">
                                                <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                                                    <h4 class="font-bold text-sm mb-3 text-gray-700">Chi tiết sản phẩm yêu cầu:</h4>
                                                    @if($soDealTypes->isNotEmpty())
                                                        <div class="mb-3 flex flex-wrap items-center gap-2">
                                                            @foreach($soDealTypes as $dt)
                                                                {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($dt) !!}
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                    
                                                    @if(!empty($so['rejection_note']))
                                                        <div class="mb-3 p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-900 flex items-start gap-2">
                                                            <i class="fas fa-exclamation-triangle text-amber-600 mt-0.5"></i>
                                                            <div>
                                                                <strong class="font-bold">Lý do hoàn trả / Thiếu thông tin:</strong>
                                                                <div class="mt-0.5 font-medium italic text-amber-950">{{ $so['rejection_note'] }}</div>
                                                            </div>
                                                        </div>
                                                    @endif
                                                    @include('purchasing.partials.pnl-approval-notes', ['notes' => $pnlApprovalNotesBySale[$so['sale_id'] ?? 0] ?? collect()])

                                                    <div class="overflow-x-auto">
                                                        <table class="w-full text-[10px] border-collapse border border-gray-200">
                                                            <thead class="bg-yellow-100">
                                                                <tr class="border-b border-gray-300">
                                                                    <th class="border-r border-gray-300 p-2 text-center w-8"></th>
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
                                                                    <th class="p-2 text-center w-8"></th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                @foreach($so['products'] as $product)
                                                                    @php
                                                                        $pSearchStr = Str::slug(($product['part_number'] ?? '') . ' ' . ($product['serial_number'] ?? '') . ' ' . ($product['si_name'] ?? '') . ' ' . ($product['eu_name_mst'] ?? '') . ' ' . ($product['note'] ?? ''), ' ')
                                                                            . ' ' . mb_strtolower(($product['part_number'] ?? '') . ' ' . ($product['serial_number'] ?? '') . ' ' . ($product['si_name'] ?? '') . ' ' . ($product['eu_name_mst'] ?? '') . ' ' . ($product['note'] ?? ''));
                                                                    @endphp
                                                                    <tr class="border-b border-gray-200 hover:bg-gray-50 product-item-row"
                                                                        data-product-id="{{ $product['id'] }}"
                                                                        data-search="{{ $pSearchStr }}">
                                                                        <td class="border-r border-gray-200 p-2 text-center" @click.stop>
                                                                            @if(($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null))
                                                                            <span class="inline-flex text-red-500" title="{{ ($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null) === 'pending' ? 'Đơn bán đang chờ BOD duyệt hủy, tạm thời không tạo PO' : 'Đơn bán đã hủy' }}"><i class="fas fa-lock"></i></span>
                                                                            @else
                                                                            <input type="checkbox"
                                                                                class="rounded text-teal-600 focus:ring-teal-500 item-checkbox"
                                                                                data-vendor-id="{{ $vId }}" data-so-id="{{ $soId }}"
                                                                                data-product-id="{{ $product['id'] }}">
                                                                            @endif
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2">
                                                                            {{ $product['vendor_name'] ?: ($vendor['name'] ?? '-') }}
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 font-medium text-teal-700">
                                                                            {{ $product['part_number'] }}
                                                                            @if(!empty($product['is_cancelled']))
                                                                                <span class="ml-1 px-1.5 py-0.5 text-[8px] bg-red-100 text-red-600 rounded font-bold">ĐÃ HỦY</span>
                                                                            @endif
                                                                            @if(!empty($product['unit']))
                                                                                <span class="text-gray-400 font-normal text-[9px]">({{ $product['unit'] }})</span>
                                                                            @endif
                                                                            @if($canEditEu && !empty($product['can_edit_name']))
                                                                                <button type="button" @click.stop onclick="event.stopPropagation(); openEditItemNameModal({{ $product['id'] }}, @js($product['part_number']))"
                                                                                    class="ml-1 text-blue-500 hover:text-blue-700" title="Sửa nội dung sản phẩm (đồng bộ về đơn hàng)">
                                                                                    <i class="fas fa-pen text-[10px]"></i>
                                                                                </button>
                                                                            @endif
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-center">
                                                                            {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($product['deal_item_type'] ?? null) !!}
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-center font-bold">
                                                                            {{ $product['remaining'] + 0 }}
                                                                            @if($product['ordered'] > 0)
                                                                                <div class="text-[8px] text-gray-400 font-normal">(tổng: {{ $product['requested'] + 0 }})</div>
                                                                            @endif
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-center text-blue-600">
                                                                            {{ number_format($product['profit_percent'] ?? 0, 1) }}%
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-gray-500">
                                                                            {{ $product['serial_number'] ?: '-' }}
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-gray-500 whitespace-pre-line">
                                                                            {{ $product['exp_date'] ?: '-' }}
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-gray-700">
                                                                            {{ $product['si_name'] ?: '-' }}
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-gray-600">
                                                                            {{ $product['eu_name_mst'] ?: '-' }}
                                                                                @if(!empty($product['eu_check']) && $product['eu_check']['level'] !== 'ok')
                                                                                    <div class="mt-0.5 text-[9px] font-semibold text-amber-700"><i class="fas fa-exclamation-triangle"></i> {{ $product['eu_check']['message'] }}</div>
                                                                                @endif
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-gray-500">
                                                                            {{ $product['note'] ?: '-' }}
                                                                            <input type="number" name="items_data[{{ $product['id'] }}]"
                                                                                value="{{ $product['remaining'] }}"
                                                                                class="order-qty-input hidden" disabled
                                                                                data-pr-item-id="{{ $product['id'] }}">
                                                                        </td>
                                                                        <td class="p-2 text-center" @click.stop>
                                                                            <button type="button"
                                                                                onclick="cancelPrItem({{ $product['id'] }}, '{{ addslashes($product['part_number']) }}')"
                                                                                class="text-red-400 hover:text-red-600 transition-colors"
                                                                                title="Hủy sản phẩm">
                                                                                <i class="fas fa-times-circle text-sm"></i>
                                                                            </button>
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>

                                                    {{-- PR Notes and Attachments --}}
                                                    <div class="mt-3 pt-3 border-t border-gray-100 grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                                                        <div>
                                                            <h5 class="font-bold text-gray-600 uppercase text-[10px] mb-1">Ghi chú yêu cầu (PR)</h5>
                                                            @if(!empty($so['note']))
                                                                <p class="text-xs text-gray-700 whitespace-pre-line">{{ $so['note'] }}</p>
                                                            @else
                                                                <p class="text-gray-400 italic">Không có ghi chú</p>
                                                            @endif
                                                        </div>
                                                        <div>
                                                            <h5 class="font-bold text-gray-600 uppercase text-[10px] mb-1">Tài liệu PR đính kèm</h5>
                                                            @if(isset($so['attachments']) && $so['attachments']->count() > 0)
                                                                <div class="space-y-1.5">
                                                                    @foreach($so['attachments'] as $att)
                                                                        <div class="flex items-center justify-between bg-white px-2.5 py-1.5 rounded border border-gray-200 text-xs">
                                                                            <div class="flex items-center gap-2 overflow-hidden">
                                                                                <i class="{{ $att->file_icon }} text-sm text-teal-600"></i>
                                                                                <span class="truncate font-medium text-gray-700" title="{{ $att->file_name }}">{{ $att->file_name }}</span>
                                                                            </div>
                                                                            @if(!empty($so['sale_id']))
                                                                                <a href="{{ route('sales.order-request.attachment.download', [$so['sale_id'], $att->id]) }}" 
                                                                                   class="text-teal-600 hover:text-teal-700 font-bold shrink-0 ml-2" @click.stop>
                                                                                    Tải về
                                                                                </a>
                                                                            @endif
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @else
                                                                <p class="text-gray-400 italic">Không có tệp đính kèm</p>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Tab: Đặt qua NPP khác -->
    <div id="tab-other-distributor" class="tab-content {{ $activeTab === 'other-distributor' ? '' : 'hidden' }}">
        @if(empty($otherDistributorGroups))
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-12 text-center text-gray-400">
                <i class="fas fa-store-slash text-5xl mb-4 text-amber-200"></i>
                <p class="text-lg font-medium text-gray-600">Hiện tại không có đơn hàng nào chọn mua qua Nhà phân phối khác.</p>
                <p class="text-xs text-gray-400 mt-1">Các đơn hàng mua license từ NPP khác do Sales tick chọn trong Yêu cầu đặt hàng sẽ hiển thị tại đây.</p>
            </div>
        @else
            <!-- Thông báo tìm kiếm trống cho Tab 2 -->
            <div class="needs-ordering-no-search-results hidden bg-white rounded-xl shadow-xs border border-gray-200 p-12 text-center text-gray-500 mb-6">
                <div class="w-14 h-14 bg-amber-50 text-amber-600 rounded-full flex items-center justify-center mx-auto mb-3 text-xl">
                    <i class="fas fa-search"></i>
                </div>
                <h3 class="text-base font-bold text-gray-800 mb-1">Không tìm thấy đơn hàng phù hợp</h3>
                <p class="text-xs text-gray-500 mb-4 max-w-md mx-auto">Không có đơn hàng nào khớp với từ khóa tìm kiếm hoặc bộ lọc Hãng trong tab này.</p>
                <button type="button" onclick="resetNeedsOrderingFilters()" class="inline-flex items-center gap-1.5 px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold rounded-lg transition-colors">
                    <i class="fas fa-times"></i> Xóa bộ lọc tìm kiếm
                </button>
            </div>

            <div class="mb-4 p-4 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800 flex items-center gap-2">
                <i class="fas fa-info-circle text-amber-600 text-sm"></i>
                <span>Danh sách các đơn hàng yêu cầu mua License hoặc thiết bị qua <strong>Nhà phân phối khác (trong nước)</strong> thay vì đặt trực tiếp với Hãng.</span>
            </div>

            <div class="grid grid-cols-1 gap-8" x-data="{ expandedSo: null, currentVendor: null }">
                @foreach($otherDistributorGroups as $vId => $vendor)
                    <div class="bg-white rounded-xl shadow-sm border border-amber-200 overflow-hidden vendor-section"
                        data-vendor-id="{{ $vId }}" data-vendor-name="{{ $vendor['name'] }}">
                        <div class="bg-amber-50/70 px-6 py-4 border-b border-amber-200 flex justify-between items-center">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 bg-amber-200 text-amber-800 rounded-full flex items-center justify-center font-bold">
                                    <i class="fas fa-store"></i>
                                </div>
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h2 class="text-lg font-bold text-gray-800">{{ $vendor['name'] }}</h2>
                                        <span class="bg-amber-100 text-amber-800 border border-amber-300 text-[10px] font-bold px-2 py-0.5 rounded-full uppercase">NPP Khác</span>
                                    </div>
                                    <p class="text-xs text-gray-500"><span class="vendor-matching-so-count font-semibold text-amber-700">{{ count($vendor['sales_orders']) }}</span> Sales Order cần xử lý</p>
                                </div>
                            </div>
                            @canany(['create_purchase_orders', 'create_needs_ordering'])
                            <button type="button" onclick="preparePo('{{ $vId }}')"
                                class="bg-amber-600 text-white px-4 py-2 rounded-lg hover:bg-amber-700 transition-colors text-sm font-bold shadow-sm flex items-center gap-1.5">
                                <i class="fas fa-plus"></i> Tạo PO cho NPP này
                            </button>
                            @endcanany
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left">
                                <thead>
                                    <tr class="text-[11px] font-bold text-gray-400 uppercase tracking-wider border-b border-gray-100">
                                        <th class="px-6 py-3 w-10 text-center">
                                            <input type="checkbox"
                                                class="rounded text-amber-600 focus:ring-amber-500 vendor-check-all"
                                                data-vendor-id="{{ $vId }}">
                                        </th>
                                        <th class="px-6 py-3">Mã SO</th>
                                        <th class="px-6 py-3">Phân loại SP</th>
                                        <th class="px-6 py-3">Partner</th>
                                        <th class="px-6 py-3">End user</th>
                                        <th class="px-6 py-3 text-center">Total Giá nhập USD</th>
                                        <th class="px-6 py-3 text-center">Đã đặt</th>
                                        <th class="px-6 py-3 text-center">Còn thiếu</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-50">
                                    @foreach($vendor['sales_orders'] as $soId => $so)
                                        @php
                                            $soRemaining = $so['requested'] - $so['ordered'];
                                            $pSearchCombined = '';
                                            foreach ($so['products'] as $p) {
                                                $pSearchCombined .= ' ' . ($p['part_number'] ?? '') . ' ' . ($p['serial_number'] ?? '') . ' ' . ($p['si_name'] ?? '') . ' ' . ($p['eu_name_mst'] ?? '') . ' ' . ($p['note'] ?? '');
                                            }
                                            $soSearchStr = Str::slug($so['code'] . ' ' . $so['pr_code'] . ' ' . ($so['partner'] ?? '') . ' ' . ($so['end_user'] ?? '') . ' ' . ($vendor['name'] ?? '') . ' ' . ($so['other_distributor_name'] ?? '') . $pSearchCombined, ' ')
                                                . ' ' . mb_strtolower($so['code'] . ' ' . $so['pr_code'] . ' ' . ($so['partner'] ?? '') . ' ' . ($so['end_user'] ?? '') . ' ' . ($vendor['name'] ?? '') . ' ' . ($so['other_distributor_name'] ?? '') . $pSearchCombined);
                                        @endphp
                                        <tr class="hover:bg-amber-50/40 transition-colors cursor-pointer so-row"
                                            data-so-id="{{ $soId }}"
                                            data-vendor-id="{{ $vId }}"
                                            data-search="{{ $soSearchStr }}"
                                            @click="expandedSo === '{{ $soId }}' ? expandedSo = null : expandedSo = '{{ $soId }}'">
                                            <td class="px-6 py-4 text-center" @click.stop>
                                                @if(($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null))
                                                <span class="inline-flex text-red-500" title="{{ ($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null) === 'pending' ? 'Đơn bán đang chờ BOD duyệt hủy, tạm thời không tạo PO' : 'Đơn bán đã hủy' }}"><i class="fas fa-lock"></i></span>
                                                @else
                                                <input type="checkbox" class="rounded text-amber-600 focus:ring-amber-500 so-checkbox"
                                                    data-vendor-id="{{ $vId }}" data-so-id="{{ $soId }}">
                                                @endif
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="flex items-center gap-3">
                                                    <i class="fas fa-chevron-right text-gray-400 text-[10px] transition-transform duration-200"
                                                        :class="expandedSo === '{{ $soId }}' ? 'rotate-90 text-amber-600' : ''"></i>
                                                    <div>
                                                        @if(!empty($so['sale_id']))
                                                            <a href="{{ route('sales.show', $so['sale_id']) }}" target="_blank" class="font-bold text-amber-700 hover:underline" @click.stop>
                                                                {{ $so['code'] }}
                                                            </a>
                                                        @else
                                                            <div class="font-bold text-gray-800">{{ $so['code'] }}</div>
                                                        @endif
                                                        <div class="text-[10px] text-gray-400">{{ $so['pr_code'] }}</div>
@if(($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null) === 'pending')<span class="mt-1 inline-block rounded bg-red-100 border border-red-200 px-1.5 py-0.5 text-[10px] font-bold text-red-700"><i class="fas fa-hourglass-half"></i> Chờ BOD duyệt hủy</span>@elseif(($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null) === 'cancelled')<span class="mt-1 inline-block rounded bg-red-100 border border-red-200 px-1.5 py-0.5 text-[10px] font-bold text-red-700"><i class="fas fa-ban"></i> Đơn bán đã hủy</span>@endif
                                                        <span class="mt-1 inline-flex items-center gap-1 rounded bg-amber-100 border border-amber-300 px-2 py-0.5 text-[10px] font-bold text-amber-900 shadow-2xs">
                                                            <i class="fas fa-certificate text-amber-600"></i> NPP: {{ $so['other_distributor_name'] ?: 'NPP trong nước' }}
                                                        </span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="flex flex-wrap gap-1">
                                                    @forelse(collect($so['products'])->pluck('deal_item_type')->filter()->unique() as $dt)
                                                        {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($dt) !!}
                                                    @empty
                                                        <span class="text-gray-400 text-xs">-</span>
                                                    @endforelse
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-700">{{ $so['partner'] ?: '-' }}</td>
                                            <td class="px-6 py-4 text-sm text-gray-700">{{ $so['end_user'] ?: '-' }}</td>
                                            <td class="px-6 py-4 text-center font-bold text-amber-800">${{ number_format($so['total_usd'], 2) }}</td>
                                            <td class="px-6 py-4 text-center text-blue-600 text-sm">{{ number_format($so['ordered'], 0) }}</td>
                                            <td class="px-6 py-4 text-center font-bold text-red-500 text-sm">{{ number_format($soRemaining, 0) }}</td>
                                        </tr>

                                        <!-- Expandable Product Detail Row -->
                                        <tr x-show="expandedSo === '{{ $soId }}'" x-cloak class="bg-gray-50/50 so-detail-row" data-detail-for-so="{{ $soId }}">
                                            <td colspan="8" class="px-6 py-4">
                                                <div class="bg-white p-4 rounded-lg border border-amber-200 shadow-sm">
                                                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                                        <h4 class="font-bold text-sm text-gray-700">Chi tiết sản phẩm yêu cầu:</h4>
                                                        @if($canEditEu)
                                                            @php
                                                                $euFirst = collect($so['products'])->first(fn ($p) => !empty($p['eu_name_mst'])) ?? [];
                                                                $euRaw = (string) ($euFirst['eu_name_mst'] ?? '');
                                                                [$euNamePart, $euMstPart] = preg_match('/^(.*\S)\s+-\s+([0-9][0-9\-]{7,})$/u', $euRaw, $m)
                                                                    ? [$m[1], $m[2]] : [$euRaw, ''];
                                                            @endphp
                                                            <button type="button"
                                                                onclick="openEditEuModal({{ $so['id'] }}, @js($euNamePart), @js($euMstPart), @js($euFirst['eu_address'] ?? ''), @js($so['code']))"
                                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-blue-700 hover:text-white bg-blue-50 hover:bg-blue-600 border border-blue-200 rounded-lg transition-all shadow-2xs">
                                                                <i class="fas fa-user-edit"></i>
                                                                <span>Sửa thông tin EU (đồng bộ về đơn hàng)</span>
                                                            </button>
                                                        @endif
                                                    </div>
                                                    <div class="mb-3 flex flex-wrap items-center gap-2">
                                                        @php
                                                            $soDealTypes = collect($so['products'])->pluck('deal_item_type')->filter()->unique();
                                                        @endphp
                                                        @foreach($soDealTypes as $dt)
                                                            {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($dt) !!}
                                                        @endforeach
                                                        @if(!empty($so['is_license_vnet']) && !$soDealTypes->contains('license_vnet'))
                                                            <span class="rounded bg-indigo-100 px-2 py-1 text-xs font-semibold text-indigo-800">License VNET</span>
                                                        @endif
                                                        @if(($so['trade_up_matrix'] ?? 'none') !== 'none')
                                                            <span class="rounded {{ $so['trade_up_matrix'] === 'incorrect' ? 'bg-amber-100 text-amber-800' : 'bg-teal-100 text-teal-800' }} px-2 py-1 text-xs font-semibold">
                                                                Trade up {{ $so['trade_up_matrix'] === 'correct' ? 'đúng matrix' : 'không đúng matrix' }}
                                                            </span>
                                                            @if($so['trade_up_matrix'] === 'incorrect')
                                                                <span class="text-xs {{ !empty($so['ohf_cost_added']) ? 'text-green-700' : 'text-red-700' }}">
                                                                    {{ !empty($so['ohf_cost_added']) ? 'Đã xác nhận OHF' : 'Chưa xác nhận OHF' }}
                                                                </span>
                                                            @endif
                                                        @endif
                                                        @if(!empty($so['is_license_from_other_distributor']))
                                                            <span class="rounded bg-amber-100 border border-amber-300 px-2.5 py-1 text-xs font-bold text-amber-900 inline-flex items-center gap-1.5 shadow-2xs">
                                                                <i class="fas fa-certificate text-amber-600 text-sm"></i>
                                                                <span>License từ NPP khác: <strong class="text-amber-950 underline">{{ $so['other_distributor_name'] ?: 'Đã xác nhận' }}</strong></span>
                                                            </span>
                                                        @endif
                                                    </div>

                                                    @if(!empty($so['rejection_note']))
                                                        <div class="mb-3 p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-900 flex items-start gap-2">
                                                            <i class="fas fa-exclamation-triangle text-amber-600 mt-0.5"></i>
                                                            <div>
                                                                <strong class="font-bold">Lý do hoàn trả / Thiếu thông tin:</strong>
                                                                <div class="mt-0.5 font-medium italic text-amber-950">{{ $so['rejection_note'] }}</div>
                                                            </div>
                                                        </div>
                                                    @endif
                                                    @include('purchasing.partials.pnl-approval-notes', ['notes' => $pnlApprovalNotesBySale[$so['sale_id'] ?? 0] ?? collect()])

                                                    <div class="overflow-x-auto">
                                                        <table class="w-full text-[10px] border-collapse border border-gray-200">
                                                            <thead class="bg-yellow-100">
                                                                <tr class="border-b border-gray-300">
                                                                    <th class="border-r border-gray-300 p-2 text-center w-8"></th>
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
                                                                    <th class="p-2 text-center w-8"></th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                @foreach($so['products'] as $product)
                                                                    @php
                                                                        $pSearchStr = Str::slug(($product['part_number'] ?? '') . ' ' . ($product['serial_number'] ?? '') . ' ' . ($product['si_name'] ?? '') . ' ' . ($product['eu_name_mst'] ?? '') . ' ' . ($product['note'] ?? ''), ' ')
                                                                            . ' ' . mb_strtolower(($product['part_number'] ?? '') . ' ' . ($product['serial_number'] ?? '') . ' ' . ($product['si_name'] ?? '') . ' ' . ($product['eu_name_mst'] ?? '') . ' ' . ($product['note'] ?? ''));
                                                                    @endphp
                                                                    <tr class="border-b border-gray-200 hover:bg-gray-50 product-item-row"
                                                                        data-product-id="{{ $product['id'] }}"
                                                                        data-search="{{ $pSearchStr }}">
                                                                        <td class="border-r border-gray-200 p-2 text-center" @click.stop>
                                                                            @if(($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null))
                                                                            <span class="inline-flex text-red-500" title="{{ ($saleCancelBlocked[$so['sale_id'] ?? 0] ?? null) === 'pending' ? 'Đơn bán đang chờ BOD duyệt hủy, tạm thời không tạo PO' : 'Đơn bán đã hủy' }}"><i class="fas fa-lock"></i></span>
                                                                            @else
                                                                            <input type="checkbox"
                                                                                class="rounded text-amber-600 focus:ring-amber-500 item-checkbox"
                                                                                data-vendor-id="{{ $vId }}" data-so-id="{{ $soId }}"
                                                                                data-product-id="{{ $product['id'] }}">
                                                                            @endif
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2">
                                                                            {{ $product['vendor_name'] ?: ($vendor['name'] ?? '-') }}
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 font-medium text-amber-800">
                                                                            {{ $product['part_number'] }}
                                                                            @if(!empty($product['is_cancelled']))
                                                                                <span class="ml-1 px-1.5 py-0.5 text-[8px] bg-red-100 text-red-600 rounded font-bold">ĐÃ HỦY</span>
                                                                            @endif
                                                                            @if(!empty($product['unit']))
                                                                                <span class="text-gray-400 font-normal text-[9px]">({{ $product['unit'] }})</span>
                                                                            @endif
                                                                            @if($canEditEu && !empty($product['can_edit_name']))
                                                                                <button type="button" @click.stop onclick="event.stopPropagation(); openEditItemNameModal({{ $product['id'] }}, @js($product['part_number']))"
                                                                                    class="ml-1 text-blue-500 hover:text-blue-700" title="Sửa nội dung sản phẩm (đồng bộ về đơn hàng)">
                                                                                    <i class="fas fa-pen text-[10px]"></i>
                                                                                </button>
                                                                            @endif
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-center">
                                                                            {!! \App\Models\SaleItem::getDealItemTypeBadgeHtml($product['deal_item_type'] ?? null) !!}
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-center font-bold">
                                                                            {{ $product['remaining'] + 0 }}
                                                                            @if($product['ordered'] > 0)
                                                                                <div class="text-[8px] text-gray-400 font-normal">(tổng: {{ $product['requested'] + 0 }})</div>
                                                                            @endif
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-center text-blue-600">
                                                                            {{ number_format($product['profit_percent'] ?? 0, 1) }}%
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-gray-500">
                                                                            {{ $product['serial_number'] ?: '-' }}
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-gray-500 whitespace-pre-line">
                                                                            {{ $product['exp_date'] ?: '-' }}
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-gray-700">
                                                                            {{ $product['si_name'] ?: '-' }}
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-gray-600">
                                                                            {{ $product['eu_name_mst'] ?: '-' }}
                                                                                @if(!empty($product['eu_check']) && $product['eu_check']['level'] !== 'ok')
                                                                                    <div class="mt-0.5 text-[9px] font-semibold text-amber-700"><i class="fas fa-exclamation-triangle"></i> {{ $product['eu_check']['message'] }}</div>
                                                                                @endif
                                                                        </td>
                                                                        <td class="border-r border-gray-200 p-2 text-gray-500">
                                                                            {{ $product['note'] ?: '-' }}
                                                                            <input type="number" name="items_data[{{ $product['id'] }}]"
                                                                                value="{{ $product['remaining'] }}"
                                                                                class="order-qty-input hidden" disabled
                                                                                data-pr-item-id="{{ $product['id'] }}">
                                                                        </td>
                                                                        <td class="p-2 text-center" @click.stop>
                                                                            <button type="button"
                                                                                onclick="cancelPrItem({{ $product['id'] }}, '{{ addslashes($product['part_number']) }}')"
                                                                                class="text-red-400 hover:text-red-600 transition-colors"
                                                                                title="Hủy sản phẩm">
                                                                                <i class="fas fa-times-circle text-sm"></i>
                                                                            </button>
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>

                                                    @php
                                                        $sale = $so['sale'] ?? null;
                                                        $payStatus = $so['pay_status'] ?? ($sale ? $sale->getPaymentConditionStatus() : null);
                                                    @endphp
                                                    @if($sale && $payStatus)
                                                        <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4 bg-gray-50/50 p-3 rounded-lg border border-amber-200/80 text-xs">
                                                            <div>
                                                                <h5 class="font-bold text-gray-700 mb-2 flex items-center gap-1">
                                                                    <i class="fas fa-file-invoice-dollar text-amber-600"></i> Điều khoản & Trạng thái thanh toán (SO: {{ $sale->code ?? $so['code'] }})
                                                                </h5>
                                                                <div class="space-y-1 text-gray-600">
                                                                    <div>Tổng tiền đơn hàng: <span class="font-semibold text-gray-800">{{ number_format($sale->total ?? 0, 0) }}đ</span></div>
                                                                    <div>Đã thanh toán: <span class="font-semibold text-green-600">{{ number_format($sale->paid_amount ?? 0, 0) }}đ</span></div>
                                                                    <div>Hình thức: <span class="font-semibold text-gray-700">
                                                                        {{ ($sale->payment_term_type ?? '') === 'prepaid_100' ? 'Thanh toán trước 100%' : (($sale->payment_term_type ?? '') === 'postpaid' ? 'Thanh toán sau giao hàng' : (($sale->payment_term_type ?? '') === 'milestones' ? 'Thanh toán từng đợt' : (($sale->payment_term_type ?? '') === 'bod_exception' ? 'Ngoại lệ duyệt BOD' : ($sale->payment_term_type ?? '-')))) }}
                                                                    </span></div>
                                                                    <div class="flex items-center gap-1.5 mt-1.5">
                                                                        <span>Điều kiện đặt hàng:</span>
                                                                        @if(!empty($payStatus['eligible_for_order']))
                                                                            <span class="px-2 py-0.5 rounded-full bg-green-100 text-green-800 font-bold uppercase text-[9px]"><i class="fas fa-check mr-1"></i>ĐỦ ĐIỀU KIỆN</span>
                                                                        @else
                                                                            <span class="px-2 py-0.5 rounded-full bg-red-100 text-red-800 font-bold uppercase text-[9px]"><i class="fas fa-ban mr-1"></i>CHƯA ĐỦ ĐIỀU KIỆN</span>
                                                                        @endif
                                                                        @if(!empty($payStatus['has_exception']))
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
                                                                                            <a href="{{ asset('storage/' . $ms['proof_file_path']) }}" target="_blank"
                                                                                                class="text-[10px] text-blue-600 hover:underline flex items-center gap-1 justify-end" title="Tải UNC">
                                                                                                <i class="fas fa-file-invoice"></i> UNC
                                                                                            </a>
                                                                                        </div>
                                                                                    @endif
                                                                                    @if(isset($ms['bod_approval_file_path']) && $ms['bod_approval_file_path'])
                                                                                        <div class="mt-1">
                                                                                            <a href="{{ asset('storage/' . $ms['bod_approval_file_path']) }}" target="_blank"
                                                                                                class="text-[10px] text-amber-600 hover:underline flex items-center gap-1 justify-end" title="Tải phê duyệt BOD">
                                                                                                <i class="fas fa-shield-alt"></i> BOD
                                                                                            </a>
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

                                                    {{-- PR Notes and Attachments --}}
                                                    <div class="mt-3 pt-3 border-t border-gray-100 grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                                                        <div>
                                                            <h5 class="font-bold text-gray-600 uppercase text-[10px] mb-1">Ghi chú yêu cầu (PR)</h5>
                                                            @if(!empty($so['note']))
                                                                <p class="text-xs text-gray-700 whitespace-pre-line">{{ $so['note'] }}</p>
                                                            @else
                                                                <p class="text-gray-400 italic">Không có ghi chú</p>
                                                            @endif
                                                        </div>
                                                        <div>
                                                            <h5 class="font-bold text-gray-600 uppercase text-[10px] mb-1">Tài liệu PR đính kèm</h5>
                                                            @if(isset($so['attachments']) && $so['attachments']->count() > 0)
                                                                <div class="space-y-1.5">
                                                                    @foreach($so['attachments'] as $att)
                                                                        <div class="flex items-center justify-between bg-white px-2.5 py-1.5 rounded border border-gray-200 text-xs">
                                                                            <div class="flex items-center gap-2 overflow-hidden">
                                                                                <i class="{{ $att->file_icon }} text-sm text-amber-600"></i>
                                                                                <span class="truncate font-medium text-gray-700" title="{{ $att->file_name }}">{{ $att->file_name }}</span>
                                                                            </div>
                                                                            @if(!empty($so['sale_id']))
                                                                                <a href="{{ route('sales.order-request.attachment.download', [$so['sale_id'], $att->id]) }}" 
                                                                                   class="text-amber-600 hover:text-amber-700 font-bold shrink-0 ml-2" @click.stop>
                                                                                    Tải về
                                                                                </a>
                                                                            @endif
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @else
                                                                <p class="text-gray-400 italic">Không có tệp đính kèm</p>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Tab 2: Danh sách nháp -->
    <div id="tab-drafts" class="tab-content {{ $activeTab === 'drafts' ? '' : 'hidden' }}">
        @if($draftPos->isEmpty())
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-12 text-center text-gray-400">
                <i class="fas fa-file-invoice text-5xl mb-4 text-gray-200"></i>
                <p class="text-lg font-medium text-gray-600">Hiện tại không có đơn hàng nháp nào.</p>
            </div>
        @else
            <!-- Thông báo tìm kiếm trống cho Tab 4 -->
            <div class="needs-ordering-no-search-results hidden bg-white rounded-xl shadow-xs border border-gray-200 p-12 text-center text-gray-500 mb-6">
                <div class="w-14 h-14 bg-teal-50 text-teal-600 rounded-full flex items-center justify-center mx-auto mb-3 text-xl">
                    <i class="fas fa-search"></i>
                </div>
                <h3 class="text-base font-bold text-gray-800 mb-1">Không tìm thấy đơn nháp phù hợp</h3>
                <p class="text-xs text-gray-500 mb-4 max-w-md mx-auto">Không có đơn nháp nào khớp với từ khóa tìm kiếm hoặc bộ lọc Hãng trong tab này.</p>
                <button type="button" onclick="resetNeedsOrderingFilters()" class="inline-flex items-center gap-1.5 px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold rounded-lg transition-colors">
                    <i class="fas fa-times"></i> Xóa bộ lọc tìm kiếm
                </button>
            </div>

            <div class="grid grid-cols-1 gap-8">
                @foreach($draftPos as $po)
                    @php
                        $draftItemsSearch = '';
                        $draftEuList = collect();
                        foreach($po->items as $it) {
                            $sori = $it->saleOrderRequestItem;
                            $itEu = $sori?->eu_name_mst ?: ($sori?->saleOrderRequest?->sale?->eu_name ?: null);
                            if ($itEu) {
                                $draftEuList->push($itEu);
                            }
                            // Tìm được PO nháp theo S/N, Part Number, EU (dòng đã gom vào nháp không còn ở tab Cần đặt)
                            $draftItemsSearch .= ' ' . ($it->product_name ?? '') . ' ' . ($sori?->saleOrderRequest?->sale?->code ?? '') . ' ' . ($sori?->si_name ?? '')
                                . ' ' . ($it->serial_number ?? '') . ' ' . ($sori?->serial_number ?? '') . ' ' . ($sori?->part_number ?? '')
                                . ' ' . ($sori?->eu_name_mst ?? '') . ' ' . ($sori?->saleOrderRequest?->sale?->eu_name ?? '') . ' ' . ($sori?->saleOrderRequest?->code ?? '');
                        }
                        $draftEuList = $draftEuList->unique()->values();
                        $isJustMerged = str_contains((string) $po->note, '[Vừa gộp');
                        $draftSearchStr = Str::slug($po->code . ' ' . ($po->supplier->name ?? '') . ' ' . ($po->creator->name ?? '') . ' ' . ($po->note ?? '') . $draftItemsSearch, ' ')
                            . ' ' . mb_strtolower($po->code . ' ' . ($po->supplier->name ?? '') . ' ' . ($po->creator->name ?? '') . ' ' . ($po->note ?? '') . $draftItemsSearch);
                    @endphp
                    <div class="bg-white rounded-xl shadow-sm border {{ $isJustMerged ? 'border-indigo-400 ring-1 ring-indigo-200' : 'border-gray-200' }} overflow-hidden draft-po-card transition-all duration-200"
                        data-draft-id="{{ $po->id }}"
                        data-supplier-id="{{ $po->supplier_id }}"
                        data-supplier-name="{{ $po->supplier->name ?? '' }}"
                        data-search="{{ $draftSearchStr }}"
                        x-data="{ expanded: false }">
                            <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 flex justify-between items-center flex-wrap gap-4 cursor-pointer select-none hover:bg-gray-100/70 transition-colors"
                                @click="expanded = !expanded">
                                <div class="flex items-center gap-3">
                                    <!-- Checkbox để chọn gộp -->
                                    <div @click.stop class="flex items-center">
                                        <input type="checkbox" class="draft-checkbox rounded text-amber-500 focus:ring-amber-400 w-5 h-5 cursor-pointer"
                                            data-draft-id="{{ $po->id }}" data-supplier-id="{{ $po->supplier_id }}"
                                            onclick="event.stopPropagation(); updateDraftSelections();">
                                    </div>
                                    <i class="fas fa-chevron-right text-gray-400 text-xs transition-transform duration-200"
                                        :class="expanded ? 'rotate-90 text-amber-500' : ''"></i>
                                    <div class="w-10 h-10 bg-amber-100 text-amber-700 rounded-full flex items-center justify-center font-bold shrink-0">
                                        {{ substr($po->supplier->name ?? 'U', 0, 1) }}
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <h2 class="text-lg font-bold text-gray-800">{{ $po->supplier->name }}</h2>
                                            <span class="bg-amber-100 text-amber-800 text-[10px] font-bold px-2 py-0.5 rounded-full uppercase">Đơn nháp</span>
                                            @if($isJustMerged)
                                                <span class="bg-indigo-100 text-indigo-800 border border-indigo-200 text-[10px] font-bold px-2 py-0.5 rounded-full uppercase">Vừa gộp</span>
                                            @endif
                                            
                                            <!-- Summary badge when collapsed -->
                                            <span x-show="!expanded" x-cloak class="bg-teal-50 text-teal-800 border border-teal-200 text-[11px] font-semibold px-2 py-0.5 rounded-lg flex items-center gap-1 transition-all">
                                                <i class="fas fa-box text-[9px]"></i> {{ $po->items->count() }} sản phẩm | ${{ number_format($po->total_foreign ?: $po->subtotal, 2) }}
                                            </span>
                                        </div>
                                        <p class="text-xs text-gray-500">
                                            Mã tạm: <span class="font-semibold">{{ $po->code }}</span> | Người tạo: {{ $po->creator->name ?? 'N/A' }} | Ngày: {{ $po->created_at->format('d/m/Y H:i') }}
                                            @if($draftEuList->isNotEmpty())
                                                | <span class="font-medium text-gray-700">EU: {{ $draftEuList->implode(', ') }}</span>
                                            @endif
                                        </p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2" @click.stop>
                                    @canany(['create_purchase_orders', 'create_needs_ordering'])
                                    <button type="button" 
                                        onclick="openConfirmDraftModal(@js((string) $po->id), @js($po->code), @js($po->cpq_number ?? ''), @js($po->note ?? ''), @js($po->payment_terms ?? (stripos($po->supplier->name ?? '', 'fortinet') !== false || stripos($po->supplier->name ?? '', 'ftn') !== false ? 'net45' : 'net30')), @js($po->quote_id ?? ''), @js($po->tradeup_id ?? ''))"
                                        class="bg-teal-600 text-white px-4 py-2 rounded-lg hover:bg-teal-700 transition-colors text-sm font-bold shadow-sm flex items-center gap-1.5">
                                        <i class="fas fa-check-circle text-xs"></i> <span class="draft-confirm-label" data-draft-id="{{ $po->id }}">Xác nhận tạo PO</span>
                                    </button>
                                    @endcanany
                                    <form action="{{ route('purchase-orders.draft.destroy', $po->id) }}" method="POST" class="inline"
                                        onsubmit="return confirm('Bạn có chắc muốn xóa toàn bộ đơn hàng nháp này? Tất cả mặt hàng sẽ quay lại danh sách cần đặt.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" 
                                            class="bg-red-50 text-red-600 border border-red-200 px-3 py-2 rounded-lg hover:bg-red-100 transition-colors text-sm font-bold shadow-sm">
                                            <i class="fas fa-trash-alt"></i> Xóa nháp
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <!-- Collapsible Content -->
                            <div x-show="expanded" x-cloak>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left text-sm">
                                        <thead class="bg-gray-50">
                                            <tr class="text-[11px] font-bold text-gray-400 uppercase tracking-wider border-b border-gray-100">
                                                <th class="pl-6 pr-2 py-3 w-10 text-center">
                                                    <input type="checkbox" class="rounded text-teal-600 focus:ring-teal-500 draft-item-check-all" data-draft-id="{{ $po->id }}"
                                                        title="Chọn tất cả dòng" onchange="toggleDraftItems(this, '{{ $po->id }}')">
                                                </th>
                                                <th class="px-6 py-3">Sản phẩm / Part Number</th>
                                                <th class="px-6 py-3">Mã SO</th>
                                                <th class="px-6 py-3">Khách hàng / Partner</th>
                                                <th class="px-6 py-3">End User (EU)</th>
                                                <th class="px-6 py-3">S/N (Nếu có)</th>
                                                <th class="px-6 py-3 text-center">Số lượng</th>
                                                <th class="px-6 py-3 text-right">Đơn giá (USD)</th>
                                                <th class="px-6 py-3 text-right">Thành tiền (USD)</th>
                                                <th class="px-6 py-3 w-16 text-center"></th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-50">
                                            @php
                                                $draftSoKey = fn ($it) => (string) ($it->saleOrderRequestItem?->saleOrderRequest?->id ?? 'none');
                                                $draftSoCounts = $po->items->countBy($draftSoKey);
                                                $draftShownSo = [];
                                                // Dòng gom / gộp vào sau cùng nằm trên đầu; cùng một đợt thì xếp theo mã SO
                                                $draftAddedAt = fn ($it) => $it->draft_added_at ?? $it->created_at;
                                                $draftBatchKey = fn ($it) => ($it->merged_from_code ?? '') . '|' . optional($draftAddedAt($it))->format('YmdHi');
                                                $draftSortedItems = $po->items->sortBy(fn ($it) => [
                                                    -(optional($draftAddedAt($it))->timestamp ?? 0),
                                                    ($it->saleOrderRequestItem?->saleOrderRequest?->sale?->code ?? $it->saleOrderRequestItem?->saleOrderRequest?->code ?? 'zzz'),
                                                    $it->id,
                                                ])->values();
                                                $draftHasBatches = $draftSortedItems->map($draftBatchKey)->unique()->count() > 1;
                                                $draftPrevBatch = null;
                                            @endphp
                                            @foreach($draftSortedItems as $item)
                                                @php
                                                    $batchKey = $draftBatchKey($item);
                                                    $newBatch = $draftHasBatches && $batchKey !== $draftPrevBatch;
                                                    $draftPrevBatch = $batchKey;
                                                @endphp
                                                @if($newBatch)
                                                    <tr class="bg-amber-50/60">
                                                        <td colspan="10" class="px-6 py-1.5 text-[11px] font-semibold {{ $item->merged_from_code ? 'text-indigo-700' : 'text-amber-800' }}">
                                                            @if($item->merged_from_code)
                                                                <i class="fas fa-object-group mr-1"></i>Gộp từ {{ $item->merged_from_code }} lúc {{ optional($draftAddedAt($item))->format('d/m/Y H:i') }}
                                                            @else
                                                                <i class="fas fa-layer-group mr-1"></i>Gom lúc {{ optional($draftAddedAt($item))->format('d/m/Y H:i') }}
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endif
                                                @php
                                                    $prItem = $item->saleOrderRequestItem;
                                                    $pr = $prItem?->saleOrderRequest;
                                                    $soKey = $draftSoKey($item);
                                                    $firstOfSo = !isset($draftShownSo[$soKey]);
                                                    $draftShownSo[$soKey] = true;
                                                    $displayCode = ($pr?->sale && $pr->sale->code) ? $pr->sale->code : ($pr?->code ?? 'N/A');
                                                    $partnerName = $prItem?->si_name ?: ($pr?->sale?->si_name_en ?: $pr?->sale?->customer?->name_en ?: ($pr?->sale?->customer_name ?: '-'));
                                                    $euName = $prItem?->eu_name_mst ?: ($pr?->sale?->eu_name ?: ($pr?->sale?->project?->eu_name_vi ?: '-'));
                                                @endphp
                                                <tr class="hover:bg-gray-50 transition-colors">
                                                    <td class="pl-6 pr-2 py-4 text-center">
                                                        <input type="checkbox" class="rounded text-teal-600 focus:ring-teal-500 draft-item-checkbox"
                                                            data-draft-id="{{ $po->id }}" data-so-key="{{ $soKey }}" value="{{ $item->id }}"
                                                            onchange="syncDraftItemChecks('{{ $po->id }}')">
                                                    </td>
                                                    <td class="px-6 py-4">
                                                        <div class="font-medium text-gray-800">{{ $item->product_name }}</div>
                                                        <div class="text-[10px] text-gray-400">Đơn vị: {{ $item->unit }}</div>
                                                    </td>
                                                    <td class="px-6 py-4">
                                                        <div class="flex items-center gap-2">
                                                            @if($firstOfSo && ($draftSoCounts[$soKey] ?? 0) > 1)
                                                                <input type="checkbox" class="rounded text-amber-500 focus:ring-amber-400 draft-so-checkbox"
                                                                    data-draft-id="{{ $po->id }}" data-so-key="{{ $soKey }}"
                                                                    title="Chọn cả SO ({{ $draftSoCounts[$soKey] }} dòng)" onchange="toggleDraftSo(this)">
                                                            @endif
                                                            <div>
                                                                @if($pr?->sale_id)
                                                                    <a href="{{ route('sales.show', $pr->sale_id) }}" target="_blank" class="font-bold text-teal-600 hover:underline">
                                                                        {{ $displayCode }}
                                                                    </a>
                                                                @else
                                                                    <span class="text-gray-800">{{ $displayCode }}</span>
                                                                @endif
                                                                @if($firstOfSo && ($draftSoCounts[$soKey] ?? 0) > 1)
                                                                    <div class="text-[10px] text-gray-400">{{ $draftSoCounts[$soKey] }} dòng</div>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 text-gray-600 text-xs">
                                                        {{ $partnerName }}
                                                    </td>
                                                    <td class="px-6 py-4 text-gray-700 text-xs font-medium">
                                                        {{ $euName }}
                                                    </td>
                                                    <td class="px-6 py-4 text-xs font-mono text-gray-700">
                                                        @if($prItem?->serial_number)
                                                            <div class="max-w-[200px] max-h-16 overflow-y-auto leading-snug" title="{{ $prItem->serial_number }}">{{ $prItem->serial_number }}</div>
                                                        @else
                                                            <span class="text-gray-300">-</span>
                                                        @endif
                                                    </td>
                                                    <td class="px-6 py-4 text-center font-semibold">
                                                        {{ number_format($item->quantity, 0) }}
                                                    </td>
                                                    <td class="px-6 py-4 text-right text-gray-500 font-mono">
                                                        ${{ number_format($item->unit_price, 2) }}
                                                    </td>
                                                    <td class="px-6 py-4 text-right text-teal-700 font-bold font-mono">
                                                        ${{ number_format($item->total, 2) }}
                                                    </td>
                                                    <td class="px-6 py-4 text-center">
                                                        <form action="{{ route('purchase-orders.draft-items.destroy', $item->id) }}" method="POST" class="inline"
                                                            onsubmit="return confirm('Xóa mặt hàng này khỏi đơn nháp? Nó sẽ quay lại danh sách cần đặt.')">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="text-red-400 hover:text-red-600 transition-colors" title="Xóa mặt hàng">
                                                                <i class="fas fa-times-circle text-lg"></i>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            @endforeach
                                            <!-- Total Row -->
                                            <tr class="bg-teal-50/20 font-bold border-t border-gray-100">
                                                <td colspan="6" class="px-6 py-4 text-right text-gray-500 text-xs">TỔNG ĐƠN HÀNG:</td>
                                                <td class="px-6 py-4 text-center text-gray-800">{{ number_format($po->items->sum('quantity'), 0) }}</td>
                                                <td></td>
                                                <td class="px-6 py-4 text-right text-teal-700 font-mono text-base">${{ number_format($po->total_foreign ?: $po->subtotal, 2) }}</td>
                                                <td></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                
                                @if($po->note)
                                    <div class="bg-amber-50/50 p-4 border-t border-gray-100 text-xs flex gap-2">
                                        <span class="font-bold text-amber-700 shrink-0"><i class="fas fa-info-circle"></i> Ghi chú gom nháp:</span>
                                        <span class="text-gray-700 whitespace-pre-line">{{ $po->note }}</span>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Floating Action Bar for Drafts (merge) -->
                <div id="draftActionBar"
                    class="hidden fixed bottom-6 left-1/2 transform -translate-x-1/2 w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-amber-200 p-5 z-40 transition-all duration-300">
                    <div class="flex items-center justify-between">
                        <div class="text-left">
                            <p class="text-sm text-gray-700 font-medium">
                                Đang chọn <span id="draftSelectedCount" class="font-bold text-amber-600">0</span> đơn nháp
                                <span id="draftSelectedVendor" class="text-xs text-gray-400 ml-2"></span>
                            </p>
                            <p id="draftMergeWarning" class="text-xs text-red-500 mt-1 hidden">
                                <i class="fas fa-exclamation-triangle mr-1"></i> Chỉ có thể gộp các đơn nháp cùng một Hãng!
                            </p>
                        </div>
                        <div class="flex items-center gap-3">
                            <button type="button" onclick="resetDraftSelections()"
                                class="px-4 py-2 border border-gray-300 text-gray-700 text-sm font-bold rounded-lg hover:bg-gray-50 transition-colors">
                                Bỏ chọn
                            </button>
                            <button type="button" id="mergeDraftBtn" onclick="submitMergeDrafts()" disabled
                                class="bg-amber-500 text-white px-6 py-2.5 rounded-lg font-bold shadow-lg transition-all transform hover:scale-[1.02] active:scale-95 whitespace-nowrap flex items-center gap-1.5 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:scale-100">
                                <i class="fas fa-object-group text-xs"></i> GỘP ĐƠN NHÁP
                            </button>
                        </div>
                    </div>
                </div>
        @endif
    </div>

    <!-- Confirm Draft PO Modal -->
    <div id="confirmDraftModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-bold">Xác nhận tạo PO <span id="confirmDraftPoCode" class="text-teal-600"></span></h3>
                <button type="button" onclick="closeConfirmDraftModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <form id="confirmDraftForm" method="POST">
                @csrf
                <div id="draftSelectedItemInputs"></div>
                <div id="draftPartialNotice" class="hidden mb-4 rounded-lg border border-teal-200 bg-teal-50 px-3 py-2 text-xs text-teal-800"></div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">CPQ đơn hàng <span class="text-red-500">*</span></label>
                    <input type="text" name="cpq_number" id="draftCpqInput" required
                        class="w-full border-gray-300 rounded-lg text-sm px-4 py-2.5 focus:ring-teal-500 focus:border-teal-500"
                        placeholder="CPQ/non">
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Quote ID <span class="text-xs text-gray-400">(Renewal/Coterm/Newbuy)</span></label>
                        <input type="text" name="quote_id" id="draftQuoteIdInput"
                            class="w-full border-gray-300 rounded-lg text-sm px-3 py-2 focus:ring-teal-500 focus:border-teal-500"
                            placeholder="VD: Q-12345 hoặc Newbuy">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Tradeup ID <span class="text-xs text-gray-400">(Trade up)</span></label>
                        <input type="text" name="tradeup_id" id="draftTradeupIdInput"
                            class="w-full border-gray-300 rounded-lg text-sm px-3 py-2 focus:ring-teal-500 focus:border-teal-500"
                            placeholder="Nhập Tradeup ID nếu có...">
                    </div>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Điều khoản thanh toán <span class="text-red-500">*</span></label>
                    <select name="payment_terms" id="draftPaymentTermsSelect"
                        class="w-full border-gray-300 rounded-lg text-sm px-4 py-2.5 focus:ring-teal-500 focus:border-teal-500 bg-white">
                        <option value="net45">Công nợ 45 ngày (Net 45 - Fortinet mặc định)</option>
                        <option value="net30">Công nợ 30 ngày (Net 30 - Mặc định)</option>
                        <option value="net15">Công nợ 15 ngày (Net 15)</option>
                        <option value="net60">Công nợ 60 ngày (Net 60)</option>
                        <option value="immediate">Thanh toán ngay</option>
                        <option value="cod">Thanh toán khi nhận hàng (COD)</option>
                    </select>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Ghi chú cho Đơn hàng (PO)</label>
                    <textarea name="note" id="draftNoteTextarea" rows="3"
                        class="w-full border-gray-300 rounded-lg text-sm px-4 py-2.5 focus:ring-teal-500 focus:border-teal-500"
                        placeholder="Nhập ghi chú chung cho PO này..."></textarea>
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closeConfirmDraftModal()"
                        class="px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-800 border border-gray-300 rounded-lg">Hủy</button>
                    <button type="submit"
                        class="px-4 py-2 bg-teal-600 text-white rounded-lg hover:bg-teal-700 text-sm font-bold shadow-md">Xác nhận tạo PO</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Fast Vendor SO Creation Modal (No PNL - Generalized for all brands) -->
    <div id="fastVendorSoModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[90vh] flex flex-col overflow-hidden">
            <div class="px-6 py-4 bg-gradient-to-r from-blue-700 to-indigo-800 text-white flex justify-between items-center flex-shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-white/20 flex items-center justify-center text-lg">
                        <i class="fas fa-bolt text-yellow-300"></i>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold">Tạo Đơn Hàng (Không PNL) - Đặt Hàng Hãng</h3>
                        <p class="text-xs text-blue-100">Bỏ qua quy trình duyệt P&L - Áp dụng cho mọi Hãng (Zyxel, Sangfor, Ruijie...) - Tự động đưa sản phẩm vào Gom đơn</p>
                    </div>
                </div>
                <button type="button" onclick="closeFastVendorSoModal()" class="text-white/80 hover:text-white text-xl">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <form action="{{ route('sales.storeFastVendorSo') }}" method="POST" id="fastVendorSoForm" class="flex-1 overflow-y-auto p-6 space-y-6">
                @csrf
                <!-- Block 1: Thông tin người yêu cầu & Hãng -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-blue-50/60 p-4 rounded-xl border border-blue-100">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-2">Loại yêu cầu <span class="text-red-500">*</span></label>
                        <div class="flex items-center gap-6 mt-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="requester_type" value="sales" checked onchange="toggleFastSoRequesterType()"
                                    class="text-blue-600 focus:ring-blue-500">
                                <span class="text-sm font-semibold text-gray-800">Gán cho Sales</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="requester_type" value="vendor" onchange="toggleFastSoRequesterType()"
                                    class="text-blue-600 focus:ring-blue-500">
                                <span class="text-sm font-semibold text-gray-800">Yêu cầu từ Vendor (Hãng)</span>
                            </label>
                        </div>
                    </div>

                    @php
                        $defaultSalesUser = $salesUsers->firstWhere('id', auth()->id());
                        $defaultSalesLabel = $defaultSalesUser ? $defaultSalesUser->name . ' (' . $defaultSalesUser->email . ')' : '';
                    @endphp
                    <div id="fastSoSalesUserWrap" class="relative">
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1.5 flex items-center justify-between">
                            <span>Nhân viên Sales phụ trách</span>
                            <span class="text-[11px] text-gray-400 font-normal">Gõ để tìm kiếm</span>
                        </label>
                        <div class="relative flex items-center">
                            <input type="text" id="fastSoSalesSearchInput"
                                placeholder="-- Gõ tên hoặc email Sales --"
                                value="{{ $defaultSalesLabel }}"
                                data-selected-label="{{ $defaultSalesLabel }}"
                                autocomplete="off"
                                class="w-full border-gray-300 rounded-lg text-sm pl-9 pr-3 py-2 bg-white focus:ring-blue-500 focus:border-blue-500 cursor-pointer"
                                onclick="toggleFastSoSalesDropdown(true)"
                                oninput="filterFastSoSalesDropdown(this.value)"
                                onfocus="this.select(); toggleFastSoSalesDropdown(true);"
                                onkeydown="handleFastSoSalesKeydown(event)">
                            <div class="absolute left-3 text-gray-400 pointer-events-none text-xs">
                                <i class="fas fa-user-tie"></i>
                            </div>
                        </div>
                        <input type="hidden" name="sales_user_id" id="fastSoSalesUserId" value="{{ $defaultSalesUser->id ?? '' }}">

                        <div id="fastSoSalesDropdown"
                            class="hidden absolute left-0 right-0 top-full mt-1 bg-white border border-gray-200 rounded-xl shadow-2xl z-50 overflow-hidden">
                            <div id="fastSoSalesOptionsList" class="max-h-64 overflow-y-auto divide-y divide-gray-100">
                                @foreach($salesUsers as $su)
                                    <div class="fast-so-sales-opt px-3 py-2 hover:bg-blue-50 cursor-pointer transition-colors text-xs flex flex-col gap-0.5 {{ auth()->id() == $su->id ? 'bg-blue-50' : '' }}"
                                        data-id="{{ $su->id }}"
                                        data-label="{{ $su->name }} ({{ $su->email }})"
                                        data-search="{{ mb_strtolower($su->name . ' ' . $su->email) }}"
                                        onclick="selectFastSoSales(this)">
                                        <span class="font-semibold text-gray-800">{{ $su->name }}</span>
                                        <span class="text-[11px] text-gray-500">{{ $su->email }}</span>
                                    </div>
                                @endforeach
                            </div>
                            <div id="fastSoSalesNoResult" class="hidden p-2.5 text-xs text-gray-500 italic">Không tìm thấy nhân viên phù hợp</div>
                        </div>
                    </div>

                    <div id="fastSoVendorWrap" class="hidden">
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1.5">Thông tin Vendor / Người yêu cầu <span class="text-red-500">*</span></label>
                        <input type="text" name="vendor_requester_name" placeholder="VD: Channel Manager / Vendor Rep"
                            class="w-full border-gray-300 rounded-lg text-sm px-3 py-2 bg-white focus:ring-blue-500 focus:border-blue-500">
                    </div>
                </div>

                <!-- Block 2: Nhà cung cấp & Khách hàng & Ngày -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1.5">Hãng / Nhà cung cấp <span class="text-red-500">*</span></label>
                        <select name="supplier_id" id="fastSoSupplierSelect" required class="w-full border-gray-300 rounded-lg text-sm px-3 py-2 bg-white focus:ring-blue-500 focus:border-blue-500">
                            <option value="">-- Chọn Hãng / NCC --</option>
                            @foreach($allSuppliers ?? $zyxelSuppliers as $sup)
                                <option value="{{ $sup->id }}" {{ Str::contains(strtolower($sup->name), 'zyxel') ? 'selected' : '' }}>
                                    {{ $sup->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <!-- Khách hàng / Mục đích - Searchable Dropdown -->
                    <div class="relative" id="fastSoCustomerSearchWrap">
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1.5 flex items-center justify-between">
                            <span>Khách hàng / Mục đích</span>
                            <span class="text-[11px] text-gray-400 font-normal">Gõ để tìm kiếm</span>
                        </label>
                        <div class="relative flex items-center">
                            <input type="text" id="fastSoCustomerSearchInput"
                                placeholder="-- Mặc định: Kho nội bộ (Runrate / Stock theo Hãng) --"
                                value=""
                                autocomplete="off"
                                class="w-full border-gray-300 rounded-lg text-sm pl-9 pr-8 py-2 bg-white focus:ring-blue-500 focus:border-blue-500 shadow-xs cursor-pointer"
                                onclick="toggleFastSoCustomerDropdown(true)"
                                oninput="filterFastSoCustomerDropdown(this.value)"
                                onfocus="this.select(); toggleFastSoCustomerDropdown(true);">
                            <div class="absolute left-3 text-gray-400 pointer-events-none text-xs">
                                <i class="fas fa-search"></i>
                            </div>
                            <button type="button" id="fastSoCustomerClearBtn" onclick="clearFastSoCustomer(event)"
                                class="hidden absolute right-2.5 text-gray-400 hover:text-red-500 text-xs p-1"
                                title="Bỏ chọn (Về Kho nội bộ)">
                                <i class="fas fa-times-circle"></i>
                            </button>
                        </div>
                        <input type="hidden" name="customer_id" id="fastSoCustomerId" value="">

                        <!-- Dropdown Options Menu -->
                        <div id="fastSoCustomerDropdown"
                            class="hidden absolute left-0 right-0 top-full mt-1 bg-white border border-gray-200 rounded-xl shadow-2xl z-50 overflow-hidden flex flex-col">
                            <!-- Default: Kho nội bộ (Cố định ở đầu với nền đặc, không bị cuộn đè) -->
                            <div class="p-2.5 hover:bg-amber-100 cursor-pointer flex items-center justify-between transition-colors text-xs bg-amber-50 border-b border-amber-200 shrink-0"
                                onclick="selectFastSoCustomer('', '')">
                                <div class="flex items-center gap-2 min-w-0 pr-2">
                                    <i class="fas fa-warehouse text-amber-600 shrink-0"></i>
                                    <span class="font-semibold text-gray-800 truncate">Kho nội bộ (Mặc định: Runrate / Stock)</span>
                                </div>
                                <span class="text-[10px] font-semibold px-2 py-0.5 bg-amber-200/80 text-amber-900 rounded shrink-0">Mặc định</span>
                            </div>

                            <!-- Danh sách khách hàng có cuộn riêng -->
                            <div id="fastSoCustomerOptionsList" class="max-h-60 overflow-y-auto divide-y divide-gray-100 bg-white">
                                @foreach($customers as $c)
                                    @php
                                        $searchHaystack = mb_strtolower($c->name . ' ' . ($c->tax_code ?? ''));
                                    @endphp
                                    <div class="fast-so-customer-opt px-3 py-2 hover:bg-blue-50 cursor-pointer transition-colors text-xs flex flex-col gap-0.5"
                                        data-id="{{ $c->id }}"
                                        data-name="{{ $c->name }}"
                                        data-tax="{{ $c->tax_code ?? '' }}"
                                        data-search="{{ $searchHaystack }}"
                                        onclick="selectFastSoCustomer('{{ $c->id }}', '{{ addslashes($c->name) }}', '{{ $c->tax_code ?? '' }}')">
                                        <div class="font-medium text-gray-900 leading-snug">{{ $c->name }}</div>
                                        @if($c->tax_code)
                                            <div class="text-[11px] text-gray-500 flex items-center gap-1.5">
                                                <span class="text-[10px] px-1.5 py-0.2 bg-gray-100 text-gray-600 rounded font-mono">MST: {{ $c->tax_code }}</span>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            <div id="fastSoCustomerNoResult" class="hidden p-4 text-center text-xs text-gray-500 bg-white">
                                <i class="fas fa-search text-gray-400 mb-1 block text-sm"></i>
                                Không tìm thấy khách hàng phù hợp
                            </div>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1.5">Ngày đơn hàng <span class="text-red-500">*</span></label>
                        <input type="date" name="order_date" value="{{ date('Y-m-d') }}" required
                            class="w-full border-gray-300 rounded-lg text-sm px-3 py-2 bg-white focus:ring-blue-500 focus:border-blue-500">
                    </div>
                </div>

                <!-- Block 4: Danh sách sản phẩm (BOM) -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-xs font-bold text-gray-700 uppercase">
                            Chi tiết sản phẩm cần đặt hàng Hãng <span class="text-red-500">*</span>
                        </label>
                        <button type="button" onclick="addFastSoProductRow()"
                            class="text-xs bg-blue-50 text-blue-700 hover:bg-blue-100 font-bold px-3 py-1.5 rounded-lg border border-blue-200 transition-colors flex items-center gap-1">
                            <i class="fas fa-plus"></i> Thêm dòng sản phẩm
                        </button>
                    </div>

                    <div class="border border-gray-200 rounded-xl min-h-[200px] overflow-visible">
                        <table class="w-full text-left text-sm" id="fastSoItemsTable">
                            <thead class="bg-gray-50 text-gray-600 text-xs uppercase font-bold border-b border-gray-200">
                                <tr>
                                    <th class="px-3 py-2.5">Part Number / Mã SP <span class="text-red-500">*</span></th>
                                    <th class="px-3 py-2.5">Tên sản phẩm</th>
                                    <th class="px-3 py-2.5 w-24 text-center">ĐVT</th>
                                    <th class="px-3 py-2.5 w-24 text-center">Số lượng <span class="text-red-500">*</span></th>
                                    <th class="px-3 py-2.5 w-32 text-right">Đơn giá mua (USD) <span class="text-red-500">*</span></th>
                                    <th class="px-3 py-2.5 w-12 text-center"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100" id="fastSoItemsTbody">
                                <tr class="fast-so-row" data-row-idx="0">
                                    <td class="p-2 relative fast-so-product-cell">
                                        <input type="text" name="items[0][part_number]" required placeholder="VD: Part Number..." autocomplete="off"
                                            class="fast-so-part-number w-full border-gray-300 rounded-lg text-sm px-2.5 py-1.5 focus:ring-blue-500 focus:border-blue-500 font-mono"
                                            oninput="handleFastSoProductSearch(this, 0)"
                                            onfocus="handleFastSoProductFocus(this, 0)">
                                        <input type="hidden" name="items[0][product_id]" class="fast-so-product-id" value="">
                                        <div class="fast-so-product-dropdown hidden absolute left-2 top-full mt-1 bg-white border border-gray-200 rounded-xl shadow-2xl z-50 max-h-56 overflow-y-auto divide-y divide-gray-100 min-w-[340px]"></div>
                                    </td>
                                    <td class="p-2">
                                        <input type="text" name="items[0][product_name]" placeholder="Tên sản phẩm..."
                                            class="fast-so-product-name w-full border-gray-300 rounded-lg text-sm px-2.5 py-1.5 focus:ring-blue-500 focus:border-blue-500">
                                    </td>
                                    <td class="p-2">
                                        <input type="text" name="items[0][unit]" value="Cái"
                                            class="fast-so-unit w-full border-gray-300 rounded-lg text-sm px-2 py-1.5 text-center focus:ring-blue-500 focus:border-blue-500">
                                    </td>
                                    <td class="p-2">
                                        <input type="number" step="1" min="1" name="items[0][quantity]" value="1" required
                                            class="fast-so-quantity w-full border-gray-300 rounded-lg text-sm px-2 py-1.5 text-center focus:ring-blue-500 focus:border-blue-500 font-bold">
                                    </td>
                                    <td class="p-2">
                                        <input type="number" step="0.01" min="0" name="items[0][unit_price]" value="0" required
                                            class="fast-so-price w-full border-gray-300 rounded-lg text-sm px-2 py-1.5 text-right focus:ring-blue-500 focus:border-blue-500 font-mono">
                                    </td>
                                    <td class="p-2 text-center">
                                        <button type="button" onclick="removeFastSoRow(this)" class="text-gray-400 hover:text-red-600">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Block 5: Ghi chú -->
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1.5">Ghi chú cho đơn hàng</label>
                    <textarea name="note" rows="2" placeholder="Ghi chú về lô hàng đặt Hãng stock/runrate này..."
                        class="w-full border-gray-300 rounded-lg text-sm px-3 py-2 bg-white focus:ring-blue-500 focus:border-blue-500"></textarea>
                </div>

                <div class="flex justify-end gap-3 pt-3 border-t border-gray-100 flex-shrink-0">
                    <button type="button" onclick="closeFastVendorSoModal()"
                        class="px-5 py-2.5 text-sm font-medium text-gray-600 hover:text-gray-800 border border-gray-300 rounded-xl">
                        Hủy
                    </button>
                    <button type="submit"
                        class="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-sm font-bold shadow-lg shadow-blue-500/30 flex items-center gap-2">
                        <i class="fas fa-check-circle"></i> Tạo SO & Đưa vào danh sách cần đặt
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Main Purchase Order Creation Form (Hidden, with floating Submit Bar) -->
    <form action="{{ route('purchase-orders.store-from-pr') }}" method="POST" id="mainPoForm">
        @csrf
        <input type="hidden" name="vendor_id" id="selectedVendorId" value="">
        @php
            $usdCurrencyForGom = $currencies->firstWhere('code', 'USD');
            $defaultGomCurrencyId = $usdCurrencyForGom ? $usdCurrencyForGom->id : $baseCurrencyId;
            $defaultGomRate = ($usdCurrencyForGom && $usdCurrencyForGom->exchange_rate > 1) ? $usdCurrencyForGom->exchange_rate : 25000;
        @endphp
        <input type="hidden" name="currency_id" value="{{ $defaultGomCurrencyId }}">
        <input type="hidden" name="exchange_rate" value="{{ $defaultGomRate }}">

        <!-- Global Note & Submit Bar -->
        <div id="submitBar"
            class="hidden fixed bottom-6 left-1/2 transform -translate-x-1/2 w-full max-w-4xl bg-white rounded-2xl shadow-2xl border border-teal-100 p-5 z-40 transition-all duration-300">
            <div class="space-y-4">
                <!-- Dòng 1: CPQ Đơn hàng, Quote ID, Tradeup ID & Điều khoản thanh toán -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1.5">CPQ đơn hàng <span class="text-red-500">*</span></label>
                        <input type="text" name="cpq_number" id="mainCpqInput" value=""
                            class="w-full border-gray-300 rounded-lg text-sm px-3 py-2.5 focus:ring-teal-500 focus:border-teal-500"
                            placeholder="CPQ/non">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1.5">Quote ID</label>
                        <input type="text" name="quote_id" id="mainQuoteIdInput" value=""
                            class="w-full border-gray-300 rounded-lg text-sm px-3 py-2.5 focus:ring-teal-500 focus:border-teal-500"
                            placeholder="Mặc định Newbuy nếu trống">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1.5">Tradeup ID</label>
                        <input type="text" name="tradeup_id" id="mainTradeupIdInput" value=""
                            class="w-full border-gray-300 rounded-lg text-sm px-3 py-2.5 focus:ring-teal-500 focus:border-teal-500"
                            placeholder="Nhập nếu là Trade up">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1.5">Điều khoản thanh toán <span class="text-red-500">*</span></label>
                        <select name="payment_terms" id="poPaymentTermsSelect"
                            class="w-full border-gray-300 rounded-lg text-sm px-3 py-2.5 focus:ring-teal-500 focus:border-teal-500 bg-white">
                            <option value="net45">Công nợ 45 ngày (Net 45 - Fortinet mặc định)</option>
                            <option value="net30" selected>Công nợ 30 ngày (Net 30 - Mặc định)</option>
                            <option value="net15">Công nợ 15 ngày (Net 15)</option>
                            <option value="net60">Công nợ 60 ngày (Net 60)</option>
                            <option value="immediate">Thanh toán ngay</option>
                            <option value="cod">Thanh toán khi nhận hàng (COD)</option>
                        </select>
                    </div>
                </div>

                <!-- Dòng 2: Ghi chú -->
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1.5">Ghi chú cho Đơn hàng (PO)</label>
                    <input type="text" name="note"
                        class="w-full border-gray-300 rounded-lg text-sm px-4 py-2.5 focus:ring-teal-500 focus:border-teal-500"
                        placeholder="Nhập ghi chú chung cho PO này...">
                </div>

                <div class="flex items-center justify-between border-t border-gray-100 pt-3">
                    <div class="text-left">
                        <p class="text-xs text-gray-400 font-medium">Đang chọn <span id="selectedCount"
                                class="font-bold text-teal-600">0</span> mặt hàng</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="button" onclick="resetSelections()"
                            class="px-4 py-2 border border-gray-300 text-gray-700 text-sm font-bold rounded-lg hover:bg-gray-50 transition-colors">
                            Hủy chọn
                        </button>
                        <button type="button" onclick="submitDraft()"
                            class="bg-amber-500 text-white px-6 py-2.5 rounded-lg hover:bg-amber-600 font-bold shadow-lg transition-all transform hover:scale-[1.02] active:scale-95 whitespace-nowrap flex items-center gap-1.5">
                            <i class="fas fa-file-signature text-xs"></i> GOM NHÁP (DRAFT)
                        </button>
                        <button type="button" onclick="submitPo()"
                            class="bg-teal-600 text-white px-6 py-2.5 rounded-lg hover:bg-teal-700 font-bold shadow-lg transition-all transform hover:scale-[1.02] active:scale-95 whitespace-nowrap flex items-center gap-1.5">
                            <i class="fas fa-check-circle text-xs"></i> XÁC NHẬN TẠO PO
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>

    @push('scripts')
        <script>
            let currentVendorId = null;

            // Sử dụng Event Delegation để xử lý tất cả checkbox
            document.addEventListener('change', async function (e) {
                const cb = e.target;
                if (!cb.classList.contains('item-checkbox') &&
                    !cb.classList.contains('so-checkbox') &&
                    !cb.classList.contains('vendor-check-all')) return;

                const vId = cb.dataset.vendorId;

                // Nếu chuyển sang Vendor khác khi đang có lựa chọn
                if (currentVendorId && currentVendorId !== vId) {
                    const hasSelections = document.querySelectorAll('.item-checkbox:checked').length > 0;
                    if (hasSelections) {
                        // Tạm thời đảo ngược lại trạng thái checkbox vừa click
                        const newState = cb.checked;
                        cb.checked = !newState;

                        const result = await Swal.fire({
                            title: 'Chuyển đổi Hãng',
                            text: 'Bạn đang chọn mặt hàng từ Hãng khác. Chuyển sang Hãng này sẽ bỏ chọn các mặt hàng cũ?',
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#0d9488',
                            cancelButtonColor: '#6b7280',
                            confirmButtonText: 'Đồng ý chuyển',
                            cancelButtonText: 'Hủy',
                            reverseButtons: true
                        });

                        if (result.isConfirmed) {
                            resetSelections();
                            currentVendorId = vId;
                            document.getElementById('selectedVendorId').value = vId;
                            cb.checked = newState; // Khôi phục lại trạng thái mong muốn
                            // Tiếp tục xử lý logic bên dưới
                        } else {
                            // Giữ nguyên Hãng cũ, checkbox đã được đảo ngược ở trên rồi
                            updateSubmitBar(); // Cập nhật lại thanh bar nếu cần
                            return;
                        }
                    }
                }

                currentVendorId = vId;
                document.getElementById('selectedVendorId').value = vId;
                applyVendorPaymentTerms(vId);

                // Xử lý logic riêng cho từng loại checkbox
                if (cb.classList.contains('item-checkbox')) {
                    const soId = cb.dataset.soId;
                    toggleItemSelection(cb);
                    updateSoCheckbox(vId, soId);
                    updateVendorCheckbox(vId);
                }
                else if (cb.classList.contains('so-checkbox')) {
                    const soId = cb.dataset.soId;
                    const itemCbs = document.querySelectorAll(`.item-checkbox[data-vendor-id="${vId}"][data-so-id="${soId}"]`);
                    itemCbs.forEach(itemCb => {
                        itemCb.checked = cb.checked;
                        toggleItemSelection(itemCb);
                    });
                    updateVendorCheckbox(vId);
                }
                else if (cb.classList.contains('vendor-check-all')) {
                    // Check all SOs
                    document.querySelectorAll(`.so-checkbox[data-vendor-id="${vId}"]`).forEach(soCb => soCb.checked = cb.checked);
                    // Check all Items
                    document.querySelectorAll(`.item-checkbox[data-vendor-id="${vId}"]`).forEach(itemCb => {
                        itemCb.checked = cb.checked;
                        toggleItemSelection(itemCb);
                    });
                }

                updateSubmitBar();
            });

            // Ngăn chặn sự kiện click lan ra ngoài (gây đóng mở SO row)
            document.addEventListener('click', function (e) {
                if (e.target.matches('.item-checkbox, .so-checkbox, .vendor-check-all')) {
                    e.stopPropagation();
                }
            }, true);

            function toggleItemSelection(cb) {
                const row = cb.closest('tr');
                if (!row) return;
                const input = row.querySelector('.order-qty-input');
                if (input) {
                    input.disabled = !cb.checked;
                    input.classList.toggle('opacity-50', !cb.checked);
                }
            }

            function updateSoCheckbox(vId, soId) {
                const items = document.querySelectorAll(`.item-checkbox[data-vendor-id="${vId}"][data-so-id="${soId}"]`);
                const checkedItems = document.querySelectorAll(`.item-checkbox[data-vendor-id="${vId}"][data-so-id="${soId}"]:checked`);
                const soCb = document.querySelector(`.so-checkbox[data-vendor-id="${vId}"][data-so-id="${soId}"]`);

                if (soCb) {
                    soCb.checked = items.length === checkedItems.length;
                    soCb.indeterminate = checkedItems.length > 0 && checkedItems.length < items.length;
                }
            }

            function updateVendorCheckbox(vId) {
                const soCbs = document.querySelectorAll(`.so-checkbox[data-vendor-id="${vId}"]`);
                const checkedSoCbs = document.querySelectorAll(`.so-checkbox[data-vendor-id="${vId}"]:checked`);
                const vendorCb = document.querySelector(`.vendor-check-all[data-vendor-id="${vId}"]`);

                if (vendorCb) {
                    vendorCb.checked = soCbs.length === checkedSoCbs.length;
                    vendorCb.indeterminate = checkedSoCbs.length > 0 && checkedSoCbs.length < soCbs.length;
                }
            }

            function resetSelections() {
                document.querySelectorAll('.item-checkbox, .so-checkbox, .vendor-check-all').forEach(cb => {
                    cb.checked = false;
                    cb.indeterminate = false;
                });
                document.querySelectorAll('.order-qty-input').forEach(input => {
                    input.disabled = true;
                    input.classList.add('opacity-50');
                });
                currentVendorId = null;
                updateSubmitBar();
            }

            function updateSubmitBar() {
                const checkedCount = document.querySelectorAll('.item-checkbox:checked').length;
                const bar = document.getElementById('submitBar');
                const countSpan = document.getElementById('selectedCount');

                if (checkedCount > 0) {
                    bar.classList.remove('hidden');
                    if (countSpan) countSpan.innerText = checkedCount;
                } else {
                    bar.classList.add('hidden');
                    currentVendorId = null;
                }
            }

            function submitPo() {
                const form = document.getElementById('mainPoForm');
                const btn = document.querySelector('button[onclick="submitPo()"]');
                
                const cpqInput = form.querySelector('input[name="cpq_number"]');
                if (cpqInput && !cpqInput.value.trim()) {
                    Swal.fire({
                        title: 'Thiếu thông tin',
                        text: 'CPQ đơn hàng bắt buộc điền, không được để trống.',
                        icon: 'warning',
                        confirmButtonColor: '#0d9488'
                    });
                    cpqInput.focus();
                    return;
                }

                const items = document.querySelectorAll('.order-qty-input:not(:disabled)');

                const vId = document.getElementById('selectedVendorId').value;
                if (!vId || isNaN(vId)) {
                    Swal.fire({
                        title: 'Lỗi Nhà cung cấp',
                        text: 'Hãng này chưa được liên kết với Nhà cung cấp trong hệ thống. Vui lòng kiểm tra lại dữ liệu.',
                        icon: 'error',
                        confirmButtonColor: '#0d9488'
                    });
                    return;
                }

                form.querySelectorAll('.temp-input').forEach(i => i.remove());

                let idx = 0;
                items.forEach(input => {
                    const val = input.value;
                    const prItemId = input.dataset.prItemId;

                    if (val > 0) {
                        const hiddenId = document.createElement('input');
                        hiddenId.type = 'hidden';
                        hiddenId.name = `items[${idx}][pr_item_id]`;
                        hiddenId.value = prItemId;
                        hiddenId.className = 'temp-input';
                        form.appendChild(hiddenId);

                        const hiddenQty = document.createElement('input');
                        hiddenQty.type = 'hidden';
                        hiddenQty.name = `items[${idx}][quantity]`;
                        hiddenQty.value = val;
                        hiddenQty.className = 'temp-input';
                        form.appendChild(hiddenQty);

                        idx++;
                    }
                });

                if (idx === 0) {
                    Swal.fire({
                        title: 'Chưa chọn mặt hàng',
                        text: 'Vui lòng chọn ít nhất một mặt hàng để tạo đơn hàng.',
                        icon: 'warning',
                        confirmButtonColor: '#0d9488'
                    });
                    return;
                }

                Swal.fire({
                    title: 'Xác nhận tạo PO',
                    text: `Bạn có chắc chắn muốn tạo Đơn đặt hàng (PO) cho ${idx} mặt hàng đã chọn?`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#0d9488', // teal-600
                    cancelButtonColor: '#6b7280', // gray-500
                    confirmButtonText: 'Đồng ý, tạo PO',
                    cancelButtonText: 'Hủy',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Tắt cảnh báo thay đổi chưa lưu
                        window.formChanged = false;

                        btn.disabled = true;
                        btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> ĐANG XỬ LÝ...';
                        form.action = "{{ route('purchase-orders.store-from-pr') }}";
                        HTMLFormElement.prototype.submit.call(form);
                    }
                });
            }

            function submitDraft() {
                const form = document.getElementById('mainPoForm');
                const items = document.querySelectorAll('.order-qty-input:not(:disabled)');

                const vId = document.getElementById('selectedVendorId').value;
                if (!vId || isNaN(vId)) {
                    Swal.fire({
                        title: 'Lỗi Nhà cung cấp',
                        text: 'Hãng này chưa được liên kết với Nhà cung cấp trong hệ thống. Vui lòng kiểm tra lại dữ liệu.',
                        icon: 'error',
                        confirmButtonColor: '#0d9488'
                    });
                    return;
                }

                form.querySelectorAll('.temp-input').forEach(i => i.remove());

                let idx = 0;
                items.forEach(input => {
                    const val = input.value;
                    const prItemId = input.dataset.prItemId;

                    if (val > 0) {
                        const hiddenId = document.createElement('input');
                        hiddenId.type = 'hidden';
                        hiddenId.name = `items[${idx}][pr_item_id]`;
                        hiddenId.value = prItemId;
                        hiddenId.className = 'temp-input';
                        form.appendChild(hiddenId);

                        const hiddenQty = document.createElement('input');
                        hiddenQty.type = 'hidden';
                        hiddenQty.name = `items[${idx}][quantity]`;
                        hiddenQty.value = val;
                        hiddenQty.className = 'temp-input';
                        form.appendChild(hiddenQty);

                        idx++;
                    }
                });

                if (idx === 0) {
                    Swal.fire({
                        title: 'Chưa chọn mặt hàng',
                        text: 'Vui lòng chọn ít nhất một mặt hàng để gom nháp.',
                        icon: 'warning',
                        confirmButtonColor: '#f59e0b'
                    });
                    return;
                }

                Swal.fire({
                    title: 'Gom đơn nháp',
                    text: `Bạn có chắc chắn muốn gom ${idx} mặt hàng đã chọn vào danh sách nháp của Hãng này?`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#f59e0b',
                    cancelButtonColor: '#6b7280',
                    confirmButtonText: 'Đồng ý, Gom nháp',
                    cancelButtonText: 'Hủy',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        window.formChanged = false;
                        form.action = "{{ route('purchase-orders.store-draft-from-pr') }}";
                        HTMLFormElement.prototype.submit.call(form);
                    }
                });
            }

            function switchTab(tabName) {
                document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
                const targetTab = document.getElementById('tab-' + tabName);
                if (targetTab) targetTab.classList.remove('hidden');

                const activeClass = ['border-teal-500', 'text-teal-600'];
                const inactiveClass = ['border-transparent', 'text-gray-500', 'hover:text-gray-700', 'hover:border-gray-300'];

                const needsBtn = document.getElementById('tab-needs-ordering-btn');
                const otherDistBtn = document.getElementById('tab-other-distributor-btn');
                const draftsBtn = document.getElementById('tab-drafts-btn');
                const preloadBtn = document.getElementById('tab-preload-btn');

                function setTabState(btn, active, customActiveClass) {
                    if (!btn) return;
                    const aClass = customActiveClass || activeClass;
                    if (active) {
                        btn.classList.remove(...inactiveClass);
                        btn.classList.add(...aClass);
                    } else {
                        btn.classList.remove(...aClass, ...activeClass, 'border-amber-500', 'text-amber-600');
                        btn.classList.add(...inactiveClass);
                    }
                }

                setTabState(needsBtn, tabName === 'needs-ordering');
                setTabState(otherDistBtn, tabName === 'other-distributor', ['border-amber-500', 'text-amber-600']);
                setTabState(draftsBtn, tabName === 'drafts');
                setTabState(preloadBtn, tabName === 'preload');

                const url = new URL(window.location);
                url.searchParams.set('tab', tabName);
                window.history.pushState({}, '', url);

                // Re-apply and refresh search & filter for new tab
                if (typeof filterNeedsOrdering === 'function') {
                    filterNeedsOrdering();
                }
            }

            function applyVendorPaymentTerms(vId) {
                if (!vId) return;
                const vendorSection = document.querySelector(`.vendor-section[data-vendor-id="${vId}"]`);
                const vendorName = vendorSection?.dataset?.vendorName || '';
                const termsSelect = document.getElementById('poPaymentTermsSelect');
                if (termsSelect) {
                    if (/fortinet|ftn/i.test(vendorName)) {
                        termsSelect.value = 'net45';
                    } else {
                        termsSelect.value = 'net30';
                    }
                }
            }

            function openConfirmDraftModal(poId, code, currentCpq, currentNote, defaultTerms, currentQuoteId = '', currentTradeupId = '') {
                document.getElementById('confirmDraftPoCode').innerText = code;
                document.getElementById('draftCpqInput').value = currentCpq === 'CPQ/draft' ? '' : currentCpq;
                document.getElementById('draftQuoteIdInput').value = currentQuoteId || '';
                document.getElementById('draftTradeupIdInput').value = currentTradeupId || '';
                document.getElementById('draftNoteTextarea').value = currentNote || '';
                const termsSelect = document.getElementById('draftPaymentTermsSelect');
                if (termsSelect && defaultTerms) {
                    termsSelect.value = defaultTerms;
                }
                const allItems = document.querySelectorAll(`.draft-item-checkbox[data-draft-id="${poId}"]`);
                const checkedItems = document.querySelectorAll(`.draft-item-checkbox[data-draft-id="${poId}"]:checked`);
                const inputsBox = document.getElementById('draftSelectedItemInputs');
                const notice = document.getElementById('draftPartialNotice');
                inputsBox.innerHTML = '';
                if (checkedItems.length > 0 && checkedItems.length < allItems.length) {
                    checkedItems.forEach(cb => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'item_ids[]';
                        input.value = cb.value;
                        inputsBox.appendChild(input);
                    });
                    notice.innerHTML = `<i class="fas fa-info-circle mr-1"></i> Tạo PO từ <b>${checkedItems.length}/${allItems.length}</b> dòng đã chọn. ${allItems.length - checkedItems.length} dòng còn lại vẫn giữ trong đơn nháp ${code}.`;
                    notice.classList.remove('hidden');
                } else {
                    notice.classList.add('hidden');
                }
                document.getElementById('confirmDraftForm').action = `/purchase-orders/draft/${poId}/confirm`;
                document.getElementById('confirmDraftModal').classList.remove('hidden');
            }

            function toggleDraftItems(master, poId) {
                document.querySelectorAll(`.draft-item-checkbox[data-draft-id="${poId}"]`).forEach(cb => cb.checked = master.checked);
                syncDraftItemChecks(poId);
            }

            function toggleDraftSo(soBox) {
                const poId = soBox.dataset.draftId;
                document.querySelectorAll(`.draft-item-checkbox[data-draft-id="${poId}"][data-so-key="${soBox.dataset.soKey}"]`).forEach(cb => cb.checked = soBox.checked);
                syncDraftItemChecks(poId);
            }

            function syncDraftItemChecks(poId) {
                const all = [...document.querySelectorAll(`.draft-item-checkbox[data-draft-id="${poId}"]`)];
                const checked = all.filter(cb => cb.checked);
                document.querySelectorAll(`.draft-so-checkbox[data-draft-id="${poId}"]`).forEach(soBox => {
                    const soItems = all.filter(cb => cb.dataset.soKey === soBox.dataset.soKey);
                    const soChecked = soItems.filter(cb => cb.checked).length;
                    soBox.checked = soChecked === soItems.length;
                    soBox.indeterminate = soChecked > 0 && soChecked < soItems.length;
                });
                const master = document.querySelector(`.draft-item-check-all[data-draft-id="${poId}"]`);
                if (master) {
                    master.checked = all.length > 0 && checked.length === all.length;
                    master.indeterminate = checked.length > 0 && checked.length < all.length;
                }
                const label = document.querySelector(`.draft-confirm-label[data-draft-id="${poId}"]`);
                if (label) {
                    label.textContent = checked.length > 0 && checked.length < all.length
                        ? `Tạo PO (${checked.length}/${all.length} dòng)`
                        : 'Xác nhận tạo PO';
                }
            }

            function closeConfirmDraftModal() {
                document.getElementById('confirmDraftModal').classList.add('hidden');
            }

            async function handleVendorSwitch(vId) {
                if (currentVendorId && currentVendorId !== vId) {
                    const hasSelections = document.querySelectorAll('.item-checkbox:checked').length > 0;
                    if (hasSelections) {
                        const result = await Swal.fire({
                            title: 'Chuyển đổi Hãng',
                            text: 'Bạn đang chọn mặt hàng từ Hãng khác. Chuyển sang Hãng này sẽ bỏ chọn các mặt hàng cũ?',
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#0d9488',
                            cancelButtonColor: '#6b7280',
                            confirmButtonText: 'Đồng ý chuyển',
                            cancelButtonText: 'Hủy',
                            reverseButtons: true
                        });

                        if (result.isConfirmed) {
                            resetSelections();
                            currentVendorId = vId;
                            document.getElementById('selectedVendorId').value = vId;
                            applyVendorPaymentTerms(vId);
                            return true;
                        } else {
                            return false;
                        }
                    }
                }
                currentVendorId = vId;
                document.getElementById('selectedVendorId').value = vId;
                applyVendorPaymentTerms(vId);
                return true;
            }

            async function preparePo(vId) {
                if (await handleVendorSwitch(vId)) {
                    applyVendorPaymentTerms(vId);
                    const checkAll = document.querySelector(`.vendor-check-all[data-vendor-id="${vId}"]`);
                    if (checkAll) {
                        checkAll.checked = true;
                        // Manual trigger of the click logic since dispatching click is tricky with async
                        // Check all SOs
                        document.querySelectorAll(`.so-checkbox[data-vendor-id="${vId}"]`).forEach(soCb => soCb.checked = true);
                        // Check all Items
                        document.querySelectorAll(`.item-checkbox[data-vendor-id="${vId}"]`).forEach(itemCb => {
                            itemCb.checked = true;
                            toggleItemSelection(itemCb);
                        });
                        updateSubmitBar();
                        document.getElementById('submitBar').scrollIntoView({ behavior: 'smooth' });
                    }
                }
            }

            function openFastVendorSoModal() {
                const modal = document.getElementById('fastVendorSoModal') || document.getElementById('zyxelFastSoModal');
                if (modal) modal.classList.remove('hidden');
            }

            function closeFastVendorSoModal() {
                const modal = document.getElementById('fastVendorSoModal') || document.getElementById('zyxelFastSoModal');
                if (modal) modal.classList.add('hidden');
                toggleFastSoCustomerDropdown(false);
            }

            function toggleFastSoRequesterType() {
                const isSales = document.querySelector('input[name="requester_type"]:checked').value === 'sales';
                const salesWrap = document.getElementById('fastSoSalesUserWrap') || document.getElementById('zyxelSalesUserWrap');
                const vendorWrap = document.getElementById('fastSoVendorWrap') || document.getElementById('zyxelVendorWrap');
                if (salesWrap) salesWrap.classList.toggle('hidden', !isSales);
                if (vendorWrap) vendorWrap.classList.toggle('hidden', isSales);
            }

            let fastSoRowIdx = 1;
            function addFastSoProductRow() {
                const tbody = document.getElementById('fastSoItemsTbody') || document.getElementById('zyxelItemsTbody');
                if (!tbody) return;
                const tr = document.createElement('tr');
                tr.className = 'fast-so-row';
                tr.setAttribute('data-row-idx', fastSoRowIdx);
                tr.innerHTML = `
                    <td class="p-2 relative fast-so-product-cell">
                        <input type="text" name="items[${fastSoRowIdx}][part_number]" required placeholder="VD: Part Number..." autocomplete="off"
                            class="fast-so-part-number w-full border-gray-300 rounded-lg text-sm px-2.5 py-1.5 focus:ring-blue-500 focus:border-blue-500 font-mono"
                            oninput="handleFastSoProductSearch(this, ${fastSoRowIdx})"
                            onfocus="handleFastSoProductFocus(this, ${fastSoRowIdx})">
                        <input type="hidden" name="items[${fastSoRowIdx}][product_id]" class="fast-so-product-id" value="">
                        <div class="fast-so-product-dropdown hidden absolute left-2 top-full mt-1 bg-white border border-gray-200 rounded-xl shadow-2xl z-50 max-h-56 overflow-y-auto divide-y divide-gray-100 min-w-[340px]"></div>
                    </td>
                    <td class="p-2">
                        <input type="text" name="items[${fastSoRowIdx}][product_name]" placeholder="Tên sản phẩm..."
                            class="fast-so-product-name w-full border-gray-300 rounded-lg text-sm px-2.5 py-1.5 focus:ring-blue-500 focus:border-blue-500">
                    </td>
                    <td class="p-2">
                        <input type="text" name="items[${fastSoRowIdx}][unit]" value="Cái"
                            class="fast-so-unit w-full border-gray-300 rounded-lg text-sm px-2 py-1.5 text-center focus:ring-blue-500 focus:border-blue-500">
                    </td>
                    <td class="p-2">
                        <input type="number" step="1" min="1" name="items[${fastSoRowIdx}][quantity]" value="1" required
                            class="fast-so-quantity w-full border-gray-300 rounded-lg text-sm px-2 py-1.5 text-center focus:ring-blue-500 focus:border-blue-500 font-bold">
                    </td>
                    <td class="p-2">
                        <input type="number" step="0.01" min="0" name="items[${fastSoRowIdx}][unit_price]" value="0" required
                            class="fast-so-price w-full border-gray-300 rounded-lg text-sm px-2 py-1.5 text-right focus:ring-blue-500 focus:border-blue-500 font-mono">
                    </td>
                    <td class="p-2 text-center">
                        <button type="button" onclick="removeFastSoRow(this)" class="text-gray-400 hover:text-red-600">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </td>
                `;
                tbody.appendChild(tr);
                fastSoRowIdx++;
            }

            function removeFastSoRow(btn) {
                const tbody = document.getElementById('fastSoItemsTbody') || document.getElementById('zyxelItemsTbody');
                if (tbody && tbody.querySelectorAll('tr').length <= 1) {
                    Swal.fire({
                        title: 'Cảnh báo',
                        text: 'Cần ít nhất một sản phẩm trong đơn hàng!',
                        icon: 'warning',
                        confirmButtonColor: '#3b82f6'
                    });
                    return;
                }
                btn.closest('tr').remove();
            }

            function toggleFastSoCurrency() {
                const sel = document.getElementById('fastSoCurrencySelect') || document.getElementById('zyxelCurrencySelect');
                if (!sel) return;
                const opt = sel.options[sel.selectedIndex];
                const rate = opt.getAttribute('data-rate') || 1;
                const rateInput = document.getElementById('fastSoExchangeRate') || document.getElementById('zyxelExchangeRate');
                if (rateInput) rateInput.value = rate;
            }

            // Fast SO Searchable Sales User Select
            function toggleFastSoSalesDropdown(open) {
                const dd = document.getElementById('fastSoSalesDropdown');
                if (!dd) return;
                const show = open === undefined ? dd.classList.contains('hidden') : open;
                dd.classList.toggle('hidden', !show);
                if (show) filterFastSoSalesDropdown('');
            }

            function filterFastSoSalesDropdown(keyword) {
                const kw = removeAccents((keyword || '').trim());
                let visible = 0;
                document.querySelectorAll('#fastSoSalesOptionsList .fast-so-sales-opt').forEach(opt => {
                    const match = !kw || removeAccents(opt.dataset.search || '').includes(kw);
                    opt.classList.toggle('hidden', !match);
                    opt.classList.remove('ring-2', 'ring-blue-300');
                    if (match) visible++;
                });
                const noResult = document.getElementById('fastSoSalesNoResult');
                if (noResult) noResult.classList.toggle('hidden', visible > 0);
                const dd = document.getElementById('fastSoSalesDropdown');
                if (dd && keyword) dd.classList.remove('hidden');
            }

            function selectFastSoSales(opt) {
                const input = document.getElementById('fastSoSalesSearchInput');
                const hidden = document.getElementById('fastSoSalesUserId');
                if (hidden) hidden.value = opt.dataset.id;
                if (input) {
                    input.value = opt.dataset.label;
                    input.dataset.selectedLabel = opt.dataset.label;
                }
                document.querySelectorAll('#fastSoSalesOptionsList .fast-so-sales-opt').forEach(o => o.classList.toggle('bg-blue-50', o === opt));
                toggleFastSoSalesDropdown(false);
            }

            function handleFastSoSalesKeydown(e) {
                if (e.key === 'Enter') {
                    // Enter: chọn kết quả đầu tiên đang hiển thị, không submit form
                    e.preventDefault();
                    const first = document.querySelector('#fastSoSalesOptionsList .fast-so-sales-opt:not(.hidden)');
                    if (first) selectFastSoSales(first);
                } else if (e.key === 'Escape') {
                    toggleFastSoSalesDropdown(false);
                    e.target.value = e.target.dataset.selectedLabel || '';
                }
            }

            document.addEventListener('click', function (e) {
                const wrap = document.getElementById('fastSoSalesUserWrap');
                if (!wrap || wrap.contains(e.target)) return;
                const dd = document.getElementById('fastSoSalesDropdown');
                if (dd && !dd.classList.contains('hidden')) {
                    dd.classList.add('hidden');
                    // Gõ dở mà không chọn → trả lại tên Sales đang được chọn
                    const input = document.getElementById('fastSoSalesSearchInput');
                    if (input) input.value = input.dataset.selectedLabel || '';
                }
            });

            // Fast SO Searchable Customer Select
            let lastFastSoCustomerDisplay = '';

            function removeAccents(str) {
                if (!str) return '';
                return str.normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .replace(/đ/g, 'd')
                    .replace(/Đ/g, 'D')
                    .toLowerCase();
            }

            function toggleFastSoCustomerDropdown(open) {
                const dd = document.getElementById('fastSoCustomerDropdown');
                if (!dd) return;
                if (open === undefined) {
                    dd.classList.toggle('hidden');
                } else if (open) {
                    dd.classList.remove('hidden');
                    filterFastSoCustomerDropdown(document.getElementById('fastSoCustomerSearchInput')?.value || '');
                } else {
                    dd.classList.add('hidden');
                }
            }

            function filterFastSoCustomerDropdown(query) {
                const q = removeAccents(query.trim());
                const opts = document.querySelectorAll('.fast-so-customer-opt');
                let visibleCount = 0;
                opts.forEach(opt => {
                    const searchData = removeAccents(opt.getAttribute('data-search') || '');
                    if (!q || searchData.includes(q)) {
                        opt.style.display = '';
                        visibleCount++;
                    } else {
                        opt.style.display = 'none';
                    }
                });
                const noRes = document.getElementById('fastSoCustomerNoResult');
                if (noRes) noRes.classList.toggle('hidden', visibleCount > 0);
            }

            function selectFastSoCustomer(id, name, tax) {
                const hiddenInput = document.getElementById('fastSoCustomerId');
                const searchInput = document.getElementById('fastSoCustomerSearchInput');
                const clearBtn = document.getElementById('fastSoCustomerClearBtn');

                if (id) {
                    hiddenInput.value = id;
                    lastFastSoCustomerDisplay = name + (tax ? ' (' + tax + ')' : '');
                    if (searchInput) searchInput.value = lastFastSoCustomerDisplay;
                    if (clearBtn) clearBtn.classList.remove('hidden');
                } else {
                    hiddenInput.value = '';
                    lastFastSoCustomerDisplay = '';
                    if (searchInput) {
                        searchInput.value = '';
                        searchInput.placeholder = '-- Mặc định: Kho nội bộ (Runrate / Stock theo Hãng) --';
                    }
                    if (clearBtn) clearBtn.classList.add('hidden');
                }
                toggleFastSoCustomerDropdown(false);
            }

            function clearFastSoCustomer(e) {
                if (e) {
                    e.stopPropagation();
                    e.preventDefault();
                }
                selectFastSoCustomer('', '');
                document.getElementById('fastSoCustomerSearchInput')?.focus();
            }

            document.addEventListener('click', function (e) {
                const wrap = document.getElementById('fastSoCustomerSearchWrap');
                if (wrap && !wrap.contains(e.target)) {
                    toggleFastSoCustomerDropdown(false);
                    const searchInput = document.getElementById('fastSoCustomerSearchInput');
                    if (searchInput) {
                        searchInput.value = lastFastSoCustomerDisplay;
                    }
                }
            });

            // Fast SO Product Autocomplete Suggestions
            let fastSoSearchTimers = {};

            function handleFastSoProductFocus(input, rowIdx) {
                const val = input.value.trim();
                if (val.length >= 1) {
                    fetchFastSoProductSuggestions(input, val, rowIdx);
                }
            }

            function handleFastSoProductSearch(input, rowIdx) {
                const cell = input.closest('.fast-so-product-cell');
                if (cell) {
                    const pidInput = cell.querySelector('.fast-so-product-id');
                    if (pidInput) pidInput.value = '';
                }
                const val = input.value.trim();
                clearTimeout(fastSoSearchTimers[rowIdx]);

                const dropdown = cell?.querySelector('.fast-so-product-dropdown');
                if (!dropdown) return;

                if (val.length === 0) {
                    dropdown.innerHTML = '';
                    dropdown.classList.add('hidden');
                    return;
                }

                fastSoSearchTimers[rowIdx] = setTimeout(() => {
                    fetchFastSoProductSuggestions(input, val, rowIdx);
                }, 250);
            }

            async function fetchFastSoProductSuggestions(input, query, rowIdx) {
                const cell = input.closest('.fast-so-product-cell');
                const dropdown = cell?.querySelector('.fast-so-product-dropdown');
                if (!dropdown) return;

                dropdown.innerHTML = '<div class="p-2.5 text-xs text-gray-400 italic flex items-center gap-2"><i class="fas fa-spinner fa-spin text-blue-500"></i> Đang tìm sản phẩm...</div>';
                dropdown.classList.remove('hidden');

                try {
                    const res = await fetch(`{{ route('api.products.search') }}?q=${encodeURIComponent(query)}`);
                    const data = await res.json();
                    renderFastSoProductSuggestions(input, data, query, rowIdx);
                } catch (err) {
                    console.error('Error searching products:', err);
                    dropdown.innerHTML = '<div class="p-2.5 text-xs text-red-500">Lỗi khi tìm sản phẩm</div>';
                }
            }

            function renderFastSoProductSuggestions(input, products, query, rowIdx) {
                const cell = input.closest('.fast-so-product-cell');
                const dropdown = cell?.querySelector('.fast-so-product-dropdown');
                if (!dropdown) return;

                dropdown.innerHTML = '';

                if (!products || products.length === 0) {
                    dropdown.innerHTML = `
                        <div class="p-2.5 text-xs text-gray-500 flex items-center justify-between">
                            <span>Không tìm thấy trong Master Data</span>
                        </div>
                        <div class="p-2.5 bg-blue-50/60 hover:bg-blue-100 cursor-pointer text-xs font-semibold text-blue-700 transition-colors flex items-center gap-1.5 border-t border-blue-100"
                            onclick="applyCustomFastSoProduct('${rowIdx}', '${addslashes(query)}')">
                            <i class="fas fa-check-circle text-blue-600"></i> Dùng mã: <strong>"${escapeHtml(query)}"</strong> (Không lưu vào Master Data)
                        </div>
                    `;
                    dropdown.classList.remove('hidden');
                    return;
                }

                products.forEach(p => {
                    const itemEl = document.createElement('div');
                    itemEl.className = 'p-2.5 hover:bg-blue-50 cursor-pointer transition-colors text-xs flex flex-col gap-0.5';

                    // Form đặt Hãng nhập theo USD → chỉ hiển thị giá vốn USD từ bảng giá nhà cung cấp
                    const priceDisplay = (p.cost_usd && p.cost_usd > 0) ? '$' + Number(p.cost_usd).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
                    const brandBadge = p.brand ? `<span class="text-[10px] px-1.5 py-0.2 bg-gray-100 text-gray-600 rounded font-medium">${escapeHtml(p.brand)}</span>` : '';
                    const priceBadge = priceDisplay ? `<span class="text-[10px] text-gray-500 font-mono font-medium">${priceDisplay}</span>` : '';

                    itemEl.innerHTML = `
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono font-bold text-blue-700">${escapeHtml(p.code)}</span>
                            <div class="flex items-center gap-1.5">
                                ${brandBadge}
                                ${priceBadge}
                            </div>
                        </div>
                        <div class="text-gray-600 line-clamp-1 text-[11px]">${escapeHtml(p.name)}</div>
                    `;

                    itemEl.addEventListener('click', () => {
                        selectFastSoProduct(rowIdx, p);
                    });

                    dropdown.appendChild(itemEl);
                });

                // Option to use custom code
                const customOption = document.createElement('div');
                customOption.className = 'p-2 bg-gray-50 hover:bg-gray-100 cursor-pointer text-[11px] text-gray-600 font-medium transition-colors border-t border-gray-100 flex items-center gap-1.5';
                customOption.innerHTML = `<i class="fas fa-edit text-gray-400"></i> Dùng mã tùy chỉnh: <strong>"${escapeHtml(query)}"</strong>`;
                customOption.addEventListener('click', () => {
                    applyCustomFastSoProduct(rowIdx, query);
                });
                dropdown.appendChild(customOption);

                dropdown.classList.remove('hidden');
            }

            function selectFastSoProduct(rowIdx, product) {
                const row = document.querySelector(`tr[data-row-idx="${rowIdx}"]`) || document.querySelectorAll('#fastSoItemsTbody tr')[rowIdx];
                if (!row) return;

                const partNumberInput = row.querySelector('.fast-so-part-number') || row.querySelector('input[name$="[part_number]"]');
                const productIdInput = row.querySelector('.fast-so-product-id') || row.querySelector('input[name$="[product_id]"]');
                const productNameInput = row.querySelector('.fast-so-product-name') || row.querySelector('input[name$="[product_name]"]');
                const unitInput = row.querySelector('.fast-so-unit') || row.querySelector('input[name$="[unit]"]');
                const priceInput = row.querySelector('.fast-so-price') || row.querySelector('input[name$="[unit_price]"]');
                const dropdown = row.querySelector('.fast-so-product-dropdown');

                if (partNumberInput) partNumberInput.value = product.code;
                if (productIdInput) productIdInput.value = product.id;
                if (productNameInput) productNameInput.value = product.name;
                if (unitInput && product.unit) unitInput.value = product.unit;
                // Đơn giá mua tính theo USD: chỉ tự điền giá vốn USD (không dùng giá VNĐ của danh mục)
                if (priceInput && (!priceInput.value || parseFloat(priceInput.value) === 0)) {
                    if (product.cost_usd && product.cost_usd > 0) {
                        priceInput.value = product.cost_usd;
                    }
                }

                if (dropdown) dropdown.classList.add('hidden');
            }

            function applyCustomFastSoProduct(rowIdx, query) {
                const row = document.querySelector(`tr[data-row-idx="${rowIdx}"]`) || document.querySelectorAll('#fastSoItemsTbody tr')[rowIdx];
                if (!row) return;

                const partNumberInput = row.querySelector('.fast-so-part-number') || row.querySelector('input[name$="[part_number]"]');
                const productIdInput = row.querySelector('.fast-so-product-id') || row.querySelector('input[name$="[product_id]"]');
                const dropdown = row.querySelector('.fast-so-product-dropdown');

                if (partNumberInput) partNumberInput.value = query;
                if (productIdInput) productIdInput.value = '';
                if (dropdown) dropdown.classList.add('hidden');
            }

            function escapeHtml(str) {
                if (!str) return '';
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function addslashes(str) {
                if (!str) return '';
                return String(str).replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '\\"');
            }

            document.addEventListener('click', function (e) {
                if (!e.target.closest('.fast-so-product-cell')) {
                    document.querySelectorAll('.fast-so-product-dropdown').forEach(dd => dd.classList.add('hidden'));
                }
            });

            // Backward compatibility aliases
            window.openZyxelSoModal = openFastVendorSoModal;
            window.closeZyxelSoModal = closeFastVendorSoModal;
            window.toggleZyxelRequesterType = toggleFastSoRequesterType;
            window.addZyxelProductRow = addFastSoProductRow;
            window.removeZyxelRow = removeFastSoRow;
            window.toggleZyxelCurrency = toggleFastSoCurrency;

            // Auto-open modal if URL has ?open_fast_so=1 or ?open_modal=1
            if (window.location.search.includes('open_fast_so=1') || window.location.search.includes('open_modal=1')) {
                openFastVendorSoModal();
            }


            // Sửa EU tại Gom đơn: dùng chung route purchase-requests.update-eu (đồng bộ về SO + mọi dòng yêu cầu)
            function openEditEuModal(prId, name, mst, address, soCode) {
                const esc = (s) => String(s || '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
                Swal.fire({
                    title: 'Sửa thông tin End-User (EU)' + (soCode ? ' - ' + esc(soCode) : ''),
                    html: '<p class="text-xs text-gray-500 mb-2">Áp dụng cho mọi dòng yêu cầu đặt hàng của đơn và đồng bộ về Đơn hàng bán. Sales phụ trách sẽ nhận thông báo.</p>'
                        + '<input id="eu_f_name" class="swal2-input" placeholder="Tên End-User (tiếng Anh) *" value="' + esc(name) + '">'
                        + '<input id="eu_f_mst" class="swal2-input" placeholder="MST" value="' + esc(mst) + '">'
                        + '<input id="eu_f_address" class="swal2-input" placeholder="Địa chỉ" value="' + esc(address) + '">',
                    showCancelButton: true,
                    confirmButtonText: 'Lưu & đồng bộ',
                    cancelButtonText: 'Hủy',
                    confirmButtonColor: '#2563eb',
                    preConfirm: () => {
                        const v = {
                            eu_name: document.getElementById('eu_f_name').value.trim(),
                            eu_mst: document.getElementById('eu_f_mst').value.trim(),
                            eu_address: document.getElementById('eu_f_address').value.trim(),
                        };
                        if (!v.eu_name) { Swal.showValidationMessage('Vui lòng nhập Tên End-User'); return false; }
                        return v;
                    }
                }).then((r) => {
                    if (!r.isConfirmed) return;
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = @js(route('purchase-requests.update-eu', ['id' => '__ID__'])).replace('__ID__', prId);
                    const fields = { _token: @js(csrf_token()), ...r.value };
                    Object.entries(fields).forEach(([k, val]) => {
                        const input = document.createElement('input');
                        input.type = 'hidden'; input.name = k; input.value = val;
                        form.appendChild(input);
                    });
                    document.body.appendChild(form);
                    form.submit();
                });
            }

            // Sửa nội dung sản phẩm gõ tay (Coterm...) tại Gom đơn, đồng bộ về dòng đơn bán
            function openEditItemNameModal(itemId, name) {
                Swal.fire({
                    title: 'Sửa nội dung sản phẩm',
                    html: '<p class="text-xs text-gray-500 mb-2">Nội dung mới được đồng bộ về Đơn hàng bán và Sales phụ trách sẽ nhận thông báo. S/N và ngày Exp không đổi theo.</p>'
                        + '<textarea id="item_f_name" class="swal2-textarea" maxlength="191" rows="4"></textarea>',
                    didOpen: () => { const el = document.getElementById('item_f_name'); el.value = name; el.focus(); },
                    showCancelButton: true,
                    confirmButtonText: 'Lưu & đồng bộ',
                    cancelButtonText: 'Hủy',
                    confirmButtonColor: '#2563eb',
                    preConfirm: () => {
                        const v = document.getElementById('item_f_name').value.replace(/\s+/g, ' ').trim();
                        if (!v) { Swal.showValidationMessage('Vui lòng nhập nội dung sản phẩm'); return false; }
                        if (v === name) { Swal.showValidationMessage('Nội dung chưa thay đổi'); return false; }
                        return v;
                    }
                }).then((r) => {
                    if (!r.isConfirmed) return;
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = @js(route('purchase-requests.items.update-name', ['itemId' => '__ID__'])).replace('__ID__', itemId);
                    Object.entries({ _token: @js(csrf_token()), part_number: r.value }).forEach(([k, val]) => {
                        const input = document.createElement('input');
                        input.type = 'hidden'; input.name = k; input.value = val;
                        form.appendChild(input);
                    });
                    document.body.appendChild(form);
                    form.submit();
                });
            }

            function cancelSoOrderRequest(prId, soCode) {
                Swal.fire({
                    title: `Hủy đơn ${soCode} khỏi Gom đơn`,
                    html: `
                        <div class="text-left text-sm mb-2">
                            <p class="text-gray-700">Bạn có chắc chắn muốn hủy đơn SO <strong class="text-red-600">${soCode}</strong> khỏi danh sách gom đơn đặt hàng?</p>
                            
                            <div class="mt-3">
                                <label class="block text-xs font-bold text-gray-700 mb-1.5">Hình thức xử lý khi hủy đơn:</label>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                                    <label class="flex items-start gap-2 p-2 bg-gray-50 hover:bg-gray-100 rounded border border-gray-200 cursor-pointer">
                                        <input type="radio" name="swal_so_cancel_target" value="order_request" checked class="mt-0.5 text-red-600 focus:ring-red-500">
                                        <div>
                                            <div class="font-semibold text-gray-800">Chỉnh lại yêu cầu đặt hàng</div>
                                            <div class="text-[11px] text-gray-500">Hoàn trả về cho Sales chỉnh sửa lại yêu cầu đặt hàng và gửi lại</div>
                                        </div>
                                    </label>
                                    <label class="flex items-start gap-2 p-2 bg-gray-50 hover:bg-gray-100 rounded border border-gray-200 cursor-pointer">
                                        <input type="radio" name="swal_so_cancel_target" value="pnl" class="mt-0.5 text-red-600 focus:ring-red-500">
                                        <div>
                                            <div class="font-semibold text-red-700">Chỉnh lại P&L</div>
                                            <div class="text-[11px] text-gray-500">Mở lại P&L cho Sales chỉnh sửa chi phí, duyệt lại P&L trước khi đặt hàng</div>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="block text-xs font-semibold text-gray-600 mb-1">Lý do hủy đơn & hoàn trả (bắt buộc):</label>
                                <textarea id="swal_so_cancel_reason" rows="3" class="w-full border border-gray-300 rounded-lg p-2 text-xs focus:ring-red-500 focus:border-red-500" placeholder="Nhập lý do chi tiết (VD: Hãng báo giá thay đổi, sai cấu hình, khách đổi số lượng/chi phí, cần cập nhật lại P&L...)..."></textarea>
                            </div>
                            <div class="mt-2.5 p-2.5 bg-amber-50 border border-amber-200 rounded-lg text-amber-800 text-[11px] leading-relaxed">
                                <i class="fas fa-info-circle mr-1 text-amber-600"></i>Toàn bộ sản phẩm của đơn SO này sẽ được loại khỏi Gom đơn và chuyển về trạng thái cần bổ sung thông tin cho Sales.
                            </div>
                        </div>
                    `,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#ef4444',
                    cancelButtonColor: '#6b7280',
                    confirmButtonText: '<i class="fas fa-undo-alt mr-1"></i> Xác nhận hủy đơn SO',
                    cancelButtonText: 'Đóng',
                    reverseButtons: true,
                    preConfirm: () => {
                        const reason = document.getElementById('swal_so_cancel_reason')?.value?.trim();
                        const cancelTarget = document.querySelector('input[name="swal_so_cancel_target"]:checked')?.value || 'order_request';
                        if (!reason || reason.length < 3) {
                            Swal.showValidationMessage('Vui lòng nhập lý do hủy đơn (tối thiểu 3 ký tự)!');
                            return false;
                        }
                        return { reason: reason, cancel_target: cancelTarget };
                    }
                }).then((result) => {
                    if (result.isConfirmed && result.value) {
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = `/purchase-requests/${prId}/verify`;

                        const csrf = document.createElement('input');
                        csrf.type = 'hidden';
                        csrf.name = '_token';
                        csrf.value = '{{ csrf_token() }}';
                        form.appendChild(csrf);

                        const actionInput = document.createElement('input');
                        actionInput.type = 'hidden';
                        actionInput.name = 'action';
                        actionInput.value = 'reject';
                        form.appendChild(actionInput);

                        const targetInput = document.createElement('input');
                        targetInput.type = 'hidden';
                        targetInput.name = 'cancel_target';
                        targetInput.value = result.value.cancel_target;
                        form.appendChild(targetInput);

                        const reasonInput = document.createElement('input');
                        reasonInput.type = 'hidden';
                        reasonInput.name = 'rejection_note';
                        reasonInput.value = result.value.reason;
                        form.appendChild(reasonInput);

                        document.body.appendChild(form);
                        form.submit();
                    }
                });
            }

            function cancelPrItem(itemId, partNumber) {
                Swal.fire({
                    title: 'Hủy sản phẩm khỏi Gom đơn',
                    html: `
                        <div class="text-left text-sm mb-2">
                            <p class="text-gray-700">Bạn có chắc chắn muốn hủy sản phẩm <strong class="text-red-600">${partNumber}</strong> khỏi danh sách đặt hàng?</p>
                            
                            <div class="mt-3">
                                <label class="block text-xs font-bold text-gray-700 mb-1.5">Hình thức xử lý khi hủy:</label>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                                    <label class="flex items-start gap-2 p-2 bg-gray-50 hover:bg-gray-100 rounded border border-gray-200 cursor-pointer">
                                        <input type="radio" name="swal_cancel_target" value="order_request" checked class="mt-0.5 text-red-600 focus:ring-red-500">
                                        <div>
                                            <div class="font-semibold text-gray-800">Chỉnh lại yêu cầu đặt hàng</div>
                                            <div class="text-[11px] text-gray-500">Sales chỉnh sửa lại yêu cầu đặt hàng và gửi lại</div>
                                        </div>
                                    </label>
                                    <label class="flex items-start gap-2 p-2 bg-gray-50 hover:bg-gray-100 rounded border border-gray-200 cursor-pointer">
                                        <input type="radio" name="swal_cancel_target" value="pnl" class="mt-0.5 text-red-600 focus:ring-red-500">
                                        <div>
                                            <div class="font-semibold text-red-700">Chỉnh lại P&L</div>
                                            <div class="text-[11px] text-gray-500">Mở lại P&L cho Sales chỉnh sửa chi phí, duyệt lại P&L trước khi đặt hàng</div>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="block text-xs font-semibold text-gray-600 mb-1">Lý do hủy (hiển thị tại PR và gửi thông báo Sales):</label>
                                <textarea id="swal-cancel-reason" rows="3" class="w-full border border-gray-300 rounded-lg p-2 text-xs focus:ring-red-500 focus:border-red-500" placeholder="Ví dụ: NCC hết hàng, tăng giá, đổi mã sản phẩm, khách hủy đặt..."></textarea>
                            </div>
                            <div class="mt-2.5 p-2.5 bg-amber-50 border border-amber-200 rounded-lg text-amber-800 text-[11px] leading-relaxed">
                                <i class="fas fa-info-circle mr-1 text-amber-600"></i>Sản phẩm sẽ bị loại khỏi Gom đơn và chuyển PR về trạng thái cần bổ sung thông tin. Sales có thể cập nhật và gửi lại sau.
                            </div>
                        </div>
                    `,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#ef4444',
                    cancelButtonColor: '#6b7280',
                    confirmButtonText: '<i class="fas fa-times-circle mr-1"></i> Xác nhận hủy',
                    cancelButtonText: 'Giữ lại',
                    reverseButtons: true,
                    preConfirm: () => {
                        const reason = document.getElementById('swal-cancel-reason')?.value?.trim();
                        const cancelTarget = document.querySelector('input[name="swal_cancel_target"]:checked')?.value || 'order_request';
                        return { reason: reason, cancel_target: cancelTarget };
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = `/purchase-requests/items/${itemId}/cancel`;

                        const csrf = document.createElement('input');
                        csrf.type = 'hidden';
                        csrf.name = '_token';
                        csrf.value = '{{ csrf_token() }}';
                        form.appendChild(csrf);

                        if (result.value && result.value.cancel_target) {
                            const targetInput = document.createElement('input');
                            targetInput.type = 'hidden';
                            targetInput.name = 'cancel_target';
                            targetInput.value = result.value.cancel_target;
                            form.appendChild(targetInput);
                        }

                        if (result.value && result.value.reason) {
                            const reasonInput = document.createElement('input');
                            reasonInput.type = 'hidden';
                            reasonInput.name = 'cancel_reason';
                            reasonInput.value = result.value.reason;
                            form.appendChild(reasonInput);
                        }

                        document.body.appendChild(form);
                        form.submit();
                    }
                });
            }

            // ==========================================
            // DRAFT TAB: Selection & Merge Logic
            // ==========================================
            function updateDraftSelections() {
                const checkedBoxes = document.querySelectorAll('.draft-checkbox:checked');
                const count = checkedBoxes.length;
                const bar = document.getElementById('draftActionBar');
                const countSpan = document.getElementById('draftSelectedCount');
                const vendorSpan = document.getElementById('draftSelectedVendor');
                const warningEl = document.getElementById('draftMergeWarning');
                const mergeBtn = document.getElementById('mergeDraftBtn');

                if (count > 0) {
                    bar.classList.remove('hidden');
                    countSpan.innerText = count;

                    // Check if all selected are same supplier
                    const supplierIds = new Set();
                    checkedBoxes.forEach(cb => supplierIds.add(cb.dataset.supplierId));
                    
                    const isSameVendor = supplierIds.size === 1;

                    if (isSameVendor) {
                        // Get vendor name from the card
                        const firstCard = document.querySelector(`.draft-po-card[data-supplier-id="${[...supplierIds][0]}"]`);
                        const vendorName = firstCard ? firstCard.querySelector('h2')?.innerText : '';
                        vendorSpan.innerText = `(${vendorName})`;
                        warningEl.classList.add('hidden');
                        mergeBtn.disabled = count < 2;
                    } else {
                        vendorSpan.innerText = '(nhiều hãng)';
                        warningEl.classList.remove('hidden');
                        mergeBtn.disabled = true;
                    }
                } else {
                    bar.classList.add('hidden');
                }

                // Visual highlight for selected cards
                document.querySelectorAll('.draft-po-card').forEach(card => {
                    const cb = card.querySelector('.draft-checkbox');
                    if (cb && cb.checked) {
                        card.classList.add('ring-2', 'ring-amber-400', 'border-amber-400');
                    } else {
                        card.classList.remove('ring-2', 'ring-amber-400', 'border-amber-400');
                    }
                });
            }

            function resetDraftSelections() {
                document.querySelectorAll('.draft-checkbox').forEach(cb => cb.checked = false);
                updateDraftSelections();
            }

            function submitMergeDrafts() {
                const checkedBoxes = document.querySelectorAll('.draft-checkbox:checked');
                if (checkedBoxes.length < 2) return;

                // Verify same supplier
                const supplierIds = new Set();
                checkedBoxes.forEach(cb => supplierIds.add(cb.dataset.supplierId));
                if (supplierIds.size > 1) {
                    Swal.fire({
                        title: 'Không thể gộp',
                        text: 'Chỉ có thể gộp các đơn nháp cùng một Hãng!',
                        icon: 'error',
                        confirmButtonColor: '#f59e0b'
                    });
                    return;
                }

                // Collect draft IDs
                const draftIds = [...checkedBoxes].map(cb => cb.dataset.draftId);

                Swal.fire({
                    title: 'Gộp đơn nháp',
                    text: `Bạn có chắc chắn muốn gộp ${draftIds.length} đơn nháp đã chọn thành 1 đơn nháp duy nhất?`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#f59e0b',
                    cancelButtonColor: '#6b7280',
                    confirmButtonText: 'Đồng ý, Gộp',
                    cancelButtonText: 'Hủy',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = '{{ route("purchase-orders.draft.merge") }}';

                        const csrf = document.createElement('input');
                        csrf.type = 'hidden';
                        csrf.name = '_token';
                        csrf.value = '{{ csrf_token() }}';
                        form.appendChild(csrf);

                        draftIds.forEach((id, idx) => {
                            const hidden = document.createElement('input');
                            hidden.type = 'hidden';
                            hidden.name = `draft_ids[${idx}]`;
                            hidden.value = id;
                            form.appendChild(hidden);
                        });

                        document.body.appendChild(form);
                        form.submit();
                    }
                });
            }

            // ==========================================
            // SEARCH & FILTER SYSTEM CHO GOM ĐƠN CẦN ĐẶT
            // ==========================================
            function removeVietnameseTones(str) {
                if (!str) return '';
                str = String(str).toLowerCase();
                str = str.replace(/à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ/g, "a");
                str = str.replace(/è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ/g, "e");
                str = str.replace(/ì|í|ị|ỉ|ĩ/g, "i");
                str = str.replace(/ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ/g, "o");
                str = str.replace(/ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ/g, "u");
                str = str.replace(/ỳ|ý|ỵ|ỷ|ỹ/g, "y");
                str = str.replace(/đ/g, "d");
                str = str.replace(/\u0300|\u0301|\u0303|\u0309|\u0323/g, "");
                str = str.replace(/\u02C6|\u0306|\u031B/g, "");
                return str.trim();
            }

            function filterNeedsOrdering() {
                const searchInput = document.getElementById('needsOrderingSearchInput');
                const vendorSelect = document.getElementById('needsOrderingVendorFilter');
                const clearBtn = document.getElementById('clearNeedsOrderingSearchBtn');
                const statsBar = document.getElementById('searchFilterStatsBar');
                const queryBadge = document.getElementById('searchQueryBadge');
                const queryText = document.getElementById('searchQueryText');
                const vendorBadge = document.getElementById('searchVendorBadge');
                const vendorText = document.getElementById('searchVendorText');
                const countText = document.getElementById('searchResultCountText');

                const rawKeyword = (searchInput?.value || '').trim();
                const keywordNorm = removeVietnameseTones(rawKeyword);
                const keywordWords = keywordNorm ? keywordNorm.split(/\s+/).filter(Boolean) : [];

                const selectedVendor = (vendorSelect?.value || '').trim();
                const vendorNorm = removeVietnameseTones(selectedVendor);

                // Toggle Clear Button
                if (clearBtn) {
                    if (rawKeyword.length > 0) {
                        clearBtn.classList.remove('hidden');
                    } else {
                        clearBtn.classList.add('hidden');
                    }
                }

                const isFiltering = keywordNorm.length > 0 || selectedVendor.length > 0;

                // Update Stats Bar
                if (statsBar) {
                    if (isFiltering) {
                        statsBar.classList.remove('hidden');
                        if (keywordNorm.length > 0) {
                            queryBadge?.classList.remove('hidden');
                            if (queryText) queryText.innerText = rawKeyword;
                        } else {
                            queryBadge?.classList.add('hidden');
                        }
                        if (selectedVendor.length > 0) {
                            vendorBadge?.classList.remove('hidden');
                            if (vendorText) vendorText.innerText = selectedVendor;
                        } else {
                            vendorBadge?.classList.add('hidden');
                        }
                    } else {
                        statsBar.classList.add('hidden');
                        queryBadge?.classList.add('hidden');
                        vendorBadge?.classList.add('hidden');
                    }
                }

                // Active tab
                const activeTabEl = document.querySelector('.tab-content:not(.hidden)');
                const activeTabId = activeTabEl ? activeTabEl.id : 'tab-needs-ordering';

                let totalMatchesInActiveTab = 0;

                // 1. Process SO-based Tabs (Cần đặt Hãng, NPP Khác, Đơn Ticket)
                const soTabIds = ['tab-needs-ordering', 'tab-other-distributor', 'tab-preload'];
                soTabIds.forEach(tabId => {
                    const tabEl = document.getElementById(tabId);
                    if (!tabEl) return;

                    let visibleVendorCount = 0;
                    let tabSoMatches = 0;

                    const vendorSections = tabEl.querySelectorAll('.vendor-section');
                    vendorSections.forEach(vSec => {
                        const vName = vSec.dataset.vendorName || '';
                        const vNameNorm = removeVietnameseTones(vName);

                        let vendorMatches = true;
                        if (vendorNorm.length > 0) {
                            vendorMatches = vNameNorm.includes(vendorNorm);
                        }

                        if (!vendorMatches) {
                            vSec.style.display = 'none';
                            return;
                        }

                        let matchingSoInVendor = 0;
                        const soRows = vSec.querySelectorAll('.so-row');

                        soRows.forEach(soRow => {
                            const soSearch = soRow.dataset.search || '';
                            const soSearchNorm = removeVietnameseTones(soSearch);

                            let soMatches = true;
                            if (keywordWords.length > 0) {
                                soMatches = keywordWords.every(word => soSearchNorm.includes(word));
                            }

                            const soId = soRow.dataset.soId;
                            const detailRow = vSec.querySelector(`.so-detail-row[data-detail-for-so="${soId}"]`);

                            if (soMatches) {
                                soRow.classList.remove('hidden-by-search');
                                soRow.style.display = '';
                                matchingSoInVendor++;

                                if (detailRow) {
                                    const productRows = detailRow.querySelectorAll('.product-item-row');
                                    productRows.forEach(pRow => {
                                        const pSearch = pRow.dataset.search || '';
                                        const pSearchNorm = removeVietnameseTones(pSearch);
                                        let pMatches = false;
                                        if (keywordWords.length > 0) {
                                            pMatches = keywordWords.every(word => pSearchNorm.includes(word));
                                        }
                                        if (pMatches) {
                                            pRow.classList.add('bg-teal-50', 'font-medium');
                                        } else {
                                            pRow.classList.remove('bg-teal-50', 'font-medium');
                                        }
                                    });
                                }
                            } else {
                                soRow.classList.add('hidden-by-search');
                                soRow.style.display = 'none';
                            }
                        });

                        const counterEl = vSec.querySelector('.vendor-matching-so-count');
                        if (counterEl) {
                            counterEl.innerText = matchingSoInVendor;
                        }

                        if (matchingSoInVendor > 0) {
                            vSec.style.display = '';
                            visibleVendorCount++;
                            tabSoMatches += matchingSoInVendor;
                        } else {
                            vSec.style.display = 'none';
                        }
                    });

                    // Empty state toggle
                    const emptyState = tabEl.querySelector('.needs-ordering-no-search-results');
                    if (emptyState) {
                        if (isFiltering && visibleVendorCount === 0 && vendorSections.length > 0) {
                            emptyState.classList.remove('hidden');
                        } else {
                            emptyState.classList.add('hidden');
                        }
                    }

                    if (tabId === activeTabId) {
                        totalMatchesInActiveTab = tabSoMatches;
                    }
                });

                // 2. Process Drafts Tab
                const draftsTabEl = document.getElementById('tab-drafts');
                if (draftsTabEl) {
                    let matchingDrafts = 0;
                    const draftCards = draftsTabEl.querySelectorAll('.draft-po-card');

                    draftCards.forEach(card => {
                        const supplierName = card.dataset.supplierName || '';
                        const supplierNameNorm = removeVietnameseTones(supplierName);

                        let vendorMatches = true;
                        if (vendorNorm.length > 0) {
                            vendorMatches = supplierNameNorm.includes(vendorNorm);
                        }

                        if (!vendorMatches) {
                            card.style.display = 'none';
                            return;
                        }

                        const cardSearch = card.dataset.search || '';
                        const cardSearchNorm = removeVietnameseTones(cardSearch);

                        let cardMatches = true;
                        if (keywordWords.length > 0) {
                            cardMatches = keywordWords.every(word => cardSearchNorm.includes(word));
                        }

                        if (cardMatches) {
                            card.style.display = '';
                            matchingDrafts++;
                        } else {
                            card.style.display = 'none';
                        }
                    });

                    const draftsEmptyState = draftsTabEl.querySelector('.needs-ordering-no-search-results');
                    if (draftsEmptyState) {
                        if (isFiltering && matchingDrafts === 0 && draftCards.length > 0) {
                            draftsEmptyState.classList.remove('hidden');
                        } else {
                            draftsEmptyState.classList.add('hidden');
                        }
                    }

                    if (activeTabId === 'tab-drafts') {
                        totalMatchesInActiveTab = matchingDrafts;
                    }

                    // Đang ở tab khác mà từ khóa (VD S/N) khớp PO nháp: gợi ý mở tab Danh sách nháp
                    const draftHint = document.getElementById('draftMatchHint');
                    if (draftHint) {
                        const showHint = keywordWords.length > 0 && matchingDrafts > 0 && activeTabId !== 'tab-drafts';
                        draftHint.classList.toggle('hidden', !showHint);
                        const hintText = document.getElementById('draftMatchHintText');
                        if (hintText) hintText.innerText = `Có ${matchingDrafts} PO nháp chứa từ khóa — bấm để xem`;
                    }
                }

                // Update text
                if (countText) {
                    if (activeTabId === 'tab-drafts') {
                        countText.innerText = `Tìm thấy ${totalMatchesInActiveTab} đơn nháp phù hợp`;
                    } else {
                        countText.innerText = `Tìm thấy ${totalMatchesInActiveTab} đơn hàng phù hợp`;
                    }
                }

                // Sync URL query params silently
                try {
                    const url = new URL(window.location);
                    if (rawKeyword) {
                        url.searchParams.set('search', rawKeyword);
                    } else {
                        url.searchParams.delete('search');
                    }
                    if (selectedVendor) {
                        url.searchParams.set('vendor', selectedVendor);
                    } else {
                        url.searchParams.delete('vendor');
                    }
                    window.history.replaceState({}, '', url);
                } catch (e) {
                    // ignore
                }
            }

            window.clearSearchQueryOnly = function () {
                const input = document.getElementById('needsOrderingSearchInput');
                if (input) {
                    input.value = '';
                    filterNeedsOrdering();
                    input.focus();
                }
            };

            window.clearVendorFilterOnly = function () {
                const select = document.getElementById('needsOrderingVendorFilter');
                if (select) {
                    select.value = '';
                    filterNeedsOrdering();
                }
            };

            window.resetNeedsOrderingFilters = function () {
                const input = document.getElementById('needsOrderingSearchInput');
                const select = document.getElementById('needsOrderingVendorFilter');
                if (input) input.value = '';
                if (select) select.value = '';
                filterNeedsOrdering();
            };

            // Register event listeners
            let needsOrderingDebounceTimer = null;
            const searchInputEl = document.getElementById('needsOrderingSearchInput');
            if (searchInputEl) {
                searchInputEl.addEventListener('input', function () {
                    clearTimeout(needsOrderingDebounceTimer);
                    needsOrderingDebounceTimer = setTimeout(filterNeedsOrdering, 120);
                });
                searchInputEl.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') {
                        clearSearchQueryOnly();
                    }
                });
            }

            const clearSearchBtn = document.getElementById('clearNeedsOrderingSearchBtn');
            if (clearSearchBtn) {
                clearSearchBtn.addEventListener('click', clearSearchQueryOnly);
            }

            const vendorFilterSelect = document.getElementById('needsOrderingVendorFilter');
            if (vendorFilterSelect) {
                vendorFilterSelect.addEventListener('change', filterNeedsOrdering);
            }

            const resetFiltersBtn = document.getElementById('resetNeedsOrderingFiltersBtn');
            if (resetFiltersBtn) {
                resetFiltersBtn.addEventListener('click', resetNeedsOrderingFilters);
            }

            // Run search filter on page load if search params are present
            document.addEventListener('DOMContentLoaded', function () {
                filterNeedsOrdering();
            });
        </script>
        @include('purchasing.partials.keep-position')
    @endpush

    <style>
        [x-cloak] {
            display: none !important;
        }
        .so-row.hidden-by-search + .so-detail-row {
            display: none !important;
        }
        .vendor-section:has(.item-checkbox:checked) {
            border-color: #0d9488;
            ring: 2px;
            ring-color: #0d9488;
        }
        .draft-po-card.ring-2 {
            box-shadow: 0 0 0 2px #fbbf24;
        }
    </style>
@endsection
