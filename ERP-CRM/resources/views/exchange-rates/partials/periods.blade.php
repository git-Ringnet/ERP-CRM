{{-- Tỷ giá theo tuần / khoảng thời gian (điền sẵn vào P&L) --}}
<div class="bg-white rounded-lg shadow-sm overflow-hidden">
    <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-gray-200">
        <div>
            <h2 class="text-lg font-semibold text-gray-900">Tỷ giá theo tuần / khoảng thời gian</h2>
            <p class="text-sm text-gray-500">Tỷ giá USD được điền sẵn vào P&L theo ngày đơn hàng và chốt trên PO theo ngày tạo PO (quy đổi tổng VNĐ / USD ở Đặt hàng với hãng, Báo cáo mua hàng). Tuần chưa cấu hình thì lấy tỷ giá tuần liền trước; chưa cấu hình lần nào thì lấy tỷ giá theo ngày ở bảng dưới. Đơn / PO đã tạo giữ tỷ giá lúc tạo.</p>
        </div>
        @if($canManagePeriods)
            <button type="button" onclick="openPeriodModal()"
                class="inline-flex items-center px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark transition-colors whitespace-nowrap">
                <i class="fas fa-plus mr-2"></i> Thêm tỷ giá
            </button>
        @endif
    </div>
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tiền tệ</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Thời gian áp dụng</th>
                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Tỷ giá</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Ghi chú</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Người cấu hình</th>
                    @if($canManagePeriods)
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Thao tác</th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse($periods as $period)
                    @php
                        $periodData = [
                            'id' => $period->id,
                            'currency_id' => $period->currency_id,
                            'rate' => (float) $period->rate,
                            'start_date' => $period->start_date->toDateString(),
                            'end_date' => $period->end_date->toDateString(),
                            'note' => $period->note,
                            'is_week' => $period->isWeek(),
                        ];
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 text-sm font-medium text-gray-900">{{ $period->currency->code }}</td>
                        <td class="px-4 py-3 text-sm text-gray-900">
                            {{ $period->start_date->format('d/m/Y') }} - {{ $period->end_date->format('d/m/Y') }}
                            @if($period->isWeek())
                                <span class="ml-1 text-xs text-gray-500">(Tuần {{ $period->start_date->isoWeek() }})</span>
                            @endif
                            @if(today()->between($period->start_date, $period->end_date))
                                <span class="ml-1 px-2 py-0.5 text-xs font-semibold rounded-full bg-green-100 text-green-800">Đang áp dụng</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right text-sm font-semibold text-gray-900">{{ \App\Models\ExchangeRatePeriod::formatRate($period->rate) }}</td>
                        <td class="px-4 py-3 text-sm text-gray-500">{{ $period->note }}</td>
                        <td class="px-4 py-3 text-sm text-gray-500">{{ $period->creator?->name }}</td>
                        @if($canManagePeriods)
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <button type="button" title="Sửa" onclick="openPeriodModal({{ Js::from($periodData) }})"
                                    class="p-2 text-yellow-600 bg-yellow-50 rounded-lg hover:bg-yellow-100 transition-colors">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <form action="{{ route('exchange-rate-periods.destroy', $period) }}" method="POST" class="inline"
                                    onsubmit="return confirm('Xóa tỷ giá này? Đơn đã tạo không bị ảnh hưởng.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Xóa" class="p-2 text-red-600 bg-red-50 rounded-lg hover:bg-red-100 transition-colors">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-sm text-gray-500">Chưa cấu hình. P&L và PO đang lấy tỷ giá theo ngày ở bảng dưới.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($periods->hasPages())
        <div class="px-4 py-3 border-t border-gray-200">{{ $periods->appends(request()->except('period_page'))->links() }}</div>
    @endif
</div>

