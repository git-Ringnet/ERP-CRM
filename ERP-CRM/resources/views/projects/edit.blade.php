@extends('layouts.app')

@section('title', 'Chỉnh sửa dự án')
@section('page-title', 'Chỉnh sửa dự án: ' . $project->code)

@section('content')
    <div class="max-w-8xl space-y-6">
        @if($project->registration_status === 'incomplete' || $project->intake_status === 'incomplete' || $project->registration_status === 'duplicate')
            <div class="bg-amber-50 border-l-4 border-amber-500 p-4 rounded-r-lg shadow-sm">
                <div class="flex items-start gap-3">
                    <i class="fas fa-exclamation-triangle text-amber-500 text-lg mt-0.5"></i>
                    <div>
                        <h4 class="font-bold text-amber-900 text-sm">DỰ ÁN ĐANG ĐƯỢC HOÀN TRẢ / YÊU CẦU BỔ SUNG THÔNG TIN ĐĂNG KÝ</h4>
                        <p class="text-xs text-amber-800 mt-1 font-medium">Lý do / yêu cầu từ PO/PM Team: <span class="italic font-mono text-amber-900">"{{ $project->intake_note ?? 'Vui lòng bổ sung đầy đủ thông tin.' }}"</span></p>
                        <p class="text-xs text-amber-700 mt-1">Sau khi cập nhật đầy đủ và lưu lại, dự án sẽ được tự động gửi lại cho PO/PM Team xử lý tiếp.</p>
                    </div>
                </div>
            </div>
        @endif

        <form id="project_form" action="{{ route('projects.update', $project) }}" method="POST" enctype="multipart/form-data"
            data-draft-key="project-edit-{{ $project->id }}" data-draft-user="{{ auth()->id() }}" data-draft-has-old="{{ ($errors->any() || session()->hasOldInput()) ? 1 : 0 }}">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Cột trái: 4 Sections -->
                <div class="lg:col-span-2 space-y-6">

                    <!-- Section A: Distributor Information -->
                    <div class="bg-white rounded-lg border border-gray-200 p-6">
                        <h2 class="text-lg font-semibold text-gray-800 mb-4 pb-2 border-b border-gray-100">
                            <i class="fas fa-building mr-2 text-blue-600"></i>Distributor Information
                        </h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    Vendor <span class="text-red-500">*</span>
                                </label>
                                <select name="vendor_id" id="vendor_id" required onchange="checkVendorRequirement()"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                                    <option value="">-- Chọn Vendor --</option>
                                    @foreach($suppliers as $supplier)
                                        <option value="{{ $supplier->id }}" 
                                            data-name="{{ $supplier->name }}"
                                            data-code="{{ $supplier->code ?? '' }}"
                                            data-team="{{ $supplier->assigned_team ?? '' }}"
                                            data-assigned-team="{{ $supplier->assigned_team ?? '' }}"
                                            {{ old('vendor_id', $project->vendor_id) == $supplier->id ? 'selected' : '' }}>
                                            {{ $supplier->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Distributor</label>
                                <input type="text" name="distributor" value="{{ old('distributor', $project->distributor ?: 'Tech Horizon Corporation') }}"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                            </div>
                            <!-- Người phụ trách chính (Mặc định: Người tạo) -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    P.I.C chính (Người tạo) <span class="text-red-500">*</span>
                                </label>
                                <div class="relative">
                                    <input type="text" name="distributor_am" value="{{ old('distributor_am', $project->distributor_am) }}" readonly
                                        class="w-full border border-gray-200 rounded-lg px-3 py-2 bg-gray-50 text-gray-700 text-sm font-medium cursor-not-allowed">
                                    <span class="absolute right-2.5 top-2.5 text-[10px] font-semibold text-blue-700 bg-blue-100 px-2 py-0.5 rounded-full">Chính</span>
                                </div>
                                <p class="text-xs text-gray-500 mt-1">Người đăng ký dự án ban đầu.</p>
                            </div>
                            <!-- Người phụ trách thứ 2 (P.I.C phụ) -->
                            @can('updateSecondaryPic', $project)
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1 flex items-center justify-between">
                                    <span>Người phụ trách thứ 2 (P.I.C phụ)</span>
                                    <span class="text-xs font-normal text-gray-400">Không bắt buộc</span>
                                </label>

                                @php
                                    $secondaryPicItems = $managers->filter(fn($m) => $m->id !== (int)$project->manager_id)->map(function($m) {
                                        return [
                                            'id' => (string)$m->id,
                                            'name' => $m->name,
                                            'email' => $m->email ?? '',
                                            'dept' => $m->department ?? '',
                                            'searchKey' => Str::slug($m->name . ' ' . ($m->email ?? '') . ' ' . ($m->department ?? ''), ' ') . ' ' . mb_strtolower($m->name . ' ' . ($m->email ?? '') . ' ' . ($m->department ?? '')),
                                        ];
                                    })->values();
                                @endphp

                                <script>
                                    if (typeof window.projectSecondaryPicComponent !== 'function') {
                                        window.projectSecondaryPicComponent = function(items, initialId) {
                                            return {
                                                open: false,
                                                search: '',
                                                selectedId: initialId ? String(initialId) : '',
                                                items: Array.isArray(items) ? items : [],
                                                get selectedItem() {
                                                    return this.items.find(i => String(i.id) === String(this.selectedId)) || null;
                                                },
                                                get filteredItems() {
                                                    if (!this.search || !this.search.trim()) return this.items;
                                                    const q = this.search.toLowerCase().trim();
                                                    const qSlug = q.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'd');
                                                    return this.items.filter(i => {
                                                        const key = (i.searchKey || '').toLowerCase();
                                                        return key.includes(q) || key.includes(qSlug) || (i.name && i.name.toLowerCase().includes(q)) || (i.email && i.email.toLowerCase().includes(q));
                                                    });
                                                },
                                                select(id) {
                                                    this.selectedId = id ? String(id) : '';
                                                    this.open = false;
                                                    this.search = '';
                                                    if (id) {
                                                        const cb = document.querySelector('.follower-checkbox[value="' + id + '"]');
                                                        if (cb && cb.checked) {
                                                            cb.checked = false;
                                                            if (typeof updateFollowerCount === 'function') updateFollowerCount();
                                                        }
                                                    }
                                                },
                                                clear() {
                                                    this.selectedId = '';
                                                    this.search = '';
                                                }
                                            };
                                        };
                                    }
                                </script>

                                <div class="relative" x-data="projectSecondaryPicComponent(@js($secondaryPicItems), '{{ old('secondary_manager_id', $project->secondary_manager_id ?? '') }}')">
                                    <!-- Hidden Input for Form Submission -->
                                    <input type="hidden" name="secondary_manager_id" :value="selectedId" id="secondary_manager_id">

                                    <!-- Trigger Button / Display Box -->
                                    <button type="button" @click="open = !open; if(open) $nextTick(() => $refs.searchInput.focus())"
                                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white flex items-center justify-between text-left focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-purple-500 transition-all shadow-2xs hover:border-gray-400">
                                        <div class="flex items-center gap-2 truncate min-w-0">
                                            <template x-if="selectedItem">
                                                <div class="flex items-center gap-2 truncate">
                                                    <div class="w-6 h-6 rounded-full bg-purple-100 text-purple-700 flex items-center justify-center text-xs font-bold shrink-0"
                                                         x-text="(selectedItem.name || 'U').charAt(0).toUpperCase()"></div>
                                                    <div class="truncate">
                                                        <span class="font-medium text-gray-800" x-text="selectedItem.name"></span>
                                                        <span class="text-xs text-gray-500" x-text="' (' + (selectedItem.dept ? selectedItem.dept + ' • ' : '') + selectedItem.email + ')'"></span>
                                                    </div>
                                                </div>
                                            </template>
                                            <template x-if="!selectedItem">
                                                <span class="text-gray-400">-- Để trống (Chỉ 1 người phụ trách) --</span>
                                            </template>
                                        </div>
                                        <div class="flex items-center gap-1.5 shrink-0 ml-2">
                                            <template x-if="selectedItem">
                                                <span role="button" @click.stop="clear()" class="text-gray-400 hover:text-red-500 p-0.5 rounded transition-colors" title="Bỏ chọn">
                                                    <i class="fas fa-times text-xs"></i>
                                                </span>
                                            </template>
                                            <i class="fas fa-chevron-down text-xs text-gray-400 transition-transform duration-200" :class="{'rotate-180': open}"></i>
                                        </div>
                                    </button>

                                    <!-- Dropdown Menu with Search -->
                                    <div x-show="open" 
                                         @click.away="open = false" 
                                         @keydown.escape.window="open = false"
                                         x-transition:enter="transition ease-out duration-100"
                                         x-transition:enter-start="transform opacity-0 scale-95"
                                         x-transition:enter-end="transform opacity-100 scale-100"
                                         x-transition:leave="transition ease-in duration-75"
                                         x-transition:leave-start="transform opacity-100 scale-100"
                                         x-transition:leave-end="transform opacity-0 scale-95"
                                         class="absolute z-50 mt-1 w-full bg-white rounded-xl shadow-xl border border-gray-200 overflow-hidden"
                                         style="display: none;">
                                        
                                        <!-- Search Input -->
                                        <div class="p-2 border-b border-gray-100 bg-gray-50/70">
                                            <div class="relative">
                                                <span class="absolute inset-y-0 left-0 flex items-center pl-2.5 pointer-events-none text-gray-400">
                                                    <i class="fas fa-search text-xs"></i>
                                                </span>
                                                <input type="text" x-ref="searchInput" x-model="search"
                                                    placeholder="Tìm nhanh theo tên, email, bộ phận..."
                                                    class="w-full pl-8 pr-7 py-1.5 text-xs border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-purple-500 focus:outline-none bg-white">
                                                <button type="button" x-show="search.length > 0" @click="search = ''; $refs.searchInput.focus()"
                                                    class="absolute inset-y-0 right-0 flex items-center pr-2.5 text-gray-400 hover:text-gray-600">
                                                    <i class="fas fa-times text-xs"></i>
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Options List -->
                                        <div class="max-h-60 overflow-y-auto divide-y divide-gray-50 text-xs">
                                            <!-- Option: Để trống -->
                                            <div @click="select('')"
                                                :class="!selectedId ? 'bg-purple-50 text-purple-800 font-semibold' : 'text-gray-600 hover:bg-gray-50'"
                                                class="px-3 py-2 cursor-pointer flex items-center justify-between transition-colors">
                                                <span class="italic text-gray-500">-- Để trống (Chỉ 1 người phụ trách) --</span>
                                                <i class="fas fa-check text-purple-600 text-xs" x-show="!selectedId"></i>
                                            </div>

                                            <!-- Filtered Items -->
                                            <template x-for="item in filteredItems" :key="item.id">
                                                <div @click="select(item.id)"
                                                    :class="String(selectedId) === String(item.id) ? 'bg-purple-50 text-purple-900 font-semibold' : 'text-gray-700 hover:bg-gray-50'"
                                                    class="px-3 py-2 cursor-pointer flex items-center justify-between gap-2 transition-colors">
                                                    <div class="flex items-center gap-2.5 min-w-0">
                                                        <div class="w-6 h-6 rounded-full bg-purple-100 text-purple-700 flex items-center justify-center text-[11px] font-bold shrink-0"
                                                             x-text="(item.name || 'U').charAt(0).toUpperCase()"></div>
                                                        <div class="min-w-0 truncate">
                                                            <div class="font-medium truncate text-gray-800" x-text="item.name"></div>
                                                            <div class="text-[11px] text-gray-400 truncate flex items-center gap-1">
                                                                <span class="text-purple-600 font-semibold" x-show="item.dept" x-text="item.dept"></span>
                                                                <span x-show="item.dept && item.email">&bull;</span>
                                                                <span x-text="item.email"></span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <i class="fas fa-check text-purple-600 text-xs shrink-0" x-show="String(selectedId) === String(item.id)"></i>
                                                </div>
                                            </template>

                                            <!-- Empty state -->
                                            <div x-show="filteredItems.length === 0" class="p-4 text-center text-gray-400 italic">
                                                <i class="fas fa-user-slash text-base mb-1 block text-gray-300"></i>
                                                Không tìm thấy nhân sự phù hợp
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <p class="text-xs text-gray-500 mt-1">Cả 2 người đều thấy và có quyền chỉnh sửa dự án.</p>
                                @error('secondary_manager_id') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                            @else
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1 flex items-center justify-between">
                                    <span>Người phụ trách thứ 2 (P.I.C phụ)</span>
                                    <span class="text-xs font-normal text-gray-400">Cố định</span>
                                </label>
                                <div class="relative">
                                    <input type="text" value="{{ $project->secondaryManager?->name ?? 'Chưa phân công' }}" readonly
                                        class="w-full border border-gray-200 rounded-lg px-3 py-2 bg-gray-50 text-gray-700 text-sm font-medium cursor-not-allowed">
                                    @if($project->secondaryManager)
                                        <span class="absolute right-2.5 top-2.5 text-[10px] font-semibold text-purple-700 bg-purple-100 px-2 py-0.5 rounded-full">Phụ</span>
                                    @endif
                                </div>
                                <p class="text-xs text-gray-400 mt-1">Người theo dõi không có quyền thay đổi người phụ trách.</p>
                            </div>
                            @endcan

                            <!-- Người theo dõi / tham gia dự án -->
                            <div class="md:col-span-2 mt-2 pt-3 border-t border-gray-100">
                                @php
                                    $currentFollowerIds = old('follower_ids', $project->followers ? $project->followers->pluck('id')->toArray() : []);
                                @endphp
                                <input type="hidden" name="follower_ids_submitted" value="1">
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-2 pb-2 border-b border-gray-100">
                                    <div class="flex items-center gap-2">
                                        <label class="text-sm font-semibold text-gray-800 flex items-center">
                                            <i class="fas fa-users mr-2 text-purple-600"></i>Người theo dõi / tham gia dự án
                                        </label>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-purple-100 text-purple-700">
                                            Đã chọn: <span id="followerCount" class="ml-1 font-bold">{{ count($currentFollowerIds) }}</span>&nbsp;người
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-2 text-xs">
                                        <button type="button" onclick="selectAllFollowers(true)" class="text-purple-600 hover:text-purple-800 font-semibold hover:underline">
                                            <i class="fas fa-check-double mr-1"></i>Chọn tất cả
                                        </button>
                                        <span class="text-gray-300">|</span>
                                        <button type="button" onclick="selectAllFollowers(false)" class="text-gray-500 hover:text-gray-700 font-semibold hover:underline">
                                            <i class="fas fa-times mr-1"></i>Bỏ chọn tất cả
                                        </button>
                                    </div>
                                </div>
                                <p class="text-xs text-gray-500 mb-3">
                                    * Cho phép chọn nhiều nhân sự cùng tham gia theo dõi dự án qua danh sách sortlist (không gõ tay). Người theo dõi sẽ thấy dự án trong danh sách cá nhân, nhận thông báo cập nhật, có quyền cập nhật tiến độ, trao đổi note, tạo báo giá và tạo đơn hàng.
                                </p>

                                <!-- Search bar -->
                                <div class="relative mb-3">
                                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-gray-400">
                                        <i class="fas fa-search text-xs"></i>
                                    </span>
                                    <input type="text" id="followerSearchInput" placeholder="Tìm kiếm nhanh nhân sự theo tên, bộ phận, email..."
                                        oninput="filterFollowers(this.value)"
                                        class="w-full pl-9 pr-8 py-2 text-xs border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-purple-500 focus:outline-none transition-all shadow-xs bg-white">
                                    <button type="button" id="clearFollowerSearchBtn" onclick="clearFollowerSearch()" class="hidden absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600">
                                        <i class="fas fa-times text-xs"></i>
                                    </button>
                                </div>

                                <!-- Follower Sortlist Grid -->
                                <div id="followerListContainer" class="border border-gray-200 rounded-lg p-3 max-h-60 overflow-y-auto grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2 bg-gray-50">
                                    @foreach($managers as $m)
                                        @if($m->id !== (int)$project->manager_id)
                                            <label class="follower-card inline-flex items-center gap-2.5 text-xs bg-white p-2.5 rounded-lg border border-gray-200 hover:border-purple-300 hover:shadow-xs cursor-pointer transition-all select-none"
                                                data-search="{{ Str::slug($m->name . ' ' . ($m->department ?? '') . ' ' . ($m->email ?? ''), ' ') }} {{ mb_strtolower($m->name) }} {{ mb_strtolower($m->department ?? '') }} {{ mb_strtolower($m->email ?? '') }}">
                                                <input type="checkbox" name="follower_ids[]" value="{{ $m->id }}"
                                                    {{ (is_array($currentFollowerIds) && in_array($m->id, $currentFollowerIds)) ? 'checked' : '' }}
                                                    onchange="updateFollowerCount()"
                                                    class="follower-checkbox rounded text-purple-600 focus:ring-purple-500 w-4 h-4 cursor-pointer">
                                                <div class="min-w-0 flex-1">
                                                    <div class="font-medium text-gray-800 truncate">{{ $m->name }}</div>
                                                    <div class="text-[11px] text-gray-400 truncate flex items-center gap-1">
                                                        @if($m->department)
                                                            <span class="text-purple-600 font-semibold">{{ $m->department }}</span>
                                                        @endif
                                                        @if($m->email)
                                                            <span class="truncate">&bull; {{ $m->email }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </label>
                                        @endif
                                    @endforeach
                                </div>
                                <div id="noFollowerFound" class="hidden text-center py-6 text-xs text-gray-500 bg-gray-50 border border-gray-200 rounded-lg mt-1">
                                    <i class="fas fa-user-slash text-gray-300 text-lg mb-1 block"></i>
                                    Không tìm thấy nhân sự nào khớp với từ khóa tìm kiếm.
                                </div>
                                @error('follower_ids') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>

                    <!-- Section B: End-User Information -->
                    <div class="bg-white rounded-lg border border-gray-200 p-6">
                        <h2 class="text-lg font-semibold text-gray-800 mb-4 pb-2 border-b border-gray-100">
                            <i class="fas fa-user-tie mr-2 text-green-600"></i>End-User Information
                        </h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">End-user (Vietnamese name) <span class="text-red-500">*</span></label>
                                <input type="text" name="eu_name_vi" value="{{ old('eu_name_vi', $project->eu_name_vi) }}" required
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('eu_name_vi') border-red-500 @enderror">
                                @error('eu_name_vi') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">End-user (English name) <span class="text-red-500">*</span></label>
                                <input type="text" name="eu_name_en" value="{{ old('eu_name_en', $project->eu_name_en) }}" required
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('eu_name_en') border-red-500 @enderror">
                                @error('eu_name_en') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Website/Tax Code <span class="text-red-500">*</span></label>
                                <input type="text" name="eu_tax_code" id="eu_tax_code" value="{{ old('eu_tax_code', $project->eu_tax_code) }}" required
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('eu_tax_code') border-red-500 @enderror">
                                @error('eu_tax_code') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                                <div id="eu_tax_warning" class="hidden mt-2 bg-yellow-50 border border-yellow-300 rounded-lg p-3">
                                    <div class="flex items-start gap-2">
                                        <i class="fas fa-exclamation-triangle text-yellow-500 mt-0.5"></i>
                                        <div class="text-sm">
                                            <p class="font-semibold text-yellow-800">MST này đã tồn tại trong hệ thống!</p>
                                            <p class="text-yellow-700 mt-1" id="eu_tax_warning_detail"></p>
                                            <p class="text-yellow-600 text-xs mt-1">Nếu tiếp tục, thông tin khách hàng sẽ được cập nhật theo dữ liệu mới.</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Address <span class="text-red-500">*</span></label>
                                <input type="text" name="address" value="{{ old('address', $project->address) }}" required
                                    placeholder="Địa chỉ End-User"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('address') border-red-500 @enderror">
                                @error('address') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                            <!-- Province -->
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    Tỉnh / Thành phố <span class="text-red-500">*</span>
                                </label>
                                <select name="eu_province" id="eu_province" required
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('eu_province') border-red-500 @enderror">
                                    <option value="">-- Chọn Tỉnh / Thành phố --</option>
                                </select>
                                @error('eu_province') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Industry</label>
                                @php
                                    $isCustomIndustry = !empty($project->eu_industry) && !array_key_exists($project->eu_industry, $industries);
                                    $selectedIndustryKey = $isCustomIndustry ? 'other' : $project->eu_industry;
                                    $customIndustryValue = $isCustomIndustry ? $project->eu_industry : '';
                                @endphp
                                <select name="eu_industry" id="eu_industry" required
                                    onchange="toggleIndustryOther()"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('eu_industry') border-red-500 @enderror">
                                    <option value="">-- Chọn ngành nghề --</option>
                                    @foreach($industries as $key => $label)
                                        <option value="{{ $key }}" {{ old('eu_industry', $selectedIndustryKey) == $key ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('eu_industry') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror

                                <div id="eu_industry_other_container" class="mt-2 {{ old('eu_industry', $selectedIndustryKey) == 'other' ? '' : 'hidden' }}">
                                    <label class="block text-xs font-medium text-gray-500 mb-1">
                                        Nhập ngành nghề khác <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text" name="eu_industry_other" id="eu_industry_other"
                                        value="{{ old('eu_industry_other', $customIndustryValue) }}"
                                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('eu_industry_other') border-red-500 @enderror"
                                        placeholder="Nhập tên ngành nghề...">
                                    @error('eu_industry_other') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section C: Collaboration -->
                    <div class="bg-white rounded-lg border border-gray-200 p-6">
                        <h2 class="text-lg font-semibold text-gray-800 mb-4 pb-2 border-b border-gray-100">
                            <i class="fas fa-handshake mr-2 text-purple-600"></i>Collaboration
                        </h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Collaborate <span class="text-red-500">*</span></label>
                                <select name="collaborate_type" id="collaborate_type" required onchange="toggleCollaborateType()"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                                    <option value="">-- Chọn --</option>
                                    <option value="partner" {{ old('collaborate_type', $project->collaborate_type) == 'partner' ? 'selected' : '' }}>Partner</option>
                                    <option value="end_user" {{ old('collaborate_type', $project->collaborate_type) == 'end_user' ? 'selected' : '' }}>EU</option>
                                </select>
                            </div>

                            <!-- Partner mode toggle -->
                            <div id="partner_mode_toggle" class="md:col-span-2 {{ old('collaborate_type', $project->collaborate_type) == 'partner' ? '' : 'hidden' }}">
                                <div class="flex items-center gap-4 mb-3">
                                    <label class="inline-flex items-center cursor-pointer">
                                        <input type="radio" name="partner_input_mode" value="existing"
                                            {{ old('partner_input_mode', $project->collaborate_customer_id ? 'existing' : 'new') === 'existing' ? 'checked' : '' }}
                                            onchange="togglePartnerInputMode('existing')"
                                            class="text-primary focus:ring-primary">
                                        <span class="ml-2 text-sm font-medium text-gray-700">
                                            <i class="fas fa-search mr-1 text-blue-500"></i>Chọn từ danh sách khách hàng
                                        </span>
                                    </label>
                                    <label class="inline-flex items-center cursor-pointer">
                                        <input type="radio" name="partner_input_mode" value="new"
                                            {{ old('partner_input_mode', $project->collaborate_customer_id ? 'existing' : 'new') === 'new' ? 'checked' : '' }}
                                            onchange="togglePartnerInputMode('new')"
                                            class="text-primary focus:ring-primary">
                                        <span class="ml-2 text-sm font-medium text-gray-700">
                                            <i class="fas fa-plus mr-1 text-green-500"></i>Tạo mới
                                        </span>
                                    </label>
                                </div>
                                <div id="partner_existing_select" class="{{ !$project->collaborate_customer_id && $project->collaborate_type == 'partner' ? 'hidden' : '' }}">
                                    <select name="collaborate_customer_id" id="collaborate_customer_id" onchange="fillPartnerData()"
                                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                                        <option value="">-- Tìm khách hàng (theo tên, MST) --</option>
                                        @foreach($customers as $customer)
                                            <option value="{{ $customer->id }}"
                                                data-name="{{ $customer->name }}"
                                                data-name-en="{{ $customer->name_en }}"
                                                data-pos-id="{{ $customer->pos_id }}"
                                                data-tax="{{ $customer->tax_code }}"
                                                data-phone="{{ $customer->phone }}"
                                                data-email="{{ $customer->email }}"
                                                {{ old('collaborate_customer_id', $project->collaborate_customer_id) == $customer->id ? 'selected' : '' }}>
                                                {{ $customer->name_en ?: $customer->name }} {{ $customer->tax_code ? '(MST: '.$customer->tax_code.')' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <p class="text-xs text-gray-400 mt-1"><i class="fas fa-info-circle mr-1"></i>Chọn khách hàng để tự động điền thông tin bên dưới</p>
                                </div>

                                <!-- Contact Point Dropdown (loaded via AJAX) -->
                                <div id="contact_point_section" class="hidden mt-3">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">
                                        <i class="fas fa-user mr-1 text-indigo-500"></i>Chọn Contact Point
                                    </label>
                                    <div class="flex gap-2">
                                        <select id="contact_point_select" onchange="fillContactData()"
                                            class="flex-1 border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                                            <option value="">-- Chọn người liên hệ --</option>
                                        </select>
                                        <button type="button" onclick="toggleNewContactForm()"
                                            class="px-3 py-2 bg-green-50 text-green-700 border border-green-300 rounded-lg hover:bg-green-100 transition-colors text-sm whitespace-nowrap">
                                            <i class="fas fa-plus mr-1"></i>Tạo mới
                                        </button>
                                    </div>
                                </div>

                                <!-- Inline Create Contact Point Form -->
                                <div id="new_contact_form" class="hidden mt-3 bg-indigo-50 border border-indigo-200 rounded-lg p-4">
                                    <h4 class="text-sm font-semibold text-indigo-800 mb-3"><i class="fas fa-user-plus mr-1"></i>Tạo mới Contact Point</h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Họ <span class="text-red-500">*</span></label>
                                            <input type="text" id="new_contact_first_name" placeholder="Nguyễn Văn" class="w-full border border-gray-300 rounded px-3 py-1.5 text-sm focus:ring-2 focus:ring-indigo-300">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Tên</label>
                                            <input type="text" id="new_contact_last_name" placeholder="A" class="w-full border border-gray-300 rounded px-3 py-1.5 text-sm focus:ring-2 focus:ring-indigo-300">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Chức vụ <span class="text-red-500">*</span></label>
                                            <input type="text" id="new_contact_position" placeholder="VD: Manager, Director..." class="w-full border border-gray-300 rounded px-3 py-1.5 text-sm focus:ring-2 focus:ring-indigo-300">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Chức danh</label>
                                            <input type="text" id="new_contact_title" placeholder="VD: Mr., Mrs...." class="w-full border border-gray-300 rounded px-3 py-1.5 text-sm focus:ring-2 focus:ring-indigo-300">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">SĐT <span class="text-red-500">*</span></label>
                                            <input type="text" id="new_contact_phone" placeholder="09xxxxxxxx" class="w-full border border-gray-300 rounded px-3 py-1.5 text-sm focus:ring-2 focus:ring-indigo-300">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Email <span class="text-red-500">*</span></label>
                                            <input type="email" id="new_contact_email" placeholder="email@company.com" class="w-full border border-gray-300 rounded px-3 py-1.5 text-sm focus:ring-2 focus:ring-indigo-300">
                                        </div>
                                    </div>
                                    <div class="flex gap-2 mt-3">
                                        <button type="button" onclick="saveNewContact()" class="px-4 py-1.5 bg-indigo-600 text-white rounded text-sm hover:bg-indigo-700 transition-colors"><i class="fas fa-save mr-1"></i>Lưu Contact</button>
                                        <button type="button" onclick="toggleNewContactForm()" class="px-4 py-1.5 bg-gray-200 text-gray-700 rounded text-sm hover:bg-gray-300 transition-colors">Hủy</button>
                                    </div>
                                    <div id="new_contact_error" class="hidden mt-2 text-red-600 text-xs"></div>
                                </div>
                            </div>

                            <!-- End-user notice -->
                            <div id="enduser_notice" class="md:col-span-2 {{ old('collaborate_type', $project->collaborate_type) == 'end_user' ? '' : 'hidden' }}">
                                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                                    <div class="flex items-start gap-3">
                                        <i class="fas fa-info-circle text-blue-500 mt-0.5"></i>
                                        <div>
                                            <p class="text-sm font-medium text-blue-800">Chế độ EU (Sao chép thông tin End-user)</p>
                                            <p class="text-xs text-blue-600 mt-1">
                                                Thông tin End-User ở Section B sẽ được tự động sao chép làm đối tác hợp tác. Vui lòng điền thêm người liên lạc chính (PIC) bên dưới.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Partner fields -->
                            <div id="collab_company_wrap" class="{{ old('collaborate_type', $project->collaborate_type) == 'partner' ? '' : 'hidden' }}">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Company name <span class="text-red-500">*</span></label>
                                <input type="text" name="collaborate_company" id="collaborate_company"
                                    value="{{ old('collaborate_company', $project->collaborate_company) }}"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('collaborate_company') border-red-500 @enderror">
                                @error('collaborate_company') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div id="collab_tax_wrap" class="{{ old('collaborate_type', $project->collaborate_type) == 'partner' ? '' : 'hidden' }}">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Mã số thuế <span class="text-red-500">*</span></label>
                                <input type="text" name="collaborate_tax_code" id="collaborate_tax_code"
                                    value="{{ old('collaborate_tax_code', $project->collaborate_tax_code) }}"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('collaborate_tax_code') border-red-500 @enderror">
                                @error('collaborate_tax_code') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                                <!-- Collab duplicate warning -->
                                <div id="collab_tax_warning" class="hidden mt-2 bg-yellow-50 border border-yellow-300 rounded-lg p-3">
                                    <div class="flex items-start gap-2">
                                        <i class="fas fa-exclamation-triangle text-yellow-500 mt-0.5"></i>
                                        <div class="text-sm">
                                            <p class="font-semibold text-yellow-800">MST đã tồn tại trong hệ thống, vui lòng kiểm tra lại hoặc sử dụng Company có sẵn.</p>
                                            <p class="text-yellow-700 mt-1" id="collab_tax_warning_detail"></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div id="collab_pic_name_wrap" class="{{ old('collaborate_type', $project->collaborate_type) == 'partner' ? '' : 'hidden' }}">
                                <label class="block text-sm font-medium text-gray-700 mb-1">PIC Name <span class="text-red-500">*</span></label>
                                <input type="text" name="collaborate_pic_name" id="collaborate_pic_name"
                                    value="{{ old('collaborate_pic_name', $project->collaborate_pic_name) }}"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('collaborate_pic_name') border-red-500 @enderror">
                                @error('collaborate_pic_name') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div id="collab_pic_title_wrap" class="{{ old('collaborate_type', $project->collaborate_type) == 'partner' ? '' : 'hidden' }}">
                                <label class="block text-sm font-medium text-gray-700 mb-1">PIC Job Title <span class="text-red-500">*</span></label>
                                <input type="text" name="collaborate_pic_title" id="collaborate_pic_title"
                                    value="{{ old('collaborate_pic_title', $project->collaborate_pic_title) }}"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('collaborate_pic_title') border-red-500 @enderror">
                                @error('collaborate_pic_title') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div id="collab_pic_phone_wrap" class="{{ old('collaborate_type', $project->collaborate_type) == 'partner' ? '' : 'hidden' }}">
                                <label class="block text-sm font-medium text-gray-700 mb-1">PIC Phone <span class="text-red-500">*</span></label>
                                <input type="text" name="collaborate_pic_phone" id="collaborate_pic_phone"
                                    value="{{ old('collaborate_pic_phone', $project->collaborate_pic_phone) }}"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('collaborate_pic_phone') border-red-500 @enderror">
                                @error('collaborate_pic_phone') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div id="collab_pic_email_wrap" class="{{ old('collaborate_type', $project->collaborate_type) == 'partner' ? '' : 'hidden' }}">
                                <label class="block text-sm font-medium text-gray-700 mb-1">PIC Email <span class="text-red-500">*</span></label>
                                <input type="email" name="collaborate_pic_email" id="collaborate_pic_email"
                                    value="{{ old('collaborate_pic_email', $project->collaborate_pic_email) }}"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('collaborate_pic_email') border-red-500 @enderror">
                                @error('collaborate_pic_email') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>

                    <!-- Section D: Project Information -->
                    <div class="bg-white rounded-lg border border-gray-200 p-6">
                        <h2 class="text-lg font-semibold text-gray-800 mb-4 pb-2 border-b border-gray-100">
                            <i class="fas fa-project-diagram mr-2 text-orange-600"></i>Project Information
                        </h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Mã dự án <span class="text-red-500">*</span></label>
                                <input type="text" name="code" value="{{ old('code', $project->code) }}" readonly
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-gray-50 cursor-not-allowed focus:outline-none">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Project Name <span class="text-red-500">*</span></label>
                                <input type="text" name="name" value="{{ old('name', $project->name) }}" required
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary @error('name') border-red-500 @enderror">
                                @error('name') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    BOM (Bill of Materials) hoặc File Yêu Cầu Kỹ Thuật (YCKT) <span class="text-red-500">* (Bắt buộc)</span>
                                </label>
                                @if($project->bom_file && is_array($project->bom_file) && count($project->bom_file) > 0)
                                    <div class="mb-3 space-y-2" id="existing_bom_container">
                                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">File BOM hiện tại:</p>
                                        @foreach($project->bom_file as $file)
                                            @php
                                                $filename = basename($file);
                                                if (preg_match('/^\d+_(.+)$/', $filename, $matches)) {
                                                    $displayFilename = $matches[1];
                                                } else {
                                                    $displayFilename = $filename;
                                                }
                                            @endphp
                                            <div class="flex items-center justify-between p-2 bg-blue-50 rounded-lg border border-blue-100 text-sm text-blue-700 max-w-xl">
                                                <div class="flex items-center gap-2 overflow-hidden">
                                                    <i class="fas fa-paperclip flex-shrink-0"></i>
                                                    <a href="{{ Storage::url($file) }}" target="_blank" class="hover:underline truncate font-medium">{{ $displayFilename }}</a>
                                                    <input type="hidden" name="keep_bom_files[]" value="{{ $file }}">
                                                </div>
                                                <button type="button" onclick="this.closest('.flex').remove()" class="text-red-500 hover:text-red-700 p-1 flex-shrink-0 transition-colors">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                                <input type="file" name="bom_file[]" multiple data-accumulate-files accept=".xlsx,.xls,.pdf,.doc,.docx"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm file:mr-4 file:py-1 file:px-3 file:rounded file:border-0 file:text-sm file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                                <p class="text-xs text-gray-500 mt-1">Đính kèm file BOM/YCKT hoặc dán trực tiếp bảng từ Excel vào ô bên dưới <span class="text-red-500 font-semibold">(Bắt buộc phải có ít nhất 1 file BOM hoặc dán danh sách Part Number)</span>.</p>
                                <textarea name="bom_data" id="bom_data" rows="3" placeholder="Dán danh sách Part Number / bảng Excel BOM (VD: AW210040	AirEngine 5760-51	2	15,000,000)..."
                                    class="mt-2 w-full px-3 py-2 text-sm font-mono border border-gray-300 rounded-md focus:ring-2 focus:ring-primary">{{ old('bom_data', $project->bom_data) }}</textarea>
                                @error('bom_data') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>

                            <!-- Net to FTN / Tech Horizon -->
                            <div id="net_to_ftn_container" class="md:col-span-2 bg-gray-50 border border-gray-200 rounded-lg p-4 transition-all">
                                <div class="flex items-center justify-between mb-1">
                                    <label class="block text-sm font-semibold text-gray-700">
                                        Net to FTN (Net to Tech Horizon) <span id="net_to_ftn_required" class="text-red-500 hidden">*</span>
                                    </label>
                                    <span id="net_to_ftn_badge" class="hidden text-xs bg-orange-100 text-orange-800 font-bold px-2.5 py-0.5 rounded-full border border-orange-200">
                                        <i class="fas fa-exclamation-circle mr-1"></i> Bắt buộc với Fortinet (FTN)
                                    </span>
                                </div>
                                <div class="relative">
                                    <input type="text" inputmode="decimal" autocomplete="off" oninput="formatUsdInput(this)" name="net_to_tech_horizon" id="net_to_tech_horizon" value="{{ old('net_to_tech_horizon', $project->net_to_tech_horizon) }}"
                                        placeholder="VD: 1,000.50"
                                        class="w-full border border-gray-300 rounded-lg px-3 py-2 pr-14 focus:outline-none focus:ring-2 focus:ring-primary @error('net_to_tech_horizon') border-red-500 @enderror">
                                    <span class="absolute right-3 top-2 text-xs font-bold text-gray-500 bg-gray-100 px-2 py-1 rounded">USD</span>
                                </div>
                                <p id="net_to_ftn_hint" class="text-xs text-gray-500 mt-1">
                                    Giá trị Net to FTN dùng để PO Team đăng ký giá dự án với Hãng Fortinet.
                                </p>
                                @error('net_to_tech_horizon') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>

                            <!-- Deal Type (Fortinet Dealreg Only) -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    Deal Type (Fortinet Dealreg Only)
                                </label>
                                <select name="deal_type" id="deal_type_select" onchange="toggleFortinetSN()"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                                    <option value="">-- Chọn loại Deal --</option>
                                    <option value="new_buy" {{ old('deal_type', $project->deal_type) == 'new_buy' ? 'selected' : '' }}>Newbuy (Mua mới)</option>
                                    <option value="trade_up" {{ old('deal_type', $project->deal_type) == 'trade_up' ? 'selected' : '' }}>Trade up (Nâng cấp / Đổi thiết bị cũ)</option>
                                </select>
                            </div>

                            <!-- Note (Fortinet Dealreg Only) when Trade up selected -->
                            <div id="sn_numbers_container" class="{{ old('deal_type', $project->deal_type) == 'trade_up' ? '' : 'hidden' }} md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    Note (Fortinet Dealreg Only) <span class="text-red-500">*</span>
                                </label>
                                <textarea name="sn_numbers" rows="2" placeholder="Nếu chọn Trade up thì cần nhập số S/N vào đây..."
                                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary">{{ old('sn_numbers', $project->sn_numbers) }}</textarea>
                                <p class="text-xs text-gray-500 mt-1">Bắt buộc nhập số S/N khi chọn Trade up Fortinet</p>
                            </div>

                            <!-- Yêu cầu thêm (Special Request) -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Yêu cầu thêm</label>
                                <select name="special_request_type" id="special_request_type" onchange="toggleSpecialRequestNote()"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                                    <option value="">-- Không có yêu cầu thêm --</option>
                                    <option value="bom_project" {{ old('special_request_type', $project->special_request_type) == 'bom_project' ? 'selected' : '' }}>Bom dự án (Nhờ Hãng tạo BOM)</option>
                                    <option value="urgent_price" {{ old('special_request_type', $project->special_request_type) == 'urgent_price' ? 'selected' : '' }}>Cần giá gấp</option>
                                </select>
                            </div>

                            <!-- Note bắt buộc cho Yêu cầu thêm -->
                            <div id="special_request_note_container" class="{{ old('special_request_type', $project->special_request_type) ? '' : 'hidden' }} md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    Ghi chú yêu cầu thêm <span class="text-red-500">*</span>
                                </label>
                                <textarea name="special_request_note" rows="2" placeholder="Nhập lý do / nội dung diễn giải cho yêu cầu thêm..."
                                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary">{{ old('special_request_note', $project->special_request_note) }}</textarea>
                            </div>
                            <!-- Ghi chú dự án (General Note) -->
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    Note
                                </label>
                                <textarea name="note" rows="3" placeholder="Nhập ghi chú chi tiết cho dự án..."
                                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary @error('note') border-red-500 @enderror">{{ old('note', $project->note) }}</textarea>
                                @error('note') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Cột phải: Sidebar -->
                <div class="space-y-6">
                    <div class="bg-white rounded-lg border border-gray-200 p-5">
                        <label class="block text-sm font-semibold text-gray-700 mb-3">
                            <i class="fas fa-tasks mr-2 text-primary"></i>Trạng thái <span class="text-red-500">*</span>
                        </label>
                        <select name="status" required
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary">
                            <option value="planning" {{ old('status', $project->status) == 'planning' ? 'selected' : '' }}>Lên kế hoạch</option>
                            <option value="in_progress" {{ old('status', $project->status) == 'in_progress' ? 'selected' : '' }}>Đang thực hiện</option>
                            <option value="completed" {{ old('status', $project->status) == 'completed' ? 'selected' : '' }}>Hoàn thành</option>
                            <option value="on_hold" {{ old('status', $project->status) == 'on_hold' ? 'selected' : '' }}>Tạm dừng</option>
                            <option value="cancelled" {{ old('status', $project->status) == 'cancelled' ? 'selected' : '' }}>Đã hủy</option>
                        </select>
                    </div>

                    <!-- Estimated Close Date -->
                    <div class="bg-white rounded-lg border border-gray-200 p-5">
                        <h3 class="text-sm font-semibold text-gray-700 mb-3">
                            <i class="fas fa-calendar-alt mr-2 text-primary"></i>Estimated Close Date <span class="text-red-500">*</span>
                        </h3>
                        <p class="text-xs text-gray-500 mb-3">Chọn ngày cụ thể hoặc sử dụng các nút chọn nhanh dưới đây.</p>
                        
                        <!-- Date Input -->
                        <div class="relative mb-4">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-calendar text-gray-400"></i>
                            </div>
                            <input type="text" name="end_date" id="end_date" required
                                value="{{ old('end_date', $project->end_date ? $project->end_date->format('Y-m-d') : '') }}"
                                class="w-full border border-gray-300 rounded-lg pl-10 pr-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary @error('end_date') border-red-500 @enderror"
                                placeholder="Chọn ngày hết hạn dự kiến...">
                        </div>
                        
                        <!-- Preset Buttons -->
                        <div class="grid grid-cols-3 gap-2">
                            <button type="button" id="btn_preset_3" onclick="setPresetEndDate(3)"
                                class="px-3 py-2 text-xs font-semibold rounded-lg {{ old('estimated_close_months', $project->estimated_close_months) == 3 ? 'bg-blue-600 text-white hover:bg-blue-700' : 'border border-gray-200 hover:border-blue-500 hover:bg-blue-50 text-gray-700' }} transition-colors">
                                +3M (3 Tháng)
                            </button>
                            <button type="button" id="btn_preset_6" onclick="setPresetEndDate(6)"
                                class="px-3 py-2 text-xs font-semibold rounded-lg {{ old('estimated_close_months', $project->estimated_close_months) == 6 ? 'bg-blue-600 text-white hover:bg-blue-700' : 'border border-gray-200 hover:border-blue-500 hover:bg-blue-50 text-gray-700' }} transition-colors">
                                +6M (6 Tháng)
                            </button>
                            <button type="button" id="btn_preset_12" onclick="setPresetEndDate(12)"
                                class="px-3 py-2 text-xs font-semibold rounded-lg {{ old('estimated_close_months', $project->estimated_close_months) == 12 ? 'bg-blue-600 text-white hover:bg-blue-700' : 'border border-gray-200 hover:border-blue-500 hover:bg-blue-50 text-gray-700' }} transition-colors">
                                +12M (12 Tháng)
                            </button>
                        </div>
                        
                        @error('end_date') <p class="text-red-500 text-xs mt-2">{{ $message }}</p> @enderror

                        @if($project->isFtnProject() || $project->vendor_quote_valid_until)
                            <div class="mt-4 pt-3 border-t border-gray-100">
                                <label for="vendor_quote_valid_until" class="block text-xs font-semibold text-gray-700 mb-1.5">
                                    Expired date (Hãng / FTN)
                                </label>
                                <input type="date" name="vendor_quote_valid_until" id="vendor_quote_valid_until"
                                    value="{{ old('vendor_quote_valid_until', $project->vendor_quote_valid_until ? $project->vendor_quote_valid_until->format('Y-m-d') : '') }}"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary @error('vendor_quote_valid_until') border-red-500 @enderror">
                                <p class="text-[11px] text-gray-500 mt-1">Nếu giữ nguyên Expired date cũ khi gia hạn Estimated Close Date ra sau, hệ thống sẽ tự cập nhật theo hạn mới.</p>
                                @error('vendor_quote_valid_until') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    </div>

                    <!-- Removed Stage and Budget -->

                    <div class="bg-white rounded-lg border border-gray-200 p-5">
                        <h3 class="text-sm font-bold text-gray-800 uppercase tracking-wider mb-3 pb-2 border-b border-gray-100">
                            <i class="fas fa-chart-line mr-1.5 text-indigo-600"></i> Dự báo doanh số
                        </h3>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                            Trạng thái (Commit / Best Case) <span class="text-red-500">*</span>
                        </label>
                        <select name="forecast_stage" required
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary @error('forecast_stage') border-red-500 @enderror">
                            <option value="">-- Chọn trạng thái --</option>
                            <option value="pipeline" {{ old('forecast_stage', $project->forecast_stage ?: 'pipeline') == 'pipeline' ? 'selected' : '' }}>Pipeline</option>
                            <option value="commit" {{ old('forecast_stage', $project->forecast_stage) == 'commit' ? 'selected' : '' }}>Commit (Chắc chắn chốt trong quý)</option>
                            <option value="best_case" {{ old('forecast_stage', $project->forecast_stage) == 'best_case' ? 'selected' : '' }}>Best Case (Có tiềm năng nhưng chưa chắc chắn)</option>
                            @if($project->forecast_stage === 'close_deal')
                                <option value="close_deal" {{ old('forecast_stage', $project->forecast_stage) == 'close_deal' ? 'selected' : '' }}>Close Deal (Đóng dự án)</option>
                            @endif
                        </select>
                        @error('forecast_stage') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror

                        <label class="block text-xs font-semibold text-gray-700 mt-3 mb-1.5">
                            Next step History
                        </label>
                        @if($project->next_step)
                            <div class="mb-1.5 max-h-32 overflow-y-auto text-xs text-gray-700 bg-gray-50 border border-gray-200 rounded-lg p-2 whitespace-pre-line">{{ $project->next_step }}</div>
                        @endif
                        <textarea name="next_step" rows="2" placeholder="Nhập Next step mới (được thêm vào lịch sử, không ghi đè các dòng cũ)..." data-draft-ignore
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">{{ old('next_step') }}</textarea>
                    </div>

                    <input type="hidden" name="customer_id" value="{{ old('customer_id', $project->customer_id) }}">
                    <input type="hidden" name="manager_id" value="{{ $project->manager_id ?? auth()->id() }}" data-draft-ignore>

                    <div class="bg-white rounded-lg border border-gray-200 p-5">
                        <button type="submit"
                            class="w-full px-4 py-2.5 bg-primary text-white rounded-lg hover:bg-primary-dark transition-all font-semibold text-sm shadow-sm flex items-center justify-center gap-2">
                            <i class="fas fa-{{ (in_array($project->registration_status, ['incomplete', 'duplicate', 'pending']) || $project->intake_status === 'incomplete') ? 'paper-plane' : 'save' }}"></i>
                            <span>{{ (in_array($project->registration_status, ['incomplete', 'duplicate', 'pending']) || $project->intake_status === 'incomplete') ? 'Cập nhật & Gửi duyệt lại' : 'Cập nhật dự án' }}</span>
                        </button>
                        <button type="button" data-draft-save="project_form"
                            class="mt-2 w-full px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-all text-sm font-medium flex items-center justify-center"
                            title="Lưu tạm trên trình duyệt này, quay lại sẽ được hỏi khôi phục (không lưu file đính kèm)">
                            <i class="fas fa-file-alt mr-2"></i>Lưu nháp
                        </button>
                        <a href="{{ route('projects.show', $project->id) }}"
                            class="mt-3 w-full inline-block text-center px-4 py-2 text-gray-500 hover:text-gray-700 transition-colors text-sm font-medium">
                            Hủy bỏ
                        </a>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        function toggleIndustryOther() {
            const select = document.getElementById('eu_industry');
            const otherContainer = document.getElementById('eu_industry_other_container');
            const otherInput = document.getElementById('eu_industry_other');
            if (select && otherContainer) {
                if (select.value === 'other') {
                    otherContainer.classList.remove('hidden');
                    if (otherInput) otherInput.required = true;
                } else {
                    otherContainer.classList.add('hidden');
                    if (otherInput) {
                        otherInput.required = false;
                        otherInput.value = '';
                    }
                }
            }
        }

        function toggleFortinetSN() {
            const select = document.getElementById('deal_type_select');
            const container = document.getElementById('sn_numbers_container');
            const textarea = container ? container.querySelector('textarea') : null;
            if (select && container) {
                if (select.value === 'trade_up') {
                    container.classList.remove('hidden');
                    if (textarea) textarea.required = true;
                } else {
                    container.classList.add('hidden');
                    if (textarea) {
                        textarea.required = false;
                    }
                }
            }
        }

        function toggleSpecialRequestNote() {
            const select = document.getElementById('special_request_type');
            const container = document.getElementById('special_request_note_container');
            const textarea = container ? container.querySelector('textarea') : null;
            if (select && container) {
                if (select.value === 'bom_project' || select.value === 'urgent_price') {
                    container.classList.remove('hidden');
                    if (textarea) textarea.required = true;
                } else {
                    container.classList.add('hidden');
                    if (textarea) {
                        textarea.required = false;
                    }
                }
            }
        }

        const collabFieldIds = [
            'collab_company_wrap', 'collab_tax_wrap',
            'collab_pic_name_wrap', 'collab_pic_title_wrap',
            'collab_pic_phone_wrap', 'collab_pic_email_wrap'
        ];

        // Provinces API
        const VN_PROVINCES_FALLBACK = [
            "Thành phố Hà Nội","Thành phố Hồ Chí Minh","Thành phố Đà Nẵng","Thành phố Hải Phòng","Thành phố Cần Thơ",
            "Tỉnh An Giang","Tỉnh Bà Rịa - Vũng Tàu","Tỉnh Bạc Liêu","Tỉnh Bắc Giang","Tỉnh Bắc Kạn",
            "Tỉnh Bắc Ninh","Tỉnh Bến Tre","Tỉnh Bình Dương","Tỉnh Bình Định","Tỉnh Bình Phước",
            "Tỉnh Bình Thuận","Tỉnh Cà Mau","Tỉnh Cao Bằng","Tỉnh Đắk Lắk","Tỉnh Đắk Nông",
            "Tỉnh Điện Biên","Tỉnh Đồng Nai","Tỉnh Đồng Tháp","Tỉnh Gia Lai","Tỉnh Hà Giang",
            "Tỉnh Hà Nam","Tỉnh Hà Tĩnh","Tỉnh Hải Dương","Tỉnh Hậu Giang","Tỉnh Hòa Bình",
            "Tỉnh Hưng Yên","Tỉnh Khánh Hòa","Tỉnh Kiên Giang","Tỉnh Kon Tum","Tỉnh Lai Châu",
            "Tỉnh Lâm Đồng","Tỉnh Lạng Sơn","Tỉnh Lào Cai","Tỉnh Long An","Tỉnh Nam Định",
            "Tỉnh Nghệ An","Tỉnh Ninh Bình","Tỉnh Ninh Thuận","Tỉnh Phú Thọ","Tỉnh Phú Yên",
            "Tỉnh Quảng Bình","Tỉnh Quảng Nam","Tỉnh Quảng Ngãi","Tỉnh Quảng Ninh","Tỉnh Quảng Trị",
            "Tỉnh Sóc Trăng","Tỉnh Sơn La","Tỉnh Tây Ninh","Tỉnh Thái Bình","Tỉnh Thái Nguyên",
            "Tỉnh Thanh Hóa","Tỉnh Thừa Thiên Huế","Tỉnh Tiền Giang","Tỉnh Trà Vinh","Tỉnh Tuyên Quang",
            "Tỉnh Vĩnh Long","Tỉnh Vĩnh Phúc","Tỉnh Yên Bái"
        ];

        function loadProvinces() {
            const select = document.getElementById('eu_province');
            if (!select) return;
            const oldValue = @json(old('eu_province', $project->eu_province ?? ''));
            const cached = localStorage.getItem('vn_provinces');
            const cachedTime = localStorage.getItem('vn_provinces_time');
            if (cached && cachedTime && (Date.now() - parseInt(cachedTime)) < 86400000) {
                populateProvinces(JSON.parse(cached), oldValue);
                return;
            }
            // Hiện danh sách có sẵn ngay, cập nhật lại khi API trả về
            populateProvinces(VN_PROVINCES_FALLBACK, oldValue);
            fetch('https://provinces.open-api.vn/api/p/')
                .then(res => res.json())
                .then(data => {
                    const names = data.map(p => p.name).sort();
                    localStorage.setItem('vn_provinces', JSON.stringify(names));
                    localStorage.setItem('vn_provinces_time', Date.now().toString());
                    populateProvinces(names, oldValue);
                })
                .catch(() => populateProvinces(VN_PROVINCES_FALLBACK, oldValue));
        }

        function populateProvinces(provinces, selectedValue) {
            const select = document.getElementById('eu_province');
            // Giữ lựa chọn người dùng vừa chọn khi danh sách từ API về sau; giá trị cũ không có trong danh sách vẫn hiện
            selectedValue = select.value || selectedValue;
            if (selectedValue && !provinces.includes(selectedValue)) provinces = [selectedValue, ...provinces];
            select.innerHTML = '<option value="">-- Chọn Tỉnh / Thành phố --</option>';
            provinces.forEach(name => {
                const opt = document.createElement('option');
                opt.value = name;
                opt.textContent = name;
                if (name === selectedValue) opt.selected = true;
                select.appendChild(opt);
            });
            // Cập nhật chữ hiển thị trên ô tìm kiếm khi danh sách được nạp lại
            if (typeof $ !== 'undefined' && $(select).hasClass('select2-hidden-accessible')) {
                $(select).trigger('change.select2');
            }
        }

        function toggleCollaborateType(isInit = false) {
            const type = document.getElementById('collaborate_type').value;
            const partnerToggle = document.getElementById('partner_mode_toggle');
            const enduserNotice = document.getElementById('enduser_notice');

            const companyInput = document.getElementById('collaborate_company');
            const taxInput = document.getElementById('collaborate_tax_code');
            const phoneInput = document.getElementById('collaborate_pic_phone');
            const nameInput = document.getElementById('collaborate_pic_name');
            const titleInput = document.getElementById('collaborate_pic_title');
            const emailInput = document.getElementById('collaborate_pic_email');

            if (type === 'partner') {
                partnerToggle.classList.remove('hidden');
                enduserNotice.classList.add('hidden');
                showCollabFields();

                if (companyInput) companyInput.required = true;
                if (taxInput) taxInput.required = true;
                if (phoneInput) phoneInput.required = true;
                if (nameInput) nameInput.required = true;
                if (titleInput) titleInput.required = true;
                if (emailInput) emailInput.required = true;

                const mode = document.querySelector('input[name="partner_input_mode"]:checked')?.value || 'existing';
                togglePartnerInputMode(mode, isInit);
            } else if (type === 'end_user') {
                partnerToggle.classList.add('hidden');
                enduserNotice.classList.remove('hidden');

                // Show PIC fields only, hide company name and tax code
                document.getElementById('collab_company_wrap').classList.add('hidden');
                document.getElementById('collab_tax_wrap').classList.add('hidden');
                document.getElementById('collab_pic_name_wrap').classList.remove('hidden');
                document.getElementById('collab_pic_title_wrap').classList.remove('hidden');
                document.getElementById('collab_pic_phone_wrap').classList.remove('hidden');
                document.getElementById('collab_pic_email_wrap').classList.remove('hidden');

                hideContactPointSection();

                if (companyInput) companyInput.required = false;
                if (taxInput) taxInput.required = false;
                if (phoneInput) phoneInput.required = false;
                if (nameInput) nameInput.required = true;
                if (titleInput) titleInput.required = true;
                if (emailInput) emailInput.required = false;
            } else {
                partnerToggle.classList.add('hidden');
                enduserNotice.classList.add('hidden');
                hideCollabFields();
                hideContactPointSection();

                if (companyInput) companyInput.required = false;
                if (taxInput) taxInput.required = false;
                if (phoneInput) phoneInput.required = false;
                if (nameInput) nameInput.required = false;
                if (titleInput) titleInput.required = false;
                if (emailInput) emailInput.required = false;
            }
        }

        function showCollabFields() {
            collabFieldIds.forEach(id => { const el = document.getElementById(id); if (el) el.classList.remove('hidden'); });
        }

        function hideCollabFields() {
            collabFieldIds.forEach(id => { const el = document.getElementById(id); if (el) el.classList.add('hidden'); });
        }

        function togglePartnerInputMode(mode, isInit = false) {
            const existingSelect = document.getElementById('partner_existing_select');
            const collabWarningDiv = document.getElementById('collab_tax_warning');
            const nameInput = document.getElementById('collaborate_pic_name');
            const titleInput = document.getElementById('collaborate_pic_title');
            const phoneInput = document.getElementById('collaborate_pic_phone');

            // Always show all PIC wraps in partner mode
            document.getElementById('collab_pic_name_wrap').classList.remove('hidden');
            document.getElementById('collab_pic_title_wrap').classList.remove('hidden');
            document.getElementById('collab_pic_phone_wrap').classList.remove('hidden');
            document.getElementById('collab_pic_email_wrap').classList.remove('hidden');

            if (nameInput) nameInput.required = true;
            if (titleInput) titleInput.required = true;
            if (phoneInput) phoneInput.required = true;

            if (mode === 'existing') {
                existingSelect.classList.remove('hidden');
                if (collabWarningDiv) collabWarningDiv.classList.add('hidden');
                collabTaxExists = false;
                fillPartnerData(isInit);
            } else {
                existingSelect.classList.add('hidden');
                const select = document.getElementById('collaborate_customer_id');
                if (select) {
                    select.value = '';
                    if (typeof $ !== 'undefined' && $(select).hasClass('select2-hidden-accessible')) {
                        $(select).val('').trigger('change.select2');
                    }
                }
                if (collabWarningDiv) collabWarningDiv.classList.add('hidden');
                collabTaxExists = false;

                clearCollabFields();
                enableCollabFields();
                hideContactPointSection();
                
                const currentTax = document.getElementById('collaborate_tax_code').value.trim();
                if (currentTax.length >= 3) {
                    checkCollabDuplicateTaxCode(currentTax);
                }
            }
        }

        function fillPartnerData(isInit = false) {
            const select = document.getElementById('collaborate_customer_id');
            if (!select) return;

            let name = '';
            let nameEn = '';
            let tax = '';
            let customerId = select.value;

            // Try to get from select2 if initialized
            if (typeof $ !== 'undefined' && $(select).hasClass('select2-hidden-accessible')) {
                const selectedData = $(select).select2('data')[0];
                if (selectedData && selectedData.id) {
                    name = selectedData.name || '';
                    nameEn = selectedData.name_en || '';
                    tax = selectedData.tax_code || '';
                }
            }

            // Fallback to option dataset attributes
            if (!name && select.selectedIndex >= 0) {
                const option = select.options[select.selectedIndex];
                if (option && option.value) {
                    name = option.dataset.name || '';
                    nameEn = option.dataset.nameEn || '';
                    tax = option.dataset.tax || '';
                }
            }

            if (customerId && (name || nameEn || tax)) {
                document.getElementById('collaborate_company').value = nameEn || name;
                document.getElementById('collaborate_tax_code').value = tax;
                if (!isInit) {
                    document.getElementById('collaborate_pic_phone').value = '';
                    document.getElementById('collaborate_pic_email').value = '';
                    document.getElementById('collaborate_pic_name').value = '';
                    document.getElementById('collaborate_pic_title').value = '';
                }
                document.getElementById('collaborate_company').readOnly = true;
                document.getElementById('collaborate_company').classList.add('bg-gray-50');
                document.getElementById('collaborate_tax_code').readOnly = true;
                document.getElementById('collaborate_tax_code').classList.add('bg-gray-50');
                loadContactPoints(customerId);
            } else {
                clearCollabFields();
                enableCollabFields();
                hideContactPointSection();
            }
        }

        function enableCollabFields() {
            ['collaborate_company', 'collaborate_tax_code', 'collaborate_pic_name',
             'collaborate_pic_title', 'collaborate_pic_phone', 'collaborate_pic_email'].forEach(id => {
                const el = document.getElementById(id);
                if (el) { el.readOnly = false; el.classList.remove('bg-gray-50'); }
            });
        }

        function clearCollabFields() {
            ['collaborate_company', 'collaborate_tax_code', 'collaborate_pic_name',
             'collaborate_pic_title', 'collaborate_pic_phone', 'collaborate_pic_email'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
        }

        // Contact Point AJAX
        function loadContactPoints(customerId) {
            const section = document.getElementById('contact_point_section');
            const select = document.getElementById('contact_point_select');
            section.classList.remove('hidden');
            select.innerHTML = '<option value="">-- Đang tải... --</option>';
            fetch(`/ajax/customers/${customerId}/contacts`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(res => res.json())
            .then(contacts => {
                select.innerHTML = '<option value="">-- Chọn người liên hệ --</option>';
                if (contacts.length === 0) select.innerHTML = '<option value="">-- Chưa có contact, hãy tạo mới --</option>';
                
                const currentPicName = document.getElementById('collaborate_pic_name').value.trim();
                const currentPicPhone = document.getElementById('collaborate_pic_phone').value.trim();

                contacts.forEach(c => {
                    const o = document.createElement('option');
                    o.value = c.id;
                    o.textContent = `${c.name || c.first_name} — ${c.position || ''} — ${c.phone || ''}`;
                    o.dataset.name = c.name || ''; o.dataset.position = c.position || '';
                    o.dataset.phone = c.phone || ''; o.dataset.email = c.email || '';
                    
                    if ((c.name && c.name === currentPicName) || (c.phone && c.phone === currentPicPhone)) {
                        o.selected = true;
                    }
                    select.appendChild(o);
                });
            })
            .catch(() => { select.innerHTML = '<option value="">-- Lỗi tải contacts --</option>'; });
        }

        function fillContactData() {
            const select = document.getElementById('contact_point_select');
            const opt = select.options[select.selectedIndex];
            if (opt && opt.value) {
                document.getElementById('collaborate_pic_name').value = opt.dataset.name || '';
                document.getElementById('collaborate_pic_title').value = opt.dataset.position || '';
                document.getElementById('collaborate_pic_phone').value = opt.dataset.phone || '';
                document.getElementById('collaborate_pic_email').value = opt.dataset.email || '';
            }
        }

        function hideContactPointSection() {
            const section = document.getElementById('contact_point_section');
            const form = document.getElementById('new_contact_form');
            if (section) section.classList.add('hidden');
            if (form) form.classList.add('hidden');
        }

        function toggleNewContactForm() {
            document.getElementById('new_contact_form').classList.toggle('hidden');
        }

        function saveNewContact() {
            const customerId = document.getElementById('collaborate_customer_id').value;
            if (!customerId) { alert('Vui lòng chọn khách hàng trước.'); return; }
            const data = {
                first_name: document.getElementById('new_contact_first_name').value,
                last_name: document.getElementById('new_contact_last_name').value,
                position: document.getElementById('new_contact_position').value,
                title: document.getElementById('new_contact_title').value,
                phone: document.getElementById('new_contact_phone').value,
                email: document.getElementById('new_contact_email').value,
            };
            const errorDiv = document.getElementById('new_contact_error');
            errorDiv.classList.add('hidden');
            fetch(`/ajax/customers/${customerId}/contacts`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(data)
            })
            .then(res => res.json())
            .then(result => {
                if (result.success) {
                    loadContactPoints(customerId);
                    document.getElementById('collaborate_pic_name').value = result.contact.name || '';
                    document.getElementById('collaborate_pic_title').value = result.contact.position || '';
                    document.getElementById('collaborate_pic_phone').value = result.contact.phone || '';
                    document.getElementById('collaborate_pic_email').value = result.contact.email || '';
                    ['new_contact_first_name','new_contact_last_name','new_contact_position','new_contact_title','new_contact_phone','new_contact_email'].forEach(id => document.getElementById(id).value = '');
                    document.getElementById('new_contact_form').classList.add('hidden');
                    if (typeof Swal !== 'undefined') Swal.fire({ icon: 'success', title: 'Đã tạo contact mới!', timer: 1500, showConfirmButton: false });
                } else if (result.errors) {
                    errorDiv.innerHTML = Object.values(result.errors).flat().join('<br>');
                    errorDiv.classList.remove('hidden');
                }
            })
            .catch(() => { errorDiv.textContent = 'Lỗi kết nối.'; errorDiv.classList.remove('hidden'); });
        }



        // Net to FTN (USD): hiển thị dấu phân cách hàng nghìn, tối đa 2 số thập phân (VD: 1,000.50)
        function formatVndInput(input) {
            const raw = input.value;
            const caret = input.selectionStart ?? raw.length;
            const significantBefore = raw.slice(0, caret).replace(/\D/g, '').length;

            let clean = raw.replace(/\D/g, '');
            clean = clean.replace(/^0+(?=\d)/, '');

            const formatted = clean.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            input.value = formatted;

            let pos = 0, count = 0;
            while (pos < formatted.length && count < significantBefore) {
                if (/\d/.test(formatted[pos])) count++;
                pos++;
            }
            if (document.activeElement === input) input.setSelectionRange(pos, pos);
        }

        function formatUsdInput(input) {
            const raw = input.value;
            const caret = input.selectionStart ?? raw.length;
            const significantBefore = raw.slice(0, caret).replace(/[^\d.]/g, '').length;

            const clean = raw.replace(/[^\d.]/g, '');
            const dot = clean.indexOf('.');
            let intPart = dot === -1 ? clean : clean.slice(0, dot);
            const decPart = dot === -1 ? null : clean.slice(dot + 1).replace(/\./g, '').slice(0, 2);
            intPart = intPart.replace(/^0+(?=\d)/, '');
            if (intPart === '' && decPart !== null) intPart = '0';

            const formatted = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (decPart !== null ? '.' + decPart : '');
            input.value = formatted;

            // Giữ con trỏ đúng vị trí sau khi chèn dấu phẩy
            let pos = 0, count = 0;
            while (pos < formatted.length && count < significantBefore) {
                if (/[\d.]/.test(formatted[pos])) count++;
                pos++;
            }
            if (document.activeElement === input) input.setSelectionRange(pos, pos);
        }

        document.addEventListener('DOMContentLoaded', function () {
            const netFtnInput = document.getElementById('net_to_tech_horizon');
            if (netFtnInput && netFtnInput.value) {
                // Giá trị từ DB dạng "1007.00" → bỏ .00 thừa rồi format
                const n = parseFloat(netFtnInput.value.replace(/,/g, ''));
                if (!isNaN(n)) netFtnInput.value = String(Math.round(n * 100) / 100);
                formatUsdInput(netFtnInput);
            }
        });

        function formatCurrency(input, hiddenId) {
            let value = input.value.replace(/\D/g, '');
            document.getElementById(hiddenId).value = value;
            input.value = value !== '' ? parseInt(value).toLocaleString('en-US') : '';
        }

        let taxCheckTimer = null;
        const currentTaxCode = @json($project->eu_tax_code);
        function checkDuplicateTaxCode(taxCode) {
            const warningDiv = document.getElementById('eu_tax_warning');
            const warningDetail = document.getElementById('eu_tax_warning_detail');
            if (!taxCode || taxCode.length < 3 || taxCode === currentTaxCode) { warningDiv.classList.add('hidden'); return; }
            fetch(`{{ route('projects.check-tax-code') }}?tax_code=${encodeURIComponent(taxCode)}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(res => res.json())
            .then(data => {
                if (data.exists) {
                    warningDetail.textContent = `Khách hàng: ${data.customer.name} (MST: ${data.customer.tax_code})${data.customer.address ? ' — ' + data.customer.address : ''}`;
                    warningDiv.classList.remove('hidden');
                } else { warningDiv.classList.add('hidden'); }
            })
            .catch(() => warningDiv.classList.add('hidden'));
        }

        // === AJAX: Check duplicate Partner/Company MST/Tax Code ===
        let collabTaxCheckTimer = null;
        let collabTaxExists = false;
        const projectCollabTaxCode = @json($project->collaborate_tax_code ?? '');
        function checkCollabDuplicateTaxCode(taxCode) {
            const warningDiv = document.getElementById('collab_tax_warning');
            const warningDetail = document.getElementById('collab_tax_warning_detail');

            if (!taxCode || taxCode.length < 3 || (projectCollabTaxCode && taxCode.toLowerCase() === projectCollabTaxCode.toLowerCase())) {
                warningDiv.classList.add('hidden');
                collabTaxExists = false;
                return;
            }

            fetch(`{{ route('projects.check-tax-code') }}?tax_code=${encodeURIComponent(taxCode)}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.exists) {
                    warningDetail.textContent = `Khách hàng: ${data.customer.name} (MST: ${data.customer.tax_code})${data.customer.address ? ' — ' + data.customer.address : ''}`;
                    warningDiv.classList.remove('hidden');
                    collabTaxExists = true;
                } else {
                    warningDiv.classList.add('hidden');
                    collabTaxExists = false;
                }
            })
            .catch(() => {
                warningDiv.classList.add('hidden');
                collabTaxExists = false;
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            loadProvinces();
            toggleIndustryOther();

            // Bind listener to deal type select
            const dealTypeSelect = document.getElementById('deal_type_select');
            if (dealTypeSelect) {
                dealTypeSelect.addEventListener('change', toggleFortinetSN);
                toggleFortinetSN();
            }

            const type = document.getElementById('collaborate_type').value;
            if (type) toggleCollaborateType(true);

            const euTaxInput = document.getElementById('eu_tax_code');
            if (euTaxInput) {
                euTaxInput.addEventListener('input', function() {
                    clearTimeout(taxCheckTimer);
                    taxCheckTimer = setTimeout(() => checkDuplicateTaxCode(this.value.trim()), 500);
                });
            }

            // Bind debounced check to collaborate_tax_code input
            const collabTaxInput = document.getElementById('collaborate_tax_code');
            if (collabTaxInput) {
                collabTaxInput.addEventListener('input', function() {
                    clearTimeout(collabTaxCheckTimer);
                    const collabType = document.getElementById('collaborate_type').value;
                    const partnerMode = document.querySelector('input[name="partner_input_mode"]:checked')?.value;
                    if (collabType === 'partner' && partnerMode === 'new') {
                        collabTaxCheckTimer = setTimeout(() => checkCollabDuplicateTaxCode(this.value.trim()), 500);
                    } else {
                        document.getElementById('collab_tax_warning').classList.add('hidden');
                        collabTaxExists = false;
                    }
                });
                if (collabTaxInput.value.trim().length >= 3) {
                    const collabType = document.getElementById('collaborate_type').value;
                    const partnerMode = document.querySelector('input[name="partner_input_mode"]:checked')?.value;
                    if (collabType === 'partner' && partnerMode === 'new') {
                        checkCollabDuplicateTaxCode(collabTaxInput.value.trim());
                    }
                }
            }

            // Prevent form submit if duplicate collaborate tax code exists
            const projectForm = document.getElementById('project_form');
            if (projectForm) {
                projectForm.addEventListener('submit', function(e) {
                    const collabType = document.getElementById('collaborate_type').value;
                    const partnerMode = document.querySelector('input[name="partner_input_mode"]:checked')?.value;
                    if (collabType === 'partner' && partnerMode === 'new' && collabTaxExists) {
                        e.preventDefault();
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Không thể cập nhật dự án!',
                                text: 'MST đã tồn tại trong hệ thống, vui lòng kiểm tra lại hoặc sử dụng Company có sẵn.',
                                confirmButtonText: 'Đã hiểu',
                                confirmButtonColor: '#3B82F6'
                            });
                        } else {
                            alert('MST đã tồn tại trong hệ thống, vui lòng kiểm tra lại hoặc sử dụng Company có sẵn.');
                        }
                    }
                });
            }

            // Auto-load contacts if partner is already selected
            const collabCustomerId = document.getElementById('collaborate_customer_id');
            if (collabCustomerId && collabCustomerId.value) {
                loadContactPoints(collabCustomerId.value);
            }

            @if($errors->any())
                const errorMessages = @json($errors->all());
                const errorList = errorMessages.map(msg => `<li class="text-left text-sm">${msg}</li>`).join('');
                Swal.fire({
                    icon: 'error',
                    title: 'Vui lòng kiểm tra lại thông tin!',
                    html: `<ul class="list-disc pl-5 space-y-1 max-h-60 overflow-y-auto">${errorList}</ul>`,
                    confirmButtonText: 'Đã hiểu',
                    confirmButtonColor: '#3B82F6',
                    customClass: { popup: 'text-sm' }
                });
                const firstError = document.querySelector('.border-red-500');
                if (firstError) {
                    setTimeout(() => { firstError.scrollIntoView({ behavior: 'smooth', block: 'center' }); firstError.focus(); }, 500);
                }
            @endif
        });
    </script>

    @push('styles')
        <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
        <style>
            .select2-container .select2-selection--single {
                height: 42px !important;
                border-color: #D1D5DB !important;
                border-radius: 0.5rem !important;
                padding-top: 6px !important;
                padding-bottom: 6px !important;
            }
            .select2-container--default .select2-selection--single .select2-selection__arrow {
                height: 40px !important;
            }
            .select2-container--default .select2-selection--single .select2-selection__rendered {
                line-height: 28px !important;
                color: #1F2937 !important;
                font-size: 0.875rem !important;
            }
            .select2-container {
                width: 100% !important;
            }
        </style>
    @endpush

    @push('scripts')
        <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
        <script>
            $(document).ready(function() {
                const selectEl = $('#collaborate_customer_id');
                selectEl.select2({
                    placeholder: "-- Tìm khách hàng (theo tên, MST) --",
                    allowClear: true,
                    width: '100%',
                    ajax: {
                        url: "{{ route('customers.ajax-search') }}",
                        dataType: 'json',
                        delay: 250,
                        data: function (params) {
                            return { q: params.term };
                        },
                        processResults: function (data) {
                            return {
                                results: data.map(item => ({
                                    id: item.id,
                                    text: (item.name_en ? item.name_en + ' (' + item.name + ')' : item.name) + (item.tax_code ? ' [MST: ' + item.tax_code + ']' : ''),
                                    name: item.name,
                                    name_en: item.name_en,
                                    pos_id: item.pos_id,
                                    tax_code: item.tax_code,
                                    phone: item.phone,
                                    email: item.email
                                }))
                            };
                        },
                        cache: true
                    }
                });

                // Ô chọn gõ để tìm (không cần gõ dấu)
                $('#eu_province, #eu_industry').select2({
                    width: '100%',
                    language: { noResults: () => 'Không tìm thấy kết quả' }
                }).on('select2:open', function() {
                    // jQuery 3.6+ không tự đưa con trỏ vào ô tìm kiếm của Select2
                    document.querySelector('.select2-container--open .select2-search__field')?.focus();
                });

                // Auto-trigger fillPartnerData when Select2 changes
                selectEl.on('select2:select select2:clear select2:unselect change', function() {
                    fillPartnerData();
                });

                // --- Flatpickr & Preset Counting logic ---
                const registrationDate = new Date(@json($project->start_date ? $project->start_date->format('Y-m-d') : now()->format('Y-m-d')));
                
                const endPicker = flatpickr("#end_date", {
                    dateFormat: 'Y-m-d',
                    altInput: true,
                    altFormat: 'd/m/Y',
                    locale: 'vn',
                    minDate: 'today',
                    onChange: function(selectedDates, dateStr, instance) {
                        if (selectedDates.length > 0) {
                            const selected = selectedDates[0];
                            let foundPreset = false;
                            [3, 6, 12].forEach(m => {
                                const checkDate = new Date(registrationDate);
                                checkDate.setMonth(checkDate.getMonth() + m);
                                if (checkDate.getFullYear() === selected.getFullYear() &&
                                    checkDate.getMonth() === selected.getMonth() &&
                                    checkDate.getDate() === selected.getDate()) {
                                    updateActivePresetButton(m);
                                    foundPreset = true;
                                }
                            });
                            if (!foundPreset) {
                                updateActivePresetButton(null);
                            }
                        }
                    }
                });

                window.setPresetEndDate = function(months) {
                    const d = new Date(registrationDate);
                    d.setMonth(d.getMonth() + months);
                    const yyyy = d.getFullYear();
                    const mm = String(d.getMonth() + 1).padStart(2, '0');
                    const dd = String(d.getDate()).padStart(2, '0');
                    const dateStr = `${yyyy}-${mm}-${dd}`;
                    endPicker.setDate(dateStr);
                    updateActivePresetButton(months);
                };

                function updateActivePresetButton(months) {
                    const presets = [3, 6, 12];
                    presets.forEach(m => {
                        const btn = document.getElementById(`btn_preset_${m}`);
                        if (btn) {
                            if (m === months) {
                                btn.className = "px-3 py-2 text-xs font-semibold rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors";
                            } else {
                                btn.className = "px-3 py-2 text-xs font-semibold rounded-lg border border-gray-200 hover:border-blue-500 hover:bg-blue-50 text-gray-700 transition-colors";
                            }
                        }
                    });
                }

                // Initialize vendor requirement check
                window.checkVendorRequirement = function() {
                    const vendorSelect = document.getElementById('vendor_id');
                    if (!vendorSelect) return;
                    const selectedOption = vendorSelect.options[vendorSelect.selectedIndex];
                    const vendorName = selectedOption ? (selectedOption.getAttribute('data-name') || selectedOption.text || '') : '';
                    const vendorCode = selectedOption ? (selectedOption.getAttribute('data-code') || '') : '';
                    const vendorTeam = selectedOption ? (selectedOption.getAttribute('data-team') || selectedOption.getAttribute('data-assigned-team') || '') : '';
                    
                    const isFTN = /fortinet|ftn/i.test(vendorName) || /fortinet|ftn/i.test(vendorCode) || vendorTeam === 'po_team';
                    
                    const container = document.getElementById('net_to_ftn_container');
                    const requiredStar = document.getElementById('net_to_ftn_required');
                    const badge = document.getElementById('net_to_ftn_badge');
                    const hint = document.getElementById('net_to_ftn_hint');
                    const input = document.getElementById('net_to_tech_horizon');
                    
                    if (isFTN) {
                        if (container) {
                            container.className = "md:col-span-2 bg-orange-50/70 border-2 border-orange-300 rounded-lg p-4 transition-all shadow-sm";
                        }
                        if (requiredStar) requiredStar.classList.remove('hidden');
                        if (badge) badge.classList.remove('hidden');
                        if (input) {
                            input.setAttribute('required', 'required');
                        }
                        if (hint) {
                            hint.className = "text-xs text-orange-800 font-medium mt-1";
                            hint.innerHTML = '<i class="fas fa-exclamation-triangle mr-1 text-orange-600"></i> <strong>Bắt buộc:</strong> Dự án Fortinet (FTN) phải nhập Net to FTN.';
                        }
                    } else {
                        if (container) {
                            container.className = "md:col-span-2 bg-gray-50 border border-gray-200 rounded-lg p-4 transition-all";
                        }
                        if (requiredStar) requiredStar.classList.add('hidden');
                        if (badge) badge.classList.add('hidden');
                        if (input) {
                            input.removeAttribute('required');
                            input.classList.remove('border-red-500');
                        }
                        if (hint) {
                            hint.className = "text-xs text-gray-500 mt-1";
                            hint.innerHTML = 'Giá trị Net to FTN dùng để PO Team đăng ký giá dự án với Hãng.';
                        }
                    }
                };

                checkVendorRequirement();

                // Prevent duplicate submit & show loading
                let isProjectSubmitting = false;
                document.getElementById('project_form')?.addEventListener('submit', function(e) {
                    // Check Net to FTN requirement for Fortinet
                    const vendorSelect = document.getElementById('vendor_id');
                    let isFTN = false;
                    if (vendorSelect && vendorSelect.selectedIndex >= 0) {
                        const selectedOption = vendorSelect.options[vendorSelect.selectedIndex];
                        const vendorName = selectedOption ? (selectedOption.getAttribute('data-name') || selectedOption.text || '') : '';
                        const vendorCode = selectedOption ? (selectedOption.getAttribute('data-code') || '') : '';
                        const vendorTeam = selectedOption ? (selectedOption.getAttribute('data-team') || selectedOption.getAttribute('data-assigned-team') || '') : '';
                        isFTN = /fortinet|ftn/i.test(vendorName) || /fortinet|ftn/i.test(vendorCode) || vendorTeam === 'po_team';
                    }

                    const netInput = document.getElementById('net_to_tech_horizon');
                    if (isFTN && (!netInput || !netInput.value || parseFloat(netInput.value.replace(/,/g, "")) <= 0)) {
                        e.preventDefault();
                        if (netInput) {
                            netInput.focus();
                            netInput.classList.add('border-red-500');
                        }
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Thiếu thông tin bắt buộc!',
                                text: 'Dự án Fortinet (FTN) bắt buộc phải nhập giá trị Net to FTN (> 0).',
                                confirmButtonText: 'Đã hiểu',
                                confirmButtonColor: '#3B82F6'
                            });
                        } else {
                            alert('Dự án Fortinet (FTN) bắt buộc phải nhập giá trị Net to FTN (> 0).');
                        }
                        return false;
                    }

                    if (!this.checkValidity()) {
                        return;
                    }
                    if (isProjectSubmitting) {
                        e.preventDefault();
                        return false;
                    }
                    isProjectSubmitting = true;
                    const submitBtn = this.querySelector('button[type="submit"]');
                    if (submitBtn) {
                        submitBtn.classList.add('opacity-75', 'pointer-events-none');
                        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Đang lưu cập nhật...';
                    }
                });

                if (typeof updateFollowerCount === 'function') {
                    updateFollowerCount();
                }
                toggleFortinetSN();
                toggleSpecialRequestNote();
            });

            function removeVietnameseTones(str) {
                if (!str) return '';
                str = str.toLowerCase();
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

            function filterFollowers(keyword) {
                const term = removeVietnameseTones(keyword);
                const clearBtn = document.getElementById('clearFollowerSearchBtn');
                if (clearBtn) {
                    clearBtn.classList.toggle('hidden', !keyword);
                }
                const cards = document.querySelectorAll('.follower-card');
                let visibleCount = 0;
                cards.forEach(card => {
                    const rawData = card.getAttribute('data-search') || '';
                    const normalized = removeVietnameseTones(rawData);
                    if (!term || normalized.includes(term) || rawData.toLowerCase().includes(keyword.toLowerCase().trim())) {
                        card.style.display = '';
                        visibleCount++;
                    } else {
                        card.style.display = 'none';
                    }
                });

                const noFound = document.getElementById('noFollowerFound');
                if (noFound) {
                    noFound.classList.toggle('hidden', visibleCount > 0);
                }
            }

            function clearFollowerSearch() {
                const input = document.getElementById('followerSearchInput');
                if (input) {
                    input.value = '';
                    filterFollowers('');
                    input.focus();
                }
            }

            function selectAllFollowers(checked) {
                const cards = document.querySelectorAll('.follower-card');
                cards.forEach(card => {
                    if (card.style.display !== 'none') {
                        const cb = card.querySelector('.follower-checkbox');
                        if (cb) cb.checked = checked;
                    }
                });
                updateFollowerCount();
            }

            function updateFollowerCount() {
                const checkedCount = document.querySelectorAll('.follower-checkbox:checked').length;
                const badge = document.getElementById('followerCount');
                if (badge) {
                    badge.textContent = checkedCount;
                }
            }
        </script>
    @endpush
@endsection
