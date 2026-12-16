@extends('layouts.app')

@section('title', $task->code . ' - ' . $task->title)
@section('page-title', 'Chi tiết công việc')

@push('styles')
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
@endpush

@section('content')
@php
    $overdue = $task->isOverdue();
    $pendingExt = $task->pendingExtensionRequest;
    $input = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none';
@endphp
<div class="space-y-4" x-data="{ panel: '{{ $errors->any() ? old('_panel', '') : '' }}' }">
    <div>
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('tasks.index') }}" class="text-sm text-gray-500 hover:text-primary"><i class="fas fa-arrow-left mr-1"></i>Danh sách công việc</a>
    </div>

    {{-- Header --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2 mb-1">
                    <span class="text-xs font-mono text-gray-500">{{ $task->code }}</span>
                    <span class="px-2 py-0.5 rounded text-xs font-semibold whitespace-nowrap {{ \App\Models\Task::statusBadgeClass($task->status) }}">{{ $task->status_label }}</span>
                    @if($overdue)<span class="px-2 py-0.5 rounded text-xs font-semibold bg-red-600 text-white">Quá hạn</span>@endif
                    @if($task->status === \App\Models\Task::STATUS_COMPLETED)
                        <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $task->is_late ? 'bg-red-50 text-red-600' : 'bg-green-50 text-green-700' }}">{{ $task->is_late ? 'Trễ hạn' : 'Đúng hạn' }}</span>
                    @endif
                    <span class="px-2 py-0.5 rounded text-xs font-semibold whitespace-nowrap {{ \App\Models\Task::priorityBadgeClass($task->priority) }}">Ưu tiên: {{ $task->priority_label }}</span>
                    @if($task->requires_review)<span class="px-2 py-0.5 rounded text-xs font-semibold bg-purple-50 text-purple-700"><i class="fas fa-clipboard-check mr-0.5"></i>Yêu cầu nghiệm thu</span>@endif
                </div>
                <h1 class="text-lg font-bold text-gray-900 break-words">{{ $task->title }}</h1>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($can['isOwner'] && $task->status === \App\Models\Task::STATUS_TODO)
                    <form method="POST" action="{{ route('tasks.start', $task) }}">@csrf
                        <button class="px-3 py-2 text-sm font-semibold text-white bg-blue-600 rounded-lg hover:bg-blue-700"><i class="fas fa-play mr-1"></i>Bắt đầu thực hiện</button>
                    </form>
                @endif
                @if($can['progress'])
                    <button type="button" @click="panel = panel === 'progress' ? '' : 'progress'" class="px-3 py-2 text-sm font-semibold text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100"><i class="fas fa-chart-line mr-1"></i>Cập nhật tiến độ</button>
                    <button type="button" @click="panel = panel === 'submit' ? '' : 'submit'" class="px-3 py-2 text-sm font-semibold text-white bg-green-600 rounded-lg hover:bg-green-700">
                        <i class="fas fa-paper-plane mr-1"></i>{{ $task->requires_review ? 'Gửi kết quả nghiệm thu' : 'Hoàn thành' }}
                    </button>
                @endif
                @if($can['extension'])
                    <button type="button" @click="panel = panel === 'extension' ? '' : 'extension'" class="px-3 py-2 text-sm font-semibold text-orange-700 bg-orange-50 border border-orange-200 rounded-lg hover:bg-orange-100"><i class="fas fa-calendar-plus mr-1"></i>Đề xuất dời hạn</button>
                @endif
                @if($can['edit'])
                    <a href="{{ route('tasks.edit', $task) }}" class="px-3 py-2 text-sm font-semibold text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"><i class="fas fa-edit mr-1"></i>Sửa</a>
                    <button type="button" @click="panel = panel === 'cancel' ? '' : 'cancel'" class="px-3 py-2 text-sm font-semibold text-red-600 bg-white border border-red-200 rounded-lg hover:bg-red-50"><i class="fas fa-ban mr-1"></i>Hủy việc</button>
                @endif
            </div>
        </div>

        {{-- Banners --}}
        @if($task->status === \App\Models\Task::STATUS_PENDING_ASSIGNMENT)
            <div class="mt-4 rounded-lg bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-800">
                <i class="fas fa-user-tag mr-1"></i>Việc giao cho <b>{{ $task->target_label }}</b>, đang chờ Leader phân công người phụ trách chính.
            </div>
        @endif
        @if($task->status === \App\Models\Task::STATUS_PENDING_REVIEW)
            <div class="mt-4 rounded-lg bg-purple-50 border border-purple-200 px-4 py-3 text-sm text-purple-800">
                <i class="fas fa-clipboard-check mr-1"></i>Kết quả gửi lúc <b>{{ $task->submitted_at?->format('d/m/Y H:i') }}</b>
                {{ $task->submitted_at && $task->submitted_at->gt($task->due_at) ? '(sau hạn)' : '(đúng hạn — không tính trễ dù duyệt sau hạn)' }}, chờ người giao nghiệm thu.
            </div>
        @endif
        @if($task->status === \App\Models\Task::STATUS_CANCELLED)
            <div class="mt-4 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">
                <i class="fas fa-ban mr-1"></i>Đã hủy lúc {{ $task->cancelled_at?->format('d/m/Y H:i') }}. Lý do: {{ $task->cancel_reason }}
            </div>
        @endif

        {{-- Review (người giao nghiệm thu) --}}
        @if($can['review'])
            <div class="mt-4 rounded-lg border border-purple-200 p-4" x-data="{ ret: {{ old('decision') === 'return' ? 'true' : 'false' }} }">
                <p class="text-sm font-semibold text-gray-800 mb-2">Nghiệm thu kết quả</p>
                <form method="POST" action="{{ route('tasks.review', $task) }}" class="space-y-2">
                    @csrf
                    <textarea name="note" rows="2" class="{{ $input }}" :placeholder="ret ? 'Lý do trả lại (bắt buộc)' : 'Nhận xét (không bắt buộc)'">{{ old('note') }}</textarea>
                    <div class="flex gap-2">
                        <button name="decision" value="accept" @click="ret = false" class="px-3 py-2 text-sm font-semibold text-white bg-green-600 rounded-lg hover:bg-green-700"><i class="fas fa-check-double mr-1"></i>Đạt — Hoàn thành</button>
                        <button name="decision" value="return" @click="ret = true" class="px-3 py-2 text-sm font-semibold text-red-700 bg-red-50 border border-red-200 rounded-lg hover:bg-red-100"><i class="fas fa-undo mr-1"></i>Chưa đạt — Trả lại</button>
                    </div>
                </form>
            </div>
        @endif

        {{-- Panels --}}
        @if($can['progress'])
            <div x-show="panel === 'progress'" x-cloak class="mt-4 rounded-lg border border-blue-200 p-4" x-data="{ value: {{ (int) old('progress', $task->progress) }} }">
                <form method="POST" action="{{ route('tasks.progress', $task) }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="_panel" value="progress">
                    <div class="flex items-center gap-3">
                        <label class="text-sm font-semibold text-gray-700 w-28">% hoàn thành</label>
                        <input type="range" name="progress" min="0" max="100" step="5" x-model="value" class="flex-1">
                        <span class="w-12 text-right font-bold text-primary" x-text="value + '%'"></span>
                    </div>
                    <textarea name="note" rows="2" class="{{ $input }}" placeholder="Ghi chú tiến độ">{{ old('note') }}</textarea>
                    <div class="flex items-center justify-between">
                        @if($task->report_frequency !== 'none')
                            <label class="inline-flex items-center gap-1.5 text-sm text-gray-600">
                                <input type="checkbox" name="is_report" value="1" checked class="rounded text-primary"> Gửi làm báo cáo {{ mb_strtolower($task->report_frequency_label) }} cho người giao
                            </label>
                        @else <span></span> @endif
                        <button class="px-3 py-2 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90">Lưu tiến độ</button>
                    </div>
                </form>
            </div>
            <div x-show="panel === 'submit'" x-cloak class="mt-4 rounded-lg border border-green-200 p-4">
                <form method="POST" action="{{ route('tasks.submit', $task) }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <input type="hidden" name="_panel" value="submit">
                    <p class="text-sm text-gray-700">
                        {{ $task->requires_review ? 'Gửi kết quả để người giao nghiệm thu. Thời điểm gửi được ghi nhận để tính đúng hạn.' : 'Xác nhận hoàn thành công việc.' }}
                        @if(now()->gt($task->due_at))<span class="text-red-600 font-semibold">Đã quá hạn, sẽ tính trễ.</span>@endif
                    </p>
                    <textarea name="note" rows="3" class="{{ $input }}" placeholder="Mô tả kết quả">{{ old('note') }}</textarea>
                    <input type="file" name="result_files[]" multiple class="block w-full text-sm text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-gray-100 file:text-gray-700">
                    <div class="text-right">
                        <button class="px-3 py-2 text-sm font-semibold text-white bg-green-600 rounded-lg hover:bg-green-700">{{ $task->requires_review ? 'Gửi kết quả' : 'Xác nhận hoàn thành' }}</button>
                    </div>
                </form>
            </div>
        @endif
        @if($can['extension'])
            <div x-show="panel === 'extension'" x-cloak class="mt-4 rounded-lg border border-orange-200 p-4">
                <form method="POST" action="{{ route('tasks.extensions.store', $task) }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="_panel" value="extension">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm text-gray-700">Hạn hiện tại <b>{{ $task->due_label }}</b> → đề xuất</span>
                        <input type="date" name="new_due_date" value="{{ old('new_due_date') }}" required min="{{ now()->format('Y-m-d') }}" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                        <input type="time" name="new_due_time" value="{{ old('new_due_time') }}" class="border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
                    </div>
                    <textarea name="reason" rows="2" required class="{{ $input }}" placeholder="Lý do cần dời hạn">{{ old('reason') }}</textarea>
                    <div class="text-right"><button class="px-3 py-2 text-sm font-semibold text-white bg-orange-500 rounded-lg hover:bg-orange-600">Gửi đề xuất</button></div>
                </form>
            </div>
        @endif
        @if($can['edit'])
            <div x-show="panel === 'cancel'" x-cloak class="mt-4 rounded-lg border border-red-200 p-4">
                <form method="POST" action="{{ route('tasks.cancel', $task) }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="_panel" value="cancel">
                    <textarea name="reason" rows="2" required class="{{ $input }}" placeholder="Lý do hủy việc">{{ old('reason') }}</textarea>
                    <div class="text-right"><button class="px-3 py-2 text-sm font-semibold text-white bg-red-600 rounded-lg hover:bg-red-700">Xác nhận hủy việc</button></div>
                </form>
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {{-- Main --}}
        <div class="lg:col-span-2 space-y-4">
            {{-- Description + progress --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <div class="flex items-center gap-3 mb-3">
                    <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                        <div class="h-full {{ $task->status === \App\Models\Task::STATUS_COMPLETED ? 'bg-green-500' : 'bg-primary' }}" style="width: {{ $task->progress }}%"></div>
                    </div>
                    <span class="text-sm font-bold text-gray-700">{{ $task->progress }}%</span>
                </div>
                <h3 class="text-sm font-bold text-gray-800 mb-1">Mô tả</h3>
                @if($task->description)
                    <div class="text-sm text-gray-700 whitespace-pre-line break-words">{{ $task->description }}</div>
                @else
                    <p class="text-sm text-gray-400">Không có mô tả.</p>
                @endif
            </div>

            {{-- Checklist --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                @php $done = $task->checklistItems->where('is_done', true)->count(); @endphp
                <h3 class="text-sm font-bold text-gray-800 mb-3"><i class="fas fa-tasks text-teal-600 mr-1"></i>Checklist
                    @if($task->checklistItems->isNotEmpty())<span class="font-normal text-gray-500">({{ $done }}/{{ $task->checklistItems->count() }})</span>@endif
                </h3>
                <div class="divide-y divide-gray-100">
                    @forelse($task->checklistItems as $item)
                        <div class="flex items-center gap-3 py-2">
                            @if($can['toggle'][$item->id] ?? false)
                                <form method="POST" action="{{ route('tasks.checklist.toggle', [$task, $item]) }}">@csrf
                                    <button class="w-5 h-5 rounded border flex items-center justify-center {{ $item->is_done ? 'bg-teal-600 border-teal-600 text-white' : 'border-gray-300 hover:border-teal-500' }}" title="{{ $item->is_done ? 'Mở lại' : 'Đánh dấu xong' }}">
                                        @if($item->is_done)<i class="fas fa-check text-[10px]"></i>@endif
                                    </button>
                                </form>
                            @else
                                <span class="w-5 h-5 rounded border flex items-center justify-center {{ $item->is_done ? 'bg-teal-600 border-teal-600 text-white' : 'border-gray-200 bg-gray-50' }}">
                                    @if($item->is_done)<i class="fas fa-check text-[10px]"></i>@endif
                                </span>
                            @endif
                            <div class="flex-1 min-w-0">
                                <div class="text-sm {{ $item->is_done ? 'line-through text-gray-400' : 'text-gray-800' }}">{{ $item->title }}</div>
                                <div class="text-xs text-gray-500">
                                    <i class="fas fa-user mr-0.5"></i>{{ $item->assignee?->name ?? ($task->owner?->name ? $task->owner->name . ' (phụ trách)' : 'Người phụ trách') }}
                                    @if($item->is_done) · xong {{ $item->done_at?->format('d/m H:i') }} bởi {{ $item->doneBy?->name }} @endif
                                </div>
                            </div>
                            @if($can['details'])
                                <form method="POST" action="{{ route('tasks.checklist.destroy', [$task, $item]) }}" onsubmit="return confirm('Xóa đầu việc này?')">@csrf @method('DELETE')
                                    <button class="text-gray-300 hover:text-red-600"><i class="fas fa-trash-alt text-xs"></i></button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-gray-400 py-1">Chưa có đầu việc.</p>
                    @endforelse
                </div>
                @if($can['details'])
                    <form method="POST" action="{{ route('tasks.checklist.store', $task) }}" class="flex flex-wrap gap-2 mt-3">
                        @csrf
                        <input type="text" name="title" required maxlength="255" placeholder="Thêm đầu việc..." class="flex-1 min-w-[12rem] border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                        <select name="assignee_id" class="w-52 border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
                            <option value="">Người phụ trách chính</option>
                            @foreach($task->collaborators as $c)
                                <option value="{{ $c->id }}">{{ $c->name }} (phối hợp)</option>
                            @endforeach
                            <optgroup label="Người khác (tự thêm vào phối hợp)">
                                @foreach($allUsers->whereNotIn('id', $task->collaborators->pluck('id')->push($task->owner_id)) as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                                @endforeach
                            </optgroup>
                        </select>
                        <button class="px-3 py-1.5 text-sm font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700"><i class="fas fa-plus"></i></button>
                    </form>
                @endif
            </div>

            {{-- Attachments --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h3 class="text-sm font-bold text-gray-800 mb-3"><i class="fas fa-paperclip text-gray-500 mr-1"></i>Tài liệu</h3>
                <div class="space-y-1.5">
                    @forelse($task->attachments as $file)
                        <div class="flex items-center gap-2 text-sm">
                            <i class="fas {{ $file->is_result ? 'fa-file-signature text-purple-600' : 'fa-file text-gray-400' }}"></i>
                            <a href="{{ route('tasks.attachments.download', [$task, $file]) }}" class="text-primary hover:underline truncate">{{ $file->file_name }}</a>
                            <span class="text-xs text-gray-400 whitespace-nowrap">{{ $file->size_label }} · {{ $file->uploader?->name }} · {{ $file->created_at->format('d/m H:i') }}</span>
                            @if($file->is_result)<span class="text-[11px] px-1.5 rounded bg-purple-50 text-purple-700">Kết quả</span>@endif
                            @if($task->isOpen() && ((int) $file->uploaded_by === (int) auth()->id() || $can['details']))
                                <form method="POST" action="{{ route('tasks.attachments.destroy', [$task, $file]) }}" class="ml-auto" onsubmit="return confirm('Xóa tài liệu này?')">@csrf @method('DELETE')
                                    <button class="text-gray-300 hover:text-red-600"><i class="fas fa-trash-alt text-xs"></i></button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-gray-400">Chưa có tài liệu.</p>
                    @endforelse
                </div>
                @if($can['upload'])
                    <form method="POST" action="{{ route('tasks.attachments.store', $task) }}" enctype="multipart/form-data" class="flex items-center gap-2 mt-3">
                        @csrf
                        <input type="file" name="files[]" multiple required class="flex-1 text-sm text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-gray-100 file:text-gray-700">
                        <button class="px-3 py-1.5 text-sm font-semibold text-gray-700 bg-gray-100 border border-gray-300 rounded-lg hover:bg-gray-200"><i class="fas fa-upload mr-1"></i>Tải lên</button>
                    </form>
                @endif
            </div>

            {{-- History --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h3 class="text-sm font-bold text-gray-800 mb-3"><i class="fas fa-history text-gray-500 mr-1"></i>Lịch sử & bình luận</h3>
                @if($can['comment'])
                    <form method="POST" action="{{ route('tasks.comment', $task) }}" class="flex gap-2 mb-4">
                        @csrf
                        <textarea name="message" rows="1" required placeholder="Viết bình luận..." class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none"></textarea>
                        <button class="px-3 py-2 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90 self-start"><i class="fas fa-paper-plane"></i></button>
                    </form>
                @endif
                <ol class="relative border-l border-gray-200 ml-2 space-y-4">
                    @foreach($task->activities as $act)
                        <li class="ml-5">
                            <span class="absolute -left-2.5 flex items-center justify-center w-5 h-5 bg-white rounded-full ring-4 ring-white">
                                <i class="{{ $act->icon }} {{ $act->color }} text-xs"></i>
                            </span>
                            <div class="text-xs text-gray-500">
                                <b class="text-gray-700">{{ $act->user?->name ?? 'Hệ thống' }}</b> · {{ $act->type_label }} · {{ $act->created_at->format('d/m/Y H:i') }}
                            </div>
                            @if($act->message)
                                <div class="text-sm text-gray-800 whitespace-pre-line break-words {{ $act->type === 'comment' ? 'mt-1 bg-gray-50 rounded-lg px-3 py-2' : '' }}">{{ $act->message }}</div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>

        {{-- Sidebar --}}
        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-3">
                <div>
                    <div class="text-xs font-semibold text-gray-500 uppercase">Người giao</div>
                    <div class="text-gray-800">{{ $task->assigner?->name }} <span class="text-xs text-gray-500">· {{ $task->created_at->format('d/m/Y H:i') }}</span></div>
                </div>
                <div>
                    <div class="text-xs font-semibold text-gray-500 uppercase">Người phụ trách chính</div>
                    <div class="text-gray-800">{!! $task->owner ? e($task->owner->name) : '<span class="text-amber-700 font-semibold">Chưa phân công</span>' !!}</div>
                    @if($can['assign'])
                        <form method="POST" action="{{ route('tasks.assign', $task) }}" class="flex gap-2 mt-1.5">
                            @csrf
                            <select name="owner_id" id="assign_owner" class="flex-1" required>
                                <option value="">{{ $task->owner ? 'Đổi người phụ trách...' : 'Chọn người phụ trách...' }}</option>
                                @foreach($ownerCandidates as $u)
                                    <option value="{{ $u->id }}" @selected((int) $u->id === (int) $task->owner_id)>{{ $u->name }}</option>
                                @endforeach
                            </select>
                            <button class="px-3 py-1.5 text-xs font-semibold text-white bg-amber-500 rounded-lg hover:bg-amber-600">{{ $task->owner ? 'Đổi' : 'Phân công' }}</button>
                        </form>
                    @endif
                </div>
                @if($task->target_label)
                    <div>
                        <div class="text-xs font-semibold text-gray-500 uppercase">Phòng ban / Team</div>
                        <div class="text-gray-800">{{ $task->target_label }}</div>
                    </div>
                @endif
                <div>
                    <div class="text-xs font-semibold text-gray-500 uppercase">Hạn hoàn thành</div>
                    <div class="{{ $overdue ? 'text-red-600 font-semibold' : 'text-gray-800' }}">{{ $task->due_label }}</div>
                    @if(!$task->original_due_at->equalTo($task->due_at))
                        <div class="text-xs text-gray-500">Hạn gốc: {{ $task->original_due_at->format($task->due_has_time ? 'd/m/Y H:i' : 'd/m/Y') }}</div>
                    @endif
                </div>
                @if($task->start_date)
                    <div>
                        <div class="text-xs font-semibold text-gray-500 uppercase">Ngày bắt đầu</div>
                        <div class="text-gray-800">{{ $task->start_date->format('d/m/Y') }}</div>
                    </div>
                @endif
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <div class="text-xs font-semibold text-gray-500 uppercase">Báo cáo</div>
                        <div class="text-gray-800">{{ $task->report_frequency_label }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold text-gray-500 uppercase">Nghiệm thu</div>
                        <div class="text-gray-800">{{ $task->requires_review ? 'Có' : 'Không' }}</div>
                    </div>
                </div>
                @if($task->submitted_at)
                    <div>
                        <div class="text-xs font-semibold text-gray-500 uppercase">Gửi kết quả lần cuối</div>
                        <div class="text-gray-800">{{ $task->submitted_at->format('d/m/Y H:i') }}</div>
                    </div>
                @endif
                @if($task->completed_at)
                    <div>
                        <div class="text-xs font-semibold text-gray-500 uppercase">Hoàn thành</div>
                        <div class="text-gray-800">{{ $task->completed_at->format('d/m/Y H:i') }}</div>
                    </div>
                @endif
            </div>

            {{-- Collaborators --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm">
                <h3 class="text-xs font-semibold text-gray-500 uppercase mb-2">Người phối hợp</h3>
                <div class="flex flex-wrap gap-1.5">
                    @forelse($task->collaborators as $c)
                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full bg-teal-50 text-teal-800 text-xs">
                            {{ $c->name }}
                            @if($can['details'])
                                <form method="POST" action="{{ route('tasks.collaborators.destroy', [$task, $c]) }}" class="inline">@csrf @method('DELETE')
                                    <button class="text-teal-400 hover:text-red-600" title="Bỏ"><i class="fas fa-times"></i></button>
                                </form>
                            @endif
                        </span>
                    @empty
                        <span class="text-gray-400">Chưa có.</span>
                    @endforelse
                </div>
                @if($can['details'])
                    <form method="POST" action="{{ route('tasks.collaborators.store', $task) }}" class="mt-3 space-y-2">
                        @csrf
                        <select name="user_ids[]" id="add_collaborators" multiple placeholder="Thêm người phối hợp...">
                            @foreach($allUsers->whereNotIn('id', $task->collaborators->pluck('id')->push($task->owner_id)) as $u)
                                <option value="{{ $u->id }}">{{ $u->name }}</option>
                            @endforeach
                        </select>
                        <button class="w-full px-3 py-1.5 text-xs font-semibold text-teal-700 bg-teal-50 border border-teal-200 rounded-lg hover:bg-teal-100"><i class="fas fa-user-plus mr-1"></i>Thêm</button>
                    </form>
                @endif
            </div>

            {{-- Extension requests --}}
            @if($task->extensionRequests->isNotEmpty())
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm">
                    <h3 class="text-xs font-semibold text-gray-500 uppercase mb-2">Đề xuất dời hạn</h3>
                    <div class="space-y-3">
                        @foreach($task->extensionRequests as $ext)
                            <div class="rounded-lg border {{ $ext->status === 'pending' ? 'border-orange-200 bg-orange-50/50' : 'border-gray-100' }} p-3">
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-gray-800">→ {{ $ext->new_due_label }}</span>
                                    <span class="text-xs font-semibold {{ $ext->status === 'approved' ? 'text-green-700' : ($ext->status === 'rejected' ? 'text-red-600' : 'text-orange-600') }}">
                                        {{ ['pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'rejected' => 'Từ chối'][$ext->status] ?? $ext->status }}
                                    </span>
                                </div>
                                <div class="text-xs text-gray-500">{{ $ext->requester?->name }} · {{ $ext->created_at->format('d/m H:i') }} · hạn cũ {{ $ext->old_due_at->format('d/m/Y') }}</div>
                                <div class="text-gray-700 mt-1">{{ $ext->reason }}</div>
                                @if($ext->review_note)<div class="text-xs text-gray-500 mt-1">{{ $ext->reviewer?->name }}: {{ $ext->review_note }}</div>@endif
                                @if($ext->status === 'pending' && $can['reviewExtension'])
                                    <form method="POST" action="{{ route('tasks.extensions.review', [$task, $ext]) }}" class="mt-2 space-y-2">
                                        @csrf
                                        <input type="text" name="review_note" placeholder="Ghi chú (không bắt buộc)" class="w-full border border-gray-300 rounded-lg px-2 py-1 text-sm">
                                        <div class="flex gap-2">
                                            <button name="decision" value="approve" class="flex-1 px-2 py-1.5 text-xs font-semibold text-white bg-green-600 rounded-lg hover:bg-green-700">Duyệt</button>
                                            <button name="decision" value="reject" class="flex-1 px-2 py-1.5 text-xs font-semibold text-red-700 bg-white border border-red-200 rounded-lg hover:bg-red-50">Từ chối</button>
                                        </div>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (document.getElementById('assign_owner')) new TomSelect('#assign_owner', { maxOptions: 500 });
            if (document.getElementById('add_collaborators')) new TomSelect('#add_collaborators', { maxOptions: 500, plugins: ['remove_button'] });
        });
    </script>
@endpush
