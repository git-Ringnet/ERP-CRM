<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Role;
use App\Services\TaskAccess;
use Illuminate\Http\Request;

/**
 * Cấu hình module Giao việc: quy tắc phân quyền theo vai trò, giờ nhắc.
 * Phòng ban quản lý ở danh mục Phòng ban, team và Leader team ở Phân nhóm (Team).
 */
class TaskSettingsController extends Controller
{
    protected function authorizeSettings(Request $request): void
    {
        abort_unless(TaskAccess::canManageSettings($request->user()), 403, 'Bạn không có quyền cấu hình giao việc.');
    }

    public function index(Request $request)
    {
        $this->authorizeSettings($request);

        $settings = [];
        foreach (array_keys(TaskAccess::DEFAULTS) as $key) {
            $settings[$key] = TaskAccess::setting($key);
        }

        // Xem trước Leader theo cấu hình hiện tại
        $managerRoles = (array) $settings['task_manager_roles'];
        $leadersByDepartment = TaskAccess::activeUsersQuery()
            ->whereNotNull('department')
            ->whereHas('roles', fn ($r) => $r->whereIn('slug', $managerRoles))
            ->orderBy('name')->get(['id', 'name', 'department'])
            ->groupBy(fn ($u) => mb_strtolower($u->department));

        return view('tasks.settings', [
            'settings' => $settings,
            'roles' => Role::orderBy('name')->get(['id', 'name', 'slug']),
            'departments' => Department::active(),
            'leadersByDepartment' => $leadersByDepartment,
            'groups' => \App\Models\UserGroup::where('status', 'active')->with('leader:id,name')->orderBy('department')->orderBy('name')->get(),
        ]);
    }

    public function saveRules(Request $request)
    {
        $this->authorizeSettings($request);

        $validated = $request->validate([
            'task_assigner_roles' => 'nullable|array',
            'task_cross_department_roles' => 'nullable|array',
            'task_view_all_roles' => 'nullable|array',
            'task_settings_roles' => 'nullable|array',
            'task_manager_roles' => 'nullable|array',
            'task_team_leaders_can_assign' => 'nullable|boolean',
            'task_daily_report_time' => 'required|date_format:H:i',
            'task_weekly_report_day' => 'required|integer|between:1,7',
            'task_weekly_report_time' => 'required|date_format:H:i',
            'task_due_soon_hours' => 'required|integer|between:1,168',
        ]);

        $settingsRoles = $validated['task_settings_roles'] ?? [];
        if (!$request->user()->hasAnyRole($settingsRoles)) {
            return back()->with('error', 'Phải giữ lại ít nhất một vai trò của bạn trong "Vai trò được cấu hình", nếu không bạn sẽ mất quyền vào màn hình này.');
        }

        foreach (['task_assigner_roles', 'task_manager_roles', 'task_cross_department_roles', 'task_view_all_roles', 'task_settings_roles'] as $key) {
            TaskAccess::saveSetting($key, $validated[$key] ?? []);
        }
        foreach (['task_team_leaders_can_assign'] as $key) {
            TaskAccess::saveSetting($key, (bool) ($validated[$key] ?? false));
        }
        foreach (['task_daily_report_time', 'task_weekly_report_day', 'task_weekly_report_time', 'task_due_soon_hours'] as $key) {
            TaskAccess::saveSetting($key, $validated[$key]);
        }

        return redirect()->route('tasks.settings')->with('success', 'Đã lưu quy tắc giao việc.');
    }
}
