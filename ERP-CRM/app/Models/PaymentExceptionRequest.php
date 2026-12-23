<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Yêu cầu duyệt ngoại lệ thanh toán do Sales gửi BOD (toàn đơn khi schedule_id trống, hoặc từng đợt).
 */
class PaymentExceptionRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'sale_id', 'schedule_id', 'requested_by', 'reason', 'attachment_paths',
        'status', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected $casts = [
        'attachment_paths' => 'array',
        'decided_at' => 'datetime',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function schedule()
    {
        return $this->belongsTo(SalePaymentSchedule::class, 'schedule_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }
}
