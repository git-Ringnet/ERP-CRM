<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Kiểm tra lịch làm việc hết hạn mỗi giờ
        $schedule->command('work-schedules:check-deadlines')->hourly();
        
        // Gửi nhắc nhở hành động sắp đến hạn mỗi 15 phút
        $schedule->command('reminders:send-action-due')->everyFifteenMinutes();

        // Giao việc: nhắc sắp đến hạn, quá hạn, báo cáo tiến độ định kỳ
        $schedule->command('tasks:send-reminders')->everyFifteenMinutes()->withoutOverlapping();

        // Kiểm tra và gửi cảnh báo ticket kỹ thuật sắp hết hạn SLA (trước 2h) mỗi 5 phút
        $schedule->command('tickets:check-sla-deadlines')->everyFiveMinutes();

        // Fetch tỷ giá hối đoái từ Vietcombank mỗi ngày lúc 8h sáng
        $schedule->command('exchange-rates:fetch')->dailyAt('08:00');

        // Kiểm tra hạn thanh toán đơn hàng và thông báo mỗi ngày lúc 8h sáng
        $schedule->command('sales:check-payment-due')->dailyAt('08:00');

        // Kiểm tra hạn thanh toán từng đợt (milestones) mỗi ngày lúc 8h sáng
        $schedule->command('payment:check-due-dates')->dailyAt('08:00');

        // Kiểm tra dự án đến hạn update 30 ngày mỗi ngày lúc 8h30
        $schedule->command('projects:check-update-deadlines')->dailyAt('08:30');

        // Cảnh báo dự án còn 5 ngày nữa hết hạn (Expired date) mỗi ngày lúc 8h30
        $schedule->command('projects:check-expiry')->dailyAt('08:30');

        // SAL-PRJ-023: Nhắc Sales cập nhật Forecast (từ ngày 25 đến cuối tháng)
        $schedule->command('projects:remind-monthly-forecast')
            ->dailyAt('08:30')
            ->when(fn () => now()->day >= 25);

        // SAL-PRJ-024: Ngày 01 hàng tháng reset dự án Best Case / Commit về Pipeline
        $schedule->command('projects:reset-monthly-forecast')->monthlyOn(1, '00:05');

        // Tự động sao lưu toàn diện hệ thống (Database + File đính kèm mọi ổ đĩa) mỗi 1 tiếng 1 lần
        $schedule->command('backup:system --scope=full')
            ->hourly()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/backup.log'));
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
