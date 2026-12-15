{{-- Thông tin người nhận / giao hàng của phiếu xuất (lấy từ yêu cầu xuất hóa đơn Admin gửi và SO liên quan) --}}
@php
    $delivery = $export->deliveryInfo($deliverySale ?? null);
    $deliveryRows = array_filter([
        'Người nhận' => $delivery['contact'],
        'SĐT người nhận' => $delivery['phone'],
        'Địa chỉ giao hàng' => $delivery['address'],
        'Ngày giao dự kiến' => $delivery['delivery_date'],
        'Khách hàng' => $delivery['customer'],
        'Partner (SI)' => $delivery['partner'],
        'End User' => $delivery['end_user'],
    ], fn ($v) => filled($v));
@endphp
<div class="border border-teal-200 rounded-lg p-3 bg-teal-50/40">
    <h5 class="font-bold text-xs text-teal-900 mb-2 flex items-center gap-1.5">
        <i class="fas fa-shipping-fast text-teal-600"></i> Thông tin giao hàng
        @if($delivery['invoice_request_id'])
            <span class="font-normal text-gray-500">(theo yêu cầu xuất hóa đơn #{{ $delivery['invoice_request_id'] }})</span>
        @endif
    </h5>
    @if($deliveryRows)
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1 text-xs text-gray-700">
            @foreach($deliveryRows as $label => $value)
                <div class="{{ $label === 'Địa chỉ giao hàng' ? 'sm:col-span-2' : '' }}">
                    <dt class="inline text-gray-500">{{ $label }}:</dt>
                    <dd class="inline font-medium whitespace-pre-line">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    @else
        <p class="text-xs text-gray-400 italic">Chưa có thông tin người nhận / giao hàng.</p>
    @endif
</div>
