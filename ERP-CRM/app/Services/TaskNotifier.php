<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Task;
use Illuminate\Support\Facades\Log;

/**
 * Thông báo trong ERP cho module Giao việc.
 */
class TaskNotifier
{
    /**
     * @param iterable $userIds người nhận (bỏ trùng, bỏ người đang thao tác)
     */
    public static function send(iterable $userIds, Task $task, string $title, string $message, string $icon = 'fas fa-tasks', string $color = 'blue', bool $skipActor = true): void
    {
        $actorId = $skipActor ? (int) auth()->id() : 0;
        $ids = collect($userIds)->filter()->map(fn ($id) => (int) $id)->unique()->reject(fn ($id) => $id === $actorId);

        foreach ($ids as $userId) {
            try {
                Notification::create([
                    'user_id' => $userId,
                    'type' => 'task',
                    'title' => $title,
                    'message' => "[{$task->code}] {$task->title}: {$message}",
                    'link' => route('tasks.show', $task),
                    'icon' => $icon,
                    'color' => $color,
                    'data' => ['task_id' => $task->id],
                ]);
            } catch (\Throwable $e) {
                Log::warning('Task notification failed: ' . $e->getMessage());
            }
        }
    }

    /** Người nhận việc: người phụ trách, chưa có thì Leader đơn vị nhận việc */
    public static function receivers(Task $task): array
    {
        return $task->owner_id ? [(int) $task->owner_id] : TaskAccess::departmentLeaderIds($task->department_id);
    }
}
