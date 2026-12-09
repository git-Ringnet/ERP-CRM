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

        // Chỉ nhắc dự án chưa được Sales cập nhật kể từ ngày 25 tháng này: cập nhật xong thì ngừng nhắc
        $windowStart = now()->startOfMonth()->addDays(24)->startOfDay();
        $projects = Project::activeForecast()
            ->where(fn ($q) => $q->whereNull('last_sales_updated_at')->orWhere('last_sales_updated_at', '<', $windowStart))
            ->where(fn ($q) => $q->whereNotNull('manager_id')->orWhereNotNull('secondary_manager_id'))
            ->get(['id', 'code', 'name', 'manager_id', 'secondary_manager_id', 'forecast_stage']);

        // Gom theo từng Sales phụ trách (chính hoặc phụ)
        $bySales = [];
        foreach ($projects as $project) {
            foreach (array_unique(array_filter([$project->manager_id, $project->secondary_manager_id])) as $salesId) {
                $bySales[$salesId][] = $project->id;
            }
        }
        $sent = 0;

        foreach ($bySales as $salesId => $projectIds) {
            $count = count($projectIds);
            Notification::create([
                'user_id' => $salesId,
                'type' => 'project_forecast_reminder',
                'title' => 'Nhắc cập nhật Forecast dự án tháng ' . now()->format('m/Y'),
                'message' => "Bạn còn {$count} dự án Active chưa rà soát/xác nhận Forecast Category (Pipeline / Best Case / Commit) và Expected Close Date trước cuối tháng.",
                // Tab Active Forecast đã tự lọc dự án của Sales (chính hoặc phụ)
                'link' => route('projects.index', ['team' => 'active_forecast']),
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
