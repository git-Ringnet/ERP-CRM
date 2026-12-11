<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lịch sử mỗi lần xác nhận cập nhật dự án từ file FTN Deal Reg.
 */
class FtnImport extends Model
{
    protected $fillable = ['user_id', 'user_name', 'file_name', 'updated_rows', 'summary', 'report'];

    protected $casts = [
        'summary' => 'array',
        'report' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Admin, BOD, PM, PO xem mọi lần import; người khác chỉ xem lần import của mình.
     */
    public function scopeVisibleTo($query, User $user)
    {
        return $user->can('viewReport', Project::class)
            ? $query
            : $query->where('user_id', $user->id);
    }
}
