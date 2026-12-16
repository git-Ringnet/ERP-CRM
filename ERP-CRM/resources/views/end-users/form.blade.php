@extends('layouts.app')

@section('title', $endUser->exists ? 'Sửa End User' : 'Thêm End User')
@section('page-title', $endUser->exists ? 'Sửa End User (EU)' : 'Thêm End User (EU)')

@section('content')
@include('end-users._tabs')
@php
    $industryVal = old('industry', $endUser->industry);
    $inputCls = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary';
@endphp
<form action="{{ $endUser->exists ? route('end-users.update', $endUser) : route('end-users.store') }}" method="POST"
      class="bg-white rounded-lg shadow-sm p-6 space-y-6">
    @csrf
    @if($endUser->exists) @method('PUT') @endif

    @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-3 text-sm">
            <ul class="list-disc ml-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div>
        <h3 class="text-base font-semibold text-gray-800 mb-3"><i class="fas fa-building mr-2 text-primary"></i>Thông tin End User</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tên tiếng Việt <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name', $endUser->name) }}" required class="{{ $inputCls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tên tiếng Anh</label>
                <input type="text" name="name_en" value="{{ old('name_en', $endUser->name_en) }}" class="{{ $inputCls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tên viết tắt</label>
                <input type="text" name="abbr" value="{{ old('abbr', $endUser->abbr) }}" class="{{ $inputCls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">MST / Website</label>
                <input type="text" name="tax_code" value="{{ old('tax_code', $endUser->tax_code) }}" class="{{ $inputCls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tỉnh / Thành phố</label>
                <input type="text" name="province" value="{{ old('province', $endUser->province) }}" class="{{ $inputCls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Ngành nghề</label>
                <select name="industry" class="{{ $inputCls }}">
                    <option value="">-- Chọn --</option>
                    @foreach($industries as $key => $label)
                        <option value="{{ $key }}" @selected($industryVal === $key)>{{ $label }}</option>
                    @endforeach
                    @if($industryVal && !array_key_exists($industryVal, $industries))
                        <option value="{{ $industryVal }}" selected>{{ $industryVal }}</option>
                    @endif
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Địa chỉ</label>
                <input type="text" name="address" value="{{ old('address', $endUser->address) }}" class="{{ $inputCls }}">
            </div>
        </div>
    </div>

    <div>
        <h3 class="text-base font-semibold text-gray-800 mb-3"><i class="fas fa-user mr-2 text-primary"></i>Người liên hệ phía EU</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Họ tên</label>
                <input type="text" name="contact_name" value="{{ old('contact_name', $endUser->contact_name) }}" class="{{ $inputCls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Chức danh</label>
                <input type="text" name="contact_position" value="{{ old('contact_position', $endUser->contact_position) }}" class="{{ $inputCls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">SĐT</label>
                <input type="text" name="contact_phone" value="{{ old('contact_phone', $endUser->contact_phone) }}" class="{{ $inputCls }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                <input type="email" name="contact_email" value="{{ old('contact_email', $endUser->contact_email) }}" class="{{ $inputCls }}">
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Ghi chú</label>
                <textarea name="note" rows="3" class="{{ $inputCls }}">{{ old('note', $endUser->note) }}</textarea>
            </div>
        </div>
    </div>

    <div class="flex justify-end gap-2">
        <a href="{{ $endUser->exists ? route('end-users.show', $endUser) : route('end-users.index') }}"
           class="px-4 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 text-sm">Hủy</a>
        <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark text-sm">
            <i class="fas fa-save mr-1"></i>Lưu
        </button>
    </div>
</form>
@endsection
