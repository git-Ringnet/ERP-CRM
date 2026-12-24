{{--
    Kiểm tra form PO trước khi gửi (trang tạo / cập nhật PO): báo lỗi ngay trên trang, không tải lại trang
    nên không mất dữ liệu đã nhập. Server vẫn kiểm tra lại khi lưu.
--}}
<script>
(function () {
    const form = document.getElementById('orderForm');
    if (!form) return;

    const box = document.createElement('div');
    box.id = 'poFormErrors';
    box.className = 'hidden mb-4 p-3 rounded-lg border border-red-300 bg-red-50 text-sm text-red-700';
    form.prepend(box);

    const toNumber = (value) => {
        const str = String(value ?? '').replace(/\s+/g, '').replace(',', '.');
        return str === '' ? null : Number(str);
    };

    function markError(el, hasError) {
        if (!el) return;
        el = el.moneyDisplay || el; // ô giá: báo lỗi ở ô hiển thị (partials/money-input)
        el.classList.toggle('border-red-500', hasError);
        el.classList.toggle('ring-1', hasError);
        el.classList.toggle('ring-red-400', hasError);
    }

    function validate() {
        const errors = [];
        let firstInvalid = null;
        const fail = (el, message) => {
            errors.push(message);
            markError(el, true);
            if (!firstInvalid && el) firstInvalid = el.moneyDisplay || el;
        };

        const supplier = document.getElementById('supplierSelect');
        if (supplier && !supplier.disabled) {
            const wrapper = supplier.tomselect ? supplier.tomselect.wrapper : supplier;
            markError(wrapper, false);
            if (!supplier.value) fail(wrapper, 'Chưa chọn Nhà cung cấp.');
        }

        const rows = form.querySelectorAll('#itemsContainer .item-row');
        if (rows.length === 0) errors.push('PO cần ít nhất 1 dòng sản phẩm.');

        rows.forEach((row, i) => {
            const line = `Dòng ${i + 1}`;
            const name = row.querySelector('.product-name-input');
            const qty = row.querySelector('.item-qty');
            const listPrice = row.querySelector('.item-list-price');
            const discount = row.querySelector('.item-discount');
            const price = row.querySelector('.item-price');
            [name, qty, listPrice, discount, price].forEach(el => markError(el, false));

            if (name && name.value.trim() === '') fail(name, `${line}: chưa nhập Sản phẩm.`);

            const q = toNumber(qty?.value);
            if (qty && (q === null || !Number.isInteger(q) || q < 1)) fail(qty, `${line}: Số lượng phải là số nguyên từ 1 trở lên.`);

            const lp = toNumber(listPrice?.value);
            if (listPrice && lp !== null && (Number.isNaN(lp) || lp < 0)) fail(listPrice, `${line}: Giá list phải là số không âm.`);

            const d = toNumber(discount?.value);
            if (discount && d !== null && (Number.isNaN(d) || d < 0 || d > 100)) fail(discount, `${line}: Discount phải từ 0 đến 100%.`);

            const p = toNumber(price?.value);
            if (price && (p === null || Number.isNaN(p) || p < 0)) fail(price, `${line}: Giá mua phải là số không âm.`);
        });

        if (errors.length) {
            box.innerHTML = '<div class="font-semibold mb-1"><i class="fas fa-exclamation-circle mr-1"></i>Vui lòng kiểm tra lại trước khi lưu:</div>'
                + '<ul class="list-disc ml-5 space-y-0.5">' + errors.map(e => `<li>${e.replace(/</g, '&lt;')}</li>`).join('') + '</ul>';
            box.classList.remove('hidden');
            (firstInvalid || box).scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (firstInvalid && firstInvalid.focus) firstInvalid.focus({ preventScroll: true });
            return false;
        }

        box.classList.add('hidden');
        return true;
    }

    // Đánh số lại tên ô theo thứ tự hiển thị (items[0], items[1]...) để lỗi phía server cũng báo đúng số dòng
    function renumberRows() {
        form.querySelectorAll('#itemsContainer .item-row').forEach((row, i) => {
            row.querySelectorAll('[name^="items["]').forEach(el => {
                el.name = el.name.replace(/^items\[[^\]]*\]/, `items[${i}]`);
            });
        });
    }

    form.addEventListener('submit', function (e) {
        if (!validate()) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return;
        }
        renumberRows();
    }, true);

    // Sửa xong ô đang báo lỗi thì bỏ viền đỏ
    form.addEventListener('input', (e) => markError(e.target, false));
})();
</script>
