<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskExtensionRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'task_id', 'requested_by', 'old_due_at', 'new_due_at', 'new_due_has_time', 'reason',
        'status', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected $casts = [
        'old_due_at' => 'datetime',
        'new_due_at' => 'datetime',
        'new_due_has_time' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function getNewDueLabelAttribute(): string
    {
        return $this->new_due_has_time ? $this->new_due_at->format('d/m/Y H:i') : $this->new_due_at->format('d/m/Y');
    }
}
