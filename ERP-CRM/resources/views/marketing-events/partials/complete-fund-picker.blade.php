{{-- Danh sách quỹ cho cột "Trừ vào quỹ" trong hộp thoại Hoàn thành & Nghiệm thu --}}
<script>
    window.MKT_COMPLETION_FUNDS = @json(\App\Models\MarketingSupplierFund::completionOptions());
    window.MKT_CLAIM_STATUSES = @json(\App\Models\MarketingEvent::CLAIM_STATUSES);

    // Ngân sách công ty không theo dõi Claim
    window.mktSourceHasClaim = function (src) {
        return (src.source_type || src.type || 'brand') !== 'company';
    };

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
        // Dòng nhập tay theo tên: so khớp với "Tên hãng - Tên quỹ" (đúng dạng form tạo sự kiện ghi ra),
        // rồi tên quỹ ("quỹ hãng fortinet"), cuối cùng là tên hãng ("fortinet")
        const norm = v => String(v || '').normalize('NFC').toLowerCase().replace(/\s+/g, ' ').trim();
        const name = norm(src.name);
        if (!name) return '';
        const byLabel = brandFunds.find(f => name === norm(f.owner + ' - ' + f.fund_name));
        if (byLabel) return String(byLabel.id);
        const byFundName = brandFunds.find(f => f.fund_name && name.includes(norm(f.fund_name)));
        if (byFundName) return String(byFundName.id);
        const byOwner = brandFunds.find(f => f.owner && (name.includes(norm(f.owner)) || norm(f.owner).includes(name)));
        return byOwner ? String(byOwner.id) : '';
    };

    window.mktPrepareCompletionSources = function (sources) {
        (sources || []).forEach(s => {
            s.fund_id = window.mktSuggestFundId(s);
            if (!s.claim_status || !(s.claim_status in (window.MKT_CLAIM_STATUSES || {}))) s.claim_status = 'not_submitted';
        });
        return sources;
    };
</script>
