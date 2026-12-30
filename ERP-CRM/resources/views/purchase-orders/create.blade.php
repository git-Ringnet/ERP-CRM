@extends('layouts.app')

@section('title', 'Tạo đơn mua hàng')
@section('page-title', 'Tạo đơn mua hàng mới')

@section('content')
<div class="w-full bg-white rounded-lg shadow-sm">
    <div class="p-4 border-b border-gray-200 flex justify-between items-center">
        <h2 class="text-lg font-semibold text-gray-900">
            <i class="fas fa-shopping-cart text-purple-500 mr-2"></i>Thông tin đơn mua hàng (PO)
        </h2>
        <a href="{{ route('purchase-orders.index') }}" class="text-gray-600 hover:text-gray-900">
            <i class="fas fa-arrow-left mr-1"></i> Quay lại
        </a>
    </div>
    
    <form action="{{ route('purchase-orders.store') }}" method="POST" id="orderForm" class="p-4">
        @csrf
        @if($quotation)
            <input type="hidden" name="supplier_quotation_id" value="{{ $quotation->id }}">
        @endif
        
        @if($quotation)
        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-6">
            <p class="text-blue-800"><i class="fas fa-info-circle mr-2"></i> Tạo PO từ báo giá: <strong>{{ $quotation->code }}</strong> - {{ $quotation->supplier->name }}</p>
        </div>
        @endif

        <!-- Thông tin chung -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Mã PO <span class="text-red-500">*</span></label>
                <div class="flex gap-1">
                    <input type="text" name="code" id="poCodeInput" value="{{ old('code', $code) }}" required maxlength="255"
                        data-manual="{{ old('code') ? '1' : '0' }}" autocomplete="off"
                        class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg focus:ring-purple-500 focus:border-purple-500 @error('code') border-red-500 @enderror">
                    <button type="button" onclick="updatePoCodeWithSupplier(true)" title="Tạo lại mã PO tự động theo nhà cung cấp"
                        class="px-2.5 text-sm text-gray-600 bg-gray-100 border border-gray-300 rounded-lg hover:bg-gray-200">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                </div>
                <p id="poCodeStatus" class="text-xs mt-1"></p>
                <p class="text-xs mt-1 text-gray-500">Lưu nháp sẽ dùng số nháp, số PO chính thức và ngày PO tính khi gửi duyệt.</p>
                @error('code')
                    <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">CPQ đơn hàng</label>
                <input type="text" name="cpq_number" value="{{ old('cpq_number') }}" placeholder="CPQ/non"
                    class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg focus:ring-purple-500 focus:border-purple-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Quote ID</label>
                <input type="text" name="quote_id" value="{{ old('quote_id') }}" placeholder="Renewal/Coterm hoặc Newbuy"
                    class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg focus:ring-purple-500 focus:border-purple-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tradeup ID</label>
                <input type="text" name="tradeup_id" value="{{ old('tradeup_id') }}" placeholder="Nhập nếu là Trade up"
                    class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg focus:ring-purple-500 focus:border-purple-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nhà cung cấp <span class="text-red-500">*</span></label>
                <select name="supplier_id" id="supplierSelect" required class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg" {{ $quotation ? 'disabled' : '' }}>
                    <option value="">Tìm và chọn nhà cung cấp...</option>
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" data-name="{{ $supplier->name }}" {{ (string) old('supplier_id', $quotation->supplier_id ?? '') === (string) $supplier->id ? 'selected' : '' }}>{{ $supplier->code }} - {{ $supplier->name }}</option>
                    @endforeach
                </select>
                @if($quotation)
                    <input type="hidden" name="supplier_id" value="{{ $quotation->supplier_id }}">
                @endif
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Ngày tạo <span class="text-red-500">*</span></label>
                <input type="date" name="order_date" value="{{ old('order_date', now()->format('Y-m-d')) }}" required
                    class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg">
            </div>
        </div>

        <!-- Loại tiền giá nhập (USD / VNĐ) & tỷ giá kế toán theo ngày tạo PO -->
        @include('purchase-orders.partials.currency-picker', [
            'priceCurrency' => old('price_currency', $quotation?->supplier?->buysInVnd() ? 'VND' : 'USD'),
            'foreignCurrency' => \App\Models\PurchaseOrder::usdCurrency(),
            'baseCurrencyId' => $baseCurrencyId,
            'exchangeRate' => old('exchange_rate', \App\Models\ExchangeRatePeriod::usdRateFor(now()) ?? \App\Models\PurchaseOrder::DEFAULT_USD_RATE),
            'lockedRate' => null,
            'lockedDate' => null,
        ])

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Ngày giao dự kiến</label>
                <input type="date" name="expected_delivery" value="{{ old('expected_delivery', $quotation ? now()->addDays($quotation->delivery_days ?? 7)->format('Y-m-d') : '') }}"
                    class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Điều khoản thanh toán</label>
                <select name="payment_terms" class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg">
                    @foreach(['immediate' => 'Thanh toán ngay', 'cod' => 'COD - Thanh toán khi nhận hàng', 'net15' => 'Net 15 - Thanh toán trong 15 ngày', 'net30' => 'Net 30 - Thanh toán trong 30 ngày', 'net45' => 'Net 45 - Thanh toán trong 45 ngày'] as $termValue => $termLabel)
                        <option value="{{ $termValue }}" @selected(old('payment_terms', 'net30') === $termValue)>{{ $termLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Địa chỉ giao hàng</label>
                <input type="text" name="delivery_address" value="{{ old('delivery_address') }}" placeholder="Địa chỉ nhận hàng"
                    class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg">
            </div>
        </div>

        <!-- Liên kết đơn bán & Thông tin tracking -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    <i class="fas fa-link text-blue-400 mr-1"></i>Đơn bán hàng liên kết
                </label>
                <select name="sale_id" id="saleSelect" class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg">
                    <option value="">-- Không liên kết --</option>
                    @foreach($availableSales ?? [] as $sale)
                        <option value="{{ $sale->id }}" {{ old('sale_id', $selectedSaleId ?? '') == $sale->id ? 'selected' : '' }}>
                            {{ $sale->code }} - {{ $sale->customer_name }} ({{ number_format($sale->total, 0, ',', '.') }}₫)
                        </option>
                    @endforeach
                </select>
                <label class="mt-1.5 flex items-start gap-1.5 text-xs text-amber-800 cursor-pointer">
                    <input type="checkbox" name="awaiting_so_link" value="1" class="mt-0.5 rounded border-amber-400 text-amber-600" {{ old('awaiting_so_link') ? 'checked' : '' }}>
                    <span>PO đặt trước cho đơn hàng – <strong>chưa có SO/P&L</strong>. Hàng nhập từ PO này sẽ <strong>bị chặn xuất kho</strong> cho tới khi liên kết SO có P&L đã duyệt. (Bỏ trống nếu là PO nhập kho dự trữ)</span>
                </label>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    <i class="fas fa-calendar-alt text-green-400 mr-1"></i>Ngày dự kiến hàng về
                </label>
                <input type="date" name="expected_arrival_date" value="{{ old('expected_arrival_date') }}"
                    class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    <i class="fas fa-industry text-purple-400 mr-1"></i>Ngày hãng xuất sản phẩm
                </label>
                <input type="date" name="manufacturer_release_date" value="{{ old('manufacturer_release_date') }}"
                    class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg">
            </div>
        </div>

        <div class="mb-6">
            <label class="block text-sm font-medium text-gray-700 mb-1">Ghi chú</label>
            <textarea name="note" rows="3" 
                class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg focus:ring-purple-500 focus:border-purple-500" 
                placeholder="Nhập ghi chú cho đơn hàng này...">{{ old('note') }}</textarea>
        </div>

        <!-- Danh sách sản phẩm -->
        <div class="border-t border-gray-200 pt-4 mb-6">
            <div class="flex justify-between items-center mb-3">
                <h3 class="text-lg font-semibold text-gray-900">Chi tiết sản phẩm</h3>
                <div class="flex gap-2">
                    <button type="button" id="importPrBtn" class="px-3 py-1.5 text-sm bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition disabled:opacity-50 disabled:cursor-not-allowed" title="Vui lòng chọn nhà cung cấp trước">
                        <i class="fas fa-file-import mr-1"></i>Import từ PR
                    </button>
                    <button type="button" id="addItem" class="px-4 py-2 text-sm bg-blue-500 text-white rounded-lg hover:bg-blue-600">
                        <i class="fas fa-plus mr-1"></i>Thêm sản phẩm
                    </button>
                </div>
            </div>
            <div id="itemsContainer" class="space-y-3">
                @php
                    // Lưu bị lỗi: hiện lại đúng các dòng đã nhập thay vì dòng trống
                    $oldItems = old('items');
                    $formItems = is_array($oldItems) && count($oldItems) > 0
                        ? collect($oldItems)->values()->map(fn ($i) => (object) [
                            'product_name' => $i['product_name'] ?? '',
                            'product_id' => $i['product_id'] ?? '',
                            'sale_order_request_item_id' => $i['sale_order_request_item_id'] ?? '',
                            'quantity' => $i['quantity'] ?? 1,
                            'warehouse_unit_price' => is_numeric($i['warehouse_unit_price'] ?? null) ? (float) $i['warehouse_unit_price'] : 0,
                            'discount_percent' => is_numeric($i['discount_percent'] ?? null) ? (float) $i['discount_percent'] : 0,
                            'unit_price' => is_numeric($i['unit_price'] ?? null) ? (float) $i['unit_price'] : 0,
                            'vat_percent' => $i['vat_percent'] ?? 8,
                        ])
                        : ($quotation ? $quotation->items : collect());
                @endphp
                @if($formItems->count() > 0)
                    @foreach($formItems as $index => $item)
                    <div class="item-row grid grid-cols-12 gap-2 items-end p-3 bg-gray-50 rounded-lg border border-gray-200 relative">
                        <div class="col-span-2 relative product-autocomplete">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Sản phẩm</label>
                            <input type="text" name="items[{{ $index }}][product_name]" value="{{ $item->product_name }}"
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500 product-name-input" autocomplete="off" placeholder="Nhập tên sản phẩm...">
                            <input type="hidden" name="items[{{ $index }}][product_id]" value="{{ $item->product_id ?? '' }}" class="product-id">
                            @if(!empty($item->sale_order_request_item_id))
                                <input type="hidden" name="items[{{ $index }}][sale_order_request_item_id]" value="{{ $item->sale_order_request_item_id }}">
                            @endif
                            <ul class="absolute z-50 w-full bg-white border border-gray-300 rounded-md shadow-lg max-h-60 overflow-y-auto hidden suggestions-list top-full left-0 mt-1"></ul>
                        </div>
                        <div class="col-span-1">
                            <label class="block text-xs font-medium text-gray-600 mb-1">SL</label>
                            <input type="number" name="items[{{ $index }}][quantity]" value="{{ $item->quantity }}" min="1" required
                                class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-qty" oninput="calculateRow(this)">
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Giá list (<span class="price-currency-code">USD</span>)</label>
                            <input type="text" name="items[{{ $index }}][warehouse_unit_price]" value="{{ $item->warehouse_unit_price ? (floor($item->warehouse_unit_price) == $item->warehouse_unit_price ? number_format($item->warehouse_unit_price, 0, '.', '') : number_format($item->warehouse_unit_price, 2, '.', '')) : '0' }}"
                                class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-list-price focus:ring-blue-500" oninput="calculateRow(this)">
                        </div>
                        <div class="col-span-1">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Discount (%)</label>
                            <input type="text" name="items[{{ $index }}][discount_percent]" value="{{ floor($item->discount_percent ?? 0) == ($item->discount_percent ?? 0) ? number_format($item->discount_percent ?? 0, 0, '.', '') : number_format($item->discount_percent ?? 0, 2, '.', '') }}"
                                class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-discount focus:ring-blue-500" oninput="calculateRow(this)">
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Giá mua (<span class="price-currency-code">USD</span>)</label>
                            <input type="text" name="items[{{ $index }}][unit_price]" value="{{ floor($item->unit_price) == $item->unit_price ? number_format($item->unit_price, 0, '.', '') : number_format($item->unit_price, 2, '.', '') }}" required
                                class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-price border-blue-400 focus:ring-blue-500" oninput="calculateRow(this)">
                        </div>
                        <div class="col-span-1">
                            @include('purchase-orders.partials.vat-select', ['name' => 'items[' . $index . '][vat_percent]', 'value' => $item->vat_percent ?? 8])
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Thành tiền</label>
                            @php $totalVal = round((is_numeric($item->quantity) ? (float) $item->quantity : 0) * (float) $item->unit_price, 2); @endphp
                            <input type="text" class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded bg-gray-100 item-total" readonly
                                value="{{ floor($totalVal) == $totalVal ? number_format($totalVal, 0, '.', ',') : number_format($totalVal, 2, '.', ',') }}">
                        </div>
                        <div class="col-span-1 flex justify-center">
                            <button type="button" class="remove-item w-8 h-8 bg-red-100 text-red-600 rounded hover:bg-red-200 flex items-center justify-center" {{ $loop->count == 1 ? 'style=display:none' : '' }}>
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                    @endforeach
                @else
                <div class="item-row grid grid-cols-12 gap-2 items-end p-3 bg-gray-50 rounded-lg border border-gray-200 relative">
                    <div class="col-span-2 relative product-autocomplete">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Sản phẩm</label>
                        <input type="text" name="items[0][product_name]" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500 product-name-input" autocomplete="off" placeholder="Nhập tên sản phẩm...">
                        <input type="hidden" name="items[0][product_id]" class="product-id">
                        <ul class="absolute z-50 w-full bg-white border border-gray-300 rounded-md shadow-lg max-h-60 overflow-y-auto hidden suggestions-list top-full left-0 mt-1"></ul>
                    </div>
                    <div class="col-span-1">
                        <label class="block text-xs font-medium text-gray-600 mb-1">SL</label>
                        <input type="number" name="items[0][quantity]" value="1" min="1" required
                            class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-qty" oninput="calculateRow(this)">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Giá list (<span class="price-currency-code">USD</span>)</label>
                        <input type="text" name="items[0][warehouse_unit_price]" value="0"
                            class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-list-price focus:ring-blue-500" oninput="calculateRow(this)">
                    </div>
                    <div class="col-span-1">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Discount (%)</label>
                        <input type="text" name="items[0][discount_percent]" value="0"
                            class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-discount focus:ring-blue-500" oninput="calculateRow(this)">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Giá mua (<span class="price-currency-code">USD</span>)</label>
                        <input type="text" name="items[0][unit_price]" required placeholder="0" value="0"
                            class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-price border-blue-400 focus:ring-blue-500" oninput="calculateRow(this)">
                    </div>
                    <div class="col-span-1">
                        @include('purchase-orders.partials.vat-select', ['name' => 'items[0][vat_percent]', 'value' => 8])
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Thành tiền</label>
                        <input type="text" class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded bg-gray-100 item-total" readonly value="0">
                    </div>
                    <div class="col-span-1 flex justify-center">
                        <button type="button" class="remove-item w-8 h-8 bg-red-100 text-red-600 rounded hover:bg-red-200 flex items-center justify-center" style="display:none;">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
                @endif
            </div>
        </div>

        <!-- Tổng cộng -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Ghi chú</label>
                <textarea name="note" rows="4" class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg">{{ old('note') }}</textarea>
            </div>
            <div class="space-y-3">
                <div class="flex justify-between items-start">
                    <span class="text-gray-600 text-sm mt-1">Tổng tiền hàng:</span>
                    <div class="text-right">
                        <div id="subtotal" class="font-medium">0 $</div>
                        
                    </div>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-600 text-sm">Chiết khấu (%):</span>
                    <div class="flex items-center gap-2">
                        <span id="discountAmountDisplay" class="text-sm font-medium text-red-500 hidden"></span>
                        <input type="number" step="any" name="discount_percent" value="{{ old('discount_percent', $quotation->discount_percent ?? 0) }}" min="0" max="100"
                            class="w-20 px-2 py-1 text-sm border border-gray-300 rounded text-right" onchange="calculateTotal()">
                    </div>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-600 text-sm">Phí vận chuyển (<span class="price-currency-code">USD</span>):</span>
                    <input type="number" step="any" name="shipping_cost" value="{{ old('shipping_cost', $quotation->shipping_cost ?? 0) }}" min="0"
                        class="w-32 px-2 py-1 text-sm border border-gray-300 rounded text-right" onchange="calculateTotal()">
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-600 text-sm">Chi phí khác (<span class="price-currency-code">USD</span>):</span>
                    <input type="number" step="any" name="other_cost" value="{{ old('other_cost', 0) }}" min="0"
                        class="w-32 px-2 py-1 text-sm border border-gray-300 rounded text-right" onchange="calculateTotal()">
                </div>
                @include('purchase-orders.partials.vat-summary')
            </div>
        </div>

        <!-- Actions -->
        <div class="flex justify-end gap-3 pt-4 border-t border-gray-200">
            <a href="{{ route('purchase-orders.index') }}" 
               class="px-4 py-2 text-sm text-gray-700 bg-gray-200 rounded-lg hover:bg-gray-300">
                <i class="fas fa-times mr-1"></i> Hủy
            </a>
            <button type="submit" class="px-4 py-2 text-sm bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                <i class="fas fa-save mr-1"></i> Lưu nháp
            </button>
            <button type="submit" name="submit_approval" value="1" class="px-4 py-2 text-sm bg-blue-500 text-white rounded-lg hover:bg-blue-600">
                <i class="fas fa-paper-plane mr-1"></i> Lưu và gửi duyệt
            </button>
        </div>
    </form>
</div>

<!-- Modal Import PR -->
<div id="prModal" class="fixed inset-0 z-[100] hidden overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
        <div class="fixed inset-0 transition-opacity bg-gray-500 bg-opacity-75" id="closePrModalBg"></div>
        <span class="hidden sm:inline-block sm:align-middle sm:h-screen">&#8203;</span>
        <div class="inline-block overflow-hidden text-left align-bottom transition-all transform bg-white rounded-lg shadow-xl sm:my-8 sm:align-middle sm:max-w-4xl sm:w-full font-sans">
            <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4 border-b">
                <div class="flex justify-between items-center">
                    <h3 class="text-lg font-medium leading-6 text-gray-900">
                        <i class="fas fa-file-invoice text-purple-500 mr-2"></i>Chọn sản phẩm từ Yêu cầu đặt hàng (PR)
                    </h3>
                    <button type="button" id="closePrModalBtn" class="text-gray-400 hover:text-gray-500">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            <div class="bg-gray-50 px-4 py-4 sm:p-6 max-h-[60vh] overflow-y-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-8">
                                <input type="checkbox" id="selectAllPrItems" class="rounded">
                            </th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Mã PR/Sale</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Part Number</th>
                            <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">SL Còn lại</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ĐVT</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">SI Name</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">S/N</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Exp date</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">EU Name - MST</th>
                        </tr>
                    </thead>
                    <tbody id="prItemsList" class="bg-white divide-y divide-gray-200">
                        <!-- Ajax loading -->
                    </tbody>
                </table>
                <div id="prItemsEmpty" class="py-10 text-center text-gray-500 hidden">
                    <i class="fas fa-folder-open text-4xl mb-3"></i>
                    <p>Không có yêu cầu đặt hàng nào treo cho nhà cung cấp này.</p>
                </div>
            </div>
            <div class="bg-white px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse border-t">
                <button type="button" id="confirmImportPr" class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-purple-600 text-base font-medium text-white hover:bg-purple-700 focus:outline-none sm:ml-3 sm:w-auto sm:text-sm">
                    Xác nhận thêm
                </button>
                <button type="button" id="cancelImportPr" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                    Hủy
                </button>
            </div>
        </div>
    </div>
</div>

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.css" rel="stylesheet">
<style>
    .ts-wrapper.single .ts-control {
        padding: 8px 12px;
        border-radius: 0.5rem;
        border-color: #d1d5db;
        min-height: 42px;
    }
    .ts-dropdown {
        border-radius: 0.5rem;
    }
    .ts-dropdown .option {
        padding: 10px 12px;
    }
    .ts-dropdown .option.active {
        background-color: #eff6ff;
        color: #1e3a8a;
    }

    /* Custom Autocomplete Suggestions */
    .suggestions-list::-webkit-scrollbar {
        width: 6px;
    }
    .suggestions-list::-webkit-scrollbar-thumb {
        background-color: #cbd5e1;
        border-radius: 3px;
    }
</style>
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var supplierEl = document.getElementById('supplierSelect');
    if (supplierEl && !supplierEl.disabled) {
        new TomSelect('#supplierSelect', {
            placeholder: 'Tìm và chọn nhà cung cấp...',
            allowEmptyOption: true,
            maxOptions: 100,
            render: {
                no_results: function() {
                    return '<div class="no-results p-3 text-gray-500">Không tìm thấy nhà cung cấp</div>';
                }
            }
        });
    }

    var saleEl = document.getElementById('saleSelect');
    if (saleEl) {
        new TomSelect('#saleSelect', {
            placeholder: '-- Tìm kiếm mã SO hoặc khách hàng --',
            allowEmptyOption: true,
            maxOptions: 300,
            render: {
                no_results: function() {
                    return '<div class="no-results p-3 text-gray-500">Không tìm thấy đơn bán hàng phù hợp</div>';
                }
            }
        });
    }
    calculateTotal();
    updateImportPrBtn();
});

