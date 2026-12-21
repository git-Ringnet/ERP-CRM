<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TechnicalSupportLog;
use App\Models\TechnicalTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** Thêm / sửa nhật ký hỗ trợ ngay trong ticket kỹ thuật. */
class TechnicalSupportLogFromTicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_log_can_be_added_and_edited_from_ticket(): void
    {
        Gate::before(fn () => true);
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin'])->id);
        $this->actingAs($user);
        $ticket = TechnicalTicket::create([
            'code' => 'TECH-1', 'title' => 'T', 'description' => 'D', 'status' => 'assigned', 'priority' => 'medium',
            'work_type' => 'documentation', 'created_by' => $user->id, 'assigned_to' => $user->id,
        ]);

        $this->get(route('technical-tickets.show', $ticket))->assertOk()->assertSee('name="work_category"', false);

        $data = ['log_date' => '2026-12-21', 'user_id' => $user->id, 'work_category' => 'on_call', 'support_content' => 'Kiểm tra', 'status' => 'assigned'];
        $this->post(route('technical-tickets.support-logs.store', $ticket), $data)->assertSessionHasNoErrors()->assertSessionHas('success');
        $log = TechnicalSupportLog::where('technical_ticket_id', $ticket->id)->sole();

        $this->put(route('technical-tickets.support-logs.update', [$ticket, $log->id]), ['work_category' => 'after_hours'] + $data)
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('after_hours', $log->fresh()->work_category);

        // Lỗi phải ghi tên cột tiếng Việt, không phải "work category"
        $this->post(route('technical-tickets.support-logs.store', $ticket), ['work_category' => ''] + $data)
            ->assertSessionHasErrors(['work_category' => 'Loại công việc không được để trống.']);
    }
}
