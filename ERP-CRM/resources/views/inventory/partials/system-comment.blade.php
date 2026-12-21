{{-- Ghi chú hệ thống: nội dung dài (VD danh sách S/N cả lô license) thu gọn, bấm "Xem thêm" mới hiện đủ --}}
@php
    $comment = trim((string) $comment);
    $previewLength = 120;
@endphp
@if(mb_strlen($comment) <= $previewLength + 30)
    <span class="text-sm text-gray-600">{{ $comment !== '' ? $comment : '-' }}</span>
@else
    <div class="text-sm text-gray-600 min-w-[200px]">
        <span class="comment-short break-words">{{ rtrim(mb_substr($comment, 0, $previewLength)) }}…</span>
        <div class="comment-full hidden max-h-60 overflow-y-auto break-words pr-1">{{ $comment }}</div>
        <button type="button" onclick="toggleComment(this)" aria-expanded="false"
            class="block mt-1 text-xs text-primary font-semibold hover:underline focus:outline-none">Xem thêm</button>
    </div>
@endif
