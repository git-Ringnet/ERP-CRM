{{--
    File license PO Team tải lên ở các dòng PO của đơn bán: xem / in (PDF, ảnh) hoặc tải về.
    Biến: $licenseFiles (Sale::licenseFiles()), $isLicenseExport (phiếu có hàng Kho license: chưa có file thì báo rõ).
--}}
@if(!empty($licenseFiles))
    <div class="border border-purple-200 rounded-lg overflow-hidden bg-white">
        <div class="px-3 py-2 bg-purple-50 border-b border-purple-200 text-xs font-bold text-purple-900">
            <i class="fas fa-key mr-1.5"></i>File license ({{ count($licenseFiles) }})
        </div>
        <div class="divide-y divide-gray-100">
            @foreach($licenseFiles as $lic)
                {{-- Trình duyệt chỉ mở / in được PDF và ảnh; zip, docx, xlsx thì tải về --}}
                @php $canPreview = in_array(strtolower(pathinfo($lic['file_name'], PATHINFO_EXTENSION)), ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp'], true); @endphp
                <div class="px-3 py-2 flex flex-col md:flex-row md:items-center md:justify-between gap-2 text-xs">
                    <div class="min-w-0">
                        <div class="font-medium text-gray-800 break-all">{{ $lic['file_name'] }}</div>
                        <div class="text-gray-500">{{ $lic['product_name'] }}@if($lic['po_code']) · PO: {{ $lic['po_code'] }}@endif</div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        @if($canPreview)
                            <a href="{{ $lic['preview_url'] }}" target="_blank" class="px-2.5 py-1 font-semibold text-purple-700 bg-white border border-purple-300 hover:bg-purple-50 rounded whitespace-nowrap">
                                <i class="fas fa-eye mr-1"></i>Xem
                            </a>
                            <button type="button" onclick="printLicenseFile(@js($lic['preview_url']))" class="px-2.5 py-1 font-semibold text-purple-700 bg-white border border-purple-300 hover:bg-purple-50 rounded whitespace-nowrap">
                                <i class="fas fa-print mr-1"></i>In
                            </button>
                        @endif
                        <a href="{{ $lic['download_url'] }}" class="px-2.5 py-1 font-semibold text-white bg-purple-600 hover:bg-purple-700 rounded whitespace-nowrap">
                            <i class="fas fa-download mr-1"></i>Tải
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @once
        <script>
            // Mở file license ở tab mới và bật hộp thoại in
            function printLicenseFile(url) {
                const win = window.open(url, '_blank');
                if (!win) return;
                win.addEventListener('load', function () {
                    setTimeout(function () { try { win.focus(); win.print(); } catch (e) {} }, 400);
                });
            }
        </script>
    @endonce
@elseif(!empty($isLicenseExport))
    <div class="px-3 py-2 border border-dashed border-purple-200 rounded-lg text-xs text-gray-500">
        <i class="fas fa-key mr-1.5 text-purple-400"></i>Chưa có file license. File lấy từ PO Team tải lên ở dòng PO của đơn bán này.
    </div>
@endif
