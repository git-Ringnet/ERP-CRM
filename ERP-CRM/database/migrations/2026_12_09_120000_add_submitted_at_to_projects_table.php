<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * submitted_at = thời điểm Sales gửi đăng ký dự án gần nhất (lần đầu hoặc gửi lại sau khi điều chỉnh).
     * Danh sách dự án sắp xếp theo cột này để dự án vừa gửi lại nổi lên đầu cho PO/PM Team.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('initial_sla_due_at');
            $table->index('submitted_at');
        });

        // Dữ liệu cũ: lấy lần "gửi lại" gần nhất trong nhật ký, nếu không có thì dùng ngày tạo
        DB::statement("
            UPDATE projects p
            LEFT JOIN (
                SELECT subject_id, MAX(created_at) AS last_resubmit
                FROM activity_logs
                WHERE subject_type = ? AND action = 'resubmitted'
                GROUP BY subject_id
            ) r ON r.subject_id = p.id
            SET p.submitted_at = COALESCE(r.last_resubmit, p.created_at)
        ", [\App\Models\Project::class]);
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['submitted_at']);
            $table->dropColumn('submitted_at');
        });
    }
};
