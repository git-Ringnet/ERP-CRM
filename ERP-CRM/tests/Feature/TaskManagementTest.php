<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskExtensionRequest;
use App\Models\User;
use App\Models\UserGroup;
use App\Services\TaskAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskManagementTest extends TestCase
{
    use RefreshDatabase;

    protected Department $sales;
    protected Department $tech;
    protected User $director;
    protected User $manager;
    protected User $leader;
    protected User $staff;
    protected User $member;
    protected User $techStaff;
    protected UserGroup $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $this->sales = Department::firstOrCreate(['name' => 'Phòng Test Sales'], ['is_active' => true]);
        $this->tech = Department::firstOrCreate(['name' => 'Phòng Test Kỹ thuật'], ['is_active' => true]);
        Department::flushCache();

        $this->director = $this->makeUser('Giám đốc', null, 'director');
        $this->manager = $this->makeUser('Trưởng phòng Sales', $this->sales->name, 'sales_manager');
        $this->leader = $this->makeUser('Leader team', $this->sales->name, 'sales_staff');
        $this->staff = $this->makeUser('Nhân viên Sales', $this->sales->name, 'sales_staff');
        $this->member = $this->makeUser('Thành viên team', $this->sales->name, 'sales_staff');
        $this->techStaff = $this->makeUser('Nhân viên Kỹ thuật', $this->tech->name, 'sales_staff');

        $this->team = UserGroup::create([
            'name' => 'Team Test', 'code' => 'TEAM-TEST', 'leader_id' => $this->leader->id,
            'department' => $this->sales->name, 'status' => 'active',
        ]);
        $this->team->members()->attach([
            $this->leader->id => ['role' => 'leader'],
            $this->member->id => ['role' => 'member'],
        ]);
        TaskAccess::flush();
    }

    protected function makeUser(string $name, ?string $department, string $roleSlug): User
    {
        $role = Role::firstOrCreate(['slug' => $roleSlug], ['name' => $roleSlug]);
        $user = User::factory()->create(['name' => $name, 'department' => $department, 'status' => 'active', 'is_locked' => false]);
        $user->roles()->sync([$role->id]);

        return $user;
    }

    protected function payload(array $override = []): array
    {
        return array_merge([
            'title' => 'Việc kiểm thử',
            'assign_type' => 'user',
            'owner_id' => $this->staff->id,
            'due_date' => now()->addDays(2)->toDateString(),
        ], $override);
    }

    protected function notifiedIds(Task $task, ?string $title = null)
    {
        return Notification::where('type', 'task')->where('link', 'like', '%/tasks/' . $task->id)
            ->when($title, fn ($q) => $q->where('title', $title))
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_regular_staff_cannot_assign_tasks(): void
    {
        $this->actingAs($this->staff)->get(route('tasks.create'))->assertForbidden();
        $this->actingAs($this->staff)->post(route('tasks.store'), $this->payload(['owner_id' => $this->member->id]))->assertForbidden();
    }

    public function test_manager_assigns_inside_own_department_only(): void
    {
        $this->actingAs($this->manager)->post(route('tasks.store'), $this->payload())->assertRedirect();
        $task = Task::firstOrFail();
        $this->assertSame(Task::STATUS_TODO, $task->status);
        $this->assertSame($this->staff->id, (int) $task->owner_id);
        $this->assertSame($this->sales->id, (int) $task->department_id);
        $this->assertContains($this->staff->id, $this->notifiedIds($task));

        $this->actingAs($this->manager)->post(route('tasks.store'), $this->payload(['owner_id' => $this->techStaff->id]))
            ->assertSessionHas('error');
        $this->actingAs($this->manager)->post(route('tasks.store'), $this->payload(['assign_type' => 'department', 'owner_id' => null, 'department_id' => $this->tech->id]))
            ->assertSessionHas('error');
        $this->assertSame(1, Task::count());
    }

    public function test_director_can_assign_across_departments(): void
    {
        $this->actingAs($this->director)->post(route('tasks.store'), $this->payload(['owner_id' => $this->techStaff->id]))->assertRedirect();
        $this->assertSame($this->tech->id, (int) Task::firstOrFail()->department_id);
    }

    public function test_checklist_assignee_becomes_collaborator_and_is_notified(): void
    {
        $this->actingAs($this->manager)->post(route('tasks.store'), $this->payload([
            'collaborator_ids' => [$this->member->id],
            'checklist' => [
                ['title' => 'Kiểm tra thiết bị', 'assignee_id' => $this->techStaff->id],
                ['title' => 'Đầu việc của người phụ trách', 'assignee_id' => $this->staff->id],
                ['title' => '', 'assignee_id' => $this->leader->id],
            ],
        ]))->assertRedirect();

        $task = Task::firstOrFail();
        $collaborators = $task->collaborators()->pluck('users.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame(collect([$this->member->id, $this->techStaff->id])->sort()->values()->all(), $collaborators);
        $this->assertSame(2, $task->checklistItems()->count());
        $this->assertSame([$this->techStaff->id], $this->notifiedIds($task, 'Bạn được giao đầu việc'));
        $this->assertSame([$this->member->id], $this->notifiedIds($task, 'Bạn được mời phối hợp'));
        $this->assertNotContains($this->leader->id, $this->notifiedIds($task));
    }

    public function test_team_task_waits_for_leader_to_assign_a_team_member(): void
    {
        $this->actingAs($this->manager)->post(route('tasks.store'), $this->payload([
            'assign_type' => 'team', 'owner_id' => null, 'user_group_id' => $this->team->id,
        ]))->assertRedirect();
        $task = Task::firstOrFail();
        $this->assertSame(Task::STATUS_PENDING_ASSIGNMENT, $task->status);
        $this->assertContains($this->leader->id, $this->notifiedIds($task, 'Có việc cần phân công'));

        // Nhân viên ngoài team không được phân công vào việc của team
        $this->actingAs($this->leader)->post(route('tasks.assign', $task), ['owner_id' => $this->staff->id])->assertSessionHas('error');
        $this->actingAs($this->staff)->post(route('tasks.assign', $task), ['owner_id' => $this->member->id])->assertForbidden();

        $this->actingAs($this->leader)->post(route('tasks.assign', $task), ['owner_id' => $this->member->id])->assertSessionHas('success');
        $task->refresh();
        $this->assertSame(Task::STATUS_TODO, $task->status);
        $this->assertSame($this->member->id, (int) $task->owner_id);
    }

    public function test_review_flow_and_pending_extension_closed_on_submit(): void
    {
        $this->actingAs($this->manager)->post(route('tasks.store'), $this->payload(['requires_review' => 1]));
        $task = Task::firstOrFail();

        $this->actingAs($this->staff)->post(route('tasks.start', $task))->assertSessionHas('success');
        $this->actingAs($this->staff)->post(route('tasks.extensions.store', $task), [
            'new_due_date' => now()->addDays(5)->toDateString(), 'reason' => 'Chờ hàng',
        ])->assertSessionHas('success');
        $this->assertSame(1, $task->extensionRequests()->where('status', TaskExtensionRequest::STATUS_PENDING)->count());

        $this->actingAs($this->staff)->post(route('tasks.submit', $task), ['note' => 'Xong'])->assertSessionHas('success');
        $task->refresh();
        $this->assertSame(Task::STATUS_PENDING_REVIEW, $task->status);
        $this->assertSame(0, $task->extensionRequests()->where('status', TaskExtensionRequest::STATUS_PENDING)->count());

        // Trả lại phải có lý do
        $this->actingAs($this->manager)->post(route('tasks.review', $task), ['decision' => 'return'])->assertSessionHasErrors('note');
        $this->actingAs($this->staff)->post(route('tasks.review', $task), ['decision' => 'accept'])->assertForbidden();

        $this->actingAs($this->manager)->post(route('tasks.review', $task), ['decision' => 'accept'])->assertSessionHas('success');
        $task->refresh();
        $this->assertSame(Task::STATUS_COMPLETED, $task->status);
        $this->assertFalse((bool) $task->is_late);
    }

    public function test_late_is_decided_by_submission_time_not_review_time(): void
    {
        $this->actingAs($this->manager)->post(route('tasks.store'), $this->payload(['requires_review' => 1]));
        $task = Task::firstOrFail();
        $this->actingAs($this->staff)->post(route('tasks.submit', $task));

        // Người giao duyệt sau hạn, nhưng kết quả gửi trước hạn → đúng hạn
        $this->travel(5)->days();
        $this->actingAs($this->manager)->post(route('tasks.review', $task), ['decision' => 'accept']);
        $this->assertFalse((bool) $task->fresh()->is_late);
        $this->travelBack();
    }

    public function test_overdue_reminder_is_sent_once(): void
    {
        $this->actingAs($this->manager)->post(route('tasks.store'), $this->payload());
        $task = Task::firstOrFail();
        $task->update(['due_at' => now()->subHour()]);

        $this->artisan('tasks:send-reminders')->assertSuccessful();
        $this->artisan('tasks:send-reminders')->assertSuccessful();

        $overdue = Notification::where('link', 'like', '%/tasks/' . $task->id)->where('title', 'like', '%quá hạn%')->get();
        $this->assertSame([$this->manager->id, $this->staff->id], $overdue->pluck('user_id')->map(fn ($id) => (int) $id)->sort()->values()->all());
    }

    public function test_visibility_of_task_pages(): void
    {
        $this->actingAs($this->manager)->post(route('tasks.store'), $this->payload());
        $task = Task::firstOrFail();

        $this->actingAs($this->staff)->get(route('tasks.show', $task))->assertOk();
        $this->actingAs($this->manager)->get(route('tasks.show', $task))->assertOk();
        $this->actingAs($this->director)->get(route('tasks.show', $task))->assertOk();
        $this->actingAs($this->techStaff)->get(route('tasks.show', $task))->assertForbidden();
        $this->actingAs($this->member)->get(route('tasks.show', $task))->assertForbidden();

        foreach (['mine', 'assigned', 'department', 'action'] as $tab) {
            $this->actingAs($this->manager)->get(route('tasks.index', ['tab' => $tab]))->assertOk();
        }
        $this->actingAs($this->director)->get(route('tasks.index', ['tab' => 'all']))->assertOk()->assertSee($task->code);
    }
}
