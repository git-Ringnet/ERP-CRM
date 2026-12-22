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

    private function pendingProject(User $sales, string $code): Project
    {
        $vendor = Supplier::firstOrCreate(['code' => 'FTN'], ['name' => 'Fortinet', 'email' => 'f@example.com', 'phone' => '0900000000']);

        return Project::create([
            'code' => $code, 'name' => 'Dự án', 'eu_province' => 'Hà Nội', 'vendor_id' => $vendor->id,
            'assigned_team' => 'po_team', 'manager_id' => $sales->id,
            'intake_status' => 'pending', 'registration_status' => 'submitted', 'status' => 'planning',
        ]);
    }

    public function test_registered_result_can_be_undone_or_returned_to_sales(): void
    {
        $sales = $this->userWithRole('sales_staff');
        $po = $this->userWithRole('purchase_staff');
        $project = $this->pendingProject($sales, 'DA-REG-1');
        $url = route('projects.show', $project);
        $undoUrl = route('projects.undo-return', $project);

        $this->actingAs($po)->post(route('projects.process-intake', $project), ['intake_status' => 'registered'])->assertSessionHasNoErrors();
        $project->refresh();
        $this->assertSame(['registered', 'update_status'], [$project->intake_status, $project->registration_status]);
        $this->assertNotNull($project->vendor_due_at);
        $this->get($url)->assertOk()->assertSee($undoUrl, false)->assertSee('Hoàn trả cho Sales sửa lại');
        $this->actingAs($sales)->get($url)->assertOk()->assertDontSee($undoUrl, false);

        // Hoàn tác: về chờ tiếp nhận, xóa hạn SLA hãng
        $this->actingAs($po)->post($undoUrl)->assertSessionHas('success');
        $project->refresh();
        $this->assertSame(['pending', 'submitted', 'planning'], [$project->intake_status, $project->registration_status, $project->status]);
        $this->assertNull($project->vendor_submitted_at);
        $this->assertNull($project->vendor_due_at);
        $this->assertNull($project->return_undo_snapshot);

        // Đăng ký lại rồi đã xử lý tiếp với hãng: không còn hoàn tác được
        $this->post(route('projects.process-intake', $project), ['intake_status' => 'registered'])->assertSessionHasNoErrors();
        $project->refresh()->update(['registration_status' => 'vendor_quoted']);
        $this->get($url)->assertOk()->assertDontSee($undoUrl, false);
        $this->post($undoUrl)->assertSessionHas('error');
        $this->assertSame('vendor_quoted', $project->fresh()->registration_status);

        // Nhưng vẫn hoàn trả cho Sales sửa được, và hoàn tác lại về Đã đăng ký
        $this->post(route('projects.reopen-intake', $project), ['reason' => 'Sai BOM'])->assertSessionHas('success');
        $project->refresh();
        $this->assertSame(['incomplete', 'incomplete'], [$project->intake_status, $project->registration_status]);
        $this->get($url)->assertOk()->assertSee($undoUrl, false);
        $this->post($undoUrl)->assertSessionHas('success');
        $project->refresh();
        $this->assertSame(['registered', 'vendor_quoted'], [$project->intake_status, $project->registration_status]);
        $this->assertNotNull($project->vendor_due_at);
    }

    public function test_returning_again_while_incomplete_keeps_the_original_state_for_undo(): void
    {
        $sales = $this->userWithRole('sales_staff');
        $po = $this->userWithRole('purchase_staff');
        $project = $this->pendingProject($sales, 'DA-INC-1');

        $this->actingAs($po)->post(route('projects.process-intake', $project), ['intake_status' => 'incomplete', 'intake_note' => 'Thiếu MST'])->assertSessionHasNoErrors();
        $this->get(route('projects.show', $project))->assertOk()->assertSee('Hoàn trả cho Sales sửa lại');

        $this->post(route('projects.reopen-intake', $project), ['reason' => 'Thiếu MST và địa chỉ'])->assertSessionHas('success');
        $this->assertSame('Thiếu MST và địa chỉ', $project->fresh()->intake_note);

        $this->post(route('projects.undo-return', $project))->assertSessionHas('success');
        $project->refresh();
        $this->assertSame(['pending', 'submitted'], [$project->intake_status, $project->registration_status]);
    }
}
