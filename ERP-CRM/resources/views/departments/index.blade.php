@extends('layouts.app')

@section('title', 'Phòng ban')
@section('page-title', 'Danh mục Phòng ban')

@section('content')
@php $input = 'border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-primary focus:outline-none'; @endphp
<div class="space-y-4" x-data="{ editing: null, merging: null }">
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 text-sm text-gray-600">
        Danh mục này dùng cho ô chọn Phòng ban ở Nhân viên, Phân nhóm (Team) và Giao việc.
        Đổi tên phòng ban sẽ cập nhật theo nhân viên, nhóm, KPI và ticket đang dùng tên cũ.
        Team trong phòng ban quản lý ở <a href="{{ route('user-groups.index') }}" class="text-primary font-semibold hover:underline">Phân nhóm (Team)</a>.
    </div>

    @if($unlisted->isNotEmpty())
        <div class="rounded-xl bg-amber-50 border border-amber-200 p-4 text-sm text-amber-800">
            <p class="font-semibold mb-2"><i class="fas fa-exclamation-triangle mr-1"></i>Phòng ban đang ghi trên nhân viên nhưng chưa có trong danh mục:</p>
            <div class="flex flex-wrap gap-2">
                @foreach($unlisted as $name)
                    <span class="inline-flex items-center gap-2 px-2 py-1 bg-white rounded-lg border border-amber-200">
                        {{ $name }}
                        @if($canEdit)
                            <form method="POST" action="{{ route('departments.adopt') }}">@csrf
                                <input type="hidden" name="name" value="{{ $name }}">
                                <button class="text-xs font-semibold text-primary hover:underline">Thêm vào danh mục</button>
                            </form>
                        @endif
                    </span>
                @endforeach
            </div>
        </div>
    @endif

    @if($canEdit)
        <form method="POST" action="{{ route('departments.store') }}" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex flex-wrap items-end gap-3">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-gray-500 mb-1">Tên phòng ban</label>
                <input type="text" name="name" required maxlength="100" value="{{ old('name') }}" placeholder="VD: Sales Department" class="{{ $input }} w-64">
            </div>
            <div class="flex-1 min-w-[16rem]">
                <label class="block text-xs font-semibold text-gray-500 mb-1">Mô tả</label>
                <input type="text" name="description" maxlength="255" value="{{ old('description') }}" class="{{ $input }} w-full">
            </div>
            <button class="px-4 py-2 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90"><i class="fas fa-plus mr-1"></i>Thêm phòng ban</button>
        </form>
    @endif

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase">
                <tr>
                    <th class="px-3 py-2.5 text-left w-16">Thứ tự</th>
                    <th class="px-3 py-2.5 text-left">Phòng ban</th>
                    <th class="px-3 py-2.5 text-left">Team (Leader)</th>
                    <th class="px-3 py-2.5 text-center">Nhân viên</th>
                    <th class="px-3 py-2.5 text-center">Đang dùng</th>
                    <th class="px-3 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($departments as $d)
                    @php $key = mb_strtolower($d->name); @endphp
                    <tr class="{{ $d->is_active ? '' : 'opacity-50' }}">
                        <td class="px-3 py-2.5 text-gray-500">{{ $d->sort_order }}</td>
                        <td class="px-3 py-2.5">
                            <div class="font-semibold text-gray-900">{{ $d->name }}</div>
                            @if($d->description)<div class="text-xs text-gray-500">{{ $d->description }}</div>@endif
                        </td>
                        <td class="px-3 py-2.5 text-gray-700">
                            @forelse($groups[$key] ?? [] as $g)
                                <span class="inline-block mr-2">{{ $g->name }}@if($g->leader) <span class="text-xs text-gray-500">({{ $g->leader->name }})</span>@endif</span>
                            @empty
                                <span class="text-xs text-gray-400">—</span>
                            @endforelse
                        </td>
                        <td class="px-3 py-2.5 text-center">
                            <a href="{{ route('employees.index', ['department' => $d->name]) }}" class="text-primary hover:underline">{{ $userCounts[$key] ?? 0 }}</a>
                        </td>
                        <td class="px-3 py-2.5 text-center">{!! $d->is_active ? '<i class="fas fa-check text-green-600"></i>' : '<i class="fas fa-minus text-gray-400"></i>' !!}</td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                            @if($canEdit)
                                <button type="button" @click="editing = editing === {{ $d->id }} ? null : {{ $d->id }}; merging = null" class="text-xs font-semibold text-primary hover:underline">Sửa</button>
                                <button type="button" @click="merging = merging === {{ $d->id }} ? null : {{ $d->id }}; editing = null" class="ml-2 text-xs font-semibold text-amber-600 hover:underline">Gộp</button>
                                <form method="POST" action="{{ route('departments.destroy', $d) }}" class="inline" onsubmit="return confirm('Xoá phòng ban {{ e($d->name) }}?')">@csrf @method('DELETE')
                                    <button class="ml-2 text-xs font-semibold text-red-600 hover:underline">Xoá</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                    @if($canEdit)
                        <tr x-show="editing === {{ $d->id }}" x-cloak class="bg-gray-50">
                            <td colspan="6" class="px-3 py-3">
                                <form method="POST" action="{{ route('departments.update', $d) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf @method('PUT')
                                    <input type="number" name="sort_order" value="{{ $d->sort_order }}" min="0" class="{{ $input }} w-20" title="Thứ tự">
                                    <input type="text" name="name" value="{{ $d->name }}" required maxlength="100" class="{{ $input }} w-64">
                                    <input type="text" name="description" value="{{ $d->description }}" maxlength="255" placeholder="Mô tả" class="{{ $input }} flex-1 min-w-[12rem]">
                                    <label class="inline-flex items-center gap-1 text-sm text-gray-600">
                                        <input type="checkbox" name="is_active" value="1" @checked($d->is_active) class="rounded"> Đang dùng
                                    </label>
                                    <button class="px-3 py-1.5 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-opacity-90">Lưu</button>
                                </form>
                            </td>
                        </tr>
                        <tr x-show="merging === {{ $d->id }}" x-cloak class="bg-amber-50/50">
                            <td colspan="6" class="px-3 py-3">
                                <form method="POST" action="{{ route('departments.merge', $d) }}" class="flex flex-wrap items-center gap-2"
                                    onsubmit="return confirm('Chuyển toàn bộ nhân viên, nhóm của {{ e($d->name) }} sang phòng ban đã chọn và xoá {{ e($d->name) }}?')">
                                    @csrf
                                    <span class="text-sm text-gray-700">Gộp <b>{{ $d->name }}</b> vào</span>
                                    <select name="target_id" required class="{{ $input }} w-64">
                                        <option value="">Chọn phòng ban...</option>
                                        @foreach($departments->where('id', '<>', $d->id) as $t)
                                            <option value="{{ $t->id }}">{{ $t->name }}</option>
                                        @endforeach
                                    </select>
                                    <button class="px-3 py-1.5 text-sm font-semibold text-white bg-amber-500 rounded-lg hover:bg-amber-600">Gộp</button>
                                </form>
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
