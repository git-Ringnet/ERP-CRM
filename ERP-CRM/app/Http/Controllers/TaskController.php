<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\TaskChecklistItem;
use App\Models\TaskExtensionRequest;
use App\Models\User;
use App\Services\TaskAccess;
use App\Services\TaskNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Quản lý giao việc: giao việc nhanh, phân công, tiến độ, nghiệm thu, dời hạn.
 */
class TaskController extends Controller
{
    public const TABS = [
        'mine' => 'Việc của tôi',
        'collaborating' => 'Tôi phối hợp',
        'assigned' => 'Việc tôi giao',
        'department' => 'Việc của phòng ban/team',
        'action' => 'Việc cần tôi xử lý',
        'all' => 'Tất cả',
    ];

    // ================================================================ Danh sách

    public function index(Request $request)
    {
        $user = $request->user();
        $tabs = $this->availableTabs($user);
        $tab = array_key_exists($request->get('tab'), $tabs) ? $request->get('tab') : array_key_first($tabs);

        $query = $this->tabQuery($tab, $user)
            ->with(['assigner:id,name', 'owner:id,name', 'department:id,name', 'userGroup:id,name,department', 'pendingExtensionRequest'])
            ->withCount(['checklistItems', 'checklistItems as checklist_done_count' => fn ($q) => $q->where('is_done', true)]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        } elseif (!$request->boolean('show_closed')) {
            $query->open();
        }
        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }
        if ($request->boolean('overdue')) {
            $query->overdue();
        }
        if ($request->filled('q')) {
            $term = '%' . $request->q . '%';
            $query->where(fn ($q) => $q->where('title', 'like', $term)->orWhere('code', 'like', $term));
        }

        $tasks = $query
            ->orderByRaw("FIELD(status, 'pending_assignment', 'pending_review', 'in_progress', 'todo', 'completed', 'cancelled')")
            ->orderByRaw("FIELD(priority, 'urgent', 'high', 'normal', 'low')")
            ->orderBy('due_at')
            ->paginate(20)
            ->withQueryString();

        $counts = [];
        foreach (array_keys($tabs) as $key) {
            $counts[$key] = $this->tabQuery($key, $user)->open()->count();
        }
        $overdueCount = $this->tabQuery($tab, $user)->overdue()->count();

