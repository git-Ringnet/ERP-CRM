@extends('layouts.app')

@section('title', 'Giao việc nhanh')
@section('page-title', 'Giao việc nhanh')

@push('styles')
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
@endpush

@section('content')
@php
    $oldChecklist = old('checklist', []);
    $showExtra = old('start_date') || old('collaborator_ids') || array_filter(array_column($oldChecklist, 'title'))
        || old('priority', 'normal') !== 'normal' || old('requires_review') || old('report_frequency', 'none') !== 'none';
@endphp
<form method="POST" action="{{ route('tasks.store') }}" enctype="multipart/form-data"
    x-data="{ assignType: '{{ old('assign_type', $assignableUsers->isEmpty() ? ($assignableDepartments->isNotEmpty() ? 'department' : ($assignableGroups->isNotEmpty() ? 'team' : 'user')) : 'user') }}', extra: {{ $showExtra ? 'true' : 'false' }}, checklist: {{ json_encode(array_values(array_filter($oldChecklist, fn ($r) => filled($r['title'] ?? null))) ?: []) }} }"
    class="max-w-4xl mx-auto space-y-4">
    @csrf

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-base font-bold text-gray-900"><i class="fas fa-bolt text-amber-500 mr-1.5"></i>Giao việc nhanh</h2>
            <span class="text-xs text-gray-500">Người giao: <b class="text-gray-700">{{ auth()->user()->name }}</b></span>
        </div>

        {{-- Tên công việc --}}
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">Tên công việc <span class="text-red-500">*</span></label>
            <input type="text" name="title" value="{{ old('title') }}" required maxlength="255" autofocus
                placeholder="VD: Chuẩn bị hồ sơ thầu dự án ABC"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
        </div>

        {{-- Người / phòng ban nhận --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="md:col-span-2">
                <div class="flex items-center gap-4 mb-1">
                    <label class="text-sm font-semibold text-gray-700">Nhận việc <span class="text-red-500">*</span></label>
                    <label class="inline-flex items-center gap-1.5 text-sm text-gray-600 cursor-pointer">
                        <input type="radio" name="assign_type" value="user" x-model="assignType" class="text-primary"> Người nhận
                    </label>
                    @if($assignableDepartments->isNotEmpty())
                        <label class="inline-flex items-center gap-1.5 text-sm text-gray-600 cursor-pointer">
                            <input type="radio" name="assign_type" value="department" x-model="assignType" class="text-primary"> Phòng ban
                        </label>
                    @endif
                    @if($assignableGroups->isNotEmpty())
                        <label class="inline-flex items-center gap-1.5 text-sm text-gray-600 cursor-pointer">
                            <input type="radio" name="assign_type" value="team" x-model="assignType" class="text-primary"> Team
                        </label>
                    @endif
                </div>
                <div x-show="assignType === 'user'">
                    <select name="owner_id" id="owner_id" placeholder="Chọn người nhận việc...">
                        <option value="">Chọn người nhận việc...</option>
                        @foreach($assignableUsers as $u)
                            <option value="{{ $u->id }}" @selected((string) old('owner_id') === (string) $u->id)>
                                {{ $u->name }}{{ $u->department ? ' — ' . $u->department : '' }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">Người nhận là người phụ trách chính.</p>
                </div>
                <div x-show="assignType === 'department'" x-cloak>
                    <select name="department_id" id="department_id">
                        <option value="">Chọn phòng ban...</option>
                        @foreach($assignableDepartments as $d)
                            <option value="{{ $d->id }}" @selected((string) old('department_id') === (string) $d->id)>{{ $d->name }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">Công việc ở trạng thái <b>Chờ phân công</b> cho đến khi Leader phòng ban chọn người phụ trách chính.</p>
                </div>
                <div x-show="assignType === 'team'" x-cloak>
                    <select name="user_group_id" id="user_group_id">
                        <option value="">Chọn team...</option>
                        @foreach($assignableGroups as $g)
                            <option value="{{ $g->id }}" @selected((string) old('user_group_id') === (string) $g->id)>{{ $g->name }}{{ $g->department ? ' — ' . $g->department : '' }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">Công việc ở trạng thái <b>Chờ phân công</b> cho đến khi Leader team chọn người phụ trách chính.</p>
                </div>
                @if($assignableUsers->isEmpty() && $assignableDepartments->isEmpty() && $assignableGroups->isEmpty())
                    <p class="text-xs text-red-600 mt-1">Bạn chưa có phòng ban / team quản lý. Kiểm tra phòng ban, vai trò của bạn hoặc Leader ở Phân nhóm.</p>
                @endif
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Hạn hoàn thành <span class="text-red-500">*</span></label>
                <div class="flex gap-2">
                    <input type="date" name="due_date" value="{{ old('due_date') }}" required min="{{ now()->format('Y-m-d') }}"
                        class="flex-1 min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                    <input type="time" name="due_time" value="{{ old('due_time') }}" title="Giờ (không bắt buộc)"
                        class="w-28 border border-gray-300 rounded-lg px-2 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                </div>
                <p class="text-xs text-gray-500 mt-1">Không nhập giờ thì tính đến hết ngày.</p>
            </div>
        </div>

        {{-- Mô tả --}}
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">Mô tả</label>
            <textarea name="description" rows="4" placeholder="Yêu cầu, kết quả mong muốn..."
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">{{ old('description') }}</textarea>
        </div>

        {{-- File đính kèm --}}
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">File đính kèm</label>
            <input type="file" name="attachments[]" multiple
                class="block w-full text-sm text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-gray-100 file:text-gray-700 hover:file:bg-gray-200">
            <p class="text-xs text-gray-500 mt-1">Tối đa 10 file, mỗi file 20MB.</p>
        </div>
    </div>

    {{-- Thông tin bổ sung --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <button type="button" @click="extra = !extra" class="w-full flex items-center justify-between px-5 py-3 text-sm font-semibold text-gray-700">
            <span><i class="fas fa-sliders-h text-gray-400 mr-1.5"></i>Thông tin bổ sung
                <span class="font-normal text-gray-500">— ngày bắt đầu, người phối hợp, checklist, ưu tiên, nghiệm thu, báo cáo</span></span>
            <i class="fas" :class="extra ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
        </button>
        <div x-show="extra" x-cloak class="border-t border-gray-100 p-5 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Ngày bắt đầu</label>
                    <input type="date" name="start_date" value="{{ old('start_date') }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Mức ưu tiên</label>
                    <select name="priority" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                        @foreach(\App\Models\Task::PRIORITIES as $key => $label)
                            <option value="{{ $key }}" @selected(old('priority', 'normal') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Yêu cầu nghiệm thu</label>
                    <select name="requires_review" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                        <option value="0" @selected(!old('requires_review'))>Không</option>
                        <option value="1" @selected(old('requires_review'))>Có — người giao xác nhận mới hoàn thành</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Báo cáo tiến độ</label>
                    <select name="report_frequency" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                        @foreach(\App\Models\Task::REPORT_FREQUENCIES as $key => $label)
                            <option value="{{ $key }}" @selected(old('report_frequency', 'none') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Người phối hợp</label>
                <select name="collaborator_ids[]" id="collaborator_ids" multiple placeholder="Chọn một hoặc nhiều người, kể cả phòng ban khác...">
                    @foreach($allUsers as $u)
                        <option value="{{ $u->id }}" @selected(in_array((string) $u->id, array_map('strval', old('collaborator_ids', [])), true))>
                            {{ $u->name }}{{ $u->department ? ' — ' . $u->department : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="text-sm font-semibold text-gray-700">Checklist</label>
                    <button type="button" @click="checklist.push({ title: '', assignee_id: '' })" class="text-xs font-semibold text-primary hover:underline">
                        <i class="fas fa-plus mr-1"></i>Thêm đầu việc
                    </button>
                </div>
                <template x-for="(row, i) in checklist" :key="i">
                    <div class="flex gap-2 mb-2">
                        <input type="text" :name="`checklist[${i}][title]`" x-model="row.title" placeholder="Nội dung đầu việc"
                            class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                        <select :name="`checklist[${i}][assignee_id]`" x-model="row.assignee_id"
                            class="w-56 border border-gray-300 rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                            <option value="">Người phụ trách chính</option>
                            @foreach($allUsers as $u)
                                <option value="{{ $u->id }}">{{ $u->name }}</option>
                            @endforeach
                        </select>
                        <button type="button" @click="checklist.splice(i, 1)" class="px-2 text-gray-400 hover:text-red-600"><i class="fas fa-times"></i></button>
                    </div>
                </template>
                <p x-show="checklist.length === 0" class="text-xs text-gray-500">Chưa có đầu việc. Người phụ trách cũng có thể bổ sung sau khi nhận việc.</p>
                <p x-show="checklist.length > 0" class="text-xs text-gray-500">Đầu việc giao cho người khác thì người đó tự được thêm vào danh sách phối hợp.</p>
            </div>
        </div>
    </div>

    <div class="flex items-center justify-end gap-2">
        <a href="{{ route('tasks.index') }}" class="px-4 py-2 text-sm font-semibold text-gray-600 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Hủy</a>
        <button type="submit" class="px-5 py-2 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90 shadow-sm">
            <i class="fas fa-paper-plane mr-1.5"></i>Giao việc
        </button>
    </div>
</form>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            new TomSelect('#owner_id', { maxOptions: 500, allowEmptyOption: true });
            new TomSelect('#department_id', { maxOptions: 500, allowEmptyOption: true });
            new TomSelect('#user_group_id', { maxOptions: 500, allowEmptyOption: true });
            new TomSelect('#collaborator_ids', { maxOptions: 500, plugins: ['remove_button'] });
        });
    </script>
@endpush
