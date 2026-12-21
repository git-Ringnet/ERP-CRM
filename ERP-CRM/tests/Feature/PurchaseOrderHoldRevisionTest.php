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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** PO "Chờ duyệt" / "Đã đặt" có A, B, C mỗi loại 10; Hold trả về Sales sửa rồi duyệt lại. */
class PurchaseOrderHoldRevisionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Supplier $supplier;
    private Customer $customer;
    private Sale $sale;
    private SaleOrderRequest $sor;
    private PurchaseOrder $po;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        Storage::fake('public');

        $this->user = User::factory()->create();
        $role = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $this->user->roles()->attach($role->id);
        $this->actingAs($this->user);

        $this->supplier = Supplier::create(['code' => 'S1', 'name' => 'Sup', 'email' => 's@example.com', 'phone' => '0900000000']);
        $this->customer = Customer::create(['code' => 'C1', 'name' => 'Cus', 'email' => 'c@example.com', 'phone' => '0900000001', 'type' => 'normal', 'tax_code' => '0101']);
        $this->po = PurchaseOrder::create([
            'code' => 'PO1', 'supplier_id' => $this->supplier->id, 'order_date' => '2026-12-01',
            'status' => 'pending_approval', 'created_by' => $this->user->id,
        ]);
        [$this->sale, $this->sor] = $this->makeSale('1', ['A' => 10, 'B' => 10, 'C' => 10]);
    }

    private function makeSale(string $no, array $parts): array
    {
        $sale = Sale::create([
            'code' => "SO-{$no}", 'type' => 'project', 'customer_id' => $this->customer->id, 'customer_name' => 'Cus', 'date' => '2026-12-01',
            'user_id' => $this->user->id, 'status' => 'approved', 'pl_status' => 'approved', 'total' => 1000,
        ]);
        $sor = SaleOrderRequest::create(['code' => "SOR{$no}", 'sale_id' => $sale->id, 'created_by' => $this->user->id, 'status' => 'completed']);
        foreach ($parts as $name => $quantity) {
            $saleItem = $sale->items()->create(['product_name' => $name, 'quantity' => $quantity, 'price' => 10, 'total' => 100, 'usd_price' => 100, 'discount_rate' => 10]);
            $item = $sor->items()->create(['part_number' => $name, 'quantity' => $quantity, 'vendor_id' => $this->supplier->id, 'sale_item_id' => $saleItem->id]);
            $this->po->items()->create([
                'product_name' => $name, 'quantity' => $quantity, 'ordered_quantity' => $quantity, 'unit' => 'Cái',
                'warehouse_unit_price' => 100, 'discount_percent' => 10, 'unit_price' => 90, 'total' => 90 * $quantity,
                'sale_order_request_item_id' => $item->id,
            ]);
        }

        return [$sale, $sor];
    }

    private function hold(array $requestIds, string $target = 'order_request')
    {
        return $this->post(route('purchase-orders.toggle-hold', $this->po), [
            'hold_reason' => 'Sai BOM', 'hold_target' => $target, 'request_ids' => $requestIds,
        ]);
    }

    /** Sales gửi lại yêu cầu với danh sách [mã => SL] hoặc [mã, SL, vendor_id]. */
    private function salesResubmits(array $quantities, array $vendors = [])
    {
        $saleItems = $this->sale->items()->pluck('id', 'product_name');

        return $this->put(route('sales.order-request.update', [$this->sale->id, $this->sor]), [
            'order_request_items' => collect($quantities)->map(fn ($quantity, $name) => [
                'vendor_id' => $vendors[$name] ?? $this->supplier->id, 'type' => 'HW', 'needs_cq' => 1, 'part_number' => $name,
                'quantity' => $quantity, 'sale_item_id' => $saleItems[$name] ?? null, 'si_name' => 'SI', 'pos_id' => 'New Partner',
                'eu_name' => 'EU', 'mst' => '0101',
            ])->values()->all(),
            'order_request_files' => [UploadedFile::fake()->create('bom.pdf', 10)],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    private function approveRequest(?Sale $sale = null, ?SaleOrderRequest $sor = null)
    {
        return $this->post(route('sales.order-request.admin-approve', [$sale ?? $this->sale, $sor ?? $this->sor]))
            ->assertSessionHas('success');
    }

    private function poLines(): array
    {
        return $this->po->items()->orderBy('id')->pluck('quantity', 'product_name')->map(fn ($q) => (int) $q)->all();
    }

    public function test_hold_keeps_po_and_returns_request_to_sales(): void
    {
        $this->hold([$this->sor->id])->assertSessionHas('success');

        $po = $this->po->fresh();
        $this->assertTrue($po->is_hold);
        $this->assertSame(['PO1', 'pending_approval'], [$po->code, $po->status]);
        $this->assertSame('need_info', $this->sor->fresh()->status);
        $this->assertSame('approved', $this->sale->fresh()->pl_status);
        $this->assertSame('waiting_po_order', Sale::find($this->sale->id)->dashboard_status);

        // Không duyệt / từ chối / gỡ tay / trả Gom đơn được khi đang chờ Sales
        foreach (['approve', 'reject', 'toggle-hold', 'return-to-needs-ordering'] as $action) {
            $this->post(route("purchase-orders.{$action}", $this->po))->assertSessionHas('error');
        }
        $this->assertSame(['pending_approval', true], [$this->po->fresh()->status, $this->po->fresh()->is_hold]);

        // Tính lại trạng thái không được đẩy yêu cầu khỏi "Thiếu thông tin" dù hàng còn trên PO
        $this->sor->fresh()->checkAndUpdateStatus();
        $this->assertSame('need_info', $this->sor->fresh()->status);
    }

    public function test_hold_for_pnl_reopens_pnl(): void
    {
        $this->hold([$this->sor->id], 'pnl')->assertSessionHas('success');

        $this->assertSame(['need_revision', 'pending'], [$this->sale->fresh()->pl_status, $this->sale->fresh()->status]);
        $this->assertSame('need_info', $this->sor->fresh()->status);
    }

    public function test_reason_and_request_are_required(): void
    {
        $this->post(route('purchase-orders.toggle-hold', $this->po))->assertSessionHasErrors(['hold_reason', 'hold_target', 'request_ids']);
        $this->hold([999999])->assertSessionHasErrors('request_ids.0');
        $this->assertFalse($this->po->fresh()->is_hold);
    }

    public function test_sales_changes_go_into_held_po_and_hold_is_released(): void
    {
        $this->hold([$this->sor->id]);
        $this->salesResubmits(['A' => 10, 'B' => 4, 'D' => 3]);
        $this->assertTrue($this->po->fresh()->is_hold);

        $this->approveRequest();

        $po = $this->po->fresh();
        $this->assertFalse($po->is_hold);
        $this->assertFalse($po->awaiting_revision);
        $this->assertNull($po->revision_snapshot);
        $this->assertSame(['PO1', 'pending_approval'], [$po->code, $po->status]);
        $this->assertSame(['A' => 10, 'B' => 4, 'D' => 3], $this->poLines());
        $this->assertSame('completed', $this->sor->fresh()->status);
        $this->assertEqualsWithDelta(90 * 14, (float) $po->subtotal, 0.01);
        $this->assertTrue(Notification::where('user_id', $this->user->id)->where('title', 'like', 'PO đã gỡ Hold%')->exists());

        $this->post(route('purchase-orders.approve', $this->po))->assertSessionHas('success');
        $this->assertSame('approved', $this->po->fresh()->status);
    }

    public function test_new_product_of_other_vendor_stays_in_needs_ordering(): void
    {
        $other = Supplier::create(['code' => 'S2', 'name' => 'Other', 'email' => 'o@example.com', 'phone' => '0900000002']);
        $this->hold([$this->sor->id]);
        $this->salesResubmits(['A' => 10, 'B' => 10, 'C' => 10, 'X' => 1], ['X' => $other->id]);
        $this->approveRequest();

        $this->assertSame(['A' => 10, 'B' => 10, 'C' => 10], $this->poLines());
        $this->assertFalse($this->po->fresh()->is_hold);
        $this->assertSame('processing', $this->sor->fresh()->status);
    }

    public function test_new_product_joins_po_ordered_through_distributor(): void
    {
        $distributor = Supplier::create(['code' => 'S3', 'name' => 'VIETNET', 'email' => 'v@example.com', 'phone' => '0900000003']);
        $this->po->update(['supplier_id' => $distributor->id]);
        $this->hold([$this->sor->id]);
        $this->salesResubmits(['A' => 10, 'B' => 10, 'C' => 10, 'D' => 3]);
        $this->approveRequest();

        $this->assertSame(['A' => 10, 'B' => 10, 'C' => 10, 'D' => 3], $this->poLines());
    }

    public function test_part_left_in_needs_ordering_before_hold_is_not_pulled_in(): void
    {
        $this->po->items()->where('product_name', 'B')->update(['quantity' => 6, 'ordered_quantity' => 6]);
        $this->hold([$this->sor->id]);
        $this->salesResubmits(['A' => 12, 'B' => 10, 'C' => 10]);
        $this->approveRequest();

        $this->assertSame(['A' => 12, 'B' => 6, 'C' => 10], $this->poLines());
    }

    public function test_price_follows_new_pnl_unless_po_team_changed_it(): void
    {
        $this->po->items()->where('product_name', 'B')->update(['warehouse_unit_price' => 80, 'unit_price' => 72]);
        $this->hold([$this->sor->id], 'pnl');
        $this->sale->items()->update(['usd_price' => 200, 'discount_rate' => 50]);
        $this->sale->fresh()->update(['pl_status' => 'approved', 'status' => 'approved']);
        $this->salesResubmits(['A' => 10, 'B' => 10, 'C' => 10]);
        $this->approveRequest();

        $prices = $this->po->items()->orderBy('id')->pluck('unit_price', 'product_name')->map(fn ($p) => (float) $p)->all();
        $this->assertSame(['A' => 100.0, 'B' => 72.0, 'C' => 100.0], $prices);
    }

    public function test_po_of_two_sales_waits_for_all_returned_requests_only(): void
    {
        [$sale2, $sor2] = $this->makeSale('2', ['E' => 5]);
        [, $sor3] = $this->makeSale('3', ['F' => 5]);
        $this->hold([$this->sor->id, $sor2->id]);
        $this->assertSame('completed', $sor3->fresh()->status);

        $this->salesResubmits(['A' => 10, 'B' => 10]);
        $this->approveRequest();
        $this->assertTrue($this->po->fresh()->is_hold);

        $this->post(route('sales.order-request.resubmit', [$sale2, $sor2]))->assertSessionHas('success');
        $this->approveRequest($sale2, $sor2);
        $this->assertFalse($this->po->fresh()->is_hold);
        $this->assertSame(['A' => 10, 'B' => 10, 'E' => 5, 'F' => 5], $this->poLines());
    }

    public function test_list_filter_and_pages(): void
    {
        $show = $this->get(route('purchase-orders.show', $this->po))->assertOk()->assertSee('id="hold-revision-modal"', false);
        $show->assertDontSee('id="cancel-form"', false);
        $this->get(route('purchase-orders.index', ['status' => 'pending_approval']))->assertOk()->assertViewHas('orders', fn ($o) => $o->total() === 1);

        $this->hold([$this->sor->id]);

        $this->get(route('purchase-orders.show', $this->po))->assertOk()->assertSee('Đang chờ Sales sửa: SOR1 (SO-1)')
            ->assertDontSee('id="hold-form"', false)->assertDontSee('id="approve-form"', false);
        $this->get(route('purchase-orders.index', ['status' => 'pending_approval']))->assertOk()->assertViewHas('orders', fn ($o) => $o->total() === 0);
        $this->get(route('purchase-orders.index', ['status' => 'hold']))->assertOk()->assertViewHas('orders', fn ($o) => $o->total() === 1);
    }

    public function test_ordered_po_can_be_paused_without_returning_to_sales(): void
    {
        $this->po->update(['status' => 'approved']);
        $this->post(route('purchase-orders.toggle-hold', $this->po), ['hold_target' => 'pause'])->assertSessionHasErrors('hold_reason');
        $this->post(route('purchase-orders.toggle-hold', $this->po), ['hold_reason' => 'x', 'hold_target' => 'pause'])->assertSessionHas('success');
        $this->assertTrue($this->po->fresh()->is_hold);
        $this->assertSame('approved', $this->po->fresh()->status);
        $this->assertSame('completed', $this->sor->fresh()->status);

        $this->post(route('purchase-orders.toggle-hold', $this->po))->assertSessionHas('success');
        $this->assertFalse($this->po->fresh()->is_hold);
    }

    /** Case gốc của PO Team: đã có số PO với hãng rồi mới phát hiện SO sai BOM. */
    public function test_ordered_po_with_vendor_number_returns_to_sales_and_keeps_code(): void
    {
        $this->post(route('purchase-orders.approve', $this->po))->assertSessionHas('success');
        $this->assertSame('ordered', Sale::find($this->sale->id)->dashboard_status);

        // PO "Đã đặt": có cả Hold trả về Sales lẫn Hủy
        $this->get(route('purchase-orders.show', $this->po))->assertOk()
            ->assertSee('id="hold-revision-modal"', false)->assertSee('value="pause"', false)->assertSee('id="cancel-form"', false);
        $this->get(route('purchase-orders.index'))->assertOk()->assertSee('Hold, trả về Sales chỉnh sửa');

        $this->hold([$this->sor->id], 'pnl')->assertSessionHas('success');
        $po = $this->po->fresh();
        $this->assertSame(['PO1', 'pending_approval', true, null], [$po->code, $po->status, $po->is_hold, $po->approved_at]);
        $this->assertSame(['need_info', 'need_revision'], [$this->sor->fresh()->status, $this->sale->fresh()->pl_status]);
        $this->assertTrue(Notification::where('user_id', $this->user->id)->where('message', 'like', '%PO1%Sai BOM%')->exists());
        $this->get(route('purchase-orders.show', $po))->assertOk()->assertSee('đã đặt với hãng trước khi Hold')->assertDontSee('id="ship-form"', false);
        $this->postJson(route('purchase-orders.items.update-status', $po->items()->first()), ['status' => 'received'])->assertStatus(422);

        $this->sale->fresh()->update(['pl_status' => 'approved', 'status' => 'approved']);
        $this->assertSame('waiting_po_order', Sale::find($this->sale->id)->dashboard_status);
        $this->salesResubmits(['A' => 10, 'B' => 4, 'D' => 3]);
        $this->approveRequest();

        $po = $this->po->fresh();
        $this->assertSame(['PO1', 'pending_approval', false], [$po->code, $po->status, $po->is_hold]);
        $this->assertSame(['A' => 10, 'B' => 4, 'D' => 3], $this->poLines());
        $this->assertSame(1, PurchaseOrder::count());
        $this->assertTrue(Notification::where('title', 'like', 'PO đã gỡ Hold%')->where('message', 'like', '%báo hãng nội dung mới%')->exists());
        $this->get(route('purchase-orders.index', ['status' => 'pending_approval']))->assertViewHas('orders', fn ($o) => $o->total() === 1);

        $this->post(route('purchase-orders.approve', $po))->assertSessionHas('success');
        $po->refresh();
        $this->assertSame(['PO1', 'approved', null], [$po->code, $po->status, $po->revision_previous_status]);
    }

    public function test_ordered_po_with_goods_moving_is_not_returned_to_sales(): void
    {
        $this->po->update(['status' => 'approved']);
        $this->po->items()->first()->update(['status' => 'shipping']);
        $this->hold([$this->sor->id])->assertSessionHas('success');

        $this->assertSame(['approved', true], [$this->po->fresh()->status, $this->po->fresh()->is_hold]);
        $this->assertSame('completed', $this->sor->fresh()->status);
    }

    public function test_held_ordered_po_cannot_move_to_shipping_until_released(): void
    {
        $this->po->update(['status' => 'approved', 'is_hold' => true, 'hold_reason' => 'x']);
        $item = $this->po->items()->first();

        $this->get(route('purchase-orders.show', $this->po))->assertOk()
            ->assertSee('Gỡ Hold')->assertDontSee('Chuyển sang Đang về');
        $this->post(route('purchase-orders.ship', $this->po))->assertSessionHas('error');
        foreach (['shipping', 'received'] as $status) {
            $this->postJson(route('purchase-orders.items.update-status', $item), ['status' => $status])->assertStatus(422);
        }
        $this->assertSame('approved', $this->po->fresh()->status);
        $this->assertSame('ordered', $item->fresh()->status);

        $this->post(route('purchase-orders.toggle-hold', $this->po))->assertSessionHas('success');
        $this->post(route('purchase-orders.ship', $this->po))->assertSessionHas('success');
        $this->assertSame('shipping', $this->po->fresh()->status);
    }

    public function test_no_new_hold_once_goods_are_on_the_way_but_old_hold_can_be_released(): void
    {
        foreach (['shipping', 'partial_received'] as $status) {
            $this->po->forceFill(['status' => $status, 'is_hold' => false])->save();
            $this->get(route('purchase-orders.show', $this->po))->assertOk()->assertDontSee('id="hold-form"', false);
            $this->get(route('purchase-orders.index'))->assertOk()->assertDontSee('hold-form-' . $this->po->id, false);
            $this->post(route('purchase-orders.toggle-hold', $this->po), ['hold_reason' => 'x'])->assertSessionHas('error');
            $this->assertFalse((bool) $this->po->fresh()->is_hold);

            $this->po->forceFill(['is_hold' => true, 'hold_reason' => 'cũ'])->save();
            $this->get(route('purchase-orders.show', $this->po))->assertOk()->assertSee('Gỡ Hold');
            $this->post(route('purchase-orders.toggle-hold', $this->po))->assertSessionHas('success');
            $this->assertFalse((bool) $this->po->fresh()->is_hold);
            $this->po->refresh();
        }
    }
}
