@extends('layouts.app')

@section('title', 'End User (EU)')
@section('page-title', 'Quản lý Khách hàng')

@section('content')
@include('end-users._tabs')
<div class="bg-white rounded-lg shadow-sm">
    <div class="p-4 border-b border-gray-200">
        <form action="{{ route('end-users.index') }}" method="GET" class="flex flex-wrap items-end gap-3">
            <div class="relative flex-1 min-w-[240px]">
                <input type="text" name="search" value="{{ request('search') }}" autocomplete="off"
                       placeholder="Tìm theo tên EU, MST/website, người liên hệ, SĐT, email..."
                       class="w-full pl-10 pr-4 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary">
                <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
            </div>
            <select name="province" class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
                <option value="">Tất cả tỉnh/thành</option>
                @foreach($provinces as $p)
                    <option value="{{ $p }}" @selected(request('province') == $p)>{{ $p }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark text-sm whitespace-nowrap">
                <i class="fas fa-filter mr-1"></i>Lọc
            </button>
            <a href="{{ route('end-users.index') }}" class="px-4 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 text-sm whitespace-nowrap">
                <i class="fas fa-redo mr-1"></i>Đặt lại
            </a>
            @can('create_customers')
            <a href="{{ route('end-users.create') }}" class="ml-auto inline-flex items-center px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark text-sm whitespace-nowrap">
                <i class="fas fa-plus mr-2"></i>Thêm EU
            </a>
            @endcan
        </form>
        <p class="text-xs text-gray-500 mt-2">
            <i class="fas fa-info-circle mr-1"></i>EU được tự lưu từ Đăng ký dự án và Đơn bán (SO); danh sách này tách riêng khỏi Khách hàng (Partner).
        </p>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase w-12">STT</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">MST / Website</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tên End User</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tỉnh/TP</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Người liên hệ</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Dự án</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">SO</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Thao tác</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                @forelse($endUsers as $eu)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 text-center text-sm text-gray-500">{{ $endUsers->firstItem() + $loop->index }}</td>
                    <td class="px-4 py-3 text-sm font-medium text-gray-900 whitespace-nowrap">{{ $eu->tax_code ?: '—' }}</td>
                    <td class="px-4 py-3 text-sm">
                        <a href="{{ route('end-users.show', $eu) }}" class="font-medium text-primary hover:underline">{{ $eu->name }}</a>
                        @if($eu->name_en || $eu->abbr)
                            <div class="text-xs text-gray-500">{{ $eu->name_en }}{{ $eu->abbr ? ' · ' . $eu->abbr : '' }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-700">{{ $eu->province ?: '—' }}</td>
                    <td class="px-4 py-3 text-sm text-gray-700">
                        @if($eu->contact_name)
                            <div>{{ $eu->contact_name }}{{ $eu->contact_position ? ' – ' . $eu->contact_position : '' }}</div>
                            <div class="text-xs text-gray-500">{{ collect([$eu->contact_phone, $eu->contact_email])->filter()->join(' · ') }}</div>
                        @else
                            —
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center text-sm">
                        <span class="px-2 py-0.5 rounded-full {{ $eu->projects_count ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-500' }}">{{ $eu->projects_count }}</span>
                    </td>
                    <td class="px-4 py-3 text-center text-sm">
                        <span class="px-2 py-0.5 rounded-full {{ $eu->sales_count ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-500' }}">{{ $eu->sales_count }}</span>
                    </td>
                    <td class="px-4 py-3 text-center text-sm whitespace-nowrap">
                        <a href="{{ route('end-users.show', $eu) }}" class="text-blue-600 hover:text-blue-800 mx-1" title="Xem"><i class="fas fa-eye"></i></a>
                        @can('edit_customers')
                        <a href="{{ route('end-users.edit', $eu) }}" class="text-yellow-600 hover:text-yellow-800 mx-1" title="Sửa"><i class="fas fa-edit"></i></a>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">Chưa có End User nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $endUsers->links() }}</div>
</div>
@endsection
