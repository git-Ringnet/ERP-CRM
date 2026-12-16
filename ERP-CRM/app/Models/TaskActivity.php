<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lịch sử công việc: cập nhật, bình luận, đổi hạn, nghiệm thu...
 */
class TaskActivity extends Model
{
    public const TYPES = [
        'created' => ['Giao việc', 'fas fa-plus-circle', 'text-primary'],
        'assigned' => ['Phân công', 'fas fa-user-check', 'text-amber-600'],
        'started' => ['Bắt đầu', 'fas fa-play', 'text-blue-600'],
        'progress' => ['Cập nhật tiến độ', 'fas fa-chart-line', 'text-blue-600'],
        'comment' => ['Bình luận', 'fas fa-comment', 'text-gray-500'],
        'report' => ['Báo cáo tiến độ', 'fas fa-clipboard-list', 'text-indigo-600'],
        'checklist' => ['Checklist', 'fas fa-tasks', 'text-teal-600'],
        'collaborator' => ['Người phối hợp', 'fas fa-users', 'text-teal-600'],
        'attachment' => ['Tài liệu', 'fas fa-paperclip', 'text-gray-500'],
        'updated' => ['Sửa thông tin', 'fas fa-edit', 'text-gray-500'],
        'deadline' => ['Thay đổi hạn', 'fas fa-calendar-alt', 'text-orange-600'],
        'extension_requested' => ['Đề xuất dời hạn', 'fas fa-calendar-plus', 'text-orange-600'],
        'extension_approved' => ['Duyệt dời hạn', 'fas fa-calendar-check', 'text-green-600'],
        'extension_rejected' => ['Từ chối dời hạn', 'fas fa-calendar-times', 'text-red-600'],
        'submitted' => ['Gửi kết quả', 'fas fa-paper-plane', 'text-purple-600'],
        'accepted' => ['Nghiệm thu đạt', 'fas fa-check-double', 'text-green-600'],
        'returned' => ['Trả lại', 'fas fa-undo', 'text-red-600'],
        'completed' => ['Hoàn thành', 'fas fa-check-circle', 'text-green-600'],
        'reopened' => ['Mở lại', 'fas fa-redo', 'text-amber-600'],
        'cancelled' => ['Hủy việc', 'fas fa-ban', 'text-red-600'],
    ];

    protected $fillable = ['task_id', 'user_id', 'type', 'message', 'data'];

    protected $casts = [
        'data' => 'array',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type][0] ?? $this->type;
    }

    public function getIconAttribute(): string
    {
        return self::TYPES[$this->type][1] ?? 'fas fa-circle';
    }

    public function getColorAttribute(): string
    {
        return self::TYPES[$this->type][2] ?? 'text-gray-500';
    }
}
