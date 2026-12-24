<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tỷ giá cấu hình theo tuần / khoảng thời gian (tính cả ngày đầu và ngày cuối), dùng để điền tỷ giá P&L.
 */
class ExchangeRatePeriod extends Model
{
    use LogsActivity;

    /** Vai trò được thêm / sửa / xóa tỷ giá cấu hình */
    public const MANAGER_ROLES = ['super_admin', 'admin', 'accountant'];

    protected $fillable = ['currency_id', 'rate', 'start_date', 'end_date', 'note', 'created_by'];

    protected $casts = [
        'rate' => 'decimal:6',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Các khoảng có ít nhất 1 ngày chung với [$start, $end] */
    public function scopeOverlapping(Builder $query, int $currencyId, $start, $end): Builder
    {
        return $query->where('currency_id', $currencyId)
            ->where('start_date', '<=', Carbon::parse($end)->toDateString())
            ->where('end_date', '>=', Carbon::parse($start)->toDateString());
    }

    /** Bỏ phần thập phân khi tỷ giá chẵn: 26,000 ; 25,890.5 */
    public static function formatRate($rate): string
    {
        $text = number_format((float) $rate, 2);

        return rtrim(rtrim($text, '0'), '.');
    }

    /** Đúng 1 tuần Thứ 2 - Chủ nhật */
    public function isWeek(): bool
    {
        return $this->start_date->isMonday()
            && $this->start_date->copy()->addDays(6)->isSameDay($this->end_date);
    }

    /**
     * Tỷ giá kế toán áp dụng cho 1 loại tiền tại 1 ngày: khoảng đã cấu hình chứa ngày đó; tuần nào chưa
     * cấu hình thì lấy khoảng liền trước gần nhất; chưa cấu hình lần nào thì lấy tỷ giá theo ngày
     * gần nhất (Vietcombank / nhập tay). Null nếu chưa có tỷ giá nào.
     *
     * @return array{rate: float, start_date: ?string, end_date: ?string, source: string}|null
     */
    public static function configuredRateFor(int $currencyId, $date): ?array
    {
        $day = Carbon::parse($date ?: now())->toDateString();

        $period = static::where('currency_id', $currencyId)
            ->where('start_date', '<=', $day)
            ->orderByDesc('start_date')
            ->first();
        if ($period && (float) $period->rate > 0) {
            return [
                'rate' => (float) $period->rate,
                'start_date' => $period->start_date->toDateString(),
                'end_date' => $period->end_date->toDateString(),
                'source' => $period->end_date->toDateString() >= $day ? 'period' : 'previous_period',
            ];
        }

        $daily = ExchangeRate::getRateForDate($currencyId, $day);
        if ($daily && (float) $daily->rate > 0) {
            return [
                'rate' => (float) $daily->rate,
                'start_date' => $daily->effective_date->toDateString(),
                'end_date' => null,
                'source' => 'daily',
            ];
        }

        return null;
    }

    /** Tỷ giá USD kế toán áp dụng tại 1 ngày (dùng cho PO), null nếu chưa có tỷ giá nào */
    public static function usdRateFor($date): ?float
    {
        $usdId = PurchaseOrder::usdCurrency()?->id;

        return $usdId ? static::configuredRateFor($usdId, $date)['rate'] ?? null : null;
    }

    /**
     * Tỷ giá USD để điền vào P&L tại 1 ngày, cùng quy tắc với PO (configuredRateFor): khoảng đã cấu hình
     * chứa ngày đó, tuần chưa cấu hình thì lấy khoảng liền trước, chưa cấu hình lần nào thì lấy tỷ giá
     * theo ngày gần nhất (Vietcombank / nhập tay). Null nếu chưa có tỷ giá nào.
     */
    public static function pnlRateFor($date): ?float
    {
        $usdId = Currency::where('code', 'USD')->value('id');
        $rate = $usdId ? static::configuredRateFor($usdId, $date)['rate'] ?? null : null;

        return $rate > 0 ? round((float) $rate, 2) : null;
    }
}
