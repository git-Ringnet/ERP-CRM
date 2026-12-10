@extends('layouts.app')

@section('title', 'Sửa đơn hàng')
@section('page-title', 'Sửa đơn hàng: ' . $sale->code)

@section('content')
<div class="bg-white rounded-lg shadow-sm">
    <form action="{{ route('sales.update', $sale->id) }}" method="POST" id="saleForm" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        @if ($errors->any())
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                <p class="font-semibold">Không thể cập nhật đơn hàng. Vui lòng kiểm tra:</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (session('error'))
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle mr-2 text-red-500"></i>
                    <span>{{ session('error') }}</span>
                </div>
            </div>
        @endif
        
        @php 
            $canEditApprovedPnl = auth()->user()->can('editApprovedPnl', $sale);
            $isLocked = ($sale->pl_status === 'approved' && !$canEditApprovedPnl) || $sale->isPendingApproval(); 
        @endphp
        
        @if($sale->isPendingApproval())
        <div class="p-4 mx-6 mt-6 bg-yellow-50 border border-yellow-200 rounded-lg flex items-start">
            <i class="fas fa-lock text-yellow-600 mt-1 mr-3"></i>
            <div class="text-sm text-yellow-800">
                <span class="font-bold">Đơn hàng đang chờ duyệt P&L:</span> Thông tin sản phẩm, chi phí và khách hàng đã bị khóa trong khi chờ phê duyệt P&L.
            </div>
        </div>
        @elseif($isLocked)
        <div class="p-4 mx-6 mt-6 bg-yellow-50 border border-yellow-200 rounded-lg flex items-start">
            <i class="fas fa-lock text-yellow-600 mt-1 mr-3"></i>
            <div class="text-sm text-yellow-800">
                <span class="font-bold">Đơn hàng đã được duyệt P&L:</span> Thông tin sản phẩm, chi phí và khách hàng đã bị khóa để đảm bảo tính nhất quán.
            </div>
        </div>
        @elseif($sale->pl_status === 'approved')
        <div class="p-4 mx-6 mt-6 bg-amber-50 border border-amber-200 rounded-lg flex items-start">
            <i class="fas fa-info-circle text-amber-600 mt-1 mr-3"></i>
            <div class="text-sm text-amber-800">
                <span class="font-bold">Đơn hàng đã được duyệt P&L:</span> Bạn đang chỉnh sửa đơn hàng đã duyệt P&L theo quyền được cấp trong Ma trận quyền.
            </div>
        </div>
        @endif

        <div class="p-4 sm:p-6 space-y-6">
            <!-- Basic Info -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Mã đơn hàng <span class="text-red-500">*</span>
                    </label>
                    <input type="text" name="code" value="{{ old('code', $sale->code) }}" required
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('code') border-red-500 @enderror">
                    @error('code')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @else
                        <p class="text-xs text-gray-500 mt-1">Có thể sửa mã đơn hàng nếu cần</p>
                    @enderror
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Loại đơn hàng <span class="text-red-500">*</span>
                    </label>
                    <select name="type" id="saleType" required onchange="toggleProjectSelect()"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                        <option value="retail" {{ old('type', $sale->type) == 'retail' ? 'selected' : '' }}>Bán lẻ</option>
                        <option value="project" {{ old('type', $sale->type) == 'project' ? 'selected' : '' }}>Bán theo dự án</option>
                    </select>
                    @if($isLocked) <input type="hidden" name="type" value="{{ $sale->type }}"> @endif
                </div>
            </div>

            <!-- PIC Section (Người phụ trách chính & Người phụ trách thứ 2) -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-slate-50/80 p-3.5 rounded-xl border border-slate-200">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        P.I.C chính (Người tạo đơn) <span class="text-red-500">*</span>
                    </label>
                    <div class="relative">
                        <input type="text" value="{{ $sale->user?->name ?? 'N/A' }} ({{ $sale->user?->email ?? '' }})" readonly
                               class="w-full border border-gray-200 rounded-lg px-3 py-2 bg-gray-100 text-gray-700 text-sm font-medium cursor-not-allowed">
                        <span class="absolute right-2.5 top-2.5 text-[10px] font-semibold text-blue-700 bg-blue-100 px-2 py-0.5 rounded-full">Chính</span>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">Người tạo đơn hàng ban đầu (không bị thay thế).</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1 flex items-center justify-between">
                        <span>Người phụ trách thứ 2 (P.I.C phụ)</span>
                        <span class="text-xs font-normal text-gray-400">Không bắt buộc</span>
                    </label>
                    <select name="secondary_user_id" id="secondary_user_id"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary select2">
                        <option value="">-- Để trống (Chỉ 1 người phụ trách) --</option>
                        @foreach($salesUsers as $u)
                            @if($u->id !== (int)$sale->user_id)
                                <option value="{{ $u->id }}" {{ (string)old('secondary_user_id', $sale->secondary_user_id) === (string)$u->id ? 'selected' : '' }}>
                                    {{ $u->name }} ({{ $u->email }})
                                </option>
                            @endif
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">Cả 2 người đều thấy và có quyền chỉnh sửa đơn hàng.</p>
                    @error('secondary_user_id') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            <!-- Project Selection (shown when type = project) -->
            <div id="projectSelectWrapper" class="{{ old('type', $sale->type) == 'project' ? '' : 'hidden' }}">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            <i class="fas fa-project-diagram text-purple-500 mr-1"></i>
                            Dự án chính
                        </label>
                        <select name="project_id" id="projectSelect" onchange="handleProjectSelection()"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500 select2">
                            <option value="">-- Chọn dự án chính --</option>
                            @if(isset($otherProjects) && $otherProjects->isNotEmpty())
                                <optgroup label="⭐ Dự án bạn phụ trách / có tham gia ({{ $userProjects->count() }})">
                                    @foreach($userProjects as $project)
                                        <option value="{{ $project->id }}" 
                                            data-customer-id="{{ $project->customer_id }}"
                                            data-deal-type="{{ $project->deal_type }}"
                                            data-secondary-manager-id="{{ $project->secondary_manager_id }}"
                                            data-customer-name="{{ $project->customer ? $project->customer->name . ($project->customer->code ? ' (' . $project->customer->code . ')' : '') : '' }}"
                                            data-eu-name="{{ $project->eu_name_en ?: ($project->eu_name_vi ?: ($project->eu_name_abbr ?: '')) }}"
                                            data-eu-tax="{{ $project->eu_tax_code ?: '' }}"
                                            data-eu-address="{{ $project->address ?: ($project->eu_province ?: '') }}"
                                            data-sn-numbers="{{ $project->sn_numbers ?: '' }}"
                                            data-note="{{ $project->note ?: '' }}"
                                            data-special-request="{{ $project->special_request_note ?: '' }}"
                                            {{ old('project_id', $sale->project_id) == $project->id ? 'selected' : '' }}>
                                            {{ $project->code }} - {{ $project->name }}{{ $project->customer ? ' [' . $project->customer->name . ']' : '' }}
                                        </option>
                                    @endforeach
                                </optgroup>
                                <optgroup label="📋 Tất cả dự án khác (Quyền Quản trị viên - {{ $otherProjects->count() }})">
                                    @foreach($otherProjects as $project)
                                        <option value="{{ $project->id }}" 
                                            data-customer-id="{{ $project->customer_id }}"
                                            data-deal-type="{{ $project->deal_type }}"
                                            data-secondary-manager-id="{{ $project->secondary_manager_id }}"
                                            data-customer-name="{{ $project->customer ? $project->customer->name . ($project->customer->code ? ' (' . $project->customer->code . ')' : '') : '' }}"
                                            data-eu-name="{{ $project->eu_name_en ?: ($project->eu_name_vi ?: ($project->eu_name_abbr ?: '')) }}"
                                            data-eu-tax="{{ $project->eu_tax_code ?: '' }}"
                                            data-eu-address="{{ $project->address ?: ($project->eu_province ?: '') }}"
                                            data-sn-numbers="{{ $project->sn_numbers ?: '' }}"
                                            data-note="{{ $project->note ?: '' }}"
                                            data-special-request="{{ $project->special_request_note ?: '' }}"
                                            {{ old('project_id', $sale->project_id) == $project->id ? 'selected' : '' }}>
                                            {{ $project->code }} - {{ $project->name }}{{ $project->customer ? ' [' . $project->customer->name . ']' : '' }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @else
                                @foreach($projects as $project)
                                    <option value="{{ $project->id }}" 
                                        data-customer-id="{{ $project->customer_id }}"
                                        data-deal-type="{{ $project->deal_type }}"
                                        data-secondary-manager-id="{{ $project->secondary_manager_id }}"
                                        data-customer-name="{{ $project->customer ? $project->customer->name . ($project->customer->code ? ' (' . $project->customer->code . ')' : '') : '' }}"
                                        data-eu-name="{{ $project->eu_name_en ?: ($project->eu_name_vi ?: ($project->eu_name_abbr ?: '')) }}"
                                        data-eu-tax="{{ $project->eu_tax_code ?: '' }}"
                                        data-eu-address="{{ $project->address ?: ($project->eu_province ?: '') }}"
                                        data-sn-numbers="{{ $project->sn_numbers ?: '' }}"
                                        data-note="{{ $project->note ?: '' }}"
                                        data-special-request="{{ $project->special_request_note ?: '' }}"
                                        {{ old('project_id', $sale->project_id) == $project->id ? 'selected' : '' }}>
                                        {{ $project->code }} - {{ $project->name }}{{ $project->customer ? ' [' . $project->customer->name . ']' : '' }}
                                    </option>
                                @endforeach
                            @endif
                        </select>
                        <div id="projectNotePreview" class="{{ ($sale->project && ($sale->project->sn_numbers || $sale->project->note || $sale->project->special_request_note)) ? '' : 'hidden' }} mt-2 bg-purple-50/80 border border-purple-200 rounded-lg p-2.5 text-xs">
                            <div class="font-bold text-purple-900 flex items-center gap-1 mb-1">
                                <i class="fas fa-info-circle text-purple-600"></i> Ghi chú từ Dự án:
                            </div>
                            <div id="projectSnPreviewText" class="{{ ($sale->project && $sale->project->sn_numbers) ? '' : 'hidden' }} font-mono font-bold text-amber-800 bg-amber-50 px-2 py-0.5 rounded border border-amber-200 inline-block mb-1">
                                S/N Trade Up: <span id="projectSnPreviewVal">{{ $sale->project?->sn_numbers }}</span>
                            </div>
                            <div id="projectNotePreviewText" class="{{ ($sale->project && $sale->project->note) ? '' : 'hidden' }} text-gray-700 whitespace-pre-line mb-1">
                                <span class="font-semibold text-gray-800">Note:</span> <span id="projectNotePreviewVal">{{ $sale->project?->note }}</span>
                            </div>
                            <div id="projectSpecialReqPreviewText" class="{{ ($sale->project && $sale->project->special_request_note) ? '' : 'hidden' }} text-blue-700 whitespace-pre-line">
                                <span class="font-semibold">Yêu cầu thêm:</span> <span id="projectSpecialReqPreviewVal">{{ $sale->project?->special_request_note }}</span>
                            </div>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">
                            <a href="{{ route('projects.create') }}" class="text-purple-600 hover:underline">
                                <i class="fas fa-plus mr-1"></i>Tạo dự án mới
                            </a>
                        </p>
                    </div>
                </div>
            </div>

            @include('sales.partials.deal-classification', ['isLocked' => $isLocked])

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Khách hàng <span class="text-red-500">*</span>
                    </label>
                    @php
                        $oldCustomerId = old('customer_id', $sale->customer_id);
                    @endphp
                    <select name="customer_id" id="customer_id" required {{ $isLocked ? 'disabled' : '' }}
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('customer_id') border-red-500 @enderror {{ $isLocked ? 'bg-gray-100' : '' }}">
                        <option value="">Chọn khách hàng</option>
                        @foreach($customers as $customer)
                            <option value="{{ $customer->id }}" 
                                    data-tax-code="{{ $customer->tax_code }}" data-name-en="{{ $customer->name_en }}" data-pos-id="{{ $customer->pos_id }}" 
                                    data-abv-name="{{ $customer->abv_name }}"
                                    data-debt-days="{{ $customer->debt_days }}"
                                    data-payment-terms="{{ json_encode($customer->payment_terms) }}"
                                    {{ $oldCustomerId == $customer->id ? 'selected' : '' }}>
                                {{ $customer->name }}{{ $customer->code ? ' (' . $customer->code . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @if($isLocked) <input type="hidden" name="customer_id" value="{{ $sale->customer_id }}"> @endif
                    @error('customer_id')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                    {{-- Thông tin SI bắt buộc: tên tiếng Anh + POS-ID (đồng bộ về danh mục Khách hàng, ĐKDA và Đặt hàng) --}}
                    <div class="grid grid-cols-2 gap-2 mt-2">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-0.5">Tên tiếng Anh SI <span class="text-red-500">*</span></label>
                            <input type="text" name="si_name_en" id="si_name_en" value="{{ old('si_name_en', $sale->si_name_en ?: $sale->customer?->name_en) }}" required maxlength="255"
                                   class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-primary @error('si_name_en') border-red-500 @enderror"
                                   placeholder="English name của Partner/SI" {{ $isLocked ? 'readonly' : '' }}>
                            @error('si_name_en') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-0.5">POS-ID <span class="text-red-500">*</span></label>
                            <input type="text" name="si_pos_id" id="si_pos_id" value="{{ old('si_pos_id', $sale->si_pos_id ?: $sale->customer?->pos_id) }}" required maxlength="100"
                                   class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-primary @error('si_pos_id') border-red-500 @enderror"
                                   placeholder="Đối tác mới nhập: New Partner" {{ $isLocked ? 'readonly' : '' }}>
                            @error('si_pos_id') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <p class="text-[11px] text-gray-500 mt-1"><i class="fas fa-sync-alt mr-0.5"></i> Tự lấy từ danh mục Khách hàng; nếu sửa sẽ cập nhật lại danh mục khi lưu đơn.</p>
                </div>

                <div>
                    <div class="flex justify-between items-center mb-1 gap-1 whitespace-nowrap overflow-hidden">
                        <label class="text-sm font-medium text-gray-700 truncate">
                            Người phụ trách (P.I.C) <span class="text-red-500">*</span>
                        </label>
                        @if(!$isLocked)
                        <button type="button" id="btn-quick-add-contact" class="text-xs text-blue-600 hover:text-blue-800 font-medium whitespace-nowrap flex-shrink-0 hidden">
                            <i class="fas fa-plus mr-1"></i>Thêm mới
                        </button>
                        @endif
                    </div>
                    <select name="contact_id" id="contact_id" required {{ $isLocked ? 'disabled' : '' }}
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('contact_id') border-red-500 @enderror {{ $isLocked ? 'bg-gray-100' : '' }}">
                        <option value="">Chọn người phụ trách</option>
                    </select>
                    @if($isLocked) <input type="hidden" name="contact_id" value="{{ $sale->contact_id }}"> @endif
                    @error('contact_id')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror

                    <div id="pic_details" class="hidden mt-2 p-2 bg-slate-50 border border-slate-100 rounded-lg text-xs text-gray-600 space-y-1">
                        <p class="font-medium text-gray-700 mb-1"><span id="pic_name"></span></p>
                        <p><i class="fas fa-envelope text-gray-400 mr-1.5 w-4"></i><span id="pic_email"></span></p>
                        <p><i class="fas fa-phone text-gray-400 mr-1.5 w-4"></i><span id="pic_phone"></span></p>
                        <p><i class="fas fa-briefcase text-gray-400 mr-1.5 w-4"></i><span id="pic_position"></span></p>
                    </div>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Ngày tạo <span class="text-red-500">*</span>
                    </label>
                    <input type="date" name="date" value="{{ old('date', $sale->date->format('Y-m-d')) }}" required
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Địa chỉ giao hàng</label>
                    <textarea name="delivery_address" rows="2"
                              class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">{{ old('delivery_address', $sale->delivery_address) }}</textarea>
                </div>
                <div>
                    {{-- Status removed from edit per request --}}
                </div>
            </div>

            <!-- End-User (EU) Info -->
            <div class="bg-indigo-50/50 rounded-xl p-4 border border-indigo-100">
                <div class="flex items-center justify-between mb-2">
                    <label class="text-sm font-bold text-indigo-900 flex items-center gap-1.5">
                        <i class="fas fa-building text-indigo-600"></i>
                        Thông tin Khách hàng cuối (End-User / EU)
                    </label>
                    <span class="text-xs text-indigo-600 bg-indigo-100/70 px-2 py-0.5 rounded font-medium">
                        Áp dụng cho mọi đơn hàng & tự động lấy khi tạo Yêu cầu đặt hàng (PR)
                    </span>
                </div>
                @php
                    $initEuName = old('eu_name', $sale->eu_name ?: ($sale->project ? ($sale->project->eu_name_en ?: ($sale->project->eu_name_vi ?: ($sale->project->eu_name_abbr ?: ''))) : ''));
                    $initEuTax = old('eu_tax_code', $sale->eu_tax_code ?: ($sale->project?->eu_tax_code ?: ''));
                    $initEuAddress = old('eu_address', $sale->eu_address ?: ($sale->project ? ($sale->project->address ?: ($sale->project->eu_province ?: '')) : ''));
                @endphp
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Tên End-User (EU Name) <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="eu_name" id="sale_eu_name" value="{{ $initEuName }}" required
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400 bg-white"
                               placeholder="VD: CÔNG TY TNHH ABC">
                        @error('eu_name') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Mã số thuế End-User (MST) <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="eu_tax_code" id="sale_eu_tax_code" value="{{ $initEuTax }}" required
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400 bg-white"
                               placeholder="VD: 0312345678">
                        @error('eu_tax_code') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Địa chỉ End-User <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="eu_address" id="sale_eu_address" value="{{ $initEuAddress }}" required
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400 bg-white"
                               placeholder="VD: Quận 1, TP. Hồ Chí Minh">
                        @error('eu_address') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <!-- Currency Selection -->
            <div class="border-t pt-4">
                <h4 class="text-lg font-medium text-gray-900 mb-3">
                    <i class="fas fa-money-bill-wave text-green-500 mr-2"></i>Tiền tệ giao dịch
                </h4>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Loại tiền tệ</label>
                        <select name="currency_id" id="currencySelect" onchange="onCurrencyChange()" {{ $isLocked ? 'disabled' : '' }}
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary {{ $isLocked ? 'bg-gray-100' : '' }}">
                            @foreach($currencies as $currency)
                                <option value="{{ $currency->id }}"
                                    data-is-base="{{ $currency->is_base ? '1' : '0' }}"
                                    data-code="{{ $currency->code }}"
                                    data-symbol="{{ $currency->symbol }}"
                                    {{ old('currency_id', $sale->currency_id ?? $baseCurrencyId) == $currency->id ? 'selected' : '' }}>
                                    {{ $currency->code }} - {{ $currency->name_vi }}
                                </option>
                            @endforeach
                        </select>
                        @if($isLocked) <input type="hidden" name="currency_id" value="{{ $sale->currency_id }}"> @endif
                    </div>
                    <div id="exchangeRateGroup" class="{{ ($sale->currency_id && $sale->currency_id != $baseCurrencyId) ? '' : 'hidden' }}">
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            Tỷ giá (1 ngoại tệ = ? VND)
                            <span id="rateSource" class="text-xs text-blue-500 ml-1"></span>
                        </label>
                        <input type="number" name="exchange_rate" id="exchangeRateInput" step="0.000001" min="0"
                            value="{{ old('exchange_rate', $sale->exchange_rate ? floatval($sale->exchange_rate) : 1) }}"
                            onchange="calculateTotal()" {{ $isLocked ? 'readonly' : '' }}
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary {{ $isLocked ? 'bg-gray-100' : '' }}">
                        <p class="text-xs text-gray-500 mt-1" id="rateHint">Tỷ giá từ lúc tạo đơn</p>
                    </div>
                    <div id="dualPricePlaceholder" class="hidden">
                        <!-- Removed dualPriceGroup as per user request -->
                    </div>
                </div>
            </div>

            <!-- Payment terms type and Milestones Editor -->
            @php
                $currentUser = auth()->user();
                $canCustomizePaymentTerms = $currentUser && (
                    $currentUser->hasRole('super_admin') || 
                    $currentUser->hasRole('admin') || 
                    $currentUser->hasRole('director') || 
                    $currentUser->hasRole('accountant')
                );
            @endphp
            <script>
                // Sales may tailor milestones for the negotiated contract; the server
                // still enforces the one-billion post-delivery safeguard.
                window.canCustomizePaymentTerms = true;
            </script>
            <div class="border-t pt-4 mb-4">
                <div class="bg-gray-50 border border-gray-200 rounded-xl p-4">
                    <h4 class="text-sm font-semibold text-gray-800 mb-3 flex items-center justify-between">
                        <span class="flex items-center"><i class="fas fa-file-invoice-dollar text-primary mr-2"></i> Lộ trình thanh toán chi tiết</span>
                        <span class="text-xs font-normal text-amber-700 bg-amber-50 px-2 py-0.5 rounded border border-amber-200"><i class="fas fa-info-circle mr-1"></i>Chọn theo Điều khoản mẫu quy định</span>
                    </h4>
                    
                    <input type="hidden" name="payment_term_type" id="payment_term_type" value="{{ $sale->payment_term_type }}">
                    <div class="mb-3 rounded-lg border border-amber-200 bg-amber-50 p-3">
                        <label class="flex items-center gap-2 text-sm font-medium text-amber-900">
                            <input type="hidden" name="has_bank_guarantee" value="0">
                            <input type="checkbox" name="has_bank_guarantee" value="1" {{ old('has_bank_guarantee', $sale->has_bank_guarantee) ? 'checked' : '' }}>
                            Có bảo lãnh thanh toán (Bank Guarantee)
                        </label>
                        <input type="text" name="bank_guarantee_note" value="{{ old('bank_guarantee_note', $sale->bank_guarantee_note) }}" maxlength="1000"
                               class="mt-2 w-full rounded border border-amber-200 px-3 py-2 text-sm" placeholder="Ghi chú/số bảo lãnh (nếu có)">
                    </div>
                    <div class="grid grid-cols-1 gap-4 mb-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Điều khoản thanh toán</label>
                            <select id="milestonePresetSelect"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
                                <option value="">-- Chọn điều khoản thanh toán --</option>
                                <option value="customer_default">Mặc định theo khách hàng</option>
                                @foreach($paymentTemplates as $tpl)
                                    <option value="template_{{ $tpl->id }}" data-items="{{ json_encode($tpl->items) }}" data-code="{{ $tpl->code }}">{{ $tpl->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div id="bodExceptionFileInput" class="hidden mt-3">
                        <label class="block text-xs font-medium text-red-700 mb-1">
                            <i class="fas fa-exclamation-triangle"></i> Tệp phê duyệt của BOD (Có thể tải lên tệp mới)
                        </label>
                        @if($sale->payment_exception_file)
                            <div class="mb-1 text-xs text-green-700 flex items-center">
                                <i class="fas fa-check-circle mr-1"></i> Đã có tệp đính kèm: 
                                <a href="{{ asset('storage/' . $sale->payment_exception_file) }}" target="_blank" class="underline ml-1 font-medium">Xem tệp</a>
                            </div>
                        @endif
                        <input type="file" name="payment_exception_file" class="w-full text-sm file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-red-50 file:text-red-700 hover:file:bg-red-100">
                    </div>

                    <datalist id="milestone-names">
                        <option value="Đợt 1">
                        <option value="Đợt 2">
                        <option value="Đợt 3">
                        <option value="Đặt cọc (Deposit)">
                        <option value="Thanh toán cuối (Final Payment)">
                    </datalist>

                    <div id="milestonesTableContainer" class="hidden mt-3">
                        <div class="overflow-x-auto pb-2">
                            <table class="w-full text-left border-collapse min-w-[1000px]">
                                <thead>
                                    <tr class="bg-gray-100 text-xs font-semibold text-gray-600 border-b border-gray-200">
                                        <th class="p-2 min-w-[220px] text-sm">Tên đợt thanh toán</th>
                                        <th class="p-2 min-w-[90px] text-sm">Tỷ lệ (%)</th>
                                        <th class="p-2 min-w-[160px] text-sm" title="Nhập % hoặc số tiền, ô còn lại tự tính">Số tiền (₫)</th>
                                        <th class="p-2 min-w-[180px] text-sm">Thời điểm thanh toán</th>
                                        <th class="p-2 min-w-[160px] text-sm">Giai đoạn kiểm soát</th>
                                        <th class="p-2 min-w-[140px] text-sm">Chứng từ bắt buộc</th>
                                        <th class="p-2 min-w-[100px] text-sm">Hạn (ngày)</th>
                                        <th class="p-2 w-12 text-center text-sm">Xóa</th>
                                    </tr>
                                </thead>
                                <tbody id="milestoneList" class="divide-y divide-gray-100">
                                    <!-- Dynamic rows -->
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="flex justify-between items-center mt-3 pt-3 border-t border-gray-200">
                            <button type="button" onclick="addManualPaymentMilestone()"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-primary-dark">
                                <i class="fas fa-plus"></i> Thêm đợt thanh toán
                            </button>
                            <span id="milestonePercentSumIndicator" class="text-sm font-semibold text-gray-700">Tổng tỷ lệ: 0%</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Products Section -->
            @php
                $isForeign = $sale->currency && !$sale->currency->is_base;
                $decimals = $isForeign ? ($sale->currency->decimal_places ?? 2) : 0;
            @endphp
            <div class="border-t pt-4">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-medium text-gray-900">Chi tiết sản phẩm</h4>
                </div>
                
                <!-- Product List Header (Desktop) -->
                <div class="hidden md:grid grid-cols-12 gap-3 px-4 py-2 bg-gray-100 border border-gray-200 rounded-t-lg font-bold text-gray-700">
                    <div class="md:col-span-3 product-name-header">Sản phẩm <span class="text-red-500">*</span></div>
                    <div class="md:col-span-1">Số lượng <span class="text-red-500">*</span></div>
                    <div class="md:col-span-2">Đơn giá (<span class="currency-symbol">{{ $sale->currency ? ($sale->currency->symbol ?? $sale->currency->code) : '₫' }}</span>) <span class="text-red-500">*</span></div>
                    <div class="md:col-span-1 text-center">VAT (%)</div>
                    <div class="md:col-span-1">Bảo hành</div>
                    <div class="md:col-span-1 text-center product-tax-header">Thuế nhà thầu</div>
                    <div class="md:col-span-1 text-center product-cloud-tax-header hidden">Thuế cloud</div>
                    <div class="md:col-span-2 text-right">Thành tiền (gồm VAT)</div>
                    <div class="md:col-span-1 text-center"><i class="fas fa-cog"></i></div>
                </div>

                <div id="productList" class="space-y-0 border-x border-b border-gray-200 rounded-b-lg">
                    @foreach($sale->items as $index => $item)
                    <div class="product-item {{ $index % 2 == 0 ? 'bg-white' : 'bg-gray-50' }} p-4 border-b last:border-b-0 border-gray-100" data-index="{{ $index }}">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-3 product-name-col">
                                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Sản phẩm <span class="text-red-500">*</span></label>
                                <div class="searchable-select product-searchable {{ $isLocked ? 'pointer-events-none opacity-80' : '' }}" data-index="{{ $index }}" data-ajax-url="{{ route('api.products.search') }}">
                                    <input type="text" class="searchable-input w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary {{ $isLocked ? 'bg-gray-100' : '' }}" 
                                           placeholder="Gõ để tìm sản phẩm..." autocomplete="off"
                                           value="{{ $item->product?->code }}" {{ $isLocked ? 'readonly' : '' }}>
                                    <input type="hidden" name="products[{{ $index }}][product_id]" required class="product-id-input" value="{{ $item->product_id }}">
                                    @if(!$isLocked)
                                    <div class="searchable-dropdown hidden absolute z-50 w-full bg-white border border-gray-300 rounded-b-lg max-h-48 overflow-y-auto shadow-lg"></div>
                                    @endif
                                    <input type="hidden" name="products[{{ $index }}][is_from_stock]" value="{{ $item->is_from_stock ? '1' : '0' }}" class="is-from-stock-input">
                                    @if($item->is_from_stock)
                                    <div class="mt-1 flex items-center is-from-stock-badge">
                                        <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">
                                            <i class="fas fa-warehouse text-emerald-600"></i> Hàng sẵn trong kho
                                        </span>
                                    </div>
                                    @endif
                                </div>
                                @if(!$isLocked)
                                <input type="hidden" name="products[{{ $index }}][new_name]" class="new-name-input">
                                <input type="hidden" name="products[{{ $index }}][new_code]" class="new-code-input">
                                <input type="hidden" name="products[{{ $index }}][new_unit]" class="new-unit-input" value="Cái">
                                @endif
                                <input type="text" name="products[{{ $index }}][invoice_description]" maxlength="2000"
                                       value="{{ old("products.{$index}.invoice_description", $item->custom_fields['invoice_description'] ?? '') }}"
                                       placeholder="Nội dung xuất hóa đơn (tùy chọn, giống mô tả trên Báo giá)" class="w-full mt-1.5 border border-dashed border-gray-300 rounded-lg px-2.5 py-1 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-primary invoice-desc-input {{ $isLocked ? 'bg-gray-100' : '' }}" {{ $isLocked ? 'readonly' : '' }}>
                                @include('sales.partials.product-source-hint', [
                                    'isNew' => !$item->product_id,
                                    'description' => $item->product->description ?? null,
                                ])
                            </div>
                            <div class="md:col-span-1">
                                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Số lượng <span class="text-red-500">*</span></label>
                                <input type="number" name="products[{{ $index }}][quantity]" min="1" value="{{ $item->quantity }}" required
                                       onchange="calculateRowTotal({{ $index }})" {{ $isLocked ? 'readonly' : '' }}
                                       class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary quantity-input {{ $isLocked ? 'bg-gray-100' : '' }}">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Đơn giá <span class="text-red-500">*</span></label>
                                <input type="text" name="products[{{ $index }}][price]" min="0" value="{{ number_format($item->price, $decimals, '.', ',') }}" required
                                       onchange="calculateRowTotal({{ $index }})" {{ $isLocked ? 'readonly' : '' }}
                                       class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary price-input {{ $isLocked ? 'bg-gray-100' : '' }}">
                                <small class="block text-xs text-gray-500 mt-1 base-price-reference"></small>
                            </div>
                            <div class="md:col-span-1">
                                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">VAT (%)</label>
                                <select name="products[{{ $index }}][vat]"
                                        onchange="handleVatChange(this)"
                                        {{ $isLocked ? 'disabled' : '' }}
                                        class="w-full border border-gray-300 rounded-lg px-2 py-2 focus:outline-none focus:ring-2 focus:ring-primary vat-input {{ $isLocked ? 'bg-gray-100' : '' }}">
                                    @php
                                        $vatVal = isset($item->vat) ? (float)$item->vat : 8;
                                    @endphp
                                    <option value="-1" {{ $vatVal == -1 ? 'selected' : '' }}>KCT</option>
                                    <option value="0" {{ $vatVal == 0 ? 'selected' : '' }}>0%</option>
                                    <option value="5" {{ $vatVal == 5 ? 'selected' : '' }}>5%</option>
                                    <option value="8" {{ $vatVal == 8 ? 'selected' : '' }}>8%</option>
                                    <option value="10" {{ $vatVal == 10 ? 'selected' : '' }}>10%</option>
                                    @if(!in_array($vatVal, [-1, 0, 5, 8, 10]))
                                        <option value="{{ $vatVal }}" selected>{{ $vatVal }}%</option>
                                    @endif
                                    <option value="custom">Khác...</option>
                                </select>
                            </div>
                            <div class="md:col-span-1">
                                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Bảo hành</label>
                                <input type="number" name="products[{{ $index }}][warranty_months]" min="0" max="120" value="{{ $item->warranty_months }}"
                                       class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary warranty-input {{ $isLocked ? 'bg-gray-100' : '' }}"
                                       placeholder="0" {{ $isLocked ? 'readonly' : '' }}>
                            </div>
                            <div class="md:col-span-1 text-center product-tax-col">
                                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Thuế nhà thầu</label>
                                <input type="hidden" name="products[{{ $index }}][contractor_tax_enabled]" value="0">
                                <input type="checkbox" name="products[{{ $index }}][contractor_tax_enabled]" value="1"
                                       class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 contractor-tax-checkbox"
                                       {{ $item->contractor_tax_enabled ? 'checked' : '' }}
                                       {{ $isLocked ? 'disabled' : '' }}>
                            </div>
                            <div class="md:col-span-1 text-center product-cloud-tax-col hidden">
                                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Thuế cloud</label>
                                <input type="hidden" name="products[{{ $index }}][cloud_tax_enabled]" value="0">
                                <input type="checkbox" name="products[{{ $index }}][cloud_tax_enabled]" value="1"
                                       class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 cloud-tax-checkbox"
                                       {{ $item->cloud_tax_enabled ? 'checked' : '' }}
                                       {{ $isLocked ? 'disabled' : '' }}>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Thành tiền (gồm VAT)</label>
                                <input type="text" readonly value="{{ number_format($item->total, $decimals, '.', ',') }}"
                                       class="w-full border border-gray-200 bg-gray-100 rounded-lg px-3 py-2 row-total text-right font-medium">
                            </div>
                            <div class="md:col-span-1 flex items-end md:items-center">
                                @if(!$isLocked)
                                <button type="button" onclick="removeProductRow(this)" 
                                        class="w-full px-3 py-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200 transition-colors">
                                    <i class="fas fa-trash"></i>
                                </button>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>

                @if(!$isLocked)
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button type="button" onclick="addProductRow()" 
                            class="inline-flex items-center px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors">
                        <i class="fas fa-plus mr-2"></i> Thêm sản phẩm
                    </button>
                    <button type="button" onclick="openEditStockPickerModal()" 
                            class="inline-flex items-center px-4 py-2 bg-emerald-600 text-white font-bold rounded-lg hover:bg-emerald-700 transition-colors shadow-xs">
                        <i class="fas fa-boxes-stacked mr-2"></i> Chọn hàng có sẵn trong kho / Hàng đang giữ
                    </button>
                </div>
                @endif
            </div>

            {{-- Expenses Section — Flexible P/L Cost Entry --}}
            @php
                $expenseData = $sale->expenses
                    ->unique('type')
                    ->values()
                    ->map(fn($e) => [
                        'type' => $e->type,
                        'input_mode' => $e->input_mode ?? 'fixed',
                        'percent_value' => $e->percent_value,
                        'amount' => $e->amount,
                        'description' => $e->description ?? '',
                    ])->toArray();
                // Không tự động load expenses mặc định nếu rỗng - cho phép user xóa hết
            @endphp
            @include('sales.partials.expense-section', [
                'expenses' => $expenseData,
                'currencySymbol' => $sale->currency ? ($sale->currency->symbol ?? $sale->currency->code) : '₫',
                'isLocked' => $isLocked,
            ])
            <div class="border-t pt-4">
                <div class="space-y-3 max-w-md ml-auto">
                    <div class="flex justify-between items-center">
                        <label class="text-sm font-medium text-gray-700">Tổng tiền hàng (chưa VAT) (<span class="currency-symbol">₫</span>)</label>
                        <input type="text" id="subtotal" readonly value="{{ number_format($sale->subtotal, 0, '.', ',') }}"
                               class="w-48 text-right border border-gray-200 bg-gray-100 rounded-lg px-3 py-2">
                    </div>
                    <div class="flex justify-between items-center">
                        <label class="text-sm font-medium text-gray-700">Tổng tiền hàng (đã gồm VAT) (<span class="currency-symbol">₫</span>)</label>
                        <input type="text" id="subtotalWithVat" readonly value=""
                               class="w-48 text-right border border-gray-200 bg-gray-100 rounded-lg px-3 py-2">
                    </div>
                    <div class="flex justify-between items-center">
                        <label class="text-sm font-medium text-gray-700">Chiết khấu (%)</label>
                        <div class="flex gap-2 items-center">
                            <input type="number" name="discount" id="discount" value="{{ old('discount', $sale->discount ? (int)$sale->discount : '') }}" min="0" max="100" step="1"
                                   oninput="this.value = this.value.replace(/[^0-9]/g, '')" onchange="calculateTotal()"
                                   class="w-16 text-center border border-gray-300 rounded-lg px-2 py-2 focus:outline-none focus:ring-2 focus:ring-primary {{ $isLocked ? 'bg-gray-100' : '' }}"
                                   placeholder="0" {{ $isLocked ? 'readonly' : '' }}>
                            <input type="text" id="discountAmount" readonly
                                   class="w-32 text-right border border-gray-200 bg-gray-100 rounded-lg px-3 py-2 text-red-600">
                        </div>
                    </div>
                    <div class="flex justify-between items-center">
                        <label class="text-sm font-medium text-gray-700">Thuế VAT</label>
                        <input type="hidden" name="vat" id="vat" value="0">
                        <input type="text" id="vatAmount" readonly
                               class="w-48 text-right border border-gray-200 bg-gray-100 rounded-lg px-3 py-2 text-blue-600">
                    </div>
                    <div class="flex justify-between items-center pt-2 border-t">
                        <label class="text-base font-bold text-gray-900">Tổng cộng (gồm VAT & CK) (<span class="currency-symbol">₫</span>)</label>
                        <div class="text-right">
                            <input type="text" id="total" readonly value="{{ number_format($isForeign ? ($sale->total_foreign ?? ($sale->total / ($sale->exchange_rate ?: 1))) : $sale->total, $decimals, '.', ',') }}"
                                   class="w-48 text-right border border-gray-200 bg-primary/10 rounded-lg px-3 py-2 font-bold text-lg text-primary">
                            <small id="totalVndReference" class="block text-xs text-gray-500 mt-1"></small>
                        </div>
                    </div>
                </div>
            </div>


            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Mô tả điều khoản thanh toán</label>
                    <textarea name="payment_term" rows="2" placeholder="VD: Tạm ứng 30%..., thanh toán 70%..."
                              class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">{{ old('payment_term', $sale->payment_term) }}</textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Ghi chú</label>
                    <textarea name="note" rows="2"
                              class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">{{ old('note', $sale->note) }}</textarea>
                </div>
            </div>





        </div>

        <!-- Validation Error Message -->
        <div id="validationErrors" class="hidden px-4 sm:px-6 py-3 bg-red-50 border-t border-red-200">
            <div class="flex items-start">
                <i class="fas fa-exclamation-circle text-red-500 mt-0.5 mr-2"></i>
                <div>
                    <p class="text-sm font-medium text-red-800">Vui lòng điền đầy đủ các trường bắt buộc:</p>
                    <ul id="errorList" class="mt-1 text-sm text-red-700 list-disc list-inside"></ul>
                </div>
            </div>
        </div>

        </div>

        <!-- Actions -->
        <div class="px-4 sm:px-6 py-4 bg-gray-50 border-t flex flex-col sm:flex-row gap-2 justify-end">
            <a href="{{ route('sales.index') }}" 
               class="inline-flex items-center justify-center px-4 py-2 bg-gray-300 text-gray-700 rounded-lg hover:bg-gray-400 transition-colors">
                <i class="fas fa-times mr-2"></i> Hủy
            </a>
            <button type="button" onclick="validateAndSubmit()"
                    class="inline-flex items-center justify-center px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark transition-colors">
                <i class="fas fa-save mr-2"></i> Cập nhật
        </div>
    </form>
</div>

<!-- Quick Add Customer Modal -->
<div id="addCustomerModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <!-- Overlay -->
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" id="modalOverlay"></div>

        <!-- Trick to center the modal contents -->
        <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

        <!-- Modal panel -->
        <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full">
            <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4 max-h-[80vh] overflow-y-auto">
                <div class="flex justify-between items-center border-b pb-3 mb-4">
                    <h3 class="text-lg leading-6 font-semibold text-gray-900" id="modal-title">
                        <i class="fas fa-user-plus text-blue-500 mr-2"></i> Thêm khách hàng nhanh
                    </h3>
                    <button type="button" id="closeCustomerModal" class="text-gray-400 hover:text-gray-500 focus:outline-none">
                        <i class="fas fa-times text-lg"></i>
                    </button>
                </div>
                
                <!-- Validation Error Message Block -->
                <div id="modalErrors" class="hidden p-3 mb-4 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg"></div>

                <form id="customerModalForm" class="space-y-4">
                    @csrf
                    <!-- MST with lookup -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            Mã số thuế (MST) <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                            <input type="text" name="tax_code" required
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 pr-10 text-sm focus:outline-none focus:ring-2 focus:ring-primary"
                                   placeholder="Nhập MST để tra cứu...">
                            <button type="button" id="btn-modal-search-tax"
                                    class="absolute right-0 top-0 h-full px-3 text-gray-400 hover:text-primary transition-colors focus:outline-none"
                                    title="Tra cứu thông tin doanh nghiệp từ MST">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            Tên khách hàng/Công ty <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="name" required
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"
                               placeholder="Nhập tên khách hàng...">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Tên viết tắt <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="abv_name" required
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"
                                   placeholder="VD: ADG, IIJ...">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Email công ty
                            </label>
                            <input type="email" name="email"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"
                                   placeholder="email@company.com">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Số điện thoại công ty
                            </label>
                            <input type="text" name="phone"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"
                                   placeholder="0123456789">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Địa chỉ
                            </label>
                            <input type="text" name="address"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"
                                   placeholder="Nhập địa chỉ...">
                        </div>
                    </div>

                    <!-- Dynamic Contacts Section -->
                    <div class="border-t pt-3 mt-4">
                        <div class="flex justify-between items-center mb-3">
                            <h4 class="text-sm font-semibold text-gray-900">
                                <i class="fas fa-users text-blue-500 mr-1.5"></i> Danh sách người liên hệ <span class="text-red-500">*</span>
                            </h4>
                            <button type="button" id="modalAddContactBtn"
                                    class="inline-flex items-center px-2.5 py-1 border border-transparent text-xs font-medium rounded bg-blue-600 hover:bg-blue-700 text-white focus:outline-none transition-colors">
                                <i class="fas fa-plus mr-1"></i> Thêm người liên hệ
                            </button>
                        </div>
                        <div id="modalContactsContainer" class="space-y-3">
                            <!-- First contact card (always present) -->
                            <div class="modal-contact-card p-3 border border-gray-200 rounded-lg bg-gray-50/50" data-contact-index="0">
                                <div class="flex justify-between items-center mb-2">
                                    <span class="text-xs font-bold text-gray-500 uppercase contact-label">Người liên hệ #1</span>
                                    <div class="flex items-center gap-3">
                                        <label class="flex items-center cursor-pointer">
                                            <input type="radio" name="modal_primary_contact" value="0" checked class="form-radio text-primary h-3.5 w-3.5">
                                            <span class="ml-1.5 text-xs text-gray-600">Liên hệ chính</span>
                                        </label>
                                        <button type="button" class="btn-remove-modal-contact text-red-400 hover:text-red-600 transition-colors hidden">
                                            <i class="fas fa-trash text-xs"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 mb-1">Họ & Tên <span class="text-red-500">*</span></label>
                                        <input type="text" class="contact-name w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-primary" placeholder="Nhập họ tên...">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 mb-1">Chức vụ <span class="text-red-500">*</span></label>
                                        <input type="text" class="contact-position w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-primary" placeholder="VD: Giám đốc...">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 mb-1">Số điện thoại <span class="text-red-500">*</span></label>
                                        <input type="text" class="contact-phone w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-primary" placeholder="Nhập SĐT...">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 mb-1">Email <span class="text-red-500">*</span></label>
                                        <input type="email" class="contact-email w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-primary" placeholder="email@example.com">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse gap-2">
                <button type="button" id="saveCustomerBtn"
                        class="w-full inline-flex justify-center rounded-lg border border-transparent shadow-sm px-4 py-2 bg-blue-600 text-base font-medium text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:w-auto sm:text-sm">
                    <i class="fas fa-save mr-1.5 mt-0.5"></i> Lưu
                </button>
                <button type="button" id="cancelCustomerBtn"
                        class="mt-3 w-full inline-flex justify-center rounded-lg border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:mt-0 sm:w-auto sm:text-sm">
                    Hủy
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Quick Add Single Contact Modal -->
<div id="addSingleContactModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" id="singleContactModalOverlay"></div>
        <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
        <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
            <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                <div class="flex justify-between items-center border-b pb-3 mb-4">
                    <h3 class="text-lg leading-6 font-semibold text-gray-900">
                        <i class="fas fa-user-plus text-blue-500 mr-2"></i> Thêm người phụ trách mới
                    </h3>
                    <button type="button" id="closeSingleContactModal" class="text-gray-400 hover:text-gray-500 focus:outline-none">
                        <i class="fas fa-times text-lg"></i>
                    </button>
                </div>
                
                <div id="singleContactModalErrors" class="hidden p-3 mb-4 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg"></div>

                <form id="singleContactModalForm" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            Họ & Tên <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="name" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary" placeholder="Nhập họ tên...">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            Chức vụ <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="position" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary" placeholder="VD: Giám đốc, Kế toán...">
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Số điện thoại <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="phone" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary" placeholder="0123456789">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Email <span class="text-red-500">*</span>
                            </label>
                            <input type="email" name="email" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary" placeholder="email@company.com">
                        </div>
                    </div>
                </form>
            </div>
            <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse gap-2">
                <button type="button" id="saveSingleContactBtn" class="w-full inline-flex justify-center rounded-lg border border-transparent shadow-sm px-4 py-2 bg-blue-600 text-base font-medium text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:w-auto sm:text-sm">
                    <i class="fas fa-save mr-1.5 mt-0.5"></i> Lưu
                </button>
                <button type="button" id="cancelSingleContactBtn" class="mt-3 w-full inline-flex justify-center rounded-lg border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:mt-0 sm:w-auto sm:text-sm">
                    Hủy
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<style>
/* Select2 Height & Styling Customization to match Tailwind Inputs */
.select2-container .select2-selection--single {
    height: 42px !important;
    border-color: #d1d5db !important;
    border-radius: 0.5rem !important;
    display: flex !important;
    align-items: center !important;
}
.select2-container--default .select2-selection--single .select2-selection__arrow {
    height: 40px !important;
    top: 1px !important;
}
.select2-container--default .select2-selection--single .select2-selection__rendered {
    line-height: 40px !important;
    color: #374151 !important;
    font-size: 0.875rem !important;
    padding-left: 0.75rem !important;
}
.searchable-select {
    position: relative;
}
.searchable-dropdown {
    top: 100%;
    left: 0;
    right: 0;
}
.searchable-option.highlighted {
    background-color: #dbeafe;
}
.no-results {
    padding: 8px 12px;
    color: #6b7280;
    font-style: italic;
}
/* Hide black arrow icon on datalist inputs */
input[list]::-webkit-calendar-picker-indicator {
    display: none !important;
    -webkit-appearance: none;
}
</style>
@endpush

@push('scripts')
@include('sales.partials.product-code-limit-script')
@include('sales.partials.product-source-hint-script')
<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<!-- Select2 -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
@php
    $initialExpenses = old('expenses', $sale->expenses);
    $hasContractorTax = false;
    $hasCloudTax = false;
    foreach ($initialExpenses as $exp) {
        $type = is_array($exp) ? ($exp['type'] ?? '') : $exp->type;
        if ($type === 'Thuế nhà thầu') {
            $hasContractorTax = true;
        }
        if ($type === 'Thuế cloud') {
            $hasCloudTax = true;
        }
    }
@endphp
<script>
window.initialHasContractorTax = @json($hasContractorTax);
window.initialHasCloudTax = @json($hasCloudTax);
let productIndex = {{ count($sale->items) }};
let isSubmitting = false;

function formatMoney(amount) {
    const select = document.getElementById('currencySelect');
    const isVnd = select ? (select.options[select.selectedIndex]?.dataset.isBase === '1') : true;
    const decimals = isVnd ? 0 : 2;
    return new Intl.NumberFormat('en-US', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals
    }).format(amount);
}




// Searchable Select Functions
function initSearchableSelect(container, onSelect) {
    const input = container.querySelector('.searchable-input');
    const hiddenInput = container.querySelector('input[type="hidden"]');
    const dropdown = container.querySelector('.searchable-dropdown');
    if (!dropdown) return; // Fix: return early if dropdown is not rendered (locked)
    
    const ajaxUrl = container.dataset.ajaxUrl;
    let debounceTimer;
    
    input.addEventListener('focus', () => {
        dropdown.classList.remove('hidden');
        if (!ajaxUrl) {
            filterOptions('');
        }
    });
    
    input.addEventListener('input', (e) => {
        const query = e.target.value;
        if (ajaxUrl) {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                fetchAjaxOptions(query);
            }, 300);
        } else {
            filterOptions(query);
        }
    });

    async function fetchAjaxOptions(query) {
        if (query.trim().length === 0) {
            dropdown.innerHTML = '';
            dropdown.classList.add('hidden');
            return;
        }

        dropdown.innerHTML = '<div class="px-3 py-2 text-gray-500 italic">Đang tìm kiếm...</div>';
        dropdown.classList.remove('hidden');

        try {
            const response = await fetch(`${ajaxUrl}?q=${encodeURIComponent(query)}`);
            const data = await response.json();
            
            renderAjaxOptions(data);
        } catch (error) {
            console.error('Search error:', error);
            dropdown.innerHTML = '<div class="px-3 py-2 text-red-500">Lỗi khi tìm kiếm</div>';
        }
    }

    function renderAjaxOptions(data) {
        dropdown.innerHTML = '';
        
        const query = input.value.trim();

        if (data.length === 0 && query.length === 0) {
            dropdown.innerHTML = '<div class="px-3 py-2 text-gray-500">Không tìm thấy kết quả</div>';
            return;
        }

        // Lấy danh sách ID sản phẩm đã chọn ở các dòng khác
        const selectedProductIds = [];
        document.querySelectorAll('.product-id-input').forEach(input_el => {
            if (input_el.value && input_el !== hiddenInput) {
                selectedProductIds.push(input_el.value);
            }
        });

        data.forEach(item => {
            // Check if both normal and liquidation variants should be filtered out
            // But normally we only filter out if the exact variant is selected
            // However, the current logic filters by product ID
            if (selectedProductIds.includes(item.id.toString()) && item.is_liquidation === 0) {
                // If it's a normal product and already selected, we might skip it
                // But for now let's keep it simple and just show everything since AJAX is limited
            }

            const opt = document.createElement('div');
            opt.className = 'searchable-option px-3 py-2 hover:bg-blue-50 cursor-pointer';
            opt.dataset.value = item.id;
            opt.dataset.text = `[${item.code || ''}] ${item.name}`;
            opt.dataset.code = item.code || '';
            opt.dataset.description = item.description || '';
            opt.dataset.price = item.price;
            opt.dataset.isLiquidation = item.is_liquidation;
            opt.dataset.warranty = item.warranty_months;
            opt.dataset.liquidationCount = item.liquidation_count;
            
            const displayCode = item.code || '';
            const suffix = item.is_liquidation === 1 ? ' - Hàng thanh lý' : '';
            opt.innerHTML = `
                <span class="font-medium">${displayCode}${suffix}</span>
            `;
            
            opt.addEventListener('click', () => {
                input.value = opt.dataset.code;
                hiddenInput.value = opt.dataset.value;
                dropdown.classList.add('hidden');
                if (onSelect) onSelect(opt);
            });
            
            dropdown.appendChild(opt);
        });

        if (query.length > 0) {
            const addOpt = document.createElement('div');
            addOpt.className = 'searchable-option px-3 py-2 hover:bg-emerald-50 text-emerald-600 font-bold border-t border-gray-100 cursor-pointer';
            addOpt.dataset.value = 'new';
            addOpt.dataset.text = `+ Thêm sản phẩm mới: "${query}"`;
            addOpt.dataset.code = `[SP Mới] ${query}`;
            addOpt.dataset.name = query;
            addOpt.innerHTML = `
                <div class="flex items-center text-xs">
                    <i class="fas fa-plus mr-1.5"></i>
                    <span>Tạo sản phẩm mới: "${query}"</span>
                </div>
            `;
            addOpt.addEventListener('click', () => {
                input.value = `[SP Mới] ${query}`;
                hiddenInput.value = 'new';
                dropdown.classList.add('hidden');
                if (onSelect) onSelect(addOpt);
            });
            dropdown.appendChild(addOpt);
        }
    }
    
    function filterOptions(query) {
        const q = query.toLowerCase();
        let hasResults = false;
        const options = dropdown.querySelectorAll('.searchable-option');
        
        // Lấy danh sách ID sản phẩm đã chọn ở các dòng khác
        const selectedProductIds = [];
        document.querySelectorAll('.product-id-input').forEach(el => {
            if (el.value && el !== hiddenInput) {
                selectedProductIds.push(el.value);
            }
        });

        options.forEach(opt => {
            const text = opt.dataset.text.toLowerCase();
            const value = opt.dataset.value;
            
            if (selectedProductIds.includes(value)) {
                opt.classList.add('hidden');
            } else if (text.includes(q)) {
                opt.classList.remove('hidden');
                hasResults = true;
            } else {
                opt.classList.add('hidden');
            }
        });
        
        let noResults = dropdown.querySelector('.no-results');
        if (!hasResults) {
            if (!noResults) {
                noResults = document.createElement('div');
                noResults.className = 'no-results px-3 py-2 text-gray-500';
                noResults.textContent = 'Không tìm thấy kết quả';
                dropdown.appendChild(noResults);
            }
            noResults.classList.remove('hidden');
        } else if (noResults) {
            noResults.classList.add('hidden');
        }
    }
    
    if (!ajaxUrl) {
        const options = dropdown.querySelectorAll('.searchable-option');
        options.forEach(opt => {
            opt.addEventListener('click', () => {
                input.value = opt.dataset.text;
                hiddenInput.value = opt.dataset.value;
                dropdown.classList.add('hidden');
                if (onSelect) onSelect(opt);
            });
        });
    }
    
    input.addEventListener('keydown', (e) => {
        const visibleOptions = [...options].filter(o => !o.classList.contains('hidden'));
        const highlighted = dropdown.querySelector('.searchable-option.highlighted');
        
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (!highlighted && visibleOptions.length) {
                visibleOptions[0].classList.add('highlighted');
            } else if (highlighted) {
                const idx = visibleOptions.indexOf(highlighted);
                if (idx < visibleOptions.length - 1) {
                    highlighted.classList.remove('highlighted');
                    visibleOptions[idx + 1].classList.add('highlighted');
                    visibleOptions[idx + 1].scrollIntoView({ block: 'nearest' });
                }
            }
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (highlighted) {
                const idx = visibleOptions.indexOf(highlighted);
                if (idx > 0) {
                    highlighted.classList.remove('highlighted');
                    visibleOptions[idx - 1].classList.add('highlighted');
                    visibleOptions[idx - 1].scrollIntoView({ block: 'nearest' });
                }
            }
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (highlighted) highlighted.click();
        } else if (e.key === 'Escape') {
            dropdown.classList.add('hidden');
        }
    });
    
    document.addEventListener('click', (e) => {
        if (!container.contains(e.target)) {
            dropdown.classList.add('hidden');
        }
    });
}

function toggleProjectSelect() {
    const saleType = document.getElementById('saleType').value;
    const projectWrapper = document.getElementById('projectSelectWrapper');
    const projectSelect = document.getElementById('projectSelect');
    
    if (saleType === 'project') {
        projectWrapper.classList.remove('hidden');
        if (typeof $ !== 'undefined' && $('#projectSelect').hasClass('select2-hidden-accessible')) {
            $('#projectSelect').select2({
                placeholder: "-- Chọn dự án chính --",
                allowClear: true,
                width: '100%'
            });
        }
    } else {
        projectWrapper.classList.add('hidden');
        if (projectSelect) {
            projectSelect.value = '';
            if (typeof $ !== 'undefined' && $(projectSelect).hasClass('select2-hidden-accessible')) {
                $(projectSelect).val('').trigger('change.select2');
            }
        }
    }
}

function handleProjectSelection() {
    const projectSelect = document.getElementById('projectSelect');
    const option = projectSelect ? projectSelect.options[projectSelect.selectedIndex] : null;
    
    if (!option || !option.value) {
        const notePreview = document.getElementById('projectNotePreview');
        if (notePreview) notePreview.classList.add('hidden');
        return;
    }
    
    const customerId = option.dataset.customerId;
    if (customerId) {
        $('select[name="customer_id"]').val(customerId).trigger('change');
    }

    // Auto-fill EU info from project
    const euNameInput = document.getElementById('sale_eu_name');
    const euTaxInput = document.getElementById('sale_eu_tax_code');
    const euAddressInput = document.getElementById('sale_eu_address');
    if (euNameInput) {
        euNameInput.value = option.dataset.euName || '';
    }
    if (euTaxInput) {
        euTaxInput.value = option.dataset.euTax || '';
    }
    if (euAddressInput) {
        euAddressInput.value = option.dataset.euAddress || '';
    }

    // Project Note Preview
    const notePreview = document.getElementById('projectNotePreview');
    const snWrap = document.getElementById('projectSnPreviewText');
    const snVal = document.getElementById('projectSnPreviewVal');
    const noteWrap = document.getElementById('projectNotePreviewText');
    const noteVal = document.getElementById('projectNotePreviewVal');
    const specWrap = document.getElementById('projectSpecialReqPreviewText');
    const specVal = document.getElementById('projectSpecialReqPreviewVal');

    const projectSn = option.dataset.snNumbers || '';
    const projectNote = option.dataset.note || '';
    const projectSpec = option.dataset.specialRequest || '';

    if (notePreview) {
        if (projectSn || projectNote || projectSpec) {
            notePreview.classList.remove('hidden');
            if (snWrap && snVal) {
                if (projectSn) { snWrap.classList.remove('hidden'); snVal.textContent = projectSn; }
                else { snWrap.classList.add('hidden'); }
            }
            if (noteWrap && noteVal) {
                if (projectNote) { noteWrap.classList.remove('hidden'); noteVal.textContent = projectNote; }
                else { noteWrap.classList.add('hidden'); }
            }
            if (specWrap && specVal) {
                if (projectSpec) { specWrap.classList.remove('hidden'); specVal.textContent = projectSpec; }
                else { specWrap.classList.add('hidden'); }
            }
        } else {
            notePreview.classList.add('hidden');
        }
    }
}

function formatMoney(value) {
    if (value === undefined || value === null || value === '') return '';
    
    // Determine if we need decimals (foreign currency)
    const select = document.getElementById('currencySelect');
    const isVnd = select ? (select.options[select.selectedIndex]?.dataset.isBase === '1') : true;
    const decimals = isVnd ? 0 : 2;

    const num = parseFloat(value.toString().replace(/[^0-9.]/g, ''));
    if (isNaN(num)) return '';

    return num.toLocaleString('en-US', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals
    });
}

