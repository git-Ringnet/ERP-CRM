@extends('layouts.app')

@section('title', 'Chi tiết End User')
@section('page-title', 'Chi tiết End User (EU)')

@section('content')
@include('end-users._tabs')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <a href="{{ route('end-users.index') }}" class="inline-flex items-center px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200">
            <i class="fas fa-arrow-left mr-2"></i>Quay lại
        </a>
        <div class="flex gap-2">
            @can('edit_customers')
            <a href="{{ route('end-users.edit', $endUser) }}" class="inline-flex items-center px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark">
                <i class="fas fa-edit mr-2"></i>Chỉnh sửa
            </a>
            @endcan
            @can('delete_customers')
            @if($projects->isEmpty() && $sales->isEmpty())
            <form action="{{ route('end-users.destroy', $endUser) }}" method="POST" onsubmit="return confirm('Xóa End User này?')">
                @csrf @method('DELETE')
                <button type="submit" class="inline-flex items-center px-4 py-2 bg-danger text-white rounded-lg hover:bg-red-700">
                    <i class="fas fa-trash mr-2"></i>Xóa
                </button>
            </form>
            @endif
            @endcan
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-lg font-semibold text-gray-800"><i class="fas fa-building mr-2 text-primary"></i>{{ $endUser->name }}</h2>
        </div>
        @php
            $info = [
                'Tên tiếng Anh' => $endUser->name_en,
                'Tên viết tắt' => $endUser->abbr,
                'MST / Website' => $endUser->tax_code,
                'Tỉnh / Thành phố' => $endUser->province,
                'Ngành nghề' => $industries[$endUser->industry] ?? $endUser->industry,
                'Địa chỉ' => $endUser->address,
                'Người liên hệ' => collect([$endUser->contact_name, $endUser->contact_position])->filter()->join(' – '),
                'SĐT / Email' => collect([$endUser->contact_phone, $endUser->contact_email])->filter()->join(' · '),
                'Người tạo' => ($endUser->creator?->name ?? '—') . ' · ' . $endUser->created_at?->format('d/m/Y H:i'),
            ];
        @endphp
        <div class="p-6 grid grid-cols-1 md:grid-cols-3 gap-5">
            @foreach($info as $label => $val)
                <div>
                    <label class="block text-sm font-medium text-gray-500 mb-1">{{ $label }}</label>
                    <p class="text-sm text-gray-900">{{ $val ?: 'Chưa cập nhật' }}</p>
                </div>
            @endforeach
            @if($endUser->note)
                <div class="md:col-span-3">
                    <label class="block text-sm font-medium text-gray-500 mb-1">Ghi chú</label>
                    <p class="text-sm text-gray-900 whitespace-pre-line">{{ $endUser->note }}</p>
                </div>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-base font-semibold text-gray-800"><i class="fas fa-project-diagram mr-2 text-primary"></i>Dự án liên quan ({{ $projects->count() }})</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Mã</th>
                        <th class="px-4 py-2 text-left">Tên dự án</th>
                        <th class="px-4 py-2 text-left">Hãng</th>
                        <th class="px-4 py-2 text-left">Làm cùng</th>
                        <th class="px-4 py-2 text-left">Sales</th>
                        <th class="px-4 py-2 text-left">Trạng thái</th>
                        <th class="px-4 py-2 text-left">Ngày tạo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($projects as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 whitespace-nowrap"><a href="{{ route('projects.show', $p) }}" class="text-primary hover:underline font-medium">{{ $p->code }}</a></td>
                        <td class="px-4 py-2">{{ $p->name }}</td>
                        <td class="px-4 py-2">{{ $p->vendor?->name ?? '—' }}</td>
                        <td class="px-4 py-2">
                            @if($p->collaborate_type === 'end_user')
                                <span class="px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 text-xs">Trực tiếp EU</span>
                            @else
                                {{ $p->customer?->name ?? $p->collaborate_company ?? '—' }}
                            @endif
                        </td>
                        <td class="px-4 py-2">{{ $p->manager?->name ?? '—' }}</td>
                        <td class="px-4 py-2">{{ $p->status_label }}</td>
                        <td class="px-4 py-2 whitespace-nowrap">{{ $p->created_at?->format('d/m/Y') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-gray-500">Chưa có dự án.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-base font-semibold text-gray-800"><i class="fas fa-file-invoice-dollar mr-2 text-primary"></i>Đơn bán (SO) liên quan ({{ $sales->count() }})</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Mã SO</th>
                        <th class="px-4 py-2 text-left">Ngày</th>
                        <th class="px-4 py-2 text-left">Khách hàng (Partner)</th>
                        <th class="px-4 py-2 text-left">Dự án</th>
                        <th class="px-4 py-2 text-right">Tổng tiền</th>
                        <th class="px-4 py-2 text-left">Trạng thái</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($sales as $s)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 whitespace-nowrap"><a href="{{ route('sales.show', $s) }}" class="text-primary hover:underline font-medium">{{ $s->code }}</a></td>
                        <td class="px-4 py-2 whitespace-nowrap">{{ $s->date ? \Carbon\Carbon::parse($s->date)->format('d/m/Y') : '—' }}</td>
                        <td class="px-4 py-2">{{ $s->customer?->name ?? $s->customer_name }}</td>
                        <td class="px-4 py-2">{{ $s->project ? $s->project->code : '—' }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">{{ number_format((float) $s->total, 0, ',', '.') }}</td>
                        <td class="px-4 py-2">{{ $s->status_label }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">Chưa có đơn bán.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
