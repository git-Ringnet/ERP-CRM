{{-- Tình trạng hóa đơn của phiếu xuất: Đã xuất HĐ (kèm số HĐ) / Đã yêu cầu xuất HĐ / Chưa yêu cầu --}}
@php $invoiceStatus = $export->invoiceStatus(); @endphp
@if($invoiceStatus)
    @php
        $invoiceStatusClass = [
            'emerald' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'amber' => 'bg-amber-50 text-amber-700 border-amber-200',
            'gray' => 'bg-gray-50 text-gray-500 border-gray-200',
        ][$invoiceStatus['color']];
        $invoiceStatusUrl = $invoiceStatus['request_id'] && \Illuminate\Support\Facades\Route::has('invoice-requests.show')
            ? route('invoice-requests.show', $invoiceStatus['request_id']) : null;
    @endphp
    <div class="{{ $class ?? 'mt-1' }}">
        @if($invoiceStatusUrl)
            <a href="{{ $invoiceStatusUrl }}" class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-bold rounded border {{ $invoiceStatusClass }} hover:underline whitespace-nowrap" title="Mở yêu cầu xuất hóa đơn #{{ $invoiceStatus['request_id'] }}">
        @else
            <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-bold rounded border {{ $invoiceStatusClass }} whitespace-nowrap">
        @endif
            <i class="fas fa-file-invoice mr-1"></i>{{ $invoiceStatus['label'] }}@if($invoiceStatus['number']): {{ $invoiceStatus['number'] }}@endif
        @if($invoiceStatusUrl)</a>@else</span>@endif
    </div>
@endif
