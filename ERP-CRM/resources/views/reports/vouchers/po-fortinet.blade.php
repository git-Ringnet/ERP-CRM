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
    @if($isEditor ?? false)
        @include('suppliers.partials.po-editor-style')
    @endif
</head>
<body style="font-family: Arial; font-size: 9pt;">
@php
    $currentRow = 1;
    // Bản xem trước là HTML nên hiện số đã tính; file Excel giữ công thức
    $isPreview = $isPreview ?? false;
    $previewTotal = 0;
@endphp

<table style="font-family: Arial; font-size: 9pt;">
    {{-- Row 1: PURCHASE ORDER --}}
    <tr>
        <td colspan="9" style="font-weight: bold; font-size: 16pt; font-family: 'Times New Roman';">{!! $t->text('title', 'PURCHASE ORDER') !!}</td>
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
        <td colspan="4" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;"><u>{!! $t->text('lbl_buyer_name', 'THE BUYER') !!}</u>: {!! $t->company('buyer_name') !!}</td>
        <td colspan="5" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;"><u>{!! $t->text('lbl_seller_name', 'THE SELLER') !!}: {!! $t->seller('seller_name') !!}</u></td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 5 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_buyer_address_line1', '-Address') !!}: {!! $t->company('buyer_address_line1') !!}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_seller_address_line1', '-Address') !!} : {!! $t->seller('seller_address_line1') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 6 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->company('buyer_address_line2') !!}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->seller('seller_address_line2') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 7 --}}
    <tr>
        <td class="keep-space" colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_buyer_tel', '-Tel') !!}: {!! $t->company('buyer_tel') !!}   Fax: {!! $t->company('buyer_fax') !!}</td>
        <td class="keep-space" colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_seller_tel', '-Tel') !!}: {!! $t->seller('seller_tel') !!}     Fax : {!! $t->seller('seller_fax') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 8 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_buyer_contact', '-Contact') !!}: {!! $t->company('buyer_contact') !!}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_seller_contact', 'Contact') !!} : {!! $t->seller('seller_contact') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 9 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_buyer_bank_account', '-Bank Account') !!}: USD: {!! $t->company('buyer_bank_account') !!}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_seller_beneficiary', 'Beneficary') !!}: {!! $t->seller('seller_beneficiary') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 10 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_buyer_bank_name', '-Bank name') !!}: {!! $t->company('buyer_bank_name') !!}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_seller_beneficiary_address', '-Address') !!}: {!! $t->seller('seller_beneficiary_address') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 11 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_buyer_bank_address_line1', '-Bank Address') !!}: {!! $t->company('buyer_bank_address_line1') !!}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_seller_bank_account', '-Bank account') !!}: {!! $t->seller('seller_bank_account') !!} at {!! $t->seller('seller_bank_name') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 12 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->company('buyer_bank_address_line2') !!}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_seller_bank_address_line1', '-Bank address') !!}: {!! $t->seller('seller_bank_address_line1') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 13 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_buyer_swift_code', '-Swift code') !!}: {!! $t->company('buyer_swift_code') !!}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->seller('seller_bank_address_line2') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 14 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;"></td>
        <td class="keep-space" colspan="5" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_seller_bank_aba', '-Bank ABA') !!}: {!! $t->seller('seller_bank_aba') !!};  BANK SWIFT CODE: {!! $t->seller('seller_swift_code') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Cards: SHIP TO & INVOICE TO --}}
    {{-- Row 15 --}}
    <tr>
        <td colspan="4" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;"><u>{!! $t->text('lbl_ship_to_name', 'SHIP TO') !!}: {!! $t->company('ship_to_name') !!}</u></td>
        <td colspan="5" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;"><u>{!! $t->text('lbl_invoice_to_name', 'INVOICE TO') !!}</u>: {!! $t->company('invoice_to_name') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 16 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_ship_to_address_line1', '-Address') !!}: {!! $t->company('ship_to_address_line1') !!}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_invoice_to_address_line1', '-Address') !!}: {!! $t->company('invoice_to_address_line1') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 17 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->company('ship_to_address_line2') !!}</td>
        <td colspan="5" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->company('invoice_to_address_line2') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 18 --}}
    <tr>
        <td colspan="4" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_ship_to_attn', '-Attn.') !!}: {!! $t->company('ship_to_attn') !!}</td>
        <td colspan="5" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000;">{!! $t->text('lbl_invoice_to_attn', '-Attn.') !!}: {!! $t->company('invoice_to_attn') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 19 --}}
    <tr>
        <td colspan="4" style="font-weight: bold; font-family: Arial; border: 1px solid #000000;">{!! $t->text('lbl_port_loading', 'Port of loading') !!}: {!! $t->seller('port_loading') !!}</td>
        <td colspan="5" style="font-family: Arial; border: 1px solid #000000;"><b>{!! $t->text('lbl_port_discharge', 'Port of discharge') !!}</b>: {!! $t->seller('port_discharge') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Row 20 --}}
    <tr><td colspan="9"></td></tr>
    @php $currentRow++; @endphp

    {{-- Row 21 --}}
    <tr>
        <td colspan="9" style="font-weight: bold; text-decoration: underline; font-family: Arial;">{!! $t->text('items_title', 'Equipment description, Part number, Quantity, Prices:') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Table Header --}}
    {{-- Row 22 --}}
    <tr>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_1', "Item") !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_2', "SKU") !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_3', "Qty") !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_4', "S/N") !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_5', "Quote ID") !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_6', "Unit PriceList\n(US\$)") !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_7', "Discount\nApproved (%)") !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_8', "Unit Price") !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_9', "Total Net Price\n(US\$)") !!}</th>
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
        <td colspan="8" style="text-align: right; font-weight: bold; border: 1px solid #000000; font-family: Arial;">{!! $t->text('grand_total', 'GRAND TOTAL (US$):') !!}</td>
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

    {{-- Ghi chú: các dòng lấy từ mẫu PO (chỉnh trên giao diện), file Excel định dạng theo cùng danh sách này --}}
    <tr>
        <td style="font-weight: bold; background-color: #FFFF00; font-family: Arial;">{!! $t->text('note_title', 'Note:') !!}</td>
        <td colspan="8"></td>
    </tr>

    @foreach($t->noteRows() as $row)
        <tr>
            <td style="font-weight: bold; font-family: Arial; text-align: left;">{{ $row['no'] }}</td>
            @if($row['type'] === 'heading' && $row['value'] === '' && !$t->editing)
                <td colspan="8" style="font-weight: bold; font-family: Arial;">{!! $t->note($row, 'label') !!}</td>
            @elseif(in_array($row['type'], ['heading', 'pair']))
                <td style="{{ $row['type'] === 'heading' ? 'font-weight: bold; ' : '' }}font-family: Arial;">{!! $t->note($row, 'label') !!}</td>
                <td colspan="7" style="font-family: Arial; text-align: left;">{!! $t->note($row, 'value') !!}</td>
            @elseif($row['type'] === 'term')
                <td colspan="8" style="font-family: Arial;"><b>{!! $t->note($row, 'label') !!}</b> {!! $t->note($row, 'value') !!}</td>
            @elseif($isPreview && !$t->editing)
                <td colspan="8" style="font-family: Arial;">@foreach(explode("\n", $row['value']) as $line)@php $parts = explode(':', $line, 2); @endphp<u>{{ $parts[0] }}{{ isset($parts[1]) ? ':' : '' }}</u>{{ $parts[1] ?? '' }}@if(!$loop->last)<br>@endif @endforeach</td>
            @else
                <td colspan="8" style="font-family: Arial;">{!! $t->note($row, 'value') !!}</td>
            @endif
        </tr>
    @endforeach

    <tr><td colspan="9"></td></tr>
    @php $currentRow++; @endphp

    {{-- Signatures --}}
    <tr>
        <td></td>
        <td colspan="3" style="font-weight: bold; font-family: Arial;">{!! $t->text('confirmed_by', 'Confirmed by ' . preg_replace('/,?\s+INC\.?$/i', '', $t->sellerValue('seller_name'))) !!}</td>
        <td colspan="5" style="text-align: right; font-weight: bold; font-family: Arial;">{!! $t->company('company_full_name') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4"></td>
        <td colspan="5" style="text-align: right; font-weight: bold; font-family: Arial;">{!! $t->company('signer_title') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- signature spacer --}}
    <tr><td colspan="9" style="height: 60px;"></td></tr>
    @php $currentRow += 3; @endphp

    <tr>
        <td colspan="4"></td>
        <td colspan="5" style="text-align: right; font-weight: bold; font-family: Arial;">{!! $t->company('signer_name') !!}</td>
    </tr>
    @php $currentRow++; @endphp
</table>
</body>
</html>
