{{-- Ghi chú lúc nhập hàng (VD: CN, TW, Hàng Demo) để phân biệt hàng cùng mã. $notes: [ghi chú => SL] hoặc danh sách ghi chú --}}
@php $notes = collect($notes ?? [])->filter(fn ($v, $k) => filled(is_int($k) ? $v : $k)); @endphp
@if($notes->isNotEmpty())
    <div class="flex flex-wrap gap-1 mt-1">
        @foreach($notes as $note => $qty)
            @php $label = is_int($note) ? $qty : $note; $count = is_int($note) ? null : $qty; @endphp
            <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-semibold rounded border bg-amber-50 text-amber-800 border-amber-200" title="Ghi chú lúc nhập hàng">
                <i class="fas fa-sticky-note mr-1 text-[9px]"></i>{{ $label }}@if($count !== null)<span class="ml-1 text-amber-600">({{ $count }})</span>@endif
            </span>
        @endforeach
    </div>
@endif
