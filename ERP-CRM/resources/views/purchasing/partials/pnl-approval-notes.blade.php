{{-- PUR-NOTE-001 & PUR-NOTE-002: Hiển thị ghi chú duyệt P&L của Legal / BOD cho PO Team (ẩn hoàn toàn nếu không có ghi chú) --}}
@php
    $validNotes = collect($notes ?? [])->filter(fn ($h) => filled(trim((string) ($h->comment ?? ''))));
@endphp
@if($validNotes->isNotEmpty())
    <div class="mb-3 p-3 bg-indigo-50/70 border border-indigo-200 rounded-lg text-xs text-indigo-950 space-y-1.5">
        <div class="font-bold text-indigo-800 flex items-center gap-1.5">
            <i class="fas fa-clipboard-check text-indigo-600"></i>
            <span>Ghi chú duyệt P&L (Legal / BOD):</span>
        </div>
        @foreach($validNotes as $noteItem)
            @php
                $noteTime = $noteItem->action_at ?? $noteItem->created_at;
            @endphp
            <div class="pl-5 text-gray-800">
                <span class="font-semibold text-indigo-700">{{ $noteItem->level_name ?: ('Cấp ' . $noteItem->level) }}</span>
                — <span class="font-medium">{{ $noteItem->approver_name ?: 'Người duyệt' }}</span>
                @if($noteTime)
                    <span class="text-gray-500">({{ $noteTime->format('d/m/Y H:i') }})</span>
                @endif:
                <span class="italic text-gray-900">"{{ $noteItem->comment }}"</span>
            </div>
        @endforeach
    </div>
@endif
