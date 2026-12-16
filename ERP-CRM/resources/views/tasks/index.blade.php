@extends('layouts.app')

@section('title', 'Quản lý giao việc')
@section('page-title', 'Quản lý giao việc')

@section('content')
<div class="space-y-4">
    {{-- Tabs + actions --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 pt-3 border-b border-gray-100">
            <nav class="flex flex-wrap gap-1 -mb-px">
                @foreach($tabs as $key => $label)
                    <a href="{{ route('tasks.index', ['tab' => $key]) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-semibold border-b-2 {{ $tab === $key ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                        {{ $label }}
                        @if(($counts[$key] ?? 0) > 0)
                            <span class="px-1.5 py-0.5 rounded-full text-[11px] leading-none {{ $key === 'action' ? 'bg-red-500 text-white' : ($tab === $key ? 'bg-primary text-white' : 'bg-gray-200 text-gray-600') }}">{{ $counts[$key] }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>
            <div class="flex items-center gap-2 pb-2">
                @if($canManageSettings)
                    <a href="{{ route('tasks.settings') }}" class="inline-flex items-center px-3 py-2 text-sm font-semibold text-gray-700 bg-gray-100 border border-gray-300 rounded-lg hover:bg-gray-200">
                        <i class="fas fa-cog mr-1.5"></i>Cấu hình
                    </a>
                @endif
                @if($canCreate)
                    <a href="{{ route('tasks.create') }}" class="inline-flex items-center px-4 py-2 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90 shadow-sm">
                        <i class="fas fa-bolt mr-1.5"></i>Giao việc nhanh
                    </a>
                @endif
            </div>
        </div>

        {{-- Filters --}}
        <form method="GET" action="{{ route('tasks.index') }}" class="flex flex-wrap items-end gap-3 px-4 py-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div>
                <label class="block text-xs font-semibold text-gray-500 mb-1">Tìm kiếm</label>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Tên hoặc mã công việc"
                    class="w-56 border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 mb-1">Trạng thái</label>
                <select name="status" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                    <option value="">Đang xử lý</option>
                    @foreach(\App\Models\Task::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 mb-1">Mức ưu tiên</label>
                <select name="priority" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-primary focus:outline-none">
                    <option value="">Tất cả</option>
                    @foreach(\App\Models\Task::PRIORITIES as $key => $label)
                        <option value="{{ $key }}" @selected(request('priority') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <label class="inline-flex items-center gap-1.5 text-sm text-gray-600 pb-1.5">
                <input type="checkbox" name="overdue" value="1" @checked(request()->boolean('overdue')) class="rounded text-red-600">
                Chỉ việc quá hạn
                @if($overdueCount > 0)<span class="px-1.5 py-0.5 rounded-full text-[11px] leading-none bg-red-100 text-red-700">{{ $overdueCount }}</span>@endif
            </label>
            <label class="inline-flex items-center gap-1.5 text-sm text-gray-600 pb-1.5">
                <input type="checkbox" name="show_closed" value="1" @checked(request()->boolean('show_closed')) class="rounded text-primary">
                Gồm việc đã xong / đã hủy
            </label>
            <button type="submit" class="px-3 py-1.5 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90"><i class="fas fa-filter mr-1"></i>Lọc</button>
            @if(request()->hasAny(['q', 'status', 'priority', 'overdue', 'show_closed']))
                <a href="{{ route('tasks.index', ['tab' => $tab]) }}" class="text-xs text-gray-500 hover:underline pb-2">Xóa lọc</a>
            @endif
        </form>
    </div>

    {{-- List --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase">
                <tr>
                    <th class="px-3 py-2.5 text-left">Công việc</th>
                    <th class="px-3 py-2.5 text-left">Người phụ trách</th>
                    <th class="px-3 py-2.5 text-left">Người giao</th>
                    <th class="px-3 py-2.5 text-left">Hạn</th>
                    <th class="px-3 py-2.5 text-center">Ưu tiên</th>
                    <th class="px-3 py-2.5 text-left w-40">Tiến độ</th>
                    <th class="px-3 py-2.5 text-left">Trạng thái</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($tasks as $task)
                    @php $overdue = $task->isOverdue(); @endphp
                    <tr class="hover:bg-gray-50/70 cursor-pointer" onclick="window.location='{{ route('tasks.show', $task) }}'">
                        <td class="px-3 py-2.5">
                            <a href="{{ route('tasks.show', $task) }}" class="font-semibold text-gray-900 hover:text-primary">{{ $task->title }}</a>
                            <div class="text-xs text-gray-500 mt-0.5">
                                {{ $task->code }}
                                @if($task->target_label) · {{ $task->target_label }} @endif
                                @if($task->checklist_items_count > 0)
                                    · <i class="fas fa-tasks"></i> {{ $task->checklist_done_count }}/{{ $task->checklist_items_count }}
                                @endif
                                @if($task->requires_review) · <i class="fas fa-clipboard-check" title="Yêu cầu nghiệm thu"></i> Nghiệm thu @endif
                            </div>
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap">
                            @if($task->owner)
                                {{ $task->owner->name }}
                            @else
                                <span class="text-amber-700 text-xs font-semibold">Chưa phân công</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap text-gray-600">{{ $task->assigner?->name }}</td>
                        <td class="px-3 py-2.5 whitespace-nowrap {{ $overdue ? 'text-red-600 font-semibold' : 'text-gray-700' }}">
                            {{ $task->due_label }}
                            @if($task->pendingExtensionRequest)
                                <div class="text-[11px] text-orange-600 font-medium"><i class="fas fa-calendar-plus"></i> Xin dời → {{ $task->pendingExtensionRequest->new_due_label }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 text-center">
                            <span class="px-2 py-0.5 rounded text-xs font-semibold whitespace-nowrap {{ \App\Models\Task::priorityBadgeClass($task->priority) }}">{{ $task->priority_label }}</span>
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-1.5 bg-gray-100 rounded-full overflow-hidden">
                                    <div class="h-full {{ $task->status === 'completed' ? 'bg-green-500' : 'bg-primary' }}" style="width: {{ $task->progress }}%"></div>
                                </div>
                                <span class="text-xs text-gray-600 w-9 text-right">{{ $task->progress }}%</span>
                            </div>
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap">
                            <span class="px-2 py-0.5 rounded text-xs font-semibold whitespace-nowrap {{ \App\Models\Task::statusBadgeClass($task->status) }}">{{ $task->status_label }}</span>
                            @if($overdue)
                                <span class="ml-1 px-2 py-0.5 rounded text-xs font-semibold bg-red-600 text-white">Quá hạn</span>
                            @elseif($task->status === 'completed' && $task->is_late)
                                <span class="ml-1 px-2 py-0.5 rounded text-xs font-semibold bg-red-50 text-red-600">Trễ hạn</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-3 py-10 text-center text-gray-500">
                            <i class="fas fa-clipboard-list text-3xl text-gray-300 mb-2 block"></i>
                            Không có công việc nào.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $tasks->links() }}
</div>
@endsection
