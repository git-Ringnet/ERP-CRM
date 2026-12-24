<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Biên bản giao hàng - {{ $export->code }}</title>
    @php
        $pad = fn ($n) => str_pad((string) $n, 2, '0', STR_PAD_LEFT);
        $date = $export->date ?? now();
        $logo = file_exists(public_path('images/tech-horizon-logo.png')) ? asset('images/tech-horizon-logo.png') : null;
        $defaultPartyBContact = 'Ms. Tuệ - SĐT: 0971.119.370';
    @endphp
    <style>
        @page { size: A4; margin: 1.2cm 1.5cm; }
        body { font-family: "Times New Roman", Times, serif; font-size: 12.5pt; line-height: 1.35; margin: 0; background: #f3f4f6; color: #000; }
        .toolbar { position: sticky; top: 0; z-index: 10; background: #1f2937; color: #fff; padding: 10px 16px; display: flex; gap: 12px; align-items: center; font-family: Arial, sans-serif; font-size: 13px; }
        .toolbar button { padding: 7px 16px; border: 0; border-radius: 4px; cursor: pointer; font-weight: 600; }
        .toolbar .primary { background: #2563eb; color: #fff; }
        .toolbar .secondary { background: #e5e7eb; color: #111827; }
        .toolbar .save { background: #059669; color: #fff; }
        .toolbar .status { margin-left: auto; color: #d1d5db; font-size: 12px; }
        .toolbar .status.dirty { color: #fbbf24; font-weight: 600; }
        .toolbar .save:disabled { opacity: .7; cursor: wait; }
        .toast { position: fixed; top: 64px; left: 50%; transform: translateX(-50%); z-index: 20; padding: 12px 22px; border-radius: 6px; background: #059669; color: #fff; font: 600 15px Arial, sans-serif; box-shadow: 0 6px 20px rgba(0, 0, 0, .25); opacity: 0; pointer-events: none; transition: opacity .2s; }
        .toast.show { opacity: 1; }
        .toast.error { background: #dc2626; }
        .sheet { width: 21cm; min-height: 29.7cm; box-sizing: border-box; margin: 16px auto; padding: 1.2cm 1.5cm; background: #fff; box-shadow: 0 1px 6px rgba(0,0,0,.15); }
        .sheet [contenteditable]:hover { outline: 1px dashed #93c5fd; }
        .sheet [contenteditable]:focus { outline: 1px solid #2563eb; background: #eff6ff; }
        .header { display: flex; gap: 18px; align-items: flex-start; }
        .header .logo { width: 34%; }
        .header .logo img { max-width: 100%; max-height: 95px; }
        .header .company { flex: 1; font-family: Arial, sans-serif; font-size: 8.5pt; line-height: 1.4; }
        .header .company .name { font-size: 10pt; font-weight: bold; margin-bottom: 4px; }
        .header .company .office { font-weight: bold; margin-top: 3px; }
        .date { text-align: right; font-style: italic; margin: 22px 0 18px; }
        h1 { text-align: center; font-size: 15pt; margin: 0 0 24px; }
        .party { margin-bottom: 16px; }
        .party p { margin: 0; }
        .party .tab { display: inline-block; min-width: 9cm; }
        table.items { width: 100%; border-collapse: collapse; margin: 4px 0; }
        table.items th, table.items td { border: 1px solid #000; padding: 4px 6px; vertical-align: middle; }
        table.items th { font-weight: bold; text-align: center; }
        table.items td { font-weight: bold; }
        .center { text-align: center; }
        ol.terms { margin: 0; padding-left: 28px; }
        ol.terms li { margin: 2px 0; }
        ol.terms li.italic { font-style: italic; }
        ul.docs { list-style: none; margin: 2px 0 0; padding-left: 0; }
        ul.docs li::before { content: "-"; display: inline-block; width: 28px; padding-left: 0; }
        .signatures { display: flex; justify-content: space-between; margin-top: 26px; text-align: center; }
        .signatures > div { width: 45%; }
        .signatures .dots { margin-top: 90px; }
        @media print {
            body { background: #fff; }
            .toolbar, .toast { display: none; }
            .sheet { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
            .sheet [contenteditable]:hover, .sheet [contenteditable]:focus { outline: none; background: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button class="primary" type="button" onclick="printDeliveryNote()">In biên bản</button>
        <button class="save" id="deliveryNoteSaveBtn" type="button" onclick="saveDeliveryNote()">Lưu biên bản</button>
        <button class="secondary" type="button" onclick="undoDeliveryNoteEdits()">Hoàn tác chỉnh sửa</button>
        <button class="secondary" type="button" onclick="resetDeliveryNote()" title="Bỏ bản đã lưu, lấy lại nội dung theo dữ liệu phiếu xuất">Lấy lại mẫu gốc</button>
        <span>Bấm vào nội dung để sửa trực tiếp. Bản đã lưu (hoặc đã in) sẽ được mở lại cho lần in sau của phiếu này.</span>
        <span class="status" id="deliveryNoteStatus">
            @if($export->delivery_note_saved_at)
                Đã lưu {{ $export->delivery_note_saved_at->format('H:i d/m/Y') }}{{ $export->deliveryNoteSavedBy ? ' - ' . $export->deliveryNoteSavedBy->name : '' }}
            @else
                Mẫu gốc (chưa lưu)
            @endif
        </span>
    </div>

    <div class="toast" id="deliveryNoteToast" role="status"></div>

    <div class="sheet" id="deliveryNoteSheet">
    @if($savedHtml)
        {!! $savedHtml !!}
    @else
        <div class="header">
            <div class="logo">
                @if($logo)<img src="{{ $logo }}" alt="Tech Horizon">@endif
            </div>
            <div class="company" contenteditable="true">
                <div class="name">CÔNG TY CỔ PHẦN THƯƠNG MẠI DỊCH VỤ CÔNG NGHỆ CHÂN TRỜI</div>
                <div class="office">TRỤ SỞ HỒ CHÍ MINH</div>
                <div>Số 22, Đường số 9, Khu dân cư Trung Sơn, Ấp 49, Xã Bình Hưng, TP. Hồ Chí Minh</div>
                <div>Điện thoại: 028 7308 9368 - 028 7306 9386</div>
                <div class="office">CHI NHÁNH HÀ NỘI</div>
                <div>Tầng 4, Nhà D, Khách sạn Thể Thao, Phố Lê Văn Thiêm, Phường Thanh Xuân, Hà Nội</div>
                <div>Điện thoại: 024 6286 2118</div>
                <div style="margin-top:4px">Website: www.techhorizonvn.com</div>
                <div>Email: info@techhorizonvn.com</div>
            </div>
        </div>

        <div class="date" contenteditable="true">Ngày {{ $date->format('d') }} tháng {{ $date->format('m') }} năm {{ $date->format('Y') }}</div>

        <h1 contenteditable="true">BIÊN BẢN GIAO HÀNG HÓA VÀ CHỨNG TỪ</h1>

        <div class="party" contenteditable="true">
            <p><strong>Bên A: {{ mb_strtoupper($partyA['name'] ?? '') ?: '..........................................................' }}</strong></p>
            <p>Địa chỉ: {{ $partyA['address'] ?: '..........................................................................................' }}</p>
            <p><span class="tab">Điện thoại: {{ $partyA['phone'] ?: '(+028)-' }}</span>Fax: (+028)</p>
            <p>Người liên hệ: {{ $partyA['contact'] ?: '..............................' }}@if($partyA['contact_phone']) - SĐT: {{ $partyA['contact_phone'] }}@endif</p>
        </div>

        <div class="party">
            <div contenteditable="true">
                <p><strong>Bên B: CÔNG TY CỔ PHẦN TM DV CÔNG NGHỆ CHÂN TRỜI (TECH HORIZON)</strong></p>
                <p>Địa chỉ: Số 22 Đường 9, KDC Trung Sơn, ấp 49, xã Bình Hưng, Tp Hồ Chí Minh, Việt Nam</p>
                <p><span class="tab">Điện thoại: (+028)-</span>Fax: (+028)-</p>
            </div>
            <p>Người liên hệ: <span id="party-b-contact" contenteditable="true">{{ $defaultPartyBContact }}</span></p>
        </div>

        <div contenteditable="true">
            <p style="margin: 0 0 6px">Hai bên thống nhất lập biên bản hàng hóa do bên B bàn giao với các điều khoản sau đây:</p>
            <ol class="terms">
                <li>Bên B bàn giao đủ các hàng hóa sau
                    <table class="items">
                        <thead>
                            <tr>
                                <th style="width:7%">STT</th>
                                <th style="width:20%">Mã hàng<br>(P/N)</th>
                                <th>Mô tả</th>
                                <th style="width:8%">Số<br>lượng</th>
                                <th style="width:23%">Số Serial</th>
                                <th style="width:7%">Ghi<br>chú</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $i => $row)
                                <tr>
                                    <td class="center">{{ $pad($i + 1) }}</td>
                                    <td class="center">{{ $row['code'] }}</td>
                                    <td>{{ $row['name'] }}</td>
                                    <td class="center">{{ $pad($row['quantity']) }}</td>
                                    <td class="center">{!! $row['serials']->map(fn ($s) => e($s))->implode('<br>') !!}</td>
                                    <td></td>
                                </tr>
                            @empty
                                <tr><td class="center">01</td><td></td><td></td><td></td><td></td><td></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </li>
                <li class="italic">Toàn bộ hàng hóa đã được hai bên kiểm tra và đúng theo yêu cầu của bên A</li>
                <li class="italic">Tình trạng bàn giao: mới 100%</li>
                <li class="italic">Thời gian bảo hành: 12 tháng tính từ ngày hai Bên ký biên bản bàn giao thiết bị</li>
                <li>Gồm các chứng từ giao kèm:
                    <ul class="docs">
                        <li>Biên bản bàn giao hàng hóa và chứng từ</li>
                        <li>Hóa đơn tài chính hợp lệ số: {{ $invoiceNumber ?: '..............' }}</li>
                        <li>Giấy chứng nhận chất lượng do nhà sản xuất sản phẩm cấp CQ: 01 bản gốc</li>
                        <li>Giấy chứng nhận xuất xứ do Phòng thương mại nước xuất khẩu cấp C.O: 01 bản sao y</li>
                    </ul>
                </li>
            </ol>
            <p style="margin: 6px 0 0">Biên bản này được lập thành 02 bản có giá trị như nhau, mỗi bên giữ 01 bản.</p>
        </div>

        <div class="signatures">
            <div>
                <strong>ĐẠI DIỆN KÝ NHẬN BÊN A</strong><br><em>(Ký &amp; Ghi rõ họ tên)</em>
                <div class="dots">.............................</div>
            </div>
            <div>
                <strong>ĐẠI DIỆN GIAO NHẬN BÊN B</strong><br><em>(Ký &amp; Ghi rõ họ tên)</em>
                <div class="dots">.............................</div>
            </div>
        </div>
    @endif
    </div>

    <script>
        const sheet = document.getElementById('deliveryNoteSheet');
        const statusEl = document.getElementById('deliveryNoteStatus');
        const saveUrl = @js(route('exports.delivery-note.save', $export));
        const csrf = document.querySelector('meta[name="csrf-token"]').content;
        const saveBtn = document.getElementById('deliveryNoteSaveBtn');
        const toastEl = document.getElementById('deliveryNoteToast');
        let dirty = false;
        let toastTimer;

        function showToast(message, isError = false) {
            clearTimeout(toastTimer);
            toastEl.textContent = message;
            toastEl.classList.toggle('error', isError);
            toastEl.classList.add('show');
            toastTimer = setTimeout(() => toastEl.classList.remove('show'), isError ? 8000 : 3000);
        }

        (function () {
            // Người liên hệ Bên B: nhớ trên máy cho các phiếu chưa có bản lưu
            const key = 'delivery_note_party_b_contact';
            const el = document.getElementById('party-b-contact');
            if (!el) return;
            const saved = localStorage.getItem(key);
            if (saved && !@js((bool) $savedHtml)) el.textContent = saved;
            el.addEventListener('blur', function () {
                const value = el.textContent.trim();
                if (value) localStorage.setItem(key, value); else { localStorage.removeItem(key); el.textContent = @js($defaultPartyBContact); }
            });
        })();

        sheet.addEventListener('input', function () {
            dirty = true;
            statusEl.textContent = 'Có chỉnh sửa chưa lưu';
            statusEl.classList.add('dirty');
        });
        window.addEventListener('beforeunload', function (e) {
            if (dirty) { e.preventDefault(); e.returnValue = ''; }
        });

        async function saveDeliveryNote(silent = false) {
            saveBtn.disabled = true;
            saveBtn.textContent = 'Đang lưu...';
            try {
                const res = await fetch(saveUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ html: sheet.innerHTML }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Lưu không thành công');
                dirty = false;
                statusEl.textContent = data.message;
                statusEl.classList.remove('dirty');
                if (!silent) showToast('✓ ' + data.message);
                return true;
            } catch (err) {
                if (!silent) showToast('Không lưu được biên bản: ' + err.message, true);
                return false;
            } finally {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Lưu biên bản';
            }
        }

        async function printDeliveryNote() {
            // In xong lần sau mở lại đúng bản đã in
            await saveDeliveryNote(true);
            window.print();
        }

        function undoDeliveryNoteEdits() {
            if (dirty && !confirm('Bỏ các chỉnh sửa chưa lưu, quay về bản đã lưu gần nhất?')) return;
            dirty = false;
            location.reload();
        }

        async function resetDeliveryNote() {
            if (!confirm('Bỏ bản đã lưu và lấy lại nội dung biên bản theo dữ liệu phiếu xuất?')) return;
            const res = await fetch(saveUrl, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            });
            if (!res.ok) { alert('Không lấy lại được mẫu gốc.'); return; }
            dirty = false;
            location.reload();
        }
    </script>
</body>
</html>
