<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\Project;
use Illuminate\Console\Command;

class CheckProjectExpiry extends Command
{
    protected $signature = 'projects:check-expiry';

    protected $description = 'Thông báo Sales phụ trách các dự án còn 5 ngày nữa hết hạn (Expired date), gom mỗi người một thông báo mỗi ngày';

    public function handle(): int
    {
        $bySales = [];
        foreach (Project::expiryAlertProjects()->filter(fn ($p) => $p->days_to_expiry >= 0) as $project) {
            foreach (array_unique(array_filter([$project->manager_id, $project->secondary_manager_id])) as $salesId) {
                $bySales[$salesId][] = $project;
            }
        }

        $sent = 0;
        foreach ($bySales as $salesId => $projects) {
            // Mỗi người tối đa một thông báo mỗi ngày
            if (Notification::where('user_id', $salesId)->where('type', 'project_expiring')->whereDate('created_at', today())->exists()) {
                continue;
            }

            $list = collect($projects)->take(5)
                ->map(fn ($p) => "{$p->code} (" . ($p->days_to_expiry === 0 ? 'hôm nay' : "còn {$p->days_to_expiry} ngày") . ')')
                ->implode(', ');
            $more = count($projects) > 5 ? ' và ' . (count($projects) - 5) . ' dự án khác' : '';

            Notification::create([
                'user_id' => $salesId,
                'type' => 'project_expiring',
                'title' => 'Có ' . count($projects) . ' dự án sắp hết hạn',
                'message' => "Dự án sắp tới Expired date: {$list}{$more}. Vui lòng cập nhật tiến độ hoặc liên hệ PO/PM để gia hạn.",
                'link' => route('projects.index', ['sla_alert' => 'expiring_soon']),
                'icon' => 'hourglass-half',
                'color' => 'orange',
                'is_read' => false,
            ]);
            $sent++;
        }

        $this->info("Đã gửi cảnh báo sắp hết hạn cho {$sent} Sales.");

        return 0;
    }
}
