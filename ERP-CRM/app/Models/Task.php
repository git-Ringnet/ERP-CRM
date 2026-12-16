<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Công việc giao từ cấp trên xuống cấp dưới.
 */
class Task extends Model
{
    public const STATUS_PENDING_ASSIGNMENT = 'pending_assignment';
    public const STATUS_TODO = 'todo';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_PENDING_REVIEW = 'pending_review';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING_ASSIGNMENT => 'Chờ phân công',
        self::STATUS_TODO => 'Chưa thực hiện',
        self::STATUS_IN_PROGRESS => 'Đang thực hiện',
        self::STATUS_PENDING_REVIEW => 'Chờ nghiệm thu',
        self::STATUS_COMPLETED => 'Hoàn thành',
        self::STATUS_CANCELLED => 'Đã hủy',
    ];

    /** Trạng thái còn đang xử lý (chưa xong, chưa hủy) */
    public const OPEN_STATUSES = [
        self::STATUS_PENDING_ASSIGNMENT,
        self::STATUS_TODO,
        self::STATUS_IN_PROGRESS,
        self::STATUS_PENDING_REVIEW,
    ];

    public const PRIORITIES = [
        'low' => 'Thấp',
        'normal' => 'Bình thường',
        'high' => 'Cao',
        'urgent' => 'Khẩn cấp',
    ];

    public const REPORT_FREQUENCIES = [
        'none' => 'Không yêu cầu',
        'daily' => 'Hàng ngày',
        'weekly' => 'Hàng tuần',
    ];

    protected $fillable = [
        'code', 'title', 'description', 'assigner_id', 'owner_id', 'department_id', 'user_group_id',
        'status', 'priority', 'requires_review', 'report_frequency',
        'start_date', 'due_at', 'due_has_time', 'original_due_at', 'progress',
        'assigned_at', 'started_at', 'submitted_at', 'completed_at', 'is_late',
        'cancelled_at', 'cancel_reason',
        'due_soon_notified_at', 'overdue_notified_at', 'last_report_reminded_at',
    ];

    protected $casts = [
        'requires_review' => 'boolean',
        'due_has_time' => 'boolean',
        'is_late' => 'boolean',
        'progress' => 'integer',
        'start_date' => 'date',
        'due_at' => 'datetime',
        'original_due_at' => 'datetime',
        'assigned_at' => 'datetime',
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'due_soon_notified_at' => 'datetime',
        'overdue_notified_at' => 'datetime',
        'last_report_reminded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(function (Task $task) {
            if (!$task->code) {
                $task->code = 'CV' . str_pad((string) $task->id, 5, '0', STR_PAD_LEFT);
                $task->saveQuietly();
            }
        });
    }

    // ---------------------------------------------------------------- Relations

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigner_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function userGroup(): BelongsTo
    {
        return $this->belongsTo(UserGroup::class);
    }

    /** Nơi nhận việc: team hoặc phòng ban */
    public function getTargetLabelAttribute(): string
    {
        if ($this->user_group_id && $this->userGroup) {
            return 'Team ' . $this->userGroup->name . ($this->userGroup->department ? ' (' . $this->userGroup->department . ')' : '');
        }

        return $this->department?->name ?? '';
    }

    public function collaborators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_collaborators')->withTimestamps();
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(TaskChecklistItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class)->latest();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(TaskActivity::class)->latest('id');
    }

    public function extensionRequests(): HasMany
    {
        return $this->hasMany(TaskExtensionRequest::class)->latest('id');
    }

    public function pendingExtensionRequest()
    {
        return $this->hasOne(TaskExtensionRequest::class)->where('status', TaskExtensionRequest::STATUS_PENDING)->latestOfMany();
    }

    // ---------------------------------------------------------------- Scopes

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', self::OPEN_STATUSES);
    }

    /**
     * Quá hạn: còn đang xử lý và đã qua hạn. Việc đã gửi nghiệm thu đúng hạn thì không tính quá hạn
     * (người phụ trách không bị tính trễ khi người duyệt xử lý chậm).
     */
    public function scopeOverdue(Builder $q): Builder
    {
        return $q->open()
            ->where('due_at', '<', now())
            ->where(function ($w) {
                $w->where('status', '<>', self::STATUS_PENDING_REVIEW)
                    ->orWhereNull('submitted_at')
                    ->orWhereColumn('submitted_at', '>', 'due_at');
            });
    }

    // ---------------------------------------------------------------- Helpers

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isOverdue(): bool
    {
        if (!$this->isOpen() || !$this->due_at || $this->due_at->isFuture()) {
            return false;
        }
        if ($this->status === self::STATUS_PENDING_REVIEW && $this->submitted_at && $this->submitted_at->lte($this->due_at)) {
            return false;
        }

        return true;
    }

    public function isCollaborator(?User $user): bool
    {
        if (!$user) {
            return false;
        }
        $collaborators = $this->relationLoaded('collaborators') ? $this->collaborators : $this->collaborators()->get();

        return $collaborators->contains('id', $user->id);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function getPriorityLabelAttribute(): string
    {
        return self::PRIORITIES[$this->priority] ?? $this->priority;
    }

    public function getReportFrequencyLabelAttribute(): string
    {
        return self::REPORT_FREQUENCIES[$this->report_frequency] ?? $this->report_frequency;
    }

    public static function statusBadgeClass(string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING_ASSIGNMENT => 'bg-amber-100 text-amber-800',
            self::STATUS_TODO => 'bg-gray-100 text-gray-700',
            self::STATUS_IN_PROGRESS => 'bg-blue-100 text-blue-700',
            self::STATUS_PENDING_REVIEW => 'bg-purple-100 text-purple-700',
            self::STATUS_COMPLETED => 'bg-green-100 text-green-700',
            self::STATUS_CANCELLED => 'bg-red-50 text-red-600',
            default => 'bg-gray-100 text-gray-700',
        };
    }

    public static function priorityBadgeClass(string $priority): string
    {
        return match ($priority) {
            'low' => 'bg-gray-100 text-gray-600',
            'high' => 'bg-orange-100 text-orange-700',
            'urgent' => 'bg-red-100 text-red-700',
            default => 'bg-sky-50 text-sky-700',
        };
    }

    /** Hạn hiển thị: có giờ thì kèm giờ, không thì chỉ ngày */
    public function getDueLabelAttribute(): string
    {
        if (!$this->due_at) {
            return '';
        }

        return $this->due_has_time ? $this->due_at->format('d/m/Y H:i') : $this->due_at->format('d/m/Y');
    }

    /**
     * Hạn từ ngày + giờ (không bắt buộc). Không có giờ thì tính đến hết ngày.
     */
    public static function composeDue(string $date, ?string $time): array
    {
        $hasTime = filled($time);
        $due = \Carbon\Carbon::parse($date . ' ' . ($hasTime ? $time : '23:59:59'));
        if (!$hasTime) {
            $due->setTime(23, 59, 59);
        }

        return [$due, $hasTime];
    }

    public function logActivity(string $type, ?string $message = null, array $data = [], ?int $userId = null): TaskActivity
    {
        return $this->activities()->create([
            'user_id' => $userId ?? auth()->id(),
            'type' => $type,
            'message' => $message,
            'data' => $data ?: null,
        ]);
    }
}
