<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Đơn mua hàng {{ $purchaseOrder->code }}</title>
    <style>
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 12px; line-height: 1.4; }
        .header { text-align: center; margin-bottom: 20px; }
        .header h1 { margin: 0; font-size: 20px; }
        .header p { margin: 5px 0; color: #666; }
        .info-table { width: 100%; margin-bottom: 20px; }
        .info-table td { padding: 5px 0; vertical-align: top; }
        .info-table .label { color: #666; width: 120px; }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .items-table th, .items-table td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        .items-table th { background: #f5f5f5; }
        .items-table .number { text-align: right; }
        .totals { width: 300px; margin-left: auto; }
        .totals td { padding: 5px 0; }
        .totals .label { text-align: right; padding-right: 15px; }
        .totals .total-row { font-weight: bold; font-size: 14px; border-top: 2px solid #333; }
        .footer { margin-top: 40px; }
        .signatures { display: flex; justify-content: space-between; margin-top: 60px; }
        .signature-box { text-align: center; width: 200px; }
        .signature-box .title { font-weight: bold; margin-bottom: 60px; }
        @media print { body { margin: 0; } }
    </style>
</head>
<body>
    <div class="header">
        <h1>ĐƠN MUA HÀNG</h1>
        <p>Số: {{ $purchaseOrder->code }}</p>
        <p>Ngày: {{ $purchaseOrder->order_date->format('d/m/Y') }}</p>
    </div>

    <table class="info-table">
        <tr>
            <td>
                <table>
                    <tr><td class="label">Nhà cung cấp:</td><td><strong>{{ $purchaseOrder->supplier->name }}</strong></td></tr>
                    <tr><td class="label">Địa chỉ:</td><td>{{ $purchaseOrder->supplier->address ?? '-' }}</td></tr>
                    <tr><td class="label">Điện thoại:</td><td>{{ $purchaseOrder->supplier->phone ?? '-' }}</td></tr>
                    <tr><td class="label">Email:</td><td>{{ $purchaseOrder->supplier->email ?? '-' }}</td></tr>
                </table>
            </td>
            <td>
                <table>
                    <tr><td class="label">Ngày giao dự kiến:</td><td>{{ $purchaseOrder->expected_delivery ? $purchaseOrder->expected_delivery->format('d/m/Y') : '-' }}</td></tr>
                    <tr><td class="label">Địa chỉ giao:</td><td>{{ $purchaseOrder->delivery_address ?? '-' }}</td></tr>
                    <tr><td class="label">Thanh toán:</td><td>{{ $purchaseOrder->payment_terms_label }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    @php
        // Tiền tệ hiển thị: mặc định USD, PO trong nước định giá VND hiển thị VND
        $poCurrency = $purchaseOrder->currencyDisplay();
        $currency = $poCurrency['currency'];
        $isForeign = $poCurrency['is_foreign'];
        $rate = $poCurrency['rate'];
        $decimals = $poCurrency['decimals'];
        $symbol = $poCurrency['symbol'];
        $currencyCode = $poCurrency['code'];

        // Subtotal
        $subtotalForeign = $purchaseOrder->subtotal;
        $subtotalVnd = round($subtotalForeign * $rate);

        // Discount
        $discountForeign = $purchaseOrder->discount_amount;
        $discountVnd = round($discountForeign * $rate);

        // Shipping
        $shippingForeign = $purchaseOrder->shipping_cost;
        $shippingVnd = round($shippingForeign * $rate);

        // Other cost
        $otherForeign = $purchaseOrder->other_cost;
        $otherVnd = round($otherForeign * $rate);

        // VAT
        $vatForeign = $purchaseOrder->vat_amount;
        $vatVnd = round($vatForeign * $rate);

        // Total
        $beforeVatForeign = $subtotalForeign - $discountForeign + $shippingForeign + $otherForeign;
        $totalForeign = $isForeign
            ? ($purchaseOrder->total_foreign ?? round($beforeVatForeign, $decimals))
            : $purchaseOrder->total;
        $beforeVatTotal = $totalForeign;
        $totalForeign = round($beforeVatTotal + $vatForeign, 2); // tổng cộng gồm VAT
        $totalVnd = $isForeign ? round($totalForeign * $rate) : $totalForeign;
    @endphp
    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 40px;">STT</th>
                <th>Sản phẩm</th>
                <th style="width: 80px;">Mã SO</th>
                <th style="width: 80px;" class="number">Số lượng</th>
                <th style="width: 60px;">ĐVT</th>
                <th style="width: 100px;" class="number">Đơn giá</th>
                <th style="width: 50px;" class="number">VAT</th>
                <th style="width: 120px;" class="number">Thành tiền</th>
            </tr>
        </thead>
        <tbody>
            @foreach($purchaseOrder->items as $index => $item)
            @php
                $itemPriceForeign = $item->unit_price;
                $itemPriceVnd = $isForeign ? round($item->unit_price * $rate) : $item->unit_price;
                $itemTotalForeign = $item->total;
                $itemTotalVnd = $isForeign ? round($item->total * $rate) : $item->total;
            @endphp
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $item->product_name }}</td>
                <td>
                    @if($item->saleOrderRequestItem && $item->saleOrderRequestItem->saleOrderRequest && $item->saleOrderRequestItem->saleOrderRequest->sale)
                        {{ $item->saleOrderRequestItem->saleOrderRequest->sale->code }}
                    @else
                        -
                    @endif
                </td>
                <td class="number">{{ number_format($item->quantity) }}</td>
                <td>{{ $item->unit }}</td>
                <td class="number">
                    @if($isForeign)
                        <div style="font-weight: bold;">{{ $symbol }}{{ number_format($itemPriceForeign, $decimals, '.', ',') }}</div>
                        
                    @else
                        {{ number_format($itemPriceVnd) }} đ
                    @endif
                </td>
                <td class="number">{{ $item->vat_percent < 0 ? 'KCT' : (float) $item->vat_percent . '%' }}</td>
                <td class="number">
                    @if($isForeign)
                        <div style="font-weight: bold;">{{ $symbol }}{{ number_format($itemTotalForeign, $decimals, '.', ',') }}</div>
                        
                    @else
                        <strong>{{ number_format($itemTotalVnd) }} đ</strong>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td class="label">Tổng tiền hàng:</td>
            <td class="number">
                @if($isForeign)
                    <div style="font-weight: bold;">{{ $symbol }}{{ number_format($subtotalForeign, $decimals, '.', ',') }}</div>
                    
                @else
                    <strong>{{ number_format($subtotalVnd) }} đ</strong>
                @endif
            </td>
        </tr>
        @if($purchaseOrder->discount_percent > 0)
        <tr>
            <td class="label">Chiết khấu ({{ $purchaseOrder->discount_percent }}%):</td>
            <td class="number" style="color: #dc3545;">
                @if($isForeign)
                    <div style="font-weight: bold;">-{{ $symbol }}{{ number_format($discountForeign, $decimals, '.', ',') }}</div>
                    
                @else
                    -{{ number_format($discountVnd) }} đ
                @endif
            </td>
        </tr>
        @endif
        @if($purchaseOrder->shipping_cost > 0)
        <tr>
            <td class="label">Phí vận chuyển:</td>
            <td class="number">
                @if($isForeign)
                    <div style="font-weight: bold;">{{ $symbol }}{{ number_format($shippingForeign, $decimals, '.', ',') }}</div>
                    
                @else
                    {{ number_format($shippingVnd, (floor($shippingVnd) == $shippingVnd) ? 0 : 2, '.', ',') }} đ
                @endif
            </td>
        </tr>
        @endif
        @if($purchaseOrder->other_cost > 0)
        <tr>
            <td class="label">Chi phí khác:</td>
            <td class="number">
                @if($isForeign)
                    <div style="font-weight: bold;">{{ $symbol }}{{ number_format($otherForeign, $decimals, '.', ',') }}</div>
                    
                @else
                    {{ number_format($otherVnd, (floor($otherVnd) == $otherVnd) ? 0 : 2, '.', ',') }} đ
                @endif
            </td>
        </tr>
        @endif
        <tr>
            <td class="label">Tổng cộng (chưa VAT):</td>
            <td class="number"><div style="font-weight: bold;">{{ $isForeign ? $symbol . number_format($beforeVatTotal, $decimals, '.', ',') : number_format($beforeVatTotal) . ' đ' }}</div></td>
        </tr>
        <tr>
            <td class="label">Thuế VAT:</td>
            <td class="number">
                @if($isForeign)
                    <div style="font-weight: bold;">{{ $symbol }}{{ number_format($vatForeign, $decimals, '.', ',') }}</div>
                    
                @else
                    {{ number_format($vatVnd) }} đ
                @endif
            </td>
        </tr>
        <tr class="total-row">
            <td class="label">TỔNG CỘNG (GỒM VAT):</td>
            <td class="number" style="color: #007bff;">
                @if($isForeign)
                    <div>{{ $symbol }}{{ number_format($totalForeign, $decimals, '.', ',') }}</div>
                    <div style="font-size: 14px; color: #666; font-weight: normal; margin-top: 5px;">
                        {{ number_format($totalVnd) }} đ
                        <span style="font-size: 11px;">(Tỷ giá: {{ number_format($purchaseOrder->exchange_rate, 0, ',', '.') }})</span>
                    </div>
                @else
                    {{ number_format($totalVnd) }} đ
                @endif
            </td>
        </tr>
    </table>

    @if($purchaseOrder->note)
    <div style="margin-top: 20px;">
        <strong>Ghi chú:</strong> {{ $purchaseOrder->note }}
    </div>
    @endif

    <div class="footer">
        <table style="width: 100%;">
            <tr>
                <td style="text-align: center; width: 33%;">
                    <p><strong>Người lập</strong></p>
                    <p style="margin-top: 60px;">(Ký, ghi rõ họ tên)</p>
                </td>
                <td style="text-align: center; width: 33%;">
                    <p><strong>Người duyệt</strong></p>
                    <p style="margin-top: 60px;">(Ký, ghi rõ họ tên)</p>
                </td>
                <td style="text-align: center; width: 33%;">
                    <p><strong>Nhà cung cấp</strong></p>
                    <p style="margin-top: 60px;">(Ký, đóng dấu)</p>
                </td>
            </tr>
        </table>
    </div>

    <script>window.onload = function() { window.print(); }</script>
</body>
</html>
