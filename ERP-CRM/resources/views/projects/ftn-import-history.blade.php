@extends('layouts.app')

@section('title', 'Lịch sử import FTN')
@section('page-title', 'Lịch sử import FTN')

@section('content')
    <div class="space-y-4">
        <div>
            <a href="{{ route('projects.index') }}"
                class="inline-flex items-center px-3 py-1.5 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200">
                <i class="fas fa-arrow-left mr-2"></i> Quay lại danh sách dự án
            </a>
        </div>

        <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase border-b">
                    <tr>
                        <th class="px-4 py-3 whitespace-nowrap no-filter no-sort">Thời gian</th>
                        <th class="px-4 py-3 no-filter no-sort">Người import</th>
                        <th class="px-4 py-3 no-filter no-sort">Tên file</th>
                        <th class="px-4 py-3 text-center no-filter no-sort">Tổng dòng</th>
                        <th class="px-4 py-3 text-center no-filter no-sort">Đã cập nhật</th>
                        <th class="px-4 py-3 no-filter no-sort">Bỏ qua</th>
                        <th class="px-4 py-3 text-center no-filter no-sort">Dự án FTN không khớp dòng nào</th>
                        <th class="px-4 py-3 text-center no-filter no-sort">Đối chiếu</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse($imports as $import)
                        @php
                            $s = $import->summary;
                            $skipped = ($s['total_rows'] ?? 0) - $import->updated_rows;
                            $reasons = array_filter([
                                'Không tìm thấy' => $s['unmatched'] ?? 0,
                                'Khớp nhiều dự án' => $s['ambiguous'] ?? 0,
                                'Giữ nguyên' => $s['protected'] ?? 0,
                                'Thiếu ngày / không thuộc FTN' => $s['other_invalid'] ?? 0,
                            ]);
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 whitespace-nowrap">{{ $import->created_at->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3">{{ $import->user->name ?? $import->user_name ?? '-' }}</td>
                            <td class="px-4 py-3">{{ $import->file_name }}</td>
                            <td class="px-4 py-3 text-center">{{ $s['total_rows'] ?? 0 }}</td>
                            <td class="px-4 py-3 text-center font-semibold text-emerald-700">{{ $import->updated_rows }}</td>
                            <td class="px-4 py-3">
                                <span class="font-semibold {{ $skipped ? 'text-red-700' : '' }}">{{ $skipped }}</span>
                                @foreach($reasons as $label => $n)
                                    <div class="text-xs text-gray-500">{{ $label }}: {{ $n }}</div>
                                @endforeach
                                @if(!empty($s['skipped_tabs']))
                                    <div class="text-xs text-red-700">Không đọc được tab: {{ implode(', ', $s['skipped_tabs']) }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">{{ $s['missing'] ?? 0 }}</td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <a href="{{ route('projects.ftn-import.history.download', $import->id) }}"
                                    class="inline-flex items-center px-3 py-1.5 bg-green-600 text-white text-xs font-semibold rounded-lg hover:bg-green-700">
                                    <i class="fas fa-file-excel mr-1"></i> Tải Excel
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-gray-500">Chưa có lần import FTN nào.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if($imports->hasPages())
                <div class="px-4 py-3 border-t">{{ $imports->links() }}</div>
            @endif
        </div>
    </div>
@endsection
