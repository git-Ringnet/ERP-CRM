<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu demo: 10 sự kiện marketing kèm khách mời (khách hàng hư cấu).
 */
class MarketingEventSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();
        $creator = User::orderBy('id')->value('id');
        $customerIds = DB::table('customers')->orderBy('id')->pluck('id');

        // [tiêu đề, lệch ngày, địa điểm, ngân sách, chi thực tế, trạng thái]
        $events = [
            ['Hội thảo An ninh mạng cho Doanh nghiệp 2026', -40, 'Khách sạn Demo, Quận 1, TP.HCM', 120000000, 112500000, 'approved'],
            ['Workshop Giải pháp Lưu trữ & Sao lưu', -25, 'Văn phòng chính TP.HCM', 30000000, 27800000, 'approved'],
            ['Tiệc tri ân khách hàng cuối năm', -10, 'Nhà hàng Demo, Quận 3, TP.HCM', 250000000, 241000000, 'approved'],
            ['Roadshow Giải pháp WiFi tại Hà Nội', 5, 'Trung tâm Hội nghị Demo, Hà Nội', 90000000, null, 'approved'],
            ['Webinar Bảo mật Email doanh nghiệp', 8, 'Trực tuyến', 8000000, null, 'pending'],
            ['Ngày hội Công nghệ cho Trường học', 14, 'Trường Cao đẳng Kỹ thuật Nam Sơn', 45000000, null, 'pending'],
            ['Hội thảo Chuyển đổi số ngành Y tế', 21, 'Cần Thơ', 60000000, null, 'draft'],
            ['Demo Day sản phẩm mới quý tới', 30, 'Showroom Quận 3', 25000000, null, 'draft'],
            ['Golf giao lưu đối tác', 35, 'Sân golf Demo, Đồng Nai', 180000000, null, 'rejected'],
            ['Triển lãm Thiết bị Mạng khu vực miền Trung', 45, 'Đà Nẵng', 150000000, null, 'cancelled'],
        ];

        foreach ($events as $i => [$title, $offset, $location, $budget, $actual, $status]) {
            $eventId = DB::table('marketing_events')->insertGetId([
                'title' => $title,
                'description' => 'Sự kiện demo: giới thiệu giải pháp và kết nối khách hàng.',
                'event_date' => $now->copy()->addDays($offset)->toDateString(),
                'location' => $location,
                'budget' => $budget,
                'actual_cost' => $actual ?? 0,
                'status' => $status,
                'current_approval_level' => $status === 'approved' ? 1 : 0,
                'created_by' => $creator,
                'rejection_reason' => $status === 'rejected' ? 'Vượt ngân sách marketing quý' : null,
                'approved_at' => $status === 'approved' ? $now->copy()->addDays($offset - 20) : null,
                'approved_by' => $status === 'approved' ? $creator : null,
                'created_at' => $now->copy()->addDays($offset - 30),
                'updated_at' => $now,
            ]);

            foreach ($customerIds->slice($i % 5, 4) as $j => $customerId) {
                DB::table('marketing_event_customers')->insert([
                    'marketing_event_id' => $eventId,
                    'customer_id' => $customerId,
                    'status' => $offset < 0 ? ($j % 3 === 2 ? 'cancelled' : 'attended') : 'invited',
                    'notes' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
