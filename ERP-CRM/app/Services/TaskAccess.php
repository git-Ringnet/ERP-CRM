<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Setting;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Quy tắc phân quyền module Giao việc. Mọi quy tắc chi tiết đọc từ cấu hình (Setting, nhóm "tasks")
 * để Admin chỉnh được ở màn hình Cấu hình giao việc.
 */
class TaskAccess
{
    public const SETTING_GROUP = 'tasks';

    /** Giá trị mặc định của cấu hình */
    public const DEFAULTS = [
        // Vai trò được giao việc (ngoài Leader phòng ban/team và người có cấp dưới trực tiếp)
        'task_assigner_roles' => ['super_admin', 'admin', 'director', 'sales_manager', 'purchase_manager', 'warehouse_manager', 'technical_lead'],
        // Vai trò được giao việc liên phòng ban (giao cho bất kỳ ai / phòng ban nào)
        'task_cross_department_roles' => ['super_admin', 'admin', 'director'],
        // Vai trò xem được toàn bộ công việc (mục "Tất cả")
        'task_view_all_roles' => ['super_admin', 'admin', 'director'],
        // Vai trò được vào màn hình Cấu hình giao việc
        'task_settings_roles' => ['super_admin', 'admin'],
        'task_leaders_can_assign' => true,
        'task_line_managers_can_assign' => true,
        // Nhắc báo cáo định kỳ
        'task_daily_report_time' => '16:00',
        'task_weekly_report_day' => 5, // 1 = Thứ Hai ... 7 = Chủ nhật
        'task_weekly_report_time' => '16:00',
        // Báo sắp đến hạn trước bao nhiêu giờ
        'task_due_soon_hours' => 24,
    ];

    /** @var array<int, array> cache theo user trong request */
    protected static array $cache = [];

    // ------------------------------------------------------------ Cấu hình

    public static function setting(string $key)
    {
        $default = self::DEFAULTS[$key] ?? null;
        $raw = Setting::get($key);
        if ($raw === null || $raw === '') {
            return $default;
        }
        if (is_array($default)) {
            $decoded = json_decode((string) $raw, true);
            return is_array($decoded) ? $decoded : $default;
        }
        if (is_bool($default)) {
            return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
        }
        if (is_int($default)) {
            return (int) $raw;
        }

        return (string) $raw;
    }

    public static function saveSetting(string $key, $value): void
    {
        $stored = is_array($value) ? json_encode(array_values($value)) : (is_bool($value) ? ($value ? '1' : '0') : (string) $value);
        Setting::updateOrCreate(['key' => $key], ['value' => $stored, 'group' => self::SETTING_GROUP, 'type' => is_array($value) ? 'json' : 'string']);
        \Illuminate\Support\Facades\Cache::forget("setting.{$key}");
        self::$cache = [];
    }

    public static function flush(): void
    {
        self::$cache = [];
        Department::flushCache();
    }

    // ------------------------------------------------------------ Thông tin người dùng

    protected static function remember(User $user, string $key, callable $fn)
    {
        return self::$cache[$user->id][$key] ??= $fn();
    }

    public static function hasRoleIn(User $user, string $settingKey): bool
    {
        return $user->hasAnyRole((array) self::setting($settingKey));
    }

    public static function isViewAll(User $user): bool
    {
        return self::hasRoleIn($user, 'task_view_all_roles');
    }

    public static function isCrossDepartment(User $user): bool
    {
        return self::hasRoleIn($user, 'task_cross_department_roles');
    }

    public static function canManageSettings(User $user): bool
    {
        return self::hasRoleIn($user, 'task_settings_roles');
    }

    /** Đơn vị người này làm Leader trực tiếp */
    public static function ledDepartmentIds(User $user): array
    {
        return self::remember($user, 'led', fn () => DB::table('department_leaders')->where('user_id', $user->id)->pluck('department_id')->map(fn ($id) => (int) $id)->all());
    }

    /** Đơn vị người này quản lý: đơn vị làm Leader và mọi team con */
    public static function managedDepartmentIds(User $user): array
    {
        return self::remember($user, 'managed', fn () => Department::subtreeIds(self::ledDepartmentIds($user)));
    }

