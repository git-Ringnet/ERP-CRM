{{--
    Sửa loại tiền và giá mua của PO đã lập, kể cả PO đã nhận hàng (PO cũ nhập giá VNĐ nhưng lưu thành USD).
    Ô tiền dùng chung partials/money-input (class item-list-price / item-price, select #priceCurrencySelect).
    Nhận $purchaseOrder, $isForeign, $symbol, $currencyCode.
--}}
@php
    $pcForeignCode = $isForeign ? $currencyCode : 'USD';
    $pcForeignSymbol = $isForeign ? $symbol : '$';
    $pcRate = $purchaseOrder->usdRate();
    $pcMoney = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
@endphp
<div id="price-correction-modal" class="fixed inset-0 z-50 hidden bg-black bg-opacity-50 flex items-center justify-center p-3">
    <form action="{{ route('purchase-orders.correct-prices', $purchaseOrder) }}" method="POST" id="price-correction-form"
        class="bg-white rounded-xl shadow-xl w-full max-w-5xl max-h-[92vh] flex flex-col">
        @csrf
        <div class="px-5 py-4 border-b bg-gray-50 rounded-t-xl flex justify-between items-center">
            <h3 class="font-bold text-gray-800"><i class="fas fa-coins text-amber-600 mr-2"></i>Sửa loại tiền & giá mua - {{ $purchaseOrder->code }}</h3>
            <button type="button" onclick="togglePriceCorrection(false)" class="text-gray-400 hover:text-gray-600" aria-label="Đóng"><i class="fas fa-times text-lg"></i></button>
        </div>

        <div class="p-5 space-y-4 overflow-y-auto">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="priceCurrencySelect" class="block text-sm font-medium text-gray-700 mb-1">Giá nhập theo</label>
                    <select name="price_currency" id="priceCurrencySelect" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                        <option value="USD" {{ $isForeign ? 'selected' : '' }}>{{ $pcForeignCode }} ({{ $pcForeignSymbol }}) - mua bằng ngoại tệ</option>
                        <option value="VND" {{ $isForeign ? '' : 'selected' }}>VNĐ (đ) - mua trong nước</option>
                    </select>
                    <p class="text-xs text-gray-500 mt-1">Tỷ giá đã chốt của PO (ngày PO {{ $purchaseOrder->order_date->format('d/m/Y') }}): 1 USD = {{ \App\Models\ExchangeRatePeriod::formatRate($pcRate) }}đ, giữ nguyên khi sửa giá.</p>
                </div>
                <div id="pcConvertBox" class="hidden text-sm bg-amber-50 border border-amber-200 rounded-lg p-3">
                    <p class="font-semibold text-amber-800 mb-1">Các con số đang có trên PO:</p>
                    <label class="flex items-start gap-2 py-0.5"><input type="radio" name="pc_mode" value="keep" class="mt-1" checked>
                        <span>Đã đúng là <b class="pc-target"></b>, giữ nguyên con số</span></label>
                    <label class="flex items-start gap-2 py-0.5" id="pcConvertOption"><input type="radio" name="pc_mode" value="convert" class="mt-1">
                        <span>Là <b class="pc-source"></b>, quy đổi sang <b class="pc-target"></b> theo tỷ giá của PO</span></label>
                </div>
            </div>

            <div class="overflow-x-auto border border-gray-200 rounded-lg">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-3 py-2 text-left">Sản phẩm</th>
                            <th class="px-3 py-2 text-right">SL</th>
                            <th class="px-3 py-2 text-right">Giá list</th>
                            <th class="px-3 py-2 text-right">Giá mua</th>
                            <th class="px-3 py-2 text-right">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($purchaseOrder->items as $pcItem)
                            <tr class="pc-row" data-qty="{{ (float) $pcItem->quantity }}">
                                <td class="px-3 py-2 font-medium text-gray-800">{{ $pcItem->product_name }}</td>
                                <td class="px-3 py-2 text-right">{{ (float) $pcItem->quantity }}</td>
                                <td class="px-3 py-2 text-right"><input type="number" step="any" min="0" name="items[{{ $pcItem->id }}][warehouse_unit_price]" value="{{ $pcMoney($pcItem->warehouse_unit_price) }}"
                                    class="item-list-price w-36 px-2 py-1.5 text-right text-sm border border-gray-300 rounded">
                                    <p class="pc-list-error hidden mt-1 text-xs text-red-600">Giá list đang thấp hơn giá mua</p></td>
                                <td class="px-3 py-2 text-right"><input type="number" step="any" min="0" name="items[{{ $pcItem->id }}][unit_price]" value="{{ $pcMoney($pcItem->unit_price) }}" required
                                    class="item-price w-36 px-2 py-1.5 text-right text-sm font-semibold text-blue-700 border border-gray-300 rounded"></td>
                                <td class="px-3 py-2 text-right font-semibold pc-line-total"></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Phí vận chuyển</label>
                        <input type="number" step="any" min="0" name="shipping_cost" value="{{ $pcMoney($purchaseOrder->shipping_cost) }}" class="w-full px-2 py-1.5 text-right text-sm border border-gray-300 rounded">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Chi phí khác</label>
                        <input type="number" step="any" min="0" name="other_cost" value="{{ $pcMoney($purchaseOrder->other_cost) }}" class="w-full px-2 py-1.5 text-right text-sm border border-gray-300 rounded">
                    </div>
                </div>
                <div class="text-right text-sm">
                    <p class="text-gray-500">Tổng hiện tại (chưa VAT): <span id="pcOldTotal"></span></p>
                    <p class="font-bold text-gray-900">Tổng sau khi sửa: <span id="pcNewTotal" class="text-blue-700"></span></p>
                </div>
            </div>
            <p class="text-xs text-gray-500">Chiết khấu từng dòng tự tính lại theo giá list và giá mua. Giá list phải bằng hoặc cao hơn giá mua, không có giá list thì để 0. Số lượng, trạng thái, serial và ngày PO không đổi. Thay đổi được ghi vào nhật ký hoạt động.</p>
        </div>

        <div class="px-5 py-4 border-t flex justify-end gap-2">
            <button type="button" onclick="togglePriceCorrection(false)" class="px-4 py-2 text-sm font-semibold text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50">Đóng</button>
            <button type="submit" class="px-4 py-2 text-sm font-bold text-white bg-blue-600 rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Lưu giá</button>
        </div>
    </form>
</div>
@include('purchase-orders.partials.money-input')
<script>
    function togglePriceCorrection(open) {
        document.getElementById('price-correction-modal').classList.toggle('hidden', !open);
    }

    (function () {
        const form = document.getElementById('price-correction-form');
        const select = document.getElementById('priceCurrencySelect');
        const original = @json($isForeign ? 'USD' : 'VND');
        const foreign = { code: @json($pcForeignCode), symbol: @json($pcForeignSymbol) };
        const rate = @json((float) $pcRate);
        const discount = @json((float) $purchaseOrder->discount_percent);
        const inputs = [...form.querySelectorAll('.item-list-price, .item-price, [name=shipping_cost], [name=other_cost]')];
        const initial = new Map(inputs.map(el => [el, el.value]));
        const edited = new Set();
        const num = (v) => parseFloat(v) || 0;
        const label = (c) => c === 'VND' ? 'VNĐ' : foreign.code;
        const money = (v, c) => c === 'VND'
            ? Math.round(v).toLocaleString('en-US') + 'đ'
            : foreign.symbol + v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        // Kèm số quy đổi để thấy ngay nếu chọn nhầm loại tiền
        const both = (v, c) => foreign.code !== 'USD' ? money(v, c)
            : `${money(v, c)} (≈ ${c === 'VND' ? money(v / rate, 'USD') : money(v * rate, 'VND')})`;

        function total() {
            let sum = 0;
            form.querySelectorAll('.pc-row').forEach(row => {
                const line = Math.round(num(row.dataset.qty) * num(row.querySelector('.item-price').value) * 100) / 100;
                row.querySelector('.pc-line-total').textContent = money(line, select.value);
                sum += line;
            });
            return sum * (1 - discount / 100) + num(form.elements.shipping_cost.value) + num(form.elements.other_cost.value);
        }
        // Giá list gõ tay thấp hơn giá mua: báo ngay tại ô và không cho lưu, thay vì tự đổi con số vừa gõ
        function checkLists() {
            form.querySelectorAll('.pc-row').forEach(row => {
                const list = row.querySelector('.item-list-price');
                const bad = edited.has(list) && num(list.value) > 0 && num(list.value) < num(row.querySelector('.item-price').value);
                row.querySelector('.pc-list-error').classList.toggle('hidden', !bad);
                (list.moneyDisplay || list).setCustomValidity(bad ? 'Giá list đang thấp hơn giá mua. Vui lòng sửa lại giá mua hoặc giá list (không có giá list thì để 0).' : '');
            });
        }
        // Giá list cũ chưa sửa tay (thường là giá USD còn sót lại) mà thấp hơn giá mua: nâng bằng giá mua
        function raiseOldLists() {
            form.querySelectorAll('.pc-row').forEach(row => {
                const list = row.querySelector('.item-list-price'), price = row.querySelector('.item-price');
                if (!edited.has(list) && num(list.value) > 0 && num(list.value) < num(price.value)) list.value = price.value;
            });
        }
        const refresh = () => {
            document.getElementById('pcNewTotal').textContent = both(total(), select.value);
            checkLists();
        };

        // Đổi loại tiền / cách xử lý con số cũ: tính lại các ô người dùng chưa sửa tay
        function applyMode() {
            const changed = select.value !== original;
            document.getElementById('pcConvertBox').classList.toggle('hidden', !changed);
            document.getElementById('pcConvertOption').classList.toggle('hidden', foreign.code !== 'USD');
            form.querySelectorAll('.pc-target').forEach(el => el.textContent = label(select.value));
            form.querySelectorAll('.pc-source').forEach(el => el.textContent = label(original));
            const convert = changed && form.elements.pc_mode.value === 'convert';
            inputs.forEach(el => {
                if (edited.has(el)) return;
                const v = num(initial.get(el));
                el.value = !convert ? initial.get(el)
                    : (select.value === 'VND' ? String(Math.round(v * rate)) : String(Number((v / rate).toFixed(2))));
            });
            raiseOldLists();
            refresh();
        }

        form.addEventListener('input', (e) => {
            if (!initial.has(e.target)) return;
            edited.add(e.target);
            refresh();
        });
        form.addEventListener('change', (e) => {
            if (e.target === select || e.target.name === 'pc_mode') return applyMode();
            raiseOldLists();
        });
        document.addEventListener('DOMContentLoaded', () => {
            document.getElementById('pcOldTotal').textContent = both(total(), original);
            applyMode();
        });
    })();
</script>
