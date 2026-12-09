<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\Project;
use Illuminate\Console\Command;

class RemindMonthlyForecast extends Command
{
    protected $signature = 'projects:remind-monthly-forecast {--force : Chạy ngay cả khi chưa tới ngày 25}';

    protected $description = 'SAL-PRJ-023: Nhắc Sales cập nhật Forecast (Best Case / Commit) từ ngày 25 đến cuối tháng kèm link danh sách Active';

    public function handle(): int
    {
        if (!$this->option('force') && now()->day < 25) {
            $this->info('Chưa tới ngày 25 hàng tháng, bỏ qua.');
            return 0;
        }

        $projects = Project::activeForecast()
            ->whereNotNull('manager_id')
            ->get(['id', 'code', 'name', 'manager_id', 'forecast_stage']);

        $bySales = $projects->groupBy('manager_id');
        $sent = 0;

        foreach ($bySales as $salesId => $items) {
            $count = $items->count();
            Notification::create([
                'user_id' => $salesId,
                'type' => 'project_forecast_reminder',
                'title' => 'Nhắc cập nhật Forecast dự án tháng ' . now()->format('m/Y'),
                'message' => "Bạn có {$count} dự án Active cần rà soát/xác nhận Forecast Category (Pipeline / Best Case / Commit) và Expected Close Date trước cuối tháng.",
                'link' => route('projects.index', ['team' => 'active_forecast', 'manager_id' => $salesId]),
                'icon' => 'chart-line',
                'color' => 'indigo',
                'is_read' => false,
            ]);
            $sent++;
        }

        $this->info("Đã gửi thông báo nhắc Forecast cho {$sent} Sales.");
        return 0;
    }
}
