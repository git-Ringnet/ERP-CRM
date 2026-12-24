{{--
    Tổng cộng trên form PO: chưa VAT (số dùng ở danh sách, báo cáo), thuế VAT, gồm VAT.
    VAT từng dòng tính sau chiết khấu PO, không tính trên phí vận chuyển / chi phí khác (cùng cách với PurchaseOrder::calculateVat).
--}}
<div class="flex justify-between items-start pt-3 border-t">
    <span class="text-base font-semibold mt-1">Tổng cộng (chưa VAT):</span>
    <div id="total" class="text-lg font-bold text-blue-600 text-right">0</div>
</div>
<div class="flex justify-between items-center">
    <span class="text-gray-600 text-sm">Thuế VAT:</span>
    <span id="vatAmountDisplay" class="font-medium">0</span>
</div>
<div class="flex justify-between items-center">
    <span class="text-base font-semibold">Tổng cộng (gồm VAT):</span>
    <span id="totalWithVat" class="text-lg font-bold text-gray-900">0</span>
</div>
<script>
    function renderPoVat(totalBeforeVat, discountPercent, symbol) {
        const num = (el) => parseFloat(String(el ? el.value : '').replace(/\s+/g, '').replace(',', '.')) || 0;
        let vat = 0;
        document.querySelectorAll('.item-row').forEach(row => {
            const rate = Math.max(0, num(row.querySelector('.item-vat')));
            const line = roundMoney(num(row.querySelector('.item-qty')) * num(row.querySelector('.item-price')));
            vat += roundMoney(line * (1 - discountPercent / 100) * rate / 100);
        });
        vat = roundMoney(vat);
        const fmt = (n) => n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: n % 1 === 0 ? 0 : 2 }) + ' ' + symbol;
        document.getElementById('vatAmountDisplay').textContent = fmt(vat);
        document.getElementById('totalWithVat').textContent = fmt(roundMoney(totalBeforeVat + vat));
    }
</script>
