@extends('layouts.app')

@section('title', 'Khách hàng')
@section('page-title', 'Quản lý Khách hàng')

@section('content')
@include('end-users._tabs')
<div class="bg-white rounded-lg shadow-sm">
    <!-- Header -->
    <div class="p-4 border-b border-gray-200">
        <form action="{{ route('customers.index') }}" method="GET">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
                <!-- Search -->
                <div class="relative lg:col-span-2">
                    <input type="text" name="search" value="{{ request('search') }}" 
                           placeholder="Tìm kiếm theo MST, tên, email, SĐT, End User..." autocomplete="off"
                           class="w-full pl-10 pr-4 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary">
                    <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                </div>
                
                <!-- Filter by Type -->
                <select name="type" 
                        class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
                    <option value="">Tất cả loại</option>
                    <option value="normal" {{ request('type') == 'normal' ? 'selected' : '' }}>Thường</option>
                    <option value="vip" {{ request('type') == 'vip' ? 'selected' : '' }}>VIP</option>
                </select>

                <!-- Filter by Debt Limit -->
                <select name="has_debt_limit" 
                        class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
                    <option value="">Hạn mức nợ</option>
                    <option value="yes" {{ request('has_debt_limit') == 'yes' ? 'selected' : '' }}>Có hạn mức</option>
                    <option value="no" {{ request('has_debt_limit') == 'no' ? 'selected' : '' }}>Không hạn mức</option>
                </select>
            </div>

            <div class="flex flex-wrap items-end gap-3">
                <!-- Date From -->
                <div class="flex-1 min-w-[150px]">
                    <label class="block text-xs text-gray-600 mb-1">Từ ngày</label>
                    <input type="text" id="customerDateFrom" name="date_from" value="{{ request('date_from') }}" 
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"
                           placeholder="Từ ngày">
                </div>

                <!-- Date To -->
                <div class="flex-1 min-w-[150px]">
                    <label class="block text-xs text-gray-600 mb-1">Đến ngày</label>
                    <input type="text" id="customerDateTo" name="date_to" value="{{ request('date_to') }}" 
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"
                           placeholder="Đến ngày">
                </div>

                <!-- Buttons -->
                <div class="flex gap-2">
                    <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark text-sm whitespace-nowrap">
                        <i class="fas fa-filter mr-1"></i>Lọc
                    </button>
                    <a href="{{ route('customers.index') }}" class="px-4 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 text-sm whitespace-nowrap">
                        <i class="fas fa-redo mr-1"></i>Đặt lại
                    </a>
                </div>

                <!-- Export/Import & Add buttons -->
                <div class="flex gap-2 ml-auto">
                    <div class="relative" x-data="{ open: false }">
                        <button @click="open = !open" type="button"
                                class="inline-flex items-center px-4 py-2 bg-success text-white rounded-lg hover:bg-green-600 transition-colors text-sm whitespace-nowrap">
                            <i class="fas fa-file-excel mr-2"></i>Excel
                            <i class="fas fa-chevron-down ml-2 text-xs"></i>
                        </button>
                        <div x-show="open" @click.away="open = false" x-cloak
                             class="absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg border border-gray-200 z-50">
                            <a href="{{ route('customers.export') }}?{{ http_build_query(request()->query()) }}" 
                               class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-t-lg">
                                <i class="fas fa-download mr-2 text-green-600"></i>Export Excel
                            </a>
                            <button type="button" onclick="openImportModal()"
                                    class="w-full flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-b-lg">
                                <i class="fas fa-upload mr-2 text-blue-600"></i>Import Excel
                            </button>
                        </div>
                    </div>
                    <a href="{{ route('customers.create') }}" 
                       class="inline-flex items-center px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark transition-colors text-sm whitespace-nowrap">
                        <i class="fas fa-plus mr-2"></i>Thêm
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- Table - Desktop View -->
    <div class="hidden md:block overflow-x-auto" x-data="{ expanded: null }">
        <table class="w-full" data-module="customers" data-filter-mode="server">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider w-10 no-filter no-sort"></th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider w-10 no-filter no-sort">STT</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider" data-col="tax_code" data-col-title="Mã số thuế">Mã số thuế</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider" data-col="name" data-col-title="Tên công ty">Tên công ty</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider no-filter no-sort">End User (EU)</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider" data-col="email" data-col-title="Email/SĐT">Email/SĐT công ty</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider" data-col="type" data-col-title="Loại">Loại</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider" data-col="am" data-col-title="Sales / AM">Sales / Người tạo</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider" data-col="debt_limit" data-col-title="Hạn mức nợ" data-col-type="number">Hạn mức nợ</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider no-filter no-sort">Thao tác</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                @forelse($customers as $customer)
                <tr class="hover:bg-gray-50 cursor-pointer" @click="expanded === {{ $customer->id }} ? expanded = null : expanded = {{ $customer->id }}">
                    <td class="px-4 py-3 text-center">
                        <i class="fas fa-chevron-right transition-transform duration-200" :class="expanded === {{ $customer->id }} ? 'rotate-90 text-primary' : 'text-gray-400'"></i>
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap text-center text-sm text-gray-500">
                        {{ ($customers->currentPage() - 1) * $customers->perPage() + $loop->iteration }}
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        <span class="font-medium text-gray-900">{{ $customer->tax_code }}</span>
                    </td>
                    <td class="px-4 py-3">
                        <div class="text-sm font-bold text-gray-900 uppercase">
                            {{ $customer->name }}
                            @if($customer->abv_name)
                                <span class="text-xs font-normal text-gray-500 normal-case">({{ $customer->abv_name }})</span>
                            @endif
                        </div>
                        @if($customer->name_en)
                            <div class="text-xs font-medium text-emerald-700 mt-0.5">
                                <i class="fas fa-globe mr-1 text-[10px]"></i>{{ $customer->name_en }}
                            </div>
                        @endif
                        @if($customer->pos_id)
                            <div class="text-xs text-indigo-700 font-medium mt-0.5">
                                <span class="px-1.5 py-0.5 bg-indigo-50 border border-indigo-200 rounded text-[10px]">POS-ID: {{ $customer->pos_id }}</span>
                            </div>
                        @endif
                        <div class="text-xs text-gray-500 mt-1">
                            <i class="fas fa-users mr-1"></i> {{ $customer->contacts->count() }} người liên hệ
                        </div>
                    </td>
                    <td class="px-4 py-3 text-sm max-w-xs" @click.stop>
                        @php $linkedEus = $customer->linked_end_users ?? collect(); @endphp
                        @forelse($linkedEus->take(3) as $eu)
                            <div class="truncate"><a href="{{ route('end-users.show', $eu->id) }}" class="text-primary hover:underline" title="{{ $eu->name }}{{ $eu->tax_code ? ' - ' . $eu->tax_code : '' }}">{{ $eu->abbr ?: $eu->name }}</a></div>
                        @empty
                            <span class="text-gray-400">—</span>
                        @endforelse
                        @if($linkedEus->count() > 3)
                            <a href="{{ route('customers.show', $customer->id) }}" class="text-xs text-gray-500 hover:underline">+{{ $linkedEus->count() - 3 }} EU khác</a>
                        @endif
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">
                        <div><i class="far fa-envelope mr-1 text-xs"></i>{{ $customer->email }}</div>
                        <div class="mt-1"><i class="fas fa-phone-alt mr-1 text-xs text-green-500"></i>{{ $customer->phone }}</div>
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if($customer->type == 'vip')
                            <span class="px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">
                                <i class="fas fa-crown mr-1"></i>VIP
                            </span>
                        @else
                            <span class="px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">
                                Thường
                            </span>
                        @endif
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap text-sm">
                        <div class="font-medium text-gray-900">
                            {{ $customer->creationLog?->user_name ?? ($customer->am ?: '-') }}
                        </div>
                        @if($customer->am && $customer->creationLog?->user_name && $customer->am !== $customer->creationLog?->user_name)
                            <div class="text-xs text-gray-500"><i class="fas fa-user-tag mr-1 text-blue-500"></i>AM: {{ $customer->am }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500 font-medium">
                        {{ number_format($customer->debt_limit) }} đ
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap text-center" @click.stop>
                        <div class="flex items-center justify-center gap-2">
                            <a href="{{ route('customers.show', $customer->id) }}" 
                               class="p-2 text-blue-600 bg-blue-50 rounded-lg hover:bg-blue-100 hover:text-blue-700 transition-colors" 
                               title="Xem chi tiết">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="{{ route('opportunities.create', ['customer_id' => $customer->id]) }}" 
                               class="p-2 text-yellow-600 bg-yellow-50 rounded-lg hover:bg-yellow-100 hover:text-yellow-700 transition-colors" 
                               title="Chuyển thành Cơ hội">
                                <i class="fas fa-funnel-dollar"></i>
                            </a>
                            <a href="{{ route('customers.edit', $customer->id) }}" 
                               class="p-2 text-yellow-600 bg-yellow-50 rounded-lg hover:bg-yellow-100 hover:text-yellow-700 transition-colors" 
                               title="Sửa">
                                <i class="fas fa-edit"></i>
                            </a>
                            <form action="{{ route('customers.destroy', $customer->id) }}" method="POST" class="inline delete-form">
                                @csrf
                                @method('DELETE')
                                <button type="button" 
                                        onclick="confirmDelete(this.form, '{{ $customer->name }}')"
                                        class="p-2 text-red-600 bg-red-50 rounded-lg hover:bg-red-100 hover:text-red-700 transition-colors delete-btn" 
                                        title="Xóa">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <!-- Expandable row for Contacts -->
                <tr x-show="expanded === {{ $customer->id }}" x-cloak class="bg-gray-50">
                    <td colspan="10" class="px-8 py-4">
                        <div class="bg-white rounded-lg border border-gray-200 overflow-hidden shadow-sm">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-100">
                                    <tr>
                                        <th class="px-4 py-2 text-left text-xs font-bold text-gray-600 uppercase">Người liên hệ</th>
                                        <th class="px-4 py-2 text-left text-xs font-bold text-gray-600 uppercase">Chức vụ</th>
                                        <th class="px-4 py-2 text-left text-xs font-bold text-gray-600 uppercase">Số điện thoại</th>
                                        <th class="px-4 py-2 text-left text-xs font-bold text-gray-600 uppercase">Email</th>
                                        <th class="px-4 py-2 text-left text-xs font-bold text-gray-600 uppercase">Ghi chú</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @forelse($customer->contacts as $contact)
                                    <tr class="hover:bg-blue-50 transition-colors">
                                        <td class="px-4 py-2 font-medium text-gray-900">
                                            {{ $contact->name }}
                                            @if($contact->is_primary)
                                            <span class="ml-1 text-[10px] bg-blue-100 text-blue-600 px-1 rounded">Chính</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-2 text-gray-600">{{ $contact->position ?? '-' }}</td>
                                        <td class="px-4 py-2 text-blue-600 font-medium">{{ $contact->phone ?? '-' }}</td>
                                        <td class="px-4 py-2 text-gray-600">{{ $contact->email ?? '-' }}</td>
                                        <td class="px-4 py-2 text-gray-500 text-xs italic">{{ $contact->note ?? '-' }}</td>
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="5" class="px-4 py-4 text-center text-gray-400 italic">
                                            Chưa có thông tin người liên hệ
                                        </td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="10" class="px-4 py-8 text-center text-gray-500">
                        <i class="fas fa-inbox text-4xl mb-2"></i>
                        <p>Không có dữ liệu khách hàng</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="md:hidden divide-y divide-gray-200" x-data="{ expanded: null }">
        @forelse($customers as $customer)
        <div class="p-4 hover:bg-gray-50">
            <div class="flex justify-between items-start mb-2" @click="expanded === {{ $customer->id }} ? expanded = null : expanded = {{ $customer->id }}">
                <div class="flex-1">
                    <div class="font-bold text-gray-900 uppercase">
                        {{ $customer->name }}
                        @if($customer->abv_name)
                            <span class="text-xs font-normal text-gray-500 normal-case">({{ $customer->abv_name }})</span>
                        @endif
                    </div>
                    @if($customer->name_en)
                        <div class="text-xs font-medium text-emerald-700 mt-0.5">
                            <i class="fas fa-globe mr-1 text-[10px]"></i>{{ $customer->name_en }}
                        </div>
                    @endif
                    <div class="flex items-center gap-2 mt-1">
                        <span class="text-sm text-gray-500">MST: {{ $customer->tax_code }}</span>
                        @if(($customer->linked_end_users ?? collect())->isNotEmpty())
                            <div class="text-xs text-gray-600 mt-1"><i class="fas fa-building mr-1 text-purple-500"></i>EU: {{ $customer->linked_end_users->map(fn ($e) => $e->abbr ?: $e->name)->join(', ') }}</div>
                        @endif
                        @if($customer->pos_id)
                            <span class="px-1.5 py-0.2 bg-indigo-50 border border-indigo-200 text-indigo-700 rounded text-[10px] font-semibold">POS-ID: {{ $customer->pos_id }}</span>
                        @endif
                    </div>
                    <div class="text-xs text-gray-600 mt-1">
                        <i class="fas fa-user-tie text-gray-400 mr-1"></i>
                        <span>Sales/Người tạo: <strong>{{ $customer->creationLog?->user_name ?? ($customer->am ?: '-') }}</strong></span>
                        @if($customer->am && $customer->creationLog?->user_name && $customer->am !== $customer->creationLog?->user_name)
                            <span class="text-gray-500 ml-1">(AM: {{ $customer->am }})</span>
                        @endif
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    @if($customer->type == 'vip')
                        <span class="px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">
                            <i class="fas fa-crown mr-1"></i>VIP
                        </span>
                    @endif
                    <i class="fas fa-chevron-down transition-transform duration-200" :class="expanded === {{ $customer->id }} ? 'rotate-180 text-primary' : 'text-gray-400'"></i>
                </div>
            </div>
            
            <div class="space-y-1 text-sm text-gray-600 mb-3" x-show="expanded !== {{ $customer->id }}">
                <div><i class="fas fa-envelope w-4"></i> {{ $customer->email }}</div>
                <div><i class="fas fa-phone w-4"></i> {{ $customer->phone }}</div>
            </div>

            <!-- Mobile Contacts Expansion -->
            <div x-show="expanded === {{ $customer->id }}" x-cloak class="mb-4 space-y-3 bg-gray-50 p-3 rounded-lg border border-gray-200">
                <div class="text-xs font-bold text-gray-500 uppercase mb-2 border-b border-gray-200 pb-1">Danh sách người liên hệ</div>
                @forelse($customer->contacts as $contact)
                <div class="text-sm border-b border-gray-100 last:border-0 pb-2 last:pb-0">
                    <div class="font-medium text-gray-900">{{ $contact->name }} @if($contact->is_primary)<span class="text-[10px] bg-blue-100 text-blue-600 px-1 rounded">Chính</span>@endif</div>
                    <div class="text-xs text-gray-500">{{ $contact->position }}</div>
                    <div class="text-blue-600">{{ $contact->phone }}</div>
                    @if($contact->email)<div class="text-xs text-gray-500">{{ $contact->email }}</div>@endif
                </div>
                @empty
                <div class="text-xs text-gray-400 italic">Chưa có thông tin người liên hệ</div>
                @endforelse
            </div>

            <div class="flex gap-2">
                <a href="{{ route('customers.show', $customer->id) }}" 
                   class="flex-1 text-center px-3 py-2 bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 text-sm">
                    <i class="fas fa-eye mr-1"></i>Xem
                </a>
                <a href="{{ route('opportunities.create', ['customer_id' => $customer->id]) }}" 
                   class="flex-1 text-center px-3 py-2 bg-yellow-100 text-yellow-700 rounded-lg hover:bg-yellow-200 text-sm">
                    <i class="fas fa-funnel-dollar mr-1"></i>Cơ hội
                </a>
                <a href="{{ route('customers.edit', $customer->id) }}" 
                   class="flex-1 text-center px-3 py-2 bg-yellow-100 text-yellow-700 rounded-lg hover:bg-yellow-200 text-sm">
                    <i class="fas fa-edit mr-1"></i>Sửa
                </a>
                <form action="{{ route('customers.destroy', $customer->id) }}" method="POST" class="flex-1 delete-form">
                    @csrf
                    @method('DELETE')
                    <button type="button" 
                            onclick="confirmDelete(this.form, '{{ $customer->name }}')"
                            class="w-full px-3 py-2 bg-red-100 text-red-700 rounded-lg hover:bg-red-200 text-sm delete-btn">
                        <i class="fas fa-trash mr-1"></i>Xóa
                    </button>
                </form>
            </div>
        </div>
        @empty
        <div class="p-8 text-center text-gray-500">
            <i class="fas fa-inbox text-4xl mb-2"></i>
            <p>Không có dữ liệu khách hàng</p>
        </div>
        @endforelse
    </div>

    <!-- Pagination -->
    @if($customers->hasPages())
    <div class="px-4 py-3 border-t border-gray-200">
        {{ $customers->appends(request()->query())->links() }}
    </div>
    @endif
</div>

<!-- Import Excel Modal -->
<div id="importModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50 flex items-center justify-center">
    <div class="bg-white rounded-lg shadow-xl max-w-2xl w-full mx-4 max-h-[90vh] overflow-y-auto">
        <div class="p-6 border-b border-gray-200">
            <div class="flex items-center justify-between">
                <h3 class="text-xl font-semibold text-gray-900">
                    <i class="fas fa-file-excel text-green-600 mr-2"></i>Import Khách hàng từ Excel
                </h3>
                <button type="button" onclick="closeImportModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
        </div>
        
        <div class="p-6">
            <!-- Template Download -->
            <div class="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                <div class="flex items-start">
                    <i class="fas fa-info-circle text-blue-600 mt-1 mr-3"></i>
                    <div class="flex-1">
                        <h4 class="font-medium text-blue-900 mb-2">Tải file mẫu</h4>
                        <p class="text-sm text-blue-700 mb-3">
                            Tải file Excel mẫu để đảm bảo định dạng dữ liệu đúng. Nếu mã KH đã tồn tại, hệ thống sẽ cập nhật thông tin.
                        </p>
                        <a href="{{ route('customers.import.template') }}" 
                           class="inline-flex items-center px-4 py-2 text-sm bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            <i class="fas fa-download mr-2"></i>
                            Tải file mẫu Excel
                        </a>
                    </div>
                </div>
            </div>

            <!-- Upload Form -->
            <form action="{{ route('customers.import') }}" method="POST" enctype="multipart/form-data" id="importForm">
                @csrf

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
                                <label for="fileInput" class="text-blue-600 hover:text-blue-700 cursor-pointer font-medium">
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
function openImportModal() {
    document.getElementById('importModal').classList.remove('hidden');
}

function closeImportModal() {
    document.getElementById('importModal').classList.add('hidden');
    clearFile();
}

const dropZone = document.getElementById('dropZone');
const fileInput = document.getElementById('fileInput');
const submitBtn = document.getElementById('submitBtn');
const dropZoneContent = document.getElementById('dropZoneContent');
const fileInfo = document.getElementById('fileInfo');

document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('customerDateFrom')) {
        flatpickr("#customerDateFrom", {
            dateFormat: "Y-m-d",
            altInput: true,
            altFormat: "d/m/Y",
            locale: "vn"
        });
    }
    if (document.getElementById('customerDateTo')) {
        flatpickr("#customerDateTo", {
            dateFormat: "Y-m-d",
            altInput: true,
            altFormat: "d/m/Y",
            locale: "vn"
        });
    }
});

if (fileInput) {
    fileInput.addEventListener('change', function(e) {
        if (this.files.length > 0) {
            displayFileInfo(this.files[0]);
        }
    });
}

if (dropZone) {
    dropZone.addEventListener('dragover', function(e) {
        e.preventDefault();
        this.classList.add('border-blue-500', 'bg-blue-50');
    });

    dropZone.addEventListener('dragleave', function(e) {
        e.preventDefault();
        this.classList.remove('border-blue-500', 'bg-blue-50');
    });

    dropZone.addEventListener('drop', function(e) {
        e.preventDefault();
        this.classList.remove('border-blue-500', 'bg-blue-50');
        
        const files = e.dataTransfer.files;
        if (files.length > 0) {
            fileInput.files = files;
            displayFileInfo(files[0]);
        }
    });
}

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

document.getElementById('importModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeImportModal();
    }
});
</script>
@endpush
@endsection