    /** Cấp dưới: theo Line Manager (nhiều cấp) và thành viên các đơn vị mình quản lý */
    public static function subordinateIds(User $user): array
    {
        return self::remember($user, 'subordinates', function () use ($user) {
            $result = [];
            $frontier = [(int) $user->id];
            while ($frontier) {
                $next = User::whereIn('line_manager_id', $frontier)->pluck('id')->map(fn ($id) => (int) $id)->all();
                $next = array_values(array_diff($next, $result, [(int) $user->id]));
                $result = array_merge($result, $next);
                $frontier = $next;
            }
            $managed = self::managedDepartmentIds($user);
            if ($managed) {
                $result = array_merge($result, User::whereIn('org_department_id', $managed)->pluck('id')->map(fn ($id) => (int) $id)->all());
            }

            return array_values(array_diff(array_unique($result), [(int) $user->id]));
        });
    }

    /** Đơn vị của chính người dùng và các team con (dùng cho người giao việc theo vai trò nhưng chưa khai báo Leader) */
    protected static function ownUnitIds(User $user): array
    {
        return $user->org_department_id ? Department::subtreeIds([(int) $user->org_department_id]) : [];
    }

    public static function canCreate(User $user): bool
    {
        return self::remember($user, 'canCreate', function () use ($user) {
            if (self::hasRoleIn($user, 'task_assigner_roles')) {
                return true;
            }
            if (self::setting('task_leaders_can_assign') && self::ledDepartmentIds($user)) {
                return true;
            }

            return self::setting('task_line_managers_can_assign') && User::where('line_manager_id', $user->id)->exists();
        });
    }

    /** Người có thể nhận việc từ người này (null = không giới hạn) */
    public static function assignableUserIds(User $user): ?array
    {
        if (self::isCrossDepartment($user)) {
            return null;
        }

        return self::remember($user, 'assignableUsers', function () use ($user) {
            $ids = self::subordinateIds($user);
            if (self::hasRoleIn($user, 'task_assigner_roles') && ($units = self::ownUnitIds($user))) {
                $ids = array_merge($ids, User::whereIn('org_department_id', $units)->pluck('id')->map(fn ($id) => (int) $id)->all());
            }

            return array_values(array_diff(array_unique($ids), [(int) $user->id]));
        });
    }

    /** Phòng ban / team có thể nhận việc từ người này (null = không giới hạn) */
    public static function assignableDepartmentIds(User $user): ?array
    {
        if (self::isCrossDepartment($user)) {
            return null;
        }

        return self::remember($user, 'assignableDepartments', function () use ($user) {
            $ids = self::managedDepartmentIds($user);
            if (self::hasRoleIn($user, 'task_assigner_roles')) {
                $ids = array_merge($ids, self::ownUnitIds($user));
            }

            return array_values(array_unique($ids));
        });
    }

