<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Services\TaskAccess;
use App\Services\TaskNotifier;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Nhắc việc: sắp đến hạn, quá hạn, đến giờ báo cáo định kỳ. Chạy mỗi 15 phút.
 */
class SendTaskReminders extends Command
{
    protected $signature = 'tasks:send-reminders';

    protected $description = 'Gửi thông báo công việc sắp đến hạn, quá hạn và nhắc báo cáo tiến độ định kỳ';

    public function handle(): int
    {
        $now = now();
        $soonHours = max(1, (int) TaskAccess::setting('task_due_soon_hours'));
        $counts = ['due_soon' => 0, 'overdue' => 0, 'report' => 0];

        // Sắp đến hạn (chưa gửi kết quả)
        Task::whereIn('status', [Task::STATUS_PENDING_ASSIGNMENT, Task::STATUS_TODO, Task::STATUS_IN_PROGRESS])
            ->whereNull('due_soon_notified_at')
            ->whereBetween('due_at', [$now, $now->copy()->addHours($soonHours)])
            ->each(function (Task $task) use ($now, &$counts) {
                TaskNotifier::send(TaskNotifier::receivers($task), $task, 'Công việc sắp đến hạn', "Hạn hoàn thành {$task->due_label}.", 'fas fa-hourglass-half', 'orange', false);
                $task->forceFill(['due_soon_notified_at' => $now])->saveQuietly();
                $counts['due_soon']++;
            });

        // Quá hạn: báo người phụ trách và người giao (một lần cho mỗi hạn)
        Task::overdue()
            ->whereNull('overdue_notified_at')
            ->each(function (Task $task) use ($now, &$counts) {
                $receivers = array_merge(TaskNotifier::receivers($task), [$task->assigner_id]);
                TaskNotifier::send($receivers, $task, 'Công việc đã quá hạn', "Đã quá hạn {$task->due_label}.", 'fas fa-exclamation-triangle', 'red', false);
                $task->forceFill(['overdue_notified_at' => $now])->saveQuietly();
                $counts['overdue']++;
            });

        // Báo cáo định kỳ
        $dailyAt = $this->todayAt((string) TaskAccess::setting('task_daily_report_time'));
        $weeklyDay = (int) TaskAccess::setting('task_weekly_report_day');
        $weeklyAt = $this->todayAt((string) TaskAccess::setting('task_weekly_report_time'));

        Task::whereIn('status', [Task::STATUS_TODO, Task::STATUS_IN_PROGRESS])
            ->whereIn('report_frequency', ['daily', 'weekly'])
            ->whereNotNull('owner_id')
            ->each(function (Task $task) use ($now, $dailyAt, $weeklyDay, $weeklyAt, &$counts) {
                $dueAt = $task->report_frequency === 'daily'
                    ? $dailyAt
                    : ($now->isoWeekday() === $weeklyDay ? $weeklyAt : null);
                if (!$dueAt || $now->lt($dueAt) || ($task->last_report_reminded_at && $task->last_report_reminded_at->gte($dueAt))) {
                    return;
                }
                // Việc mới giao sau giờ nhắc hôm nay thì để kỳ sau
                if ($task->created_at && $task->created_at->gte($dueAt)) {
                    return;
                }
                if ($task->start_date && $task->start_date->isFuture()) {
                    return;
                }
                $label = $task->report_frequency === 'daily' ? 'hàng ngày' : 'hàng tuần';
                TaskNotifier::send([$task->owner_id], $task, 'Đến giờ báo cáo tiến độ', "Vui lòng cập nhật báo cáo tiến độ {$label}.", 'fas fa-clipboard-list', 'blue', false);
                $task->forceFill(['last_report_reminded_at' => $now])->saveQuietly();
                $counts['report']++;
            });

        $this->info("Sắp đến hạn: {$counts['due_soon']}, quá hạn: {$counts['overdue']}, nhắc báo cáo: {$counts['report']}");

        return self::SUCCESS;
    }

    protected function todayAt(string $time): Carbon
    {
        [$h, $m] = array_pad(explode(':', $time), 2, 0);

        return now()->setTime((int) $h, (int) $m);
    }
}
