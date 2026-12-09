<?php

namespace App\Console\Commands;

use App\Models\Project;
use Illuminate\Console\Command;

class ResetMonthlyForecast extends Command
{
    protected $signature = 'projects:reset-monthly-forecast';

    protected $description = 'SAL-PRJ-024: Ngày 01 hàng tháng reset dự án Best Case / Commit về Pipeline để Sales xác nhận lại';

    public function handle(): int
    {
        $updated = Project::activeForecast()
            ->whereIn('forecast_stage', ['best_case', 'commit'])
            ->update(['forecast_stage' => 'pipeline']);

        $this->info("Đã reset {$updated} dự án Best Case / Commit về Pipeline.");
        return 0;
    }
}