@if($canManagePeriods)
<div id="periodModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center" style="margin-top: 0">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg mx-4">
        <div class="p-6 border-b flex items-center justify-between">
            <h3 id="periodModalTitle" class="text-lg font-semibold text-gray-900">Thêm tỷ giá</h3>
            <button type="button" onclick="closePeriodModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xl"></i></button>
        </div>
        <form id="periodForm" action="{{ route('exchange-rate-periods.store') }}" method="POST" class="p-6 space-y-4">
            @csrf
            <input type="hidden" name="_method" id="periodMethod" value="POST">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tiền tệ</label>
                <select name="currency_id" id="periodCurrency" required class="w-full border border-gray-300 rounded-lg px-3 py-2">
                    @foreach($currencies as $currency)
                        <option value="{{ $currency->id }}" @selected($currency->code === 'USD')>{{ $currency->code }} - {{ $currency->name_vi }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-6 text-sm text-gray-700">
                <label><input type="radio" name="period_mode" value="week" onchange="syncPeriodMode()" checked> Theo tuần</label>
                <label><input type="radio" name="period_mode" value="range" onchange="syncPeriodMode()"> Theo khoảng thời gian</label>
            </div>
            <p id="periodWeekHint" class="text-xs text-gray-500">Chọn một ngày bất kỳ, hệ thống lấy cả tuần từ Thứ 2 đến Chủ nhật.</p>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Từ ngày</label>
                    <input type="date" name="start_date" id="periodStart" required onchange="syncPeriodMode()" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Đến ngày</label>
                    <input type="date" name="end_date" id="periodEnd" required class="w-full border border-gray-300 rounded-lg px-3 py-2">
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tỷ giá <span class="text-red-500">*</span></label>
                <input type="number" name="rate" id="periodRate" step="0.000001" min="0.000001" required placeholder="VD: 26200" class="w-full border border-gray-300 rounded-lg px-3 py-2">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Ghi chú</label>
                <input type="text" name="note" id="periodNote" maxlength="255" class="w-full border border-gray-300 rounded-lg px-3 py-2">
            </div>
            <div class="flex justify-end gap-2 pt-4">
                <button type="button" onclick="closePeriodModal()" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200">Hủy</button>
                <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary-dark"><i class="fas fa-save mr-1"></i> Lưu</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    function toDateInput(d) {
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    }

    // Chế độ tuần: kéo ngày đã chọn về Thứ 2 và tự điền Chủ nhật
    function syncPeriodMode() {
        const isWeek = document.querySelector('input[name="period_mode"]:checked').value === 'week';
        const start = document.getElementById('periodStart');
        const end = document.getElementById('periodEnd');
        end.readOnly = isWeek;
        end.classList.toggle('bg-gray-100', isWeek);
        document.getElementById('periodWeekHint').classList.toggle('hidden', !isWeek);
        if (isWeek && start.value) {
            const [y, m, d] = start.value.split('-').map(Number);
            const day = new Date(y, m - 1, d);
            day.setDate(day.getDate() - ((day.getDay() + 6) % 7));
            start.value = toDateInput(day);
            day.setDate(day.getDate() + 6);
            end.value = toDateInput(day);
        }
    }

    function openPeriodModal(period = null) {
        const form = document.getElementById('periodForm');
        const storeUrl = @json(route('exchange-rate-periods.store'));
        form.reset();
        form.action = period ? `${storeUrl}/${period.id}` : storeUrl;
        document.getElementById('periodMethod').value = period ? 'PUT' : 'POST';
        document.getElementById('periodModalTitle').textContent = period ? 'Sửa tỷ giá' : 'Thêm tỷ giá';
        document.getElementById('periodStart').value = period ? period.start_date : toDateInput(new Date());
        if (period) {
            document.getElementById('periodCurrency').value = period.currency_id;
            document.getElementById('periodEnd').value = period.end_date;
            document.getElementById('periodRate').value = period.rate;
            document.getElementById('periodNote').value = period.note || '';
            document.querySelector(`input[name="period_mode"][value="${period.is_week ? 'week' : 'range'}"]`).checked = true;
        }
        syncPeriodMode();
        document.getElementById('periodModal').classList.remove('hidden');
    }

    function closePeriodModal() {
        document.getElementById('periodModal').classList.add('hidden');
    }
</script>
@endpush
@endif
