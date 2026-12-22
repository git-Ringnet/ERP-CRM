<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Bộ lọc Sales / nhân viên ở các trang danh sách, báo cáo chỉ liệt kê người có dữ liệu ở trang đó,
 * không liệt kê toàn bộ nhân viên (SAL-FLT-003).
 */
class SalesFilterOptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_filters_only_list_users_with_data(): void
    {
        $admin = User::factory()->create(['name' => 'Quản trị', 'employee_code' => 'NV000']);
        $admin->roles()->attach(Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'super_admin'])->id);
        $withData = User::factory()->create(['name' => 'Sales Có Dữ Liệu', 'employee_code' => 'NV001']);
        $noData = User::factory()->create(['name' => 'Kế toán Không Dữ Liệu', 'employee_code' => 'NV002']);
        $holder = User::factory()->create(['name' => 'Người Đang Giữ Hàng', 'employee_code' => 'NV003']);

        $customer = Customer::factory()->create();
        Sale::factory()->create(['user_id' => $withData->id, 'customer_id' => $customer->id]);
        Project::create([
            'code' => 'DA-FLT', 'name' => 'Dự án', 'eu_province' => 'Hà Nội',
            'manager_id' => $withData->id, 'registration_status' => 'submitted', 'status' => 'planning',
        ]);
        DB::table('opportunities')->insert(['name' => 'Gặp KH', 'assigned_to' => $withData->id, 'created_by' => $withData->id, 'activity_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('technical_tickets')->insert(['code' => 'TK-1', 'title' => 'Hỗ trợ', 'work_type' => 'support', 'created_by' => $withData->id, 'created_at' => now(), 'updated_at' => now()]);
        \App\Models\ProductItem::factory()->create(['borrower' => $holder->name]);

        $this->actingAs($admin);
        $names = fn ($list) => collect($list)->pluck('name')->sort()->values()->all();

        $pages = [
            'opportunities.report' => 'users',
            'projects.report' => 'managers',
            'technical-tickets.index' => 'salesUsers',
            'technical.dashboard' => 'salesUsers',
            'sales.index' => 'salespersons',
            'projects.index' => 'salespersons',
            'opportunities.index' => 'users',
        ];
        foreach ($pages as $route => $var) {
            $response = $this->get(route($route));
            $response->assertOk();
            $this->assertSame(['Sales Có Dữ Liệu'], $names($response->viewData($var)), $route);
        }

        // Tồn kho: người có đơn và người đang giữ hàng
        $response = $this->get(route('inventory.index'));
        $response->assertOk();
        $this->assertSame(['Người Đang Giữ Hàng', 'Sales Có Dữ Liệu'], $names($response->viewData('salesUsers')));

        // Dashboard BOD: Sales PIC
        $response = $this->get(route('dashboard'));
        $response->assertOk();
        $this->assertSame(['Sales Có Dữ Liệu'], $names($response->viewData('filter_options')['sales_users']));
    }
}