function updateImportPrBtn() {
    const btn = document.getElementById('importPrBtn');
    if (!btn) return;
    const supplierId = document.getElementById('supplierSelect').value;
    if (supplierId) {
        btn.disabled = false;
        btn.title = 'Nhấn để import các yêu cầu đặt hàng của nhà cung cấp này';
    } else {
        btn.disabled = true;
        btn.title = 'Vui lòng chọn nhà cung cấp trước';
    }
}

function updatePoCodeWithSupplier(force = false) {
    const supplierSelect = document.getElementById('supplierSelect');
    const poCodeInput = document.getElementById('poCodeInput');
    // Người dùng đã tự nhập mã PO: không ghi đè, trừ khi bấm nút tạo lại mã
    if (poCodeInput && poCodeInput.dataset.manual === '1' && !force) return;
    if (supplierSelect && poCodeInput) {
        const supplierId = supplierSelect.value;
        let url = '/api/purchase-orders/generate-code';
        if (supplierId) {
            url += `?supplier_id=${supplierId}`;
        }
        fetch(url)
            .then(res => res.json())
            .then(data => {
                if (data.code) {
                    poCodeInput.value = data.code;
                    poCodeInput.dataset.manual = '0';
                    poCodeInput.dispatchEvent(new Event('po-code:changed'));
                }
            })
            .catch(err => console.error('Error fetching PO code:', err));
    }
}

