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
     * Tỷ giá USD để điền vào P&L tại 1 ngày: ưu tiên khoảng đã cấu hình,
     * không có thì lấy tỷ giá theo ngày gần nhất (Vietcombank / nhập tay). Null nếu chưa có tỷ giá nào.
     */
    public static function pnlRateFor($date): ?float
    {
        $usdId = Currency::where('code', 'USD')->value('id');
        if (!$usdId) {
            return null;
        }
        $date = $date ?: now();

        $rate = static::overlapping($usdId, $date, $date)->value('rate')
            ?? ExchangeRate::getRateForDate($usdId, $date)?->rate;

        return $rate > 0 ? round((float) $rate, 2) : null;
    }
}
