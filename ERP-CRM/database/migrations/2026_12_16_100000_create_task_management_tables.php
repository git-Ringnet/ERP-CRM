<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module Quản lý giao việc.
 *
 * - departments: cơ cấu Phòng ban / Team (cây, team là đơn vị con của phòng ban). Riêng của module,
 *   không đụng cột chuỗi users.department mà các module khác đang dùng.
 * - department_leaders: một đơn vị có thể có nhiều Leader.
 * - users.org_department_id / line_manager_id: đơn vị và cấp trên trực tiếp của nhân viên.
 * - tasks + bảng con: công việc, người phối hợp, checklist, file, lịch sử, đề xuất dời hạn.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('departments')) {
            Schema::create('departments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('parent_id')->nullable()->constrained('departments')->nullOnDelete();
                $table->string('name');
                $table->string('code', 50)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('department_leaders')) {
            Schema::create('department_leaders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['department_id', 'user_id']);
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'org_department_id')) {
                $table->foreignId('org_department_id')->nullable()->after('department')->constrained('departments')->nullOnDelete();
            }
            if (!Schema::hasColumn('users', 'line_manager_id')) {
                $table->foreignId('line_manager_id')->nullable()->after('org_department_id')->constrained('users')->nullOnDelete();
            }
        });

        if (!Schema::hasTable('tasks')) {
            Schema::create('tasks', function (Blueprint $table) {
                $table->id();
                $table->string('code', 30)->nullable()->unique();
                $table->string('title');
                $table->text('description')->nullable();
                $table->foreignId('assigner_id')->constrained('users');
                $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
                $table->string('status', 30)->default('todo')->index();
                $table->string('priority', 20)->default('normal');
                $table->boolean('requires_review')->default(false);
                $table->string('report_frequency', 20)->default('none');
                $table->date('start_date')->nullable();
                $table->dateTime('due_at')->index();
                $table->boolean('due_has_time')->default(false);
                $table->dateTime('original_due_at');
                $table->unsignedTinyInteger('progress')->default(0);
                $table->dateTime('assigned_at')->nullable();
                $table->dateTime('started_at')->nullable();
                $table->dateTime('submitted_at')->nullable();
                $table->dateTime('completed_at')->nullable();
                $table->boolean('is_late')->nullable();
                $table->dateTime('cancelled_at')->nullable();
                $table->text('cancel_reason')->nullable();
                $table->dateTime('due_soon_notified_at')->nullable();
                $table->dateTime('overdue_notified_at')->nullable();
                $table->dateTime('last_report_reminded_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('task_collaborators')) {
            Schema::create('task_collaborators', function (Blueprint $table) {
                $table->id();
                $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['task_id', 'user_id']);
            });
        }

        if (!Schema::hasTable('task_checklist_items')) {
            Schema::create('task_checklist_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
                $table->string('title');
                $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('is_done')->default(false);
                $table->dateTime('done_at')->nullable();
                $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('task_attachments')) {
            Schema::create('task_attachments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('file_path');
                $table->string('file_name');
                $table->unsignedBigInteger('file_size')->default(0);
                $table->boolean('is_result')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('task_activities')) {
            Schema::create('task_activities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('type', 40);
                $table->text('message')->nullable();
                $table->json('data')->nullable();
                $table->timestamps();
                $table->index(['task_id', 'created_at']);
            });
        }

        if (!Schema::hasTable('task_extension_requests')) {
            Schema::create('task_extension_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
                $table->foreignId('requested_by')->constrained('users');
                $table->dateTime('old_due_at');
                $table->dateTime('new_due_at');
                $table->boolean('new_due_has_time')->default(false);
                $table->text('reason');
                $table->string('status', 20)->default('pending');
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('reviewed_at')->nullable();
                $table->text('review_note')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('task_extension_requests');
        Schema::dropIfExists('task_activities');
        Schema::dropIfExists('task_attachments');
        Schema::dropIfExists('task_checklist_items');
        Schema::dropIfExists('task_collaborators');
        Schema::dropIfExists('tasks');

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'line_manager_id')) {
                $table->dropConstrainedForeignId('line_manager_id');
            }
            if (Schema::hasColumn('users', 'org_department_id')) {
                $table->dropConstrainedForeignId('org_department_id');
            }
        });

        Schema::dropIfExists('department_leaders');
        Schema::dropIfExists('departments');
    }
};