// Lắng nghe sự kiện thay đổi supplier để cập nhật nút import và Mã PO
document.getElementById('supplierSelect').addEventListener('change', function() {
    updateImportPrBtn();
    updatePoCodeWithSupplier();
    applySupplierCurrency();
});

// Chọn nhà cung cấp mua trong nước: tự chuyển giá nhập sang VNĐ (PO Team vẫn đổi lại được).
// Chuyển sang nhà cung cấp khác thì chỉ trả về USD nếu VNĐ do phần mềm tự chọn
const vndSupplierIds = @json($suppliers->filter->buysInVnd()->pluck('id')->map(fn ($id) => (string) $id)->values());
let currencySetBySupplier = false;
function applySupplierCurrency() {
    const select = document.getElementById('priceCurrencySelect');
    const supplierId = document.getElementById('supplierSelect').value;
    if (!select || !supplierId) return;
    const wantsVnd = vndSupplierIds.includes(supplierId);
    if (wantsVnd === (select.value === 'VND') || (!wantsVnd && !currencySetBySupplier)) return;
    select.value = wantsVnd ? 'VND' : 'USD';
    select.dispatchEvent(new Event('change'));
    currencySetBySupplier = wantsVnd;
}
document.getElementById('priceCurrencySelect')?.addEventListener('change', () => { currencySetBySupplier = false; });

