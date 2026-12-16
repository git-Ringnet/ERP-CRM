<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Danh mục Phòng ban: thêm, đổi tên, sắp xếp, ngưng dùng.
 */
class DepartmentController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->can('view_roles'), 403);

        $departments = Department::orderBy('sort_order')->orderBy('name')->get();
        $userCounts = User::whereNull('deleted_at')->whereNotNull('department')->groupBy('department')->selectRaw('department, COUNT(*) c')->pluck('c', 'department')
            ->mapWithKeys(fn ($c, $name) => [mb_strtolower($name) => $c]);
        $groups = UserGroup::where('status', 'active')->with('leader:id,name')->orderBy('name')->get()
            ->groupBy(fn ($g) => mb_strtolower((string) $g->department));
        // Phòng ban đang được dùng trên nhân viên nhưng chưa có trong danh mục
        $known = $departments->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();
        $unlisted = User::whereNull('deleted_at')->whereNotNull('department')->where('department', '<>', '')
            ->distinct()->pluck('department')->reject(fn ($n) => in_array(mb_strtolower($n), $known, true))->values();

        return view('departments.index', [
            'departments' => $departments,
            'userCounts' => $userCounts,
            'groups' => $groups,
            'unlisted' => $unlisted,
            'canEdit' => $request->user()->can('edit_roles'),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->can('edit_roles'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('departments', 'name')],
            'description' => 'nullable|string|max:255',
        ], ['name.unique' => 'Phòng ban này đã có.']);

        Department::create($validated + ['sort_order' => (int) Department::max('sort_order') + 1]);

        return back()->with('success', "Đã thêm phòng ban {$validated['name']}.");
    }

    public function update(Request $request, Department $department)
    {
        abort_unless($request->user()->can('edit_roles'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('departments', 'name')->ignore($department->id)],
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ], ['name.unique' => 'Tên phòng ban bị trùng.']);

        $oldName = $department->name;
        $department->fill([
            'description' => $validated['description'] ?? null,
            'sort_order' => $validated['sort_order'] ?? $department->sort_order,
            'is_active' => (bool) ($validated['is_active'] ?? false),
        ])->save();
        $department->rename(trim($validated['name']));

        $message = $oldName !== $department->name
            ? "Đã đổi tên {$oldName} thành {$department->name} (cập nhật theo nhân viên, nhóm, KPI, ticket)."
            : "Đã cập nhật {$department->name}.";

        return back()->with('success', $message);
    }

    /** Thêm vào danh mục một phòng ban đang dùng trên nhân viên nhưng chưa có */
    public function adopt(Request $request)
    {
        abort_unless($request->user()->can('edit_roles'), 403);

        $name = trim((string) $request->input('name'));
        if ($name !== '' && !Department::findByName($name)) {
            Department::create(['name' => $name, 'sort_order' => (int) Department::max('sort_order') + 1]);
        }

        return back()->with('success', "Đã thêm {$name} vào danh mục.");
    }

    /** Chuyển toàn bộ nhân viên / nhóm của phòng ban này sang phòng ban khác rồi xoá */
    public function merge(Request $request, Department $department)
    {
        abort_unless($request->user()->can('edit_roles'), 403);

        $validated = $request->validate(['target_id' => 'required|exists:departments,id']);
        $target = Department::findOrFail($validated['target_id']);
        abort_if($target->id === $department->id, 422);

        $name = $department->name;
        \Illuminate\Support\Facades\DB::transaction(function () use ($department, $target) {
            foreach (Department::RENAME_COLUMNS as [$table, $column]) {
                if (\Illuminate\Support\Facades\Schema::hasColumn($table, $column)) {
                    \Illuminate\Support\Facades\DB::table($table)->where($column, $department->name)->update([$column => $target->name]);
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('tasks')) {
                \Illuminate\Support\Facades\DB::table('tasks')->where('department_id', $department->id)->update(['department_id' => $target->id]);
            }
            $department->delete();
        });

        return back()->with('success', "Đã gộp {$name} vào {$target->name}.");
    }

    public function destroy(Request $request, Department $department)
    {
        abort_unless($request->user()->can('edit_roles'), 403);

        $inUse = array_sum($department->usageCounts());
        if ($inUse > 0) {
            return back()->with('error', "Phòng ban {$department->name} đang được dùng ({$inUse} bản ghi). Hãy gộp vào phòng ban khác hoặc tắt \"Đang dùng\".");
        }
        $department->delete();

        return back()->with('success', "Đã xoá phòng ban {$department->name}.");
    }
}
