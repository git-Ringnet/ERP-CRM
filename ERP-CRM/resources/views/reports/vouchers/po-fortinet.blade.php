<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    @if(isset($isPreview) && $isPreview)
        <title>{{ str_replace(['\\', '/', '?', '*', ':', '[', ']'], '-', 'PO_' . $po->code) }}</title>
        <style>
            body { margin: 24px; }
            table { border-collapse: collapse; width: 1060px; }
            td, th { padding: 3px 4px; height: 16px; }
            .keep-space { white-space: pre-wrap; }
        </style>
    @endif
</head>
<body style="font-family: Arial; font-size: 9pt;">
@php
    $currentRow = 1;
    $company = \App\Exports\FortinetPurchaseOrderExport::fortinetCompany($company);

    // Fetch information from the first item with saleOrderRequestItem
    $firstItem = $po->items->first(function($item) {
        return $item->saleOrderRequestItem !== null;
    });

    $siName = '';
    $euName = '';
    $euAddress = '';
    $posId = '';

    if ($firstItem && $firstItem->saleOrderRequestItem) {
        $siName = $firstItem->saleOrderRequestItem->si_name;
        $euAddress = $firstItem->saleOrderRequestItem->address;
        $posId = $firstItem->saleOrderRequestItem->pos_id;

        // Chuỗi dạng "Tên EU - MST": chỉ bỏ phần MST ở cuối, tên EU có thể chứa " - "
        $euName = trim(preg_replace('/\s+-\s+[\d\s.\-]+$/', '', (string) $firstItem->saleOrderRequestItem->eu_name_mst));
    }

    // Đơn bán / ĐKDA liên quan: bổ sung địa chỉ và ngành nghề của EU
    $linkedSale = $po->sale ?: $firstItem?->saleOrderRequestItem?->saleOrderRequest?->sale;
    $linkedProject = $linkedSale?->project;
    if (trim((string) $euAddress) === '') {
        $euAddress = $linkedSale?->eu_address ?: ($linkedProject?->address ?: '');
    }
    // Ngành nghề EU: hiện tên tiếng Anh, bỏ phần dịch tiếng Việt trong ngoặc
    $industryKey = trim((string) ($linkedProject?->eu_industry ?: $linkedSale?->endUserRecord?->industry));
    $euIndustry = trim(preg_replace('/\s*\([^()]*\)$/u', '', \App\Http\Controllers\ProjectController::INDUSTRIES[$industryKey] ?? $industryKey));

    // Bản xem trước là HTML nên hiện số đã tính; file Excel giữ công thức
    $isPreview = $isPreview ?? false;
    $previewTotal = 0;
@endphp