function unformatMoney(value) {
    if (value === undefined || value === null || value === '') return 0;
    return parseFloat(value.toString().replace(/[^0-9.]/g, '')) || 0;
}

function initMoneyInputs() {
    document.querySelectorAll('.price-input').forEach(input => {
        if (!input.dataset.moneyInit) {
            setupMoneyInput(input);
            input.dataset.moneyInit = 'true';
        }
    });
}

function setupMoneyInput(input) {
    input.type = 'text';
    input.inputMode = 'numeric';
    
    // Don't re-format if already formatted (contains comma)
    // Don't re-format if already formatted (contains comma as thousand separator)
    if (input.value && !input.value.includes(',')) {
        // Parse float formatting instead of stripping out decimals to int
        const numValue = parseFloat(input.value);
        input.value = formatMoney(numValue);
    }
    
    input.addEventListener('input', function(e) {
        const cursorPos = this.selectionStart;
        const oldLength = this.value.length;
        const rawValue = unformatMoney(this.value);
        this.value = formatMoney(rawValue);
        const newLength = this.value.length;
        const diff = newLength - oldLength;
        this.setSelectionRange(cursorPos + diff, cursorPos + diff);

        if (this.classList.contains('price-input')) {
            calculateRowTotal();
        }
    });
    
    input.addEventListener('blur', function() {
        if (this.value) {
            this.value = formatMoney(unformatMoney(this.value));
        }
    });
}

