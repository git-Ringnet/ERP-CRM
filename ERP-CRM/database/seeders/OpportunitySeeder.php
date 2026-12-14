<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu demo: 10 cơ hội / hoạt động gặp gỡ khách hàng (khách hàng hư cấu từ CustomerSeeder).
 */
class OpportunitySeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();
        $customers = DB::table('customers')->orderBy('id')->get();
        if ($customers->isEmpty()) {
            $this->command->warn('Cần có khách hàng trước.');
            return;
        }
        $contacts = DB::table('contacts')->get()->keyBy('customer_id');
        $projects = DB::table('projects')->orderBy('id')->pluck('id');
        $users = User::orderBy('id')->pluck('id');
        $creator = $users->first();

        // [tên, loại hoạt động, ngày lệch, trạng thái, tiềm năng, cần kỹ thuật, quà tặng, mô tả]
        $rows = [
            ['Demo giải pháp tường lửa thế hệ mới', 'demo_offline', -12, 'completed', '75', true, 'approved', 'Trình bày giải pháp NGFW, khách quan tâm gói 3 năm.'],
            ['Cafe tìm hiểu nhu cầu mở rộng văn phòng', 'coffee', -9, 'completed', '50', false, 'none', 'Khách dự kiến mở thêm 2 chi nhánh trong năm.'],
            ['Gặp tại hội thảo An ninh mạng 2026', 'event', -7, 'completed', '25', false, 'approved', 'Trao đổi nhanh tại gian hàng, xin lịch hẹn demo.'],
            ['Họp khởi động dự án Smart Campus', 'project_meeting', -5, 'completed', '90', true, 'none', 'Thống nhất phạm vi và tiến độ triển khai.'],
            ['Demo online hệ thống lưu trữ NAS', 'demo_online', -3, 'completed', '50', true, 'none', 'Khách cần giải pháp sao lưu cho 5 chi nhánh.'],
            ['Phối hợp hãng thăm khách hàng doanh nghiệp', 'vendor_visit', -1, 'in_progress', '75', true, 'pending', 'Kỹ sư hãng cùng trình bày lộ trình sản phẩm.'],
            ['Trình bày giải pháp WiFi cho kho bãi', 'demo_offline', 2, 'confirmed', '50', true, 'pending', 'Chuẩn bị thiết bị demo Access Point ngoài trời.'],
            ['Cafe chăm sóc khách hàng VIP', 'coffee', 4, 'planned', '25', false, 'none', 'Hỏi thăm tình hình sử dụng thiết bị.'],
            ['Họp rà soát hồ sơ thầu', 'project_meeting', 6, 'planned', '75', false, 'none', 'Rà soát cấu hình và giá chào thầu.'],
            ['Hội thảo giới thiệu sản phẩm mới', 'other', 10, 'postponed', '25', false, 'rejected', 'Tạm hoãn do khách đổi lịch.'],
        ];

        foreach ($rows as $i => [$name, $activity, $offset, $status, $rating, $tech, $giveaway, $desc]) {
            $customer = $customers[$i % $customers->count()];
            $date = $now->copy()->addDays($offset);
            DB::table('opportunities')->insert([
                'customer_type' => $i % 3 === 0 ? 'si' : 'eu',
                'customer_id' => $customer->id,
                'contact_id' => $contacts[$customer->id]->id ?? null,
                'name' => $name,
                'activity_type' => $activity,
                'activity_type_other' => $activity === 'other' ? 'Hội thảo sản phẩm' : null,
                'activity_date' => $date->toDateString(),
                'start_time' => '09:00:00',
                'end_time' => '10:30:00',
                'duration_minutes' => 90,
                'description' => $desc,
                'notes' => null,
                'materials_required' => $tech ? 'Thiết bị demo, tài liệu giải pháp' : null,
                'giveaway' => $giveaway !== 'none' ? 'Sổ tay, áo mưa có logo công ty' : null,
                'giveaway_status' => $giveaway,
                'status' => $status,
                'completed_at' => $status === 'completed' ? $date->copy()->setTime(11, 0) : null,
                'needs_technical' => $tech,
                'technical_user_id' => $tech ? ($users[1] ?? $creator) : null,
                'customer_feedback' => $status === 'completed' ? 'Khách đánh giá giải pháp phù hợp, chờ báo giá.' : null,
                'meeting_result' => $status === 'completed' ? 'Gửi báo giá trong tuần.' : null,
                'pain_points' => 'Hệ thống hiện tại đã cũ, khó quản lý tập trung.',
                'next_action' => $status === 'completed' ? 'Gửi báo giá và lịch demo chi tiết' : 'Xác nhận lịch với khách',
                'potential_rating' => $rating,
                'project_id' => $i < 5 ? ($projects[$i] ?? null) : null,
                'created_by' => $creator,
                'assigned_to' => $users[$i % max(1, $users->count())] ?? $creator,
                'created_at' => $now->copy()->subDays(15 - $i),
                'updated_at' => $now,
            ]);
        }
    }
}
