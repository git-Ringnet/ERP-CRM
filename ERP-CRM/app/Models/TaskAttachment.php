<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAttachment extends Model
{
    protected $fillable = ['task_id', 'uploaded_by', 'file_path', 'file_name', 'file_size', 'is_result'];

    protected $casts = [
        'is_result' => 'boolean',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getSizeLabelAttribute(): string
    {
        $size = (int) $this->file_size;
        if ($size >= 1048576) {
            return round($size / 1048576, 1) . ' MB';
        }

        return max(1, round($size / 1024)) . ' KB';
    }
}