function initAllSearchableSelects() {
    // Product selects
    document.querySelectorAll('.product-searchable').forEach(container => {
        if (!container.dataset.initialized) {
            initSearchableSelect(container, (opt) => {
                const row = container.closest('.product-item');
                const priceInput = row.querySelector('.price-input');
                const warrantyInput = row.querySelector('.warranty-input');
                
                // Populate hidden fields if new product is selected
                const newNameInput = row.querySelector('.new-name-input');
                const newCodeInput = row.querySelector('.new-code-input');
                const newUnitInput = row.querySelector('.new-unit-input');
                
                // Mô tả lấy từ danh mục sản phẩm + nhãn nguồn dữ liệu
                renderProductSourceHint(row, { isNew: opt.dataset.value === 'new', description: opt.dataset.description || '' });

                if (opt.dataset.value === 'new') {
                    if (newNameInput) newNameInput.value = opt.dataset.name || '';
                    if (newCodeInput) newCodeInput.value = opt.dataset.name || '';
                    if (newUnitInput) newUnitInput.value = 'Cái';
                } else {
                    if (newNameInput) newNameInput.value = '';
                    if (newCodeInput) newCodeInput.value = '';
                    if (newUnitInput) newUnitInput.value = 'Cái';
                }

                if (priceInput && opt.dataset.price) {
                    const basePriceVnd = parseFloat(opt.dataset.price);

                    // Show base price reference only, don't auto-fill
                    const basePriceRef = row.querySelector('.base-price-reference');
                    if (basePriceRef) {
                        // basePriceRef.textContent = `Giá gốc kho: ${formatMoney(basePriceVnd)} ₫`;
                    }

                    // Don't auto-fill price - let user enter manually
                    // const currentRate = parseFloat(document.getElementById('exchangeRateInput').value) || 1;
                    // const priceInCurrency = basePriceVnd / currentRate;
                    // priceInput.value = formatMoney(priceInCurrency);
                }
                const isLiquidationInput = row.querySelector('.is-liquidation-input');
                if (isLiquidationInput && opt.dataset.isLiquidation) {
                    isLiquidationInput.value = opt.dataset.isLiquidation;
                }
                // Auto-fill warranty from product
                if (warrantyInput && opt.dataset.warranty) {
                    const warrantyMonths = parseInt(opt.dataset.warranty) || 0;
                    warrantyInput.value = warrantyMonths > 0 ? warrantyMonths : '';
                }
            });
            container.dataset.initialized = 'true';
        }
    });
}

