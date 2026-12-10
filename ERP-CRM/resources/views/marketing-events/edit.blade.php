@extends('layouts.app')
@section('title', 'Chỉnh sửa: ' . $marketingEvent->title)
@section('page-title', 'Chỉnh sửa sự kiện Marketing')

@section('content')
<div class="">
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-6 flex items-center gap-2">
            <i class="fas fa-edit text-purple-500"></i>Chỉnh sửa sự kiện
        </h2>
        @if($marketingEvent->isPostApprovalEditable())
            <div class="mb-5 p-3 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-800">
                <i class="fas fa-info-circle mr-1"></i>
                Sự kiện đang ở trạng thái <strong>{{ $marketingEvent->status_label }}</strong>: lưu thay đổi sẽ giữ nguyên trạng thái, không phải gửi duyệt lại. Mọi thay đổi đều được ghi lịch sử.
                @if($marketingEvent->isCompleted())
                    Số liệu quyết toán (chi phí thực tế, thực tế từng Hãng, trừ quỹ) không đổi ở đây, muốn sửa thì mở lại <strong>Hoàn thành &amp; Nghiệm thu</strong>.
                @endif
            </div>
        @endif
        <form action="{{ route('marketing-events.update', $marketingEvent) }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf @method('PUT')
            @include('marketing-events._form')
            <div class="flex gap-3 pt-4 border-t border-gray-100">
                <button type="submit" class="px-6 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 font-medium transition-colors">
                    <i class="fas fa-save mr-2"></i> Lưu thay đổi
                </button>
                <a href="{{ route('marketing-events.show', $marketingEvent) }}" class="px-6 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors">Hủy</a>
            </div>
        </form>
    </div>
</div>
@endsection