// Chạy khi load trang xong để điền tên hãng nếu có sẵn nhà cung cấp
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(updatePoCodeWithSupplier, 100);
});

// Đánh dấu khi người dùng tự nhập mã PO
document.getElementById('poCodeInput').addEventListener('input', function() {
    this.dataset.manual = '1';
});

@php
    $productData = $products->map(function ($p) {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'code' => $p->code,
            'unit' => $p->unit
        ];
    });
@endphp
const products = @json($productData);

function setupProductAutocomplete(row) {
    const input = row.querySelector('.product-name-input');
    const idInput = row.querySelector('.product-id');
    const suggestions = row.querySelector('.suggestions-list');

    function renderSuggestions(matches) {
        suggestions.innerHTML = '';
        if (matches.length === 0) {
            suggestions.classList.add('hidden');
            return;
        }
        matches.forEach(p => {
            const li = document.createElement('li');
            li.className = 'px-3 py-2 cursor-pointer hover:bg-blue-50 border-b border-gray-100 last:border-0';
            li.innerHTML = `
                <div class="font-medium text-sm text-gray-900">${p.code}</div>
            `;
            li.addEventListener('mousedown', (e) => {
                e.preventDefault(); // Prevent blur event
                input.value = p.code;
                idInput.value = p.id;
                suggestions.classList.add('hidden');
            });
            suggestions.appendChild(li);
        });
        suggestions.classList.remove('hidden');
    }

    input.addEventListener('input', function() {
        const val = this.value.toLowerCase();
        // Reset ID if input changes
        const exactMatch = products.find(p => p.code.toLowerCase() === val || p.name.toLowerCase() === val);
        idInput.value = exactMatch ? exactMatch.id : '';

        if (val.length < 1) {
            suggestions.classList.add('hidden');
            return;
        }

        const matches = products.filter(p => 
            p.name.toLowerCase().includes(val) || 
            p.code.toLowerCase().includes(val)
        ).slice(0, 20);
        renderSuggestions(matches);
    });

    input.addEventListener('focus', function() {
        if (this.value.trim() === '') {
            renderSuggestions(products.slice(0, 20));
        } else {
             this.dispatchEvent(new Event('input'));
        }
    });

    input.addEventListener('blur', function() {
       setTimeout(() => suggestions.classList.add('hidden'), 200);
    });
}

