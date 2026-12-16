<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Danh mục Phòng ban cấu hình được (thay cho danh sách viết cứng trong form Nhân viên).
 *
 * Nhân viên / nhóm vẫn lưu tên phòng ban ở cột chuỗi users.department, user_groups.department như cũ
 * (nhiều module đang đọc cột này); đổi tên phòng ban ở danh mục thì cập nhật theo các cột đó.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('departments')) {
            Schema::create('departments', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->unique();
                $table->string('description')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // Khởi tạo từ danh sách cũ và các phòng ban đang dùng thực tế
        $names = collect(['Kinh doanh', 'Kỹ thuật', 'Kế toán', 'Nhân sự', 'Marketing', 'IT'])
            ->merge(DB::table('users')->whereNotNull('department')->pluck('department'))
            ->merge(Schema::hasTable('user_groups') ? DB::table('user_groups')->whereNotNull('department')->pluck('department') : [])
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique(fn ($n) => mb_strtolower($n))
            ->values();

        $existing = DB::table('departments')->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();
        foreach ($names as $i => $name) {
            if (!in_array(mb_strtolower($name), $existing, true)) {
                DB::table('departments')->insert([
                    'name' => $name,
                    'sort_order' => $i + 1,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
