{{--
    Gửi các form duyệt / cập nhật trạng thái Marketing bằng AJAX (không tải lại trang, không bị cuộn lên đầu).
    - Form cần có thuộc tính data-ajax-swap.
    - Server giữ nguyên cách trả về (redirect back + flash). JS lấy trang kết quả, thay phần #mkt-page-root
      và hiện thông báo flash; giữ nguyên vị trí cuộn và tab đang mở.
    - Lỗi mạng / phản hồi lạ: tự gửi lại form theo cách thường.
--}}
<script>
(function () {
    if (window.__mktAjaxSwapReady) return;
    window.__mktAjaxSwapReady = true;

    const ROOT_ID = 'mkt-page-root';
    // Các biến trạng thái giao diện (Alpine) cần giữ lại sau khi thay nội dung
    const KEEP_KEYS = ['activeTab'];

    function collectAlpineState(root) {
        const state = [];
        if (!window.Alpine) return state;
        root.querySelectorAll('[x-data]').forEach((el, idx) => {
            try {
                const data = window.Alpine.$data(el);
                const kept = {};
                KEEP_KEYS.forEach(k => { if (data && k in data) kept[k] = data[k]; });
                if (Object.keys(kept).length) state.push({ idx, kept });
            } catch (e) { /* bỏ qua */ }
        });
        return state;
    }

    function restoreAlpineState(root, state) {
        if (!window.Alpine || !state.length) return;
        const els = root.querySelectorAll('[x-data]');
        state.forEach(({ idx, kept }) => {
            const el = els[idx];
            if (!el) return;
            try {
                const data = window.Alpine.$data(el);
                Object.assign(data, kept);
            } catch (e) { /* bỏ qua */ }
        });
    }

    function showFlash(doc, root) {
        // Xoá flash cũ rồi chèn flash mới (thành công / lỗi / lỗi validate) phía trên nội dung
        document.querySelectorAll('[data-mkt-ajax-flash]').forEach(el => el.remove());
        const flashes = doc.querySelectorAll('main > [role="alert"]');
        flashes.forEach(f => {
            const clone = document.importNode(f, true);
            clone.setAttribute('data-mkt-ajax-flash', '1');
            root.parentNode.insertBefore(clone, root);
            if (clone.dataset.autohide) {
                setTimeout(() => clone.remove(), parseInt(clone.dataset.autohide, 10) || 10000);
            }
        });
    }

    document.addEventListener('submit', async function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-ajax-swap')) return;
        const root = document.getElementById(ROOT_ID);
        if (!root || !window.fetch || !window.DOMParser) return; // để form gửi bình thường

        e.preventDefault();
        if (form.dataset.submitting === '1') return;
        form.dataset.submitting = '1';

        const formData = new FormData(form);
        // Giữ name/value của nút được bấm (VD: status=pending_payment)
        if (e.submitter && e.submitter.name) {
            formData.append(e.submitter.name, e.submitter.value);
        }
        const buttons = form.querySelectorAll('button, input[type=submit]');
        buttons.forEach(b => b.disabled = true);

        let res;
        try {
            res = await fetch(form.action, {
                method: (form.getAttribute('method') || 'POST').toUpperCase(),
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest-Swap', 'Accept': 'text/html' },
                credentials: 'same-origin',
                redirect: 'follow',
            });
        } catch (networkErr) {
            // Yêu cầu chưa tới server: gửi lại theo cách thường
            form.dataset.submitting = '';
            buttons.forEach(b => b.disabled = false);
            form.removeAttribute('data-ajax-swap');
            if (e.submitter && e.submitter.name) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = e.submitter.name;
                hidden.value = e.submitter.value;
                form.appendChild(hidden);
            }
            form.submit();
            return;
        }

        // Từ đây server ĐÃ xử lý: tuyệt đối không gửi lại form (tránh duyệt 2 lần)
        try {
            if (!res.ok) {
                alert('Có lỗi xảy ra (mã ' + res.status + '). Vui lòng tải lại trang và thử lại.');
                buttons.forEach(b => b.disabled = false);
                return;
            }
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const newRoot = doc.getElementById(ROOT_ID);
            if (!newRoot) {
                // Server chuyển sang trang khác: mở trang đó
                window.location.href = res.url;
                return;
            }

            const state = collectAlpineState(root);
            root.replaceWith(newRoot);
            const mounted = document.getElementById(ROOT_ID);
            showFlash(doc, mounted);

            // Alpine tự khởi tạo phần tử mới; chờ 1 nhịp rồi khôi phục tab đang mở
            setTimeout(() => {
                restoreAlpineState(mounted, state);
                document.dispatchEvent(new CustomEvent('mkt:content-swapped'));
            }, 0);
        } catch (renderErr) {
            // Đã xử lý trên server nhưng không hiển thị được: tải lại trang hiện tại (GET)
            window.location.reload();
        } finally {
            form.dataset.submitting = '';
        }
    });
})();
</script>