    public static function assignableUsers(User $user)
    {
        $ids = self::assignableUserIds($user);

        return self::activeUsersQuery()
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))
            ->where('id', '<>', $user->id)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'org_department_id']);
    }

    public static function assignableDepartments(User $user)
    {
        $ids = self::assignableDepartmentIds($user);

        return Department::flatTree(true)->when($ids !== null, fn ($c) => $c->whereIn('id', $ids))->values();
    }

    public static function activeUsersQuery(): Builder
    {
        return User::query()->where('status', 'active')->where(fn ($q) => $q->whereNull('is_hidden')->orWhere('is_hidden', false));
    }

    // ------------------------------------------------------------ Quyền trên một công việc

    public static function isAssigner(User $user, Task $task): bool
    {
        return (int) $task->assigner_id === (int) $user->id;
    }

    public static function isOwner(User $user, Task $task): bool
    {
        return $task->owner_id && (int) $task->owner_id === (int) $user->id;
    }

    /** Leader của đơn vị nhận việc (kể cả Leader đơn vị cha) */
    public static function leadsTaskDepartment(User $user, Task $task): bool
    {
        return $task->department_id && in_array((int) $task->department_id, self::managedDepartmentIds($user), true);
    }

    public static function canView(User $user, Task $task): bool
    {
        if (self::isViewAll($user) || self::isAssigner($user, $task) || self::isOwner($user, $task) || $task->isCollaborator($user)) {
            return true;
        }
        if (self::leadsTaskDepartment($user, $task)) {
            return true;
        }

        return $task->owner_id && in_array((int) $task->owner_id, self::subordinateIds($user), true);
    }

    /** Sửa thông tin, đổi hạn, hủy: người giao (BOD/Admin xem tất cả cũng được) */
    public static function canEdit(User $user, Task $task): bool
    {
        return $task->isOpen() && (self::isAssigner($user, $task) || self::isViewAll($user));
    }

    /** Phân công / đổi người phụ trách chính */
    public static function canAssignOwner(User $user, Task $task): bool
    {
        if (!in_array($task->status, [Task::STATUS_PENDING_ASSIGNMENT, Task::STATUS_TODO, Task::STATUS_IN_PROGRESS], true)) {
            return false;
        }

        return self::isAssigner($user, $task) || self::isViewAll($user) || self::leadsTaskDepartment($user, $task);
    }

    /** Người được chọn làm người phụ trách khi phân công việc của đơn vị */
    public static function ownerCandidates(User $user, Task $task)
    {
        $query = self::activeUsersQuery()->orderBy('name');
        if ($task->department_id && !self::isViewAll($user) && !self::isCrossDepartment($user)) {
            $units = Department::subtreeIds([(int) $task->department_id]);
            $leaderIds = DB::table('department_leaders')->whereIn('department_id', Department::ancestorIds((int) $task->department_id))->pluck('user_id');
            $query->where(fn ($q) => $q->whereIn('org_department_id', $units)->orWhereIn('id', $leaderIds));
        } elseif (($ids = self::assignableUserIds($user)) !== null) {
            $query->whereIn('id', array_merge($ids, [(int) $user->id]));
        }

        return $query->get(['id', 'name', 'email', 'org_department_id']);
    }

    /** Bổ sung checklist, người phối hợp, tài liệu */
    public static function canManageDetails(User $user, Task $task): bool
    {
        return $task->isOpen() && (self::isOwner($user, $task) || self::isAssigner($user, $task) || self::isViewAll($user));
    }

    public static function canUpdateProgress(User $user, Task $task): bool
    {
        return self::isOwner($user, $task) && in_array($task->status, [Task::STATUS_TODO, Task::STATUS_IN_PROGRESS], true);
    }

    public static function canToggleChecklist(User $user, Task $task, TaskChecklistItem $item): bool
    {
        if (!$task->isOpen() || $task->status === Task::STATUS_PENDING_ASSIGNMENT) {
            return false;
        }

        return self::canManageDetails($user, $task) || ($item->assignee_id && (int) $item->assignee_id === (int) $user->id);
    }

    public static function canComment(User $user, Task $task): bool
    {
        return self::canView($user, $task);
    }

    public static function canUpload(User $user, Task $task): bool
    {
        return $task->isOpen() && (self::canManageDetails($user, $task) || $task->isCollaborator($user));
    }

    public static function canReview(User $user, Task $task): bool
    {
        return $task->status === Task::STATUS_PENDING_REVIEW && (self::isAssigner($user, $task) || self::isViewAll($user));
    }

    public static function canRequestExtension(User $user, Task $task): bool
    {
        return self::isOwner($user, $task)
            && in_array($task->status, [Task::STATUS_TODO, Task::STATUS_IN_PROGRESS], true)
            && !$task->pendingExtensionRequest;
    }

    public static function canReviewExtension(User $user, Task $task): bool
    {
        return self::isAssigner($user, $task) || self::isViewAll($user);
    }

    // ------------------------------------------------------------ Danh sách

    /** Giới hạn danh sách theo những việc người dùng được xem */
    public static function scopeVisible(Builder $query, User $user): Builder
    {
        if (self::isViewAll($user)) {
            return $query;
        }
        $managed = self::managedDepartmentIds($user);
        $subordinates = self::subordinateIds($user);

        return $query->where(function ($q) use ($user, $managed, $subordinates) {
            $q->where('assigner_id', $user->id)
                ->orWhere('owner_id', $user->id)
                ->orWhereHas('collaborators', fn ($c) => $c->where('users.id', $user->id));
            if ($managed) {
                $q->orWhereIn('department_id', $managed);
            }
            if ($subordinates) {
                $q->orWhereIn('owner_id', $subordinates);
            }
        });
    }

    /** Leader đơn vị nhận việc: Leader trực tiếp, không có thì Leader đơn vị cha gần nhất */
    public static function departmentLeaderIds(?int $departmentId): array
    {
        foreach (Department::ancestorIds($departmentId) as $id) {
            $leaders = DB::table('department_leaders')->where('department_id', $id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
            if ($leaders) {
                return $leaders;
            }
        }

        return [];
    }
}
