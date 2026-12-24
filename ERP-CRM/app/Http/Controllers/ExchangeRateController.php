<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\ExchangeRatePeriod;
use App\Services\ExchangeRateService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class ExchangeRateController extends Controller
{
    protected ExchangeRateService $exchangeRateService;

    public function __construct(ExchangeRateService $exchangeRateService)
    {
        $this->exchangeRateService = $exchangeRateService;
    }

    /**
     * Hiển thị danh sách tỷ giá
     */
    public function index(Request $request)
    {
        $query = ExchangeRate::with(['currency', 'creator']);

        // Filter by currency
        if ($request->filled('currency_id')) {
            $query->where('currency_id', $request->currency_id);
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->where('effective_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('effective_date', '<=', $request->date_to);
        }

        // Filter by source
        if ($request->filled('source')) {
            $query->where('source', $request->source);
        }

        $rates = $query->orderBy('effective_date', 'desc')
                       ->orderBy('currency_id')
                       ->paginate(20);

        $currencies = Currency::active()->foreign()->orderBy('sort_order')->get();

        $periods = ExchangeRatePeriod::with(['currency', 'creator'])
            ->orderByDesc('start_date')
            ->orderBy('currency_id')
            ->paginate(10, ['*'], 'period_page');
        $canManagePeriods = auth()->user()->hasAnyRole(ExchangeRatePeriod::MANAGER_ROLES);

        return view('exchange-rates.index', compact('rates', 'currencies', 'periods', 'canManagePeriods'));
    }

    /**
     * Thêm tỷ giá theo tuần / khoảng thời gian
     */
    public function storePeriod(Request $request)
    {
        ExchangeRatePeriod::create($this->validatePeriod($request) + ['created_by' => auth()->id()]);

        return redirect()->route('exchange-rates.index')
            ->with('success', 'Đã lưu tỷ giá theo khoảng thời gian.');
    }

    public function updatePeriod(Request $request, ExchangeRatePeriod $period)
    {
        $period->update($this->validatePeriod($request, $period) + ['created_by' => auth()->id()]);

        return redirect()->route('exchange-rates.index')
            ->with('success', 'Đã cập nhật tỷ giá. Các đơn đã tạo vẫn giữ tỷ giá lúc tạo.');
    }

    public function destroyPeriod(ExchangeRatePeriod $period)
    {
        $this->ensureCanManagePeriods();
        $period->delete();

        return redirect()->route('exchange-rates.index')
            ->with('success', 'Đã xóa tỷ giá theo khoảng thời gian.');
    }

    private function ensureCanManagePeriods(): void
    {
        abort_unless(
            auth()->user()->hasAnyRole(ExchangeRatePeriod::MANAGER_ROLES),
            403,
            'Chỉ Kế toán hoặc Quản trị viên được cấu hình tỷ giá.'
        );
    }

    private function validatePeriod(Request $request, ?ExchangeRatePeriod $period = null): array
    {
        $this->ensureCanManagePeriods();

        $validated = $request->validate([
            'currency_id' => 'required|exists:currencies,id,is_base,0',
            'rate' => 'required|numeric|min:0.000001|max:999999999',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'note' => 'nullable|string|max:255',
        ], [
            'end_date.after_or_equal' => 'Ngày kết thúc phải từ ngày bắt đầu trở đi.',
        ]);

        // Mỗi ngày chỉ có 1 tỷ giá cấu hình cho 1 loại tiền
        $conflict = ExchangeRatePeriod::overlapping($validated['currency_id'], $validated['start_date'], $validated['end_date'])
            ->when($period, fn ($q) => $q->where('id', '!=', $period->id))
            ->first();
        if ($conflict) {
            throw ValidationException::withMessages([
                'start_date' => sprintf(
                    'Khoảng thời gian bị trùng với tỷ giá %s đã cấu hình từ %s đến %s.',
                    ExchangeRatePeriod::formatRate($conflict->rate),
                    $conflict->start_date->format('d/m/Y'),
                    $conflict->end_date->format('d/m/Y')
                ),
            ]);
        }

        return $validated;
    }

    /**
     * Lưu tỷ giá thủ công
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'currency_id' => 'required|exists:currencies,id',
            'rate' => 'required|numeric|min:0.000001',
            'effective_date' => 'required|date',
        ]);

        $this->exchangeRateService->storeManualRate(
            $validated['currency_id'],
            $validated['rate'],
            Carbon::parse($validated['effective_date']),
            auth()->id()
        );

        return redirect()->route('exchange-rates.index')
            ->with('success', 'Đã lưu tỷ giá thành công.');
    }

    /**
     * Cập nhật tỷ giá
     */
    public function update(Request $request, ExchangeRate $exchangeRate)
    {
        $validated = $request->validate([
            'rate' => 'required|numeric|min:0.000001',
        ]);

        $exchangeRate->update([
            'rate' => $validated['rate'],
            'source' => 'manual',
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('exchange-rates.index')
            ->with('success', 'Đã cập nhật tỷ giá thành công.');
    }

    /**
     * Fetch tỷ giá từ Vietcombank (on-demand)
     */
    public function fetchToday()
    {
        $result = $this->exchangeRateService->fetchAndStore(Carbon::today());

        if ($result['success']) {
            return redirect()->route('exchange-rates.index')
                ->with('success', "Đã cập nhật {$result['currencies_updated']} tỷ giá từ Vietcombank.");
        }

        $errorMsg = implode('; ', $result['errors']);
        return redirect()->route('exchange-rates.index')
            ->with('error', "Lỗi fetch tỷ giá: {$errorMsg}");
    }

    /**
     * API: Lấy tỷ giá cho 1 loại tiền tệ tại 1 ngày (dùng cho AJAX)
     */
    public function getRate(Request $request)
    {
        $validated = $request->validate([
            'currency_id' => 'required|exists:currencies,id',
            'date' => 'required|date',
        ]);

        $currency = Currency::find($validated['currency_id']);

        if ($currency->isBase()) {
            return response()->json([
                'rate' => 1,
                'currency' => $currency,
                'is_base' => true,
            ]);
        }

        // config=1: tỷ giá kế toán cấu hình theo tuần / khoảng thời gian (tuần chưa cấu hình lấy tuần liền trước)
        if ($request->boolean('config')) {
            $configured = ExchangeRatePeriod::configuredRateFor($currency->id, $validated['date']);

            return response()->json([
                'rate' => $configured['rate'] ?? null,
                'start_date' => $configured['start_date'] ?? null,
                'end_date' => $configured['end_date'] ?? null,
                'source' => $configured['source'] ?? null,
                'currency' => $currency,
                'is_base' => false,
            ]);
        }

        $exchangeRate = ExchangeRate::getRateForDate($currency->id, $validated['date']);

        return response()->json([
            'rate' => $exchangeRate ? (float) $exchangeRate->rate : null,
            'effective_date' => $exchangeRate ? $exchangeRate->effective_date->toDateString() : null,
            'source' => $exchangeRate ? $exchangeRate->source : null,
            'currency' => $currency,
            'is_base' => false,
        ]);
    }
}
