@extends('layouts.app')

@section('title', 'Cấu hình giao việc')
@section('page-title', 'Cấu hình giao việc')

@push('styles')
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
@endpush

@section('content')
@php
    $input = 'border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-primary focus:outline-none';
    $userNames = $users->pluck('name', 'id');
    $tabsList = ['org' => 'Phòng ban / Team & Leader', 'staff' => 'Nhân sự & Line Manager', 'rules' => 'Quy tắc & nhắc việc'];
    $weekdays = [1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy', 7 => 'Chủ nhật'];
@endphp
<div class="space-y-4">
    <div class="flex items-center justify-between">
        <a href="{{ route('tasks.index') }}" class="text-sm text-gray-500 hover:text-primary"><i class="fas fa-arrow-left mr-1"></i>Quản lý giao việc</a>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <nav class="flex gap-1 px-4 pt-3 border-b border-gray-100">
            @foreach($tabsList as $key => $label)
                <a href="{{ route('tasks.settings', ['tab' => $key]) }}"
                    class="px-3 py-2 text-sm font-semibold border-b-2 -mb-px {{ $tab === $key ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-700' }}">{{ $label }}</a>
            @endforeach
        </nav>

        {{-- ================================================= Phòng ban / Team --}}
        @if($tab === 'org')
            <div class="p-5 space-y-5" x-data="{ editing: null }">
                @if(session('import_report'))
                    @php $rep = session('import_report'); @endphp
                    @if(!empty($rep['unmatched']) || !empty($rep['unmatched_managers']))
                        <div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-800">
                            @if(!empty($rep['unmatched']))
                                <p class="font-semibold">Không tìm thấy tài khoản ({{ count($rep['unmatched']) }}):</p>
                                <p>{{ implode('; ', $rep['unmatched']) }}</p>
                            @endif
                            @if(!empty($rep['unmatched_managers']))
                                <p class="font-semibold mt-1">Không xác định được Line Manager ({{ count($rep['unmatched_managers']) }}):</p>
                                <p>{{ implode('; ', $rep['unmatched_managers']) }}</p>
                            @endif
                        </div>
                    @endif
                @endif

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <form method="POST" action="{{ route('tasks.settings.departments.store') }}" class="rounded-lg border border-gray-200 p-4 space-y-3">
                        @csrf
                        <p class="text-sm font-bold text-gray-800"><i class="fas fa-plus-circle text-primary mr-1"></i>Thêm phòng ban / team</p>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" name="name" required placeholder="Tên" class="{{ $input }}">
                            <select name="parent_id" class="{{ $input }}">
                                <option value="">— Là phòng ban (cấp gốc) —</option>
                                @foreach($departments as $d)
                                    <option value="{{ $d->id }}">{{ str_repeat('— ', $d->depth) }}{{ $d->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <select name="leader_ids[]" multiple class="ts-users" placeholder="Leader (chọn được nhiều người)">
                            @foreach($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                        </select>
                        <div class="text-right"><button class="px-3 py-1.5 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90">Thêm</button></div>
                    </form>

                    <form method="POST" action="{{ route('tasks.settings.import') }}" enctype="multipart/form-data" class="rounded-lg border border-gray-200 p-4 space-y-3">
                        @csrf
                        <p class="text-sm font-bold text-gray-800"><i class="fas fa-file-excel text-green-600 mr-1"></i>Import từ file nhân sự</p>
                        <p class="text-xs text-gray-600">File Excel có các cột: <b>Mã nhân viên, Tên nhân viên, Phòng ban, Team, Line Manager, Email</b>. Team dạng "BU1/ Mr Tùng Team" tạo team con nhiều cấp.
                            Leader tự xác định theo Line Manager; import chỉ bổ sung, không xoá dữ liệu đã khai báo.</p>
                        <input type="file" name="file" accept=".xlsx,.xls" required class="block w-full text-sm text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-gray-100 file:text-gray-700">
                        <div class="text-right"><button class="px-3 py-1.5 text-sm font-semibold text-white bg-green-600 rounded-lg hover:bg-green-700">Import</button></div>
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase">
                            <tr>
                                <th class="px-3 py-2 text-left">Phòng ban / Team</th>
                                <th class="px-3 py-2 text-left">Leader</th>
                                <th class="px-3 py-2 text-center">Thành viên</th>
                                <th class="px-3 py-2 text-center">Hoạt động</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($departments as $d)
                                @php $leaderIds = $leaders[$d->id] ?? []; @endphp
                                <tr class="{{ $d->is_active ? '' : 'opacity-50' }}">
                                    <td class="px-3 py-2" style="padding-left: {{ 0.75 + $d->depth * 1.5 }}rem">
                                        <i class="fas {{ $d->depth === 0 ? 'fa-building text-primary' : 'fa-users text-gray-400' }} mr-1"></i>
                                        <span class="{{ $d->depth === 0 ? 'font-bold text-gray-900' : 'text-gray-800' }}">{{ $d->name }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-gray-700">
                                        @if($leaderIds)
                                            {{ collect($leaderIds)->map(fn ($id) => $userNames[$id] ?? "#{$id}")->implode(', ') }}
                                        @else
                                            <span class="text-xs text-gray-400">{{ $d->depth > 0 ? 'Theo Leader đơn vị cha' : 'Chưa có' }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-center text-gray-600">{{ $memberCounts[$d->id] ?? 0 }}</td>
                                    <td class="px-3 py-2 text-center">{!! $d->is_active ? '<i class="fas fa-check text-green-600"></i>' : '<i class="fas fa-minus text-gray-400"></i>' !!}</td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">
                                        <button type="button" @click="editing = editing === {{ $d->id }} ? null : {{ $d->id }}" class="text-xs font-semibold text-primary hover:underline">Sửa</button>
                                        <form method="POST" action="{{ route('tasks.settings.departments.destroy', $d) }}" class="inline" onsubmit="return confirm('Xoá {{ e($d->name) }}?')">@csrf @method('DELETE')
                                            <button class="ml-2 text-xs font-semibold text-red-600 hover:underline">Xoá</button>
                                        </form>
                                    </td>
                                </tr>
                                <tr x-show="editing === {{ $d->id }}" x-cloak class="bg-gray-50">
                                    <td colspan="5" class="px-3 py-3">
                                        <form method="POST" action="{{ route('tasks.settings.departments.update', $d) }}" class="grid grid-cols-1 md:grid-cols-12 gap-2 items-start">
                                            @csrf @method('PUT')
                                            <input type="text" name="name" value="{{ $d->name }}" required class="{{ $input }} md:col-span-3">
                                            <select name="parent_id" class="{{ $input }} md:col-span-3">
                                                <option value="">— Phòng ban (cấp gốc) —</option>
                                                @foreach($departments as $p)
                                                    @if($p->id !== $d->id)
                                                        <option value="{{ $p->id }}" @selected((int) $d->parent_id === (int) $p->id)>{{ str_repeat('— ', $p->depth) }}{{ $p->name }}</option>
                                                    @endif
                                                @endforeach
                                            </select>
                                            <div class="md:col-span-4">
                                                <select name="leader_ids[]" multiple class="ts-users" placeholder="Leader">
                                                    @foreach($users as $u)<option value="{{ $u->id }}" @selected(in_array((int) $u->id, $leaderIds, true))>{{ $u->name }}</option>@endforeach
                                                </select>
                                            </div>
                                            <label class="md:col-span-1 inline-flex items-center gap-1 text-xs text-gray-600 pt-2">
                                                <input type="checkbox" name="is_active" value="1" @checked($d->is_active) class="rounded"> Hoạt động
                                            </label>
                                            <button class="md:col-span-1 px-3 py-1.5 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90">Lưu</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-3 py-8 text-center text-gray-500">Chưa có phòng ban. Thêm tay hoặc import từ file nhân sự.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- ================================================= Nhân sự --}}
        @if($tab === 'staff')
            <form method="POST" action="{{ route('tasks.settings.staff') }}" class="p-5 space-y-3" x-data="{ q: '' }">
                @csrf
                <div class="flex items-center justify-between gap-3">
                    <input type="text" x-model="q" placeholder="Lọc theo tên..." class="{{ $input }} w-64">
                    <button class="px-4 py-2 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90"><i class="fas fa-save mr-1"></i>Lưu nhân sự</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase">
                            <tr>
                                <th class="px-3 py-2 text-left">Nhân viên</th>
                                <th class="px-3 py-2 text-left">Vai trò</th>
                                <th class="px-3 py-2 text-left">Phòng ban / Team</th>
                                <th class="px-3 py-2 text-left">Line Manager (cấp trên trực tiếp)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($users as $u)
                                <tr x-show="!q || {{ json_encode(mb_strtolower($u->name)) }}.includes(q.toLowerCase())">
                                    <td class="px-3 py-2">
                                        <div class="font-semibold text-gray-800">{{ $u->name }}</div>
                                        <div class="text-xs text-gray-500">{{ $u->employee_code }} · {{ $u->email }}</div>
                                    </td>
                                    <td class="px-3 py-2 text-xs text-gray-600">{{ $u->roles->pluck('name')->implode(', ') }}</td>
                                    <td class="px-3 py-2">
                                        <select name="staff[{{ $u->id }}][org_department_id]" class="{{ $input }} w-60">
                                            <option value="">—</option>
                                            @foreach($departments as $d)
                                                <option value="{{ $d->id }}" @selected((int) $u->org_department_id === (int) $d->id)>{{ str_repeat('— ', $d->depth) }}{{ $d->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="px-3 py-2">
                                        <select name="staff[{{ $u->id }}][line_manager_id]" class="{{ $input }} w-60">
                                            <option value="">—</option>
                                            @foreach($users as $m)
                                                @if($m->id !== $u->id)
                                                    <option value="{{ $m->id }}" @selected((int) $u->line_manager_id === (int) $m->id)>{{ $m->name }}</option>
                                                @endif
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </form>
        @endif

        {{-- ================================================= Quy tắc --}}
        @if($tab === 'rules')
            <form method="POST" action="{{ route('tasks.settings.rules') }}" class="p-5 space-y-5">
                @csrf
                @foreach([
                    'task_assigner_roles' => ['Vai trò được giao việc', 'Ngoài các vai trò này, Leader phòng ban/team và người có cấp dưới trực tiếp cũng giao việc được (tuỳ 2 lựa chọn bên dưới). Nhân viên thường không tạo việc.'],
                    'task_cross_department_roles' => ['Vai trò được giao việc liên phòng ban', 'Giao cho bất kỳ ai / phòng ban nào. Các vai trò khác chỉ giao cho cấp dưới và phòng ban/team mình quản lý.'],
                    'task_view_all_roles' => ['Vai trò xem tất cả công việc', 'Thấy mục "Tất cả", xem / sửa / hủy / nghiệm thu được mọi công việc.'],
                    'task_settings_roles' => ['Vai trò được vào màn hình cấu hình', 'Quản lý phòng ban, team, Leader, Line Manager và quy tắc này.'],
                ] as $key => [$label, $hint])
                    <div>
                        <label class="block text-sm font-semibold text-gray-800">{{ $label }}</label>
                        <p class="text-xs text-gray-500 mb-1">{{ $hint }}</p>
                        <select name="{{ $key }}[]" multiple class="ts-roles">
                            @foreach($roles as $role)
                                <option value="{{ $role->slug }}" @selected(in_array($role->slug, (array) $settings[$key], true))>{{ $role->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach

                <div class="space-y-2">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="task_leaders_can_assign" value="0">
                        <input type="checkbox" name="task_leaders_can_assign" value="1" @checked($settings['task_leaders_can_assign']) class="rounded text-primary">
                        Leader phòng ban / team được giao việc cho thành viên đơn vị mình
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="task_line_managers_can_assign" value="0">
                        <input type="checkbox" name="task_line_managers_can_assign" value="1" @checked($settings['task_line_managers_can_assign']) class="rounded text-primary">
                        Line Manager được giao việc cho cấp dưới trực tiếp / gián tiếp
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-800 mb-1">Giờ nhắc báo cáo hàng ngày</label>
                        <input type="time" name="task_daily_report_time" value="{{ $settings['task_daily_report_time'] }}" required class="{{ $input }} w-full">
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
                    <div>
                        <label class="block text-sm font-semibold text-gray-800 mb-1">Báo sắp đến hạn trước (giờ)</label>
                        <input type="number" name="task_due_soon_hours" min="1" max="168" value="{{ $settings['task_due_soon_hours'] }}" required class="{{ $input }} w-full">
                    </div>
                </div>

                <div class="text-right">
                    <button class="px-4 py-2 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90"><i class="fas fa-save mr-1"></i>Lưu quy tắc</button>
                </div>
            </form>
        @endif
    </div>
</div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.ts-users, .ts-roles').forEach(el => new TomSelect(el, { maxOptions: 500, plugins: ['remove_button'] }));
        });
    </script>
@endpush
