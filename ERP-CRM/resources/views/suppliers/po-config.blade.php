@extends('layouts.app')

@section('title', 'Chỉnh mẫu PO - ' . $supplier->name)
@section('page-title', 'Chỉnh mẫu PO - ' . $supplier->name)

@section('content')
<div class="space-y-4">
    <form id="po-template-form" action="{{ route('suppliers.po-config.update', $supplier->id) }}" method="POST"
          class="bg-white rounded-lg shadow-sm border border-gray-200 p-4 space-y-3">
        @csrf
        @method('PUT')
        <input type="hidden" name="payload" id="po-payload">

        <div class="flex flex-wrap items-center gap-4">
            <a href="{{ route('suppliers.show', $supplier->id) }}" class="text-sm font-medium text-gray-500 hover:text-gray-700">
                <i class="fas fa-arrow-left mr-1"></i> Chi tiết NCC
            </a>

            <div class="flex flex-wrap items-center gap-3 text-sm text-gray-700">
                <span class="font-semibold">Loại mẫu:</span>
                @if(\App\Services\PoTemplate::isFortinet($supplier))
                    <input type="hidden" name="template_type" value="fortinet">
                    <span>{{ \App\Services\PoTemplate::TYPES['fortinet'] }} - form riêng của hãng</span>
                @else
                @foreach(\App\Services\PoTemplate::TYPES as $value => $label)
                    <label class="inline-flex items-center gap-1 cursor-pointer">
                        <input type="radio" name="template_type" value="{{ $value }}" @checked($type === $value)>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
                @endif
            </div>

            <label class="flex items-center gap-2 text-sm text-gray-700">
                <span class="font-semibold">Xem bằng PO:</span>
                <select name="po_id" id="po-sample" class="border border-gray-300 rounded-lg px-3 py-2 text-sm" style="padding-right: 2.25rem;">
                    @forelse($orders as $order)
                        <option value="{{ $order->id }}" @selected($order->id === $currentOrderId)>{{ $order->code }}</option>
                    @empty
                        <option value="">Đơn mẫu (chưa có PO)</option>
                    @endforelse
                </select>
            </label>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <p id="po-status" class="text-sm text-gray-600">Đang tải mẫu...</p>
            <div class="flex flex-wrap items-center gap-2">
                <label class="inline-flex items-center gap-1 text-sm text-gray-700 cursor-pointer mr-2">
                    <input type="checkbox" id="po-clean"> Xem như bản in
                </label>
                <button type="button" id="po-reset" class="px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-700 bg-white hover:bg-gray-50">
                    <i class="fas fa-undo mr-1"></i> Về mẫu gốc
                </button>
                <button type="button" id="po-excel" class="px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-700 bg-white hover:bg-gray-50">
                    <i class="fas fa-file-excel mr-1 text-green-600"></i> Tải thử Excel
                </button>
                <button type="submit" id="po-save" class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg text-sm font-semibold">
                    <i class="fas fa-save mr-1"></i> Lưu mẫu
                </button>
            </div>
        </div>
    </form>

    <div class="bg-blue-50 border border-blue-200 rounded-lg px-4 py-3 text-sm text-blue-800">
        <b>Bấm vào chữ có viền xanh để sửa ngay trên mẫu.</b>
        Ở phần ghi chú / điều khoản, bấm vào một dòng sẽ hiện thanh công cụ để thêm, xóa, đổi thứ tự dòng hoặc chèn dữ liệu của đơn.
        Phần không có viền và chữ nền xám được lấy tự động từ từng PO.
        <br>Thay đổi ở đây chỉ áp dụng cho <b>{{ $supplier->name }}</b>.
        @can('update', \App\Models\Setting::class)
            @unless(\App\Services\PoTemplate::isFortinet($supplier))
                Riêng ảnh đầu trang (mẫu SALE CONTRACT) dùng chung cho mọi NCC, bấm vào ảnh để thay.
            @endunless
            Muốn đổi địa chỉ, tài khoản công ty mình cho mọi NCC thì vào
            <a href="{{ route('settings.po-company') }}" class="underline font-semibold">Cấu hình PO công ty</a>.
        @endcan
    </div>

    @can('update', \App\Models\Setting::class)
        <input type="file" id="po-banner-file" accept="image/png,image/jpeg,image/gif" class="hidden">
    @endcan
    <iframe id="po-frame" title="Mẫu PO" class="w-full bg-white rounded-lg border border-gray-200" style="height: 78vh;"></iframe>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const NOTE_TYPES = @json(\App\Services\PoTemplate::NOTE_TYPES);
    const TOKENS = @json(\App\Services\PoTemplate::TOKENS);
    const PREVIEW_URL = @json(route('suppliers.po-config.preview', $supplier->id));
    const EXPORT_URL = @json(route('suppliers.po-config.export', $supplier->id));
    const CSRF = @json(csrf_token());

    const form = document.getElementById('po-template-form');
    const frame = document.getElementById('po-frame');
    const status = document.getElementById('po-status');
    const clean = document.getElementById('po-clean');
    const saveButton = document.getElementById('po-save');
    const excelButton = document.getElementById('po-excel');

    const bannerFile = document.getElementById('po-banner-file');

    let notes = [];
    let loaded = false;     // mẫu đã hiện xong, được phép lấy nội dung
    let dirty = false;
    let request = 0;
    let activeNote = null;
    let savedType = @json($type);

    const doc = () => frame.contentDocument;
    const type = () => form.elements.template_type.value;
    const setStatus = (text, color) => { status.textContent = text; status.style.color = color || ''; };

    function markDirty() {
        dirty = true;
        setStatus('Có thay đổi chưa lưu.', '#b45309');
    }

    function errorText(response, json) {
        if (json.errors) return Object.values(json.errors)[0][0];
        if (response.status === 419) return 'Phiên đăng nhập đã hết hạn. Mở tab khác đăng nhập lại rồi tải lại trang này.';
        return json.message || 'Máy chủ báo lỗi ' + response.status;
    }

    // Đọc chữ trong ô, giữ xuống dòng và đổi dữ liệu tự động về dạng {ten_du_lieu}
    function readText(el) {
        let out = '';
        (function walk(node) {
            node.childNodes.forEach(child => {
                if (child.nodeType === 3) out += child.data;
                else if (child.nodeName === 'BR') out += '\n';
                else if (child.dataset && child.dataset.token) out += '{' + child.dataset.token + '}';
                else {
                    if (/^(DIV|P)$/.test(child.nodeName) && out && !out.endsWith('\n')) out += '\n';
                    walk(child);
                }
            });
        })(el);
        return out.replace(/\u00a0/g, ' ').replace(/\r/g, '').trim();
    }

    function collect() {
        const data = { seller: {}, texts: {}, notes: notes };
        doc().querySelectorAll('.po-edit[data-key]').forEach(el => {
            const value = readText(el);
            if (el.dataset.kind === 'seller') data.seller[el.dataset.key] = value;
            else if (value !== el.dataset.default.trim()) data.texts[el.dataset.key] = value;
        });
        return JSON.stringify(data);
    }

    // payload = null: lấy mẫu đang lưu
    async function render(payload, focus) {
        const id = ++request;
        const scroll = frame.contentWindow ? frame.contentWindow.scrollY : 0;
        loaded = false;
        saveButton.disabled = excelButton.disabled = true;
        if (doc().body) doc().body.inert = true;

        const body = new FormData();
        body.append('_token', CSRF);
        body.append('template_type', type());
        body.append('po_id', form.elements.po_id.value);
        if (payload) body.append('payload', payload);

        try {
            const response = await fetch(PREVIEW_URL, { method: 'POST', body: body, headers: { 'Accept': 'application/json' } });
            const json = await response.json().catch(() => ({}));
            if (id !== request) return;
            if (!response.ok) throw new Error(errorText(response, json));
            notes = json.notes;
            doc().open();
            doc().write(json.html);
            doc().close();
            setup();
            loaded = true;
            frame.contentWindow.scrollTo(0, scroll);
            if (focus !== undefined) focusNote(focus);
            if (dirty) markDirty(); else setStatus('Bấm vào chữ có viền xanh để sửa.');
            return true;
        } catch (e) {
            if (id !== request) return;
            doc().body.inert = false;
            loaded = doc().querySelector('.po-edit') !== null;
            setStatus('Không cập nhật được mẫu: ' + e.message, '#b91c1c');
            return false;
        } finally {
            if (id === request) saveButton.disabled = excelButton.disabled = !loaded;
        }
    }

    function setup() {
        const d = doc();
        activeNote = null;
        d.body.classList.toggle('po-clean', clean.checked);
        d.querySelectorAll('.po-edit').forEach(el => {
            try { el.contentEditable = 'plaintext-only'; } catch (e) { el.contentEditable = 'true'; }
            if (el.dataset.default !== undefined) el.classList.toggle('po-changed', readText(el) !== el.dataset.default.trim());
        });

        const tools = d.createElement('div');
        tools.id = 'po-tools';
        d.body.appendChild(tools);
        tools.addEventListener('mousedown', e => { if (e.target.tagName === 'BUTTON') e.preventDefault(); });
        tools.addEventListener('click', e => { if (e.target.dataset.act) noteAction(e.target.dataset.act); });
        tools.addEventListener('change', e => {
            if (e.target.dataset.act === 'type') noteAction('type', e.target.value);
            if (e.target.dataset.act === 'half') noteAction('half', e.target.checked);
            if (e.target.dataset.act === 'token' && e.target.value) noteAction('token', e.target.value);
        });

        d.addEventListener('input', e => {
            const el = e.target.closest('.po-edit');
            if (!el) return;
            const value = readText(el);
            if (value === '') el.replaceChildren();   // để hiện chữ gợi ý "(để trống)"
            if (el.dataset.note !== undefined) {
                notes[el.dataset.note][el.dataset.part] = value;
            } else {
                if (el.dataset.default !== undefined) el.classList.toggle('po-changed', value !== el.dataset.default.trim());
            }
            markDirty();
        });
        d.addEventListener('focusin', e => {
            const el = e.target.closest('.po-edit');
            if (el) showTools(el);
        });
        d.addEventListener('paste', e => {
            const el = e.target.closest && e.target.closest('.po-edit');
            if (!el) return;
            e.preventDefault();
            d.execCommand('insertText', false, e.clipboardData.getData('text/plain'));
        });
        d.addEventListener('click', e => {
            if (e.target.closest('.po-edit, #po-tools')) return;
            showTools(null);
            if (e.target.closest('.po-banner')) {
                if (bannerFile) bannerFile.click();
                else setStatus('Bạn cần quyền sửa Cài đặt để thay ảnh đầu trang.', '#b45309');
                return;
            }
            const cell = e.target.closest('td, th');
            if (!cell) return;
            const inside = cell.querySelector('.po-edit');
            if (inside) inside.focus();
            else if (cell.textContent.trim()) setStatus('Phần này lấy tự động từ PO, muốn đổi thì sửa trong PO.', '#1d4ed8');
        });
    }

    function showTools(el) {
        const d = doc();
        const tools = d.getElementById('po-tools');
        d.querySelectorAll('tr.po-active').forEach(row => row.classList.remove('po-active'));
        if (!el || el.dataset.note === undefined) {
            tools.style.display = 'none';
            activeNote = null;
            return;
        }

        const index = Number(el.dataset.note);
        activeNote = { index: index, el: el };
        const note = notes[index];
        const row = el.closest('tr');
        row.classList.add('po-active');

        const options = (list, selected) => Object.entries(list)
            .map(([key, label]) => `<option value="${key}"${key === selected ? ' selected' : ''}>${label}</option>`).join('');
        tools.innerHTML = `
            <button type="button" data-act="up" title="Đưa dòng lên">▲</button>
            <button type="button" data-act="down" title="Đưa dòng xuống">▼</button>
            <button type="button" data-act="add">+ Thêm dòng dưới</button>
            <select data-act="type" title="Kiểu dòng">${options(NOTE_TYPES[type()], note.type)}</select>
            ${type() === 'sale_contract' ? `<label title="Hai dòng nửa liền nhau sẽ nằm chung một hàng"><input type="checkbox" data-act="half"${note.half ? ' checked' : ''}> Nửa dòng</label>` : ''}
            <select data-act="token" title="Chèn dữ liệu lấy theo từng PO"><option value="">+ Dữ liệu của PO</option>${options(TOKENS)}</select>
            <button type="button" data-act="delete">Xóa dòng</button>`;
        tools.style.display = 'flex';
        const rect = row.getBoundingClientRect();
        const win = frame.contentWindow;
        tools.style.left = (rect.left + win.scrollX + 40) + 'px';
        // Sát đáy khung thì hiện thanh công cụ phía trên dòng
        const below = rect.bottom + 4 + tools.offsetHeight <= win.innerHeight;
        tools.style.top = (win.scrollY + (below ? rect.bottom + 4 : rect.top - tools.offsetHeight - 4)) + 'px';
    }

    async function noteAction(action, value) {
        if (!activeNote || !loaded) return;
        const i = activeNote.index;
        const before = JSON.stringify(notes);
        let focus = i;

        if (action === 'up' || action === 'down') {
            focus = action === 'up' ? i - 1 : i + 1;
            if (focus < 0 || focus >= notes.length) return;
            [notes[i], notes[focus]] = [notes[focus], notes[i]];
        } else if (action === 'add') {
            // Dòng mới cùng kiểu với dòng đang chọn; dưới mục lớn thì là dòng con
            const kind = notes[i].type === 'heading' ? 'pair' : notes[i].type;
            notes.splice(i + 1, 0, { type: kind, label: '', value: '', half: false });
            focus = i + 1;
        } else if (action === 'delete') {
            notes.splice(i, 1);
            if (!notes.length) notes.push({ type: Object.keys(NOTE_TYPES[type()])[0], label: '', value: '', half: false });
            focus = Math.min(i, notes.length - 1);
        } else if (action === 'type') {
            notes[i].type = value;
            // Kiểu chỉ có một ô chữ: gộp tên vào nội dung để không mất chữ
            if ((value === 'block' || value === 'text') && notes[i].label) {
                notes[i].value = (notes[i].label + ' ' + notes[i].value).trim();
                notes[i].label = '';
            }
        } else if (action === 'half') {
            notes[i].half = value;
        } else if (action === 'token') {
            const part = activeNote.el.dataset.part;
            notes[i][part] = (notes[i][part] + ' {' + value + '}').trim();
        }

        markDirty();
        // Dựng lại không được (vd. ô nhập sai) thì trả danh sách dòng về như đang hiện
        if (await render(collect(), focus) === false) notes = JSON.parse(before);
    }

    function focusNote(index) {
        const cells = doc().querySelectorAll(`.po-edit[data-note="${index}"]`);
        const el = [...cells].find(cell => cell.textContent === '') || cells[0];
        if (el) { el.focus(); el.scrollIntoView({ block: 'nearest' }); }
    }

    form.querySelectorAll('[name="template_type"]').forEach(radio => radio.addEventListener('change', async () => {
        if (dirty) {
            const ok = await Swal.fire({
                icon: 'warning', title: 'Đổi loại mẫu?', text: 'Những chỗ vừa sửa trên mẫu này chưa lưu sẽ mất.',
                showCancelButton: true, confirmButtonText: 'Đổi mẫu', cancelButtonText: 'Ở lại',
            });
            if (!ok.isConfirmed) {
                form.querySelector(`[name="template_type"][value="${shownType}"]`).checked = true;
                return;
            }
        }
        shownType = type();
        dirty = shownType !== savedType;
        render(null);
    }));
    let shownType = type();

    document.getElementById('po-sample').addEventListener('change', () => render(loaded ? collect() : null));
    clean.addEventListener('change', () => doc().body && doc().body.classList.toggle('po-clean', clean.checked));

    document.getElementById('po-reset').addEventListener('click', async () => {
        if (!loaded) return;
        const ok = await Swal.fire({
            icon: 'question', title: 'Đưa về mẫu gốc?',
            text: 'Mọi chữ và ghi chú trở về mẫu gốc của hệ thống. Thông tin người bán giữ nguyên. Chỉ áp dụng khi anh/chị bấm Lưu mẫu.',
            showCancelButton: true, confirmButtonText: 'Về mẫu gốc', cancelButtonText: 'Hủy',
        });
        if (!ok.isConfirmed) return;
        markDirty();
        render(JSON.stringify({ seller: JSON.parse(collect()).seller, texts: {} }));
    });

    excelButton.addEventListener('click', async () => {
        if (!loaded) return;
        document.getElementById('po-payload').value = collect();
        const body = new FormData(form);
        body.delete('_method');
        excelButton.disabled = true;
        try {
            const response = await fetch(EXPORT_URL, { method: 'POST', body: body, headers: { 'Accept': 'application/json' } });
            if (!response.ok) throw new Error(errorText(response, await response.json().catch(() => ({}))));
            const link = document.createElement('a');
            link.href = URL.createObjectURL(await response.blob());
            link.download = 'XEM-THU-' + form.elements.po_id.selectedOptions[0].text.replace(/[\\/]/g, '-') + '.xlsx';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 10000);
        } catch (error) {
            Swal.fire({ icon: 'error', title: 'Chưa tải được file Excel', text: error.message });
        } finally {
            excelButton.disabled = !loaded;
        }
    });

    // Ảnh đầu trang dùng chung mọi NCC nên hỏi lại rồi lưu ngay, không chờ nút Lưu mẫu
    if (bannerFile) bannerFile.addEventListener('change', async () => {
        const file = bannerFile.files[0];
        bannerFile.value = '';
        if (!file || !loaded) return;
        const url = URL.createObjectURL(file);
        const ok = await Swal.fire({
            title: 'Dùng ảnh này?', imageUrl: url, width: 720,
            text: 'Ảnh đầu trang sẽ đổi ngay cho mọi NCC dùng mẫu SALE CONTRACT.',
            showCancelButton: true, confirmButtonText: 'Dùng ảnh này', cancelButtonText: 'Hủy',
        });
        URL.revokeObjectURL(url);
        if (!ok.isConfirmed) return;

        const body = new FormData();
        body.append('_token', CSRF);
        body.append('_method', 'PUT');
        body.append('header_banner', file);
        setStatus('Đang tải ảnh lên...');
        try {
            const response = await fetch(@json(route('settings.po-company.update')), { method: 'POST', body: body, headers: { 'Accept': 'application/json' } });
            if (!response.ok) throw new Error(errorText(response, await response.json().catch(() => ({}))));
            await render(collect());
        } catch (error) {
            if (dirty) markDirty(); else setStatus('');
            Swal.fire({ icon: 'error', title: 'Chưa thay được ảnh', text: error.message });
        }
    });

    // Lưu không tải lại trang: có lỗi thì phần đang chỉnh vẫn còn nguyên
    form.addEventListener('submit', async e => {
        e.preventDefault();
        if (!loaded) return;
        document.getElementById('po-payload').value = collect();
        saveButton.disabled = true;
        setStatus('Đang lưu...');
        dirty = false;
        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json' } });
            const json = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(errorText(response, json));
            savedType = type();
            if (dirty) markDirty(); else setStatus('Đã lưu lúc ' + new Date().toLocaleTimeString('vi-VN') + '.', '#15803d');
            Swal.fire({ icon: 'success', title: 'Đã lưu mẫu PO', text: json.message });
        } catch (error) {
            markDirty();
            Swal.fire({ icon: 'error', title: 'Chưa lưu được', text: error.message });
        } finally {
            saveButton.disabled = !loaded;
        }
    });
    window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    render(null);
})();
</script>
@endpush