document.querySelectorAll('.item-row').forEach(row => setupProductAutocomplete(row));

let itemIndex = {{ max(1, $formItems->count()) }};

// Làm tròn tiền 2 số lẻ giống Excel (617.435 -> 617.44). toFixed/Math.round thường làm tròn sai
// vì 882.05 * 0.7 trong máy là 617.43499999...
function roundMoney(value) {
    const n = Number(value) || 0;
    return Number(Math.round(Number(n.toFixed(10) + 'e2')) + 'e-2');
}

function calculateRow(input) {
    const row = input.closest('.item-row');
    
    const listPriceInput = row.querySelector('.item-list-price');
    const discountInput = row.querySelector('.item-discount');
    const priceInput = row.querySelector('.item-price');
    
    const parseNum = (str) => {
        if (!str) return 0;
        return parseFloat(String(str).replace(/\s+/g, '').replace(',', '.')) || 0;
    };
    
    let listPrice = parseNum(listPriceInput ? listPriceInput.value : 0);
    if (listPrice < 0) {
        listPrice = 0;
        if (listPriceInput) listPriceInput.value = "0";
    }
    
    let discount = parseNum(discountInput ? discountInput.value : 0);
    if (discount < 0) {
        discount = 0;
        if (discountInput) discountInput.value = "0";
    }
    
    let price = parseNum(priceInput ? priceInput.value : 0);
    if (price < 0) {
        price = 0;
        if (priceInput) priceInput.value = "0";
    }
    
    if (input.classList.contains('item-discount')) {
        // Người dùng nhập Discount (%)
        if (listPrice > 0) {
            price = roundMoney(listPrice * (1 - discount / 100));
            if (priceInput) priceInput.value = price % 1 === 0 ? price.toFixed(0) : price.toFixed(2);
        } else if (price > 0) {
            // Nếu chưa nhập giá list (đang là 0) nhưng đã nhập giá mua trước đó:
            // Tự động gán giá mua trước đó làm giá list và tính giá mua sau chiết khấu
            listPrice = price;
            if (listPriceInput) listPriceInput.value = listPrice % 1 === 0 ? listPrice.toFixed(0) : listPrice.toFixed(2);
            price = roundMoney(listPrice * (1 - discount / 100));
            if (priceInput) priceInput.value = price % 1 === 0 ? price.toFixed(0) : price.toFixed(2);
        }
    } else if (input.classList.contains('item-list-price')) {
        // Người dùng nhập Giá list
        if (discount > 0) {
            price = roundMoney(listPrice * (1 - discount / 100));
            if (priceInput) priceInput.value = price % 1 === 0 ? price.toFixed(0) : price.toFixed(2);
        } else if (price > 0 && listPrice >= price) {
            // Đã có giá mua và giá list >= giá mua, tự tính discount %
            discount = Math.max(0, ((listPrice - price) / listPrice) * 100);
            if (discountInput) discountInput.value = discount % 1 === 0 ? discount.toFixed(0) : discount.toFixed(2);
        } else {
            price = listPrice;
            if (priceInput) priceInput.value = price % 1 === 0 ? price.toFixed(0) : price.toFixed(2);
        }
    } else if (input.classList.contains('item-price')) {
        // Người dùng nhập trực tiếp Giá mua
        if (listPrice > 0) {
            discount = Math.max(0, ((listPrice - price) / listPrice) * 100);
            if (discountInput) discountInput.value = discount % 1 === 0 ? discount.toFixed(0) : discount.toFixed(2);
        }
    }
    
    const qty = parseNum(row.querySelector('.item-qty') ? row.querySelector('.item-qty').value : 1);
    const itemTotal = roundMoney(qty * price);
    const itemTotalEl = row.querySelector('.item-total');
    if (itemTotalEl) {
        itemTotalEl.value = itemTotal.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: itemTotal % 1 === 0 ? 0 : 2 });
    }
    
    calculateTotal();
}

