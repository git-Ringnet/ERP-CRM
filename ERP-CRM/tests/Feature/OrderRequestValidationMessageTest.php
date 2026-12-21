<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleOrderRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class OrderRequestValidationMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_errors_name_the_row_and_column_instead_of_the_field_key(): void
    {
        Gate::before(fn () => true);
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin'])->id);
        $this->actingAs($user);
        $customer = Customer::create(['code' => 'C1', 'name' => 'Cus', 'email' => 'c@example.com', 'phone' => '0900000001', 'type' => 'normal', 'tax_code' => '0101']);
        $sale = Sale::create([
            'code' => 'SO-1', 'type' => 'project', 'customer_id' => $customer->id, 'customer_name' => 'Cus', 'date' => '2026-12-01',
            'user_id' => $user->id, 'status' => 'approved', 'pl_status' => 'approved', 'total' => 1000,
        ]);
        $sor = SaleOrderRequest::create(['code' => 'SOR1', 'sale_id' => $sale->id, 'created_by' => $user->id, 'status' => 'need_info']);

        // Chỉ số cách quãng (0, 3) như khi đã xóa dòng giữa: vẫn phải báo là dòng 2 trên bảng
        $data = ['order_request_items' => [
            0 => ['vendor_id' => 999999, 'type' => 'HW', 'part_number' => 'FG-1', 'quantity' => 1, 'si_name' => 'SI', 'pos_id' => 'P'],
            3 => ['type' => '', 'part_number' => 'FG-2', 'quantity' => 0, 'serial_expiry_dates' => ['sai']],
        ]];

        foreach ([
            $this->post(route('sales.order-request.store', $sale), $data),
            $this->put(route('sales.order-request.update', [$sale, $sor]), $data),
        ] as $response) {
            $response->assertSessionHasErrors();
            $errors = session('errors')->all();
            foreach ([
                'Dòng 1 (FG-1): Vendor không còn trong danh sách, vui lòng chọn lại.',
                'Dòng 2 (FG-2): Vendor chưa được chọn.',
                'Dòng 2 (FG-2): Type chưa được chọn.',
                'Dòng 2 (FG-2): Qty phải từ 1 trở lên.',
                'Dòng 2 (FG-2): SI Name không được để trống.',
                'Dòng 2 (FG-2): POS ID không được để trống (trường hợp mới có thể nhập "New Partner").',
            ] as $message) {
                $this->assertContains($message, $errors);
            }
            $this->assertStringContainsString('Dòng 2 (FG-2): Hạn S/N thứ 1', implode('|', $errors));
            $this->assertStringNotContainsString('order_request', implode('|', $errors));
        }

        $this->get(route('sales.order-request.edit', [$sale, $sor]))->assertOk()->assertSee('validateRowsBeforeSubmit', false);
    }
}