function initProductRowLiveCalc() {
    const productList = document.getElementById('productList');
    if (!productList || productList.dataset.liveCalcInit) return;
    productList.addEventListener('input', function(e) {
        if (e.target.classList.contains('quantity-input')) {
            calculateRowTotal();
        }
    });
    productList.dataset.liveCalcInit = 'true';
}

document.addEventListener('DOMContentLoaded', function() {
    initAllSearchableSelects();
    initMoneyInputs();
    initProductRowLiveCalc();
    if (document.getElementById('saleType')) {
        toggleProjectSelect();
    }
});

function matchCustomer(params, data) {
            if ($.trim(params.term) === '') {
                return data;
            }
            if (typeof data.text === 'undefined') {
                return null;
            }
            var term = params.term.toLowerCase();
            var text = data.text.toLowerCase();
            
            var taxCode = '';
            var abvName = '';
            if (data.element) {
                taxCode = $(data.element).data('tax-code') ? $(data.element).data('tax-code').toString().toLowerCase() : '';
                abvName = $(data.element).data('abv-name') ? $(data.element).data('abv-name').toString().toLowerCase() : '';
            }

            if (text.indexOf(term) > -1 || taxCode.indexOf(term) > -1 || abvName.indexOf(term) > -1) {
                return data;
            }
            return null;
        }

document.addEventListener('DOMContentLoaded', function() {
    // Initialize Select2 for Customer
    $('select[name="customer_id"]').select2({
        placeholder: "Chọn khách hàng",
        allowClear: true,
        width: '100%',
        matcher: matchCustomer,
        language: {
            noResults: function () {
                return `<div class="p-2 text-center text-gray-500">
                            <div class="mb-1 text-xs">Không tìm thấy khách hàng nào</div>
                            <button type="button" id="btn-quick-add-customer" class="w-full inline-flex justify-center items-center px-3 py-1.5 border border-transparent text-xs font-medium rounded bg-blue-600 hover:bg-blue-700 text-white focus:outline-none transition-colors">
                                <i class="fas fa-plus mr-1"></i> Thêm khách hàng nhanh
                            </button>
                        </div>`;
            }
        },
        escapeMarkup: function (markup) {
            return markup;
        }
    });

    $('select[name="customer_id"]').on('select2:select', function () {
        $(this).select2('close');
    });

    // Initialize Select2 for Project
    $('#projectSelect').select2({
        placeholder: "-- Chọn dự án chính --",
        allowClear: true,
        width: '100%'
    });

    $('#projectSelect').on('change', function() {
        handleProjectSelection();
        if (typeof syncDealClassificationFromProject === 'function') {
            syncDealClassificationFromProject();
        }
    });

    // Initialize Select2 for Secondary PIC
    $('#secondary_user_id').select2({
        placeholder: "-- Để trống (Chỉ 1 người phụ trách) --",
        allowClear: true,
        width: '100%'
    });

    // Customer change event
    $('select[name="customer_id"]').on('change', function() {
        const customerId = $(this).val();
        const opt = $(this).find(':selected');
        if (opt.length && customerId) {
            window.selectedCustomerDebtDays = parseInt(opt.data('debt-days')) || 0;
            loadContacts(customerId);
        } else {
            window.selectedCustomerDebtDays = 0;
            loadContacts('');
        }
    });

    initMoneyInputs();
    initProductRowLiveCalc();
    toggleProjectSelect(); // Initialize project select visibility

    // Auto-fill customer if project is pre-selected and customer is empty
    const projectSelect = document.getElementById('projectSelect');
    const customerSelect = document.getElementById('customer_id');
    if (projectSelect && projectSelect.value && (!customerSelect || !customerSelect.value)) {
        handleProjectSelection();
    } else {
        // Load contacts if customer is already populated on load
        const initialCustomerId = customerSelect ? customerSelect.value : '';
        const oldContactId = '{{ old('contact_id', $sale->contact_id) }}';
        if (initialCustomerId) {
            const opt = $(customerSelect).find(':selected');
            if (opt.length) {
                window.selectedCustomerDebtDays = parseInt(opt.data('debt-days')) || 0;
            }
            loadContacts(initialCustomerId, oldContactId);
        }
    }


    
    calculateRowTotal();

    // Show SweetAlert2 error modal when there are server validation errors
    @if($errors->any())
        const errorMessages = @json($errors->all());
        const errorList = errorMessages.map(msg => `<li class="text-left text-sm">${msg}</li>`).join('');
        Swal.fire({
            icon: 'error',
            title: 'Vui lòng kiểm tra lại thông tin đơn hàng!',
            html: `<ul class="list-disc pl-5 space-y-1 max-h-60 overflow-y-auto">${errorList}</ul>`,
            confirmButtonText: 'Đã hiểu',
            confirmButtonColor: '#3B82F6',
            customClass: { popup: 'text-sm' }
        });

        const firstError = document.querySelector('.border-red-500');
        if (firstError) {
            setTimeout(() => {
                firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                firstError.focus();
            }, 500);
        }
    @endif
});

