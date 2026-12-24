@extends('layouts.app')

@section('content')
<div class="px-4 py-8">
    <!-- Breadcrumb -->
    <div class="flex items-center gap-2 text-xs text-gray-500 mb-6 uppercase tracking-wider">
        <a href="{{ route('sales.show', $sale->id) }}" class="hover:text-indigo-600 transition-colors">Đơn hàng {{ $sale->code }}</a>
        <i class="fas fa-chevron-right text-[10px]"></i>
        <span class="font-bold text-gray-800">Chi tiết yêu cầu xuất hóa đơn</span>
    </div>

    <!-- Main Header -->
    <div class="bg-white rounded-xl border border-gray-150 p-6 shadow-sm mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-3">
                <h1 class="text-xl font-extrabold text-gray-900">Yêu cầu xuất hóa đơn #{{ $invoiceRequest->id }}</h1>
                <span class="px-3 py-1 rounded-full text-xs font-bold uppercase {{ $invoiceRequest->status_color }}">
                    {{ $invoiceRequest->status_label }}
                </span>
            </div>
            <p class="text-xs text-gray-500 mt-1">
                Yêu cầu bởi: <span class="font-bold text-gray-700">{{ $invoiceRequest->requester->name }}</span> | 
                Ngày gửi: <span class="font-bold text-gray-700">{{ $invoiceRequest->created_at->format('d/m/Y H:i') }}</span>
            </p>
        </div>
        
        <div class="flex items-center gap-2">
            @php
                $isSalesOwner = (auth()->id() === (int)$invoiceRequest->requester_id || auth()->id() === (int)($sale->user_id ?? 0));
                $isAdminRole = auth()->user()->hasAnyRole(['super_admin', 'admin', 'director', 'sales_manager', 'accountant']);
            @endphp

            {{-- Admin: Upload file HĐ nháp từ MISA --}}
            @if($isAdminRole && $invoiceRequest->needs_draft)
                @if($invoiceRequest->status === 'rejected')
                    <button onclick="openActionModal('draft')" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-all font-bold text-xs shadow-sm flex items-center gap-2">
                        <i class="fas fa-upload"></i> UPLOAD LẠI HĐ MỚI
                    </button>
                @elseif($invoiceRequest->status === 'pending')
                    <button onclick="openActionModal('draft')" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-all font-bold text-xs shadow-sm flex items-center gap-2">
                        <i class="fas fa-upload"></i> UPLOAD HĐ NHÁP TỪ MISA
                    </button>
                @endif
            @endif

            {{-- Sales: Confirm invoice OR Mark incorrect --}}
            @if($invoiceRequest->status === 'draft_issued' && ($isSalesOwner || auth()->user()->hasAnyRole(['super_admin', 'sales_manager'])))
                <form action="{{ route('invoice-requests.confirm', $invoiceRequest->id) }}" method="POST" onsubmit="return confirm('Bạn đã kiểm tra và xác nhận file hóa đơn hoàn toàn chính xác?')">
                    @csrf
                    <button type="submit" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg transition-all font-bold text-xs shadow-sm flex items-center gap-2">
                        <i class="fas fa-check-circle"></i> XÁC NHẬN HĐ ĐÚNG
                    </button>
                </form>

                <button onclick="openActionModal('reject')" class="px-4 py-2 bg-red-50 text-red-600 border border-red-200 rounded-lg hover:bg-red-100 transition-all font-bold text-xs flex items-center gap-2" title="Phản hồi file hóa đơn chưa chính xác">
                    <i class="fas fa-times-circle"></i> BÁO CHƯA ĐÚNG
                </button>
            @endif

            {{-- Admin: Ghi nhận đã xuất HĐ & Tạo phiếu xuất kho --}}
            @if($isAdminRole)
                @if(!$invoiceRequest->is_invoiced && $invoiceRequest->status !== 'official_issued')
                    <button type="button" onclick="document.getElementById('markInvoicedShowModal').classList.remove('hidden')" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg transition-all font-bold text-xs shadow-sm flex items-center gap-2" title="Nhập Số hóa đơn & Ngày hóa đơn">
                        <i class="fas fa-file-signature"></i> GHI NHẬN ĐÃ XUẤT HĐ
                    </button>
                @elseif($invoiceRequest->is_invoiced || $invoiceRequest->status === 'official_issued')
                    <button type="button" onclick="document.getElementById('markInvoicedShowModal').classList.remove('hidden')" class="px-3.5 py-2 bg-white text-emerald-700 border border-emerald-200 rounded-lg hover:bg-emerald-50 transition-all font-bold text-xs flex items-center gap-1.5" title="Cập nhật Số hóa đơn & Ngày hóa đơn">
                        <i class="fas fa-edit"></i> {{ $invoiceRequest->invoice_number ? 'SỬA SỐ / NGÀY HĐ' : 'NHẬP SỐ / NGÀY HĐ' }}
                    </button>
                @endif

                @if(($invoiceRequest->is_invoiced || $invoiceRequest->status === 'official_issued') && !$invoiceRequest->export_id)
                    <button type="button" onclick="openCreateExportModal()" class="px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white rounded-lg transition-all font-bold text-xs shadow-sm flex items-center gap-2" title="Tạo phiếu xuất kho và gửi thông báo kho">
                        <i class="fas fa-truck-loading"></i> TẠO YC XUẤT HÀNG
                    </button>
                @elseif(($invoiceRequest->is_invoiced || $invoiceRequest->status === 'official_issued') && $invoiceRequest->export && in_array($invoiceRequest->export->status, ['pending_invoice', 'pending'], true))
                    <form action="{{ route('invoice-requests.notify-warehouse', $invoiceRequest->id) }}" method="POST" onsubmit="return confirm('Gửi thông báo cho Kho kiểm tra và duyệt xuất phiếu {{ $invoiceRequest->export->code }}?')">
                        @csrf
                        <button type="submit" class="px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white rounded-lg transition-all font-bold text-xs shadow-sm flex items-center gap-2" title="Báo kho kiểm tra phiếu xuất và duyệt xuất">
                            <i class="fas fa-truck-loading"></i> TẠO YC XUẤT HÀNG ({{ $invoiceRequest->export->code }})
                        </button>
                    </form>
                @endif
            @endif

            @if($isSalesOwner || $isAdminRole)
                <button onclick="openEditContentModal()" class="px-3.5 py-2 bg-indigo-50 text-indigo-700 border border-indigo-200 rounded-lg hover:bg-indigo-100 transition-all font-bold text-xs flex items-center gap-1.5" title="Sửa nội dung xuất hóa đơn chung & từng part">
                    <i class="fas fa-pen-to-square"></i> SỬA THÔNG TIN HĐ
                </button>
            @endif

            {{-- Status Official Completed Badge --}}
            @if($invoiceRequest->is_invoiced || $invoiceRequest->status === 'official_issued')
                <span class="px-3 py-1.5 bg-emerald-100 text-emerald-800 rounded-lg text-xs font-bold uppercase flex items-center gap-1.5">
                    <i class="fas fa-check-double"></i> ĐÃ XUẤT HÓA ĐƠN
                </span>
            @endif

            @if(auth()->user()->hasAnyRole(['super_admin', 'sales_manager']))
                <form action="{{ route('invoice-requests.cancel', $invoiceRequest->id) }}" method="POST" onsubmit="return confirm('Xóa yêu cầu xuất hóa đơn #{{ $invoiceRequest->id }}?{{ $invoiceRequest->export ? ' Phiếu xuất kho ' . $invoiceRequest->export->code . ' tạo từ yêu cầu này cũng sẽ bị xóa.' : '' }}')">
                    @csrf @method('DELETE')
                    <button type="submit" class="px-3.5 py-2 bg-red-50 text-red-600 border border-red-200 rounded-lg hover:bg-red-100 transition-all font-bold text-xs flex items-center gap-1.5" title="Xóa yêu cầu xuất hóa đơn (báo nhầm)">
                        <i class="fas fa-trash-alt"></i> XÓA YÊU CẦU
                    </button>
                </form>
            @endif
        </div>
    </div>

    @if($invoiceRequest->status === 'rejected')
        <div class="bg-red-50 border-l-4 border-red-500 p-4 mb-6 rounded-r-xl shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-start">
                <div class="flex-shrink-0 text-red-500">
                    <i class="fas fa-exclamation-triangle text-lg"></i>
                </div>
                <div class="ml-3">
                    <h3 class="text-sm font-bold text-red-800">Sales phản hồi Hóa đơn chưa chính xác / Cần chỉnh sửa</h3>
                    <div class="mt-1 text-xs text-red-700">
                        <strong>Lý do phản hồi:</strong> {{ $invoiceRequest->rejection_reason }}
                    </div>
                    <div class="mt-2 text-[11px] text-red-600">
                        * Kế toán kiểm tra lý do trên, chuẩn bị file hóa đơn mới và bấm nút <strong>"IMPORT LẠI FILE HÓA ĐƠN MỚI"</strong> để cập nhật phiên bản mới.
                    </div>
                </div>
            </div>
            @if(auth()->user()->hasAnyRole(['super_admin', 'sales_manager', 'accountant']))
                <button onclick="openActionModal('draft')" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-lg text-xs shadow transition-all flex items-center gap-2 flex-shrink-0">
                    <i class="fas fa-file-import"></i> IMPORT LẠI FILE HÓA ĐƠN MỚI
                </button>
            @endif
        </div>
    @endif

    <!-- Main Layout -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        <!-- Cột Trái & Giữa: Thông tin yêu cầu -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Timeline & Lịch sử các lần thay đổi file hóa đơn nháp -->
            <div class="bg-white rounded-xl border border-gray-150 p-6 shadow-sm">
                <h3 class="text-sm font-bold text-indigo-900 border-b border-gray-100 pb-3 uppercase tracking-wider flex items-center justify-between mb-4">
                    <span><i class="fas fa-history text-indigo-500 mr-2"></i> Lịch sử các lần thay đổi file & Phản hồi</span>
                    <span class="text-xs text-gray-500 font-normal">Tổng số phiên bản: {{ $invoiceRequest->revisions ? $invoiceRequest->revisions->count() : 0 }}</span>
                </h3>

                @if($invoiceRequest->revisions && $invoiceRequest->revisions->count() > 0)
                    <div class="space-y-3">
                        @foreach($invoiceRequest->revisions as $rev)
                            <div class="p-3.5 rounded-lg border {{ $rev->action === 'draft_rejected' ? 'bg-red-50/60 border-red-200' : ($rev->action === 'reimported' ? 'bg-blue-50/60 border-blue-200' : 'bg-gray-50 border-gray-200') }}">
                                <div class="flex items-center justify-between mb-1.5">
                                    <div class="flex items-center gap-2">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-extrabold uppercase {{ $rev->action === 'draft_rejected' ? 'bg-red-100 text-red-800' : ($rev->action === 'reimported' ? 'bg-blue-100 text-blue-800' : 'bg-gray-200 text-gray-800') }}">
                                            v{{ $rev->version }}
                                        </span>
                                        <span class="text-xs font-bold text-gray-800">{{ $rev->formatted_action }}</span>
                                    </div>
                                    <div class="text-[11px] text-gray-500">
                                        <i class="far fa-clock mr-1"></i> {{ $rev->created_at->format('d/m/Y H:i') }}
                                        @if($rev->user)
                                            | <span class="font-semibold text-gray-700">{{ $rev->user->name }}</span>
                                        @endif
                                    </div>
                                </div>

                                @if($rev->note)
                                    <div class="text-xs text-gray-700 mt-1 p-2 bg-white/80 rounded border border-gray-150">
                                        <strong class="text-gray-800">Ghi chú / Lý do:</strong> {{ $rev->note }}
                                    </div>
                                @endif

                                @if($rev->draft_path || $rev->official_path || $rev->delivery_note_path)
                                    <div class="flex flex-wrap gap-2 mt-2 pt-2 border-t border-gray-200/60">
                                        @if($rev->draft_path)
                                            <a href="{{ asset('storage/' . $rev->draft_path) }}" target="_blank" class="inline-flex items-center text-[11px] font-bold text-blue-600 hover:text-blue-800 bg-white px-2 py-0.5 rounded border border-blue-200 shadow-sm">
                                                <i class="fas fa-file-pdf mr-1 text-blue-500"></i> Hóa đơn nháp (File v{{ $rev->version }})
                                            </a>
                                        @endif
                                        @if($rev->official_path)
                                            <a href="{{ asset('storage/' . $rev->official_path) }}" target="_blank" class="inline-flex items-center text-[11px] font-bold text-green-600 hover:text-green-800 bg-white px-2 py-0.5 rounded border border-green-200 shadow-sm">
                                                <i class="fas fa-file-invoice mr-1 text-green-500"></i> Hóa đơn chính thức
                                            </a>
                                        @endif
                                        @if($rev->delivery_note_path)
                                            <a href="{{ asset('storage/' . $rev->delivery_note_path) }}" target="_blank" class="inline-flex items-center text-[11px] font-bold text-purple-600 hover:text-purple-800 bg-white px-2 py-0.5 rounded border border-purple-200 shadow-sm">
                                                <i class="fas fa-clipboard-check mr-1 text-purple-500"></i> BB Bàn giao
                                            </a>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-xs text-gray-500 italic p-3 text-center bg-gray-50 rounded">Chưa có lịch sử phiên bản nào.</div>
                @endif
            </div>
            <!-- Thông tin các bên -->
            <div class="bg-white rounded-xl border border-gray-150 p-6 shadow-sm">
                <h3 class="text-sm font-bold text-indigo-900 border-b border-gray-100 pb-3 uppercase tracking-wider flex items-center gap-2 mb-4">
                    <i class="fas fa-info-circle text-indigo-500"></i> Thông tin mua bán & Giao nhận
                </h3>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Bên bán -->
                    <div class="space-y-3">
                        <h4 class="text-xs font-bold text-gray-400 uppercase tracking-widest">BÊN BÁN HÀNG</h4>
                        <div>
                            <div class="text-xs text-gray-500">P.I.C chính (Người tạo)</div>
                            <div class="text-sm font-bold text-gray-800 flex items-center gap-1.5">
                                <span class="px-1.5 py-0.2 rounded text-[10px] bg-blue-100 text-blue-700 font-semibold">Chính</span>
                                {{ $sale->user->name ?? ($invoiceRequest->seller_name ?: $invoiceRequest->requester->name) }}
                            </div>
                        </div>
                        @if($invoiceRequest->secondaryUser || $sale->secondaryUser)
                        <div>
                            <div class="text-xs text-gray-500">P.I.C phụ (Người hỗ trợ)</div>
                            <div class="text-sm font-bold text-purple-700 flex items-center gap-1.5">
                                <span class="px-1.5 py-0.2 rounded text-[10px] bg-purple-100 text-purple-700 font-semibold">Phụ</span>
                                {{ $invoiceRequest->secondaryUser?->name ?? $sale->secondaryUser?->name }}
                            </div>
                        </div>
                        <div class="p-2.5 bg-purple-50/80 rounded-lg border border-purple-100 text-xs">
                            <span class="text-purple-900 font-bold block mb-1">Ghi nhận Margin / Doanh số:</span>
                            <div class="text-gray-700">
                                P.I.C chính: <span class="font-bold text-blue-700">{{ (float)($invoiceRequest->primary_margin_percent ?? $sale->primary_margin_percent ?? 100) }}%</span> | 
                                P.I.C phụ: <span class="font-bold text-purple-700">{{ (float)($invoiceRequest->secondary_margin_percent ?? $sale->secondary_margin_percent ?? 0) }}%</span>
                            </div>
                            @if($invoiceRequest->marginBeneficiary || $sale->marginBeneficiary)
                                <div class="text-[11px] text-gray-500 mt-0.5">
                                    Ưu tiên ghi nhận: {{ $invoiceRequest->marginBeneficiary?->name ?? $sale->marginBeneficiary?->name }}
                                </div>
                            @endif
                        </div>
                        @endif
                        <div>
                            <div class="text-xs text-gray-500">Đơn vị bán hàng</div>
                            <div class="text-sm font-semibold text-gray-800">{{ $invoiceRequest->seller_company ?: 'TECH HORIZON CORP' }}</div>
                        </div>
                    </div>
                    
                    <!-- Bên mua -->
                    <div class="space-y-3">
                        <h4 class="text-xs font-bold text-gray-400 uppercase tracking-widest">BÊN MUA HÀNG (THUẾ)</h4>
                        <div>
                            <div class="text-xs text-gray-500">Tên đơn vị xuất hóa đơn</div>
                            <div class="text-sm font-bold text-gray-800">{{ $invoiceRequest->tax_name }}</div>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <div class="text-xs text-gray-500">Mã số thuế</div>
                                <div class="text-sm font-semibold text-gray-800">{{ $invoiceRequest->tax_code }}</div>
                            </div>
                            <div>
                                <div class="text-xs text-gray-500">Email nhận hóa đơn</div>
                                <div class="text-sm font-semibold text-gray-800">{{ $invoiceRequest->billing_email ?: '-' }}</div>
                            </div>
                        </div>
                        <div>
                            <div class="text-xs text-gray-500">Địa chỉ xuất hóa đơn</div>
                            <div class="text-sm text-gray-700 font-medium">{{ $invoiceRequest->tax_address }}</div>
                        </div>
                    </div>
                </div>

                <div class="border-t border-gray-100 mt-6 pt-6 grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Địa chỉ giao hàng -->
                    <div class="space-y-3">
                        <h4 class="text-xs font-bold text-gray-400 uppercase tracking-widest">THÔNG TIN GIAO HÀNG THỰC TẾ</h4>
                        <div>
                            <div class="text-xs text-gray-500">Địa chỉ nhận hàng</div>
                            <div class="text-sm font-semibold text-gray-800">{{ $invoiceRequest->delivery_address ?: '-' }}</div>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <div class="text-xs text-gray-500">Người nhận hàng</div>
                                <div class="text-sm font-semibold text-gray-800">{{ $invoiceRequest->delivery_contact ?: '-' }}</div>
                            </div>
                            <div>
                                <div class="text-xs text-gray-500">SĐT nhận hàng</div>
                                <div class="text-sm font-semibold text-gray-800">{{ $invoiceRequest->delivery_phone ?: '-' }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- Ghi chú thanh toán & nội dung xuất -->
                    <div class="space-y-3">
                        <h4 class="text-xs font-bold text-gray-400 uppercase tracking-widest">ĐIỀU KHOẢN THANH TOÁN & GHI CHÚ</h4>
                        <div>
                            <div class="text-xs text-gray-500">Điều khoản thanh toán</div>
                            <div class="text-sm font-medium text-gray-800 italic">"{{ $invoiceRequest->payment_terms_note ?: 'Theo hợp đồng' }}"</div>
                        </div>
                        <div>
                            <div class="text-xs text-gray-500">Nội dung xuất hóa đơn</div>
                            <div class="text-sm font-medium text-gray-800">{{ $invoiceRequest->invoice_content_note ?: 'Danh sách thiết bị' }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bảng chi tiết sản phẩm hóa đơn -->
            <div class="bg-white rounded-xl border border-gray-150 p-6 shadow-sm overflow-hidden">
                <h3 class="text-sm font-bold text-indigo-900 border-b border-gray-100 pb-3 uppercase tracking-wider flex items-center gap-2 mb-4">
                    <i class="fas fa-boxes text-indigo-500"></i> Nội dung sản phẩm xuất hóa đơn
                </h3>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-sm">
                        <thead class="bg-gray-50">
                            <tr class="text-xs font-bold text-gray-500 uppercase tracking-wider">
                                <th class="px-4 py-3">STT</th>
                                <th class="px-4 py-3">Sản phẩm (Part Number)</th>
                                <th class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <span>Nội dung xuất HĐ</span>
                                        <button type="button" onclick="copyInvoiceContent(this, null)" class="normal-case px-2 py-0.5 text-[10px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 rounded hover:bg-indigo-100" title="Sao chép nội dung xuất HĐ của tất cả các dòng (mỗi dòng một hàng)">
                                            <i class="fas fa-copy mr-1"></i>Sao chép tất cả
                                        </button>
                                    </div>
                                </th>
                                <th class="px-4 py-3 text-right">Số lượng</th>
                                <th class="px-4 py-3 text-right">Giá bán</th>
                                <th class="px-4 py-3 text-center">VAT</th>
                                <th class="px-4 py-3 text-right">Thành tiền (gồm VAT)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @php 
                                $totalInvoiceAmount = 0; 
                                $itemsToRender = $invoiceRequest->effective_items;
                            @endphp
                            @foreach($itemsToRender as $index => $item)
                                @php
                                    $isArr = is_array($item);
                                    $productId = $isArr ? ($item['product_id'] ?? null) : $item->product_id;
                                    $productCode = $isArr ? ($item['product_code'] ?? ($item['product_name'] ?? '')) : ($item->product->code ?? $item->product_name);
                                    $productName = $isArr ? ($item['product_name'] ?? '') : ($item->product->name ?? $item->product_name);
                                    
                                    // Tìm sale item tương ứng để lấy VAT và giá bán chính xác
                                    $saleItem = $sale->items->where('product_id', $productId)->first();
                                    $qty = $isArr ? ($item['quantity'] ?? 0) : $item->quantity;
                                    $price = $isArr ? ($item['price'] ?? 0) : ($saleItem ? $saleItem->price : ($item->unit_price ?? 0));
                                    $vat = $isArr ? ($item['vat'] ?? ($saleItem ? $saleItem->vat : 8.0)) : ($saleItem ? $saleItem->vat : 8.0);
                                    $effectiveVat = $vat < 0 ? 0 : (float)$vat;
                                    $subtotal = $qty * $price;
                                    $itemTotal = $subtotal * (1 + $effectiveVat / 100);
                                    $totalInvoiceAmount += $itemTotal;
                                    $isService = $isArr ? !empty($item['is_service']) : ($saleItem ? $saleItem->is_service : false);
                                @endphp
                                <tr class="hover:bg-gray-50/50 transition-colors">
                                    <td class="px-4 py-3 text-gray-500">{{ $index + 1 }}</td>
                                    <td class="px-4 py-3 font-semibold text-gray-800">
                                        <div class="flex items-center gap-1.5">
                                            <span>{{ $productName }}</span>
                                            @if($isService)
                                                <span class="text-[9px] font-bold px-1.5 py-0.2 bg-purple-100 text-purple-800 rounded">Dịch vụ</span>
                                            @endif
                                        </div>
                                        @if($productCode)
                                            <div class="text-xs font-mono text-indigo-600 font-normal">Mã: {{ $productCode }}</div>
                                        @endif
                                        @php
                                            $customPartDesc = null;
                                            if (!empty($invoiceRequest->item_descriptions)) {
                                                $sId = $isArr ? ($item['sale_item_id'] ?? $productId) : ($saleItem ? $saleItem->id : $item->id);
                                                $customPartDesc = $invoiceRequest->item_descriptions[$sId] ?? $invoiceRequest->item_descriptions[$productId] ?? null;
                                            }
                                        @endphp
                                        @php
                                            // Nội dung xuất HĐ: Sales nhập ở yêu cầu → nội dung xuất HĐ trên đơn hàng → tên hàng
                                            $invoiceContent = collect([
                                                $isArr ? ($item['custom_description'] ?? null) : null,
                                                $customPartDesc,
                                                $saleItem?->custom_fields['invoice_description'] ?? null,
                                                $productName,
                                            ])->first(fn ($v) => filled($v));
                                        @endphp
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-800 align-top">
                                        <div class="flex items-start gap-2">
                                            <span class="invoice-content-text whitespace-pre-line flex-1">{{ $invoiceContent }}</span>
                                            <button type="button" onclick="copyInvoiceContent(this, this.previousElementSibling)" class="shrink-0 px-1.5 py-0.5 text-[10px] text-indigo-600 bg-white border border-indigo-200 rounded hover:bg-indigo-50" title="Sao chép nội dung xuất HĐ dòng này">
                                                <i class="fas fa-copy"></i>
                                            </button>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-right font-semibold">{{ number_format($qty) }}</td>
                                    <td class="px-4 py-3 text-right font-medium text-gray-700">{{ number_format($price) }} đ</td>
                                    <td class="px-4 py-3 text-center text-gray-600">{{ $vat == -1 ? 'KCT' : (float)$vat . '%' }}</td>
                                    <td class="px-4 py-3 text-right font-bold text-gray-900">{{ number_format($itemTotal) }} đ</td>
                                </tr>
                            @endforeach
                            <tr class="bg-gray-50 font-bold text-gray-900 border-t-2 border-gray-150">
                                <td colspan="3" class="px-4 py-3 text-right">Tổng tiền đề nghị xuất hóa đơn:</td>{{-- STT + Sản phẩm + Nội dung xuất HĐ --}}
                                <td colspan="1" class="px-4 py-3 text-right"></td>
                                <td colspan="2" class="px-4 py-3 text-right"></td>
                                <td class="px-4 py-3 text-right text-indigo-700 text-base">{{ number_format($totalInvoiceAmount) }} đ</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Cột Phải: Kiểm tra chứng từ đính kèm (Admin/Kế toán duyệt) -->
        <div class="space-y-6">
            <!-- Hồ sơ kiểm tra -->
            <div class="bg-white rounded-xl border border-gray-150 p-6 shadow-sm">
                <h3 class="text-sm font-bold text-indigo-900 border-b border-gray-100 pb-3 uppercase tracking-wider flex items-center gap-2 mb-4">
                    <i class="fas fa-file-check text-indigo-500"></i> Hồ sơ / Chứng từ kiểm tra
                </h3>
                
                <div class="space-y-4">
                    <!-- Hợp đồng HĐMB: Sales đính kèm ở Hồ sơ đính kèm phê duyệt P&L (và file đính kèm đơn hàng nếu có) -->
                    <div class="p-3 bg-gray-50 rounded-lg border border-gray-100">
                        <div class="text-xs font-bold text-gray-500 mb-2 uppercase">1. Hợp đồng mua bán (HĐMB) & hồ sơ P&L</div>
                        @foreach($hdmbFiles as $file)
                            <a href="javascript:void(0)" onclick="openFilePreviewModal('{{ route('sales.attachments.download', ['sale' => $sale->id, 'attachment' => $file->id]) }}', @js($file->file_name))"
                                class="flex items-center text-xs font-semibold text-blue-600 hover:underline mb-1" title="{{ $file->file_name }}">
                                <i class="fas fa-paperclip mr-2 text-gray-400"></i>{{ \Illuminate\Support\Str::limit($file->file_name, 40) }}
                            </a>
                        @endforeach
                        @foreach($pnlFiles as $file)
                            <a href="javascript:void(0)" onclick="openFilePreviewModal('{{ route('sales.pnl-attachments.download', ['sale' => $sale->id, 'attachment' => $file->id]) }}', @js($file->file_name))"
                                class="flex items-center text-xs font-semibold text-blue-600 hover:underline mb-1" title="{{ $file->file_name }}">
                                <i class="fas fa-paperclip mr-2 text-gray-400"></i>{{ \Illuminate\Support\Str::limit($file->file_name, 40) }}
                            </a>
                        @endforeach
                        @if($hdmbFiles->isEmpty() && $pnlFiles->isEmpty())
                            <span class="text-xs text-red-500 italic"><i class="fas fa-times mr-1"></i>Sales chưa đính kèm HĐMB</span>
                        @endif
                    </div>

                    <!-- UNC thanh toán từ khách -->
                    <div class="p-3 bg-gray-50 rounded-lg border border-gray-100">
                        <div class="text-xs font-bold text-gray-500 mb-2 uppercase">2. Ủy nhiệm chi (UNC) thanh toán</div>
                        @forelse($uncFiles as $file)
                            <a href="{{ asset('storage/' . $file->attachment_path) }}" target="_blank"
                               class="flex items-center text-xs font-semibold text-emerald-600 hover:underline mb-1">
                                <i class="fas fa-file-invoice-dollar mr-2 text-gray-400"></i>Đợt {{ $file->schedule->milestone_name ?? 'N/A' }}
                            </a>
                        @empty
                            <span class="text-xs text-amber-600 italic"><i class="fas fa-info-circle mr-1"></i>Chưa có UNC ghi nhận</span>
                        @endforelse
                    </div>

                    <!-- E-licenses từ nhà cung cấp -->
                    <div class="p-3 bg-gray-50 rounded-lg border border-gray-100">
                        <div class="text-xs font-bold text-gray-500 mb-2 uppercase">3. E-License từ PO (Cho hàng license)</div>
                        @forelse($licenseFiles as $lic)
                            <a href="javascript:void(0)" onclick="openFilePreviewModal('{{ $lic['preview_url'] }}', '{{ $lic['file_name'] }}')" 
                               class="flex items-center text-xs font-semibold text-purple-600 hover:underline mb-1.5"
                               title="{{ $lic['product_name'] }}">
                                <i class="fas fa-key mr-2 text-gray-400"></i>{{ \Illuminate\Support\Str::limit($lic['file_name'], 25) }} 
                                <span class="text-[9px] text-gray-400 ml-1">({{ $lic['po_code'] }})</span>
                            </a>
                        @empty
                            <span class="text-xs text-gray-400 italic">Đơn hàng không có E-license</span>
                        @endforelse
                    </div>
                </div>
            </div>

            <!-- Email gửi khách nhận hóa đơn -->
            @if($invoiceRequest->status === 'official_issued')
                <div class="bg-white rounded-xl border border-gray-150 p-6 shadow-sm bg-indigo-50/50">
                    <h3 class="text-sm font-bold text-indigo-900 border-b border-indigo-100 pb-3 uppercase tracking-wider flex items-center gap-2 mb-4">
                        <i class="fas fa-envelope text-indigo-500"></i> Gửi hóa đơn qua Email
                    </h3>
                    <p class="text-xs text-gray-600 mb-4">Gửi email thông báo đính kèm hóa đơn chính thức và tài liệu bàn giao đến khách hàng.</p>
                    
                    <form action="{{ route('sales.email', $sale->id) }}" method="POST" class="space-y-3">
                        @csrf
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Email nhận:</label>
                            <input type="email" name="to_email" value="{{ $invoiceRequest->billing_email ?: $sale->customer->email }}" required
                                class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Đính kèm hóa đơn chính thức:</label>
                            @if($invoiceRequest->official_path)
                                <div class="text-xs font-semibold text-green-700 flex items-center gap-1.5 bg-green-50 p-1.5 rounded border border-green-200">
                                    <i class="fas fa-file-pdf"></i> {{ basename($invoiceRequest->official_path) }}
                                </div>
                            @else
                                <div class="text-xs font-semibold text-indigo-700 flex items-center gap-1.5 bg-indigo-50 p-1.5 rounded border border-indigo-200">
                                    <i class="fas fa-print"></i> Hóa đơn chính thức (Hệ thống)
                                </div>
                                <span class="text-[10px] text-gray-500 block mt-1 italic">* Khách hàng sẽ nhận email kèm liên kết đến bản in hóa đơn chính thức từ hệ thống.</span>
                            @endif
                        </div>
                        <button type="submit" class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded text-xs font-bold shadow transition-all flex items-center justify-center gap-1.5">
                            <i class="fas fa-paper-plane"></i> GỬI MAIL HÓA ĐƠN
                        </button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- Modal Ghi nhận đã xuất HĐ: bắt buộc Số HĐ & Ngày HĐ -->
@if($isAdminRole)
<div id="markInvoicedShowModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4" onclick="if (event.target === this) this.classList.add('hidden')">
    <div class="bg-white rounded-xl shadow-2xl max-w-md w-full">
        <div class="p-5 border-b border-gray-100 flex justify-between items-center bg-emerald-50 rounded-t-xl">
            <h3 class="text-base font-bold text-emerald-900"><i class="fas fa-file-signature mr-1.5"></i>Ghi nhận đã xuất hóa đơn</h3>
            <button type="button" onclick="document.getElementById('markInvoicedShowModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form action="{{ route('invoice-requests.mark-invoiced', $invoiceRequest->id) }}" method="POST" class="p-5 space-y-4">
            @csrf
            <input type="hidden" name="is_invoiced" value="1">
            <div>
                <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Số hóa đơn <span class="text-red-500">*</span></label>
                <input type="text" name="invoice_number" required maxlength="100" value="{{ old('invoice_number', $invoiceRequest->invoice_number) }}" placeholder="VD: 0001234"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Ngày hóa đơn <span class="text-red-500">*</span></label>
                <input type="date" name="invoice_date" required
                    value="{{ old('invoice_date', $invoiceRequest->invoiced_at?->format('Y-m-d') ?? $sale->invoice_date?->format('Y-m-d') ?? date('Y-m-d')) }}"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
            </div>
            <div class="flex gap-3 pt-2 border-t border-gray-100">
                <button type="button" onclick="document.getElementById('markInvoicedShowModal').classList.add('hidden')" class="flex-1 px-4 py-2 bg-gray-100 text-gray-700 font-bold rounded-lg hover:bg-gray-200 text-sm">HỦY</button>
                <button type="submit" class="flex-1 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-lg text-sm shadow">LƯU</button>
            </div>
        </form>
    </div>
</div>
@if($errors->has('invoice_number') || $errors->has('invoice_date'))
    <script>document.addEventListener('DOMContentLoaded', () => document.getElementById('markInvoicedShowModal').classList.remove('hidden'));</script>
@endif
@endif

<!-- Modal Actions -->
<div id="actionModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl max-w-md w-full">
        <!-- Draft Header -->
        <div id="modalHeaderDraft" class="hidden p-6 border-b border-gray-100 flex justify-between items-center bg-blue-50 rounded-t-xl">
            <h3 class="text-lg font-bold text-blue-900">Tải lên / Import lại hóa đơn nháp</h3>
            <button onclick="closeActionModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <!-- Official Header -->
        <div id="modalHeaderOfficial" class="hidden p-6 border-b border-gray-100 flex justify-between items-center bg-green-50 rounded-t-xl">
            <h3 class="text-lg font-bold text-green-900">Xác nhận xuất HĐ chính thức</h3>
            <button onclick="closeActionModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <!-- Reject Header -->
        <div id="modalHeaderReject" class="hidden p-6 border-b border-gray-100 flex justify-between items-center bg-red-50 rounded-t-xl">
            <h3 class="text-lg font-bold text-red-900">Báo Hóa đơn nháp chưa chính xác</h3>
            <button onclick="closeActionModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>

        <form id="actionForm" method="POST" enctype="multipart/form-data" class="p-6">
            @csrf
            
            <!-- Draft Form Content -->
            <div id="formContentDraft" class="hidden space-y-4">
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Số hóa đơn</label>
                    <input type="text" name="invoice_number" id="action_invoice_number"
                        value="{{ $invoiceRequest->invoice_number ?? '' }}"
                        placeholder="VD: 0001234"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Ngày xuất HĐ</label>
                        <input type="date" name="invoice_date" id="action_invoice_date"
                            value="{{ $sale->invoice_date ? $sale->invoice_date->format('Y-m-d') : date('Y-m-d') }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Hạn thanh toán</label>
                        <input type="date" name="payment_due_date" id="action_payment_due_date"
                            value="{{ $sale->payment_due_date ? $sale->payment_due_date->format('Y-m-d') : '' }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-2">Chọn file hóa đơn (PDF, PNG, JPG, DOCX) <span class="text-red-500">*</span></label>
                    <input type="file" name="draft_file" accept=".pdf,image/*,.doc,.docx" required
                        class="w-full border border-dashed border-gray-300 rounded-lg px-4 py-6 text-center cursor-pointer hover:bg-gray-50 transition-all">
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Ghi chú cho phiên bản này (Không bắt buộc)</label>
                    <input type="text" name="note" placeholder="VD: Đã điều chỉnh theo yêu cầu của Sales..." class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-blue-500 outline-none">
                </div>
            </div>

            <!-- Reject Form Content -->
            <div id="formContentReject" class="hidden space-y-4">
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Lý do phản hồi HĐ chưa chính xác <span class="text-red-500">*</span></label>
                    <textarea name="reason" id="action_reason" rows="3" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-red-500 outline-none" placeholder="VD: Nhầm tên công ty thuế, sai đơn giá sản phẩm, hoặc thiếu thông tin..."></textarea>
                </div>
            </div>

            <div class="flex gap-3 mt-6 border-t border-gray-100 pt-4">
                <button type="button" onclick="closeActionModal()" class="flex-1 px-4 py-2 bg-gray-100 text-gray-700 font-bold rounded-lg hover:bg-gray-200 text-sm">HỦY</button>
                <button type="submit" id="submitActionBtn" class="flex-1 px-4 py-2 text-white font-bold rounded-lg text-sm shadow">XÁC NHẬN</button>
            </div>
        </form>
    </div>
</div>

<script>
const debtDays = parseInt("{{ $sale->customer->debt_days ?? 30 }}") || 30;

function openActionModal(action) {
    const modal = document.getElementById('actionModal');
    const form = document.getElementById('actionForm');
    const submitBtn = document.getElementById('submitActionBtn');
    
    const reason = document.getElementById('action_reason');
    if (reason) reason.required = false;
    
    // Hide all headers & contents
    document.getElementById('modalHeaderDraft').classList.add('hidden');
    if (document.getElementById('modalHeaderOfficial')) document.getElementById('modalHeaderOfficial').classList.add('hidden');
    document.getElementById('modalHeaderReject').classList.add('hidden');
    document.getElementById('formContentDraft').classList.add('hidden');
    if (document.getElementById('formContentOfficial')) document.getElementById('formContentOfficial').classList.add('hidden');
    document.getElementById('formContentReject').classList.add('hidden');
    
    if (action === 'draft') {
        document.getElementById('modalHeaderDraft').classList.remove('hidden');
        document.getElementById('formContentDraft').classList.remove('hidden');
        form.action = "{{ route('invoice-requests.issue-draft', $invoiceRequest->id) }}";
        submitBtn.className = "flex-1 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-lg text-sm shadow";
        submitBtn.innerText = "XÁC NHẬN IMPORT HÓA ĐƠN";
    } else if (action === 'reject') {
        document.getElementById('modalHeaderReject').classList.remove('hidden');
        document.getElementById('formContentReject').classList.remove('hidden');
        form.action = "{{ route('invoice-requests.reject', $invoiceRequest->id) }}";
        
        if (reason) reason.required = true;
        
        submitBtn.className = "flex-1 px-4 py-2 bg-red-600 hover:bg-red-700 text-white font-bold rounded-lg text-sm shadow";
        submitBtn.innerText = "GỬI BÁO SAI";
    }
    
    modal.classList.remove('hidden');
}

function closeActionModal() {
    document.getElementById('actionModal').classList.add('hidden');
}

function formatDate(date) {
    const d = new Date(date);
    let month = '' + (d.getMonth() + 1);
    let day = '' + d.getDate();
    const year = d.getFullYear();

    if (month.length < 2) month = '0' + month;
    if (day.length < 2) day = '0' + day;

    return [year, month, day].join('-');
}

function updatePaymentDueDate(invoiceDateStr) {
    if (!invoiceDateStr) return;
    const invoiceDate = new Date(invoiceDateStr);
    invoiceDate.setDate(invoiceDate.getDate() + debtDays);
    document.getElementById('action_payment_due_date').value = formatDate(invoiceDate);
}

document.addEventListener('DOMContentLoaded', function() {
    const dateInput = document.getElementById('action_invoice_date');
    if (dateInput) {
        dateInput.addEventListener('change', function() {
            updatePaymentDueDate(this.value);
        });
    }
});
</script>

<!-- Modal Chỉnh sửa Nội dung Hóa đơn & từng Part (STT 7) -->
<div id="editContentModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl max-w-5xl w-full transform transition-all overflow-hidden">
        <div class="p-6 border-b border-gray-100 flex justify-between items-center bg-indigo-50">
            <h3 class="text-lg font-bold text-indigo-900"><i class="fas fa-edit mr-2"></i>Chỉnh sửa Yêu cầu xuất hóa đơn</h3>
            <button onclick="closeEditContentModal()" class="text-gray-400 hover:text-gray-600 transition-colors">
                <i class="fas fa-times text-lg"></i>
            </button>
        </div>
        <form action="{{ route('invoice-requests.update-content', $invoiceRequest->id) }}" method="POST" class="p-6 overflow-y-auto max-h-[85vh] space-y-6">
            @csrf @method('PUT')

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Cột trái: Thông tin hóa đơn & Bên bán -->
                <div class="space-y-4">
                    <h4 class="text-xs font-bold text-indigo-700 uppercase tracking-wider border-b border-indigo-50 pb-1.5">
                        <i class="fas fa-file-contract mr-1.5"></i>Thông tin hóa đơn & Bên bán</h4>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Tên người bán (Sales P.I.C) <span class="text-red-500">*</span></label>
                        <input type="text" name="seller_name" value="{{ $invoiceRequest->seller_name }}" required
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Đơn vị bán hàng <span class="text-red-500">*</span></label>
                        <input type="text" name="seller_company" value="{{ $invoiceRequest->seller_company }}" required
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>

                    <!-- P.I.C Phụ & Phân chia Margin / Doanh số -->
                    <div class="p-3 bg-purple-50/70 border border-purple-200 rounded-lg space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-purple-900 uppercase tracking-wider flex items-center gap-1.5">
                                <i class="fas fa-user-friends text-purple-600"></i> P.I.C Phụ & Phân chia Margin
                            </span>
                            <span class="text-[10px] bg-purple-100 text-purple-800 font-semibold px-2 py-0.5 rounded-full">Kế toán & Admin</span>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">P.I.C phụ (Người hỗ trợ)</label>
                            <select name="secondary_user_id" id="edit_modal_secondary_user_id"
                                    onchange="toggleEditModalMarginSplit(this.value)"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none bg-white">
                                <option value="">-- Không có P.I.C phụ (Cá nhân 100%) --</option>
                                @foreach($salesUsers ?? [] as $su)
                                    @if($su->id !== ($sale->user_id ?? null))
                                        <option value="{{ $su->id }}" {{ ($invoiceRequest->secondary_user_id ?? $sale->secondary_user_id) == $su->id ? 'selected' : '' }}>
                                            {{ $su->name }} ({{ $su->email }})
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        </div>

                        <div id="edit_modal_margin_split_section" class="{{ ($invoiceRequest->secondary_user_id ?? $sale->secondary_user_id) ? '' : 'hidden' }} space-y-2 pt-2 border-t border-purple-100">
                            <label class="block text-xs font-bold text-gray-700">Tỷ lệ phân chia Margin / Doanh số:</label>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold text-blue-700 mb-1">
                                        P.I.C chính ({{ $sale->user->name ?? 'Người tạo' }}) %
                                    </label>
                                    <input type="number" min="0" max="100" step="1" name="primary_margin_percent" id="edit_modal_primary_percent"
                                           value="{{ (float)($invoiceRequest->primary_margin_percent ?? $sale->primary_margin_percent ?? 100) }}"
                                           oninput="syncEditModalSecondaryPercent(this.value)"
                                           class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs focus:ring-2 focus:ring-indigo-500 outline-none font-bold text-blue-700">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-purple-700 mb-1">
                                        P.I.C phụ %
                                    </label>
                                    <input type="number" min="0" max="100" step="1" name="secondary_margin_percent" id="edit_modal_secondary_percent"
                                           value="{{ (float)($invoiceRequest->secondary_margin_percent ?? $sale->secondary_margin_percent ?? 0) }}"
                                           oninput="syncEditModalPrimaryPercent(this.value)"
                                           class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs focus:ring-2 focus:ring-indigo-500 outline-none font-bold text-purple-700">
                                </div>
                            </div>
                            <div class="text-[11px] text-gray-500 italic">
                                * Tổng tỷ lệ 2 người luôn bằng 100% (ví dụ: 50% - 50%, 70% - 30%, hoặc 0% - 100%).
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Nội dung xuất hóa đơn (Thiết bị/Dịch vụ)</label>
                        <textarea name="invoice_content_note" rows="3"
                            placeholder="Chi tiết sản phẩm, nội dung đặc biệt khi xuất hóa đơn..."
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">{{ $invoiceRequest->invoice_content_note }}</textarea>
                    </div>
                </div>

                <!-- Cột phải: Thông tin giao hàng & Bên mua -->
                <div class="space-y-4">
                    <h4 class="text-xs font-bold text-indigo-700 uppercase tracking-wider border-b border-indigo-50 pb-1.5">
                        <i class="fas fa-shipping-fast mr-1.5"></i>Thông tin giao hàng & Bên mua</h4>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Tên Công ty/Cá nhân mua hàng <span class="text-red-500">*</span></label>
                        <input type="text" name="tax_name" value="{{ $invoiceRequest->tax_name }}" required
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Mã số thuế <span class="text-red-500">*</span></label>
                            <input type="text" name="tax_code" value="{{ $invoiceRequest->tax_code }}" required
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Email nhận HĐ</label>
                            <input type="email" name="billing_email" value="{{ $invoiceRequest->billing_email }}"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Địa chỉ xuất hóa đơn <span class="text-red-500">*</span></label>
                        <textarea name="tax_address" rows="2" required
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">{{ $invoiceRequest->tax_address }}</textarea>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Người nhận hàng</label>
                            <input type="text" name="delivery_contact" value="{{ $invoiceRequest->delivery_contact }}"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">SĐT nhận hàng</label>
                            <input type="text" name="delivery_phone" value="{{ $invoiceRequest->delivery_phone }}"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Địa chỉ giao nhận thực tế</label>
                        <textarea name="delivery_address" rows="2"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">{{ $invoiceRequest->delivery_address }}</textarea>
                    </div>
                </div>
            </div>

            <!-- Nội dung xuất HĐ chi tiết từng sản phẩm / Part (STT 7) -->
            <div class="mt-6 pt-4 border-t border-gray-100">
                <label class="block text-xs font-bold text-indigo-700 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                    <i class="fas fa-edit"></i> Nội dung xuất hóa đơn theo từng sản phẩm / Part (Tùy chỉnh nếu cần)
                </label>
                <div class="overflow-x-auto border border-gray-200 rounded-lg">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="bg-gray-50 text-gray-600 font-bold uppercase">
                            <tr>
                                <th class="p-2.5 w-12 text-center">STT</th>
                                <th class="p-2.5">Sản phẩm / Part Number</th>
                                <th class="p-2.5 w-24 text-right">Số lượng</th>
                                <th class="p-2.5">Nội dung xuất HĐ tùy chỉnh (cho Part này)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @foreach($sale->items as $idx => $sItem)
                                @php
                                    $pCode = $sItem->product->code ?? $sItem->product_name;
                                    $pName = $sItem->product->name ?? $sItem->product_name;
                                    $curCustom = $invoiceRequest->item_descriptions[$sItem->id] ?? $pName;
                                @endphp
                                <tr>
                                    <td class="p-2.5 text-center font-bold text-gray-500">{{ $idx + 1 }}</td>
                                    <td class="p-2.5">
                                        <div class="font-bold text-gray-800">{{ $pName }}</div>
                                        <div class="text-[11px] text-indigo-600 font-mono">PN: {{ $pCode }}</div>
                                    </td>
                                    <td class="p-2.5 text-right font-bold text-gray-800">{{ $sItem->quantity }}</td>
                                    <td class="p-2.5">
                                        <input type="text" name="item_descriptions[{{ $sItem->id }}]" value="{{ $curCustom }}"
                                            placeholder="Nhập tên/nội dung xuất HĐ thay thế cho part này..."
                                            class="w-full border border-gray-300 rounded px-2.5 py-1.5 text-xs focus:ring-2 focus:ring-indigo-500 outline-none">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Dòng dưới cùng: Điều khoản thanh toán & Ghi chú thêm -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-6 pt-4 border-t border-gray-100">
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Điều khoản thanh toán của đơn hàng</label>
                    <textarea name="payment_terms_note" rows="2"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">{{ $invoiceRequest->payment_terms_note }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Ghi chú thêm gửi kế toán</label>
                    <textarea name="note" rows="2" placeholder="Ghi chú thêm..."
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">{{ $invoiceRequest->note }}</textarea>
                </div>
            </div>

            <div class="flex justify-end gap-3 border-t border-gray-100 pt-4">
                <button type="button" onclick="closeEditContentModal()" class="px-4 py-2 bg-gray-100 text-gray-700 font-bold rounded-lg text-xs hover:bg-gray-200">HỦY</button>
                <button type="submit" class="px-4 py-2 bg-indigo-600 text-white font-bold rounded-lg text-xs hover:bg-indigo-700 shadow-md"><i class="fas fa-save mr-1"></i>LƯU THAY ĐỔI</button>
            </div>
        </form>
    </div>
</div>

@if(($invoiceRequest->is_invoiced || $invoiceRequest->status === 'official_issued') && !$invoiceRequest->export_id)
    <!-- Modal Tạo YC Xuất hàng cho đợt #{{ $invoiceRequest->id }} -->
    <div id="createExportModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl max-w-2xl w-full transform transition-all overflow-hidden flex flex-col max-h-[90vh]">
            <div class="p-5 border-b border-gray-100 flex justify-between items-center bg-teal-50">
                <h3 class="text-base font-bold text-teal-900 flex items-center gap-2">
                    <i class="fas fa-truck-loading text-teal-600"></i> Tạo yêu cầu xuất hàng (Đợt HĐ #{{ $invoiceRequest->id }})
                </h3>
                <button onclick="closeCreateExportModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <form action="{{ route('invoice-requests.notify-warehouse', $invoiceRequest->id) }}" method="POST" class="p-6 space-y-4 overflow-y-auto flex-1">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">Kho xuất hàng <span class="text-red-500">*</span></label>
                    @php
                        // Kho mặc định theo các dòng hàng của đợt HĐ này (cùng quy tắc với tab Kho & Giao nhận)
                        $reqSaleItemIds = collect($invoiceRequest->requested_items ?: [])->pluck('sale_item_id')->filter();
                        $reqItems = $reqSaleItemIds->isNotEmpty() ? $sale->items->whereIn('id', $reqSaleItemIds->all())->where('is_service', false) : null;
                        $defaultWhId = $sale->defaultExportWarehouseId($reqItems);
                    @endphp
                    <select name="warehouse_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-teal-500 outline-none">
                        @foreach($warehouses as $wh)
                            <option value="{{ $wh->id }}" {{ $defaultWhId == $wh->id ? 'selected' : '' }}>{{ $wh->name }} ({{ $wh->code }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5 flex items-center justify-between">
                        <span>Danh sách hàng hóa đồng bộ từ Hóa đơn</span>
                        <span class="text-[11px] font-normal text-teal-700 lowercase">(Bạn có thể điều chỉnh số lượng xuất kho nếu cần)</span>
                    </label>
                    <div class="border border-gray-200 rounded-lg overflow-hidden">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead class="bg-gray-50 text-gray-700 font-bold border-b border-gray-200">
                                <tr>
                                    <th class="p-2.5">Sản phẩm / Part Number</th>
                                    <th class="p-2.5 text-center w-28">SL trên HĐ</th>
                                    <th class="p-2.5 text-center w-36">SL Xuất kho</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-150 bg-white">
                                @php
                                    $physicalItems = [];
                                    if (!empty($invoiceRequest->requested_items) && is_array($invoiceRequest->requested_items)) {
                                        foreach ($invoiceRequest->requested_items as $rItem) {
                                            if (empty($rItem['is_service'])) {
                                                $physicalItems[] = $rItem;
                                            }
                                        }
                                    } else {
                                        foreach ($sale->items as $sItem) {
                                            if (!$sItem->is_service) {
                                                $physicalItems[] = [
                                                    'product_id' => $sItem->product_id,
                                                    'product_name' => $sItem->product_name ?: ($sItem->product->name ?? ''),
                                                    'quantity' => $sItem->quantity,
                                                ];
                                            }
                                        }
                                    }
                                @endphp
                                @forelse($physicalItems as $item)
                                    @php
                                        // Đợt HĐ lưu bản chụp lúc tạo: dòng đơn bán có thể được gắn mã hàng sau đó
                                        $pId = ($item['product_id'] ?? 0) ?: ($sale->items->firstWhere('id', $item['sale_item_id'] ?? 0)?->product_id ?? 0);
                                        $pName = $item['product_name'] ?? 'Sản phẩm';
                                        $pQty = (int)($item['quantity'] ?? 1);
                                    @endphp
                                    <tr class="hover:bg-gray-50">
                                        <td class="p-2.5">
                                            <div class="font-bold text-gray-900">{{ $pName }}</div>
                                        </td>
                                        <td class="p-2.5 text-center font-bold text-indigo-700">
                                            {{ $pQty }}
                                        </td>
                                        <td class="p-2.5 text-center">
                                            @if($pId)
                                                <input type="number" name="items[{{ $pId }}][quantity]" value="{{ $pQty }}" min="0" required
                                                       class="w-24 border border-gray-300 rounded px-2 py-1 text-center text-sm font-bold text-teal-800 focus:ring-2 focus:ring-teal-500 outline-none">
                                            @else
                                                <span class="text-[11px] text-amber-700 font-semibold" title="Sản phẩm trên đơn chưa liên kết mã hàng trong danh mục nên không xuất kho được">
                                                    <i class="fas fa-exclamation-triangle mr-0.5"></i> Chưa có mã hàng
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="p-4 text-center text-gray-500 italic">
                                            Đợt này không có sản phẩm vật lý nào cần xuất kho (toàn bộ là hàng dịch vụ).
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Ghi chú gửi bộ phận Kho</label>
                    <textarea name="note" rows="2" placeholder="Ghi chú thêm về quy cách đóng gói, địa điểm hoặc lưu ý giao hàng..."
                              class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-teal-500 outline-none">Xuất kho theo yêu cầu hóa đơn #{{ $invoiceRequest->id }} của đơn hàng {{ $sale->code }}</textarea>
                </div>

                <div class="flex gap-3 pt-3 border-t border-gray-100">
                    <button type="button" onclick="closeCreateExportModal()" class="flex-1 px-4 py-2 bg-gray-100 text-gray-700 font-bold rounded-lg hover:bg-gray-200 text-xs">HỦY</button>
                    <button type="submit" class="flex-1 px-4 py-2 bg-teal-600 text-white font-bold rounded-lg hover:bg-teal-700 text-xs shadow-md">
                        <i class="fas fa-check-circle mr-1"></i> XÁC NHẬN TẠO PHIẾU XUẤT
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

<script>
function copyInvoiceContent(button, textEl) {
    const text = textEl
        ? textEl.innerText.trim()
        : Array.from(document.querySelectorAll('.invoice-content-text')).map(el => el.innerText.trim()).join('\n');
    const done = () => {
        const old = button.innerHTML;
        button.innerHTML = '<i class="fas fa-check"></i>' + (textEl ? '' : ' Đã sao chép');
        setTimeout(() => { button.innerHTML = old; }, 1500);
    };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(done);
    } else {
        const ta = document.createElement('textarea');
        ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove(); done();
    }
}
function openCreateExportModal() {
    const modal = document.getElementById('createExportModal');
    if (modal) modal.classList.remove('hidden');
}
function closeCreateExportModal() {
    const modal = document.getElementById('createExportModal');
    if (modal) modal.classList.add('hidden');
}
function openEditContentModal() {
    document.getElementById('editContentModal').classList.remove('hidden');
}
function closeEditContentModal() {
    document.getElementById('editContentModal').classList.add('hidden');
}

function toggleEditModalMarginSplit(val) {
    const sec = document.getElementById('edit_modal_margin_split_section');
    if (!sec) return;
    if (val) {
        sec.classList.remove('hidden');
    } else {
        sec.classList.add('hidden');
        const pInput = document.getElementById('edit_modal_primary_percent');
        const sInput = document.getElementById('edit_modal_secondary_percent');
        if (pInput) pInput.value = 100;
        if (sInput) sInput.value = 0;
    }
}

function syncEditModalSecondaryPercent(val) {
    let p = parseFloat(val);
    if (isNaN(p)) p = 0;
    if (p < 0) p = 0;
    if (p > 100) p = 100;
    const sInput = document.getElementById('edit_modal_secondary_percent');
    if (sInput) sInput.value = Math.round((100 - p) * 100) / 100;
}

function syncEditModalPrimaryPercent(val) {
    let s = parseFloat(val);
    if (isNaN(s)) s = 0;
    if (s < 0) s = 0;
    if (s > 100) s = 100;
    const pInput = document.getElementById('edit_modal_primary_percent');
    if (pInput) pInput.value = Math.round((100 - s) * 100) / 100;
}

// Close on escape
window.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeActionModal();
        closeEditContentModal();
        closeCreateExportModal();
    }
});
</script>
@endsection
