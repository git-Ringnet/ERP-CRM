{{-- Hold PO "Chờ duyệt" / "Đã đặt": giữ PO, trả yêu cầu đặt hàng về Sales sửa --}}
@php
    $holdRequests = app(\App\Services\PurchaseOrderHoldService::class)->linkedRequests($purchaseOrder);
    $holdRequestIds = array_map('intval', old('request_ids', $holdRequests->count() === 1 ? $holdRequests->pluck('id')->all() : []));
    $holdErrors = $errors->hasAny(['hold_reason', 'hold_target', 'request_ids', 'request_ids.*']);
@endphp
<div id="hold-revision-modal" class="{{ $holdErrors || request()->boolean('hold') ? '' : 'hidden' }} fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 p-4">
    <form action="{{ route('purchase-orders.toggle-hold', $purchaseOrder) }}" method="POST"
        class="bg-white rounded-xl shadow-xl w-full max-w-lg max-h-full overflow-y-auto p-6 space-y-4 text-left">
        @csrf
        <div>
            <h3 class="text-lg font-bold text-gray-800">Hold PO {{ $purchaseOrder->code }}</h3>
            <p class="text-sm text-gray-600 mt-1">PO, mã PO và số PO với hãng được giữ nguyên. Khi yêu cầu được duyệt lại, thay đổi của Sales vào thẳng PO này và PO tự về "Chờ duyệt".</p>
        </div>

        @if($holdErrors)
            <div class="text-sm text-red-600">{{ $errors->first() }}</div>
        @endif

        <div id="hold-request-list">
            <div class="text-sm font-semibold text-gray-700 mb-1">Đơn bán trả về Sales</div>
            @foreach($holdRequests as $holdRequest)
                <label class="flex items-center text-sm text-gray-700 py-1">
                    <input type="checkbox" name="request_ids[]" value="{{ $holdRequest->id }}" class="mr-2 rounded border-gray-300"
                        {{ in_array((int) $holdRequest->id, $holdRequestIds, true) ? 'checked' : '' }}>
                    {{ $holdRequest->sale?->code ?? 'N/A' }} - {{ $holdRequest->sale?->customer_name }} ({{ $holdRequest->code }})
                </label>
            @endforeach
        </div>

        <div>
            <div class="text-sm font-semibold text-gray-700 mb-1">{{ $purchaseOrder->status === 'approved' ? 'Cách xử lý' : 'Sales cần sửa' }}</div>
            <label class="flex items-center text-sm text-gray-700 py-1">
                <input type="radio" name="hold_target" value="pnl" class="mr-2" {{ old('hold_target', 'pnl') === 'pnl' ? 'checked' : '' }}>
                BOM / P&amp;L (mở lại P&amp;L, phải duyệt P&amp;L lại)
            </label>
            <label class="flex items-center text-sm text-gray-700 py-1">
                <input type="radio" name="hold_target" value="order_request" class="mr-2" {{ old('hold_target') === 'order_request' ? 'checked' : '' }}>
                Chỉ yêu cầu đặt hàng
            </label>
            @if($purchaseOrder->status === 'approved')
                <label class="flex items-center text-sm text-gray-700 py-1">
                    <input type="radio" name="hold_target" value="pause" class="mr-2" {{ old('hold_target') === 'pause' ? 'checked' : '' }}>
                    Chỉ tạm dừng, không trả về Sales
                </label>
            @endif
        </div>

        <div>
            <label for="hold_revision_reason" class="text-sm font-semibold text-gray-700">Lý do <span class="text-red-500">*</span></label>
            <textarea name="hold_reason" id="hold_revision_reason" rows="3" maxlength="1000" required
                class="w-full mt-1 px-3 py-2 text-sm border border-gray-300 rounded-lg" placeholder="VD: Sai BOM, thiếu license X">{{ old('hold_reason') }}</textarea>
        </div>

        <div class="flex justify-end gap-2">
            <button type="button" onclick="document.getElementById('hold-revision-modal').classList.add('hidden')"
                class="px-4 py-2 text-sm font-semibold text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50">Đóng</button>
            <button type="submit" class="px-4 py-2 text-sm font-bold text-white bg-orange-500 rounded-lg hover:bg-orange-600" id="hold-submit">Hold &amp; trả về Sales</button>
        </div>
    </form>
</div>
@if($purchaseOrder->status === 'approved')
    <script>
        (function () {
            const modal = document.getElementById('hold-revision-modal');
            const sync = () => {
                const pause = modal.querySelector('[name=hold_target]:checked')?.value === 'pause';
                document.getElementById('hold-request-list').classList.toggle('hidden', pause);
                document.getElementById('hold-submit').textContent = pause ? 'Hold tạm dừng' : 'Hold & trả về Sales';
            };
            modal.addEventListener('change', sync);
            sync();
        })();
    </script>
@endif
