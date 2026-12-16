<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\TaskAccess;
use App\Services\TaskOrgImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cấu hình module Giao việc: quy tắc phân quyền, giờ nhắc, cơ cấu Phòng ban / Team, Leader, Line Manager.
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

        $departments = Department::flatTree();
        $leaders = DB::table('department_leaders')->get()->groupBy('department_id')->map(fn ($rows) => $rows->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        $users = TaskAccess::activeUsersQuery()->with('roles:id,name,slug')->orderBy('name')
            ->get(['id', 'name', 'email', 'employee_code', 'department', 'org_department_id', 'line_manager_id']);

        return view('tasks.settings', [
            'tab' => in_array($request->get('tab'), ['rules', 'org', 'staff'], true) ? $request->get('tab') : 'org',
            'settings' => $settings,
            'roles' => Role::orderBy('name')->get(['id', 'name', 'slug']),
            'departments' => $departments,
            'leaders' => $leaders,
            'users' => $users,
            'memberCounts' => User::whereNotNull('org_department_id')->groupBy('org_department_id')->selectRaw('org_department_id, COUNT(*) c')->pluck('c', 'org_department_id'),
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
            'task_leaders_can_assign' => 'nullable|boolean',
            'task_line_managers_can_assign' => 'nullable|boolean',
            'task_daily_report_time' => 'required|date_format:H:i',
            'task_weekly_report_day' => 'required|integer|between:1,7',
            'task_weekly_report_time' => 'required|date_format:H:i',
            'task_due_soon_hours' => 'required|integer|between:1,168',
        ]);

        $settingsRoles = $validated['task_settings_roles'] ?? [];
        if (!$request->user()->hasAnyRole($settingsRoles)) {
            return back()->with('error', 'Phải giữ lại ít nhất một vai trò của bạn trong "Vai trò được cấu hình", nếu không bạn sẽ mất quyền vào màn hình này.');
        }

        foreach (['task_assigner_roles', 'task_cross_department_roles', 'task_view_all_roles', 'task_settings_roles'] as $key) {
            TaskAccess::saveSetting($key, $validated[$key] ?? []);
        }
        foreach (['task_leaders_can_assign', 'task_line_managers_can_assign'] as $key) {
            TaskAccess::saveSetting($key, (bool) ($validated[$key] ?? false));
        }
        foreach (['task_daily_report_time', 'task_weekly_report_day', 'task_weekly_report_time', 'task_due_soon_hours'] as $key) {
            TaskAccess::saveSetting($key, $validated[$key]);
        }

        return redirect()->route('tasks.settings', ['tab' => 'rules'])->with('success', 'Đã lưu quy tắc giao việc.');
    }

    public function storeDepartment(Request $request)
    {
        $this->authorizeSettings($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|exists:departments,id',
            'code' => 'nullable|string|max:50',
            'leader_ids' => 'nullable|array',
            'leader_ids.*' => 'exists:users,id',
        ]);
        $department = Department::create([
            'name' => $validated['name'],
            'parent_id' => $validated['parent_id'] ?? null,
            'code' => $validated['code'] ?? null,
            'sort_order' => (int) Department::where('parent_id', $validated['parent_id'] ?? null)->max('sort_order') + 1,
        ]);
        $department->leaders()->sync($validated['leader_ids'] ?? []);
        TaskAccess::flush();

        return redirect()->route('tasks.settings', ['tab' => 'org'])->with('success', "Đã thêm {$department->name}.");
    }

    public function updateDepartment(Request $request, Department $department)
    {
        $this->authorizeSettings($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|exists:departments,id',
            'code' => 'nullable|string|max:50',
            'is_active' => 'nullable|boolean',
            'leader_ids' => 'nullable|array',
            'leader_ids.*' => 'exists:users,id',
        ]);
        $parentId = $validated['parent_id'] ?? null;
        if ($parentId && in_array((int) $parentId, Department::subtreeIds([$department->id]), true)) {
            return back()->with('error', 'Không chọn được đơn vị cha là chính nó hoặc team con của nó.');
        }

        $department->update([
            'name' => $validated['name'],
            'parent_id' => $parentId,
            'code' => $validated['code'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? false),
        ]);
        $department->leaders()->sync($validated['leader_ids'] ?? []);
        TaskAccess::flush();

        return redirect()->route('tasks.settings', ['tab' => 'org'])->with('success', "Đã cập nhật {$department->name}.");
    }

    public function destroyDepartment(Request $request, Department $department)
    {
        $this->authorizeSettings($request);

        if ($department->children()->exists()) {
            return back()->with('error', 'Đơn vị còn team con, vui lòng chuyển hoặc xoá team con trước.');
        }
        if (\App\Models\Task::where('department_id', $department->id)->open()->exists()) {
            return back()->with('error', 'Đơn vị còn công việc đang xử lý, có thể tắt "Đang hoạt động" thay vì xoá.');
        }
        User::where('org_department_id', $department->id)->update(['org_department_id' => null]);
        $name = $department->name;
        $department->delete();
        TaskAccess::flush();

        return redirect()->route('tasks.settings', ['tab' => 'org'])->with('success', "Đã xoá {$name}.");
    }

    public function saveStaff(Request $request)
    {
        $this->authorizeSettings($request);

        $validated = $request->validate([
            'staff' => 'required|array',
            'staff.*.org_department_id' => 'nullable|exists:departments,id',
            'staff.*.line_manager_id' => 'nullable|exists:users,id',
        ]);

        $updated = 0;
        foreach ($validated['staff'] as $userId => $row) {
            $user = User::find($userId);
            if (!$user) {
                continue;
            }
            $managerId = !empty($row['line_manager_id']) && (int) $row['line_manager_id'] !== (int) $user->id ? (int) $row['line_manager_id'] : null;
            $user->forceFill([
                'org_department_id' => $row['org_department_id'] ?: null,
                'line_manager_id' => $managerId,
            ]);
            if ($user->isDirty()) {
                $user->saveQuietly();
                $updated++;
            }
        }
        TaskAccess::flush();

        return redirect()->route('tasks.settings', ['tab' => 'staff'])->with('success', "Đã cập nhật {$updated} nhân viên.");
    }

    public function importOrg(Request $request, TaskOrgImporter $importer)
    {
        $this->authorizeSettings($request);

        $request->validate(['file' => 'required|file|mimes:xlsx,xls|max:10240']);

        try {
            $report = $importer->import($request->file('file')->getRealPath());
        } catch (\Throwable $e) {
            return back()->with('error', 'Không đọc được file: ' . $e->getMessage());
        }

        $message = "Import xong: thêm {$report['departments_created']} phòng ban/team, cập nhật {$report['users_updated']} nhân viên, thêm {$report['leaders_added']} Leader.";

        return redirect()->route('tasks.settings', ['tab' => 'org'])
            ->with('success', $message)
            ->with('import_report', $report);
    }
}
