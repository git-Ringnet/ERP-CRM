{{-- Tab chuyển giữa danh sách Khách hàng (Partner) và End User (EU) --}}
<div class="flex gap-1 mb-4 border-b border-gray-200">
    <a href="{{ route('customers.index') }}"
       class="px-4 py-2 text-sm font-medium -mb-px border-b-2 {{ request()->routeIs('customers.*') ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
        <i class="fas fa-handshake mr-1"></i>Khách hàng (Partner)
    </a>
    <a href="{{ route('end-users.index') }}"
       class="px-4 py-2 text-sm font-medium -mb-px border-b-2 {{ request()->routeIs('end-users.*') ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
        <i class="fas fa-building mr-1"></i>End User (EU)
    </a>
</div>
