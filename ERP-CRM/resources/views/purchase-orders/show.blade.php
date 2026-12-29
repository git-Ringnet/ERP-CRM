@extends('layouts.app')

@section('title', 'Chi tiết đơn mua hàng')
@section('page-title', 'Chi tiết đơn mua hàng: ' . $purchaseOrder->code)

@section('content')
    @php
        // Người chỉ có quyền xem (vd. Legal Team) không thấy các nút sửa dòng hàng
        $canEditItems = auth()->user()->can('update', $purchaseOrder);
        $canCorrectPrices = $canEditItems && $purchaseOrder->status !== 'cancelled' && $purchaseOrder->items->isNotEmpty() && auth()->user()->can('viewPrices', $purchaseOrder);
        // Calculate order duration and expected arrival
        $orderDate = $purchaseOrder->order_date;
        $daysElapsed = $orderDate->diffInDays(now());
        $weeksElapsed = floor($daysElapsed / 7);

        // Expected arrival: 4-6 weeks from order date
        $expectedMinDate = $orderDate->copy()->addWeeks(4);
        $expectedMaxDate = $orderDate->copy()->addWeeks(6);

        // Status indicators - ưu tiên expected_arrival_date từ tracking
        $deliveryDate = $purchaseOrder->expected_arrival_date ?? $purchaseOrder->expected_delivery;
        $isOverdue = $deliveryDate && now()->startOfDay()->gt($deliveryDate) && $purchaseOrder->status !== 'received' && $purchaseOrder->status !== 'cancelled';
        $isNearDelivery = $deliveryDate && now()->startOfDay()->diffInDays($deliveryDate, false) <= 7 && now()->startOfDay()->diffInDays($deliveryDate, false) >= 0 && $purchaseOrder->status !== 'received' && $purchaseOrder->status !== 'cancelled';
        $isLongWaiting = $daysElapsed > 42 && $purchaseOrder->status !== 'received' && $purchaseOrder->status !== 'cancelled'; // More than 6 weeks

        // Tiền tệ hiển thị: mặc định USD, PO trong nước định giá VND hiển thị VND
        $poCurrency = $purchaseOrder->currencyDisplay();
        $currency = $poCurrency['currency'];
        $isForeign = $poCurrency['is_foreign'];
        $rate = $poCurrency['rate'];
        $decimals = $poCurrency['decimals'];
        $symbol = $poCurrency['symbol'];
        $currencyCode = $poCurrency['code'];
    @endphp

    <div class="w-full space-y-6 pb-20 md:pb-0">
        <!-- Success Animation Overlay (hidden by default) -->
        <div id="approval-success" class="fixed inset-0 z-50 hidden items-center justify-center bg-black bg-opacity-50">
            <div class="bg-white rounded-2xl p-8 transform scale-0 transition-all duration-500 ease-out" id="success-card">
                <div class="text-center">
                    <div
                        class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4 animate-bounce">
                        <i class="fas fa-check text-green-600 text-4xl"></i>
                    </div>
                    <h3 class="text-2xl font-bold text-gray-800 mb-2">Duyệt thành công!</h3>
                    <p class="text-gray-600">Đơn hàng đã được duyệt</p>
                </div>
            </div>
        </div>

        <!-- Header Actions -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-gray-200">
            <a href="{{ \App\Helpers\ListUrl::previousOr('purchase-orders.index') }}" class="text-gray-600 hover:text-gray-800 font-semibold flex items-center text-sm">
                <i class="fas fa-arrow-left mr-2"></i> Quay lại
            </a>
            <div class="flex flex-wrap items-center gap-2">
                <!-- 1. Trạng thái nghiệp vụ (Workflow Actions - Prominent) -->
                @can('update', $purchaseOrder)
                    @if($purchaseOrder->canSubmitApproval())
                        <form action="{{ route('purchase-orders.submit-approval', $purchaseOrder) }}" method="POST" class="inline" id="submit-approval-form">
                            @csrf
                            <button type="submit" class="px-4 py-2 bg-orange-600 text-white text-sm font-bold rounded-lg hover:bg-orange-700 transition-all duration-200 transform hover:scale-105 flex items-center shadow-sm">
                                <i class="fas fa-paper-plane mr-2"></i> Gửi yêu cầu duyệt
                            </button>
                        </form>
                    @endif
                @endcan

                @can('approve', $purchaseOrder)
                    @if($purchaseOrder->canApproveOrReject())
                        <form action="{{ route('purchase-orders.approve', $purchaseOrder) }}" method="POST" class="inline" id="approve-form">
                            @csrf
                            <button type="submit" class="approve-btn px-4 py-2 bg-green-600 text-white text-sm font-bold rounded-lg hover:bg-green-700 transition-all duration-200 transform hover:scale-105 hover:shadow-lg flex items-center shadow-sm">
                                <i class="fas fa-check mr-2"></i> Xác nhận Đã đặt
                            </button>
                        </form>
                        <form action="{{ route('purchase-orders.reject', $purchaseOrder) }}" method="POST" class="inline" id="reject-form">
                            @csrf
                            <button type="submit" class="px-4 py-2 bg-red-600 text-white text-sm font-bold rounded-lg hover:bg-red-700 transition-all duration-200 transform hover:scale-105 flex items-center shadow-sm" onclick="return confirm('Từ chối đơn hàng này?')">
                                <i class="fas fa-times mr-2"></i> Từ chối
                            </button>
                        </form>
                    @endif
                @endcan

                @can('update', $purchaseOrder)
                    @if($purchaseOrder->canReturnToNeedsOrdering())
                        <form action="{{ route('purchase-orders.return-to-needs-ordering', $purchaseOrder) }}" method="POST" class="inline" id="return-needs-ordering-form">
                            @csrf
                            <input type="hidden" name="reason" id="return_needs_ordering_reason">
                            <button type="button"
                                onclick="const r = prompt('Trả PO này về Gom đơn (Cần đặt hàng)?\nPO sẽ bị hủy, các sản phẩm quay lại danh sách Gom đơn để PO team gom lại. KHÔNG trả về Sales.\n\nNhập lý do (có thể bỏ trống):', 'Tick nhầm SO / tạo nhầm PO'); if (r !== null) { document.getElementById('return_needs_ordering_reason').value = r; document.getElementById('return-needs-ordering-form').submit(); }"
                                class="px-4 py-2 bg-amber-500 text-white text-sm font-bold rounded-lg hover:bg-amber-600 transition-all duration-200 transform hover:scale-105 flex items-center shadow-sm"
                                title="Dùng khi PO team tick nhầm SO / tạo nhầm PO">
                                <i class="fas fa-undo-alt mr-2"></i> Trả về Gom đơn
                            </button>
                        </form>
                    @endif

                    @if($purchaseOrder->canShip())
                        <form action="{{ route('purchase-orders.ship', $purchaseOrder) }}" method="POST" class="inline" id="ship-form">
                            @csrf
                            <button type="submit" class="px-4 py-2 bg-purple-600 text-white text-sm font-bold rounded-lg hover:bg-purple-700 transition-all duration-200 transform hover:scale-105 flex items-center shadow-sm">
                                <i class="fas fa-truck-moving mr-2"></i> Chuyển sang Đang về
                            </button>
                        </form>
                    @endif

                    @if($purchaseOrder->holdReturnsToSales() && !$purchaseOrder->is_hold)
                        <div id="hold-form" class="inline">
                            <button type="button" onclick="document.getElementById('hold-revision-modal').classList.remove('hidden')"
                                class="px-4 py-2 bg-orange-500 text-white text-sm font-bold rounded-lg hover:bg-orange-600 transition-all duration-200 transform hover:scale-105 flex items-center shadow-sm"
                                title="Giữ PO và mã PO, trả yêu cầu đặt hàng về Sales chỉnh sửa">
                                <i class="fas fa-pause mr-2"></i> Hold
                            </button>
                        </div>
                        @include('purchase-orders.partials.hold-revision-modal')
                    @elseif($purchaseOrder->canToggleHold())
                        <form action="{{ route('purchase-orders.toggle-hold', $purchaseOrder) }}" method="POST" class="inline" id="hold-form">
                            @csrf
                            <input type="hidden" name="hold_reason" id="hold_reason_input">
                            @if($purchaseOrder->is_hold)
                                <button type="submit" class="px-4 py-2 bg-gray-600 text-white text-sm font-bold rounded-lg hover:bg-gray-700 transition-all duration-200 transform hover:scale-105 flex items-center shadow-sm">
                                    <i class="fas fa-play mr-2"></i> Gỡ Hold
                                </button>
                            @else
                                <button type="button" onclick="const reason = prompt('Nhập lý do Hold đơn hàng:'); if(reason !== null) { document.getElementById('hold_reason_input').value = reason; document.getElementById('hold-form').submit(); }"
                                    class="px-4 py-2 bg-orange-500 text-white text-sm font-bold rounded-lg hover:bg-orange-600 transition-all duration-200 transform hover:scale-105 flex items-center shadow-sm">
                                    <i class="fas fa-pause mr-2"></i> Hold
                                </button>
                            @endif
                        </form>
                    @endif

                    @if($purchaseOrder->canConfirmReceived())
                        <form action="{{ route('purchase-orders.confirm-received', $purchaseOrder) }}" method="POST" class="inline" id="confirm-received-form">
                            @csrf
                            <button type="submit" onclick="return confirm('Xác nhận nhận hàng cho tất cả sản phẩm đang ở trạng thái Đang về?')"
                                class="px-4 py-2 bg-green-600 text-white text-sm font-bold rounded-lg hover:bg-green-700 transition-all duration-200 transform hover:scale-105 flex items-center shadow-sm">
                                <i class="fas fa-box-open mr-2"></i> Xác nhận nhận hàng
                            </button>
                        </form>
                    @endif

                    @if($purchaseOrder->canReceiveAll())
                        <form action="{{ route('purchase-orders.receive-all', $purchaseOrder) }}" method="POST" class="inline" id="receive-all-form">
                            @csrf
                            <button type="submit" onclick="return confirm('Xác nhận Đã về (Nhận hết tất cả sản phẩm còn lại của PO này)?')"
                                class="px-4 py-2 bg-teal-600 text-white text-sm font-bold rounded-lg hover:bg-teal-700 transition-all duration-200 transform hover:scale-105 flex items-center shadow-sm">
                                <i class="fas fa-check-double mr-2"></i> Xác nhận Đã về (Nhận hết)
                            </button>
                        </form>
                    @endif
                @endcan

                <!-- 2. Nhóm tiện ích cơ bản (Utilities group) -->
                <div class="h-6 w-[1px] bg-gray-200 mx-1 hidden sm:block"></div>

                @can('update', $purchaseOrder)
                    @if($purchaseOrder->canEdit())
                        <a href="{{ route('purchase-orders.edit', $purchaseOrder) }}"
                            class="px-3 py-2 bg-white text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50 text-xs font-bold transition-all duration-200 flex items-center shadow-xs">
                            <i class="fas fa-edit mr-1 text-gray-400"></i> Sửa
                        </a>
                    @endif
                @endcan

                <a href="{{ route('purchase-orders.preview-html', $purchaseOrder) }}"
                    class="px-3 py-2 bg-white text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50 text-xs font-bold transition-all duration-200 flex items-center shadow-xs"
                    target="_blank">
                    <i class="fas fa-eye mr-1 text-gray-400"></i> Xem trước
                </a>

                <a href="{{ route('purchase-orders.export-single', $purchaseOrder) }}"
                    class="px-3 py-2 bg-white text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50 text-xs font-bold transition-all duration-200 flex items-center shadow-xs">
                    <i class="fas fa-file-excel mr-1 text-emerald-600"></i> Xuất Excel
                </a>

                @can('update', $purchaseOrder)
                    @if($purchaseOrder->canEdit())
                        <button type="button" onclick="document.getElementById('import-serial-file').click()"
                            class="px-3 py-2 bg-white text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50 text-xs font-bold transition-all duration-200 flex items-center shadow-xs">
                            <i class="fas fa-file-upload mr-1 text-purple-600"></i> Import Serial
                        </button>
                        <a href="{{ route('purchase-orders.import-serials-template') }}"
                            class="px-3 py-2 bg-white text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50 text-xs font-bold transition-all duration-200 flex items-center shadow-xs">
                            <i class="fas fa-file-download mr-1 text-amber-500"></i> Tải mẫu Serial
                        </a>
                        <form id="import-serial-form" action="{{ route('purchase-orders.import-serials', $purchaseOrder) }}" method="POST" enctype="multipart/form-data" class="hidden">
                            @csrf
                            <input type="file" id="import-serial-file" name="serial_file" accept=".xlsx,.xls,.csv" onchange="this.form.submit()">
                        </form>
                    @endif
                @endcan

                @if($purchaseOrder->supplier && auth()->user()->can('update', $purchaseOrder->supplier))
                    <a href="{{ route('suppliers.po-config', ['supplier' => $purchaseOrder->supplier_id, 'po' => $purchaseOrder->id]) }}"
                        class="px-3 py-2 bg-white text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50 text-xs font-bold transition-all duration-200 flex items-center shadow-xs"
                        title="Sửa chữ, điều khoản, thông tin trên mẫu PO của {{ $purchaseOrder->supplier->name }}">
                        <i class="fas fa-pen mr-1 text-gray-400"></i> Chỉnh mẫu PO
                    </a>
                @endif

                <!-- 3. Dropdown Thao tác nguy hiểm / Khác -->
                @php
                    $canCancelPo = $purchaseOrder->canBeCancelled() && !$purchaseOrder->holdReplacesCancel() && auth()->user()->can('update', $purchaseOrder);
                    $canDeletePo = auth()->user()->can('delete', $purchaseOrder);
                @endphp
                @if($canCancelPo || $canDeletePo)
                    <div class="relative inline-block text-left" id="more-actions-dropdown">
                        <button type="button" onclick="toggleMoreActionsDropdown()" class="p-2 bg-white text-gray-500 border border-gray-300 rounded-lg hover:bg-gray-50 transition-all duration-200 shadow-xs">
                            <i class="fas fa-ellipsis-v text-sm"></i>
                        </button>
                        <div id="more-actions-menu" class="hidden origin-top-right absolute right-0 mt-2 w-44 rounded-md shadow-lg bg-white ring-1 ring-black ring-opacity-5 z-50 border border-gray-150">
                            <div class="py-1" role="menu" aria-orientation="vertical">
                                @if($canCancelPo)
                                    <form action="{{ route('purchase-orders.cancel', $purchaseOrder) }}" method="POST" class="block" id="cancel-form">
                                        @csrf
                                        <input type="hidden" name="reason" value="">
                                        <button type="button" onclick="confirmCancelPo(this.parentElement)"
                                            class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 flex items-center transition-colors font-medium" role="menuitem">
                                            <i class="fas fa-ban mr-2 text-gray-400 text-xs"></i> Hủy đơn
                                        </button>
                                    </form>
                                @endif

                                @if($canDeletePo)
                                    <form action="{{ route('purchase-orders.destroy', $purchaseOrder) }}" method="POST" class="block" id="destroy-form">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button" onclick="confirmDelete(this.parentElement, 'đơn đặt hàng và toàn bộ dữ liệu liên quan (Nhập kho, Tồn kho, Xuất kho, Hóa đơn)')"
                                            class="w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50 flex items-center transition-colors font-semibold" role="menuitem">
                                            <i class="fas fa-trash mr-2 text-red-500 text-xs"></i> Xóa đơn
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <!-- Order Duration Status Alert -->
        <!-- Order Duration Status Alert -->
        @if($purchaseOrder->awaiting_so_link && $purchaseOrder->status !== 'cancelled')
        @php $poExportBlocked = $purchaseOrder->isExportBlocked(); @endphp
        <div class="mb-4 rounded-xl border-2 {{ $poExportBlocked ? 'border-red-300 bg-red-50' : 'border-emerald-300 bg-emerald-50' }} p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="text-sm">
                    <div class="font-bold {{ $poExportBlocked ? 'text-red-800' : 'text-emerald-800' }}">
                        <i class="fas {{ $poExportBlocked ? 'fa-ban' : 'fa-check-circle' }} mr-1"></i>
                        {{ $poExportBlocked ? 'PO đặt trước – ĐANG CHẶN XUẤT HÀNG' : 'PO đặt trước – đã đủ liên kết, được phép xuất hàng' }}
                    </div>
                    <div class="text-xs mt-1 {{ $poExportBlocked ? 'text-red-700' : 'text-emerald-700' }}">
                        @if(!$purchaseOrder->sale)
                            PO tạo khi chưa có SO/P&L. Hàng nhập từ PO này chỉ được xuất kho sau khi liên kết Đơn hàng bán có P&L đã duyệt.
                        @elseif($purchaseOrder->sale->pl_status !== 'approved')
                            Đã liên kết đơn {{ $purchaseOrder->sale->code }} nhưng P&L chưa được duyệt – chờ duyệt P&L để mở xuất hàng.
                        @else
                            Đã liên kết đơn {{ $purchaseOrder->sale->code }} (P&L đã duyệt).
                        @endif
                    </div>
                </div>
                @can('update', $purchaseOrder)
                    <form method="POST" action="{{ route('purchase-orders.link-sale', $purchaseOrder) }}" class="flex items-center gap-2">
                        @csrf
                        <select name="sale_id" id="linkSaleSelect" required class="border border-gray-300 rounded-lg px-2 py-1.5 text-sm min-w-[280px]">
                            <option value="">-- Chọn Đơn hàng bán để liên kết --</option>
                            @foreach(\App\Models\Sale::where('status', '!=', 'cancelled')->latest('id')->limit(300)->get(['id', 'code', 'customer_name', 'pl_status']) as $linkSale)
                                <option value="{{ $linkSale->id }}" {{ $purchaseOrder->sale_id == $linkSale->id ? 'selected' : '' }}>
                                    {{ $linkSale->code }} - {{ $linkSale->customer_name }}{{ $linkSale->pl_status === 'approved' ? ' (P&L đã duyệt)' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700">Liên kết SO</button>
                    </form>
                @endcan
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <!-- Days Since Order -->
            @if($purchaseOrder->status === 'received')
                @php
                    $daysToComplete = $purchaseOrder->actual_delivery ? $orderDate->diffInDays($purchaseOrder->actual_delivery) : $daysElapsed;
                    $weeksToComplete = floor($daysToComplete / 7);
                @endphp
                <div class="bg-white rounded-lg shadow p-4 border-l-4 border-green-500">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-green-100 text-green-600">
                            <i class="fas fa-check-double text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-500">Hoàn thành sau</p>
                            <p class="text-xl font-bold text-green-600">
                                {{ $daysToComplete }} ngày
                                <span class="text-sm font-normal text-gray-500">({{ $weeksToComplete }} tuần)</span>
                            </p>
                            <p class="text-xs text-gray-400">Từ {{ $orderDate->format('d/m/Y') }} đến {{ $purchaseOrder->actual_delivery->format('d/m/Y') }}</p>
                        </div>
                    </div>
                </div>
            @elseif($purchaseOrder->status === 'cancelled')
                <div class="bg-white rounded-lg shadow p-4 border-l-4 border-red-500">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-red-100 text-red-600">
                            <i class="fas fa-ban text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-500">Trạng thái đơn hàng</p>
                            <p class="text-xl font-bold text-red-600">Đã hủy đơn</p>
                            @if(!empty($purchaseOrder->revision_sale_order_request_ids))
                                <p class="text-xs text-orange-600">Đã trả về Sales chỉnh sửa – khi yêu cầu được duyệt lại sẽ vào Gom đơn để tạo PO mới</p>
                            @endif
                            <p class="text-xs text-gray-400">Đơn hàng không được xử lý</p>
                        </div>
                    </div>
                </div>
            @else
                <div
                    class="bg-white rounded-lg shadow p-4 {{ $isLongWaiting ? 'border-l-4 border-orange-500' : 'border-l-4 border-blue-500' }}">
                    <div class="flex items-center">
                        <div
                            class="p-3 rounded-full {{ $isLongWaiting ? 'bg-orange-100 text-orange-600' : 'bg-blue-100 text-blue-600' }}">
                            <i class="fas fa-clock text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-500">Đã đặt từ</p>
                            <p class="text-xl font-bold {{ $isLongWaiting ? 'text-orange-600' : 'text-gray-800' }}">
                                {{ $daysElapsed }} ngày
                                <span class="text-sm font-normal text-gray-500">({{ $weeksElapsed }} tuần)</span>
                            </p>
                            <p class="text-xs text-gray-400">{{ $orderDate->format('d/m/Y') }}</p>
                        </div>
                    </div>
                    @if($isLongWaiting)
                        <div class="mt-2 text-xs text-orange-600 bg-orange-50 rounded px-2 py-1">
                            <i class="fas fa-exclamation-triangle mr-1"></i> Đã đặt khá lâu, cần theo dõi!
                        </div>
                    @endif
                </div>
            @endif

            <!-- Expected Arrival -->
            @if($purchaseOrder->status === 'received')
                <div class="bg-white rounded-lg shadow p-4 border-l-4 border-green-500">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-green-100 text-green-600">
                            <i class="fas fa-box-open text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-500">Thực tế nhận hàng</p>
                            <p class="text-xl font-bold text-green-600">
                                {{ $purchaseOrder->actual_delivery->format('d/m/Y') }}
                            </p>
                            <p class="text-xs text-gray-400">Đã nhập kho hoàn tất</p>
                        </div>
                    </div>
                </div>
            @elseif($purchaseOrder->status === 'cancelled')
                <div class="bg-white rounded-lg shadow p-4 border-l-4 border-gray-300">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-gray-100 text-gray-500">
                            <i class="fas fa-times-circle text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-500">Ngày nhận hàng</p>
                            <p class="text-xl font-bold text-gray-500">-</p>
                            <p class="text-xs text-gray-400">Không nhận hàng</p>
                        </div>
                    </div>
                </div>
            @else
                @if($purchaseOrder->expected_arrival_date)
                <div
                    class="bg-white rounded-lg shadow p-4 {{ $isOverdue ? 'border-l-4 border-red-500' : ($isNearDelivery ? 'border-l-4 border-green-500' : 'border-l-4 border-gray-300') }}">
                    <div class="flex items-center">
                        <div
                            class="p-3 rounded-full {{ $isOverdue ? 'bg-red-100 text-red-600' : ($isNearDelivery ? 'bg-green-100 text-green-600' : 'bg-gray-100 text-gray-600') }}">
                            <i class="fas fa-truck text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-500">Dự kiến hàng về</p>
                            <p
                                class="text-xl font-bold {{ $isOverdue ? 'text-red-600' : ($isNearDelivery ? 'text-green-600' : 'text-gray-800') }}">
                                {{ \Carbon\Carbon::parse($deliveryDate)->format('d/m/Y') }}
                            </p>
                            <p class="text-[10px] text-gray-400">Từ theo dõi đơn hàng</p>
                            @if($isOverdue)
                                <p class="text-xs text-red-500">
                                    <i class="fas fa-exclamation-circle mr-1"></i> Đã quá hạn
                                    {{ now()->diffInDays($deliveryDate) }} ngày
                                </p>
                            @elseif($isNearDelivery)
                                <p class="text-xs text-green-500">
                                    <i class="fas fa-clock mr-1"></i> Còn
                                    {{ now()->diffInDays($deliveryDate, false) }} ngày
                                </p>
                            @endif
                        </div>
                    </div>
                    @if($isOverdue)
                        <div class="mt-2 text-xs text-red-600 bg-red-50 rounded px-2 py-1 animate-pulse">
                            <i class="fas fa-exclamation-triangle mr-1"></i> Hàng đã quá hạn giao!
                        </div>
                    @elseif($isNearDelivery)
                        <div class="mt-2 text-xs text-green-600 bg-green-50 rounded px-2 py-1">
                            <i class="fas fa-shipping-fast mr-1"></i> Sắp nhận hàng!
                        </div>
                    @endif
                </div>
                @else
                <div class="bg-white rounded-lg shadow p-4 border-l-4 border-gray-300">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-gray-100 text-gray-400">
                            <i class="fas fa-truck text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-500">Dự kiến hàng về</p>
                            <p class="text-xl font-bold text-gray-400">-</p>
                            <p class="text-xs text-gray-400">Chưa cập nhật theo dõi</p>
                        </div>
                    </div>
                </div>
                @endif
            @endif

            <!-- Order Value Summary -->
            <div class="bg-white rounded-lg shadow p-4 border-l-4 border-primary">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-primary/10 text-primary">
                        <i class="fas fa-file-invoice-dollar text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm text-gray-500">Tổng giá trị PO (chưa VAT)</p>
                        <p class="text-xl font-bold text-primary">
                            @php 
                                // total luôn lưu VND; total_foreign lưu theo ngoại tệ
                                $totalVal = $isForeign
                                    ? ($purchaseOrder->total_foreign ?? ($purchaseOrder->subtotal - $purchaseOrder->discount_amount + $purchaseOrder->shipping_cost + $purchaseOrder->other_cost))
                                    : $purchaseOrder->total;
                                $dispDecimals = (floor($totalVal) == $totalVal) ? 0 : 2;
                            @endphp
                            @if($isForeign)
                                {{ $symbol }}{{ number_format($totalVal, $dispDecimals, '.', ',') }}
                            @else
                                {{ number_format($totalVal, 0, '.', ',') }} đ
                            @endif
                        </p>

                        <p class="text-xs text-gray-400 mt-1">{{ $purchaseOrder->items->count() }} sản phẩm</p>
                    </div>
                </div>
            </div>
        </div>

        @php
            $linkedSales = collect();
            if ($purchaseOrder->sale) {
                $linkedSales->push($purchaseOrder->sale);
            }
            foreach ($purchaseOrder->items as $item) {
                if ($item->saleOrderRequestItem && $item->saleOrderRequestItem->saleOrderRequest && $item->saleOrderRequestItem->saleOrderRequest->sale) {
                    $linkedSales->push($item->saleOrderRequestItem->saleOrderRequest->sale);
                }
            }
            $linkedSales = $linkedSales->unique('id');
        @endphp

        @if($linkedSales->isNotEmpty())
            <div class="mb-6 p-4 bg-gray-50 border border-gray-200 rounded-xl">
                <h4 class="text-sm font-bold text-gray-800 mb-3 flex items-center">
                    <i class="fas fa-file-invoice-dollar text-primary mr-2"></i> Trạng thái thanh toán của Đơn bán (Sales) liên kết
                </h4>
                <div class="space-y-3">
                    @foreach($linkedSales as $sale)
                        @php
                            $payStatus = $sale->getPaymentConditionStatus();
                        @endphp
                        <div class="p-3 bg-white border border-gray-100 rounded-lg space-y-2">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-bold text-gray-900">
                                        Đơn bán: <a href="{{ route('sales.show', $sale->id) }}" target="_blank" class="text-blue-600 hover:underline font-bold">{{ $sale->code }}</a>
                                    </span>
                                    @if($sale->project)
                                        <a href="{{ route('projects.show', $sale->project->id) }}" target="_blank" class="rounded bg-purple-100 text-purple-800 px-2 py-0.5 text-xs font-semibold hover:underline">
                                            <i class="fas fa-project-diagram mr-1"></i>DA: {{ $sale->project->code }}
                                        </a>
                                    @endif
                                    @if($sale->is_license_vnet)<span class="rounded bg-indigo-100 px-2 py-1 text-xs font-semibold text-indigo-800">License VNET</span>@endif
                                    @if($sale->trade_up_matrix !== 'none')<span class="rounded bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">Trade up {{ $sale->trade_up_matrix === 'correct' ? 'đúng matrix' : 'không đúng matrix' }}</span>@endif
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-primary/10 text-primary">
                                        {{ $sale->customer_name }}
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-2 items-center">
                                    <span class="px-2 py-0.5 rounded text-xs font-bold {{ $payStatus['eligible_for_order'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                                        {{ $payStatus['eligible_for_order'] ? 'Đủ điều kiện đặt hàng' : 'Chưa đủ điều kiện đặt hàng' }}
                                    </span>
                                    @if($sale->is_payment_exception)
                                        <span class="px-2 py-0.5 rounded text-xs font-bold bg-blue-100 text-blue-700">
                                            <i class="fas fa-shield-alt"></i> BOD Exception
                                        </span>
                                    @endif
                                </div>
                            </div>

                            @if(($sale->project && ($sale->project->sn_numbers || $sale->project->note || $sale->project->special_request_note)) || $sale->note)
                            <div class="mt-2 pt-2 border-t border-gray-100 grid grid-cols-1 md:grid-cols-2 gap-2 text-xs">
                                @if($sale->project?->sn_numbers)
                                    <div class="bg-amber-50 p-2 rounded border border-amber-200">
                                        <span class="font-bold text-amber-900 block mb-0.5"><i class="fas fa-barcode text-amber-600"></i> S/N Trade Up Fortinet:</span>
                                        <span class="font-mono font-bold text-gray-900 bg-white px-1.5 py-0.5 rounded border border-amber-200 inline-block">{{ $sale->project->sn_numbers }}</span>
                                    </div>
                                @endif
                                @if($sale->project?->note)
                                    <div class="bg-yellow-50 p-2 rounded border border-yellow-200">
                                        <span class="font-bold text-yellow-900 block mb-0.5"><i class="fas fa-sticky-note text-yellow-600"></i> Ghi chú Dự án (Project Note):</span>
                                        <span class="text-gray-800 whitespace-pre-line">{{ $sale->project->note }}</span>
                                    </div>
                                @endif
                                @if($sale->project?->special_request_note)
                                    <div class="bg-blue-50 p-2 rounded border border-blue-200">
                                        <span class="font-bold text-blue-900 block mb-0.5"><i class="fas fa-flag text-blue-600"></i> Yêu cầu thêm từ Sales:</span>
                                        <span class="text-gray-800 whitespace-pre-line">{{ $sale->project->special_request_note }}</span>
                                    </div>
                                @endif
                                @if($sale->note)
                                    <div class="bg-emerald-50 p-2 rounded border border-emerald-200">
                                        <span class="font-bold text-emerald-900 block mb-0.5"><i class="fas fa-comment-dots text-emerald-600"></i> Ghi chú đơn bán (Sales Note):</span>
                                        <span class="text-gray-800 whitespace-pre-line">{{ $sale->note }}</span>
                                    </div>
                                @endif
                            </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Status Timeline -->
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center justify-between">
                @php
                    $statuses = [
                        'pending' => 'Chờ đặt', 
                        'approved' => 'Đã đặt', 
                        'shipping' => 'Đang về', 
                        'received' => 'Đã về – đủ hàng'
                    ];
                    $currentKey = 'pending';
                    if (in_array($purchaseOrder->status, ['draft', 'pending_approval'])) $currentKey = 'pending';
                    elseif ($purchaseOrder->status == 'approved') $currentKey = 'approved';
                    elseif (in_array($purchaseOrder->status, ['shipping', 'partial_received'])) $currentKey = 'shipping';
                    elseif ($purchaseOrder->status == 'received') $currentKey = 'received';
                    elseif ($purchaseOrder->status == 'cancelled') $currentKey = 'cancelled';
                    
                    $currentIndex = array_search($currentKey, array_keys($statuses));
                    if ($currentIndex === false) $currentIndex = -1;
                @endphp
                @foreach($statuses as $key => $label)
                    @php $index = array_search($key, array_keys($statuses)); @endphp
                    <div class="flex flex-col items-center {{ $index <= $currentIndex ? 'text-primary' : 'text-gray-400' }}">
                        <div
                            class="w-8 h-8 rounded-full flex items-center justify-center {{ $index <= $currentIndex ? ($purchaseOrder->is_hold && $index == $currentIndex ? 'bg-orange-500 text-white animate-pulse' : 'bg-primary text-white') : 'bg-gray-200' }}">
                            @if($index < $currentIndex)
                                <i class="fas fa-check text-sm"></i>
                            @else
                                {{ $index + 1 }}
                            @endif
                        </div>
                        <span class="text-xs mt-1">{{ $label }}</span>
                    </div>
                    @if(!$loop->last)
                        <div class="flex-1 h-1 {{ $index < $currentIndex ? 'bg-primary' : 'bg-gray-200' }} mx-2"></div>
                    @endif
                @endforeach
            </div>
            @if($purchaseOrder->is_hold)
                <div class="mt-3 bg-orange-50 border border-orange-200 rounded-lg p-3 flex items-center">
                    <i class="fas fa-pause-circle text-orange-500 text-lg mr-2"></i>
                    <div>
                        <span class="text-sm font-medium text-orange-800">HOLD</span>
                        @if($purchaseOrder->hold_reason)
                            <span class="text-sm text-orange-600 ml-2">Lý do: {{ $purchaseOrder->hold_reason }}</span>
                        @endif
                        @php $waitingRequests = app(\App\Services\PurchaseOrderHoldService::class)->waitingRequests($purchaseOrder); @endphp
                        @if($waitingRequests->isNotEmpty())
                            <span class="block text-sm text-orange-700 mt-1">
                                Đang chờ Sales sửa: {{ $waitingRequests->map(fn ($r) => $r->code . ' (' . ($r->sale?->code ?? 'N/A') . ')')->implode(', ') }}.
                                PO tự gỡ Hold khi yêu cầu được duyệt lại.
                            </span>
                        @endif
                    </div>
                </div>
            @endif
            @if($purchaseOrder->wasOrderedBeforeHold())
                <div class="mt-3 bg-blue-50 border border-blue-200 rounded-lg p-3 text-sm text-blue-800">
                    <i class="fas fa-info-circle mr-1"></i>PO này đã đặt với hãng trước khi Hold.
                    {{ $purchaseOrder->is_hold
                        ? 'Khi Sales sửa xong và được duyệt lại, cần báo hãng nội dung mới rồi xác nhận đặt lại.'
                        : 'Vui lòng báo hãng nội dung mới rồi bấm "Xác nhận Đã đặt".' }}
                </div>
            @endif
            @php
                $saleCancelWarning = $purchaseOrder->status !== 'cancelled'
                    ? \App\Services\SaleCancellationPurchaseGuard::warningForPurchaseOrder($purchaseOrder)
                    : null;
            @endphp
            @if($saleCancelWarning)
                <div class="mt-3 bg-red-50 border border-red-200 rounded-lg p-3 flex items-start">
                    <i class="fas fa-exclamation-triangle text-red-500 text-lg mr-2 mt-0.5"></i>
                    <div class="text-sm text-red-700">
                        <span class="font-semibold">Cảnh báo hủy đơn:</span> {{ $saleCancelWarning }}
                        @if(in_array($purchaseOrder->status, \App\Services\SaleCancellationPurchaseGuard::NOT_ORDERED_STATUSES, true))
                            <span class="block mt-1">PO chưa đặt với NCC nên tạm thời không xác nhận / duyệt được. Vui lòng bỏ các sản phẩm của đơn này khỏi PO hoặc chờ BOD xử lý.</span>
                        @else
                            <span class="block mt-1">Hàng về vẫn nhập kho được. Vui lòng liên hệ NCC nếu cần điều chỉnh đơn.</span>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <!-- Info Card -->
        <div class="bg-white rounded-lg shadow p-6">
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                <div>
                    <p class="text-sm text-gray-500">Mã PO</p>
                    <p class="font-semibold text-primary text-lg">{{ $purchaseOrder->code }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">CPQ đơn hàng</p>
                    <p class="font-medium text-gray-800 text-lg">{{ $purchaseOrder->cpq_number ?: '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Quote ID</p>
                    <p class="font-medium text-gray-800">{{ $purchaseOrder->quote_id ?: '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Tradeup ID</p>
                    <p class="font-medium text-gray-800">{{ $purchaseOrder->tradeup_id ?: '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Nhà cung cấp</p>
                    <p class="font-medium">{{ $purchaseOrder->supplier->name }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Ngày tạo</p>
                    <p class="font-medium">{{ $purchaseOrder->order_date->format('d/m/Y') }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Ngày giao dự kiến</p>
                    <p class="font-medium">
                        {{ $purchaseOrder->expected_delivery ? $purchaseOrder->expected_delivery->format('d/m/Y') : '-' }}
                    </p>
                </div>

            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div>
                    <p class="text-sm text-gray-500">Điều khoản thanh toán</p>
                    <p class="font-medium">{{ $purchaseOrder->payment_terms_label }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Địa chỉ giao hàng</p>
                    <p class="font-medium">{{ $purchaseOrder->delivery_address ?: '-' }}</p>
                </div>
                @if($purchaseOrder->actual_delivery)
                    <div>
                        <p class="text-sm text-gray-500">Ngày nhận hàng</p>
                        <p class="font-medium text-green-600">{{ $purchaseOrder->actual_delivery->format('d/m/Y') }}</p>
                    </div>
                @endif
            </div>

            @if($purchaseOrder->note)
            <div class="border-t border-gray-100 mt-6 pt-4">
                <p class="text-sm text-gray-500 font-medium mb-1">Ghi chú</p>
                <p class="text-sm text-gray-700 bg-gray-50 rounded-lg p-3 border border-gray-200 whitespace-pre-line">{{ $purchaseOrder->note }}</p>
            </div>
            @endif
        </div>

        <!-- Tracking Update Form (only show when PO is not cancelled) -->
        @if($purchaseOrder->status !== 'cancelled')
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b bg-gradient-to-r from-blue-50 to-indigo-50">
                <h3 class="font-semibold flex items-center">
                    <i class="fas fa-calendar-check mr-2 text-blue-600"></i>
                    Cập nhật theo dõi đơn hàng
                </h3>
                <p class="text-sm text-gray-500 mt-1">Cập nhật ngày dự kiến sẽ tự động thông báo cho Sales</p>
            </div>
            <form action="{{ route('purchase-orders.update-tracking', $purchaseOrder) }}" method="POST" class="p-6">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            <i class="fas fa-truck text-blue-500 mr-1"></i>Ngày dự kiến hàng về
                        </label>
                        <input type="date" name="expected_arrival_date" 
                            value="{{ $purchaseOrder->expected_arrival_date?->format('Y-m-d') }}"
                            {{ $purchaseOrder->status === 'received' ? 'disabled' : '' }}
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-blue-500 focus:border-blue-500 disabled:bg-gray-100 disabled:text-gray-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            <i class="fas fa-industry text-purple-500 mr-1"></i>Ngày hãng xuất sản phẩm
                        </label>
                        <input type="date" name="manufacturer_release_date" 
                            value="{{ $purchaseOrder->manufacturer_release_date?->format('Y-m-d') }}"
                            {{ $purchaseOrder->status === 'received' ? 'disabled' : '' }}
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-purple-500 focus:border-purple-500 disabled:bg-gray-100 disabled:text-gray-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            <i class="fas fa-calendar-alt text-green-500 mr-1"></i>Ngày giao hàng dự kiến
                        </label>
                        <input type="date" name="expected_delivery" 
                            value="{{ $purchaseOrder->expected_delivery?->format('Y-m-d') }}"
                            {{ $purchaseOrder->status === 'received' ? 'disabled' : '' }}
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-green-500 focus:border-green-500 disabled:bg-gray-100 disabled:text-gray-500">
                    </div>
                </div>
                @if($purchaseOrder->status !== 'received')
                <div class="mt-4 flex justify-end">
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors text-sm">
                        <i class="fas fa-save mr-1"></i> Lưu & Thông báo
                    </button>
                </div>
                @endif
            </form>
        </div>
        @endif

        <!-- Items -->
        @php
            // PO stores intermediate values (subtotal, etc.) in foreign currency (USD default). 
            $subtotalForeign = $purchaseOrder->subtotal;
            $subtotalVnd = round($subtotalForeign * $rate);

            $discountForeign = $purchaseOrder->discount_amount;
            $discountVnd = round($discountForeign * $rate);

            $shippingForeign = $purchaseOrder->shipping_cost;
            $shippingVnd = round($shippingForeign * $rate);

            $otherForeign = $purchaseOrder->other_cost;
            $otherVnd = round($otherForeign * $rate);

            $vatForeign = (float) $purchaseOrder->vat_amount;
            $vatVnd = round($vatForeign * $rate);

            $totalForeign = $purchaseOrder->total_foreign ?? round($subtotalForeign - $discountForeign + $shippingForeign + $otherForeign, 2); // chưa VAT
            if (!$isForeign) {
                $totalForeign = $purchaseOrder->total;
            }
            $totalVnd = $isForeign ? round($totalForeign * $rate) : $purchaseOrder->total;

            // Đối chiếu S/N theo cả PO: một dòng yêu cầu của Sales có thể gồm nhiều S/N
            // được PO Team tách thành nhiều dòng PO (mỗi dòng 1 S/N), nên không so từng
            // dòng PO với đúng một dòng yêu cầu.
            $snNormalize = fn ($s) => strtoupper(trim((string) $s));
            // Sales hay ghi kèm "S/N: ...", "..._EXP: 2027-01-31": chỉ lấy các chuỗi chữ-số dài (S/N thật)
            $snSplit = function ($raw) {
                preg_match_all('/[A-Z0-9]{8,}/', strtoupper((string) $raw), $m);
                return array_values(array_unique($m[0]));
            };
            // Đơn trade up: S/N Sales ghi trên dòng phần cứng là của thiết bị CŨ đổi lấy máy mới,
            // khác S/N máy mới trên PO là đúng -> không đối chiếu
            $snIsTradeUpOld = fn ($reqItem) => $reqItem
                && strtoupper((string) $reqItem->type) === 'HW'
                && ($reqItem->saleOrderRequest?->sale?->trade_up_matrix ?? 'none') !== 'none';
            $snRequests = collect();
            if ($purchaseOrder->sale && $purchaseOrder->sale->orderRequests) {
                $snRequests = $snRequests->merge($purchaseOrder->sale->orderRequests);
            }
            foreach ($purchaseOrder->items as $snPoItem) {
                if ($snPoItem->saleOrderRequestItem && $snPoItem->saleOrderRequestItem->saleOrderRequest) {
                    $snRequests->push($snPoItem->saleOrderRequestItem->saleOrderRequest);
                    $snSale = $snPoItem->saleOrderRequestItem->saleOrderRequest->sale;
                    if ($snSale && $snSale->orderRequests) {
                        $snRequests = $snRequests->merge($snSale->orderRequests);
                    }
                }
            }
            $snRequestedPool = [];
            foreach ($snRequests->filter()->unique('id') as $snReq) {
                foreach ($snReq->items->where('is_cancelled', false) as $snReqItem) {
                    if ($snIsTradeUpOld($snReqItem)) {
                        continue;
                    }
                    foreach ($snSplit($snReqItem->serial_number) as $sn) {
                        $snRequestedPool[$sn] = true;
                    }
                }
            }
            $snPoAll = [];
            foreach ($purchaseOrder->items as $snPoItem) {
                // PO đã hủy thì mọi dòng đều "cancelled": vẫn đối chiếu để xem lại lịch sử
                if ($snPoItem->status === 'cancelled' && $purchaseOrder->status !== 'cancelled') {
                    continue;
                }
                $decoded = json_decode((string) $snPoItem->serial_number, true);
                foreach ((is_array($decoded) ? $decoded : []) as $sn) {
                    $sn = $snNormalize($sn);
                    if ($sn !== '') {
                        $snPoAll[$sn] = true;
                    }
                }
            }
        @endphp
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b bg-gray-50 flex items-center justify-between gap-3">
                <h3 class="font-semibold">Chi tiết sản phẩm</h3>
                @if($canCorrectPrices)
                    <button type="button" onclick="togglePriceCorrection(true)" class="px-3 py-1.5 text-sm font-semibold text-amber-700 bg-amber-50 border border-amber-300 rounded-lg hover:bg-amber-100"
                        title="Dùng khi PO nhập sai loại tiền hoặc sai giá, kể cả PO đã nhận hàng">
                        <i class="fas fa-coins mr-1"></i> Sửa loại tiền & giá mua
                    </button>
                @endif
            </div>
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">#</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Sản phẩm</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Mã SO</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase whitespace-nowrap">SL</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase whitespace-nowrap">Giá nhập kho ({{ $isForeign ? $symbol : 'đ' }})</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase whitespace-nowrap">Giá mua thực tế ({{ $isForeign ? $symbol : 'đ' }})</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase whitespace-nowrap">VAT</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase whitespace-nowrap">Thành tiền ({{ $isForeign ? $symbol : 'đ' }})</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase w-24">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach($purchaseOrder->items as $index => $item)
                        <tr id="po-item-{{ $item->id }}" class="scroll-mt-24 transition-colors duration-700">
                            <td class="px-4 py-3">{{ $index + 1 }}</td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-900">{{ $item->product_name }}</div>
                                @if($item->unit)
                                    <div class="text-xs text-gray-400">ĐVT: {{ $item->unit }}</div>
                                @endif
                                @if($item->received_quantity > 0)
                                    <div class="text-[10px] text-green-600 font-medium">Đã nhận: {{ number_format($item->received_quantity) }}</div>
                                @endif
                                @include('purchase-orders.partials.request-info', ['reqItem' => $item->saleOrderRequestItem])
                                @include('purchase-orders.partials.request-link', ['requestItemOptions' => $requestItemOptions ?? collect()])
                                @if($item->serial_number)
                                    @php
                                        $serials = json_decode($item->serial_number, true);
                                        $serials = is_array($serials) ? array_values(array_filter(array_map(fn ($s) => trim((string) $s), $serials), 'strlen')) : [];
                                        $sCount = count($serials);
                                        $qQty = $item->quantity;

                                        // So sánh với S/N sales yêu cầu (sale_order_request_items.serial_number, phân tách bằng dấu phẩy)
                                        $normSn = $snNormalize;
                                        $requestedSerials = [];
                                        if ($item->saleOrderRequestItem && !empty($item->saleOrderRequestItem->serial_number) && !$snIsTradeUpOld($item->saleOrderRequestItem)) {
                                            $requestedSerials = array_values(array_unique($snSplit($item->saleOrderRequestItem->serial_number)));
                                        }
                                        $poSerialsNorm = array_map($normSn, $serials);
                                        // Dòng không liên kết yêu cầu chỉ được đối chiếu khi có S/N nằm trong yêu cầu
                                        // của Sales (tránh báo nhầm hàng Sales không ghi S/N)
                                        $lineInPool = !empty(array_filter($poSerialsNorm, fn ($sn) => isset($snRequestedPool[$sn])));
                                        $hasRequested = !empty($requestedSerials) || $lineInPool;
                                        // Thiếu: S/N của dòng yêu cầu liên kết mà không dòng nào trên PO có
                                        $missingSerials = array_values(array_filter($requestedSerials, fn ($sn) => !isset($snPoAll[$sn])));
                                        // Thừa: S/N không có trong bất kỳ yêu cầu đặt hàng nào của đơn bán
                                        $extraSerials = $hasRequested
                                            ? array_values(array_filter($poSerialsNorm, fn ($sn) => !isset($snRequestedPool[$sn]) && !in_array($sn, $requestedSerials, true)))
                                            : [];
                                        $isMismatch = $hasRequested && (!empty($missingSerials) || !empty($extraSerials));
                                    @endphp
                                    <div class="mt-1.5 p-2 rounded border text-[10px] {{ $isMismatch ? 'bg-red-50 text-red-700 border-red-200' : 'bg-purple-50 text-purple-700 border-purple-100' }}">
                                        <div class="font-bold mb-0.5 flex items-center justify-between gap-1">
                                            <span><i class="fas fa-barcode mr-1"></i> Số Serial đã nhập: {{ $sCount }}/{{ $qQty }}</span>
                                            <span class="flex items-center gap-1">
                                                @if($hasRequested)
                                                    @if($isMismatch)
                                                        <span class="text-[9px] font-extrabold text-red-800 bg-red-100 px-1.5 py-0.5 rounded"><i class="fas fa-exclamation-triangle mr-0.5"></i>Không khớp S/N Sales</span>
                                                    @else
                                                        <span class="text-[9px] font-extrabold text-emerald-800 bg-emerald-100 px-1.5 py-0.5 rounded"><i class="fas fa-check mr-0.5"></i>Khớp S/N Sales</span>
                                                    @endif
                                                @endif
                                                @if($sCount < $qQty)
                                                    <span class="text-[9px] font-extrabold text-amber-800 bg-amber-100 px-1.5 py-0.5 rounded">Đợt {{ $sCount }}/{{ $qQty }} (Còn {{ $qQty - $sCount }})</span>
                                                @elseif(!$isMismatch)
                                                    <span class="text-[9px] font-extrabold text-emerald-800 bg-emerald-100 px-1.5 py-0.5 rounded">Đã đủ 100%</span>
                                                @endif
                                            </span>
                                        </div>
                                        @if($sCount > 0)
                                            <div class="font-mono break-all leading-tight mt-1 text-purple-900">
                                                @foreach($serials as $sIdx => $sn)
                                                    @if(in_array($normSn($sn), $extraSerials, true))
                                                        <span class="bg-red-200 text-red-800 font-bold px-0.5 rounded" title="S/N này không có trong yêu cầu của Sales">{{ $sn }}</span>{{ $loop->last ? '' : ', ' }}
                                                    @else
                                                        <span>{{ $sn }}</span>{{ $loop->last ? '' : ', ' }}
                                                    @endif
                                                @endforeach
                                            </div>
                                        @endif
                                        @if($isMismatch)
                                            <div class="mt-1.5 pt-1.5 border-t border-red-200 space-y-0.5">
                                                @if(!empty($extraSerials))
                                                    <div><span class="font-bold">Không có trong yêu cầu Sales:</span> <span class="font-mono">{{ implode(', ', $extraSerials) }}</span></div>
                                                @endif
                                                @if(!empty($missingSerials))
                                                    <div><span class="font-bold">Sales yêu cầu nhưng chưa có:</span> <span class="font-mono">{{ implode(', ', $missingSerials) }}</span></div>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                @endif
                                @if($canEditItems && !in_array($purchaseOrder->status, ['received', 'cancelled']))
                                    <button type="button" 
                                        onclick="openManualSerialModal({{ $item->id }}, '{{ addslashes($item->product_name) }}', {{ $item->serial_number ?: '[]' }})" 
                                        class="mt-1 text-[10px] text-blue-600 hover:text-blue-800 font-bold flex items-center gap-1 transition-colors">
                                        <i class="fas fa-pen"></i> Nhập/Sửa Serial thủ công
                                    </button>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-sm">
                                @if($item->saleOrderRequestItem && $item->saleOrderRequestItem->saleOrderRequest && $item->saleOrderRequestItem->saleOrderRequest->sale)
                                    <a href="{{ route('sales.show', $item->saleOrderRequestItem->saleOrderRequest->sale->id) }}" class="text-blue-600 hover:underline font-medium">
                                        {{ $item->saleOrderRequestItem->saleOrderRequest->sale->code }}
                                    </a>
                                @else
                                    <span class="text-gray-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-medium">{{ number_format($item->quantity) }}</td>
                            <td class="px-4 py-3 text-right text-gray-500">
                                @php
                                    $listPrice = $item->warehouse_unit_price;
                                    $listSymbol = $isForeign ? $symbol : 'đ';
                                    if (!$listPrice || $listPrice == 0) {
                                        if ($item->saleOrderRequestItem && $item->saleOrderRequestItem->saleItem) {
                                            // Giá vốn dự kiến trên P&L luôn là USD
                                            $listPrice = $item->saleOrderRequestItem->saleItem->estimated_cost_usd;
                                            $listSymbol = '$';
                                        }
                                    }
                                @endphp
                                @if($listPrice && $listPrice > 0)
                                    {{ number_format($listPrice, (floor($listPrice) == $listPrice) ? 0 : 2) }} {{ $listSymbol }}
                                @else
                                    -
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end group">
                                    <input type="number" step="0.01" value="{{ floatval($item->unit_price) }}" 
                                        data-item-id="{{ $item->id }}"
                                        data-quantity="{{ $item->quantity }}"
                                        oninput="calculateItemTotal({{ $item->id }}, this.value, {{ $item->quantity }})"
                                        onchange="updateItemPrice({{ $item->id }}, this.value)"
                                        {{ ($purchaseOrder->status === 'cancelled' || !$canEditItems) ? 'readonly disabled' : '' }}
                                        class="w-36 text-right font-semibold text-blue-700 bg-transparent border-none focus:ring-1 focus:ring-blue-400 rounded px-1 transition-all">
                                    <span class="text-blue-700 ml-0.5">{{ $isForeign ? $symbol : 'đ' }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-center text-gray-600">{{ $item->vat_percent < 0 ? 'KCT' : (float) $item->vat_percent . '%' }}</td>
                            <td class="px-4 py-3 text-right font-bold text-gray-900">
                                <span id="item-total-{{ $item->id }}">{{ number_format($item->total, (floor($item->total) == $item->total) ? 0 : $decimals, '.', ',') }}</span> {{ $isForeign ? $symbol : 'đ' }}
                            </td>
                            <td class="px-2 py-3">
                                <div class="flex flex-col items-center space-y-1">
                                    {{-- Status Selector --}}
                                    <div class="relative inline-block w-24">
                                        <select onchange="updateItemStatus({{ $item->id }}, this.value)" 
                                            {{ ($item->status == 'received' || $purchaseOrder->status === 'cancelled' || !$canEditItems) ? 'disabled' : '' }}
                                            class="appearance-none w-full text-[9px] font-bold border-none rounded-full px-2 py-1 focus:ring-1 focus:ring-offset-1 transition-all {{ ($item->status == 'received' || $purchaseOrder->status === 'cancelled' || !$canEditItems) ? 'cursor-not-allowed opacity-80' : 'cursor-pointer' }}
                                            {{ $item->status == 'ordered' ? 'bg-gray-100 text-gray-600 focus:ring-gray-400' : '' }}
                                            {{ $item->status == 'shipping' ? 'bg-blue-100 text-blue-600 focus:ring-blue-400' : '' }}
                                            {{ $item->status == 'received' ? 'bg-green-100 text-green-600 focus:ring-green-400' : '' }}
                                            {{ $item->status == 'cancelled' ? 'bg-red-100 text-red-600 focus:ring-red-400' : '' }}">
                                            <option value="ordered" {{ $item->status == 'ordered' ? 'selected' : '' }}>Chờ hàng</option>
                                            <option value="shipping" {{ $item->status == 'shipping' ? 'selected' : '' }}>Đang về</option>
                                            <option value="received" {{ $item->status == 'received' ? 'selected' : '' }}>Đã về</option>
                                            <option value="cancelled" {{ $item->status == 'cancelled' ? 'selected' : '' }}>Hủy</option>
                                        </select>
                                    </div>

                                    {{-- License Upload & Link --}}
                                    <div class="flex flex-wrap items-center justify-center gap-1.5">
                                        @php
                                            $licenseFiles = [];
                                            if ($item->license_file) {
                                                $decoded = json_decode($item->license_file, true);
                                                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                                    $licenseFiles = $decoded;
                                                } else {
                                                    $licenseFiles = [$item->license_file];
                                                }
                                            }
                                        @endphp
                                        
                                        @foreach($licenseFiles as $index => $file)
                                            <div class="relative group inline-block">
                                                <a href="javascript:void(0)" onclick="openFilePreviewModal('{{ route('purchase-orders.items.preview-license', [$item->id, $index]) }}', '{{ basename($file) }}')" 
                                                    class="flex items-center justify-center w-5 h-5 bg-indigo-50 text-indigo-600 rounded hover:bg-indigo-100 transition-colors border border-indigo-100 shadow-sm cursor-pointer" 
                                                    title="Xem License {{ count($licenseFiles) > 1 ? $index + 1 : '' }} ({{ basename($file) }})">
                                                    <i class="fas fa-file-contract text-[10px]"></i>
                                                </a>
                                                @if($canEditItems && $purchaseOrder->status !== 'cancelled')
                                                <!-- Delete button on hover -->
                                                <button type="button" onclick="confirmDeleteLicenseFile({{ $item->id }}, {{ $index }}, '{{ basename($file) }}')" 
                                                    class="absolute -top-1.5 -right-1.5 hidden group-hover:flex items-center justify-center w-3.5 h-3.5 bg-red-500 text-white rounded-full hover:bg-red-600 transition-all border border-white text-[8px] font-black cursor-pointer shadow animate-fade-in" 
                                                    title="Xóa file này">
                                                    &times;
                                                </button>
                                                @endif
                                            </div>
                                        @endforeach
                                        
                                        @if($canEditItems && $purchaseOrder->status !== 'cancelled')
                                        <button type="button" onclick="document.getElementById('license-upload-{{ $item->id }}').click()"
                                            class="flex items-center gap-1 px-1.5 py-0.5 bg-teal-50 text-teal-600 rounded text-[9px] font-bold hover:bg-teal-100 transition-all border border-teal-100" title="Upload License (Có thể chọn nhiều file)">
                                            <i class="fas fa-upload"></i> Up
                                        </button>
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50">
                    @php 
                        $footerColspan = 7;
                    @endphp
                    <tr>
                        <td colspan="{{ $footerColspan }}" class="px-4 py-2 text-right text-gray-600">Tổng tiền hàng:</td>
                        <td class="px-4 py-2 text-right">
                            @if($isForeign)
                                <div class="font-bold text-gray-900">{{ $symbol }}{{ number_format($subtotalForeign, (floor($subtotalForeign) == $subtotalForeign) ? 0 : $decimals, '.', ',') }}</div>

                            @else
                                <div class="font-bold text-gray-900">{{ number_format($subtotalVnd, (floor($subtotalVnd) == $subtotalVnd) ? 0 : 2, '.', ',') }} đ</div>
                            @endif
                        </td>
                        <td></td>
                    </tr>
                    @if($purchaseOrder->discount_percent > 0)
                        <tr>
                            <td colspan="{{ $footerColspan }}" class="px-4 py-2 text-right text-gray-600">Chiết khấu
                                ({{ $purchaseOrder->discount_percent }}%):</td>
                            <td class="px-4 py-2 text-right text-red-600">
                                @if($isForeign)
                                    <div class="font-bold">-{{ $symbol }}{{ number_format($discountForeign, (floor($discountForeign) == $discountForeign) ? 0 : $decimals, '.', ',') }}</div>

                                @else
                                    <div class="font-bold">-{{ number_format($discountVnd) }} đ</div>
                                @endif
                            </td>
                            <td></td>
                        </tr>
                    @endif
                    @if($purchaseOrder->shipping_cost > 0)
                        <tr>
                            <td colspan="{{ $footerColspan }}" class="px-4 py-2 text-right text-gray-600">Phí vận chuyển:</td>
                            <td class="px-4 py-2 text-right">
                                @if($isForeign)
                                    <div class="font-bold text-gray-900">{{ $symbol }}{{ number_format($shippingForeign, (floor($shippingForeign) == $shippingForeign) ? 0 : $decimals, '.', ',') }}</div>

                                @else
                                    <div class="font-bold text-gray-900">{{ number_format($shippingVnd, (floor($shippingVnd) == $shippingVnd) ? 0 : 2, '.', ',') }} đ</div>
                                @endif
                            </td>
                            <td></td>
                        </tr>
                    @endif
                    @if($purchaseOrder->other_cost > 0)
                        <tr>
                            <td colspan="{{ $footerColspan }}" class="px-4 py-2 text-right text-gray-600">Chi phí khác:</td>
                            <td class="px-4 py-2 text-right">
                                @if($isForeign)
                                    <div class="font-bold text-gray-900">{{ $symbol }}{{ number_format($otherForeign, (floor($otherForeign) == $otherForeign) ? 0 : $decimals, '.', ',') }}</div>

                                @else
                                    <div class="font-bold text-gray-900">{{ number_format($otherVnd, (floor($otherVnd) == $otherVnd) ? 0 : 2, '.', ',') }} đ</div>
                                @endif
                            </td>
                            <td></td>
                        </tr>
                    @endif
                    <tr class="border-t bg-gray-100">
                        <td colspan="{{ $footerColspan }}" class="px-4 py-3 text-right text-lg font-bold text-gray-800">Tổng cộng (chưa VAT):</td>
                        <td class="px-4 py-3 text-right text-primary whitespace-nowrap">
                            @if($isForeign)
                                <div class="text-lg font-bold">{{ $symbol }}{{ number_format($totalForeign, (floor($totalForeign) == $totalForeign) ? 0 : $decimals, '.', ',') }}</div>

                            @else
                                <div class="text-lg font-bold text-primary">{{ number_format($totalVnd, (floor($totalVnd) == $totalVnd) ? 0 : 2, '.', ',') }} đ</div>
                            @endif
                        </td>
                        <td></td>
                    </tr>
                    @php
                        $moneyWithSymbol = fn ($v) => $isForeign
                            ? $symbol . number_format($v, floor($v) == $v ? 0 : $decimals, '.', ',')
                            : number_format($v, floor($v) == $v ? 0 : 2, '.', ',') . ' đ';
                    @endphp
                    <tr>
                        <td colspan="{{ $footerColspan }}" class="px-4 py-2 text-right text-gray-600">Thuế VAT:</td>
                        <td class="px-4 py-2 text-right font-bold text-gray-900">{{ $moneyWithSymbol($vatForeign) }}</td>
                        <td></td>
                    </tr>
                    <tr class="border-t bg-gray-100">
                        <td colspan="{{ $footerColspan }}" class="px-4 py-3 text-right text-lg font-bold text-gray-800">Tổng cộng (gồm VAT):</td>
                        <td class="px-4 py-3 text-right text-lg font-bold text-gray-900 whitespace-nowrap">{{ $moneyWithSymbol($purchaseOrder->totalWithVat()) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>


        {{-- Yêu cầu đặt hàng từ Sales --}}
        @php
            $orderRequests = collect();
            if ($purchaseOrder->sale && $purchaseOrder->sale->orderRequests) {
                $orderRequests = $orderRequests->merge($purchaseOrder->sale->orderRequests);
            }
            foreach ($purchaseOrder->items as $item) {
                if ($item->saleOrderRequestItem && $item->saleOrderRequestItem->saleOrderRequest) {
                    $orderRequests->push($item->saleOrderRequestItem->saleOrderRequest);
                }
            }
            $orderRequests = $orderRequests->unique('id');
        @endphp

        @if($orderRequests->count() > 0)
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b bg-gradient-to-r from-teal-50 to-cyan-50">
                <h3 class="font-semibold flex items-center">
                    <i class="fas fa-clipboard-list mr-2 text-teal-600"></i>
                    Yêu cầu đặt hàng từ Sales
                    <span class="ml-2 text-sm font-normal text-teal-600">
                        ({{ $purchaseOrder->linked_so_codes }})
                    </span>
                </h3>
            </div>
            @foreach($orderRequests as $req)
            <div class="p-4 {{ !$loop->last ? 'border-b' : '' }}">
                <div class="flex items-center gap-3 mb-3">
                    <span class="px-2 py-1 text-xs font-bold rounded bg-teal-100 text-teal-800">{{ $req->code }}</span>
                    @if($req->sale)
                        <span class="text-sm font-semibold text-gray-700">
                            SO: <a href="{{ route('sales.show', $req->sale_id) }}" target="_blank" class="text-teal-600 hover:underline">{{ $req->sale->code }}</a>
                        </span>
                    @endif
                    <span class="text-sm text-gray-600">
                        <i class="fas fa-user text-gray-400 mr-1"></i>{{ $req->creator->name ?? 'N/A' }}
                    </span>
                    <span class="text-xs text-gray-400">
                        <i class="fas fa-clock mr-1"></i>{{ $req->created_at->format('d/m/Y H:i') }}
                    </span>
                </div>

                {{-- Items --}}
                <div class="overflow-x-auto border border-gray-200 rounded-lg">
                    <table class="w-full text-xs">
                        <thead class="bg-yellow-200">
                            <tr class="border-b border-gray-300">
                                <th rowspan="2" class="px-2 py-1.5 text-left font-bold text-gray-800 border-r border-gray-300 align-middle">Vendor</th>
                                <th rowspan="2" class="px-2 py-1.5 text-left font-bold text-gray-800 border-r border-gray-300 align-middle">Type</th>
                                <th rowspan="2" class="px-2 py-1.5 text-left font-bold text-gray-800 border-r border-gray-300 align-middle">Part Number</th>
                                <th rowspan="2" class="px-2 py-1.5 text-left font-bold text-gray-800 border-r border-gray-300 align-middle">SN</th>
                                <th rowspan="2" class="px-2 py-1.5 text-left font-bold text-gray-800 border-r border-gray-300 align-middle">Exp date</th>
                                <th rowspan="2" class="px-2 py-1.5 text-left font-bold text-gray-800 border-r border-gray-300 align-middle">SI Name</th>
                                <th colspan="2" class="px-2 py-1.5 text-center font-bold text-gray-800 border-b border-gray-300">Thông tin CQ</th>
                            </tr>
                            <tr class="border-b border-gray-300">
                                <th class="px-2 py-1.5 text-center font-bold text-gray-800 border-r border-gray-300">EU Name - MST</th>
                                <th class="px-2 py-1.5 text-center font-bold text-gray-800">Address</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($req->items as $item)
                            <tr class="hover:bg-gray-50">
                                <td class="px-2 py-1.5 font-medium">{{ $item->vendor }}</td>
                                <td class="px-2 py-1.5"><span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-bold">{{ $item->type }}</span></td>
                                <td class="px-2 py-1.5 font-medium text-teal-700">{{ $item->part_number }}</td>
                                <td class="px-2 py-1.5 text-gray-600">{{ $item->serial_number ?: '-' }}</td>
                                <td class="px-2 py-1.5 text-gray-600 whitespace-pre-line">{{ $item->exp_date_display ?: '-' }}</td>
                                <td class="px-2 py-1.5">{{ $item->si_name }}</td>
                                <td class="px-2 py-1.5">{{ $item->eu_name_mst }}</td>
                                <td class="px-2 py-1.5 text-gray-600">{{ $item->address ?: '-' }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Note --}}
                @if($req->note)
                <div class="mt-2 bg-yellow-50 rounded-lg p-3 text-sm text-gray-700">
                    <i class="fas fa-sticky-note text-yellow-500 mr-1"></i>Note: {{ $req->note }}
                </div>
                @endif

                {{-- Attachments --}}
                @if($req->attachments->count() > 0)
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach($req->attachments as $att)
                    <a href="{{ route('sales.order-request.attachment.download', [$req->sale_id, $att->id]) }}" 
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 hover:bg-blue-50 rounded-lg text-xs text-gray-700 hover:text-blue-600 transition-colors">
                        <i class="{{ $att->file_icon }}"></i>
                        <span>{{ $att->file_name }}</span>
                        <span class="text-gray-400">({{ $att->file_size_formatted }})</span>
                    </a>
                    @endforeach
                </div>
                @endif
            </div>
            @endforeach
        </div>
        @endif

    </div>

    {{-- Hidden forms for License Upload --}}
    @foreach($purchaseOrder->items as $item)
        <form id="license-form-{{ $item->id }}" action="{{ route('purchase-orders.items.upload-license', $item) }}" 
            method="POST" enctype="multipart/form-data" style="display: none;">
            @csrf
            <input type="file" id="license-upload-{{ $item->id }}" name="license_files[]" multiple onchange="this.form.submit()">
        </form>
    @endforeach

    {{-- Hidden form for License Deletion --}}
    <form id="delete-license-form" action="" method="POST" style="display: none;">
        @csrf
        <input type="hidden" name="file_index" id="delete-license-file-index">
    </form>

    @if($canCorrectPrices)
        @include('purchase-orders.partials.price-correction-modal')
    @endif

    {{-- Manual Serial Input Modal --}}
    <div id="manual-serial-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black bg-opacity-50">
        <div class="bg-white rounded-xl shadow-xl border border-gray-200 w-full max-w-lg overflow-hidden transform scale-95 transition-all duration-300">
            <div class="px-5 py-4 border-b border-gray-100 bg-gray-50 flex justify-between items-center">
                <h3 class="text-md font-bold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-barcode text-purple-600"></i> Nhập/Sửa Serial thủ công
                </h3>
                <button type="button" onclick="closeManualSerialModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>
            <form id="manual-serial-form" action="" method="POST" class="p-6 space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Tên sản phẩm</label>
                    <div id="modal-product-name" class="text-sm font-bold text-gray-800 bg-gray-50 p-2.5 rounded-lg border border-gray-200"></div>
                </div>
                <div>
                    <label for="manual_serials_input" class="block text-xs font-semibold text-gray-500 uppercase mb-1">Nhập danh sách Serial <span class="font-normal normal-case text-gray-400">(không bắt buộc)</span></label>
                    <textarea id="manual_serials_input" name="serials" rows="6" placeholder="Mỗi dòng là 1 serial hoặc cách nhau bằng dấu phẩy..." class="w-full border-gray-200 rounded-lg text-sm font-mono focus:border-purple-500 focus:ring-purple-500"></textarea>
                    <p class="text-xs text-purple-800 bg-purple-50 p-2.5 rounded-lg border border-purple-100 mt-1.5">
                        <i class="fas fa-info-circle mr-1 text-purple-600"></i> <strong>Nhập/Khớp Serial linh hoạt theo từng đợt:</strong> Hệ thống cho phép nhập trước số Serial tương ứng với từng đợt hàng về. Không bắt buộc phải nhập đủ 100% số lượng cùng lúc. Các Serial đã xuất/nhập kho thực tế sẽ luôn được bảo toàn.
                        <br><i class="fas fa-box-open mr-1 text-purple-600"></i> <strong>Phụ kiện / hàng không có S/N:</strong> không cần nhập serial, vẫn nhận hàng và nhập kho bình thường (hệ thống tự tạo mã theo số lượng).
                    </p>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeManualSerialModal()" class="px-4 py-2 border border-gray-200 rounded-lg text-sm text-gray-600 hover:bg-gray-50 transition-colors font-medium">Hủy bỏ</button>
                    <button type="submit" class="px-5 py-2 bg-purple-600 text-white rounded-lg text-sm font-bold hover:bg-purple-700 transition-colors shadow-sm">Lưu cập nhật</button>
                </div>
            </form>
        </div>
    </div>

    @push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var linkSaleEl = document.getElementById('linkSaleSelect');
    if (linkSaleEl) {
        new TomSelect('#linkSaleSelect', {
            placeholder: '-- Tìm kiếm SO liên kết --',
            allowEmptyOption: true,
            maxOptions: 300
        });
    }
});
</script>
        <script>
            // Check if coming from a successful approval
            @if(session('success') && str_contains(session('success'), 'duyệt'))
                // Show success animation
                const overlay = document.getElementById('approval-success');
                const card = document.getElementById('success-card');

                overlay.classList.remove('hidden');
                overlay.classList.add('flex');

                setTimeout(() => {
                    card.classList.remove('scale-0');
                    card.classList.add('scale-100');
                }, 100);

                setTimeout(() => {
                    card.classList.remove('scale-100');
                    card.classList.add('scale-0');
                    setTimeout(() => {
                        overlay.classList.add('hidden');
                        overlay.classList.remove('flex');
                    }, 500);
                }, 2000);
            @endif

            // Toggle More Actions Dropdown
            function toggleMoreActionsDropdown() {
                const menu = document.getElementById('more-actions-menu');
                if (menu) {
                    menu.classList.toggle('hidden');
                }
            }

            // Close dropdown when clicking outside
            window.addEventListener('click', function(e) {
                const dropdown = document.getElementById('more-actions-dropdown');
                const menu = document.getElementById('more-actions-menu');
                if (dropdown && !dropdown.contains(e.target) && menu) {
                    menu.classList.add('hidden');
                }
            });

            // Manual Serial Modal functions
            function openManualSerialModal(itemId, productName, currentSerials) {
                const modal = document.getElementById('manual-serial-modal');
                const card = modal.querySelector('.bg-white');
                const form = document.getElementById('manual-serial-form');
                const nameDiv = document.getElementById('modal-product-name');
                const textarea = document.getElementById('manual_serials_input');

                nameDiv.textContent = productName;
                textarea.value = Array.isArray(currentSerials) ? currentSerials.join('\n') : '';
                form.action = `/purchase-orders/items/${itemId}/update-serials-manual`;

                modal.classList.remove('hidden');
                modal.classList.add('flex');
                setTimeout(() => {
                    card.classList.remove('scale-95');
                    card.classList.add('scale-100');
                }, 50);
            }

            function closeManualSerialModal() {
                const modal = document.getElementById('manual-serial-modal');
                const card = modal.querySelector('.bg-white');

                card.classList.remove('scale-100');
                card.classList.add('scale-95');
                setTimeout(() => {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                }, 150);
            }

            // Add click animation to approve form
            const approveForm = document.getElementById('approve-form');
            if (approveForm) {
                approveForm.addEventListener('submit', function (e) {
                    const btn = this.querySelector('.approve-btn');
                    if (btn) {
                        btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Đang xử lý...';
                        // Disable after a tiny delay to ensure form submits
                        setTimeout(() => btn.disabled = true, 50);
                    }
                });
            }

            // Close overlay on click
            document.getElementById('approval-success')?.addEventListener('click', function () {
                const card = document.getElementById('success-card');
                card.classList.remove('scale-100');
                card.classList.add('scale-0');
                setTimeout(() => {
                    this.classList.add('hidden');
                    this.classList.remove('flex');
                }, 500);
            });
            
            // Tính toán real-time Thành tiền (USD) khi nhập Giá mua thực tế
            function calculateItemTotal(itemId, unitPrice, quantity) {
                const price = parseFloat(unitPrice) || 0;
                const qty = parseFloat(quantity) || 0;
                const total = price * qty;
                
                const totalElement = document.getElementById(`item-total-${itemId}`);
                if (totalElement) {
                    const hasDecimals = total % 1 !== 0;
                    totalElement.textContent = total.toLocaleString('en-US', {
                        minimumFractionDigits: hasDecimals ? 2 : 0,
                        maximumFractionDigits: hasDecimals ? 2 : 0
                    });
                }
            }
            
            function updateItemPrice(itemId, price) {
                fetch(`/purchase-orders/items/${itemId}/update-price`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ unit_price: parseFloat(price) })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        if (window.Toast) {
                            Toast.fire({ icon: 'success', title: 'Đã cập nhật giá mua' });
                        }
                        location.reload();
                    }
                })
                .catch(error => console.error('Error:', error));
            }
            function updateItemStatus(itemId, status) {
                // Nếu cancel → xác nhận trước
                if (status === 'cancelled') {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            title: 'Hủy sản phẩm',
                            text: 'Sản phẩm sẽ bị xóa khỏi PO và trả về Gom đơn cần đặt. Tiếp tục?',
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#ef4444',
                            cancelButtonColor: '#6b7280',
                            confirmButtonText: 'Xác nhận hủy',
                            cancelButtonText: 'Giữ lại',
                            reverseButtons: true
                        }).then((result) => {
                            if (result.isConfirmed) {
                                doUpdateItemStatus(itemId, status);
                            } else {
                                location.reload(); // Reload to reset dropdown
                            }
                        });
                    } else if (confirm('Sản phẩm sẽ bị xóa khỏi PO và trả về Gom đơn cần đặt. Tiếp tục?')) {
                        doUpdateItemStatus(itemId, status);
                    } else {
                        location.reload();
                    }
                    return;
                }
                doUpdateItemStatus(itemId, status);
            }

            function doUpdateItemStatus(itemId, status) {
                fetch(`/purchase-orders/items/${itemId}/update-status`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ status: status })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        if (data.po_status_updated) {
                            // PO status changed - reload to reflect
                            if (window.Toast) {
                                Toast.fire({ icon: 'success', title: data.message || 'Đã cập nhật!' });
                            }
                            setTimeout(() => location.reload(), 1000);
                        } else {
                            if (window.Toast) {
                                Toast.fire({ icon: 'success', title: data.message || 'Đã cập nhật trạng thái' });
                            }
                            // Reload for cancelled items since they get deleted
                            if (status === 'cancelled') {
                                setTimeout(() => location.reload(), 800);
                            }
                        }
                    } else {
                        // Bị từ chối: báo lý do rồi tải lại để ô chọn về đúng trạng thái thật
                        alert(data.message || 'Không thể cập nhật trạng thái.');
                        location.reload();
                    }
                })
                .catch(error => console.error('Error:', error));
            }

            function confirmDeleteLicenseFile(itemId, fileIndex, fileName) {
                const deleteUrl = `/purchase-orders/items/${itemId}/delete-license`;
                
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        title: 'Xác nhận xóa file?',
                        text: `Bạn có chắc chắn muốn xóa file license "${fileName}" không?`,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#ef4444',
                        cancelButtonColor: '#6b7280',
                        confirmButtonText: 'Đồng ý xóa!',
                        cancelButtonText: 'Hủy bỏ',
                        reverseButtons: true
                    }).then((result) => {
                        if (result.isConfirmed) {
                            const form = document.getElementById('delete-license-form');
                            form.action = deleteUrl;
                            document.getElementById('delete-license-file-index').value = fileIndex;
                            form.submit();
                        }
                    });
                } else {
                    if (confirm(`Bạn có chắc chắn muốn xóa file license "${fileName}" không?`)) {
                        const form = document.getElementById('delete-license-form');
                        form.action = deleteUrl;
                        document.getElementById('delete-license-file-index').value = fileIndex;
                        form.submit();
                    }
                }
            }

            function toggleMobileMoreMenu() {
                const menu = document.getElementById('mobile-more-menu');
                const card = menu.querySelector('.mobile-menu-card');
                if (menu.classList.contains('hidden')) {
                    menu.classList.remove('hidden');
                    setTimeout(() => {
                        menu.classList.remove('opacity-0');
                        card.classList.remove('translate-y-full');
                    }, 50);
                } else {
                    menu.classList.add('opacity-0');
                    card.classList.add('translate-y-full');
                    setTimeout(() => {
                        menu.classList.add('hidden');
                    }, 300);
                }
            }
        </script>
        <script>
            // Sau upload / xoá license: trang quay về đúng dòng sản phẩm (#po-item-...), làm nổi dòng đó
            // và hiện thông báo nhỏ tại chỗ để không phải cuộn lên đầu trang xem kết quả
            document.addEventListener('DOMContentLoaded', function () {
                if (!location.hash.startsWith('#po-item-')) return;
                const row = document.querySelector(location.hash);
                if (!row) return;
                row.scrollIntoView({ block: 'center' });
                row.classList.add('bg-emerald-50');
                setTimeout(() => row.classList.remove('bg-emerald-50'), 2500);

                const msg = @json(session('success') ?: session('error'));
                if (msg) {
                    const isError = @json((bool) session('error') && !session('success'));
                    const toast = document.createElement('div');
                    toast.className = 'fixed bottom-6 right-6 z-50 px-4 py-3 rounded-lg shadow-lg text-sm font-medium text-white '
                        + (isError ? 'bg-red-600' : 'bg-emerald-600');
                    toast.textContent = msg;
                    document.body.appendChild(toast);
                    setTimeout(() => toast.remove(), 4000);
                }
                // Bỏ hash để F5 không nhảy lại
                history.replaceState(null, '', location.pathname + location.search);
            });
        </script>
    @endpush

    <!-- Bottom Action Bar for Mobile/Tablet -->
    <div class="fixed bottom-0 left-0 right-0 z-40 bg-white/95 backdrop-blur-md border-t border-gray-100 px-4 py-3 shadow-[0_-8px_30px_rgb(0,0,0,0.08)] md:hidden flex items-center justify-between gap-3 rounded-t-2xl">
        <!-- Back button -->
        <a href="{{ \App\Helpers\ListUrl::previousOr('purchase-orders.index') }}" class="flex items-center justify-center w-10 h-10 rounded-xl bg-gray-50 text-gray-500 hover:text-gray-700 hover:bg-gray-100 transition-colors">
            <i class="fas fa-arrow-left text-sm"></i>
        </a>

        <div class="flex-1 flex items-center justify-end gap-2">
            @can('update', $purchaseOrder)
                @if($purchaseOrder->canEdit())
                    <a href="{{ route('purchase-orders.edit', $purchaseOrder) }}"
                        class="flex-1 max-w-[100px] text-center px-3 py-2 bg-yellow-500 hover:bg-yellow-600 text-white font-semibold rounded-xl text-xs transition-all shadow-sm">
                        <i class="fas fa-edit mr-1"></i>Sửa
                    </a>
                @endif
                @if($purchaseOrder->canSubmitApproval())
                    <button type="button" onclick="document.getElementById('submit-approval-form')?.querySelector('button[type=submit]')?.click()"
                        class="flex-1 px-4 py-2 bg-gradient-to-r from-orange-500 to-red-500 hover:from-orange-600 hover:to-red-600 text-white font-semibold rounded-xl text-xs transition-all shadow-md">
                        <i class="fas fa-paper-plane mr-1"></i>Gửi duyệt
                    </button>
                @endif
            @endcan

            @can('approve', $purchaseOrder)
                @if($purchaseOrder->canApproveOrReject())
                    <button type="button" onclick="document.getElementById('reject-form')?.querySelector('button[type=submit]')?.click()"
                        class="flex-1 max-w-[100px] px-3 py-2 bg-rose-50 border border-rose-200 text-rose-600 font-semibold rounded-xl text-xs transition-all hover:bg-rose-100">
                        <i class="fas fa-times mr-1"></i>Từ chối
                    </button>
                    <button type="button" onclick="document.getElementById('approve-form')?.querySelector('button[type=submit]')?.click()"
                        class="flex-1 px-4 py-2 bg-gradient-to-r from-green-500 to-emerald-600 hover:from-green-600 hover:to-emerald-700 text-white font-semibold rounded-xl text-xs transition-all shadow-md">
                        <i class="fas fa-check mr-1"></i>Xác nhận Đặt
                    </button>
                @endif
            @endcan

            @can('update', $purchaseOrder)
                @if($purchaseOrder->canShip())
                    <button type="button" onclick="document.getElementById('ship-form')?.querySelector('button[type=submit]')?.click()"
                        class="flex-1 px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white font-semibold rounded-xl text-xs transition-all shadow-md">
                        <i class="fas fa-truck-moving mr-1"></i>Đang về
                    </button>
                @endif

                @if($purchaseOrder->canToggleHold())
                    @if($purchaseOrder->is_hold)
                        <button type="button" onclick="document.getElementById('hold-form')?.querySelector('button[type=submit]')?.click()"
                            class="flex-1 px-4 py-2 bg-gray-600 hover:bg-gray-700 text-white font-semibold rounded-xl text-xs transition-all">
                            <i class="fas fa-play mr-1"></i>Gỡ Hold
                        </button>
                    @else
                        <button type="button" onclick="document.getElementById('hold-form')?.querySelector('button[type=button]')?.click()"
                            class="flex-1 px-4 py-2 bg-orange-500 hover:bg-orange-600 text-white font-semibold rounded-xl text-xs transition-all">
                            <i class="fas fa-pause mr-1"></i>Hold
                        </button>
                    @endif
                @endif

                @if($purchaseOrder->canConfirmReceived())
                    <button type="button" onclick="document.getElementById('confirm-received-form')?.querySelector('button[type=submit]')?.click()"
                        class="flex-1 px-4 py-2 bg-green-600 hover:bg-green-700 text-white font-semibold rounded-xl text-xs transition-all">
                        <i class="fas fa-box-open mr-1"></i>Nhận hàng
                    </button>
                @endif

                @if($purchaseOrder->canReceiveAll())
                    <button type="button" onclick="document.getElementById('receive-all-form')?.querySelector('button[type=submit]')?.click()"
                        class="flex-1 px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white font-semibold rounded-xl text-xs transition-all">
                        <i class="fas fa-check-double mr-1"></i>Nhận hết
                    </button>
                @endif
            @endcan
            
            <!-- More action trigger -->
            <button type="button" onclick="toggleMobileMoreMenu()"
                class="flex items-center justify-center w-10 h-10 rounded-xl bg-gray-50 text-gray-500 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                <i class="fas fa-ellipsis-v"></i>
            </button>
        </div>
    </div>

    <!-- Mobile More Menu Popup -->
    <div id="mobile-more-menu" class="fixed inset-0 z-50 hidden bg-black/40 backdrop-blur-sm transition-opacity duration-300" onclick="toggleMobileMoreMenu()">
        <div class="mobile-menu-card absolute bottom-0 left-0 right-0 bg-white rounded-t-3xl p-6 space-y-4 shadow-[0_-10px_40px_rgba(0,0,0,0.12)] transform translate-y-full transition-transform duration-300 ease-out" onclick="event.stopPropagation()">
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <h4 class="font-bold text-gray-800 text-sm">Hành động khác</h4>
                <button type="button" onclick="toggleMobileMoreMenu()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-sm"></i>
                </button>
            </div>
            
            <div class="grid grid-cols-2 gap-3 pt-2">
                <a href="{{ route('purchase-orders.print', $purchaseOrder) }}" target="_blank"
                    class="flex flex-col items-center justify-center p-3 bg-gray-50 hover:bg-gray-100 rounded-2xl transition-colors text-gray-700">
                    <i class="fas fa-print text-lg text-blue-500 mb-1"></i>
                    <span class="text-[10px] font-semibold">In PO</span>
                </a>
                
                <a href="{{ route('purchase-orders.export-single', $purchaseOrder) }}"
                    class="flex flex-col items-center justify-center p-3 bg-gray-50 hover:bg-gray-100 rounded-2xl transition-colors text-gray-700">
                    <i class="fas fa-file-excel text-lg text-green-600 mb-1"></i>
                    <span class="text-[10px] font-semibold">Xuất Excel</span>
                </a>

                @can('update', $purchaseOrder)
                    @if($purchaseOrder->canReturnToNeedsOrdering())
                        <button type="button" onclick="toggleMobileMoreMenu(); document.getElementById('return-needs-ordering-form')?.querySelector('button')?.click()"
                            class="flex flex-col items-center justify-center p-3 bg-amber-50 hover:bg-amber-100 rounded-2xl transition-colors text-amber-700">
                            <i class="fas fa-undo-alt text-lg text-amber-500 mb-1"></i>
                            <span class="text-[10px] font-semibold">Trả về Gom đơn</span>
                        </button>
                    @endif
                @endcan

                @if($canCancelPo)
                    <button type="button" onclick="toggleMobileMoreMenu(); document.getElementById('cancel-form')?.querySelector('button')?.click()"
                        class="flex flex-col items-center justify-center p-3 bg-gray-50 hover:bg-gray-100 rounded-2xl transition-colors text-gray-700">
                        <i class="fas fa-ban text-lg text-amber-500 mb-1"></i>
                        <span class="text-[10px] font-semibold">Hủy đơn</span>
                    </button>
                @endif

                @if($canDeletePo)
                    <button type="button" onclick="toggleMobileMoreMenu(); document.getElementById('destroy-form')?.querySelector('button')?.click()"
                        class="flex flex-col items-center justify-center p-3 bg-red-50 hover:bg-red-100 rounded-2xl transition-colors text-red-700">
                        <i class="fas fa-trash text-lg text-red-500 mb-1"></i>
                        <span class="text-[10px] font-semibold">Xóa PO</span>
                    </button>
                @endif
            </div>
        </div>
    </div>
@endsection
