{{-- Danh sách quỹ cho cột "Trừ vào quỹ" trong hộp thoại Hoàn thành & Nghiệm thu --}}
<script>
    window.MKT_COMPLETION_FUNDS = @json(\App\Models\MarketingSupplierFund::completionOptions());

    // Gợi ý quỹ cho một dòng nguồn tiền: quỹ đã gắn → quỹ cùng hãng → quỹ trùng tên hãng.
    // Dòng đã nghiệm thu bằng cách mới (fund_selected) thì giữ nguyên lựa chọn cũ, kể cả "không trừ".
    window.mktSuggestFundId = function (src) {
        const funds = window.MKT_COMPLETION_FUNDS || [];
        const has = id => funds.some(f => String(f.id) === String(id));
        if (src.fund_selected) return src.fund_id && has(src.fund_id) ? String(src.fund_id) : '';
        if (src.fund_id && has(src.fund_id)) return String(src.fund_id);

        const type = src.source_type || src.type || 'brand';
        if (type === 'union') {
            const u = funds.find(f => f.fund_type === 'union');
            return u ? String(u.id) : '';
        }
        if (type !== 'brand') return '';

        const brandFunds = funds.filter(f => f.fund_type !== 'union');
        if (src.supplier_id) {
            const f = brandFunds.find(f => String(f.supplier_id) === String(src.supplier_id));
            if (f) return String(f.id);
        }
        const name = String(src.name || '').toLowerCase().trim();
        if (!name) return '';
        const f = brandFunds.find(f => f.owner && (name.includes(f.owner) || f.owner.includes(name)));
        return f ? String(f.id) : '';
    };

    window.mktPrepareCompletionSources = function (sources) {
        (sources || []).forEach(s => { s.fund_id = window.mktSuggestFundId(s); });
        return sources;
    };
</script>
