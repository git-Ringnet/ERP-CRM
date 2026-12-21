<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductItem;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** Huỷ duyệt ticket giữ hàng khi duyệt nhầm. */
class TicketCancelApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $keeper;
    private User $sales;
    private User $otherSales;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);

        $this->keeper = $this->userWithRole('warehouse_staff');
        $this->sales = User::factory()->create(['name' => 'Sales A']);
        $this->otherSales = User::factory()->create(['name' => 'Sales B']);
        $this->product = Product::create(['code' => 'FG-60F', 'name' => 'FortiGate 60F', 'unit' => 'Cái', 'category' => 'A']);
        $warehouse = Warehouse::where('code', 'WH_RUNRATE')->first()
            ?? Warehouse::create(['code' => 'WH_RUNRATE', 'name' => 'Kho runrate', 'type' => 'physical', 'status' => 'active']);
        foreach (['SN1', 'SN2'] as $sku) {
            ProductItem::create([
                'product_id' => $this->product->id, 'warehouse_id' => $warehouse->id, 'sku' => $sku,
                'quantity' => 1, 'status' => ProductItem::STATUS_IN_STOCK,
            ]);
        }
        $this->actingAs($this->keeper);
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['slug' => $slug], ['name' => $slug])->id);

        return $user;
    }

    private function approvedTicket(string $source = 'warehouse'): Ticket
    {
        $ticket = Ticket::create([
            'code' => 'TK-1', 'user_id' => $this->sales->id, 'type' => 'borrow', 'source' => $source,
            'target_user_id' => $source === 'sales' ? $this->otherSales->id : null, 'status' => 'pending',
        ]);
        $ticket->items()->create(['product_id' => $this->product->id, 'quantity' => 2]);
        $this->post(route('tickets.approve', $ticket))->assertSessionHas('success');
        $this->assertSame(['Sales A', 'Sales A'], $this->holders());

        return $ticket->fresh();
    }

    private function holders(): array
    {
        return ProductItem::orderBy('sku')->pluck('borrower')->all();
    }

    private function cancel(Ticket $ticket, ?string $reason = 'Duyệt nhầm')
    {
        return $this->post(route('tickets.cancel-approval', $ticket), ['cancel_reason' => $reason]);
    }

    public function test_warehouse_hold_returns_to_stock_and_can_not_be_cancelled_twice(): void
    {
        $ticket = $this->approvedTicket();
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('HUỶ DUYỆT');

        $this->cancel($ticket)->assertSessionHas('success');

        $this->assertSame([null, null], $this->holders());
        $this->assertSame('cancelled', $ticket->fresh()->status);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->sales->id, 'type' => 'ticket_cancelled']);
        $this->assertDatabaseHas('activity_logs', ['subject_id' => $ticket->id, 'action' => 'cancelled']);
        $this->get(route('tickets.show', $ticket))->assertOk()
            ->assertSee('Lý do huỷ duyệt:')->assertDontSee('HUỶ DUYỆT')->assertDontSee('Tạo đơn hàng bán từ yêu cầu này');
        $this->get(route('sales.create', ['from_ticket_id' => $ticket->id]))->assertOk()
            ->assertDontSee('name="products[0][is_from_stock]" value="1"', false);

        $this->cancel($ticket)->assertSessionHas('error');
    }

    public function test_hold_taken_from_sales_returns_to_that_sales(): void
    {
        ProductItem::query()->update(['borrower' => 'Sales B']);
        $ticket = $this->approvedTicket('sales');

        $this->cancel($ticket)->assertSessionHas('success');

        $this->assertSame(['Sales B', 'Sales B'], $this->holders());
        $this->assertDatabaseHas('notifications', ['user_id' => $this->otherSales->id, 'type' => 'ticket_cancelled']);
    }

    public function test_blocked_without_partial_change_when_an_item_was_sold_or_moved(): void
    {
        $ticket = $this->approvedTicket();

        ProductItem::where('sku', 'SN2')->update(['status' => ProductItem::STATUS_SOLD]);
        $this->cancel($ticket)->assertSessionHas('error');
        $this->assertSame(['Sales A', 'Sales A'], $this->holders());

        ProductItem::where('sku', 'SN2')->update(['status' => ProductItem::STATUS_IN_STOCK, 'borrower' => 'Sales B']);
        $this->cancel($ticket)->assertSessionHas('error');
        $this->assertSame(['Sales A', 'Sales B'], $this->holders());
        $this->assertSame('approved', $ticket->fresh()->status);
    }

    public function test_admin_and_warehouse_see_approved_holds_of_everyone_on_ticket_page(): void
    {
        $ticket = $this->approvedTicket();
        $heading = 'Phiếu giữ hàng đã duyệt (tất cả nhân viên)';

        foreach ([$this->keeper, $this->userWithRole('admin')] as $user) {
            $this->actingAs($user)->get(route('tickets.index'))->assertOk()
                ->assertSee($heading)->assertSee('TK-1')->assertSee(route('tickets.show', $ticket));
        }
        $this->actingAs($this->otherSales)->get(route('tickets.index'))->assertOk()
            ->assertDontSee($heading)->assertDontSee('TK-1');

        $this->actingAs($this->keeper);
        $this->cancel($ticket)->assertSessionHas('success');
        $this->get(route('tickets.index'))->assertOk()->assertDontSee('TK-1');
    }

    public function test_search_tickets_on_both_pages(): void
    {
        $this->approvedTicket();
        foreach (['pending' => 'TK-2', 'approved' => 'TK-3'] as $status => $code) {
            $other = Product::create(['code' => "SW-{$code}", 'name' => 'Switch', 'unit' => 'Cái', 'category' => 'A']);
            Ticket::create([
                'code' => $code, 'user_id' => $this->otherSales->id, 'type' => 'borrow', 'source' => 'warehouse',
                'status' => $status, 'note' => "Ghi chú {$code}",
            ])->items()->create(['product_id' => $other->id, 'quantity' => 1]);
        }

        foreach (['TK-1', 'Sales A', 'FG-60', 'FortiGate'] as $keyword) {
            foreach (['tickets.index', 'tickets.all'] as $route) {
                $this->get(route($route, ['q' => $keyword]))->assertOk()
                    ->assertSee('FortiGate 60F')->assertDontSee('Switch');
            }
        }
        // Áp dụng cho cả phiếu chờ duyệt và phiếu đã duyệt
        $this->get(route('tickets.index', ['q' => 'Sales B']))->assertOk()
            ->assertSee('Ghi chú TK-2')->assertSee('TK-3')->assertDontSee('TK-1');
        // Kết hợp với bộ lọc trạng thái; ký tự % không bị hiểu là "tất cả"
        $this->get(route('tickets.all', ['q' => 'Sales B', 'status' => 'pending']))->assertOk()
            ->assertSee('TK-2')->assertDontSee('TK-3');
        $this->get(route('tickets.all', ['q' => '%']))->assertOk()->assertSee('Chưa có yêu cầu nào');

        // Sales tìm kiếm không thấy phiếu của người khác
        $this->actingAs($this->sales)->get(route('tickets.index', ['q' => 'TK-3']))->assertOk()->assertDontSee('Switch');
    }

    public function test_type_and_status_filters_apply_to_every_ticket_table(): void
    {
        $this->approvedTicket();
        foreach (['preload' => 'Chờ preload', 'borrow' => 'Chờ giữ hàng'] as $type => $note) {
            Ticket::create(['code' => "TK-{$type}", 'user_id' => $this->sales->id, 'type' => $type, 'status' => 'pending', 'note' => $note]);
        }
        $pending = 'Yêu cầu cần tôi phê duyệt';
        $approved = 'Phiếu giữ hàng đã duyệt (tất cả nhân viên)';
        $page = fn (array $filters) => $this->get(route('tickets.index', $filters))->assertOk();

        $page([])->assertSee([$pending, 'Chờ preload', 'Chờ giữ hàng', $approved, 'TK-1']);
        $page(['type' => 'preload'])->assertSee([$pending, 'Chờ preload'])->assertDontSee('Chờ giữ hàng')->assertDontSee($approved);
        $page(['type' => 'borrow'])->assertSee([$pending, 'Chờ giữ hàng', $approved, 'TK-1'])->assertDontSee('Chờ preload');
        $page(['status' => 'pending'])->assertSee([$pending, 'Chờ preload', 'Chờ giữ hàng'])->assertDontSee($approved);
        $page(['status' => 'approved'])->assertSee([$approved, 'TK-1'])->assertDontSee($pending);
        $page(['status' => 'cancelled'])->assertDontSee($pending)->assertDontSee($approved)->assertSee('Lịch sử yêu cầu của tôi');
    }

    public function test_requires_reason_and_admin_or_warehouse_role(): void
    {
        $ticket = $this->approvedTicket();
        $this->cancel($ticket, '')->assertSessionHasErrors('cancel_reason');

        $this->actingAs($this->sales);
        $this->get(route('tickets.show', $ticket))->assertOk()->assertDontSee('HUỶ DUYỆT');
        $this->cancel($ticket)->assertSessionHas('error');
        $this->assertSame('approved', $ticket->fresh()->status);

        $this->actingAs($this->userWithRole('admin'));
        $this->cancel($ticket)->assertSessionHas('success');
    }
}