function calculateTotal() {
    let subtotal = 0;
    document.querySelectorAll('.item-row').forEach(row => {
        const qty = parseFloat(row.querySelector('.item-qty').value) || 0;
        const price = parseFloat(row.querySelector('.item-price').value) || 0;
        subtotal += roundMoney(qty * price);
    });

    const discountInput = document.querySelector('input[name="discount_percent"]');
    const discountPercent = discountInput ? (parseFloat(discountInput.value) || 0) : 0;
    const discountAmount = roundMoney(subtotal * (discountPercent / 100));
    
    const afterDiscount = subtotal - discountAmount;
    
    const shippingInput = document.querySelector('input[name="shipping_cost"]');
    const shippingCost = shippingInput ? (parseFloat(shippingInput.value) || 0) : 0;
    
    const otherCostInput = document.querySelector('input[name="other_cost"]');
    const otherCost = otherCostInput ? (parseFloat(otherCostInput.value) || 0) : 0;
    
    const beforeVat = afterDiscount + shippingCost + otherCost;

    const total = roundMoney(afterDiscount + shippingCost + otherCost);

    const select = document.getElementById('currencySelect');
    const option = select ? poCurrencyOption() : null;
    const symbol = option ? (option.dataset.symbol || 'đ') : 'đ';
    const isBase = option ? option.dataset.isBase === '1' : true;
    const rate = parseFloat(document.getElementById('exchangeRateInput').value) || 1;

    document.getElementById('subtotal').innerHTML = subtotal.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: subtotal % 1 === 0 ? 0 : 2 }) + ' ' + symbol;
    document.getElementById('total').innerHTML = total.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: total % 1 === 0 ? 0 : 2 }) + ' ' + symbol;
    document.querySelectorAll('.price-currency-code').forEach(el => el.textContent = option ? (option.dataset.code || 'USD') : 'USD');

    const discDisplay = document.getElementById('discountAmountDisplay');
    if (discDisplay) {
        discDisplay.textContent = discountAmount > 0 ? ('-' + discountAmount.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: discountAmount % 1 === 0 ? 0 : 2 }) + ' ' + symbol) : '';
        discDisplay.classList.toggle('hidden', discountAmount <= 0);
    }
    
    renderPoVat(total, discountPercent, symbol);

    document.querySelectorAll('.currency-symbol').forEach(el => el.textContent = symbol);

    const subtotalVnd = document.getElementById('subtotalVnd');
    const totalVnd = document.getElementById('totalVndReference');
    
    if (isBase) {
        if (subtotalVnd) subtotalVnd.classList.add('hidden');
        if (totalVnd) totalVnd.classList.add('hidden');
    } else {
        if (subtotalVnd) {
            subtotalVnd.textContent = Math.round(subtotal * rate).toLocaleString('en-US') + ' đ';
            subtotalVnd.classList.remove('hidden');
        }
        if (totalVnd) {
            totalVnd.textContent = Math.round(total * rate).toLocaleString('en-US') + ' đ';
            totalVnd.classList.remove('hidden');
        }
    }
}

function onCurrencyChange() {
    const select = document.getElementById('currencySelect');
    if (select && select.tagName === 'SELECT' && select.options) {
        const option = poCurrencyOption();
        const isBase = option.dataset.isBase === '1';
        const exGroup = document.getElementById('exchangeRateGroup');
        if (exGroup) {
            if (isBase) {
                exGroup.classList.add('hidden');
                document.getElementById('exchangeRateInput').value = 1;
            } else {
                exGroup.classList.remove('hidden');
            }
        }
    }
    document.querySelectorAll('.item-qty').forEach(input => calculateRow(input));
    calculateTotal();
}

async function fetchExchangeRate(currencyId) {
    const dateInput = document.querySelector('input[name="order_date"]');
    const date = dateInput ? dateInput.value : new Date().toISOString().split('T')[0];
    
    try {
        const response = await fetch(`{{ route('api.exchange-rate') }}?currency_id=${currencyId}&date=${date}`);
        const data = await response.json();
        
        if (data.rate) {
            document.getElementById('exchangeRateInput').value = data.rate;
            document.querySelectorAll('.item-qty').forEach(input => calculateRow(input));
            calculateTotal();
        }
    } catch (e) {
        console.error('Failed to fetch exchange rate', e);
    }
}

// Gọi onCurrencyChange khi load trang để set trạng thái ban đầu
document.addEventListener('DOMContentLoaded', function() {
    onCurrencyChange();
});

// Đổi ngày tạo PO: tỷ giá kế toán theo ngày mới được lấy trong partials/currency-picker

document.getElementById('addItem').addEventListener('click', function() {
    const container = document.getElementById('itemsContainer');
    const newRow = document.createElement('div');
    newRow.className = 'item-row grid grid-cols-12 gap-3 items-end p-3 bg-gray-50 rounded-lg border border-gray-200 relative';
    newRow.innerHTML = `
        <div class="col-span-2 relative product-autocomplete">
            <label class="block text-xs font-medium text-gray-600 mb-1">Sản phẩm</label>
            <input type="text" name="items[${itemIndex}][product_name]" class="product-name-input w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500" autocomplete="off" placeholder="Nhập tên sản phẩm...">
            <input type="hidden" name="items[${itemIndex}][product_id]" class="product-id">
            <ul class="absolute z-50 w-full bg-white border border-gray-300 rounded-md shadow-lg max-h-60 overflow-y-auto hidden suggestions-list top-full left-0 mt-1"></ul>
        </div>
        <div class="col-span-1">
            <label class="block text-xs font-medium text-gray-600 mb-1">SL</label>
            <input type="number" name="items[${itemIndex}][quantity]" value="1" min="1" required class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-qty" oninput="calculateRow(this)">
        </div>
        <div class="col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Giá list (<span class="price-currency-code">USD</span>)</label>
            <input type="text" name="items[${itemIndex}][warehouse_unit_price]" value="0" class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-list-price focus:ring-blue-500" oninput="calculateRow(this)">
        </div>
        <div class="col-span-1">
            <label class="block text-xs font-medium text-gray-600 mb-1">Discount (%)</label>
            <input type="text" name="items[${itemIndex}][discount_percent]" value="0" class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-discount focus:ring-blue-500" oninput="calculateRow(this)">
        </div>
        <div class="col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Giá mua (<span class="price-currency-code">USD</span>)</label>
            <input type="text" name="items[${itemIndex}][unit_price]" value="0" required class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-price border-blue-400 focus:ring-blue-500" oninput="calculateRow(this)">
        </div>
        <div class="col-span-1">
            @include('purchase-orders.partials.vat-select', ['name' => 'items[${itemIndex}][vat_percent]', 'value' => 8])
        </div>
        <div class="col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Thành tiền</label>
            <input type="text" class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded bg-gray-100 item-total" readonly value="0">
        </div>
        <div class="col-span-1 flex justify-center">
            <button type="button" class="remove-item w-8 h-8 bg-red-100 text-red-600 rounded hover:bg-red-200 flex items-center justify-center"><i class="fas fa-trash"></i></button>
        </div>
    `;
    container.appendChild(newRow);
    setupProductAutocomplete(newRow);
    
    // Set currency symbol for new row elements
    const select = document.getElementById('currencySelect');
    const option = select ? poCurrencyOption() : null;
    const symbol = option ? (option.dataset.symbol || 'đ') : 'đ';
    newRow.querySelectorAll('.currency-symbol').forEach(el => el.textContent = symbol);
    newRow.querySelectorAll('.price-currency-code').forEach(el => el.textContent = option ? (option.dataset.code || 'USD') : 'USD');
    
    itemIndex++;
    updateRemoveButtons();
});