// PIC Selection logic
const contactSelect = document.getElementById('contact_id');
const picDetails = document.getElementById('pic_details');
const picName = document.getElementById('pic_name');
const picEmail = document.getElementById('pic_email');
const picPhone = document.getElementById('pic_phone');
const picPosition = document.getElementById('pic_position');

let contactsData = [];

async function loadContacts(customerId, selectedContactId = null) {
    if (customerId) {
        $('#btn-quick-add-contact').removeClass('hidden');
        contactSelect.disabled = true;
        contactSelect.innerHTML = '<option value="">Đang tải...</option>';

        fetch(`/ajax/customers/${customerId}/contacts`)
            .then(response => response.json())
            .then(contacts => {
                contactsData = contacts;
                if (!contacts || contacts.length === 0) {
                    contactSelect.innerHTML = '<option value="">-- Chưa có người phụ trách (Bấm Thêm mới) --</option>';
                    contactSelect.disabled = false;
                    picDetails.classList.add('hidden');
                    return;
                }

                let autoSelectedId = selectedContactId;
                if (!autoSelectedId) {
                    const primaryContact = contacts.find(c => c.is_primary);
                    autoSelectedId = primaryContact ? primaryContact.id : contacts[0].id;
                }

                let options = '<option value="">Chọn người phụ trách</option>';
                contacts.forEach(c => {
                    const isSel = autoSelectedId == c.id ? 'selected' : '';
                    const cName = c.name || (c.first_name + ' ' + (c.last_name || ''));
                    options += `<option value="${c.id}" ${isSel}>${cName} ${c.is_primary ? '(Mặc định)' : ''}</option>`;
                });
                contactSelect.innerHTML = options;
                contactSelect.disabled = false;
                
                if (autoSelectedId) {
                    contactSelect.value = autoSelectedId;
                    updatePicDetails();
                } else {
                    picDetails.classList.add('hidden');
                }
            })
            .catch(err => {
                console.error('Error fetching contacts:', err);
                contactSelect.innerHTML = '<option value="">Không tải được người liên hệ</option>';
                contactSelect.disabled = false;
            });
    } else {
        $('#btn-quick-add-contact').addClass('hidden');
        contactSelect.innerHTML = '<option value="">Vui lòng chọn khách hàng trước</option>';
        contactSelect.disabled = true;
        picDetails.classList.add('hidden');
    }
}

function updatePicDetails() {
    if (!contactSelect) return;
    const val = contactSelect.value;
    const contact = contactsData.find(c => c.id == val);
    if (contact) {
        picName.textContent = contact.name;
        picEmail.textContent = contact.email || 'N/A';
        picPhone.textContent = contact.phone || 'N/A';
        picPosition.textContent = contact.position || 'N/A';
        picDetails.classList.remove('hidden');
    } else {
        picDetails.classList.add('hidden');
    }
}

if (contactSelect) {
    contactSelect.addEventListener('change', updatePicDetails);
}



function addProductRow(productData = null) {
    const productList = document.getElementById('productList');
    const newRow = document.createElement('div');
    newRow.className = `product-item ${productIndex % 2 === 0 ? 'bg-white' : 'bg-gray-50'} p-4 border-b last:border-b-0 border-gray-100`;

    const pid = productData ? (productData.id || productData.product_id || '') : '';
    const pcode = productData ? (productData.code || productData.new_code || '') : '';
    const pname = productData ? (productData.name || productData.new_name || '') : '';
    const punit = productData ? (productData.unit || productData.new_unit || 'Cái') : 'Cái';
    const pprice = productData ? (productData.price ? (typeof formatMoney === 'function' ? formatMoney(productData.price) : productData.price) : '') : '';
    const pqty = productData ? (productData.quantity || 1) : 1;
    const pwarranty = productData ? (productData.warranty_months || 12) : '';
    const isFromStock = productData ? (productData.is_from_stock ? 1 : 0) : 0;
    const displayText = productData ? ((pcode ? '[' + pcode + '] ' : '') + pname) : '';

    newRow.innerHTML = `
        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <div class="md:col-span-3 product-name-col">
                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Sản phẩm</label>
                <div class="searchable-select product-searchable" data-index="${productIndex}" data-ajax-url="{{ route('api.products.search') }}">
                    <input type="text" class="searchable-input w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary" 
                           placeholder="Gõ để tìm sản phẩm..." autocomplete="off" value="${displayText}">
                    <input type="hidden" name="products[${productIndex}][product_id]" value="${pid}" required class="product-id-input">
                    <div class="searchable-dropdown hidden absolute z-50 w-full bg-white border border-gray-300 rounded-b-lg max-h-48 overflow-y-auto shadow-lg"></div>
                    <input type="hidden" name="products[${productIndex}][is_from_stock]" value="${isFromStock ? '1' : '0'}" class="is-from-stock-input">
                    ${isFromStock ? `
                    <div class="mt-1 flex items-center is-from-stock-badge">
                        <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">
                            <i class="fas fa-warehouse text-emerald-600"></i> Hàng sẵn trong kho
                        </span>
                    </div>
                    ` : ''}
                </div>
                <input type="hidden" name="products[${productIndex}][new_name]" class="new-name-input" value="${pname}">
                <input type="hidden" name="products[${productIndex}][new_code]" class="new-code-input" value="${pcode}">
                <input type="hidden" name="products[${productIndex}][new_unit]" class="new-unit-input" value="${punit}">
                <input type="text" name="products[${productIndex}][invoice_description]" maxlength="2000" value="" placeholder="Nội dung xuất hóa đơn (tùy chọn, giống mô tả trên Báo giá)" class="w-full mt-1.5 border border-dashed border-gray-300 rounded-lg px-2.5 py-1 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-primary invoice-desc-input">
                <small class="block text-xs text-gray-500 mt-1 base-price-reference"></small>
            </div>
            <div class="md:col-span-1">
                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Số lượng</label>
                <input type="number" name="products[${productIndex}][quantity]" min="1" value="${pqty}" required
                       onchange="calculateRowTotal(${productIndex})"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary quantity-input">
            </div>
            <div class="md:col-span-2">
                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Đơn giá (<span class="currency-symbol">₫</span>)</label>
                <input type="text" name="products[${productIndex}][price]" min="0" required value="${pprice}"
                       onchange="calculateRowTotal(${productIndex})"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary price-input">
            </div>
            <div class="md:col-span-1">
                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">VAT (%)</label>
                <select name="products[${productIndex}][vat]"
                        onchange="handleVatChange(this)"
                        class="w-full border border-gray-300 rounded-lg px-2 py-2 focus:outline-none focus:ring-2 focus:ring-primary vat-input">
                    <option value="-1">KCT</option>
                    <option value="0">0%</option>
                    <option value="5">5%</option>
                    <option value="8" selected>8%</option>
                    <option value="10">10%</option>
                    <option value="custom">Khác...</option>
                </select>
            </div>
            <div class="md:col-span-1">
                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Bảo hành (tháng)</label>
                <input type="number" name="products[${productIndex}][warranty_months]" min="0" max="120" value="${pwarranty}"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary warranty-input"
                       placeholder="0">
            </div>
            <div class="md:col-span-1 text-center product-tax-col">
                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Thuế nhà thầu</label>
                <input type="hidden" name="products[${productIndex}][contractor_tax_enabled]" value="0">
                <input type="checkbox" name="products[${productIndex}][contractor_tax_enabled]" value="1"
                       class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 contractor-tax-checkbox">
            </div>
            <div class="md:col-span-1 text-center product-cloud-tax-col hidden">
                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Thuế cloud</label>
                <input type="hidden" name="products[${productIndex}][cloud_tax_enabled]" value="0">
                <input type="checkbox" name="products[${productIndex}][cloud_tax_enabled]" value="1"
                       class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 cloud-tax-checkbox">
            </div>
            <div class="md:col-span-2">
                <label class="block md:hidden text-sm font-medium text-gray-700 mb-1">Thành tiền (gồm VAT) (<span class="currency-symbol">₫</span>)</label>
                <input type="text" readonly
                       class="w-full border border-gray-200 bg-gray-100 rounded-lg px-3 py-2 row-total text-right font-medium">
            </div>
            <div class="md:col-span-1 flex items-end md:items-center">
                <button type="button" onclick="removeProductRow(this)" 
                        class="w-full px-3 py-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200 transition-colors">
                    <i class="fas fa-trash"></i>
                </button>
            </div>
        </div>
    `;
    productList.appendChild(newRow);
    if (productData && (productData.id || productData.product_id)) {
        renderProductSourceHint(newRow, { isNew: (productData.product_id || productData.id) === 'new' || !!productData.is_new, description: productData.description || '' });
    }
    productIndex++;
    
    // Initialize searchable select and money inputs for new row
    initAllSearchableSelects();
    initMoneyInputs();
    
    // Apply current contractor tax visibility state
    updateContractorTaxVisibility(window.hasContractorTaxActive);
    calculateTotal();
}

function removeProductRow(btn) {
    const items = document.querySelectorAll('.product-item');
    if (items.length > 1) {
        btn.closest('.product-item').remove();
        calculateTotal();
    }
}

function calculateRowTotal(index) {
    const rows = document.querySelectorAll('.product-item');
    rows.forEach(row => {
        const qty = parseFloat(row.querySelector('.quantity-input').value) || 0;
        const price = unformatMoney(row.querySelector('.price-input').value);
        let vatPercent = parseFloat(row.querySelector('.vat-input').value) || 0;
        if (vatPercent < 0) {
            vatPercent = 0;
        }
        const total = qty * price * (1 + vatPercent / 100);
        row.querySelector('.row-total').value = formatMoney(total);
    });
    calculateTotal();
}

function calculateTotal() {
    const select = document.getElementById('currencySelect');
    const option = select.options[select.selectedIndex];
    const symbol = option.dataset.symbol || '';

    let subtotal = 0;
    let subtotalWithVat = 0;
    let totalVatAmount = 0;
    const discount = parseFloat(document.getElementById('discount').value) || 0;

    document.querySelectorAll('.product-item').forEach(row => {
        const qty = parseFloat(row.querySelector('.quantity-input').value) || 0;
        const price = unformatMoney(row.querySelector('.price-input').value);
        const rowSubtotal = qty * price;
        subtotal += Math.round(rowSubtotal * 100) / 100;

        let vatPercent = parseFloat(row.querySelector('.vat-input').value) || 0;
        if (vatPercent < 0) {
            vatPercent = 0;
        }
        const rowSubtotalWithVat = rowSubtotal * (1 + vatPercent / 100);
        subtotalWithVat += Math.round(rowSubtotalWithVat * 100) / 100;

        const rowDiscount = rowSubtotal * discount / 100;
        const rowBaseForVat = rowSubtotal - rowDiscount;
        const rowVatAmount = rowBaseForVat * vatPercent / 100;
        totalVatAmount += Math.round(rowVatAmount * 100) / 100;
    });
    
    const discountAmount = Math.round((subtotal * discount / 100) * 100) / 100;
    const total = Math.round((subtotal - discountAmount + totalVatAmount) * 100) / 100;
    
    document.getElementById('subtotal').value = formatMoney(subtotal);
    const subtotalWithVatEl = document.getElementById('subtotalWithVat');
    if (subtotalWithVatEl) {
        subtotalWithVatEl.value = formatMoney(subtotalWithVat);
    }
    document.getElementById('discountAmount').value = discountAmount > 0 ? formatMoney(discountAmount) : '0';
    document.getElementById('vatAmount').value = totalVatAmount > 0 ? formatMoney(totalVatAmount) : '0';
    document.getElementById('total').value = formatMoney(total);
    
    // Update VND reference for total
    const totalVndRef = document.getElementById('totalVndReference');
    if (totalVndRef) {
        if (option.dataset.isBase === '1') {
            totalVndRef.textContent = '';
        } else {
            const exchangeRate = parseFloat(document.getElementById('exchangeRateInput').value) || 1;
            const vndValue = Math.round(total * exchangeRate);
            totalVndRef.textContent = `= ${formatMoney(vndValue)} ₫`;
        }
    }
    
    // Update currency labels
    document.querySelectorAll('.currency-symbol').forEach(el => {
        el.textContent = symbol;
    });

    calculateMargin();
    calculateDebt();
    if (typeof calculateMilestoneAmounts === 'function') {
        calculateMilestoneAmounts();
    }
}

function handleVatChange(selectEl) {
    const val = selectEl.value;
    if (val === 'custom') {
        Swal.fire({
            title: 'Nhập % thuế VAT',
            input: 'number',
            inputLabel: 'Tỷ lệ phần trăm (%)',
            inputPlaceholder: 'Nhập số...',
            inputAttributes: {
                min: 0,
                step: 0.01
            },
            showCancelButton: true,
            confirmButtonText: 'Đồng ý',
            cancelButtonText: 'Hủy'
        }).then((result) => {
            if (result.isConfirmed && result.value !== '') {
                const customVal = parseFloat(result.value);
                if (!isNaN(customVal) && customVal >= 0) {
                    let option = selectEl.querySelector(`option[value="${customVal}"]`);
                    if (!option) {
                        option = document.createElement('option');
                        option.value = customVal;
                        option.textContent = customVal + '%';
                        const customOption = selectEl.querySelector('option[value="custom"]');
                        selectEl.insertBefore(option, customOption);
                    }
                    selectEl.value = customVal;
                    selectEl.dispatchEvent(new Event('change'));
                } else {
                    const prevVal = selectEl.dataset.prev || 8;
                    selectEl.value = prevVal;
                    selectEl.dispatchEvent(new Event('change'));
                }
            } else {
                const prevVal = selectEl.dataset.prev || 8;
                selectEl.value = prevVal;
                selectEl.dispatchEvent(new Event('change'));
            }
        });
    } else {
        selectEl.dataset.prev = val;
        calculateRowTotal();
    }
}

// Calculate on page load
document.addEventListener('DOMContentLoaded', function() {
    calculateRowTotal();
});

function calculateMargin() {
    const total = unformatMoney(document.getElementById('total').value);
    const costVnd = unformatMoney(document.getElementById('totalCost').textContent);
    const select = document.getElementById('currencySelect');
    const option = select.options[select.selectedIndex];
    const isBase = option.dataset.isBase === '1';
    
    // In edit mode, assuming similar logic as create
    const costInCurrency = costVnd;
    
    const margin = total - costInCurrency;
    const marginPercent = total > 0 ? (margin / total * 100).toFixed(1) : 0;
    
    const marginEl = document.getElementById('margin');
    const marginPercentEl = document.getElementById('marginPercent');
    if (!marginEl || !marginPercentEl) return;

    marginEl.value = formatMoney(margin);
    marginPercentEl.value = marginPercent + '%';
    
    // Update colors based on margin
    marginEl.classList.remove('bg-green-50', 'text-green-700', 'bg-red-50', 'text-red-700', 'bg-yellow-50', 'text-yellow-700');
    marginPercentEl.classList.remove('bg-green-50', 'text-green-700', 'bg-red-50', 'text-red-700', 'bg-yellow-50', 'text-yellow-700');
    
    if (margin < 0) {
        marginEl.classList.add('bg-red-50', 'text-red-700');
        marginPercentEl.classList.add('bg-red-50', 'text-red-700');
    } else if (marginPercent < 10) {
        marginEl.classList.add('bg-yellow-50', 'text-yellow-700');
        marginPercentEl.classList.add('bg-yellow-50', 'text-yellow-700');
    } else {
        marginEl.classList.add('bg-green-50', 'text-green-700');
        marginPercentEl.classList.add('bg-green-50', 'text-green-700');
    }
}

function calculateDebt() {
    const total = unformatMoney(document.getElementById('total').value);
    const paidInput = document.getElementById('paid_amount');
    const paid = paidInput ? unformatMoney(paidInput.value) : 0;
    const debt = total - paid;
    
    const debtEl = document.getElementById('debt');
    if (debtEl) {
        debtEl.value = formatMoney(debt);
    }
}

