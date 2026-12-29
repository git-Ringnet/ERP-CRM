<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    @if(isset($isPreview) && $isPreview)
        <title>Sale Contract - {{ $po->code }}</title>
        <style>
            body { margin: 24px; }
            table { border-collapse: collapse; width: 1060px; }
            td, th { padding: 3px 4px; }
        </style>
    @endif
    @if($isEditor ?? false)
        @include('suppliers.partials.po-editor-style')
    @endif
</head>
<body style="font-family: Arial; font-size: 9pt;">
@php
    $company = $t->company;
    $currentRow = 1;
    $bannerPath = $t->bannerPath();
@endphp

<table style="font-family: Arial; font-size: 9pt;">
    {{-- Rows 1-6: Header Info --}}
    @if($bannerPath)
        {{-- Banner image mode: single image spans full header --}}
        <tr>
            @if(isset($isPreview) && $isPreview)
                <td colspan="7" style="text-align: center; vertical-align: middle; padding: 0;">
                    <img class="po-banner" src="{{ asset($bannerPath) }}" style="max-height: 150px; max-width: 100%; height: auto; object-fit: contain;">
                </td>
            @else
                {{-- Excel mode: empty cells; Drawing overlay will be applied by the Export class --}}
                <td colspan="7" style="height: 20px;"></td>
            @endif
        </tr>
        @if(isset($isPreview) && $isPreview)
            {{-- Xem trước: ảnh nằm gọn trong một dòng --}}
        @else
            <tr><td colspan="7" style="height: 20px;"></td></tr>
            @php $currentRow++; @endphp
            <tr><td colspan="7" style="height: 20px;"></td></tr>
            @php $currentRow++; @endphp
            <tr><td colspan="7" style="height: 20px;"></td></tr>
            @php $currentRow++; @endphp
            <tr><td colspan="7" style="height: 20px;"></td></tr>
            @php $currentRow++; @endphp
            <tr><td colspan="7" style="height: 20px;"></td></tr>
            @php $currentRow++; @endphp
        @endif
        @php $currentRow++; @endphp
    @else
        {{-- Text-based header fallback (no banner uploaded) --}}
        <tr>
            @if(isset($isPreview) && $isPreview)
                <td colspan="3" rowspan="6" style="text-align: center; vertical-align: middle;">
                    @if($company->header_logo_path && file_exists(public_path($company->header_logo_path)))
                        <img src="{{ asset($company->header_logo_path) }}" style="max-height: 80px; max-width: 180px;">
                    @endif
                </td>
            @else
                <td></td>
                <td></td>
                <td></td>
            @endif
            <td colspan="4" style="font-weight: bold; font-size: 14pt; color: #153E7E; font-family: Arial; text-align: left;">
                {{ $t->companyValue('company_full_name') ?: 'TECH HORIZON CORP' }}
            </td>
        </tr>
        @php $currentRow++; @endphp

        <tr>
            @if(!isset($isPreview) || !$isPreview)
                <td></td>
                <td></td>
                <td></td>
            @endif
            <td colspan="4" style="font-size: 8pt; font-weight: bold; font-family: Arial; text-align: left;">HCMC OFFICE</td>
        </tr>
        @php $currentRow++; @endphp

        <tr>
            @if(!isset($isPreview) || !$isPreview)
                <td></td>
                <td></td>
                <td></td>
            @endif
            <td colspan="4" style="font-size: 8pt; font-family: Arial; text-align: left;">{!! $t->company('hcmc_address') !!}</td>
        </tr>
        @php $currentRow++; @endphp

        <tr>
            @if(!isset($isPreview) || !$isPreview)
                <td></td>
                <td></td>
                <td></td>
            @endif
            <td colspan="4" style="font-size: 8pt; font-weight: bold; font-family: Arial; text-align: left;">HANOI BRANCH</td>
        </tr>
        @php $currentRow++; @endphp

        <tr>
            @if(!isset($isPreview) || !$isPreview)
                <td></td>
                <td></td>
                <td></td>
            @endif
            <td colspan="4" style="font-size: 8pt; font-family: Arial; text-align: left;">{!! $t->company('hanoi_address') !!}</td>
        </tr>
        @php $currentRow++; @endphp

        <tr>
            @if(!isset($isPreview) || !$isPreview)
                <td></td>
                <td></td>
                <td></td>
            @endif
            <td colspan="4" style="font-size: 8pt; font-family: Arial; text-align: left;">{!! $t->text('lbl_website', 'Website') !!}: {!! $t->company('website') !!} | Email: {!! $t->company('email') !!} | Tel: {!! $t->company('phone') !!}</td>
        </tr>
        @php $currentRow++; @endphp
    @endif

    {{-- Separation line --}}
    <tr>
        <td colspan="7" style="border-bottom: 2px solid #1E3A8A; height: 5px;"></td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Title: SALE CONTRACT --}}
    <tr>
        <td colspan="7" style="text-align: center; font-weight: bold; font-size: 16pt; font-family: 'Times New Roman'; height: 35px; vertical-align: middle;">
            {!! $t->text('title', "SALE CONTRACT") !!}
        </td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="text-align: left; font-family: Arial; font-size: 9pt; font-weight: bold;">
            (Order No.: {{ $po->code }})
        </td>
        <td colspan="3" style="text-align: right; font-family: Arial; font-size: 9pt; font-weight: bold;">
            PO date: {{ date('m-d-Y') }}
        </td>
    </tr>
    @php $currentRow++; @endphp

    <tr><td colspan="7"></td></tr>
    @php $currentRow++; @endphp

    {{-- Cards: THE BUYER & THE SELLER --}}
    <tr>
        <td colspan="4" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_buyer_name', 'THE BUYER') !!}: {!! $t->company('buyer_name') !!}</td>
        <td colspan="3" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_seller_name', 'THE SELLER') !!}: {!! $t->seller('seller_name') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_buyer_address_line1', '-Address') !!}: {!! $t->company('buyer_address_line1') !!}</td>
        <td colspan="3" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_seller_address_line1', '-Address') !!}: {!! $t->seller('seller_address_line1') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->company('buyer_address_line2') !!}</td>
        <td colspan="3" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->seller('seller_address_line2') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_buyer_tel', '-Tel') !!}: {!! $t->company('buyer_tel') !!} Fax: {!! $t->company('buyer_fax') !!}</td>
        <td colspan="3" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_seller_tel', '-Tel') !!}: {!! $t->seller('seller_tel') !!} Fax: {!! $t->seller('seller_fax') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_buyer_contact', '-Contact') !!}: {!! $t->company('buyer_contact') !!}</td>
        <td colspan="3" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_seller_contact', '-Contact') !!}: {!! $t->seller('seller_contact') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_buyer_bank_account', '-Bank Account') !!}: USD: {!! $t->company('buyer_bank_account') !!}</td>
        <td colspan="3" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_seller_beneficiary', '-Beneficiary') !!}: {!! $t->seller('seller_beneficiary') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_buyer_bank_name', '-Bank name') !!}: {!! $t->company('buyer_bank_name') !!}</td>
        <td colspan="3" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_seller_beneficiary_address', '-Address') !!}: {!! $t->seller('seller_beneficiary_address') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_buyer_bank_address_line1', '-Bank Address') !!}: {!! $t->company('buyer_bank_address_line1') !!}</td>
        <td colspan="3" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_seller_bank_name', '-Bank') !!}: {!! $t->seller('seller_bank_name') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->company('buyer_bank_address_line2') !!}</td>
        <td colspan="3" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_seller_bank_account', '-Bank account') !!}: {!! $t->seller('seller_bank_account') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_buyer_swift_code', '-Swift code') !!}: {!! $t->company('buyer_swift_code') !!}</td>
        <td colspan="3" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_seller_bank_address_line1', '-Bank address') !!}: {!! $t->seller('seller_bank_address_line1') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;"></td>
        <td colspan="3" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">
            {!! $t->text('lbl_seller_swift_code', '-BANK SWIFT CODE') !!}: {!! $t->seller('seller_swift_code') !!}
            @if($t->editing || $t->sellerValue('seller_bank_address_line2') !== '')
                <br>{!! $t->seller('seller_bank_address_line2') !!}
            @endif
        </td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Cards: SHIP TO & INVOICE TO --}}
    <tr>
        <td colspan="4" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_ship_to_name', 'SHIP TO') !!}: {!! $t->company('ship_to_name') !!}</td>
        <td colspan="3" style="font-weight: bold; font-family: Arial; border-top: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_invoice_to_name', 'INVOICE TO') !!}: {!! $t->company('invoice_to_name') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_ship_to_address_line1', '-Address') !!}: {!! $t->company('ship_to_address_line1') !!}</td>
        <td colspan="3" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_invoice_to_address_line1', '-Address') !!}: {!! $t->company('invoice_to_address_line1') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->company('ship_to_address_line2') !!}</td>
        <td colspan="3" style="font-family: Arial; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->company('invoice_to_address_line2') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_ship_to_attn', '-Attn') !!}: {!! $t->company('ship_to_attn') !!}</td>
        <td colspan="3" style="font-family: Arial; border-bottom: 1px solid #000000; border-left: 1px solid #000000; border-right: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_invoice_to_attn', '-Attn') !!}: {!! $t->company('invoice_to_attn') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-weight: bold; font-family: Arial; border: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_port_loading', 'Port of loading') !!}: {!! $t->seller('port_loading') !!}</td>
        <td colspan="3" style="font-weight: bold; font-family: Arial; border: 1px solid #000000; vertical-align: middle;">{!! $t->text('lbl_port_discharge', 'Port of discharge') !!}: {!! $t->seller('port_discharge') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr><td colspan="7"></td></tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="7" style="font-family: Arial; font-size: 9.5pt; vertical-align: middle;">
            {!! $t->text('intro', "It's mutually agreed on that the Buyer wishes to buy and the Seller agrees to sell the following commodities under the terms and conditions hereunder stipulated:") !!}
        </td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="7" style="font-weight: bold; text-decoration: underline; font-family: Arial; vertical-align: middle; text-align: left;">
            {!! $t->text('items_title', "Equipment description, Part number, Quantity, Prices:") !!}
        </td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="7" style="height: 15px;"></td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Đơn vị tiền theo loại tiền giá nhập của PO --}}
    @php
        $poIsVnd = $po->isVndPriced();
        $moneyUnit = $poIsVnd ? 'VND' : 'US$';
        $moneyDecimals = $poIsVnd ? 0 : 2;
    @endphp
    {{-- Items Table Header --}}
    <tr>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_1', 'ITEM') !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_2', 'Goods Description') !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_3', 'Model/Part') !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_4', 'Project ID') !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_5', 'Unit Price') !!}<br>({{ $moneyUnit }})</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_6', 'QTY') !!}</th>
        <th style="font-weight: bold; text-align: center; vertical-align: middle; border: 1px solid #000000; font-family: Arial;">{!! $t->text('col_7', 'Total Net Price') !!}<br>({{ $moneyUnit }})</th>
    </tr>
    @php $currentRow++; @endphp

    {{-- Items loop --}}
    @php
        $startItemRow = $currentRow;
    @endphp

    @foreach($po->items as $index => $item)
        @php
            $itemRow = $currentRow;
        @endphp
        <tr>
            <td style="text-align: center; border: 1px solid #000000; font-family: Arial; vertical-align: middle;">{{ sprintf('%02d', $index + 1) }}</td>
            <td style="text-align: left; border: 1px solid #000000; font-family: Arial; vertical-align: middle;">{{ $item->product_name ?: ($item->product->code ?? '') }}</td>
            <td style="text-align: center; border: 1px solid #000000; font-family: Arial; vertical-align: middle;">{{ $item->product->code ?? '' }}</td>
            <td style="text-align: center; border: 1px solid #000000; font-family: Arial; vertical-align: middle;"></td>
            <td style="text-align: right; border: 1px solid #000000; font-family: Arial; vertical-align: middle;">{{ number_format($item->unit_price, 2, '.', '') }}</td>
            <td style="text-align: center; border: 1px solid #000000; font-family: Arial; vertical-align: middle;">{{ (int)$item->quantity }}</td>
            <td style="text-align: right; border: 1px solid #000000; font-family: Arial; vertical-align: middle;">
                @if(isset($isPreview) && $isPreview)
                    {{ number_format($item->unit_price * $item->quantity, $moneyDecimals, '.', ',') }}
                @else
                    =E{{ $itemRow }}*F{{ $itemRow }}
                @endif
            </td>
        </tr>
        @php $currentRow++; @endphp
    @endforeach

    @php
        $endItemRow = $currentRow - 1;
    @endphp

    {{-- Grand Total --}}
    <tr>
        <td colspan="6" style="text-align: right; font-weight: bold; border: 1px solid #000000; font-family: Arial; vertical-align: middle;">{!! $t->text('grand_total', 'TOTAL (EX-WORKS)') !!} ({{ $moneyUnit }}):</td>
        <td style="text-align: right; font-weight: bold; border: 1px solid #000000; background-color: #FFF2CC; font-family: Arial; vertical-align: middle;">
            @if(isset($isPreview) && $isPreview)
                {{ number_format($po->items->sum(function($item) { return $item->unit_price * $item->quantity; }), $moneyDecimals, '.', ',') }}
            @else
                =SUM(G{{ $startItemRow }}:G{{ $endItemRow }})
            @endif
        </td>
    </tr>
    @php $currentRow++; @endphp

    {{-- Say in words --}}
    <tr>
        <td colspan="7" style="font-weight: bold; font-style: italic; border: 1px solid #000000; background-color: #FFFF00; padding: 6px 10px; font-family: Arial; vertical-align: middle;">
            Say in words: {{ \App\Helpers\NumberHelper::currencyToEnglishWords($po->total_foreign ?? $po->total, $poIsVnd ? 'VND' : 'USD') }}
        </td>
    </tr>
    @php $currentRow++; @endphp

    <tr><td colspan="7"></td></tr>
    @php $currentRow++; @endphp

    {{-- Điều khoản: lấy từ mẫu PO (chỉnh trên giao diện), file Excel định dạng theo cùng danh sách này --}}
    @foreach($t->noteLines() as $line)
        <tr>
            @foreach($line as $row)
                <td colspan="{{ count($line) === 1 ? 7 : ($loop->first ? 4 : 3) }}" style="font-family: Arial; vertical-align: middle;">@if($row['type'] === 'term'){{ $row['no'] }}. @if($t->editing || $row['label'] !== '')<u>{!! $t->note($row, 'label') !!}</u>: @endif @endif{!! $t->note($row, 'value') !!}</td>
            @endforeach
        </tr>
    @endforeach

    <tr><td colspan="7"></td></tr>
    @php $currentRow++; @endphp

    {{-- Signatures --}}
    <tr>
        <td colspan="4" style="font-weight: bold; font-family: Arial; text-align: center; vertical-align: middle;">{!! $t->text('confirmed_by', 'confirm by ' . $t->sellerValue('seller_name')) !!}</td>
        <td colspan="3" style="font-weight: bold; font-family: Arial; text-align: center; vertical-align: middle;">{!! $t->company('company_full_name') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4" style="font-weight: bold; font-family: Arial; text-align: center; vertical-align: middle;">{!! $t->text('seller_signer_title', 'Manager') !!}</td>
        <td colspan="3" style="font-weight: bold; font-family: Arial; text-align: center; vertical-align: middle;">{!! $t->company('signer_title') !!}</td>
    </tr>
    @php $currentRow++; @endphp

    {{-- signature spacer --}}
    <tr><td colspan="7" style="height: 50px;"></td></tr>
    @php $currentRow++; @endphp

    <tr>
        <td colspan="4"></td>
        <td colspan="3" style="font-weight: bold; font-family: Arial; text-align: center; vertical-align: middle;">{!! $t->company('signer_name') !!}</td>
    </tr>
    @php $currentRow++; @endphp
</table>
</body>
</html>