document.getElementById('itemsContainer').addEventListener('click', function(e) {
    if (e.target.closest('.remove-item')) {
        e.target.closest('.item-row').remove();
        updateRemoveButtons();
        calculateTotal();
    }
});

function updateRemoveButtons() {
    const rows = document.querySelectorAll('.item-row');
    rows.forEach(row => {
        row.querySelector('.remove-item').style.display = rows.length > 1 ? 'flex' : 'none';
    });
}

// Logic Import PR
const prModal = document.getElementById('prModal');
const importPrBtn = document.getElementById('importPrBtn');
const supplierSelect = document.getElementById('supplierSelect');

// State management for PR items
let currentPrItems = [];

function togglePrModal(show) {
    if (show) prModal.classList.remove('hidden');
    else prModal.classList.add('hidden');
}

importPrBtn.addEventListener('click', async function() {
    const supplierId = supplierSelect.value;
    if (!supplierId) {
        alert('Vui lòng chọn nhà cung cấp trước!');
        return;
    }

    // Show loading state
    const tbody = document.getElementById('prItemsList');
    tbody.innerHTML = '<tr><td colspan="6" class="px-6 py-4 text-center text-gray-500"><i class="fas fa-spinner fa-spin mr-2"></i>Đang tải dữ liệu...</td></tr>';
    document.getElementById('prItemsEmpty').classList.add('hidden');
    togglePrModal(true);

    try {
        const response = await fetch(`{{ route('purchase-orders.pr-items') }}?supplier_id=${supplierId}`);
        const items = await response.json();
        currentPrItems = items;
        renderPrItems(items);
    } catch (e) {
        tbody.innerHTML = '<tr><td colspan="6" class="px-6 py-4 text-center text-red-500">Lỗi khi tải dữ liệu!</td></tr>';
    }
});

function escapePrText(value) {
    return String(value ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
}

// Thông tin Sales khai lúc yêu cầu đặt hàng, hiện dưới dòng sản phẩm vừa thêm vào PO
function prRequestInfoHtml(item) {
    const parts = [];
    if (item.serial_number) parts.push(`<div><span class="font-semibold">S/N:</span> <span class="font-mono">${escapePrText(item.serial_number)}</span></div>`);
    if (item.exp_date) parts.push(`<div class="whitespace-pre-line"><span class="font-semibold">Exp:</span> ${escapePrText(item.exp_date)}</div>`);
    if (item.si_name) parts.push(`<div><span class="font-semibold">SI:</span> ${escapePrText(item.si_name)}</div>`);
    if (item.eu_name_mst) parts.push(`<div><span class="font-semibold">EU:</span> ${escapePrText(item.eu_name_mst)}</div>`);
    if (!parts.length) return '';
    return `<div class="col-span-12 text-[11px] text-teal-800 bg-teal-50 border border-teal-200 rounded px-2 py-1.5 space-y-0.5">
        <div class="font-bold text-teal-700"><i class="fas fa-clipboard-list mr-1"></i>Yêu cầu của Sales (${escapePrText(item.pr_code)})</div>${parts.join('')}</div>`;
}

function renderPrItems(items) {
    const tbody = document.getElementById('prItemsList');
    const emptyState = document.getElementById('prItemsEmpty');
    tbody.innerHTML = '';
    
    if (items.length === 0) {
        emptyState.classList.remove('hidden');
        return;
    }

    emptyState.classList.add('hidden');
    items.forEach(item => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50';
        tr.innerHTML = `
            <td class="px-3 py-2 text-sm">
                <input type="checkbox" class="pr-item-checkbox rounded" data-id="${item.id}">
            </td>
            <td class="px-3 py-2 text-sm text-gray-900 font-medium">
                ${item.pr_code}<br/>
                <span class="text-xs text-gray-500">${item.sale_code}</span>
            </td>
            <td class="px-3 py-2 text-sm text-gray-600">${item.part_number}</td>
            <td class="px-3 py-2 text-sm text-right font-medium text-blue-600">${item.remaining}</td>
            <td class="px-3 py-2 text-sm text-gray-500">${item.unit || '---'}</td>
            <td class="px-3 py-2 text-sm text-gray-500 max-w-[200px] truncate" title="${escapePrText(item.si_name)}">${escapePrText(item.si_name) || '---'}</td>
            <td class="px-3 py-2 text-xs text-gray-700 font-mono whitespace-pre-line break-all max-w-[220px]">${escapePrText((item.serial_number || '').split(/\s*,\s*/).filter(Boolean).join('\n')) || '---'}</td>
            <td class="px-3 py-2 text-xs text-gray-700 whitespace-pre-line">${escapePrText(item.exp_date) || '---'}</td>
            <td class="px-3 py-2 text-xs text-gray-500 max-w-[220px]" title="${escapePrText(item.address)}">${escapePrText(item.eu_name_mst) || '---'}</td>
        `;
        tbody.appendChild(tr);
    });
}

document.getElementById('selectAllPrItems').addEventListener('change', function() {
    document.querySelectorAll('.pr-item-checkbox').forEach(cb => cb.checked = this.checked);
});