<table style="font-family: Arial; font-size: 9pt;">
    {{-- Row 1: PURCHASE ORDER --}}
    <tr>
        <td colspan="9" style="font-weight: bold; font-size: 16pt; font-family: 'Times New Roman';">PURCHASE ORDER</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 2: Order No and Date --}}
    <tr>
        <td colspan="4" style="font-weight: normal; color: #000000; font-family: Arial; font-size: 9pt;">(Order No.: {{ $po->code }})</td>
        <td colspan="5" style="text-align: right; font-family: Arial; font-size: 9pt;">PO date: {{ ($po->order_date ?? now())->format('M, dS, Y') }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 3: Blank --}}
    <tr><td colspan="9"></td></tr>
    @php $currentRow++; @endphp

    {{-- Cards: THE BUYER & THE SELLER --}}
    {{-- Row 4 --}}
    <tr>
        <td colspan="4" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;"><u>THE BUYER</u>: {{ $company->buyer_name }}</td>
        <td colspan="5" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;"><u>THE SELLER: {{ $config->seller_name }}</u></td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 5 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Address: {{ $company->buyer_address_line1 }}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Address : {{ $config->seller_address_line1 }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 6 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{{ $company->buyer_address_line2 }}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{{ $config->seller_address_line2 }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 7 --}}
    <tr>
        <td class="keep-space" colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Tel: {{ $company->buyer_tel }}   Fax: {{ $company->buyer_fax }}</td>
        <td class="keep-space" colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Tel: {{ $config->seller_tel }}     Fax : {{ $config->seller_fax }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 8 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Contact: {{ $company->buyer_contact }}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">Contact : {{ $config->seller_contact }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 9 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Bank Account: USD: {{ $company->buyer_bank_account }}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">Beneficary: {{ $config->seller_beneficiary }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 10 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Bank name: {{ $company->buyer_bank_name }}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Address: {{ $config->seller_beneficiary_address }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 11 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Bank Address: {{ $company->buyer_bank_address_line1 }}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Bank account: {{ $config->seller_bank_account }} at {{ $config->seller_bank_name }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 12 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{{ $company->buyer_bank_address_line2 }}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Bank address: {{ $config->seller_bank_address_line1 }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 13 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Swift code: {{ $company->buyer_swift_code }}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{{ $config->seller_bank_address_line2 }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 14 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;"></td>
        <td class="keep-space" colspan="5" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Bank ABA: {{ $config->seller_bank_aba }};  BANK SWIFT CODE: {{ $config->seller_swift_code }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Cards: SHIP TO & INVOICE TO --}}
    {{-- Row 15 --}}
    <tr>
        <td colspan="4" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;"><u>SHIP TO: {{ $company->ship_to_name }}</u></td>
        <td colspan="5" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;"><u>INVOICE TO</u>: {{ $company->invoice_to_name }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 16 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Address: {{ $company->ship_to_address_line1 }}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Address: {{ $company->invoice_to_address_line1 }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 17 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{{ $company->ship_to_address_line2 }}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{{ $company->invoice_to_address_line2 }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 18 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Attn.: {{ $company->ship_to_attn }}</td>
        <td colspan="5" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;">-Attn.: {{ $company->invoice_to_attn }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 19 --}}
    <tr>
        <td colspan="4" style="font-weight: bold; font-family: Arial; border: 1px solid #000000;">Port of loading: {{ $config->port_loading }}</td>
        <td colspan="5" style="font-family: Arial; border: 1px solid #000000;"><b>Port of discharge</b>: {{ $config->port_discharge }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 20 --}}
    <tr><td colspan="9"></td></tr>
    @php $currentRow++; @endphp

    {{-- Row 21 --}}
    <tr>
        <td colspan="9" style="font-weight: bold; text-decoration: underline; font-family: Arial;">Equipment description, Part number, Quantity, Prices:</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Table Header --}}
    {{-- Row 22 --}}
    <tr>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">Item</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">SKU</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">Qty</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">S/N</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">Quote ID</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">Unit PriceList<br>(US$)</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">Discount<br>Approved (%)</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">Unit Price</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">Total Net Price<br>(US$)</th>
    </tr>
    @php $currentRow++; @endphp

    {{-- Loop Items --}}
    @php
        $startItemRow = $currentRow;
    @endphp

    @foreach($po->items as $index => $item)
        @php
            $itemRow = $currentRow;
            $discountPctDecimal = ($item->discount_percent ?? 0) / 100;
            // Back-calculate list price if there's a discount, otherwise use unit_price
            $listPrice = ($item->discount_percent > 0 && $item->discount_percent < 100)
                ? ($item->unit_price / (1 - $discountPctDecimal))
                : $item->unit_price;

            $snVal = $item->serial_number ?: ($item->saleOrderRequestItem->serial_number ?? '');
            // Serial có thể lưu dạng mảng JSON
            $snDecoded = is_string($snVal) ? json_decode($snVal, true) : $snVal;
            if (is_array($snDecoded)) {
                $snVal = implode(', ', array_filter($snDecoded, 'is_scalar'));
            }
            if (!$snVal) {
                $snVal = 'New Buy';
            }

            $quoteIdVal = trim((string) ($po->quote_id ?? ''));
            $tradeupIdVal = trim((string) ($po->tradeup_id ?? ''));
            if ($quoteIdVal !== '' && $tradeupIdVal !== '') {
                $quoteDisplay = $quoteIdVal . ' / ' . $tradeupIdVal;
            } elseif ($quoteIdVal !== '') {
                $quoteDisplay = $quoteIdVal;
            } elseif ($tradeupIdVal !== '') {
                $quoteDisplay = $tradeupIdVal;
            } else {
                $quoteDisplay = 'New Buy';
            }

            $netUnit = round(round($listPrice, 2) * (1 - $discountPctDecimal), 2);
            $netTotal = round($netUnit * (int) $item->quantity, 2);
            $previewTotal += $netTotal;
        @endphp
        <tr>
            <td style="text-align: center; border: 1px solid #000000; font-family: Arial;">{{ $index + 1 }}</td>
            <td style="text-align: left; border: 1px solid #000000; font-family: Arial;">{{ $item->product_name ?: ($item->product->code ?? '') }}</td>
            <td style="text-align: center; border: 1px solid #000000; font-family: Arial;">{{ (int)$item->quantity }}</td>
            <td style="text-align: center; border: 1px solid #000000; font-family: Arial;">{{ $snVal }}</td>
            <td style="text-align: center; border: 1px solid #000000; font-family: Arial;">{{ $quoteDisplay }}</td>
            <td style="text-align: right; border: 1px solid #000000; font-family: Arial;">{{ $isPreview ? '$' . number_format($listPrice, 2) : number_format($listPrice, 2, '.', '') }}</td>
            <td style="text-align: right; border: 1px solid #000000; font-family: Arial;">{{ $isPreview ? number_format($item->discount_percent ?? 0, 2) . '%' : $discountPctDecimal }}</td>
            <td style="text-align: right; border: 1px solid #000000; font-family: Arial;">{{ $isPreview ? '$' . number_format($netUnit, 2) : "=ROUND(F{$itemRow}*(1-G{$itemRow}),2)" }}</td>
            <td style="text-align: right; border: 1px solid #000000; font-family: Arial;">{{ $isPreview ? '$' . number_format($netTotal, 2) : "=ROUND(H{$itemRow}*C{$itemRow},2)" }}</td>
        </tr>
        @php $currentRow++; @endphp
    @endforeach

    @php
        $endItemRow = $currentRow - 1;
    @endphp

    {{-- Grand Total --}}
    <tr>
        <td colspan="8" style="text-align: right; font-weight: bold; border: 1px solid #000000; font-family: Arial;">GRAND TOTAL (US$):</td>
        <td style="text-align: right; font-weight: bold; border: 1px solid #000000; font-family: Arial;">{{ $isPreview ? '$' . number_format($previewTotal, 2) : "=SUM(I{$startItemRow}:I{$endItemRow})" }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Say in words --}}
    <tr>
        <td colspan="9" style="font-style: italic; border: 1px solid #000000; padding: 6px 10px; font-family: Arial;">
            Say in words: {{ \App\Helpers\NumberHelper::currencyToEnglishWords($po->total_foreign ?? $po->total) }}
        </td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Notes Section (theo form Fortinet mới). Thêm/bớt dòng ở đây thì sửa lại vị trí dòng trong FortinetPurchaseOrderExport::styles --}}
    <tr>
        <td style="font-weight: bold; background-color: #FFFF00; font-family: Arial;">Note:</td>
        <td colspan="8"></td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td style="font-weight: bold; font-family: Arial; text-align: left;">1</td>
        <td style="font-weight: bold; font-family: Arial;">CPQ:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">{{ $po->cpq_number }}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td style="font-weight: bold; font-family: Arial; text-align: left;">2</td>
        <td colspan="8" style="font-weight: bold; font-family: Arial;">End-User</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">End-User Name:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">{{ $euName }}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">Website:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;"></td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">Address:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">{{ $euAddress }}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">Line of Business:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">{{ $euIndustry }}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td style="font-weight: bold; font-family: Arial; text-align: left;">3</td>
        <td colspan="8" style="font-weight: bold; font-family: Arial;">Reseller</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">Reseller Name:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">{{ $siName }}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">Reseller POS ID:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">{{ $posId }}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">Reseller country:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">VIETNAM</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td style="font-weight: bold; font-family: Arial; text-align: left;">4</td>
        <td colspan="8" style="font-weight: bold; font-family: Arial;">Order Detail:</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">Stocking Order:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">NO - For Internal Use</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">Partial Shipment Allowed:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">NO</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;"></td>
        <td colspan="7" style="font-family: Arial; text-align: left;">Shipment Complete &amp; Invoice Complete required (both Hardware &amp; License).</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td style="font-weight: bold; font-family: Arial; text-align: left;">5</td>
        <td colspan="8" style="font-weight: bold; font-family: Arial;">Commercial Terms</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td colspan="8" style="font-family: Arial;"><b>Delivery Term:</b> Ex-Works, ASAP. All above-prices are based on the Ex-Works delivery term in accordance with INCOTERMS 2020.</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td colspan="8" style="font-family: Arial;"><b>Payment term:</b> by T/T, NET 45 DAYS FROM THE INVOICE DATE.</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td colspan="8" style="font-family: Arial;"><b>Currency:</b> All prices are in USD</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td colspan="8" style="font-family: Arial;"><b>Warranty time:</b> in accordance with manufacturer's standard</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td colspan="8" style="font-family: Arial;"><b>Documents required:</b> Invoice, Packing list, Cert of Origin (C/O), Cert of Quantity (CQ)</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td style="font-weight: bold; font-family: Arial; text-align: left;">6</td>
        <td colspan="8" style="font-weight: bold; font-family: Arial;">Other request:</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">COO request:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">COO Taiwan, only for main equipment.</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">Year of manufacturing:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">FY2026/FY2027</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td style="font-family: Arial;">Show information in C.Q:</td>
        <td colspan="7" style="font-family: Arial; text-align: left;">EU name, Year of manufacturing, Place of manufacturing. Original copy required</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td style="font-weight: bold; font-family: Arial; text-align: left;">7</td>
        <td colspan="8" style="font-weight: bold; font-family: Arial;">Forwarder:</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td></td>
        <td colspan="8" style="font-family: Arial;"><u>Hardware Shipments:</u><br><u>Freight Carrier Name and Contact Information in Taipei, Taiwan</u><br><u>Forwarder name:</u> AOF CARGO LOGISTICS CO.,LTD.<br><u>Forwarder Address:</u> Rm. A2, 17F., No. 497, Zhongming S. Rd., West Dist., Taichung City 40347 Taiwan (R.O.C.)<br><u>Phone number:</u> 886-04-2375-1189#685<br><u>Fax number:</u> +886-4-2375-1369<br><u>Contact name:</u> DORA CHANG (TXG CS)<br><u>Contact email:</u> tpecs226@aif.com.tw</td>
    </tr>
    @php $currentRow++; @endphp

    <tr><td colspan="9"></td></tr>
    @php $currentRow++; @endphp

    {{-- Signatures --}}
    <tr>
        <td></td>
        <td colspan="3" style="font-weight: bold; font-family: Arial;">Confirmed by {{ preg_replace('/,?\s+INC\.?$/i', '', (string) $config->seller_name) }}</td>
        <td colspan="5" style="text-align: right; font-weight: bold; font-family: Arial;">{{ $company->company_full_name }}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4"></td>
        <td colspan="5" style="text-align: right; font-weight: bold; font-family: Arial;">{{ $company->signer_title }}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- signature spacer --}}
    <tr><td colspan="9" style="height: 60px;"></td></tr>
    @php $currentRow += 3; @endphp

    <tr>
        <td colspan="4"></td>
        <td colspan="5" style="text-align: right; font-weight: bold; font-family: Arial;">{{ $company->signer_name }}</td>
    </tr>
    @php $currentRow++; @endphp
</table>
</body>
</html>
