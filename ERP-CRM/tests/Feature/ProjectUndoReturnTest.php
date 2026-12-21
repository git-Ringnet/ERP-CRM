<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Notification;
use App\Models\Project;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectUndoReturnTest extends TestCase
{
    use RefreshDatabase;

    /** Tài khoản PO Team thực tế có phòng ban "Nhân sự", quyền chỉ đến từ vai trò. */
    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create(['department' => 'Nhân sự']);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $slug], ['name' => $slug])->id);

        return $user;
    }

    public function test_po_roles_see_the_button_and_can_undo_a_return(): void
    {
        $sales = $this->userWithRole('sales_staff');
        $vendor = Supplier::create(['code' => 'FTN', 'name' => 'Fortinet', 'email' => 'f@example.com', 'phone' => '0900000000']);

        foreach (['purchase_staff', 'purchase_manager'] as $role) {
            foreach (['incomplete', 'duplicate'] as $result) {
                $project = Project::create([
                    'code' => "DA-{$role}-{$result}", 'name' => 'Dự án', 'eu_province' => 'Hà Nội', 'vendor_id' => $vendor->id,
                    'assigned_team' => 'po_team', 'manager_id' => $sales->id,
                    'intake_status' => 'pending', 'registration_status' => 'submitted', 'status' => 'planning',
                ]);
                $url = route('projects.show', $project);
                $undoUrl = route('projects.undo-return', $project);

                $this->actingAs($this->userWithRole($role));
                $this->post(route('projects.process-intake', $project), [
                    'intake_status' => $result, 'intake_note' => 'Trả nhầm', 'duplicate_sales_info' => 'Sales khác',
                ])->assertSessionHasNoErrors();
                $this->assertSame($result, $project->fresh()->intake_status);
                $this->get($url)->assertOk()->assertSee($undoUrl, false);

                // Sales không thấy nút và không tự hoàn tác được
                $po = auth()->user();
                $this->actingAs($sales)->get($url)->assertOk()->assertDontSee($undoUrl, false);
                $this->post($undoUrl)->assertForbidden();

                $this->actingAs($po)->post($undoUrl)->assertSessionHas('success');
                $project->refresh();
                $this->assertSame(['pending', 'submitted', 'planning'], [$project->intake_status, $project->registration_status, $project->status]);
                $this->assertTrue(Notification::where('user_id', $sales->id)->where('type', 'project_return_undone')->where('link', $url)->exists());
                $actions = ActivityLog::where('subject_type', Project::class)->where('subject_id', $project->id)->pluck('action');
                $this->assertTrue($actions->contains('intake_result') && $actions->contains('intake_return_undone'));

                // Không còn bản chụp (Sales đã sửa / đã hoàn tác): không có nút, gọi thẳng cũng bị chặn
                $project->update(['intake_status' => 'incomplete', 'registration_status' => 'incomplete']);
                $this->get($url)->assertOk()->assertDontSee($undoUrl, false);
                $this->post($undoUrl)->assertSessionHas('error');
            }
        }
    }
}