document.getElementById('closePrModalBtn').addEventListener('click', () => togglePrModal(false));
document.getElementById('closePrModalBg').addEventListener('click', () => togglePrModal(false));
document.getElementById('cancelImportPr').addEventListener('click', () => togglePrModal(false));

document.getElementById('confirmImportPr').addEventListener('click', function() {
    const selectedIds = Array.from(document.querySelectorAll('.pr-item-checkbox:checked')).map(cb => parseInt(cb.dataset.id));
    if (selectedIds.length === 0) {
        alert('Vui lòng chọn ít nhất một sản phẩm!');
        return;
    }

    const itemsToAdd = currentPrItems.filter(item => selectedIds.includes(item.id));
    addItemsToOrder(itemsToAdd);
    togglePrModal(false);
});

function addItemsToOrder(items) {
    const container = document.getElementById('itemsContainer');
    const firstRowInput = container.querySelector('.item-row:first-child .product-name-input');
    
    // Nếu row đầu tiên rỗng, xóa nó đi
    if (container.querySelectorAll('.item-row').length === 1 && !firstRowInput.value) {
        container.innerHTML = '';
    }

    const currencySelect = document.getElementById('currencySelect');
    const isBase = currencySelect ? (poCurrencyOption().dataset.isBase === '1') : true;

    items.forEach(item => {
        const listPriceRaw = isBase ? (item.list_price_vnd || 0) : (item.list_price_usd || 0);
        const discountRaw = Math.max(0, item.discount_percent || 0);
        const defaultPriceRaw = roundMoney(listPriceRaw * (1 - discountRaw / 100));
        
        const listPrice = listPriceRaw % 1 === 0 ? listPriceRaw.toFixed(0) : listPriceRaw.toFixed(2);
        const discount = discountRaw % 1 === 0 ? discountRaw.toFixed(0) : discountRaw.toFixed(2);
        const defaultPrice = defaultPriceRaw % 1 === 0 ? defaultPriceRaw.toFixed(0) : defaultPriceRaw.toFixed(2);
        
        const row = document.createElement('div');
        row.className = 'item-row grid grid-cols-12 gap-2 items-end p-3 bg-gray-50 rounded-lg border border-gray-200 relative';
        row.innerHTML = `
            <div class="col-span-2 relative product-autocomplete">
                <label class="block text-xs font-medium text-gray-600 mb-1">Sản phẩm <span class="bg-purple-100 text-purple-700 text-[10px] px-1 rounded ml-1">${item.pr_code}</span></label>
                <input type="text" name="items[${itemIndex}][product_name]" value="${item.part_number}"
                    class="product-name-input w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500" autocomplete="off">
                <input type="hidden" name="items[${itemIndex}][product_id]" value="" class="product-id">
                <input type="hidden" name="items[${itemIndex}][sale_order_request_item_id]" value="${item.id}">
                <ul class="absolute z-50 w-full bg-white border border-gray-300 rounded-md shadow-lg max-h-60 overflow-y-auto hidden suggestions-list top-full left-0 mt-1"></ul>
            </div>
            <div class="col-span-1">
                <label class="block text-xs font-medium text-gray-600 mb-1">SL</label>
                <input type="number" name="items[${itemIndex}][quantity]" value="${item.remaining}" min="0.01" step="0.01" required 
                    class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-qty" oninput="calculateRow(this)">
            </div>
            <div class="col-span-2">
                <label class="block text-xs font-medium text-gray-600 mb-1">Giá list (<span class="price-currency-code">USD</span>)</label>
                <input type="text" name="items[${itemIndex}][warehouse_unit_price]" value="${listPrice}" class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-list-price focus:ring-blue-500" oninput="calculateRow(this)">
            </div>
            <div class="col-span-1">
                <label class="block text-xs font-medium text-gray-600 mb-1">Discount (%)</label>
                <input type="text" name="items[${itemIndex}][discount_percent]" value="${discount}" class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-discount focus:ring-blue-500" oninput="calculateRow(this)">
            </div>
            <div class="col-span-2">
                <label class="block text-xs font-medium text-gray-600 mb-1">Giá mua (<span class="price-currency-code">USD</span>)</label>
                <input type="text" name="items[${itemIndex}][unit_price]" value="${defaultPrice}" required 
                    class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded item-price border-blue-400 focus:ring-blue-500" oninput="calculateRow(this)">
            </div>
            <div class="col-span-1">
                @include('purchase-orders.partials.vat-select', ['name' => 'items[${itemIndex}][vat_percent]', 'value' => 8])
            </div>
            <div class="col-span-2">
                <label class="block text-xs font-medium text-gray-600 mb-1">Thành tiền</label>
                <input type="text" class="w-full px-2 py-1.5 text-sm border border-gray-300 rounded bg-gray-100 item-total" readonly value="0">
            </div>
            <div class="col-span-1 flex justify-center">
                <button type="button" class="remove-item w-8 h-8 bg-red-100 text-red-600 rounded hover:bg-red-200 flex items-center justify-center"><i class="fas fa-trash"></i></button>
            </div>
            ${prRequestInfoHtml(item)}
        `;
        container.appendChild(row);
        // VAT theo dòng hàng trên đơn bán
        const vatSelect = row.querySelector('.item-vat');
        if (vatSelect && item.vat_percent !== undefined) {
            if (![...vatSelect.options].some(o => Number(o.value) === Number(item.vat_percent))) vatSelect.add(new Option(item.vat_percent + '%', item.vat_percent));
            vatSelect.value = String(item.vat_percent);
        }
        setupProductAutocomplete(row);
        
        // Set currency symbol for new row elements
        const select = document.getElementById('currencySelect');
        const option = select ? poCurrencyOption() : null;
        const symbol = option ? (option.dataset.symbol || 'đ') : 'đ';
        row.querySelectorAll('.currency-symbol').forEach(el => el.textContent = symbol);
        calculateRow(row.querySelector('.item-qty'));
        
        itemIndex++;
    });

    updateRemoveButtons();
    calculateTotal();
}
</script>
@include('purchase-orders.partials.money-input')
@include('purchase-orders.partials.item-validation-script')
@include('purchase-orders.partials.code-check-script', ['ignoreId' => null])
@endpush
@endsection
