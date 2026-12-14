<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu demo: địa điểm làm việc và chấm công (tọa độ, tên địa điểm đều hư cấu).
 */
class AttendanceSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();

        $locations = [
            ['Văn phòng chính TP.HCM', 10.7769000, 106.7009000, 150],
            ['Chi nhánh Hà Nội', 21.0285000, 105.8542000, 150],
            ['Chi nhánh Đà Nẵng', 16.0544000, 108.2022000, 150],
            ['Kho Chính HCM', 10.8231000, 106.6297000, 200],
            ['Kho Hà Nội', 21.0450000, 105.7900000, 200],
            ['Showroom Quận 3', 10.7830000, 106.6880000, 100],
            ['Trung tâm Bảo hành', 10.8010000, 106.7150000, 100],
            ['Văn phòng đại diện Cần Thơ', 10.0452000, 105.7469000, 150],
            ['Văn phòng đại diện Hải Phòng', 20.8449000, 106.6881000, 150],
            ['Công trường dự án Sao Việt Tower', 10.7950000, 106.7210000, 300],
        ];
        $locationIds = [];
        foreach ($locations as $i => [$name, $lat, $lng, $radius]) {
            $locationIds[] = DB::table('work_locations')->insertGetId([
                'name' => $name,
                'latitude' => $lat,
                'longitude' => $lng,
                'radius' => $radius,
                'is_active' => $i < 9,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Chấm công 5 ngày làm việc gần nhất cho các nhân viên
        $users = User::orderBy('id')->limit(6)->get();
        $days = collect(range(1, 9))
            ->map(fn ($d) => $now->copy()->subDays($d))
            ->reject(fn ($d) => $d->isWeekend())
            ->take(5);

        $patterns = [
            ['07:52:00', '17:35:00', 'on_time'],
            ['08:20:00', '17:40:00', 'late'],
            ['07:58:00', '16:10:00', 'early_leave'],
            ['08:01:00', null, 'missing_checkout'],
            ['07:45:00', '18:05:00', 'on_time'],
        ];

        foreach ($days as $dayIndex => $day) {
            foreach ($users as $userIndex => $user) {
                [$in, $out, $status] = $patterns[($dayIndex + $userIndex) % count($patterns)];
                $location = $locationIds[$userIndex % 3];
                $loc = $locations[$userIndex % 3];
                DB::table('attendances')->insert([
                    'user_id' => $user->id,
                    'date' => $day->toDateString(),
                    'check_in_time' => $in,
                    'check_in_latitude' => $loc[1],
                    'check_in_longitude' => $loc[2],
                    'check_out_time' => $out,
                    'check_out_latitude' => $out ? $loc[1] : null,
                    'check_out_longitude' => $out ? $loc[2] : null,
                    'status' => $status,
                    'work_location_id' => $location,
                    'device_info' => 'Demo device',
                    'is_biometrically_verified' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
