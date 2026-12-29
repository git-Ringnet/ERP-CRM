@extends('layouts.app')

@section('title', 'Sửa nhà cung cấp')
@section('page-title', 'Chỉnh sửa nhà cung cấp')

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between">
        <a href="{{ route('suppliers.index') }}" class="inline-flex items-center px-3 py-1.5 text-sm bg-gray-100 text-gray-700 rounded-md hover:bg-gray-200">
            <i class="fas fa-arrow-left mr-2"></i>Quay lại
        </a>
        <a href="{{ route('suppliers.show', $supplier->id) }}" class="inline-flex items-center px-3 py-1.5 text-sm bg-blue-100 text-blue-700 rounded-md hover:bg-blue-200">
            <i class="fas fa-eye mr-2"></i>Xem chi tiết
        </a>
    </div>

    <form action="{{ route('suppliers.update', $supplier->id) }}" method="POST" x-data="{ 
        contacts: {{ $supplier->contacts->count() > 0 ? json_encode($supplier->contacts->map(function($c) { return ['id' => $c->id, 'name' => $c->name, 'first_name' => $c->first_name, 'last_name' => $c->last_name, 'title' => $c->title, 'position' => $c->position, 'phone' => $c->phone, 'email' => $c->email, 'note' => $c->note, 'is_primary' => (bool)$c->is_primary]; })) : json_encode([['name' => '', 'first_name' => '', 'last_name' => '', 'title' => '', 'position' => '', 'phone' => '', 'email' => '', 'note' => '', 'is_primary' => true]]) }},
        addContact() {
            this.contacts.push({ name: '', first_name: '', last_name: '', title: '', position: '', phone: '', email: '', note: '', is_primary: false });
        },
        removeContact(index) {
            if (this.contacts.length > 1) {
                this.contacts.splice(index, 1);
            }
        },
        setPrimary(index) {
            this.contacts.forEach((c, i) => c.is_primary = (i === index));
        },
        updateFullName(index) {
            this.contacts[index].name = ((this.contacts[index].last_name || '') + ' ' + (this.contacts[index].first_name || '')).trim();
        },
        errors: {{ json_encode($errors->toArray()) }}
    }">
        @csrf
        @method('PUT')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2 space-y-4">
                <div class="bg-white rounded-lg shadow-sm">
                    <div class="px-4 py-3 border-b border-gray-200">
                        <h2 class="text-base font-semibold text-gray-800"><i class="fas fa-truck mr-2 text-primary"></i>Thông tin cơ bản</h2>
                    </div>
                    <div class="p-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label for="code" class="block text-sm font-medium text-gray-700 mb-1">Mã NCC <span class="text-red-500">*</span></label>
                                <input type="text" name="code" id="code" value="{{ old('code', $supplier->code) }}" required
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary @error('code') border-red-500 @enderror">
                                @error('code')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="name" class="block text-sm font-medium text-gray-700 mb-1">Tên nhà cung cấp <span class="text-red-500">*</span></label>
                                <input type="text" name="name" id="name" value="{{ old('name', $supplier->name) }}" required
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary @error('name') border-red-500 @enderror">
                                @error('name')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email <span class="text-red-500">*</span></label>
                                <input type="email" name="email" id="email" value="{{ old('email', $supplier->email) }}" required
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary @error('email') border-red-500 @enderror">
                                @error('email')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">Điện thoại <span class="text-red-500">*</span></label>
                                <input type="tel" name="phone" id="phone" value="{{ old('phone', $supplier->phone) }}" required pattern="[0-9]+" title="Chỉ được nhập số"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary @error('phone') border-red-500 @enderror">
                                @error('phone')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <!-- Removed simple contact_person field, now handled by dynamic contacts below -->
                            <div>
                                <label for="tax_code" class="block text-sm font-medium text-gray-700 mb-1">Mã số thuế</label>
                                <div class="relative">
                                    <input type="text" name="tax_code" id="tax_code" value="{{ old('tax_code', $supplier->tax_code) }}" placeholder="Nhập MST để tìm"
                                           class="w-full px-3 py-1.5 pr-10 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                                    <button type="button" id="btn-search-tax" 
                                            class="absolute right-0 top-0 h-full px-3 text-gray-400 hover:text-primary transition-colors focus:outline-none"
                                            title="Tìm kiếm thông tin từ mã số thuế">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="md:col-span-2">
                                <label for="address" class="block text-sm font-medium text-gray-700 mb-1">Địa chỉ</label>
                                <input type="text" name="address" id="address" value="{{ old('address', $supplier->address) }}"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                            </div>
                            <div>
                                <label for="website" class="block text-sm font-medium text-gray-700 mb-1">Website</label>
                                <input type="url" name="website" id="website" value="{{ old('website', $supplier->website) }}"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                            </div>
                            <div>
                                <label for="product_type" class="block text-sm font-medium text-gray-700 mb-1">Loại sản phẩm</label>
                                <input type="text" name="product_type" id="product_type" value="{{ old('product_type', $supplier->product_type) }}"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Người liên hệ (Folder style) -->
                <div class="bg-white rounded-lg shadow-sm">
                    <div class="px-4 py-3 border-b border-gray-200 flex justify-between items-center bg-gray-50">
                        <h2 class="text-base font-semibold text-gray-800">
                            <i class="fas fa-users mr-2 text-primary"></i>Danh sách người liên hệ
                        </h2>
                        <button type="button" @click="addContact()" class="px-3 py-1 bg-primary text-white rounded-md hover:bg-primary-dark text-xs transition-colors">
                            <i class="fas fa-plus mr-1"></i>Thêm người liên hệ
                        </button>
                    </div>
                    <div class="p-4 space-y-4">
                        <template x-for="(contact, index) in contacts" :key="index">
                            <div class="p-4 border border-gray-200 rounded-lg relative bg-gray-50/50">
                                <div class="flex justify-between items-center mb-3">
                                    <span class="text-sm font-bold text-gray-500 uppercase" x-text="`Người liên hệ #${index + 1}`"></span>
                                    <div class="flex items-center gap-3">
                                        <label class="flex items-center cursor-pointer">
                                            <input type="radio" :name="`primary_contact_indicator`" :checked="contact.is_primary" @change="setPrimary(index)" class="form-radio text-primary h-4 w-4">
                                            <span class="ml-2 text-xs text-gray-600">Liên hệ chính</span>
                                            <input type="hidden" :name="`contacts[${index}][is_primary]`" :value="contact.is_primary ? 1 : 0">
                                        </label>
                                        <button type="button" @click="removeContact(index)" x-show="contacts.length > 1" class="text-red-500 hover:text-red-700 transition-colors">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">Xưng hô (Mr/Ms/Mrs)</label>
                                        <input type="text" :name="`contacts[${index}][title]`" x-model="contact.title" placeholder="Mr, Ms..."
                                               class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                                    </div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="block text-xs font-medium text-gray-700 mb-1">Tên <span class="text-red-500">*</span></label>
                                            <input type="text" :name="`contacts[${index}][first_name]`" x-model="contact.first_name" @input="updateFullName(index)" required placeholder="Tên"
                                                   class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-700 mb-1">Họ</label>
                                            <input type="text" :name="`contacts[${index}][last_name]`" x-model="contact.last_name" @input="updateFullName(index)" placeholder="Họ và tên đệm"
                                                   class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                                        </div>
                                        <input type="hidden" :name="`contacts[${index}][name]`" x-model="contact.name">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">Chức vụ <span class="text-red-500">*</span></label>
                                        <input type="text" :name="`contacts[${index}][position]`" x-model="contact.position" required placeholder="VD: Giám đốc, Kế toán..."
                                               class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                                        <template x-if="errors[`contacts.${index}.position`]">
                                            <p class="mt-1 text-[10px] text-red-500" x-text="errors[`contacts.${index}.position`][0]"></p>
                                        </template>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">Số điện thoại <span class="text-red-500">*</span></label>
                                        <input type="tel" :name="`contacts[${index}][phone]`" x-model="contact.phone" required placeholder="Nhập SĐT"
                                               class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">Email <span class="text-red-500">*</span></label>
                                        <input type="email" :name="`contacts[${index}][email]`" x-model="contact.email" required placeholder="example@gmail.com"
                                               class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                                        <template x-if="errors[`contacts.${index}.email`]">
                                            <p class="mt-1 text-[10px] text-red-500" x-text="errors[`contacts.${index}.email`][0]"></p>
                                        </template>
                                    </div>
                                    <div class="md:col-span-2">
                                        <label class="block text-xs font-medium text-gray-700 mb-1">Ghi chú</label>
                                        <input type="text" :name="`contacts[${index}][note]`" x-model="contact.note" placeholder="Thông tin thêm..."
                                               class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>


                <div class="bg-white rounded-lg shadow-sm">
                    <div class="px-4 py-3 border-b border-gray-200">
                        <h2 class="text-base font-semibold text-gray-800"><i class="fas fa-sticky-note mr-2 text-primary"></i>Ghi chú</h2>
                    </div>
                    <div class="p-4">
                        <textarea name="note" id="note" rows="3" class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">{{ old('note', $supplier->note) }}</textarea>
                    </div>
                </div>
            </div>

            <div class="space-y-4">
                <div class="bg-white rounded-lg shadow-sm">
                    <div class="px-4 py-3 border-b border-gray-200">
                        <h2 class="text-base font-semibold text-gray-800"><i class="fas fa-percent mr-2 text-green-600"></i>Chính sách chiết khấu</h2>
                    </div>
                    <div class="p-4 space-y-4">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label for="base_discount" class="block text-sm font-medium text-gray-700 mb-1">Chiết khấu cơ bản (%)</label>
                                <input type="number" name="base_discount" id="base_discount" value="{{ old('base_discount', $supplier->base_discount) }}" min="0" max="100" step="0.1"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                                <p class="mt-1 text-xs text-gray-500">Áp dụng cho mọi đơn hàng</p>
                            </div>
                            <div>
                                <label for="volume_discount" class="block text-sm font-medium text-gray-700 mb-1">CK theo số lượng (%)</label>
                                <input type="number" name="volume_discount" id="volume_discount" value="{{ old('volume_discount', $supplier->volume_discount) }}" min="0" max="100" step="0.1"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label for="volume_threshold" class="block text-sm font-medium text-gray-700 mb-1">Ngưỡng số lượng</label>
                                <input type="number" name="volume_threshold" id="volume_threshold" value="{{ old('volume_threshold', $supplier->volume_threshold) }}" min="0"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                                <p class="mt-1 text-xs text-gray-500">Số SP tối thiểu để áp dụng CK số lượng</p>
                            </div>
                            <div>
                                <label for="early_payment_discount" class="block text-sm font-medium text-gray-700 mb-1">CK thanh toán sớm (%)</label>
                                <input type="number" name="early_payment_discount" id="early_payment_discount" value="{{ old('early_payment_discount', $supplier->early_payment_discount) }}" min="0" max="100" step="0.1"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label for="early_payment_days" class="block text-sm font-medium text-gray-700 mb-1">Số ngày TT sớm</label>
                                <input type="number" name="early_payment_days" id="early_payment_days" value="{{ old('early_payment_days', $supplier->early_payment_days) }}" min="0"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                            </div>
                            <div>
                                <label for="special_discount" class="block text-sm font-medium text-gray-700 mb-1">CK đặc biệt (%)</label>
                                <input type="number" name="special_discount" id="special_discount" value="{{ old('special_discount', $supplier->special_discount) }}" min="0" max="100" step="0.1"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                            </div>
                        </div>
                        <div>
                            <label for="special_discount_condition" class="block text-sm font-medium text-gray-700 mb-1">Điều kiện CK đặc biệt</label>
                            <textarea name="special_discount_condition" id="special_discount_condition" rows="2" placeholder="VD: Đơn hàng trên 500 triệu..."
                                      class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">{{ old('special_discount_condition', $supplier->special_discount_condition) }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm">
                    <div class="px-4 py-3 border-b border-gray-200">
                        <h2 class="text-base font-semibold text-gray-800"><i class="fas fa-credit-card mr-2 text-primary"></i>Thanh toán</h2>
                    </div>
                    <div class="p-4">
                        <label for="payment_terms" class="block text-sm font-medium text-gray-700 mb-1">Điều khoản thanh toán (ngày)</label>
                        <input type="number" name="payment_terms" id="payment_terms" value="{{ old('payment_terms', $supplier->payment_terms) }}" min="0"
                               class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                        <p class="mt-1 text-xs text-gray-500">Số ngày được phép thanh toán sau khi nhận hàng</p>

                        <label for="po_currency" class="block text-sm font-medium text-gray-700 mb-1 mt-4">Loại tiền mua hàng (PO)</label>
                        <select name="po_currency" id="po_currency"
                                class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-primary focus:border-primary">
                            <option value="USD">USD ($) - mua bằng ngoại tệ</option>
                            <option value="VND" {{ old('po_currency', $supplier->po_currency) === 'VND' ? 'selected' : '' }}>VNĐ (đ) - mua trong nước</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">PO mới của nhà cung cấp này tự lấy loại tiền này. PO đã tạo không đổi.</p>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm p-4">
                    <button type="submit" class="w-full px-4 py-2 bg-primary text-white rounded-md hover:bg-primary-dark transition-colors font-medium text-sm">
                        <i class="fas fa-save mr-2"></i>Cập nhật
                    </button>
                    <a href="{{ route('suppliers.index') }}" class="mt-2 w-full inline-block text-center px-4 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 text-sm">
                        Hủy bỏ
                    </a>
                </div>

                <div class="bg-gray-50 rounded-lg p-3 text-xs text-gray-600">
                    <div class="flex justify-between mb-1">
                        <span>Ngày tạo:</span>
                        <span class="font-medium">{{ \Carbon\Carbon::parse($supplier->created_at)->format('d/m/Y H:i') }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Cập nhật:</span>
                        <span class="font-medium">{{ \Carbon\Carbon::parse($supplier->updated_at)->format('d/m/Y H:i') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.querySelector('form');
        if (!form) return;

        form.addEventListener('submit', function() {
            const numericInputs = [
                'payment_terms', 
                'base_discount', 
                'volume_discount', 
                'volume_threshold', 
                'early_payment_discount', 
                'early_payment_days', 
                'special_discount'
            ];
            
            numericInputs.forEach(id => {
                const input = document.getElementById(id);
                if (input && input.value.trim() === '') {
                    input.value = '0'; // Default to 0 format to avoid SQL null constraints.
                }
            });
        });

        // Tax ID Search Logic
        const btnSearchTax = document.getElementById('btn-search-tax');
        if (btnSearchTax) {
            btnSearchTax.addEventListener('click', async function() {
                const taxCode = document.getElementById('tax_code').value.trim();
                if (!taxCode) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Thông báo',
                        text: 'Vui lòng nhập mã số thuế trước khi tìm kiếm',
                        confirmButtonColor: '#3085d6',
                    });
                    return;
                }

                const btn = this;
                const originalIcon = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                btn.disabled = true;

                try {
                    const response = await axios.get(`https://api.vietqr.io/v2/business/${taxCode}`);
                    
                    if (response.data.code === '00' && response.data.data) {
                        const data = response.data.data;
                        
                        // Populate fields
                        if (data.name) {
                            document.getElementById('name').value = data.name;
                        }
                        if (data.address) {
                            document.getElementById('address').value = data.address;
                        }
                        
                        Swal.fire({
                            icon: 'success',
                            title: 'Thành công',
                            text: 'Đã cập nhật thông tin từ mã số thuế',
                            timer: 1500,
                            showConfirmButton: false
                        });
                    } else {
                        throw new Error(response.data.desc || 'Không tìm thấy thông tin cho mã số thuế này');
                    }
                } catch (error) {
                    console.error('Tax lookup error:', error);
                    let errorMessage = 'Có lỗi xảy ra khi tra cứu mã số thuế';
                    if (error.response && error.response.data && error.response.data.desc) {
                        errorMessage = error.response.data.desc;
                    } else if (error.message) {
                        errorMessage = error.message;
                    }

                    Swal.fire({
                        icon: 'error',
                        title: 'Lỗi tra cứu',
                        text: errorMessage,
                        confirmButtonColor: '#d33',
                    });
                } finally {
                    btn.innerHTML = originalIcon;
                    btn.disabled = false;
                }
            });
        }
    });
</script>
@endpush
