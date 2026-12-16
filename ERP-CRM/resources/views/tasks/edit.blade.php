@extends('layouts.app')

@section('title', 'Sửa công việc ' . $task->code)
@section('page-title', 'Sửa công việc')

@section('content')
<form method="POST" action="{{ route('tasks.update', $task) }}" class="max-w-4xl mx-auto space-y-4">
    @csrf
    @method('PUT')

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-base font-bold text-gray-900">{{ $task->code }}</h2>
            <span class="px-2 py-0.5 rounded text-xs font-semibold whitespace-nowrap {{ \App\Models\Task::statusBadgeClass($task->status) }}">{{ $task->status_label }}</span>
        </div>

        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">Tên công việc <span class="text-red-500">*</span></label>
            <input type="text" name="title" value="{{ old('title', $task->title) }}" required maxlength="255"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Hạn hoàn thành <span class="text-red-500">*</span></label>
                <div class="flex gap-2">
                    <input type="date" name="due_date" value="{{ old('due_date', $task->due_at->format('Y-m-d')) }}" required
                        class="flex-1 min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                    <input type="time" name="due_time" value="{{ old('due_time', $task->due_has_time ? $task->due_at->format('H:i') : '') }}"
                        class="w-28 border border-gray-300 rounded-lg px-2 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                </div>
                @if(!$task->original_due_at->equalTo($task->due_at))
                    <p class="text-xs text-gray-500 mt-1">Hạn gốc: {{ $task->original_due_at->format($task->due_has_time ? 'd/m/Y H:i' : 'd/m/Y') }}</p>
                @endif
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Ngày bắt đầu</label>
                <input type="date" name="start_date" value="{{ old('start_date', $task->start_date?->format('Y-m-d')) }}"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Mức ưu tiên</label>
                <select name="priority" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                    @foreach(\App\Models\Task::PRIORITIES as $key => $label)
                        <option value="{{ $key }}" @selected(old('priority', $task->priority) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Yêu cầu nghiệm thu</label>
                <select name="requires_review" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none"
                    @disabled($task->status === \App\Models\Task::STATUS_PENDING_REVIEW)>
                    <option value="0" @selected(!old('requires_review', $task->requires_review))>Không</option>
                    <option value="1" @selected(old('requires_review', $task->requires_review))>Có</option>
                </select>
                @if($task->status === \App\Models\Task::STATUS_PENDING_REVIEW)
                    <input type="hidden" name="requires_review" value="1">
                    <p class="text-xs text-gray-500 mt-1">Đang chờ nghiệm thu, không tắt được.</p>
                @endif
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Báo cáo tiến độ</label>
                <select name="report_frequency" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                    @foreach(\App\Models\Task::REPORT_FREQUENCIES as $key => $label)
                        <option value="{{ $key }}" @selected(old('report_frequency', $task->report_frequency) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">Mô tả</label>
            <textarea name="description" rows="5"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">{{ old('description', $task->description) }}</textarea>
        </div>
        <p class="text-xs text-gray-500">Người nhận, người phối hợp, checklist và tài liệu chỉnh ở trang chi tiết công việc.</p>
    </div>

    <div class="flex items-center justify-end gap-2">
        <a href="{{ route('tasks.show', $task) }}" class="px-4 py-2 text-sm font-semibold text-gray-600 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Hủy</a>
        <button type="submit" class="px-5 py-2 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90 shadow-sm">
            <i class="fas fa-save mr-1.5"></i>Lưu
        </button>
    </div>
</form>
@endsection
