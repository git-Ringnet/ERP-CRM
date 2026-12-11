{{-- SAL-PRJ-023: popup nhắc cập nhật Forecast, hiện khi đăng nhập (và lần mở ERP đầu tiên mỗi ngày) từ ngày 25 đến cuối tháng --}}
@php
    $forecastPopupCount = 0;
    $forecastPopupDay = today()->toDateString();

    if (auth()->check() && now()->day >= \App\Models\Project::FORECAST_REMINDER_DAY && session('forecast_popup_day') !== $forecastPopupDay) {
        // Đang đứng sẵn ở danh sách Forecast thì không cần popup
        if (!(request()->routeIs('projects.index') && request('team') === 'active_forecast')) {
            $forecastPopupCount = \App\Models\Project::needsForecastReview()
                ->where(fn ($q) => $q->where('manager_id', auth()->id())->orWhere('secondary_manager_id', auth()->id()))
                ->count();
        }
        session(['forecast_popup_day' => $forecastPopupDay]);
    }
@endphp

@if($forecastPopupCount > 0)
    <div id="forecastLoginReminder" role="dialog" aria-modal="true" aria-labelledby="forecastLoginReminderTitle"
        class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4" style="z-index: 9999">
        <div class="bg-white rounded-xl shadow-lg w-full max-w-md p-6 text-center">
            <i class="fas fa-chart-line text-4xl text-orange-500 mb-3"></i>
            <h3 id="forecastLoginReminderTitle" class="text-lg font-bold text-gray-900 mb-2">
                Nhắc cập nhật Forecast dự án tháng {{ now()->format('m/Y') }}
            </h3>
            <p class="text-sm text-gray-700 mb-5">
                Bạn còn <b class="text-red-600">{{ $forecastPopupCount }} dự án Active</b> chưa cập nhật Forecast
                (Pipeline / Best Case / Commit). Vui lòng cập nhật trước ngày {{ now()->endOfMonth()->format('d/m') }}.
            </p>
            <div class="flex justify-center gap-3">
                <button type="button" onclick="document.getElementById('forecastLoginReminder').remove()"
                    class="px-4 py-2 text-sm font-semibold bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg">Để sau</button>
                <a href="{{ route('projects.index', ['team' => 'active_forecast']) }}"
                    class="px-4 py-2 text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg">Cập nhật ngay</a>
            </div>
        </div>
    </div>
@endif
