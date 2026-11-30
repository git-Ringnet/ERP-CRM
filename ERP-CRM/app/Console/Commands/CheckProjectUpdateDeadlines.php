<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class CheckProjectUpdateDeadlines extends Command
{
    protected $signature = 'projects:check-update-deadlines';

    protected $description = 'Kiểm tra dự án đến hạn update status định kỳ 30 ngày (non-FTN sau báo giá lần đầu / đã Hoàn tất ĐKDA) cho đến khi thành đơn hàng hoặc bị hủy';

    public function handle(NotificationService $notificationService)
    {
        $this->info('Đang kiểm tra tiến độ các dự án...');

        $now = now();
        $activeProjects = Project::with(['vendor', 'vendorQuoteVersions', 'sales', 'manager'])
            ->whereNotIn('registration_status', ['closed_won', 'closed_lost', 'cancelled', 'expired', 'vendor_rejected', 'duplicate'])
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->get();

        $remindedCount = 0;

        foreach ($activeProjects as $project) {
            if (!$project->isSalesUpdateEligible()) {
                continue;
            }

            $daysSinceAnchor = $project->sales_update_days_since_anchor;
            if ($daysSinceAnchor < 30) {
                continue;
            }

            $lastReminded = $project->last_sales_reminded_at;
            // Nhắc liên tục mỗi ngày một lần cho đến khi Sales update status hoặc dự án thành đơn hàng / bị hủy
            if (!$lastReminded || $now->diffInHours($lastReminded) >= 20) {
                $project->increment('sales_reminder_count');
                $project->increment('missed_update_count');
                $project->update(['last_sales_reminded_at' => $now]);

                $notificationService->notifyProjectSalesUpdateRequested($project);
                $remindedCount++;
                $this->info("Đã gửi thông báo nhắc Sales cập nhật cho dự án #{$project->code} ({$daysSinceAnchor} ngày).");
            }
        }

        $this->info("Hoàn tất: Đã nhắc nhở {$remindedCount} dự án quá hạn cập nhật tiến độ.");
        return 0;
    }
}