// Validation function
function validateAndSubmit() {
    if (isSubmitting) return;
    const errors = [];
    const errorContainer = document.getElementById('validationErrors');
    const errorList = document.getElementById('errorList');
    
    // Reset error styles
    document.querySelectorAll('.border-red-500').forEach(el => {
        el.classList.remove('border-red-500');
    });
    document.querySelectorAll('.select2-selection').forEach(el => {
        el.classList.remove('border-red-500');
    });
    
    // Check required fields
    const code = document.querySelector('input[name="code"]');
    if (!code.value.trim()) {
        errors.push('Mã đơn hàng');
        code.classList.add('border-red-500');
    }
    
    const customerId = document.querySelector('select[name="customer_id"]');
    if (!customerId || !customerId.value) {
        errors.push('Khách hàng');
        const select2Selection = document.querySelector('.select2-selection');
        if (select2Selection) {
            select2Selection.classList.add('border-red-500');
        }
    }

    const contactId = document.querySelector('select[name="contact_id"]');
    if (!contactId || !contactId.value) {
        errors.push('Người phụ trách (P.I.C)');
        if (contactId) contactId.classList.add('border-red-500');
    }
    
    const date = document.querySelector('input[name="date"]');
    if (!date.value) {
        errors.push('Ngày tạo');
        date.classList.add('border-red-500');
    }

    // Check products
    let hasValidProduct = false;
    document.querySelectorAll('.product-item').forEach((row, index) => {
        const productId = row.querySelector('.product-id-input');
        const productInput = row.querySelector('.searchable-input');
        const quantity = row.querySelector('.quantity-input');
        const price = row.querySelector('.price-input');

        const productCodeError = window.productCodeLimit.check(row);
        if (productCodeError) {
            errors.push(`Dòng ${index + 1}: ${productCodeError}`);
        }

        if (!productId.value) {
            errors.push(`Sản phẩm (dòng ${index + 1})`);
            productInput.classList.add('border-red-500');
        } else {
            hasValidProduct = true;
            
            // If it is a new product, validate new name and new code
            if (productId.value === 'new') {
                const newName = row.querySelector('.new-name-input');
                const newCode = row.querySelector('.new-code-input');
                if (!newName || !newName.value.trim() || !newCode || !newCode.value.trim()) {
                    errors.push(`Sản phẩm mới chưa hợp lệ (dòng ${index + 1})`);
                    productInput.classList.add('border-red-500');
                }
            }
        }
        
        if (productId.value) {
            if (!quantity.value || parseFloat(quantity.value) < 1) {
                errors.push(`Số lượng (dòng ${index + 1})`);
                quantity.classList.add('border-red-500');
            }
            const priceValue = unformatMoney(price.value);
            if (!price.value || priceValue < 0) {
                errors.push(`Đơn giá (dòng ${index + 1})`);
                price.classList.add('border-red-500');
            }
        }
    });
    
    if (!hasValidProduct) {
        errors.push('Cần ít nhất 1 sản phẩm');
    }
    
    const milestoneRows = document.querySelectorAll('#milestoneList tr');
    if (milestoneRows.length > 0) {
        const paymentPercentage = Array.from(milestoneRows).reduce((total, row) => {
            return total + (parseFloat(row.querySelector('.milestone-percent-input')?.value) || 0);
        }, 0);
        if (Math.abs(paymentPercentage - 100) > 0.01) {
            errors.push(`Tổng tỷ lệ các đợt thanh toán phải bằng 100% (hiện tại ${paymentPercentage.toFixed(2)}%)`);
            document.getElementById('milestonePercentSumIndicator')?.classList.add('text-red-600');
        }
    }

    // Show confirmation modal or submit
    if (errors.length > 0) {
        errorList.innerHTML = errors.map(e => `<li>${e}</li>`).join('');
        errorContainer.classList.remove('hidden');
        errorContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
    } else {
        errorContainer.classList.add('hidden');
        
        Swal.fire({
            title: 'Xác nhận cập nhật đơn hàng?',
            text: "Bạn có chắc chắn muốn lưu các thay đổi cho đơn hàng này?",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#aaa',
            confirmButtonText: 'Đồng ý, cập nhật!',
            cancelButtonText: 'Hủy',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                isSubmitting = true;
                const submitBtn = document.querySelector('button[onclick="validateAndSubmit()"]');
                if (submitBtn) {
                    submitBtn.classList.add('opacity-75', 'pointer-events-none');
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Đang lưu cập nhật...';
                }

                Swal.fire({
                    title: 'Đang lưu cập nhật...',
                    text: 'Hệ thống đang xử lý và lưu đơn hàng, vui lòng không tắt trình duyệt...',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                // Unformat money values before submit
                document.querySelectorAll('.price-input').forEach(input => {
                    input.value = unformatMoney(input.value);
                });
                document.querySelectorAll('.expense-amount').forEach(input => {
                    input.value = unformatMoney(input.value);
                });
                document.querySelectorAll('.milestone-amount-input').forEach(input => {
                    input.value = unformatMoney(input.value);
                });
                const paidAmount = document.getElementById('paid_amount');
                if (paidAmount) {
                    paidAmount.value = unformatMoney(paidAmount.value);
                }
                
                // Set flag to prevent "Leave site?" warning from app.js
                window.formChanged = false;
                const form = document.getElementById('saleForm');
                if (form) {
                    setTimeout(() => {
                        HTMLFormElement.prototype.submit.call(form);
                    }, 100);
                }
            }
        });
    }
}

// Expense Management
let expenseIndex = {{ count($sale->expenses) }};

function addExpenseRow(data = null) {
    const expenseList = document.getElementById('expenseList');
    const newRow = document.createElement('div');
    newRow.className = 'expense-item bg-gray-50 p-3 rounded-lg';
    
    // Default values
    const type = data ? data.type : 'other';
    const description = data ? data.description : '';
    const amount = data ? formatMoney(data.amount) : '';
    
    newRow.innerHTML = `
        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
            <div class="md:col-span-3">
                <label class="block text-sm font-medium text-gray-700 mb-1">Loại chi phí</label>
                <select name="expenses[${expenseIndex}][type]" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary expense-type">
                    <option value="shipping" ${type === 'shipping' ? 'selected' : ''}>Vận chuyển</option>
                    <option value="marketing" ${type === 'marketing' ? 'selected' : ''}>Marketing</option>
                    <option value="commission" ${type === 'commission' ? 'selected' : ''}>Hoa hồng</option>
                    <option value="other" ${type === 'other' ? 'selected' : ''}>Khác</option>
                </select>
            </div>
            <div class="md:col-span-5">
                <label class="block text-sm font-medium text-gray-700 mb-1">Mô tả</label>
                <input type="text" name="expenses[${expenseIndex}][description]" value="${description}"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary"
                       placeholder="Chi tiết chi phí...">
            </div>
            <div class="md:col-span-3">
                <label class="block text-sm font-medium text-gray-700 mb-1">Số tiền (<span class="currency-symbol">${document.getElementById('currencySelect') ? (document.getElementById('currencySelect').options[document.getElementById('currencySelect').selectedIndex].dataset.symbol || '₫') : '₫'}</span>)</label>
                <input type="text" name="expenses[${expenseIndex}][amount]" value="${amount}"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary price-input expense-amount">
            </div>
            <div class="md:col-span-1 flex items-end">
                <button type="button" onclick="removeExpenseRow(this)" 
                        class="w-full px-3 py-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200 transition-colors">
                    <i class="fas fa-trash"></i>
                </button>
            </div>
        </div>
    `;
    expenseList.appendChild(newRow);
    expenseIndex++;
    
    // Initialize money input
    const newPriceInput = newRow.querySelector('.price-input');
    setupMoneyInput(newPriceInput);
}

function removeExpenseRow(btn) {
    btn.closest('.expense-item').remove();
}

async function calculateExpenses() {
    // Collect data
    const customerId = document.querySelector('input[name="customer_id"]').value;
    const items = [];
    document.querySelectorAll('.product-item').forEach(row => {
        const productId = row.querySelector('.product-id-input').value;
        const quantity = parseFloat(row.querySelector('.quantity-input').value) || 0;
        const price = unformatMoney(row.querySelector('.price-input').value) || 0;
        
        if (productId && quantity > 0) {
            items.push({
                product_id: productId,
                quantity: quantity,
                price: price
            });
        }
    });
    
    if (items.length === 0) {
        alert('Vui lòng thêm sản phẩm trước khi tính chi phí.');
        return;
    }
    
    // Show loading
    const btn = document.querySelector('button[onclick="calculateExpenses()"]');
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1.5"></i> Đang tính...';
    btn.disabled = true;
    
    try {
        const response = await fetch('{{ route("cost-formulas.calculate") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({
                customer_id: customerId,
                items: items
            })
        });
        
        const data = await response.json();
        
        if (data && data.length > 0) {
            // Confirm clear existing? No, just append or maybe optional.
            // For now, let's just append new suggestions.
            let count = 0;
            data.forEach(expense => {
                addExpenseRow({
                    type: expense.type,
                    description: expense.description + ' (Tự động)',
                    amount: expense.amount
                });
                count++;
            });
            alert(`Đã tìm thấy và thêm ${count} mục chi phí phù hợp.`);
        } else {
            alert('Không tìm thấy công thức chi phí phù hợp.');
        }
        
    } catch (error) {
        console.error('Error:', error);
        alert('Có lỗi xảy ra khi tính chi phí.');
    } finally {
        btn.innerHTML = originalText;
        btn.disabled = false;
    }
}

// ─── Multi-Currency Functions ───────────────────────────────────
const baseCurrencyId = {{ $baseCurrencyId ?? 'null' }};
let currentExchangeRate = parseFloat(document.getElementById('exchangeRateInput').value) || 1;

function onCurrencyChange() {
    const select = document.getElementById('currencySelect');
    const option = select.options[select.selectedIndex];
    const isBase = option.dataset.isBase === '1';
    const exchangeRateGroup = document.getElementById('exchangeRateGroup');
    
    const oldRate = currentExchangeRate;

    if (isBase) {
        exchangeRateGroup.classList.add('hidden');
        document.getElementById('exchangeRateInput').value = 1;
        currentExchangeRate = 1;
    } else {
        exchangeRateGroup.classList.remove('hidden');
        fetchExchangeRate(select.value).then(() => {
            const newRate = parseFloat(document.getElementById('exchangeRateInput').value) || 1;
            recalculateAllPrices(oldRate, newRate);
            currentExchangeRate = newRate;
        });
        return;
    }
    
    recalculateAllPrices(oldRate, currentExchangeRate);
    calculateTotal();
}

function recalculateAllPrices(oldRate, newRate) {
    if (oldRate === newRate) return;
    
    document.querySelectorAll('.product-item').forEach(row => {
        const priceInput = row.querySelector('.price-input');
        if (priceInput && priceInput.value) {
            const oldPrice = unformatMoney(priceInput.value);
            // Convert back to VND, then to NEW currency
            // PriceNew = (PriceOld * RateOld) / RateNew
            const baseVnd = oldPrice * oldRate;
            const newPrice = baseVnd / newRate;
            priceInput.value = formatMoney(newPrice);
        }
    });

    // Sync Row Totals
    calculateRowTotal();
}

async function fetchExchangeRate(currencyId) {
    const dateInput = document.querySelector('input[name="date"]');
    const date = dateInput ? dateInput.value : new Date().toISOString().split('T')[0];
    
    try {
        const response = await fetch(`{{ route('api.exchange-rate') }}?currency_id=${currencyId}&date=${date}`);
        const data = await response.json();
        
        if (data.rate && !data.is_base) {
            document.getElementById('exchangeRateInput').value = data.rate;
            const sourceLabel = data.source === 'auto' ? '(Vietcombank)' : '(Thủ công)';
            document.getElementById('rateSource').textContent = sourceLabel;
            document.getElementById('rateHint').textContent = 
                `Ngày: ${data.effective_date || date} ${sourceLabel}`;
            calculateTotal();
        } else if (!data.rate && !data.is_base) {
            document.getElementById('rateHint').textContent = 
                '⚠ Chưa có tỷ giá cho ngày này. Vui lòng nhập thủ công.';
        }
    } catch (error) {
        console.error('Error fetching exchange rate:', error);
    }
}

function updateDualPriceDisplay(foreignTotal) {
    const select = document.getElementById('currencySelect');
    const option = select.options[select.selectedIndex];
    const isBase = option.dataset.isBase === '1';
    const display = document.getElementById('dualPriceDisplay');
    
    if (isBase || !display) return;
    
    const exchangeRate = parseFloat(document.getElementById('exchangeRateInput').value) || 1;
    const vndTotal = Math.round(foreignTotal * exchangeRate);
    const symbol = option.dataset.symbol;
    
    display.innerHTML = `<span class="font-semibold">${symbol}${formatMoney(foreignTotal)}</span> × ${formatMoney(exchangeRate)} = <span class="font-bold text-blue-900">${formatMoney(vndTotal)} ₫</span>`;
}

function updateContractorTaxVisibility(hasTax) {
    window.hasContractorTaxActive = !!hasTax;
    updateTaxColumnsVisibility();
}

// Ẩn/hiện cột Thuế nhà thầu & Thuế cloud; ô Sản phẩm co lại theo số cột thuế đang bật
function updateTaxColumnsVisibility() {
    const taxes = [
        { active: !!window.hasContractorTaxActive, header: '.product-tax-header', col: '.product-tax-col', checkbox: '.contractor-tax-checkbox' },
        { active: !!window.hasCloudTaxActive, header: '.product-cloud-tax-header', col: '.product-cloud-tax-col', checkbox: '.cloud-tax-checkbox' },
    ];
    const nameSpan = 'md:col-span-' + (4 - taxes.filter(t => t.active).length);
    const setNameSpan = (el) => {
        if (!el) return;
        el.classList.remove('md:col-span-2', 'md:col-span-3', 'md:col-span-4');
        el.classList.add(nameSpan);
    };

    setNameSpan(document.querySelector('.product-name-header'));
    taxes.forEach(t => {
        const header = document.querySelector(t.header);
        if (header) header.classList.toggle('hidden', !t.active);
    });

    document.querySelectorAll('.product-item').forEach(row => {
        setNameSpan(row.querySelector('.product-name-col'));
        taxes.forEach(t => {
            const col = row.querySelector(t.col);
            if (col) {
                col.classList.toggle('hidden', !t.active);
                col.classList.toggle('md:col-span-1', t.active);
            }
            const checkbox = row.querySelector(t.checkbox);
            if (!t.active && checkbox) checkbox.checked = false;
        });
    });
}

window.hasContractorTaxActive = false;
window.hasCloudTaxActive = false;
window.addEventListener('expense-updated', function(e) {
    const expenses = e.detail.expenses || [];
    window.hasContractorTaxActive = expenses.some(exp => exp.type === 'Thuế nhà thầu');
    window.hasCloudTaxActive = expenses.some(exp => exp.type === 'Thuế cloud');
    updateTaxColumnsVisibility();
});

document.addEventListener('DOMContentLoaded', function() {
    const dateInput = document.querySelector('input[name="date"]');
    if (dateInput) {
        dateInput.addEventListener('change', function() {
            const select = document.getElementById('currencySelect');
            const option = select.options[select.selectedIndex];
            if (option.dataset.isBase !== '1') {
                fetchExchangeRate(select.value);
            }
        });
    }
    // Initialize dual-price display on page load
    setTimeout(() => {
        const select = document.getElementById('currencySelect');
        if (select) {
            const option = select.options[select.selectedIndex];
            if (option.dataset.isBase !== '1') {
                calculateTotal();
            }
        }
    }, 100);

    // Init contractor tax visibility state synchronously
    window.hasContractorTaxActive = window.initialHasContractorTax;
    window.hasCloudTaxActive = window.initialHasCloudTax;
    updateTaxColumnsVisibility();



    const milestonePresetSelect = document.getElementById('milestonePresetSelect');
    if (milestonePresetSelect) {
        milestonePresetSelect.addEventListener('change', function() {
            onMilestonePresetChange(this.value);
        });
    }

    const milestoneListEl = document.getElementById('milestoneList');
    if (milestoneListEl) {
        milestoneListEl.addEventListener('input', function(e) {
            if (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT') {
                switchMilestonePresetToCustom();
            }
        });
    }

    // Initialize customer debt days from current customer
    const customerSelectEl = document.querySelector('select[name="customer_id"]');
    if (customerSelectEl) {
        const currentCustomerOpt = customerSelectEl.options[customerSelectEl.selectedIndex];
        if (currentCustomerOpt) {
            window.selectedCustomerDebtDays = parseInt(currentCustomerOpt.dataset.debtDays) || 0;
        }
    }

    // Load existing milestones if editing
    const existingType = '{{ $sale->payment_term_type }}';
    const presetSelect = document.getElementById('milestonePresetSelect');
    const tableContainer = document.getElementById('milestonesTableContainer');
    const exceptionFileInput = document.getElementById('bodExceptionFileInput');
    
    if (existingType) {
        if (tableContainer) tableContainer.classList.remove('hidden');
        if (presetSelect) {
            if (existingType === 'prepaid_100') {
                const opt = Array.from(presetSelect.options).find(o => o.dataset.code && o.dataset.code.includes('TRUOC_KHI_DAT_HANG'));
                if (opt) presetSelect.value = opt.value;
            } else if (existingType === 'postpaid') {
                const opt = Array.from(presetSelect.options).find(o => o.dataset.code && o.dataset.code.includes('SAU_KHI_GIAO_HANG'));
                if (opt) presetSelect.value = opt.value;
            } else if (existingType === 'bod_exception') {
                const opt = Array.from(presetSelect.options).find(o => o.dataset.code && o.dataset.code.includes('NGOAI_LE'));
                if (opt) presetSelect.value = opt.value;
                if (exceptionFileInput) exceptionFileInput.classList.remove('hidden');
            } else {
                presetSelect.value = 'custom';
            }
        }
        
        const savedMilestones = {!! json_encode($sale->payment_terms ?? []) !!};
        if (savedMilestones && savedMilestones.length > 0) {
            const list = document.getElementById('milestoneList');
            if (list) {
                list.innerHTML = '';
                milestoneIndex = 0;
                savedMilestones.forEach(ms => addPaymentMilestone(ms));
            }
        }
    }
});

