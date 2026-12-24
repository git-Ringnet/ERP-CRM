{{-- Nội dung tab "Theo dõi PO (theo hãng)": cùng dữ liệu với file Excel (PurchaseOrderLedgerExport::data) --}}
@php
    use App\Exports\PurchaseOrderLedgerExport as Ledger;

    $colTypes = ['B' => 'number', 'F' => 'number', 'H' => 'date', 'J' => 'number', 'M' => 'number', 'N' => 'number', 'O' => 'number', 'P' => 'number'];
    $right = ['M', 'O', 'P'];
    $left = ['I', 'K', 'R', 'S', 'T', 'U'];
    $money = function ($value, bool $isVnd) {
        if ($value === null) {
            return '';
        }
        if ((float) $value == 0) {
            return '-';
        }

        return ($value < 0 ? '-' : '') . ($isVnd ? number_format(abs($value)) . ' ₫' : '$' . number_format(abs($value), 2));
    };
@endphp

<div class="flex flex-wrap gap-1.5 mb-3">
    @foreach($sheets as $i => $sheet)
        <button type="button" class="po-ledger-btn {{ $i === 0 ? 'is-active' : '' }}" data-ledger-sheet="{{ $i }}">
            {{ $sheet['title'] }} ({{ collect($sheet['rows'])->whereNotNull('values')->where('is_cost', '!=', true)->count() }})
        </button>
    @endforeach
    <button type="button" class="po-ledger-btn" data-ledger-sheet="note">Note ({{ count($notes) }})</button>
</div>

@foreach($sheets as $i => $sheet)
    <div class="po-ledger-sheet {{ $i === 0 ? '' : 'hidden' }}" data-ledger-panel="{{ $i }}">
        <h4 class="text-sm font-bold text-gray-800 mb-2">{{ $sheet['heading'] }}</h4>
        <div class="po-ledger-scroll">
            <table class="po-ledger-table has-excel-filter" id="po-ledger-{{ $i }}">
                <thead>
                    <tr>
                        @foreach(Ledger::HEADERS as $col => [$label, $width])
                            <th data-col-type="{{ $colTypes[$col] ?? 'text' }}" style="min-width: {{ max(60, round($width * 6.5)) }}px">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($sheet['rows'] as $row)
                        @if(isset($row['quarter']))
                            <tr class="excel-group-row"><td colspan="{{ count(Ledger::HEADERS) }}"><span>{{ $row['quarter'] }}</span></td></tr>
                        @else
                            <tr @class(['italic text-gray-600' => !empty($row['is_cost'])])>
                                @foreach(Ledger::HEADERS as $col => $header)
                                    @php
                                        $value = $row['values'][$col];
                                        $text = match (true) {
                                            $col === 'H' => $value?->format('d/m/Y'),
                                            in_array($col, $right, true) => $money($value, $row['is_vnd']),
                                            $col === 'N' => $value === null ? '' : number_format($value * 100, 2) . '%',
                                            default => $value,
                                        };
                                    @endphp
                                    <td class="{{ in_array($col, $right, true) ? 'is-right' : (in_array($col, $left, true) ? '' : 'is-center') }}">@if($col === 'G')<a href="{{ route('purchase-orders.show', $row['po_id']) }}" target="_blank" class="text-blue-600 font-semibold hover:underline">{{ $text }}</a>@elseif($col === 'E' && $row['fully_stocked'])<span class="text-green-700 font-bold">{{ $text }}</span>@else{{ $text }}@endif</td>
                                @endforeach
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="{{ count(Ledger::HEADERS) }}" class="is-center" style="padding: 2rem">Không có PO nào trong khoảng thời gian và bộ lọc đang chọn</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endforeach

<div class="po-ledger-sheet hidden" data-ledger-panel="note">
    <div class="po-ledger-scroll">
        <table class="po-ledger-table has-excel-filter" id="po-ledger-note">
            <thead>
                <tr>
                    @foreach(Ledger::NOTE_HEADERS as $col => [$label, $width])
                        <th data-col-type="{{ $col === 'A' ? 'number' : 'text' }}" style="min-width: {{ max(60, round($width * 6.5)) }}px">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($notes as $i => $note)
                    <tr>
                        <td class="is-center">{{ $i + 1 }}</td>
                        @foreach($note as $value)
                            <td>{{ $value }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count(Ledger::NOTE_HEADERS) }}" class="is-center" style="padding: 2rem">Không có note nào</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