        return view('tasks.index', [
            'tasks' => $tasks,
            'tabs' => $tabs,
            'tab' => $tab,
            'counts' => $counts,
            'overdueCount' => $overdueCount,
            'canCreate' => TaskAccess::canCreate($user),
            'canManageSettings' => TaskAccess::canManageSettings($user),
        ]);
    }

    protected function availableTabs(User $user): array
    {
        $tabs = self::TABS;
        if (!TaskAccess::canCreate($user) && !TaskAccess::isViewAll($user)) {
            unset($tabs['assigned']);
        }
        if (!TaskAccess::hasManagedScope($user)) {
            unset($tabs['department']);
        }
        if (!TaskAccess::isViewAll($user)) {
            unset($tabs['all']);
        }

        return $tabs;
    }

    public function tabQuery(string $tab, User $user)
    {
        $query = Task::query();

        return match ($tab) {
            'mine' => $query->where('owner_id', $user->id),
            'collaborating' => $query->whereHas('collaborators', fn ($q) => $q->where('users.id', $user->id))
                ->where(fn ($q) => $q->whereNull('owner_id')->orWhere('owner_id', '<>', $user->id)),
            'assigned' => $query->where('assigner_id', $user->id),
            'department' => TaskAccess::scopeManaged($query, $user),
            'action' => $query->where(function ($q) use ($user) {
                $departments = TaskAccess::managedDepartmentIds($user);
                $groups = TaskAccess::managedGroupIds($user);
                // Việc giao cho phòng ban / team mình đang chờ phân công
                $q->where(fn ($w) => $w->where('status', Task::STATUS_PENDING_ASSIGNMENT)
                    ->where(fn ($x) => $x->where(fn ($d) => $d->whereNull('user_group_id')->whereIn('department_id', $departments ?: [0]))
                        ->orWhereIn('user_group_id', $groups ?: [0])
                        ->orWhere('assigner_id', $user->id)))
                    // Kết quả chờ mình nghiệm thu
                    ->orWhere(fn ($w) => $w->where('status', Task::STATUS_PENDING_REVIEW)->where('assigner_id', $user->id))
                    // Đề xuất dời hạn chờ mình duyệt
                    ->orWhere(fn ($w) => $w->where('assigner_id', $user->id)
                        ->whereHas('extensionRequests', fn ($e) => $e->where('status', TaskExtensionRequest::STATUS_PENDING)))
                    // Việc mới nhận, chưa bắt đầu
                    ->orWhere(fn ($w) => $w->where('owner_id', $user->id)->where('status', Task::STATUS_TODO))
                    // Đầu việc checklist giao cho mình chưa xong
                    ->orWhere(fn ($w) => $w->whereIn('status', [Task::STATUS_TODO, Task::STATUS_IN_PROGRESS])
                        ->whereHas('checklistItems', fn ($c) => $c->where('assignee_id', $user->id)->where('is_done', false)));
            }),
            default => TaskAccess::scopeVisible($query, $user),
        };
    }

    // ================================================================ Giao việc

    public function create(Request $request)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canCreate($user), 403, 'Bạn không có quyền giao việc.');

        return view('tasks.create', $this->formData($user) + ['task' => new Task(['priority' => 'normal', 'report_frequency' => 'none'])]);
    }

    protected function formData(User $user): array
    {
        return [
            'assignableUsers' => TaskAccess::assignableUsers($user),
            'assignableDepartments' => TaskAccess::assignableDepartments($user),
            'assignableGroups' => TaskAccess::assignableGroups($user),
            'allUsers' => TaskAccess::activeUsersQuery()->orderBy('name')->get(['id', 'name', 'email', 'department']),
        ];
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canCreate($user), 403, 'Bạn không có quyền giao việc.');

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'assign_type' => 'required|in:user,department,team',
            'owner_id' => 'required_if:assign_type,user|nullable|exists:users,id',
            'department_id' => 'required_if:assign_type,department|nullable|exists:departments,id',
            'user_group_id' => 'required_if:assign_type,team|nullable|exists:user_groups,id',
            'due_date' => 'required|date|after_or_equal:today',
            'due_time' => 'nullable|date_format:H:i',
            'description' => 'nullable|string|max:20000',
            'attachments' => 'nullable|array|max:10',
            'attachments.*' => 'file|max:20480',
            'start_date' => 'nullable|date|before_or_equal:due_date',
            'collaborator_ids' => 'nullable|array',
            'collaborator_ids.*' => 'exists:users,id',
            'checklist' => 'nullable|array',
            'checklist.*.title' => 'nullable|string|max:255',
            'checklist.*.assignee_id' => 'nullable|exists:users,id',
            'priority' => ['nullable', Rule::in(array_keys(Task::PRIORITIES))],
            'requires_review' => 'nullable|boolean',
            'report_frequency' => ['nullable', Rule::in(array_keys(Task::REPORT_FREQUENCIES))],
        ], [
            'title.required' => 'Vui lòng nhập tên công việc.',
            'owner_id.required_if' => 'Vui lòng chọn người nhận việc.',
            'department_id.required_if' => 'Vui lòng chọn phòng ban nhận việc.',
            'user_group_id.required_if' => 'Vui lòng chọn team nhận việc.',
            'due_date.required' => 'Vui lòng chọn hạn hoàn thành.',
            'due_date.after_or_equal' => 'Hạn hoàn thành không được trước hôm nay.',
            'start_date.before_or_equal' => 'Ngày bắt đầu phải trước hạn hoàn thành.',
        ]);

        $type = $validated['assign_type'];
        $byUser = $type === 'user';
        [$allowed, $value, $message] = match ($type) {
            'user' => [TaskAccess::assignableUserIds($user), $validated['owner_id'] ?? null, 'Bạn chỉ được giao việc cho nhân viên phòng ban / team mình quản lý.'],
            'department' => [TaskAccess::assignableDepartmentIds($user), $validated['department_id'] ?? null, 'Bạn chỉ được giao việc cho phòng ban mình quản lý.'],
            'team' => [TaskAccess::assignableGroupIds($user), $validated['user_group_id'] ?? null, 'Bạn chỉ được giao việc cho team mình quản lý.'],
        };
        if ($allowed !== null && !in_array((int) $value, $allowed, true)) {
            return back()->withInput()->with('error', $message);
        }
        $group = $type === 'team' ? \App\Models\UserGroup::find($validated['user_group_id']) : null;

        [$due, $hasTime] = Task::composeDue($validated['due_date'], $validated['due_time'] ?? null);
        if ($hasTime && $due->isPast()) {
            return back()->withInput()->with('error', 'Hạn hoàn thành đã qua, vui lòng chọn lại giờ.');
        }

        $task = DB::transaction(function () use ($validated, $byUser, $group, $due, $hasTime, $user, $request) {
            $owner = $byUser ? User::find($validated['owner_id']) : null;
            $task = Task::create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'assigner_id' => $user->id,
                'owner_id' => $owner?->id,
                // Giao cho cá nhân / team: lưu phòng ban của người nhận / team để lọc theo phòng ban
                'department_id' => match (true) {
                    $byUser => TaskAccess::departmentIdOf($owner),
                    (bool) $group => \App\Models\Department::findByName($group->department)?->id,
                    default => $validated['department_id'],
                },
                'user_group_id' => $group?->id,
                'status' => $byUser ? Task::STATUS_TODO : Task::STATUS_PENDING_ASSIGNMENT,
                'priority' => $validated['priority'] ?? 'normal',
                'requires_review' => (bool) ($validated['requires_review'] ?? false),
                'report_frequency' => $validated['report_frequency'] ?? 'none',
                'start_date' => $validated['start_date'] ?? null,
                'due_at' => $due,
                'due_has_time' => $hasTime,
                'original_due_at' => $due,
                'assigned_at' => $byUser ? now() : null,
            ]);

            // Người được giao đầu việc (khác người phụ trách) tự động thành người phối hợp
            $checklistAssignees = collect($validated['checklist'] ?? [])
                ->filter(fn ($row) => trim((string) ($row['title'] ?? '')) !== '' && !empty($row['assignee_id']))
                ->map(fn ($row) => (int) $row['assignee_id']);
            $collaborators = collect($validated['collaborator_ids'] ?? [])->map(fn ($id) => (int) $id)
                ->merge($checklistAssignees)
                ->reject(fn ($id) => $id === (int) $task->owner_id)->unique()->values();
            $task->collaborators()->sync($collaborators->all());

            $this->saveChecklist($task, $validated['checklist'] ?? []);
            $this->storeFiles($task, $request->file('attachments', []));

            $target = $byUser ? $owner->name : $task->target_label;
            $task->logActivity('created', "Giao việc cho {$target}, hạn {$task->due_label}.");

            return $task;
        });

        if ($byUser) {
            TaskNotifier::send([$task->owner_id], $task, 'Bạn được giao việc mới', "{$user->name} giao cho bạn, hạn {$task->due_label}.", 'fas fa-tasks', 'blue');
        } else {
            TaskNotifier::send(TaskAccess::targetLeaderIds($task), $task, 'Có việc cần phân công', "{$user->name} giao cho {$task->target_label}, vui lòng phân công người phụ trách. Hạn {$task->due_label}.", 'fas fa-user-tag', 'orange');
        }
        $itemsByAssignee = $task->checklistItems()->whereNotNull('assignee_id')
            ->where('assignee_id', '!=', (int) $task->owner_id)->get()->groupBy('assignee_id');
        foreach ($itemsByAssignee as $assigneeId => $items) {
            TaskNotifier::send([(int) $assigneeId], $task, 'Bạn được giao đầu việc', "{$user->name} giao cho bạn: " . $items->pluck('title')->implode('; ') . '.', 'fas fa-tasks', 'blue');
        }
        $plainCollaborators = $task->collaborators()->pluck('users.id')->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => $itemsByAssignee->has($id));
        if ($plainCollaborators->isNotEmpty()) {
            TaskNotifier::send($plainCollaborators->all(), $task, 'Bạn được mời phối hợp', "{$user->name} thêm bạn làm người phối hợp.", 'fas fa-users', 'blue');
        }

        return redirect()->route('tasks.show', $task)->with('success', "Đã giao việc {$task->code}.");
    }

    protected function saveChecklist(Task $task, array $rows): void
    {
        $order = (int) $task->checklistItems()->max('sort_order');
        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $task->checklistItems()->create([
                'title' => $title,
                'assignee_id' => $row['assignee_id'] ?? null,
                'sort_order' => ++$order,
            ]);
        }
    }

    protected function storeFiles(Task $task, array $files, bool $isResult = false): int
    {
        $count = 0;
        foreach ($files as $file) {
            if (!$file || !$file->isValid()) {
                continue;
            }
            $name = $file->getClientOriginalName();
            $path = $file->storeAs('tasks/' . $task->id, uniqid() . '_' . preg_replace('/[^\w.\-]+/u', '_', $name));
            $task->attachments()->create([
                'uploaded_by' => auth()->id(),
                'file_path' => $path,
                'file_name' => $name,
                'file_size' => $file->getSize(),
                'is_result' => $isResult,
            ]);
            $count++;
        }

        return $count;
    }

    // ================================================================ Chi tiết

    public function show(Request $request, Task $task)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canView($user, $task), 403, 'Bạn không có quyền xem công việc này.');

        $task->load([
            'assigner:id,name', 'owner:id,name,department', 'department', 'userGroup', 'collaborators:id,name',
            'checklistItems.assignee:id,name', 'checklistItems.doneBy:id,name',
            'attachments.uploader:id,name', 'activities.user:id,name',
            'extensionRequests.requester:id,name', 'extensionRequests.reviewer:id,name', 'pendingExtensionRequest',
        ]);

        $can = [
            'edit' => TaskAccess::canEdit($user, $task),
            'assign' => TaskAccess::canAssignOwner($user, $task),
            'details' => TaskAccess::canManageDetails($user, $task),
            'progress' => TaskAccess::canUpdateProgress($user, $task),
            'upload' => TaskAccess::canUpload($user, $task),
            'review' => TaskAccess::canReview($user, $task),
            'extension' => TaskAccess::canRequestExtension($user, $task),
            'reviewExtension' => TaskAccess::canReviewExtension($user, $task),
            'comment' => TaskAccess::canComment($user, $task),
            'isOwner' => TaskAccess::isOwner($user, $task),
        ];
        $can['toggle'] = $task->checklistItems->mapWithKeys(fn ($item) => [$item->id => TaskAccess::canToggleChecklist($user, $task, $item)]);

        return view('tasks.show', [
            'task' => $task,
            'can' => $can,
            'ownerCandidates' => $can['assign'] ? TaskAccess::ownerCandidates($user, $task) : collect(),
            'allUsers' => $can['details'] ? TaskAccess::activeUsersQuery()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function edit(Request $request, Task $task)
    {
        abort_unless(TaskAccess::canEdit($request->user(), $task), 403);

        return view('tasks.edit', ['task' => $task]);
    }

    public function update(Request $request, Task $task)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canEdit($user, $task), 403);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:20000',
            'due_date' => 'required|date',
            'due_time' => 'nullable|date_format:H:i',
            'start_date' => 'nullable|date|before_or_equal:due_date',
            'priority' => ['required', Rule::in(array_keys(Task::PRIORITIES))],
            'requires_review' => 'nullable|boolean',
            'report_frequency' => ['required', Rule::in(array_keys(Task::REPORT_FREQUENCIES))],
        ]);

        [$due, $hasTime] = Task::composeDue($validated['due_date'], $validated['due_time'] ?? null);
        $oldDueLabel = $task->due_label;
        $dueChanged = !$task->due_at->equalTo($due) || $task->due_has_time !== $hasTime;

        $task->fill([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'priority' => $validated['priority'],
            'requires_review' => (bool) ($validated['requires_review'] ?? false),
            'report_frequency' => $validated['report_frequency'],
            'due_at' => $due,
            'due_has_time' => $hasTime,
        ]);
        $changed = array_keys($task->getDirty());
        if ($dueChanged) {
            $task->due_soon_notified_at = null;
            $task->overdue_notified_at = null;
        }
        $task->save();

        if ($dueChanged) {
            $task->logActivity('deadline', "Đổi hạn từ {$oldDueLabel} sang {$task->due_label}.", ['old' => $oldDueLabel, 'new' => $task->due_label]);
            TaskNotifier::send(TaskNotifier::receivers($task), $task, 'Công việc được đổi hạn', "{$user->name} đổi hạn từ {$oldDueLabel} sang {$task->due_label}.", 'fas fa-calendar-alt', 'orange');
        }
        $otherChanges = array_diff($changed, ['due_at', 'due_has_time']);
        if ($otherChanges) {
            $task->logActivity('updated', 'Cập nhật thông tin công việc.');
        }

        return redirect()->route('tasks.show', $task)->with('success', 'Đã cập nhật công việc.');
    }

    // ================================================================ Phân công / thực hiện

    public function assign(Request $request, Task $task)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canAssignOwner($user, $task), 403);

        $validated = $request->validate(['owner_id' => 'required|exists:users,id']);
        $ownerId = (int) $validated['owner_id'];
        if (!TaskAccess::ownerCandidates($user, $task)->contains('id', $ownerId)) {
            return back()->with('error', 'Người được chọn không thuộc phòng ban / team nhận việc.');
        }
        if ($ownerId === (int) $task->owner_id) {
            return back()->with('warning', 'Người này đã là người phụ trách.');
        }

        $previousOwnerId = $task->owner_id;
        $owner = User::find($ownerId);
        $task->owner_id = $ownerId;
        $task->assigned_at = now();
        if ($task->status === Task::STATUS_PENDING_ASSIGNMENT) {
            $task->status = Task::STATUS_TODO;
        }
        $task->save();
        $task->collaborators()->detach($ownerId);

        $task->logActivity('assigned', $previousOwnerId ? "Đổi người phụ trách sang {$owner->name}." : "Phân công {$owner->name} phụ trách.");
        TaskNotifier::send([$ownerId], $task, 'Bạn được phân công phụ trách', "{$user->name} phân công bạn phụ trách, hạn {$task->due_label}.", 'fas fa-user-check', 'blue');
        TaskNotifier::send(array_filter([$task->assigner_id, $previousOwnerId]), $task, 'Đã phân công người phụ trách', "{$user->name} phân công {$owner->name} phụ trách.", 'fas fa-user-check', 'green');

        return back()->with('success', "Đã phân công {$owner->name}.");
    }

    public function start(Request $request, Task $task)
    {
        abort_unless(TaskAccess::isOwner($request->user(), $task) && $task->status === Task::STATUS_TODO, 403);

        $task->update(['status' => Task::STATUS_IN_PROGRESS, 'started_at' => now()]);
        $task->logActivity('started', 'Nhận việc và bắt đầu thực hiện.');
        TaskNotifier::send([$task->assigner_id], $task, 'Công việc đã bắt đầu', "{$request->user()->name} đã bắt đầu thực hiện.", 'fas fa-play', 'blue');

        return back()->with('success', 'Đã chuyển sang Đang thực hiện.');
    }

    public function progress(Request $request, Task $task)
    {
        abort_unless(TaskAccess::canUpdateProgress($request->user(), $task), 403);

        $validated = $request->validate([
            'progress' => 'required|integer|min:0|max:100',
            'note' => 'nullable|string|max:5000',
            'is_report' => 'nullable|boolean',
        ]);

        $old = (int) $task->progress;
        $task->progress = (int) $validated['progress'];
        if ($task->status === Task::STATUS_TODO) {
            $task->status = Task::STATUS_IN_PROGRESS;
            $task->started_at = now();
        }
        $task->save();

        $isReport = (bool) ($validated['is_report'] ?? false);
        $message = "Tiến độ {$old}% → {$task->progress}%." . (filled($validated['note'] ?? null) ? "\n" . $validated['note'] : '');
        $task->logActivity($isReport ? 'report' : 'progress', $message, ['old' => $old, 'new' => $task->progress]);
        if ($isReport) {
            TaskNotifier::send([$task->assigner_id], $task, 'Báo cáo tiến độ', "{$request->user()->name} báo cáo: {$task->progress}%.", 'fas fa-clipboard-list', 'blue');
        }

        return back()->with('success', 'Đã cập nhật tiến độ.');
    }

    public function submit(Request $request, Task $task)
    {
        $user = $request->user();
        abort_unless(TaskAccess::isOwner($user, $task) && in_array($task->status, [Task::STATUS_TODO, Task::STATUS_IN_PROGRESS], true), 403);

        $validated = $request->validate([
            'note' => 'nullable|string|max:5000',
            'result_files' => 'nullable|array|max:10',
            'result_files.*' => 'file|max:20480',
        ]);

        $now = now();
        $late = $now->gt($task->due_at);
        $files = $this->storeFiles($task, $request->file('result_files', []), true);
        $note = trim((string) ($validated['note'] ?? ''));

        $this->closePendingExtensions($task, $user, 'Đã gửi kết quả, không cần dời hạn');
        $task->submitted_at = $now;
        $task->progress = 100;
        $task->started_at ??= $now;

        if ($task->requires_review) {
            $task->status = Task::STATUS_PENDING_REVIEW;
            $task->save();
            $task->logActivity('submitted', 'Gửi kết quả chờ nghiệm thu' . ($late ? ' (sau hạn)' : '') . '.' . ($note ? "\n{$note}" : ''), ['files' => $files, 'late' => $late]);
            TaskNotifier::send([$task->assigner_id], $task, 'Kết quả chờ nghiệm thu', "{$user->name} đã gửi kết quả, vui lòng nghiệm thu.", 'fas fa-clipboard-check', 'purple');

            return back()->with('success', 'Đã gửi kết quả, chờ người giao nghiệm thu.');
        }

        $task->status = Task::STATUS_COMPLETED;
        $task->completed_at = $now;
        $task->is_late = $late;
        $task->save();
        $task->logActivity('completed', 'Hoàn thành công việc' . ($late ? ' (trễ hạn)' : '') . '.' . ($note ? "\n{$note}" : ''), ['files' => $files, 'late' => $late]);
        TaskNotifier::send([$task->assigner_id], $task, 'Công việc đã hoàn thành', "{$user->name} đã hoàn thành" . ($late ? ' (trễ hạn).' : '.'), 'fas fa-check-circle', 'green');

        return back()->with('success', 'Đã hoàn thành công việc.');
    }

    public function review(Request $request, Task $task)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canReview($user, $task), 403);

        $validated = $request->validate([
            'decision' => 'required|in:accept,return',
            'note' => 'required_if:decision,return|nullable|string|max:5000',
        ], ['note.required_if' => 'Vui lòng nhập lý do trả lại.']);
        $note = trim((string) ($validated['note'] ?? ''));

        if ($validated['decision'] === 'accept') {
            $task->status = Task::STATUS_COMPLETED;
            $task->completed_at = now();
            // Đúng hạn / trễ tính theo lần gửi kết quả cuối, không theo lúc người giao duyệt
            $task->is_late = $task->submitted_at ? $task->submitted_at->gt($task->due_at) : now()->gt($task->due_at);
            $task->save();
            $task->logActivity('accepted', 'Nghiệm thu đạt, công việc hoàn thành.' . ($note ? "\n{$note}" : ''));
            TaskNotifier::send(array_merge([$task->owner_id], $task->collaborators()->pluck('users.id')->all()), $task, 'Kết quả đã được nghiệm thu', "{$user->name} đã nghiệm thu, công việc hoàn thành.", 'fas fa-check-double', 'green');

            return back()->with('success', 'Đã nghiệm thu, công việc hoàn thành.');
        }

        $task->status = Task::STATUS_IN_PROGRESS;
        $task->progress = min((int) $task->progress, 90);
        $task->save();
        $task->logActivity('returned', "Trả lại kết quả: {$note}");
        TaskNotifier::send([$task->owner_id], $task, 'Kết quả bị trả lại', "{$user->name} trả lại: {$note}", 'fas fa-undo', 'red');

        return back()->with('success', 'Đã trả lại kết quả cho người phụ trách.');
    }

    public function cancel(Request $request, Task $task)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canEdit($user, $task), 403);

        $validated = $request->validate(['reason' => 'required|string|max:2000'], ['reason.required' => 'Vui lòng nhập lý do hủy.']);
        $task->update([
            'status' => Task::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancel_reason' => $validated['reason'],
        ]);
        $this->closePendingExtensions($task, $user, 'Công việc đã hủy');
        $task->logActivity('cancelled', "Hủy việc: {$validated['reason']}");
        TaskNotifier::send(array_merge(TaskNotifier::receivers($task), $task->collaborators()->pluck('users.id')->all()), $task, 'Công việc đã bị hủy', "{$user->name} hủy việc: {$validated['reason']}", 'fas fa-ban', 'red');

        return back()->with('success', 'Đã hủy công việc.');
    }

    public function comment(Request $request, Task $task)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canComment($user, $task), 403);

        $validated = $request->validate(['message' => 'required|string|max:5000']);
        $task->logActivity('comment', $validated['message']);

        $recipients = array_merge([$task->assigner_id], TaskNotifier::receivers($task), $task->collaborators()->pluck('users.id')->all());
        TaskNotifier::send($recipients, $task, 'Bình luận mới', $user->name . ': ' . \Illuminate\Support\Str::limit($validated['message'], 120), 'fas fa-comment', 'gray');

        return back()->with('success', 'Đã gửi bình luận.');
    }

    // ================================================================ Dời hạn

    protected function closePendingExtensions(Task $task, User $user, string $note): void
    {
        $task->extensionRequests()->where('status', TaskExtensionRequest::STATUS_PENDING)
            ->update(['status' => TaskExtensionRequest::STATUS_REJECTED, 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $note]);
        $task->unsetRelation('pendingExtensionRequest');
    }

    public function requestExtension(Request $request, Task $task)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canRequestExtension($user, $task), 403);

        $validated = $request->validate([
            'new_due_date' => 'required|date|after_or_equal:today',
            'new_due_time' => 'nullable|date_format:H:i',
            'reason' => 'required|string|max:2000',
        ], ['reason.required' => 'Vui lòng nhập lý do dời hạn.']);

        [$due, $hasTime] = Task::composeDue($validated['new_due_date'], $validated['new_due_time'] ?? null);
        if ($due->lte($task->due_at)) {
            return back()->with('error', 'Hạn đề xuất phải sau hạn hiện tại.');
        }

        $ext = $task->extensionRequests()->create([
            'requested_by' => $user->id,
            'old_due_at' => $task->due_at,
            'new_due_at' => $due,
            'new_due_has_time' => $hasTime,
            'reason' => $validated['reason'],
        ]);
        $task->logActivity('extension_requested', "Đề xuất dời hạn từ {$task->due_label} sang {$ext->new_due_label}. Lý do: {$ext->reason}");
        TaskNotifier::send([$task->assigner_id], $task, 'Đề xuất dời hạn', "{$user->name} đề xuất dời hạn sang {$ext->new_due_label}.", 'fas fa-calendar-plus', 'orange');

        return back()->with('success', 'Đã gửi đề xuất dời hạn cho người giao duyệt.');
    }

    public function reviewExtension(Request $request, Task $task, TaskExtensionRequest $extension)
    {
        $user = $request->user();
        abort_unless((int) $extension->task_id === (int) $task->id && $extension->status === TaskExtensionRequest::STATUS_PENDING, 404);
        abort_unless(TaskAccess::canReviewExtension($user, $task), 403);

        $validated = $request->validate([
            'decision' => 'required|in:approve,reject',
            'review_note' => 'nullable|string|max:2000',
        ]);
        $approve = $validated['decision'] === 'approve';

        DB::transaction(function () use ($task, $extension, $user, $validated, $approve) {
            $extension->update([
                'status' => $approve ? TaskExtensionRequest::STATUS_APPROVED : TaskExtensionRequest::STATUS_REJECTED,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_note' => $validated['review_note'] ?? null,
            ]);
            if ($approve) {
                $oldLabel = $task->due_label;
                $task->update([
                    'due_at' => $extension->new_due_at,
                    'due_has_time' => $extension->new_due_has_time,
                    'due_soon_notified_at' => null,
                    'overdue_notified_at' => null,
                ]);
                $task->logActivity('extension_approved', "Duyệt dời hạn từ {$oldLabel} sang {$task->due_label}." . (filled($validated['review_note'] ?? null) ? "\n" . $validated['review_note'] : ''));
            } else {
                $task->logActivity('extension_rejected', 'Từ chối đề xuất dời hạn.' . (filled($validated['review_note'] ?? null) ? "\n" . $validated['review_note'] : ''));
            }
        });

        TaskNotifier::send([$extension->requested_by], $task,
            $approve ? 'Đề xuất dời hạn được duyệt' : 'Đề xuất dời hạn bị từ chối',
            $approve ? "Hạn mới: {$task->fresh()->due_label}." : ($validated['review_note'] ?? 'Giữ nguyên hạn cũ.'),
            $approve ? 'fas fa-calendar-check' : 'fas fa-calendar-times', $approve ? 'green' : 'red');

        return back()->with('success', $approve ? 'Đã duyệt dời hạn.' : 'Đã từ chối đề xuất dời hạn.');
    }

    // ================================================================ Checklist / phối hợp / tài liệu

    public function storeChecklist(Request $request, Task $task)
    {
        abort_unless(TaskAccess::canManageDetails($request->user(), $task), 403);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'assignee_id' => 'nullable|exists:users,id',
        ]);
        $this->saveChecklist($task, [$validated]);
        $assignee = !empty($validated['assignee_id']) ? User::find($validated['assignee_id']) : null;
        $task->logActivity('checklist', "Thêm đầu việc: {$validated['title']}" . ($assignee ? " (giao {$assignee->name})" : ''));
        if ($assignee && (int) $assignee->id !== (int) $task->owner_id) {
            if (!$task->isCollaborator($assignee)) {
                $task->collaborators()->syncWithoutDetaching([$assignee->id]);
            }
            TaskNotifier::send([$assignee->id], $task, 'Bạn được giao đầu việc', "Đầu việc: {$validated['title']}.", 'fas fa-tasks', 'blue');
        }

        return back()->with('success', 'Đã thêm đầu việc.');
    }

    public function toggleChecklist(Request $request, Task $task, TaskChecklistItem $item)
    {
        abort_unless((int) $item->task_id === (int) $task->id, 404);
        abort_unless(TaskAccess::canToggleChecklist($request->user(), $task, $item), 403);

        $item->is_done = !$item->is_done;
        $item->done_at = $item->is_done ? now() : null;
        $item->done_by = $item->is_done ? $request->user()->id : null;
        $item->save();
        $task->logActivity('checklist', ($item->is_done ? 'Hoàn thành đầu việc: ' : 'Mở lại đầu việc: ') . $item->title);

        if ($task->status === Task::STATUS_TODO && TaskAccess::isOwner($request->user(), $task)) {
            $task->update(['status' => Task::STATUS_IN_PROGRESS, 'started_at' => now()]);
        }

        return back();
    }

    public function destroyChecklist(Request $request, Task $task, TaskChecklistItem $item)
    {
        abort_unless((int) $item->task_id === (int) $task->id, 404);
        abort_unless(TaskAccess::canManageDetails($request->user(), $task), 403);

        $task->logActivity('checklist', "Xóa đầu việc: {$item->title}");
        $item->delete();

        return back()->with('success', 'Đã xóa đầu việc.');
    }

    public function storeCollaborators(Request $request, Task $task)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canManageDetails($user, $task), 403);

        $validated = $request->validate([
            'user_ids' => 'required|array',
            'user_ids.*' => 'exists:users,id',
        ]);
        $existing = $task->collaborators()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $new = collect($validated['user_ids'])->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => $id === (int) $task->owner_id || in_array($id, $existing, true))->unique()->values();
        if ($new->isEmpty()) {
            return back()->with('warning', 'Không có người phối hợp mới.');
        }
        $task->collaborators()->attach($new->all());
        $names = User::whereIn('id', $new)->pluck('name')->implode(', ');
        $task->logActivity('collaborator', "Thêm người phối hợp: {$names}");
        TaskNotifier::send($new, $task, 'Bạn được mời phối hợp', "{$user->name} thêm bạn làm người phối hợp.", 'fas fa-users', 'blue');

        return back()->with('success', 'Đã thêm người phối hợp.');
    }

    public function destroyCollaborator(Request $request, Task $task, User $collaborator)
    {
        abort_unless(TaskAccess::canManageDetails($request->user(), $task), 403);

        $task->collaborators()->detach($collaborator->id);
        $task->logActivity('collaborator', "Bỏ người phối hợp: {$collaborator->name}");

        return back()->with('success', 'Đã bỏ người phối hợp.');
    }

    public function storeAttachments(Request $request, Task $task)
    {
        abort_unless(TaskAccess::canUpload($request->user(), $task), 403);

        $request->validate([
            'files' => 'required|array|max:10',
            'files.*' => 'file|max:20480',
        ]);
        $count = $this->storeFiles($task, $request->file('files', []));
        $task->logActivity('attachment', "Thêm {$count} tài liệu.");

        return back()->with('success', "Đã tải lên {$count} tài liệu.");
    }

    public function downloadAttachment(Request $request, Task $task, TaskAttachment $attachment)
    {
        abort_unless((int) $attachment->task_id === (int) $task->id, 404);
        abort_unless(TaskAccess::canView($request->user(), $task), 403);
        abort_unless(Storage::exists($attachment->file_path), 404, 'Tài liệu không tồn tại trên hệ thống.');

        return Storage::download($attachment->file_path, $attachment->file_name);
    }

    public function destroyAttachment(Request $request, Task $task, TaskAttachment $attachment)
    {
        $user = $request->user();
        abort_unless((int) $attachment->task_id === (int) $task->id, 404);
        abort_unless($task->isOpen() && ((int) $attachment->uploaded_by === (int) $user->id || TaskAccess::canManageDetails($user, $task)), 403);

        Storage::delete($attachment->file_path);
        $task->logActivity('attachment', "Xóa tài liệu: {$attachment->file_name}");
        $attachment->delete();

        return back()->with('success', 'Đã xóa tài liệu.');
    }
}
