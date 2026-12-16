@extends('layouts.app')

@section('title', 'Cấu hình giao việc')
@section('page-title', 'Cấu hình giao việc')

@push('styles')
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
@endpush

@section('content')
@php
    $input = 'border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-primary focus:outline-none';
    $weekdays = [1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy', 7 => 'Chủ nhật'];
    $groupsByDept = $groups->groupBy(fn ($g) => mb_strtolower((string) $g->department));
@endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('tasks.index') }}" class="text-sm text-gray-500 hover:text-primary"><i class="fas fa-arrow-left mr-1"></i>Quản lý giao việc</a>
        <div class="flex gap-2 text-sm">
            @can('view_roles')
                <a href="{{ route('departments.index') }}" class="px-3 py-1.5 font-semibold text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"><i class="fas fa-sitemap mr-1 text-amber-500"></i>Phòng ban</a>
                <a href="{{ route('user-groups.index') }}" class="px-3 py-1.5 font-semibold text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"><i class="fas fa-users-cog mr-1 text-emerald-500"></i>Phân nhóm (Team)</a>
                <a href="{{ route('roles.index') }}" class="px-3 py-1.5 font-semibold text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"><i class="fas fa-user-tag mr-1 text-blue-500"></i>Vai trò</a>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-5 gap-4">
        <form method="POST" action="{{ route('tasks.settings.rules') }}" class="xl:col-span-3 bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-5">
            @csrf
            <h2 class="text-base font-bold text-gray-900">Quy tắc giao việc</h2>
            @foreach([
                'task_assigner_roles' => ['Vai trò được giao việc', 'Chỉ các vai trò này (và Leader team nếu bật bên dưới) được tạo việc. Nhân viên thường không tạo việc.'],
                'task_manager_roles' => ['Vai trò quản lý phòng ban (Leader phòng ban)', 'Người có vai trò này là Leader của phòng ban mình: giao việc cho nhân viên và team trong phòng ban, phân công việc giao cho phòng ban, theo dõi việc của phòng ban. Một phòng ban có nhiều người như vậy thì có nhiều Leader.'],
                'task_cross_department_roles' => ['Vai trò được giao việc liên phòng ban', 'Giao cho bất kỳ ai, phòng ban hoặc team nào.'],
                'task_view_all_roles' => ['Vai trò xem tất cả công việc', 'Thấy mục "Tất cả", xem / sửa / hủy / nghiệm thu được mọi công việc.'],
                'task_settings_roles' => ['Vai trò được vào màn hình cấu hình này', ''],
            ] as $key => [$label, $hint])
                <div>
                    <label class="block text-sm font-semibold text-gray-800">{{ $label }}</label>
                    @if($hint)<p class="text-xs text-gray-500 mb-1">{{ $hint }}</p>@endif
                    <select name="{{ $key }}[]" multiple class="ts-roles">
                        @foreach($roles as $role)
                            <option value="{{ $role->slug }}" @selected(in_array($role->slug, (array) $settings[$key], true))>{{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach

            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="hidden" name="task_team_leaders_can_assign" value="0">
                <input type="checkbox" name="task_team_leaders_can_assign" value="1" @checked($settings['task_team_leaders_can_assign']) class="rounded text-primary mt-0.5">
                <span>Leader team (khai báo ở Phân nhóm) được giao việc cho thành viên team mình, kể cả khi không có vai trò được giao việc</span>
            </label>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-800 mb-1">Giờ nhắc báo cáo hàng ngày</label>
                    <input type="time" name="task_daily_report_time" value="{{ $settings['task_daily_report_time'] }}" required class="{{ $input }} w-full">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-800 mb-1">Báo sắp đến hạn trước (giờ)</label>
                    <input type="number" name="task_due_soon_hours" min="1" max="168" value="{{ $settings['task_due_soon_hours'] }}" required class="{{ $input }} w-full">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-800 mb-1">Ngày nhắc báo cáo hàng tuần</label>
                    <select name="task_weekly_report_day" class="{{ $input }} w-full">
                        @foreach($weekdays as $num => $label)
                            <option value="{{ $num }}" @selected((int) $settings['task_weekly_report_day'] === $num)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-800 mb-1">Giờ nhắc báo cáo hàng tuần</label>
                    <input type="time" name="task_weekly_report_time" value="{{ $settings['task_weekly_report_time'] }}" required class="{{ $input }} w-full">
                </div>
            </div>

            <div class="text-right">
                <button class="px-4 py-2 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90"><i class="fas fa-save mr-1"></i>Lưu quy tắc</button>
            </div>
        </form>

        <div class="xl:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <h2 class="text-base font-bold text-gray-900">Leader theo cấu hình hiện tại</h2>
            <p class="text-xs text-gray-500 mb-3">Lấy từ phòng ban của nhân viên + vai trò quản lý, và Leader của Phân nhóm. Muốn đổi thì sửa phòng ban / vai trò ở Nhân viên hoặc Leader ở Phân nhóm.</p>
            <div class="divide-y divide-gray-100 text-sm">
                @foreach($departments as $d)
                    @php $key = mb_strtolower($d->name); $leaders = $leadersByDepartment[$key] ?? collect(); @endphp
                    <div class="py-2">
                        <div class="font-semibold text-gray-900"><i class="fas fa-building text-primary mr-1"></i>{{ $d->name }}</div>
                        <div class="text-gray-700 ml-5">
                            Leader: {!! $leaders->isNotEmpty() ? e($leaders->pluck('name')->implode(', ')) : '<span class="text-amber-600">chưa có</span>' !!}
                        </div>
                        @foreach($groupsByDept[$key] ?? [] as $g)
                            <div class="ml-5 text-gray-600"><i class="fas fa-users text-gray-400 mr-1"></i>Team {{ $g->name }}: {{ $g->leader?->name ?? 'chưa có Leader' }}</div>
                        @endforeach
                    </div>
                @endforeach
                @if(($groupsByDept[''] ?? collect())->isNotEmpty())
                    <div class="py-2">
                        <div class="font-semibold text-gray-900">Team chưa gắn phòng ban</div>
                        @foreach($groupsByDept[''] as $g)
                            <div class="ml-5 text-gray-600">Team {{ $g->name }}: {{ $g->leader?->name ?? 'chưa có Leader' }}</div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.ts-roles').forEach(el => new TomSelect(el, { maxOptions: 500, plugins: ['remove_button'] }));
        });
    </script>
@endpush
