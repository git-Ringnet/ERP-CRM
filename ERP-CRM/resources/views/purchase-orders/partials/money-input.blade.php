{{--
    Dấu phân cách hàng nghìn cho ô giá list, giá mua, phí vận chuyển, chi phí khác trên form tạo / sửa PO.
    Ô gốc được ẩn và vẫn giữ số thuần (5000000) để tính tổng, quy đổi và gửi lên server như cũ;
    người dùng nhập ở ô hiển thị đặt ngay sau nó (5,000,000). Dấu chấm là phần lẻ, giống các ô tổng trên form.
--}}
<script>
(function () {
    const SELECTOR = '.item-list-price, .item-price, input[name="shipping_cost"], input[name="other_cost"]';
    const native = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
    const isVnd = () => document.getElementById('priceCurrencySelect')?.value === 'VND';

    // Chỉ giữ chữ số và một dấu chấm lẻ, bỏ số 0 thừa ở đầu
    function clean(text) {
        const [whole, ...rest] = String(text).replace(/[^\d.]/g, '').split('.');
        const int = whole.replace(/^0+(?=\d)/, '');
        return rest.length ? `${int || '0'}.${rest.join('')}` : int;
    }

    function format(raw) {
        const [int, dec] = clean(raw).split('.');
        return int.replace(/\B(?=(\d{3})+$)/g, ',') + (dec === undefined ? '' : `.${dec}`);
    }

    // Số dán từ Excel / báo giá: 5.000.000 | 5,000,000 | 1.234,56 | 1,234.56 | 512,3
    function parsePasted(text) {
        const s = String(text).replace(/[^\d.,]/g, '');
        const last = Math.max(s.lastIndexOf('.'), s.lastIndexOf(','));
        if (last < 0) return s;
        const sep = s[last];
        const both = s.includes('.') && s.includes(',');
        const repeated = s.split(sep).length > 2;
        const threeDigits = s.length - last - 1 === 3;
        const isThousands = repeated || (!both && threeDigits && (sep === ',' || isVnd()));
        if (isThousands) return s.replace(/[.,]/g, '');
        return `${s.slice(0, last).replace(/[.,]/g, '')}.${s.slice(last + 1)}`;
    }

    function enhance(el) {
        if (el.moneyDisplay) return;
        const show = document.createElement('input');
        show.type = 'text';
        show.inputMode = 'decimal';
        show.autocomplete = 'off';
        show.className = el.className.replace(/\bitem-(list-)?price\b/g, '') + ' money-display';
        show.placeholder = el.placeholder;
        show.required = el.required;
        show.readOnly = el.readOnly;
        show.disabled = el.disabled;
        el.required = false;
        el.type = 'hidden';
        el.moneyDisplay = show;
        el.after(show);

        // Code khác gán giá trị cho ô gốc (tính từ discount, quy đổi tiền...) thì ô hiển thị đổi theo
        Object.defineProperty(el, 'value', {
            configurable: true,
            get() { return native.get.call(this); },
            set(v) { native.set.call(this, v); show.value = format(this.value); },
        });
        show.value = format(el.value);

        const commit = () => {
            const left = clean(show.value.slice(0, show.selectionStart)).length;
            const digitsLeft = show.value.slice(0, show.selectionStart).replace(/[^\d.]/g, '').length;
            const raw = clean(show.value);
            native.set.call(el, raw.replace(/\.$/, ''));
            show.value = format(raw);
            // Giữ con trỏ sau đúng chữ số vừa gõ
            let pos = 0;
            for (let seen = 0; pos < show.value.length && seen < Math.min(left, digitsLeft); pos++) {
                if (show.value[pos] !== ',') seen++;
            }
            show.setSelectionRange(pos, pos);
            el.dispatchEvent(new Event('input', { bubbles: true }));
        };

        show.addEventListener('beforeinput', (e) => {
            if (e.inputType !== 'insertText' || (e.data !== ',' && e.data !== '.')) return;
            // VNĐ không có phần lẻ: gõ . hay , đều là dấu phân cách. USD: cả hai đều là dấu lẻ (như trước)
            e.preventDefault();
            const others = show.value.slice(0, show.selectionStart) + show.value.slice(show.selectionEnd);
            if (isVnd() || others.includes('.')) return;
            show.setRangeText('.', show.selectionStart, show.selectionEnd, 'end');
            commit();
        });
        show.addEventListener('paste', (e) => {
            e.preventDefault();
            show.setRangeText(parsePasted(e.clipboardData.getData('text')), show.selectionStart, show.selectionEnd, 'end');
            commit();
        });
        show.addEventListener('input', (e) => { e.stopPropagation(); commit(); });
        show.addEventListener('change', (e) => {
            e.stopPropagation();
            el.dispatchEvent(new Event('change', { bubbles: true }));
        });
        // Ô đang là 0: bôi đen để gõ đè, tránh gõ trước số 0 làm giá gấp 10 lần
        const selectZero = () => { if (Number(el.value) === 0) show.select(); };
        show.addEventListener('focus', selectZero);
        show.addEventListener('click', selectZero);
    }

    document.addEventListener('DOMContentLoaded', () => {
        const enhanceAll = () => document.querySelectorAll(SELECTOR).forEach(enhance);
        enhanceAll();
        const container = document.getElementById('itemsContainer');
        if (container) new MutationObserver(enhanceAll).observe(container, { childList: true });
        // Trình duyệt khôi phục form khi bấm Back: hiển thị lại theo ô gốc
        window.addEventListener('pageshow', () => document.querySelectorAll(SELECTOR).forEach(el => {
            if (el.moneyDisplay) el.moneyDisplay.value = format(el.value);
        }));
    });
})();
</script>
