{{--
    Khung tổng giá trị mua hàng: mua bằng VND, mua bằng USD, tổng quy ra USD và VND.
    Mỗi PO quy đổi theo tỷ giá của chính PO đó (tỷ giá kế toán tại ngày tạo PO), không cộng dồn rồi mới quy đổi.
    $values: PurchaseOrder::summarizeValues(), $note: dòng ghi chú phạm vi số liệu (tuỳ chọn),
    $orderCount: số đơn mua hàng hiện thêm ở ô đầu (tuỳ chọn)
--}}
<div>
    <div class="grid grid-cols-1 {{ isset($orderCount) ? 'md:grid-cols-4' : 'md:grid-cols-3' }} gap-4">
        @isset($orderCount)
        <div class="bg-primary text-white rounded-lg shadow-sm p-4">
            <div class="flex justify-between items-center">
                <div>
                    <p class="text-sm opacity-80">Đơn mua hàng</p>
                    <p class="text-2xl font-bold">{{ number_format($orderCount) }}</p>
                </div>
                <i class="fas fa-shopping-cart text-3xl opacity-50"></i>
            </div>
        </div>
        @endisset
        <div class="bg-white rounded-lg shadow p-4 border-l-4 border-emerald-500">
            <p class="text-sm text-gray-500">Mua bằng VNĐ <span class="text-xs text-gray-400">({{ number_format($values['vnd_count']) }} PO)</span></p>
            <p class="text-2xl font-bold text-emerald-700">{{ number_format($values['vnd'], 0, ',', '.') }}đ</p>
            <p class="text-xs text-gray-500 mt-0.5">≈ ${{ number_format($values['vnd_in_usd'], 2) }}</p>
        </div>
        <div class="bg-white rounded-lg shadow p-4 border-l-4 border-blue-500">
            <p class="text-sm text-gray-500">Mua bằng USD <span class="text-xs text-gray-400">({{ number_format($values['usd_count']) }} PO)</span></p>
            <p class="text-2xl font-bold text-blue-700">${{ number_format($values['usd'], 2) }}</p>
            <p class="text-xs text-gray-500 mt-0.5">≈ {{ number_format($values['usd_in_vnd'], 0, ',', '.') }}đ</p>
        </div>
        <div class="bg-white rounded-lg shadow p-4 border-l-4 border-primary">
            <p class="text-sm text-gray-500">Tổng giá trị (VNĐ + USD)</p>
            <p class="text-2xl font-bold text-primary">${{ number_format($values['total_usd'], 2) }}</p>
            <p class="text-sm font-semibold text-gray-700 mt-0.5">{{ number_format($values['total_vnd'], 0, ',', '.') }}đ</p>
        </div>
    </div>
    <p class="text-xs text-gray-400 mt-1">
        @if(!empty($note)){{ $note }}. @endif
        Giá chưa VAT. Mỗi PO quy đổi theo tỷ giá kế toán tại ngày tạo PO.
    </p>
</div>
