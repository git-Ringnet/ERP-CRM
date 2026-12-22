@extends('layouts.app')

@section('title', 'Đơn hàng ' . $sale->code . ' (Kho)')
@section('page-title', 'Đơn hàng ' . $sale->code)

@section('content')
    <div class="space-y-4">
        <div class="bg-white rounded-lg shadow-sm p-4">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h2 class="text-lg font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-shopping-cart text-indigo-600"></i> {{ $sale->code }}
                    <span class="px-2 py-0.5 text-xs font-semibold rounded-full {{ $sale->dashboard_status_color }}">{{ $sale->dashboard_status_label }}</span>
                </h2>
                <span class="text-xs text-gray-500"><i class="fas fa-info-circle mr-1"></i>Bản rút gọn cho Kho: không hiển thị giá, P&L, công nợ</span>
            </div>
            <dl class="grid grid-cols-1 md:grid-cols-3 gap-x-6 gap-y-2 text-sm">
                <div><dt class="text-gray-500 text-xs">Khách hàng</dt><dd class="font-medium text-gray-900">{{ $sale->customer_name ?: ($sale->customer?->name ?? '-') }}</dd></div>
                <div><dt class="text-gray-500 text-xs">Partner (SI)</dt><dd class="font-medium text-gray-900">{{ $sale->si_name_en ?: '-' }}</dd></div>
                <div><dt class="text-gray-500 text-xs">End User</dt><dd class="font-medium text-gray-900">{{ $sale->eu_name ?: '-' }}@if($sale->eu_tax_code) - {{ $sale->eu_tax_code }}@endif</dd></div>
                <div><dt class="text-gray-500 text-xs">Sales PIC</dt><dd class="font-medium text-gray-900">{{ $sale->user?->name ?? '-' }}</dd></div>
                <div><dt class="text-gray-500 text-xs">Ngày đơn</dt><dd class="font-medium text-gray-900">{{ $sale->date?->format('d/m/Y') ?? '-' }}</dd></div>
                <div><dt class="text-gray-500 text-xs">Ngày giao dự kiến</dt><dd class="font-medium text-gray-900">{{ $sale->delivery_date?->format('d/m/Y') ?? '-' }}</dd></div>
                @if($sale->project)
                    <div><dt class="text-gray-500 text-xs">Dự án</dt><dd class="font-medium text-gray-900">{{ $sale->project->code }} - {{ $sale->project->name }}</dd></div>
                @endif
                @if($sale->delivery_address)
                    <div class="md:col-span-2"><dt class="text-gray-500 text-xs">Địa chỉ giao hàng (trên SO)</dt><dd class="font-medium text-gray-900 whitespace-pre-line">{{ $sale->delivery_address }}</dd></div>
                @endif
            </dl>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-4">
            <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-1.5"><i class="fas fa-boxes text-orange-500"></i> Sản phẩm trong đơn</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-600 text-xs uppercase">
                        <tr>
                            <th class="px-3 py-2 text-left">Sản phẩm</th>
                            <th class="px-3 py-2 text-center">SL đặt</th>
                            <th class="px-3 py-2 text-center">Đã xuất</th>
                            <th class="px-3 py-2 text-center">Còn lại</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($sale->items as $item)
                            <tr>
                                <td class="px-3 py-2">{{ $item->product_name ?: ($item->product->name ?? 'N/A') }} @if($item->product?->code)<span class="text-gray-400">({{ $item->product->code }})</span>@endif</td>
                                <td class="px-3 py-2 text-center font-semibold">{{ number_format($item->quantity) }}</td>
                                <td class="px-3 py-2 text-center">{{ number_format($item->exported_quantity) }}</td>
                                <td class="px-3 py-2 text-center {{ $item->remaining_exportable_quantity > 0 ? 'text-orange-600 font-semibold' : 'text-gray-400' }}">{{ number_format($item->remaining_exportable_quantity) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-4 text-center text-gray-400">Không có sản phẩm</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-4">
            <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-1.5"><i class="fas fa-truck text-teal-600"></i> Phiếu xuất kho của đơn ({{ $exports->count() }})</h3>
            <div class="space-y-3">
                @forelse($exports as $export)
                    <div class="border border-gray-200 rounded-lg p-3">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2 text-sm">
                            <a href="{{ route('exports.show', $export) }}" class="font-semibold text-orange-600 hover:underline">{{ $export->code }}</a>
                            <span class="text-xs text-gray-500">
                                {{ $export->date?->format('d/m/Y') }} · Kho: {{ $export->warehouse->name ?? 'Nhiều kho' }} · SL: {{ number_format($export->total_qty) }}
                            </span>
                        </div>
                        @include('exports.partials.delivery-info', ['export' => $export, 'deliverySale' => $sale])
                    </div>
                @empty
                    <p class="text-sm text-gray-400">Chưa có phiếu xuất.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