// --- Payment Term & Due Date Functions ---
window.selectedCustomerDebtDays = 0;
let milestoneIndex = 0;

function onMilestonePresetChange(preset) {
    const list = document.getElementById('milestoneList');
    const tableContainer = document.getElementById('milestonesTableContainer');
    const exceptionFileInput = document.getElementById('bodExceptionFileInput');
    const typeInput = document.getElementById('payment_term_type');
    
    if (!list || !tableContainer) return;
    
    list.innerHTML = '';
    milestoneIndex = 0;
    
    if (exceptionFileInput) exceptionFileInput.classList.add('hidden');
    
    if (!preset) {
        tableContainer.classList.add('hidden');
        if (typeInput) typeInput.value = '';
        return;
    }
    
    tableContainer.classList.remove('hidden');
    
    if (preset === 'customer_default') {
        if (typeInput) typeInput.value = 'milestones';
        const customerSelect = document.querySelector('select[name="customer_id"]');
        if (customerSelect && customerSelect.value) {
            const customerOpt = customerSelect.options[customerSelect.selectedIndex];
            const paymentTerms = customerOpt ? customerOpt.dataset.paymentTerms : null;
            if (customerOpt && paymentTerms) {
                try {
                    const milestones = JSON.parse(paymentTerms);
                    if (milestones && milestones.length > 0) {
                        milestones.forEach(ms => addPaymentMilestone(ms));
                    }
                } catch (e) {
                    console.error('Error parsing milestones:', e);
                }
            }
        }
    } else if (preset.startsWith('template_')) {
        const presetSelect = document.getElementById('milestonePresetSelect');
        const selectedOpt = presetSelect.querySelector(`option[value="${preset}"]`);
        
        // Auto set hidden payment_term_type based on template code
        const code = selectedOpt.dataset.code || '';
        if (typeInput) {
            if (code.includes('NGOAI_LE')) {
                typeInput.value = 'bod_exception';
                if (exceptionFileInput) exceptionFileInput.classList.remove('hidden');
            } else if (code.includes('TRUOC_KHI_DAT_HANG')) {
                typeInput.value = 'prepaid_100';
            } else if (code.includes('SAU_KHI_GIAO_HANG')) {
                typeInput.value = 'postpaid';
            } else {
                typeInput.value = 'milestones';
            }
        }

        if (selectedOpt && selectedOpt.dataset.items) {
            try {
                const items = JSON.parse(selectedOpt.dataset.items);
                items.forEach(item => {
                    let requiredBefore = 'after_delivery';
                    let isBlocking = 'no';
                    if (item.blocking_stage) {
                        isBlocking = 'yes';
                        if (item.blocking_stage === 'BLOCK_PO_SEND') {
                            requiredBefore = 'before_order';
                        } else if (item.blocking_stage === 'BLOCK_WAREHOUSE_EXPORT') {
                            requiredBefore = 'before_export';
                        }
                    }
                    
                    let timing = 'after_contract';
                    if (item.trigger_type === 'ON_GOODS_DELIVERED') {
                        timing = 'after_delivery';
                    } else if (item.trigger_type === 'ON_INVOICE_ISSUED') {
                        timing = 'after_invoice';
                    } else if (item.trigger_type === 'ON_DELIVERY_NOTICE') {
                        timing = 'after_delivery_notice';
                    } else if (item.trigger_type === 'BEFORE_EXPORT') {
                        timing = 'before_export';
                    }

                    addPaymentMilestone({
                        milestone_name: item.milestone_name,
                        percentage: item.percentage,
                        timing: timing,
                        required_before: requiredBefore,
                        is_blocking: isBlocking,
                        required_docs: item.required_docs,
                        due_days: item.due_days,
                    });
                });
            } catch (e) {
                console.error('Error parsing template items:', e);
            }
        }
    } else if (preset === 'custom') {
        if (typeInput) typeInput.value = 'milestones';
        addPaymentMilestone({
            milestone_name: 'Đợt 1',
            percentage: 100,
            timing: 'after_contract',
            required_before: 'after_delivery',
            is_blocking: 'no',
            required_docs: 'none',
            due_days: 0
        });
    }
}

function getContractTotal() {
    const totalEl = document.getElementById('total');
    let totalValue = 0;
    if (totalEl) {
        const rawVal = totalEl.value || totalEl.innerText || '0';
        totalValue = parseFloat(rawVal.replace(/[^0-9.-]/g, '')) || 0;
    }
    return totalValue;
}

function addPaymentMilestone(ms = {}) {
    const list = document.getElementById('milestoneList');
    if (!list) return;

    const isSalesReadOnly = !window.canCustomizePaymentTerms;
    const readOnlyAttr = isSalesReadOnly ? 'readonly' : '';
    const disabledAttr = isSalesReadOnly ? 'disabled' : '';
    const bgClass = isSalesReadOnly ? 'bg-gray-100 text-gray-700 cursor-not-allowed' : '';

    const index = milestoneIndex++;
    const label = ms.milestone_name || ms.label || '';
    const percent = ms.percentage || ms.percent || 0;
    const timing = ms.timing || 'after_contract';
    const requiredBefore = ms.required_before || 'after_delivery';
    const isBlocking = ms.is_blocking || 'yes';
    const requiredDocs = ms.required_docs || 'none';
    const dueDays = ms.due_days || ms.days || 0;

    const total = getContractTotal();
    let numAmount = unformatMoney(ms.amount || 0);
    if (!numAmount && percent > 0 && total > 0) {
        numAmount = Math.round(total * percent / 100);
    }
    const formattedAmount = formatMoney(numAmount);

    const row = document.createElement('tr');
    row.className = 'border-b border-gray-100 hover:bg-gray-50';
    row.id = `milestone-row-${index}`;
    row.innerHTML = `
        <td class="p-2">
            <input type="text" name="payment_terms[${index}][milestone_name]" value="${label}" required ${readOnlyAttr}
                   list="milestone-names" placeholder="VD: Cọc, Đợt 1,..." class="w-full border border-gray-300 rounded px-2 py-1 text-sm ${bgClass || 'bg-white'} text-gray-800">
        </td>
        <td class="p-2">
            <div class="flex items-center">
                <input type="number" name="payment_terms[${index}][percentage]" value="${percent}" required min="0" max="100" step="any" ${readOnlyAttr}
                       class="milestone-percent-input w-20 border border-gray-300 rounded px-2 py-1 text-sm text-right ${bgClass || 'bg-white'} text-gray-800">
                <span class="ml-1 text-sm text-gray-500">%</span>
            </div>
        </td>
        <td class="p-2">
            <div class="flex items-center">
                <input type="text" inputmode="numeric" name="payment_terms[${index}][amount]" value="${formattedAmount}" required ${readOnlyAttr}
                       class="milestone-amount-input w-36 border border-gray-300 rounded px-2 py-1 text-sm text-right font-medium ${bgClass || 'bg-white'} text-gray-800">
                <span class="ml-1 text-sm text-gray-500">₫</span>
            </div>
        </td>
        <td class="p-2">
            <select name="payment_terms[${index}][timing]" ${disabledAttr} class="w-full border border-gray-300 rounded px-2 py-1 text-sm ${bgClass || 'bg-white'} text-gray-800">
                <option value="after_contract" ${timing === 'after_contract' ? 'selected' : ''}>Sau khi ký HĐMB</option>
                <option value="after_delivery_notice" ${timing === 'after_delivery_notice' ? 'selected' : ''}>Sau khi có thông báo giao hàng</option>
                <option value="before_export" ${timing === 'before_export' ? 'selected' : ''}>Trước khi xuất hàng</option>
                <option value="after_delivery" ${timing === 'after_delivery' ? 'selected' : ''}>Sau khi giao hàng</option>
                <option value="after_invoice" ${timing === 'after_invoice' ? 'selected' : ''}>Sau khi xuất hóa đơn</option>
            </select>
            ${isSalesReadOnly ? `<input type="hidden" name="payment_terms[${index}][timing]" value="${timing}">` : ''}
        </td>
        <td class="p-2">
            <select name="payment_terms[${index}][required_before]" ${disabledAttr} class="w-full border border-gray-300 rounded px-2 py-1 text-sm ${bgClass || 'bg-white'} text-gray-800">
                <option value="before_order" ${requiredBefore === 'before_order' ? 'selected' : ''}>Trước khi đặt hàng</option>
                <option value="before_export" ${requiredBefore === 'before_export' ? 'selected' : ''}>Trước khi xuất hàng</option>
                <option value="after_delivery" ${requiredBefore === 'after_delivery' ? 'selected' : ''}>Sau khi giao hàng</option>
            </select>
            ${isSalesReadOnly ? `<input type="hidden" name="payment_terms[${index}][required_before]" value="${requiredBefore}">` : ''}
        </td>
        <td class="p-2">
            <select name="payment_terms[${index}][required_docs]" ${disabledAttr} class="w-full border border-gray-300 rounded px-2 py-1 text-sm ${bgClass || 'bg-white'} text-gray-800">
                <option value="unc" ${requiredDocs === 'unc' ? 'selected' : ''}>UNC</option>
                <option value="credit_note" ${requiredDocs === 'credit_note' ? 'selected' : ''}>Giấy báo có</option>
                <option value="other" ${requiredDocs === 'other' ? 'selected' : ''}>Chứng từ khác</option>
                <option value="none" ${requiredDocs === 'none' ? 'selected' : ''}>Không yêu cầu</option>
            </select>
            ${isSalesReadOnly ? `<input type="hidden" name="payment_terms[${index}][required_docs]" value="${requiredDocs}">` : ''}
        </td>
        <td class="p-2">
            <div class="flex items-center">
                <input type="number" name="payment_terms[${index}][due_days]" value="${dueDays}" required min="0"
                       class="w-16 border border-gray-300 rounded px-2 py-1 text-sm text-right bg-white text-gray-800">
                <span class="ml-1 text-xs text-gray-500">ngày</span>
            </div>
            <input type="hidden" name="payment_terms[${index}][is_blocking]" value="${isBlocking}">
            <input type="hidden" name="payment_terms[${index}][status]" value="${ms.status || 'unpaid'}">
            <input type="hidden" name="payment_terms[${index}][paid_amount]" value="${ms.paid_amount || 0}">
            <input type="hidden" name="payment_terms[${index}][confirmed_by]" value="${ms.confirmed_by || ''}">
            <input type="hidden" name="payment_terms[${index}][confirmed_at]" value="${ms.confirmed_at || ''}">
            <input type="hidden" name="payment_terms[${index}][proof_file_path]" value="${ms.proof_file_path || ''}">
            <input type="hidden" name="payment_terms[${index}][bod_approval_file_path]" value="${ms.bod_approval_file_path || ''}">
            <input type="hidden" name="payment_terms[${index}][delegated_to_id]" value="${ms.delegated_to_id || ''}">
        </td>
        <td class="p-2 text-center">
            ${isSalesReadOnly ? '' : `<button type="button" onclick="removePaymentMilestone(${index})" class="rounded p-1.5 text-red-600 hover:bg-red-50" title="Xóa đợt thanh toán"><i class="fas fa-trash"></i></button>`}
        </td>
    `;
    list.appendChild(row);
    calculateMilestoneAmounts();
    
    row.querySelector('.milestone-percent-input').addEventListener('input', function() {
        const totalValue = getContractTotal();
        const pct = parseFloat(this.value) || 0;
        const amtInput = row.querySelector('.milestone-amount-input');
        if (amtInput) {
            amtInput.value = formatMoney(Math.round(totalValue * pct / 100));
        }
        calculateMilestoneAmounts(true);
        switchMilestonePresetToCustom();
    });

    row.querySelector('.milestone-amount-input').addEventListener('input', function() {
        const cursorPos = this.selectionStart;
        const oldLength = this.value.length;
        
        const amt = unformatMoney(this.value);
        this.value = formatMoney(amt);
        
        const newLength = this.value.length;
        const diff = newLength - oldLength;
        if (this.setSelectionRange && cursorPos !== null) {
            this.setSelectionRange(cursorPos + diff, cursorPos + diff);
        }

        const totalValue = getContractTotal();
        const pctInput = row.querySelector('.milestone-percent-input');
        if (pctInput && totalValue > 0) {
            pctInput.value = (amt / totalValue * 100).toFixed(2);
        }
        calculateMilestoneAmounts(true);
        switchMilestonePresetToCustom();
    });
}

function addManualPaymentMilestone() {
    const container = document.getElementById('milestonesTableContainer');
    const currentPercentage = Array.from(document.querySelectorAll('.milestone-percent-input'))
        .reduce((total, input) => total + (parseFloat(input.value) || 0), 0);
    const remainingPercentage = Math.max(0, 100 - currentPercentage);
    // Số tiền phần còn lại tính trực tiếp (tổng đơn - các đợt đã nhập) để không lệch do làm tròn %
    const totalValue = getContractTotal();
    const currentAmount = Array.from(document.querySelectorAll('.milestone-amount-input'))
        .reduce((total, input) => total + unformatMoney(input.value), 0);
    const remainingAmount = totalValue > 0 ? Math.max(0, Math.round(totalValue - currentAmount)) : 0;

    if (container) container.classList.remove('hidden');
    addPaymentMilestone({
        milestone_name: `Đợt ${milestoneIndex + 1}`,
        percentage: Number(remainingPercentage.toFixed(2)),
        amount: remainingAmount || undefined,
        timing: 'after_contract',
        required_before: 'after_delivery',
        required_docs: 'none',
        due_days: 0,
        is_blocking: 'no',
    });
    switchMilestonePresetToCustom();
}

function removePaymentMilestone(index) {
    const row = document.getElementById(`milestone-row-${index}`);
    if (row) {
        row.remove();
        calculateMilestoneAmounts();
        switchMilestonePresetToCustom();
    }
}

function calculateMilestoneAmounts(fromManualInput = false) {
    const totalValue = getContractTotal();
    const rows = document.querySelectorAll('#milestoneList tr');
    let percentSum = 0;
    
    rows.forEach(row => {
        const pctInput = row.querySelector('.milestone-percent-input');
        const amtInput = row.querySelector('.milestone-amount-input');
        if (pctInput && amtInput) {
            let pct = parseFloat(pctInput.value) || 0;
            let amt = unformatMoney(amtInput.value);
            
            if (totalValue > 0) {
                if (!fromManualInput) {
                    if (amt > 0) {
                        pct = amt / totalValue * 100;
                        pctInput.value = pct.toFixed(2);
                    } else if (pct > 0) {
                        amt = Math.round(totalValue * pct / 100);
                        amtInput.value = formatMoney(amt);
                    }
                }
            }
            percentSum += pct;
        }
    });

    // Nhập theo số tiền: % làm tròn 2 số lẻ nên tổng có thể ra 99,99% / 100,01%.
    // Khi tổng số tiền đã đủ giá trị đơn hàng thì đợt cuối lấy phần % còn lại cho tròn 100%.
    const pctInputs = Array.from(document.querySelectorAll('#milestoneList .milestone-percent-input'));
    const amtInputs = Array.from(document.querySelectorAll('#milestoneList .milestone-amount-input'));
    const amountSum = amtInputs.reduce((t, i) => t + unformatMoney(i.value), 0);
    if (totalValue > 0 && pctInputs.length >= 2 && Math.abs(amountSum - totalValue) <= 1 && Math.abs(percentSum - 100) > 0.0001 && Math.abs(percentSum - 100) < 0.1) {
        const others = pctInputs.slice(0, -1).reduce((t, i) => t + (parseFloat(i.value) || 0), 0);
        pctInputs[pctInputs.length - 1].value = (100 - others).toFixed(2);
        percentSum = 100;
    }

    const indicator = document.getElementById('milestonePercentSumIndicator');
    if (indicator) {
        const missingPct = 100 - percentSum;
        const missingAmt = Math.max(0, Math.round(totalValue - amountSum));
        if (Math.abs(missingPct) <= 0.01) {
            indicator.innerText = `Tổng tỷ lệ: 100% ✓`;
            indicator.className = 'text-sm font-semibold text-green-600';
        } else if (missingPct > 0) {
            indicator.innerText = `Tổng tỷ lệ: ${percentSum.toFixed(2)}% · còn thiếu ${missingPct.toFixed(2)}%` + (totalValue > 0 ? ` (${formatMoney(missingAmt)} ₫)` : '') + ` → bấm "Thêm đợt thanh toán" để thêm phần còn lại`;
            indicator.className = 'text-sm font-semibold text-red-600';
        } else {
            indicator.innerText = `Tổng tỷ lệ: ${percentSum.toFixed(2)}% · vượt ${Math.abs(missingPct).toFixed(2)}%, vui lòng giảm lại`;
            indicator.className = 'text-sm font-semibold text-red-600';
        }
    }
}

