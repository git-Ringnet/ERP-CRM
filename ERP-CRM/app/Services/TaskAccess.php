<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Setting;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quy tắc phân quyền module Giao việc, dựa trên dữ liệu có sẵn:
 * - Phòng ban: users.department (danh mục Phòng ban).
 * - Team: Phân nhóm (user_groups), Leader là leader_id hoặc thành viên có vai trò leader.
 * - Vai trò: vai trò quản lý là Leader của phòng ban mình.
 * Các quy tắc chi tiết đọc từ cấu hình (Setting, nhóm "tasks").
 */
class TaskAccess
{
    public const SETTING_GROUP = 'tasks';

    public const DEFAULTS = [
        // Vai trò được giao việc
        'task_assigner_roles' => ['super_admin', 'admin', 'director', 'sales_manager', 'purchase_manager', 'warehouse_manager', 'technical_lead'],
        // Vai trò quản lý phòng ban: là Leader của phòng ban mình (giao việc, phân công, theo dõi việc của phòng ban)
        'task_manager_roles' => ['director', 'sales_manager', 'purchase_manager', 'warehouse_manager', 'technical_lead'],
        // Vai trò được giao việc liên phòng ban (cho bất kỳ ai / phòng ban / team nào)
        'task_cross_department_roles' => ['super_admin', 'admin', 'director'],
        // Vai trò xem được toàn bộ công việc (mục "Tất cả")
        'task_view_all_roles' => ['super_admin', 'admin', 'director'],
        // Vai trò được vào màn hình Cấu hình giao việc
        'task_settings_roles' => ['super_admin', 'admin'],
        // Leader team (Phân nhóm) được giao việc cho thành viên team
        'task_team_leaders_can_assign' => true,
        // Nhắc báo cáo định kỳ
        'task_daily_report_time' => '16:00',
        'task_weekly_report_day' => 5, // 1 = Thứ Hai ... 7 = Chủ nhật
        'task_weekly_report_time' => '16:00',
        // Báo sắp đến hạn trước bao nhiêu giờ
        'task_due_soon_hours' => 24,
    ];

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
        Setting::updateOrCreate(['key' => $key], ['value' => $stored, 'group' => self::SETTING_GROUP, 'type' => is_array($value) ? 'json' : 'text']);
        \Illuminate\Support\Facades\Cache::forget("setting.{$key}");
        self::$cache = [];
    }

    public static function flush(): void
    {
        self::$cache = [];
        Department::flushCache();
    }

    protected static function remember(string $key, callable $fn)
    {
        return array_key_exists($key, self::$cache) ? self::$cache[$key] : (self::$cache[$key] = $fn());
    }

    // ------------------------------------------------------------ Vai trò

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

    public static function activeUsersQuery(): Builder
    {
        return User::query()->where('status', 'active')->where(fn ($q) => $q->whereNull('is_hidden')->orWhere('is_hidden', false));
    }

    // ------------------------------------------------------------ Phòng ban / team

    /** Phòng ban (id danh mục) của người dùng */
    public static function departmentIdOf(?User $user): ?int
    {
        return $user ? Department::findByName($user->department)?->id : null;
    }

    /** Phòng ban người này là Leader: phòng ban của mình nếu có vai trò quản lý */
    public static function managedDepartmentIds(User $user): array
    {
        return self::remember("managedDept.{$user->id}", function () use ($user) {
            $id = self::hasRoleIn($user, 'task_manager_roles') ? self::departmentIdOf($user) : null;

            return $id ? [$id] : [];
        });
    }

    /** Team (Phân nhóm) người này là Leader */
    public static function ledGroupIds(User $user): array
    {
        return self::remember("ledGroups.{$user->id}", fn () => UserGroup::where('status', 'active')
            ->where(fn ($q) => $q->where('leader_id', $user->id)
                ->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id)->where('user_group_members.role', 'leader')))
            ->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /** Team thuộc các phòng ban người này quản lý (Leader phòng ban quản lý luôn các team trong phòng ban) */
    public static function managedGroupIds(User $user): array
    {
        return self::remember("managedGroups.{$user->id}", function () use ($user) {
            $ids = self::ledGroupIds($user);
            $names = Department::allCached()->whereIn('id', self::managedDepartmentIds($user))->pluck('name')->all();
            if ($names) {
                $ids = array_merge($ids, UserGroup::where('status', 'active')->whereIn('department', $names)->pluck('id')->map(fn ($id) => (int) $id)->all());
            }

            return array_values(array_unique($ids));
        });
    }

    /** Leader team: leader_id và thành viên có vai trò leader */
    public static function groupLeaderIds(?int $groupId): array
    {
        if (!$groupId) {
            return [];
        }

        return self::remember("groupLeaders.{$groupId}", function () use ($groupId) {
            $group = UserGroup::find($groupId);
            if (!$group) {
                return [];
            }
            $ids = DB::table('user_group_members')->where('user_group_id', $groupId)->where('role', 'leader')->pluck('user_id')->map(fn ($v) => (int) $v)->all();
            if ($group->leader_id) {
                $ids[] = (int) $group->leader_id;
            }

            return array_values(array_unique($ids));
        });
    }

    public static function groupMemberIds(int $groupId): array
    {
        return self::remember("groupMembers.{$groupId}", fn () => array_values(array_unique(array_merge(
            DB::table('user_group_members')->where('user_group_id', $groupId)->pluck('user_id')->map(fn ($v) => (int) $v)->all(),
            self::groupLeaderIds($groupId)
        ))));
    }

    /** Leader phòng ban: người trong phòng ban có vai trò quản lý */
    public static function departmentLeaderIdsOf(?int $departmentId): array
    {
        $department = $departmentId ? Department::allCached()->firstWhere('id', $departmentId) : null;
        if (!$department) {
            return [];
        }

        return self::remember("deptLeaders.{$departmentId}", fn () => self::activeUsersQuery()
            ->where('department', $department->name)
            ->whereHas('roles', fn ($r) => $r->whereIn('slug', (array) self::setting('task_manager_roles')))
            ->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /** Cấp dưới: nhân viên phòng ban mình quản lý và thành viên team mình làm Leader */
    public static function subordinateIds(User $user): array
    {
        return self::remember("subordinates.{$user->id}", function () use ($user) {
            $ids = [];
            $names = Department::allCached()->whereIn('id', self::managedDepartmentIds($user))->pluck('name')->all();
            if ($names) {
                $ids = User::whereIn('department', $names)->pluck('id')->map(fn ($id) => (int) $id)->all();
            }
            foreach (self::managedGroupIds($user) as $groupId) {
                $ids = array_merge($ids, self::groupMemberIds($groupId));
            }

            return array_values(array_diff(array_unique($ids), [(int) $user->id]));
        });
    }

    // ------------------------------------------------------------ Giao việc

    public static function canCreate(User $user): bool
    {
        return self::hasRoleIn($user, 'task_assigner_roles')
            || (self::setting('task_team_leaders_can_assign') && self::ledGroupIds($user));
    }

    /** Người có thể nhận việc từ người này (null = không giới hạn) */
    public static function assignableUserIds(User $user): ?array
    {
        if (self::isCrossDepartment($user)) {
            return null;
        }

        return self::remember("assignableUsers.{$user->id}", function () use ($user) {
            $ids = self::subordinateIds($user);
            // Có vai trò giao việc nhưng không phải vai trò quản lý: giao trong phòng ban của mình
            if (self::hasRoleIn($user, 'task_assigner_roles') && $user->department) {
                $ids = array_merge($ids, User::where('department', $user->department)->pluck('id')->map(fn ($id) => (int) $id)->all());
            }

            return array_values(array_diff(array_unique($ids), [(int) $user->id]));
        });
    }

    /** Phòng ban có thể nhận việc từ người này (null = không giới hạn) */
    public static function assignableDepartmentIds(User $user): ?array
    {
        if (self::isCrossDepartment($user)) {
            return null;
        }

        return self::managedDepartmentIds($user);
    }

    /** Team có thể nhận việc từ người này (null = không giới hạn) */
    public static function assignableGroupIds(User $user): ?array
    {
        if (self::isCrossDepartment($user)) {
            return null;
        }

        return self::managedGroupIds($user);
    }

    public static function assignableUsers(User $user): Collection
    {
        $ids = self::assignableUserIds($user);

        return self::activeUsersQuery()
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))
            ->where('id', '<>', $user->id)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'department']);
    }

    public static function assignableDepartments(User $user): Collection
    {
        $ids = self::assignableDepartmentIds($user);

        return Department::active()->when($ids !== null, fn ($c) => $c->whereIn('id', $ids))->values();
    }

    public static function assignableGroups(User $user): Collection
    {
        $ids = self::assignableGroupIds($user);

        return UserGroup::where('status', 'active')
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))
            ->orderBy('department')->orderBy('name')
            ->get(['id', 'name', 'department', 'leader_id']);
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

    /** Leader của phòng ban / team nhận việc */
    public static function leadsTaskTarget(User $user, Task $task): bool
    {
        if ($task->user_group_id) {
            return in_array((int) $task->user_group_id, self::managedGroupIds($user), true);
        }

        return $task->department_id && in_array((int) $task->department_id, self::managedDepartmentIds($user), true);
    }

    public static function canView(User $user, Task $task): bool
    {
        if (self::isViewAll($user) || self::isAssigner($user, $task) || self::isOwner($user, $task) || $task->isCollaborator($user)) {
            return true;
        }
        if (self::leadsTaskTarget($user, $task)) {
            return true;
        }

        return $task->owner_id && in_array((int) $task->owner_id, self::subordinateIds($user), true);
    }

    /** Sửa thông tin, đổi hạn, hủy: người giao (vai trò xem tất cả cũng được) */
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

        return self::isAssigner($user, $task) || self::isViewAll($user) || self::leadsTaskTarget($user, $task);
    }

    /** Người được chọn làm người phụ trách: thành viên phòng ban / team nhận việc */
    public static function ownerCandidates(User $user, Task $task): Collection
    {
        $query = self::activeUsersQuery()->orderBy('name');
        if (self::isViewAll($user) || self::isCrossDepartment($user)) {
            // không giới hạn
        } elseif ($task->user_group_id) {
            $query->whereIn('id', self::groupMemberIds((int) $task->user_group_id) ?: [0]);
        } elseif ($task->department_id && ($dept = Department::allCached()->firstWhere('id', $task->department_id))) {
            $query->where('department', $dept->name);
        } elseif (($ids = self::assignableUserIds($user)) !== null) {
            $query->whereIn('id', array_merge($ids, [(int) $user->id]));
        }

        return $query->get(['id', 'name', 'email', 'department']);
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
        return $task->isOpen() && (self::isAssigner($user, $task) || self::isViewAll($user));
    }

    // ------------------------------------------------------------ Danh sách

    /** Việc của phòng ban / team người này quản lý */
    public static function scopeManaged(Builder $query, User $user): Builder
    {
        $departments = self::managedDepartmentIds($user);
        $groups = self::managedGroupIds($user);
        $subordinates = self::subordinateIds($user);

        return $query->where(function ($q) use ($departments, $groups, $subordinates) {
            $q->whereIn('department_id', $departments ?: [0])
                ->orWhereIn('user_group_id', $groups ?: [0])
                ->orWhereIn('owner_id', $subordinates ?: [0]);
        });
    }

    public static function hasManagedScope(User $user): bool
    {
        return self::managedDepartmentIds($user) || self::managedGroupIds($user);
    }

    /** Giới hạn danh sách theo những việc người dùng được xem */
    public static function scopeVisible(Builder $query, User $user): Builder
    {
        if (self::isViewAll($user)) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            $q->where('assigner_id', $user->id)
                ->orWhere('owner_id', $user->id)
                ->orWhereHas('collaborators', fn ($c) => $c->where('users.id', $user->id));
            if (self::hasManagedScope($user)) {
                $q->orWhere(fn ($m) => self::scopeManaged($m, $user));
            }
        });
    }

    /** Leader của nơi nhận việc: Leader team; team chưa có Leader thì Leader phòng ban của team */
    public static function targetLeaderIds(Task $task): array
    {
        if ($task->user_group_id) {
            $leaders = self::groupLeaderIds((int) $task->user_group_id);
            if ($leaders) {
                return $leaders;
            }
            $group = UserGroup::find($task->user_group_id);

            return self::departmentLeaderIdsOf(Department::findByName($group?->department)?->id);
        }

        return self::departmentLeaderIdsOf($task->department_id);
    }
}
