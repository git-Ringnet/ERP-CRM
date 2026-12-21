<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class SaleFromHoldTicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_from_hold_ticket_and_held_stock_default_to_in_stock(): void
    {
        Gate::before(fn () => true);
        $user = User::factory()->create();
        $this->actingAs($user);
        $product = Product::create(['code' => 'FG-60F', 'name' => 'FortiGate 60F', 'unit' => 'Cái', 'category' => 'A']);
        $ticket = Ticket::create(['code' => 'TK-1', 'user_id' => $user->id, 'type' => 'borrow', 'status' => 'approved']);
        $ticket->items()->create(['product_id' => $product->id, 'quantity' => 2]);

        $flag = 'name="products[0][is_from_stock]" value="%s"';
        $this->get(route('sales.create', ['from_ticket_id' => $ticket->id]))->assertOk()
            ->assertSee(sprintf($flag, 1), false);
        $this->get(route('sales.create', ['from_stock_product_id' => $product->id, 'from_stock_qty' => 1]))->assertOk()
            ->assertSee(sprintf($flag, 1), false);
        // Tạo đơn thường: không tự đánh dấu
        $this->get(route('sales.create'))->assertOk()->assertSee(sprintf($flag, 0), false);

        // Form bị trả về do lỗi: giữ đúng giá trị người dùng đã gửi
        foreach ([1, 0] as $value) {
            $this->withSession(['_old_input' => ['products' => [['product_id' => $product->id, 'quantity' => 2, 'is_from_stock' => (string) $value]]]])
                ->get(route('sales.create', ['from_ticket_id' => $ticket->id]))->assertOk()
                ->assertSee(sprintf($flag, $value), false);
        }
    }
}