function switchMilestonePresetToCustom() {
    const presetSelect = document.getElementById('milestonePresetSelect');
    if (presetSelect && presetSelect.value !== 'custom' && presetSelect.value !== '') {
        presetSelect.value = 'custom';
    }
}

// --- Start of Quick Add Customer Modal Script ---
let modalContactCount = 1;

function updateModalContactHeaders() {
    const cards = $('#modalContactsContainer .modal-contact-card');
    cards.each(function(idx, el) {
        $(el).find('.contact-label').text(`Người liên hệ #${idx + 1}`);
        if (cards.length > 1) {
            $(el).find('.btn-remove-modal-contact').removeClass('hidden');
        } else {
            $(el).find('.btn-remove-modal-contact').addClass('hidden');
        }
    });
}

$(document).on('click', '#modalAddContactBtn', function(e) {
    e.preventDefault();
    const newIndex = modalContactCount++;
    const contactCardHtml = `
        <div class="modal-contact-card p-3 border border-gray-200 rounded-lg bg-gray-50/50 mt-3" data-contact-index="${newIndex}">
            <div class="flex justify-between items-center mb-2">
                <span class="text-xs font-bold text-gray-500 uppercase contact-label">Người liên hệ #${newIndex + 1}</span>
                <div class="flex items-center gap-3">
                    <label class="flex items-center cursor-pointer">
                        <input type="radio" name="modal_primary_contact" value="${newIndex}" class="form-radio text-primary h-3.5 w-3.5">
                        <span class="ml-1.5 text-xs text-gray-600">Liên hệ chính</span>
                    </label>
                    <button type="button" class="btn-remove-modal-contact text-red-400 hover:text-red-600 transition-colors">
                        <i class="fas fa-trash text-xs"></i>
                    </button>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Họ & Tên <span class="text-red-500">*</span></label>
                    <input type="text" class="contact-name w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-primary" placeholder="Nhập họ tên...">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Chức vụ <span class="text-red-500">*</span></label>
                    <input type="text" class="contact-position w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-primary" placeholder="VD: Giám đốc...">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Số điện thoại <span class="text-red-500">*</span></label>
                    <input type="text" class="contact-phone w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-primary" placeholder="Nhập SĐT...">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Email <span class="text-red-500">*</span></label>
                    <input type="email" class="contact-email w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-primary" placeholder="email@example.com">
                </div>
            </div>
        </div>
    `;
    $('#modalContactsContainer').append(contactCardHtml);
    updateModalContactHeaders();
});

$(document).on('click', '.btn-remove-modal-contact', function(e) {
    e.preventDefault();
    const card = $(this).closest('.modal-contact-card');
    const wasChecked = card.find('input[name="modal_primary_contact"]').is(':checked');
    card.remove();
    if (wasChecked) {
        $('#modalContactsContainer .modal-contact-card').first().find('input[name="modal_primary_contact"]').prop('checked', true);
    }
    updateModalContactHeaders();
});

$(document).on('click', '#btn-modal-search-tax', async function(e) {
    e.preventDefault();
    const taxCode = $('#customerModalForm input[name="tax_code"]').val().trim();
    if (!taxCode) {
        Swal.fire({
            icon: 'warning',
            title: 'Thông báo',
            text: 'Vui lòng nhập mã số thuế trước khi tra cứu',
            confirmButtonColor: '#3085d6',
        });
        return;
    }

    const btn = $(this);
    const originalIcon = btn.html();
    btn.html('<i class="fas fa-spinner fa-spin text-primary"></i>').prop('disabled', true);

    try {
        const response = await fetch(`https://api.vietqr.io/v2/business/${taxCode}`);
        const data = await response.json();
        
        if (data.code === '00' && data.data) {
            const biz = data.data;
            if (biz.name) {
                $('#customerModalForm input[name="name"]').val(biz.name);
            }
            if (biz.address) {
                $('#customerModalForm input[name="address"]').val(biz.address);
            }
            Swal.fire({
                icon: 'success',
                title: 'Thành công',
                text: 'Đã lấy được thông tin doanh nghiệp',
                timer: 1500,
                showConfirmButton: false
            });
        } else {
            throw new Error(data.desc || 'Không tìm thấy thông tin cho mã số thuế này');
        }
    } catch (error) {
        console.error('Tax lookup error:', error);
        Swal.fire({
            icon: 'error',
            title: 'Lỗi tra cứu',
            text: error.message || 'Có lỗi xảy ra khi tra cứu mã số thuế',
            confirmButtonColor: '#d33',
        });
    } finally {
        btn.html(originalIcon).prop('disabled', false);
    }
});

$(document).on('click', '#btn-quick-add-customer', function(e) {
    e.preventDefault();
    $('select[name="customer_id"]').select2('close');
    $('#addCustomerModal').removeClass('hidden');
    const select2Search = $('.select2-search__field').val() || '';
    if (select2Search) {
        $('#customerModalForm input[name="name"]').val(select2Search);
    }
});

function resetCustomerModal() {
    $('#addCustomerModal').addClass('hidden');
    $('#customerModalForm')[0].reset();
    $('#modalErrors').addClass('hidden').html('');
    const container = $('#modalContactsContainer');
    container.find('.modal-contact-card').slice(1).remove();
    const firstCard = container.find('.modal-contact-card').first();
    firstCard.attr('data-contact-index', '0');
    firstCard.find('input[name="modal_primary_contact"]').val('0').prop('checked', true);
    firstCard.find('.contact-name').val('');
    firstCard.find('.contact-position').val('');
    firstCard.find('.contact-phone').val('');
    firstCard.find('.contact-email').val('');
    modalContactCount = 1;
    updateModalContactHeaders();
}

$('#closeCustomerModal, #cancelCustomerBtn, #modalOverlay').on('click', function() {
    resetCustomerModal();
});

$('#saveCustomerBtn').on('click', async function() {
    const form = $('#customerModalForm');
    const saveBtn = $(this);
    const errorsDiv = $('#modalErrors');

    const name = form.find('input[name="name"]').val().trim();
    const taxCode = form.find('input[name="tax_code"]').val().trim();
    const abvName = form.find('input[name="abv_name"]').val().trim();

    if (!name || !taxCode || !abvName) {
        errorsDiv.removeClass('hidden').html('Vui lòng điền đầy đủ các thông tin bắt buộc của doanh nghiệp (*).');
        return;
    }

    const contacts = [];
    let contactsValid = true;

    $('#modalContactsContainer .modal-contact-card').each(function() {
        const card = $(this);
        const cName = card.find('.contact-name').val().trim();
        const cPosition = card.find('.contact-position').val().trim();
        const cPhone = card.find('.contact-phone').val().trim();
        const cEmail = card.find('.contact-email').val().trim();
        const isPrimary = card.find('input[name="modal_primary_contact"]').is(':checked') ? 1 : 0;

        if (!cName || !cPosition || !cPhone || !cEmail) {
            contactsValid = false;
            return false;
        }

        contacts.push({
            name: cName,
            position: cPosition,
            phone: cPhone,
            email: cEmail,
            is_primary: isPrimary
        });
    });

    if (!contactsValid || contacts.length === 0) {
        errorsDiv.removeClass('hidden').html('Vui lòng điền đầy đủ các trường thông tin bắt buộc (*) của tất cả người liên hệ.');
        return;
    }

    saveBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1.5"></i> Đang lưu...');
    $('#cancelCustomerBtn').prop('disabled', true);
    errorsDiv.addClass('hidden').html('');

    try {
        const response = await fetch("{{ route('customers.store-ajax') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                name: name,
                tax_code: taxCode,
                abv_name: abvName,
                phone: form.find('input[name="phone"]').val().trim(),
                email: form.find('input[name="email"]').val().trim(),
                address: form.find('input[name="address"]').val().trim(),
                contacts: contacts
            })
        });

        const result = await response.json();

        if (response.ok && result.success) {
            const customer = result.customer;
            const displayName = customer.name + (customer.code ? ' (' + customer.code + ')' : '');
            const newOption = new Option(displayName, customer.id, true, true);
            newOption.dataset.taxCode = customer.tax_code || '';
            newOption.dataset.abvName = customer.abv_name || '';
            newOption.dataset.debtDays = customer.debt_days || '0';
            newOption.dataset.paymentTerms = JSON.stringify(customer.payment_terms || null);
            
            $('select[name="customer_id"]').append(newOption).trigger('change');
            resetCustomerModal();
            Swal.fire({
                icon: 'success',
                title: 'Thành công',
                text: 'Đã thêm khách hàng mới thành công!',
                timer: 2000,
                showConfirmButton: false
            });
        } else {
            let errorMsg = result.message || 'Có lỗi xảy ra khi tạo khách hàng.';
            if (result.errors) {
                errorMsg = Object.values(result.errors).flat().join('<br>');
            }
            errorsDiv.removeClass('hidden').html(errorMsg);
        }
    } catch (error) {
        console.error('Error adding customer:', error);
        errorsDiv.removeClass('hidden').html('Có lỗi kết nối mạng. Vui lòng thử lại.');
    } finally {
        saveBtn.prop('disabled', false).html('<i class="fas fa-save mr-1.5 mt-0.5"></i> Lưu');
        $('#cancelCustomerBtn').prop('disabled', false);
    }
});

// Single contact modal handlers
$(document).on('click', '#btn-quick-add-contact', function(e) {
    e.preventDefault();
    const customerId = $('select[name="customer_id"]').val();
    if (!customerId) {
        Swal.fire({
            icon: 'warning',
            title: 'Thông báo',
            text: 'Vui lòng chọn Khách hàng trước khi thêm người phụ trách mới',
        });
        return;
    }
    $('#addSingleContactModal').removeClass('hidden');
});

function resetSingleContactModal() {
    $('#addSingleContactModal').addClass('hidden');
    $('#singleContactModalForm')[0].reset();
    $('#singleContactModalErrors').addClass('hidden').html('');
}

$('#closeSingleContactModal, #cancelSingleContactBtn, #singleContactModalOverlay').on('click', function() {
    resetSingleContactModal();
});

$('#saveSingleContactBtn').on('click', async function() {
    const customerId = $('select[name="customer_id"]').val();
    if (!customerId) return;

    const form = $('#singleContactModalForm');
    const saveBtn = $(this);
    const errorsDiv = $('#singleContactModalErrors');

    const name = form.find('input[name="name"]').val().trim();
    const position = form.find('input[name="position"]').val().trim();
    const phone = form.find('input[name="phone"]').val().trim();
    const email = form.find('input[name="email"]').val().trim();

    if (!name || !position || !phone || !email) {
        errorsDiv.removeClass('hidden').html('Vui lòng điền đầy đủ các thông tin bắt buộc (*).');
        return;
    }

    saveBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1.5"></i> Đang lưu...');
    $('#cancelSingleContactBtn').prop('disabled', true);
    errorsDiv.addClass('hidden').html('');

    try {
        const response = await fetch(`/ajax/customers/${customerId}/contacts`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                first_name: name,
                position: position,
                phone: phone,
                email: email
            })
        });

        const result = await response.json();

        if (response.ok && result.success) {
            resetSingleContactModal();
            loadContacts(customerId, result.contact.id);
            Swal.fire({
                icon: 'success',
                title: 'Thành công',
                text: 'Đã thêm người phụ trách mới thành công!',
                timer: 2000,
                showConfirmButton: false
            });
        } else {
            let errorMsg = result.message || 'Có lỗi xảy ra khi tạo người phụ trách.';
            if (result.errors) {
                errorMsg = Object.values(result.errors).flat().join('<br>');
            }
            errorsDiv.removeClass('hidden').html(errorMsg);
        }
    } catch (error) {
        console.error('Error adding contact:', error);
        errorsDiv.removeClass('hidden').html('Có lỗi kết nối mạng. Vui lòng thử lại.');
    } finally {
        saveBtn.prop('disabled', false).html('<i class="fas fa-save mr-1.5 mt-0.5"></i> Lưu');
        $('#cancelSingleContactBtn').prop('disabled', false);
    }
});

// Available Stock picker for Sales Order Edit
function openEditStockPickerModal() {
    document.getElementById('editStockPickerModal').classList.remove('hidden');
    searchEditAvailableStock('');
}

function closeEditStockPickerModal() {
    document.getElementById('editStockPickerModal').classList.add('hidden');
}

function searchEditAvailableStock(query) {
    const list = document.getElementById('editStockPickerList');
    fetch(`/api/products/available-stock?q=${encodeURIComponent(query)}`)
        .then(res => res.json())
        .then(data => {
            if (!data || data.length === 0) {
                list.innerHTML = '<div class="text-center py-6 text-gray-400 text-xs">Bạn hiện không giữ sản phẩm nào có sẵn trong kho</div>';
                return;
            }
            list.innerHTML = data.map(item => `
                <div class="flex items-center justify-between p-3.5 hover:bg-emerald-50/60 rounded-xl border border-gray-100 mb-2.5 transition-colors">
                    <div>
                        <div class="font-bold text-xs text-gray-900">${item.name}</div>
                        <div class="text-[11px] text-gray-500 font-mono">Mã: ${item.code} | ĐVT: ${item.unit}</div>
                        <div class="text-[11px] text-emerald-700 font-semibold mt-0.5">
                            <i class="fas fa-warehouse mr-1"></i>Tồn bạn đang giữ: <span class="font-bold">${item.in_stock_quantity}</span> (${item.warehouses_detail})
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="text-right">
                            <div class="text-xs font-bold text-gray-900">${new Intl.NumberFormat('vi-VN').format(item.price)} đ</div>
                            <div class="text-[10px] text-gray-400">BH: ${item.warranty_months} tháng</div>
                        </div>
                        <button type="button" onclick="selectStockItemForEdit(${JSON.stringify(item).replace(/"/g, '&quot;')})"
                                class="px-3.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg shadow-xs transition-colors">
                            <i class="fas fa-plus mr-1"></i> Chọn
                        </button>
                    </div>
                </div>
            `).join('');
        })
        .catch(() => {
            list.innerHTML = '<div class="text-center py-6 text-red-500 text-xs">Lỗi tải danh sách sản phẩm</div>';
        });
}

function selectStockItemForEdit(item) {
    item.is_from_stock = 1;
    addProductRow(item);
    closeEditStockPickerModal();
}
</script>

<!-- Modal Chọn Hàng Sẵn Kho khi Chỉnh sửa Đơn hàng -->
<div id="editStockPickerModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full max-h-[85vh] flex flex-col overflow-hidden">
        <div class="p-4 border-b border-gray-100 flex justify-between items-center bg-emerald-50">
            <h3 class="text-sm font-bold text-emerald-900 flex items-center gap-2">
                <i class="fas fa-boxes-stacked text-emerald-600"></i> Chọn hàng có sẵn trong kho / Hàng đang giữ
            </h3>
            <button onclick="closeEditStockPickerModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="p-4 border-b border-gray-100 bg-gray-50">
            <input type="text" id="editStockSearchInput" onkeyup="searchEditAvailableStock(this.value)" placeholder="Tìm kiếm theo tên sản phẩm, mã part..."
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-emerald-500 outline-none">
        </div>
        <div class="p-4 overflow-y-auto flex-1 max-h-96" id="editStockPickerList">
            <div class="text-center py-6 text-gray-400 text-xs">Đang tải danh sách hàng sẵn kho...</div>
        </div>
    </div>
</div>


<script>
    // Tự điền Tên tiếng Anh SI / POS-ID khi chọn Khách hàng (Partner/SI)
    $(document).on('change', 'select[name="customer_id"]', function () {
        const opt = this.options[this.selectedIndex];
        if (!opt || !opt.value) return;
        // Chọn lại dự án có cùng khách hàng -> không ghi đè Tên tiếng Anh / POS-ID đang có
        if (this.dataset.siCustomerId === undefined) this.dataset.siCustomerId = '{{ $sale->customer_id }}';
        if (this.dataset.siCustomerId === String(opt.value)) return;
        this.dataset.siCustomerId = String(opt.value);
        const nameEn = document.getElementById('si_name_en');
        const posId = document.getElementById('si_pos_id');
        if (nameEn) nameEn.value = opt.dataset.nameEn || '';
        if (posId) posId.value = opt.dataset.posId || '';
    });
</script>
@endpush
