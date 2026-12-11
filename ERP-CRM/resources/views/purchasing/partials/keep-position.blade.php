{{--
    Giữ vị trí trang sau khi thao tác (duyệt, trả về, hủy / khôi phục sản phẩm, sửa EU, ghi chú...):
    trang tải lại thì quay về đúng chỗ đang xem, mở lại dòng đang mở, giữ ô tìm kiếm,
    và hiện thông báo kết quả ở góc trên bên phải để không phải cuộn lên đầu trang.
    Chỉ khôi phục khi trang có thông báo kết quả (vừa thao tác xong), mở trang bình thường thì không.
--}}
@php
    $keepPosMessage = session('success') ?: (session('error') ?: ($errors->any() ? $errors->first() : null));
    $keepPosIsError = !session('success') && $keepPosMessage;
    $keepPosRestore = $keepPosMessage || session('warning') || session('info');
@endphp
<script>
(function () {
    const KEY = 'keep-position:' + location.pathname;
    const SEARCH_IDS = ['needsOrderingSearchInput', 'needsOrderingVendorFilter'];
    const currentTab = () => new URLSearchParams(location.search).get('tab') || 'needs-ordering';
    const alpineData = el => { try { return window.Alpine ? window.Alpine.$data(el) : null; } catch (e) { return null; } };

    function save() {
        const state = { time: Date.now(), y: window.scrollY, tab: currentTab(), so: [], drafts: [], details: [], search: {} };
        document.querySelectorAll('[x-data*="expandedSo"]').forEach((el, i) => {
            const d = alpineData(el);
            if (d && d.expandedSo) state.so.push([i, d.expandedSo]);
        });
        document.querySelectorAll('.draft-po-card[data-draft-id]').forEach(el => {
            if (alpineData(el)?.expanded) state.drafts.push(el.dataset.draftId);
        });
        document.querySelectorAll('tr[id^="details-"]:not(.hidden)').forEach(el => state.details.push(el.id));
        SEARCH_IDS.forEach(id => {
            const el = document.getElementById(id);
            if (el && el.value) state.search[id] = el.value;
        });
        try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch (e) { /* bỏ qua */ }
    }
    window.addEventListener('pagehide', save);

    if (!@json((bool) $keepPosRestore)) return;

    let state = null;
    try { state = JSON.parse(sessionStorage.getItem(KEY)); } catch (e) { /* bỏ qua */ }

    const message = @json($keepPosMessage);
    let restored = false;

    function restore() {
        if (restored) return;
        restored = true;

        // Quá 2 phút, hoặc thao tác chủ động chuyển sang tab khác (VD: tạo đơn nháp) → không kéo về chỗ cũ
        if (!state || Date.now() - state.time > 120000 || state.tab !== currentTab()) return;

        let refilter = false;
        SEARCH_IDS.forEach(id => {
            const el = document.getElementById(id);
            if (el && !el.value && state.search[id]) { el.value = state.search[id]; refilter = true; }
        });
        if (refilter && typeof filterNeedsOrdering === 'function') filterNeedsOrdering();

        const soBlocks = document.querySelectorAll('[x-data*="expandedSo"]');
        state.so.forEach(([i, so]) => {
            const d = soBlocks[i] ? alpineData(soBlocks[i]) : null;
            if (d) d.expandedSo = so;
        });
        state.drafts.forEach(id => {
            const el = document.querySelector('.draft-po-card[data-draft-id="' + id + '"]');
            const d = el ? alpineData(el) : null;
            if (d) d.expanded = true;
        });
        state.details.forEach(id => document.getElementById(id)?.classList.remove('hidden'));

        // Chờ các dòng vừa mở hiện ra rồi mới cuộn
        requestAnimationFrame(() => requestAnimationFrame(() => {
            window.scrollTo({ top: state.y, behavior: 'instant' });
            if (state.y > 150 && message) showToast();
        }));
    }

    function showToast() {
        const toast = document.createElement('div');
        toast.className = 'fixed top-20 right-6 z-50 max-w-md px-4 py-3 rounded-lg shadow-lg text-sm font-medium text-white cursor-pointer '
            + (@json((bool) $keepPosIsError) ? 'bg-red-600' : 'bg-green-600');
        toast.textContent = message;
        toast.addEventListener('click', () => toast.remove());
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), @json((bool) $keepPosIsError) ? 10000 : 5000);
    }

    document.addEventListener('alpine:initialized', restore);
    window.addEventListener('load', restore);
})();
</script>
