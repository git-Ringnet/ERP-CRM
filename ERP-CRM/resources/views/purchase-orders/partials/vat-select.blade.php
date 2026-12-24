{{-- Ô chọn VAT của dòng sản phẩm, cùng các mức với đơn hàng bán. $name: tên ô, $value: % đang chọn (-1 = không chịu thuế) --}}
@php $vatValue = is_numeric($value ?? null) ? (float) $value : 8.0; @endphp
<label class="block text-xs font-medium text-gray-600 mb-1">VAT</label>
<select name="{{ $name }}" class="w-full px-1 py-1.5 pr-6 text-sm border border-gray-300 rounded item-vat" onchange="calculateRow(this)">
    @foreach(\App\Models\PurchaseOrderItem::VAT_OPTIONS as $rate => $label)
        <option value="{{ $rate }}" {{ $vatValue === (float) $rate ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
    @if(!array_key_exists((string) $vatValue, \App\Models\PurchaseOrderItem::VAT_OPTIONS))
        <option value="{{ $vatValue }}" selected>{{ $vatValue }}%</option>
    @endif
</select>
