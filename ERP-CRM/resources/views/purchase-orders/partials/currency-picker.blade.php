{{--
    Chọn loại tiền của giá nhập (USD / VNĐ) và hiện tỷ giá USD kế toán áp dụng theo ngày tạo PO.
    Tỷ giá do phần mềm tự lấy khi lưu (tuần chưa cấu hình thì lấy tuần liền trước), PO Team không nhập tay.

    $priceCurrency  'USD' | 'VND' đang chọn
    $foreignCurrency Currency ngoại tệ của PO (mặc định USD)
    $baseCurrencyId id tiền VND
    $exchangeRate   tỷ giá hiện tại (để form hiện số quy đổi tham khảo)
    $lockedRate     tỷ giá đã chốt trên PO (form sửa), null với PO mới
    $lockedCurrency loại tiền lúc chốt tỷ giá ('USD' | 'VND'), null với PO mới
    $lockedDate     ngày tạo PO lúc chốt tỷ giá (Y-m-d), null với PO mới
--}}
@php
    $foreignCode = $foreignCurrency?->code ?? 'USD';
    $foreignSymbol = $foreignCode === 'USD' ? '$' : ($foreignCurrency?->symbol ?: $foreignCode);
    $isVndSelected = $priceCurrency === 'VND';
@endphp
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <div>
        <label for="priceCurrencySelect" class="block text-sm font-medium text-gray-700 mb-1">Giá nhập theo <span class="text-red-500">*</span></label>
        <select name="price_currency" id="priceCurrencySelect" class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg">
            <option value="USD" {{ $isVndSelected ? '' : 'selected' }}>{{ $foreignCode }} ({{ $foreignSymbol }}) - mua bằng ngoại tệ</option>
            <option value="VND" {{ $isVndSelected ? 'selected' : '' }}>VNĐ (đ) - mua trong nước</option>
        </select>
        <p class="text-xs text-gray-500 mt-1">Chọn đúng loại tiền của giá nhập để tách tổng mua bằng VNĐ / USD.</p>
    </div>
    <div class="md:col-span-2">
        <label class="block text-sm font-medium text-gray-700 mb-1">Tỷ giá USD áp dụng (theo ngày tạo PO)</label>
        <div id="poUsdRateInfo" class="px-3 py-1.5 text-sm border border-gray-200 rounded-lg bg-gray-50 text-gray-700">Đang lấy tỷ giá...</div>
        <p class="text-xs text-gray-500 mt-1">Tỷ giá do kế toán cấu hình theo tuần / khoảng thời gian; tuần chưa cấu hình thì lấy tỷ giá tuần liền trước. Phần mềm tự chốt khi lưu PO.</p>
    </div>
</div>
<input type="hidden" name="currency_id" id="currencySelect" value="{{ $isVndSelected ? $baseCurrencyId : ($foreignCurrency?->id ?? $baseCurrencyId) }}"
    data-is-base="{{ $isVndSelected ? '1' : '0' }}" data-symbol="{{ $isVndSelected ? 'đ' : $foreignSymbol }}" data-code="{{ $isVndSelected ? 'VND' : $foreignCode }}">
