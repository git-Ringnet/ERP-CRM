<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Notification;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleOrderRequest;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Một nút "Hủy đơn": BOD hủy ngay (bắt buộc lý do, xử lý PO như duyệt yêu cầu hủy), người khác gửi yêu cầu cho BOD.
 */
class SaleDirectCancelTest extends TestCase
{
    use RefreshDatabase;

    private User $director;
    private User $sales;
    private User $poStaff;
    private Sale $sale;
    private PurchaseOrder $po;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        [$this->director, $this->sales, $this->poStaff] = array_map(fn ($slug) => $this->userWithRole($slug), ['director', 'sales_staff', 'purchase_staff']);

        $supplier = Supplier::create(['code' => 'S1', 'name' => 'Sup', 'email' => 's@example.com', 'phone' => '0900000000']);
        $customer = Customer::create(['code' => 'C1', 'name' => 'Cus', 'email' => 'c@example.com', 'phone' => '0900000001', 'type' => 'normal', 'tax_code' => '0101']);
        $this->sale = Sale::create([
            'code' => 'SO-1', 'type' => 'project', 'customer_id' => $customer->id, 'customer_name' => 'Cus', 'date' => '2026-12-01',
            'user_id' => $this->sales->id, 'status' => 'approved', 'pl_status' => 'approved', 'total' => 1000,
        ]);
        $request = SaleOrderRequest::create(['code' => 'SOR1', 'sale_id' => $this->sale->id, 'created_by' => $this->sales->id, 'status' => 'completed']);
        $this->po = PurchaseOrder::create(['code' => 'PO1', 'supplier_id' => $supplier->id, 'order_date' => '2026-12-01', 'status' => 'approved', 'sale_id' => $this->sale->id]);
        $item = $request->items()->create(['part_number' => 'A', 'quantity' => 1, 'vendor_id' => $supplier->id]);
        $this->po->items()->create(['product_name' => 'A', 'quantity' => 1, 'unit' => 'Cái', 'unit_price' => 1, 'total' => 1, 'sale_order_request_item_id' => $item->id]);
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $slug], ['name' => $slug])->id);

        return $user;
    }

    private function cancel(User $user, array $data)
    {
        return $this->actingAs($user)->post(route('sales.cancel-request.store', $this->sale), $data);
    }

    public function test_director_cancels_with_reason_and_po_team_is_told_once(): void
    {
        $this->actingAs($this->director)->get(route('sales.show', $this->sale))->assertOk()
            ->assertSee("saleCancelAction('direct')", false)->assertDontSee('HỦY ĐƠN');

        $this->cancel($this->director, ['direct' => 1, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame('approved', $this->sale->fresh()->status);

        $this->cancel($this->director, ['direct' => 1, 'reason' => 'Khách đổi ý'])->assertSessionHas('success');
        $this->assertSame('cancelled', $this->sale->fresh()->status);
        $this->assertStringContainsString('Khách đổi ý', $this->sale->fresh()->note);
        $this->assertDatabaseHas('sale_cancel_requests', ['sale_id' => $this->sale->id, 'status' => 'approved', 'reason' => 'Khách đổi ý', 'reviewed_by' => $this->director->id]);
        $this->assertTrue((bool) $this->po->fresh()->is_hold);
        $this->assertTrue((bool) $this->po->items()->first()->saleOrderRequestItem->is_cancelled);
        $this->assertSame(1, Notification::where('user_id', $this->poStaff->id)->where('type', 'po_sale_cancel')->count());
        $this->assertSame(1, Notification::where('user_id', $this->sales->id)->where('type', 'sale_cancel_result')->count());

        // Bấm lại lần nữa: không hủy hai lần
        $this->cancel($this->director, ['direct' => 1, 'reason' => 'Lần hai'])->assertSessionHas('error');
        $this->assertSame(1, $this->sale->cancelRequests()->count());
    }

    public function test_sales_only_sends_a_request(): void
    {
        $this->actingAs($this->sales)->get(route('sales.show', $this->sale))->assertOk()->assertSee("onclick=\"saleCancelAction('request')\"", false);
        $this->cancel($this->sales, ['direct' => 1, 'reason' => 'Tự hủy'])->assertSessionHas('error');
        $this->actingAs($this->sales)->patch(route('sales.updateStatus', $this->sale), ['status' => 'cancelled'])->assertSessionHas('error');
        $this->assertSame('approved', $this->sale->fresh()->status);

        $this->cancel($this->sales, ['direct' => 0, 'reason' => 'Khách hủy'])->assertSessionHas('success');
        $this->assertSame('approved', $this->sale->fresh()->status);
        $this->actingAs($this->director)->post(route('sales.cancel-request.approve', $this->sale->cancelRequests()->first()), ['review_note' => 'OK'])->assertSessionHas('success');
        $this->assertSame('cancelled', $this->sale->fresh()->status);
    }

    public function test_paid_or_received_orders_cannot_be_cancelled_directly(): void
    {
        $this->po->update(['status' => 'received']);
        $this->cancel($this->director, ['direct' => 1, 'reason' => 'Hủy'])->assertSessionHas('error');
        $this->po->update(['status' => 'approved']);
        $this->sale->update(['paid_amount' => 100]);
        $this->cancel($this->director, ['direct' => 1, 'reason' => 'Hủy'])->assertSessionHas('error');
        $this->assertSame('approved', $this->sale->fresh()->status);
    }

    public function test_cancelled_order_is_not_revived_by_approving_pnl_reopen(): void
    {
        $reopen = \App\Models\PnlReopenRequest::create(['sale_id' => $this->sale->id, 'requested_by' => $this->sales->id, 'reason' => 'Bổ sung', 'status' => 'pending']);
        $this->cancel($this->sales, ['reason' => 'Khách hủy'])->assertSessionHas('success');
        $this->actingAs($this->director)->post(route('sales.cancel-request.approve', $this->sale->cancelRequests()->first()))->assertSessionHas('success');

        // Hủy đơn thì yêu cầu mở lại P&L đang chờ tự đóng
        $this->assertSame('rejected', $reopen->fresh()->status);

        // Dữ liệu cũ còn yêu cầu chờ trên đơn đã hủy: không duyệt được, không hiện trên trang
        $reopen->update(['status' => 'pending']);
        $this->get(route('sales.show', $this->sale))->assertOk()->assertDontSee('Cần bạn duyệt:')->assertDontSee('Duyệt mở lại');
        $this->post(route('sales.pnl-reopen.approve', $reopen))->assertSessionHas('error');
        foreach (['sales.approvePnL', 'sales.rejectPnL', 'sales.requestRevisionPnL'] as $name) {
            $this->post(route($name, $this->sale), ['comment' => 'thử lại'])->assertSessionHas('error');
        }
        $this->assertSame(['cancelled', 'approved'], [$this->sale->fresh()->status, $this->sale->fresh()->pl_status]);

        // Các luồng khác (PO Team trả về, Hold PO...) cũng không đổi được đơn đã hủy
        $this->sale->fresh()->update(['pl_status' => 'need_revision', 'status' => 'pending', 'note' => 'ghi chú']);
        $this->assertSame(['cancelled', 'approved', 'ghi chú'], [$this->sale->fresh()->status, $this->sale->fresh()->pl_status, $this->sale->fresh()->note]);
    }
}