<input type="hidden" name="exchange_rate" id="exchangeRateInput" value="{{ $exchangeRate }}">
<script>
    // Ô tiền tệ là input ẩn (không phải select): trả về chính phần tử để đọc dataset
    function poCurrencyOption() {
        const el = document.getElementById('currencySelect');
        if (!el) return null;
        return el.tagName === 'SELECT' ? el.options[el.selectedIndex] : el;
    }

    document.addEventListener('DOMContentLoaded', function () {
        const select = document.getElementById('priceCurrencySelect');
        const hidden = document.getElementById('currencySelect');
        const rateInput = document.getElementById('exchangeRateInput');
        const info = document.getElementById('poUsdRateInfo');
        const dateInput = document.querySelector('input[name="order_date"]');
        const foreign = { id: @json($foreignCurrency?->id), code: @json($foreignCode), symbol: @json($foreignSymbol) };
        const usdId = @json(\App\Models\PurchaseOrder::usdCurrency()?->id);
        const baseId = @json($baseCurrencyId);
        const lockedRate = @json($lockedRate ? (float) $lockedRate : null);
        const lockedDate = @json($lockedDate);
        const lockedCurrency = @json($lockedCurrency ?? null);
        const defaultRate = @json((float) \App\Models\PurchaseOrder::DEFAULT_USD_RATE);
        // Loại tiền của các con số đang nằm trong ô giá (khác select khi vừa đổi loại tiền mà chưa hỏi quy đổi)
        let amountsIn = select.value;
        const fmtDate = (d) => d ? d.split('-').reverse().join('/') : '';
        const fmtRate = (r) => Number(r).toLocaleString('en-US', { maximumFractionDigits: 2 });

        function applyPriceCurrency() {
            const isVnd = select.value === 'VND';
            hidden.value = isVnd ? baseId : (foreign.id || usdId);
            hidden.dataset.isBase = isVnd ? '1' : '0';
            hidden.dataset.symbol = isVnd ? 'đ' : foreign.symbol;
            hidden.dataset.code = isVnd ? 'VND' : foreign.code;
            document.querySelectorAll('.price-currency-code').forEach(el => el.textContent = hidden.dataset.code);
            if (typeof onCurrencyChange === 'function') onCurrencyChange();
        }

        // Trả về tỷ giá USD sẽ áp dụng cho PO (null nếu không lấy được)
        async function loadRate() {
            const date = dateInput && dateInput.value ? dateInput.value : new Date().toISOString().slice(0, 10);
            // Đổi ngày hoặc đổi loại tiền thì khi lưu phần mềm lấy lại tỷ giá, nên không hiện tỷ giá đã chốt
            if (lockedRate && date === lockedDate && select.value === lockedCurrency) {
                rateInput.value = lockedRate;
                info.textContent = `1 USD = ${fmtRate(lockedRate)}đ (đã chốt theo ngày tạo PO ${fmtDate(lockedDate)})`;
                return lockedRate;
            }
            if (!usdId) { info.textContent = 'Chưa có loại tiền USD trong danh mục tiền tệ.'; return null; }
            try {
                const res = await fetch(`{{ route('api.exchange-rate') }}?config=1&currency_id=${usdId}&date=${date}`);
                const data = await res.json();
                if (!data.rate) {
                    info.textContent = 'Chưa có tỷ giá kế toán, phần mềm dùng tỷ giá mặc định {{ number_format(\App\Models\PurchaseOrder::DEFAULT_USD_RATE) }}đ khi lưu.';
                    return defaultRate;
                }
                const where = data.source === 'period'
                    ? `tỷ giá từ ${fmtDate(data.start_date)} đến ${fmtDate(data.end_date)}`
                    : data.source === 'previous_period'
                        ? `chưa cấu hình cho ngày ${fmtDate(date)}, lấy tỷ giá liền trước (${fmtDate(data.start_date)} - ${fmtDate(data.end_date)})`
                        : `chưa cấu hình tỷ giá kế toán, lấy tỷ giá ngày ${fmtDate(data.start_date)}`;
                info.textContent = `1 USD = ${fmtRate(data.rate)}đ (${where})` + (lockedRate ? ' - sẽ chốt lại khi lưu' : '');
                if (select.value !== 'VND') {
                    rateInput.value = data.rate;
                    if (typeof onCurrencyChange === 'function') onCurrencyChange();
                }
                return Number(data.rate);
            } catch (e) {
                info.textContent = 'Không lấy được tỷ giá, phần mềm vẫn tự lấy khi lưu PO.';
                return null;
            }
        }

        const parseAmount = (v) => parseFloat(String(v).replace(/\s+/g, '').replace(',', '.')) || 0;

        // Quy đổi một ô tiền. Đổi qua rồi đổi lại mà không sửa ô thì trả về đúng số ban đầu
        // (không lệch do làm tròn hay do tỷ giá đã chốt khác tỷ giá hiện tại)
        function convertAmount(el, toVnd, rate) {
            const before = el.value;
            let after;
            if (el.dataset.convertedTo === before) {
                after = el.dataset.convertedFrom;
            } else {
                const amount = parseAmount(before);
                after = toVnd ? String(Math.round(amount * rate)) : String(Number((amount / rate).toFixed(2)));
            }
            el.value = after;
            el.dataset.convertedFrom = before;
            el.dataset.convertedTo = after;
        }

        // Đổi loại tiền khi đã có giá: hỏi có quy đổi các ô tiền theo tỷ giá của PO không
        function askConvert(rate) {
            const target = select.value;
            if (target === amountsIn) return;
            const inputs = [...document.querySelectorAll('.item-list-price, .item-price, input[name="shipping_cost"], input[name="other_cost"]')]
                .filter(el => parseAmount(el.value) > 0);
            const from = amountsIn === 'VND' ? 'VND' : foreign.code;
            const to = target === 'VND' ? 'VND' : foreign.code;
            amountsIn = target;
            if (!inputs.length) return;
            // Tỷ giá ở đây là của USD nên không quy đổi được PO ngoại tệ khác
            if (foreign.code !== 'USD' || !rate) {
                alert(`Đã đổi loại tiền sang ${to} nhưng chưa quy đổi được giá. Vui lòng nhập lại giá và chi phí theo ${to}.`);
                return;
            }
            if (!confirm(`Giá đang nhập theo ${from}. Quy đổi giá và chi phí sang ${to} theo tỷ giá 1 USD = ${fmtRate(rate)}đ?\n\n`
                + `OK: tự quy đổi.\nHủy (Cancel): giữ nguyên con số, chỉ đổi loại tiền sang ${to}.`)) {
                // Con số giữ nguyên nhưng đã mang loại tiền khác: bỏ số ban đầu đã nhớ
                inputs.forEach(el => { delete el.dataset.convertedFrom; delete el.dataset.convertedTo; });
                return;
            }
            inputs.forEach(el => convertAmount(el, target === 'VND', rate));
            if (typeof onCurrencyChange === 'function') onCurrencyChange();
        }

        select.addEventListener('change', async () => {
            applyPriceCurrency();
            const chosen = select.value;
            const rate = await loadRate();
            // Người dùng đã đổi tiếp trong lúc chờ tỷ giá: để lần đổi sau hỏi
            if (select.value === chosen) askConvert(rate);
        });
        if (dateInput) dateInput.addEventListener('change', loadRate);
        applyPriceCurrency();
        loadRate();
    });
</script>
