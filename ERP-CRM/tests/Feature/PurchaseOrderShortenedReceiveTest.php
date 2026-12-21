<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleOrderRequest;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** SO cần A, B, C mỗi loại 10; trên PO giữ A, giảm B còn 4, xóa C. */
class PurchaseOrderShortenedReceiveTest extends TestCase
{
    use RefreshDatabase;

    private Sale $sale;
    private PurchaseOrder $po;
    private array $requestItems = [];
    private array $poItems = [];

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $user = User::factory()->create();
        $this->actingAs($user);

        $supplier = Supplier::create(['code' => 'S1', 'name' => 'Sup', 'email' => 's@example.com', 'phone' => '0900000000']);
        $customer = Customer::create(['code' => 'C1', 'name' => 'Cus', 'email' => 'c@example.com', 'phone' => '0900000001', 'type' => 'normal', 'tax_code' => '0101']);
        $this->sale = Sale::create([
            'code' => 'SO-1', 'type' => 'project', 'customer_id' => $customer->id, 'customer_name' => 'Cus', 'date' => '2026-12-01',
            'user_id' => $user->id, 'status' => 'approved', 'pl_status' => 'approved', 'total' => 1000,
        ]);
        $request = SaleOrderRequest::create(['code' => 'SOR1', 'sale_id' => $this->sale->id, 'created_by' => $user->id, 'status' => 'completed']);
        $this->po = PurchaseOrder::create([
            'code' => 'PO1', 'supplier_id' => $supplier->id, 'order_date' => '2026-12-01', 'status' => 'approved', 'sale_id' => $this->sale->id,
        ]);
        foreach (['A', 'B', 'C'] as $name) {
            $this->sale->items()->create(['product_name' => $name, 'quantity' => 10, 'price' => 10, 'total' => 100]);
            $this->requestItems[$name] = $request->items()->create(['part_number' => $name, 'quantity' => 10, 'vendor_id' => $supplier->id]);
            $this->poItems[$name] = $this->po->items()->create([
                'product_name' => $name, 'quantity' => 10, 'ordered_quantity' => 10, 'unit' => 'Cái', 'unit_price' => 1, 'total' => 10,
                'sale_order_request_item_id' => $this->requestItems[$name]->id,
            ]);
        }
    }

    private function savePo(array $quantities)
    {
        return $this->put(route('purchase-orders.update', $this->po), [
            'code' => 'PO1', 'order_date' => '2026-12-01', 'sale_id' => $this->sale->id,
            'items' => collect($quantities)->map(fn ($qty, $name) => [
                'id' => $this->poItems[$name]->id, 'product_name' => $name, 'quantity' => $qty, 'unit_price' => 1,
                'sale_order_request_item_id' => $this->requestItems[$name]->id,
            ])->values()->all(),
        ])->assertSessionHas('success');
    }

    private function arrivalTitles(): array
    {
        return Notification::where('type', 'po_update')->orderBy('id')->pluck('title')->all();
    }

    public function test_sale_is_not_fully_received_when_po_was_shortened(): void
    {
        $this->savePo(['A' => 10, 'B' => 4]);
        $this->post(route('purchase-orders.receive-all', $this->po));

        $this->assertSame('received', $this->po->fresh()->status);
        $this->assertFalse(Sale::find($this->sale->id)->isFullyReceived());
        $this->assertSame(['Hàng đã về - một phần'], $this->arrivalTitles());
        $this->patch(route('sales.updateStatus', $this->sale), ['status' => 'shipping'])
            ->assertSessionHas('error', 'Hàng chưa về đủ theo yêu cầu đặt hàng. Không thể thực hiện giao hàng.');
    }

    public function test_full_receipt_still_counts_as_fully_received(): void
    {
        $this->post(route('purchase-orders.receive-all', $this->po));

        $this->assertTrue(Sale::find($this->sale->id)->isFullyReceived());
        $this->assertSame(['Hàng đã về - đủ hàng'], $this->arrivalTitles());
    }

    public function test_partially_received_po_becomes_received_when_rest_is_removed(): void
    {
        $this->post(route('purchase-orders.receive', $this->po), ['items' => [$this->poItems['A']->id => 10, $this->poItems['B']->id => 4]]);
        $this->assertSame('partial_received', $this->po->fresh()->status);

        $this->savePo(['A' => 10, 'B' => 10]);
        $this->assertSame('partial_received', $this->po->fresh()->status);

        $this->savePo(['A' => 10, 'B' => 4]);
        $this->assertSame('received', $this->po->fresh()->status);
        $this->assertFalse(Sale::find($this->sale->id)->isFullyReceived());
    }

    public function test_cancelling_last_unreceived_item_completes_po(): void
    {
        $this->post(route('purchase-orders.receive', $this->po), ['items' => [$this->poItems['A']->id => 10, $this->poItems['B']->id => 10]]);
        $controller = app(\App\Http\Controllers\PurchaseOrderController::class);
        $response = $controller->updateItemStatus(request()->merge(['status' => 'cancelled']), $this->poItems['C']->fresh());

        $this->assertSame('received', $response->getData()->po_status_updated);
        $this->assertSame('received', $this->po->fresh()->status);
    }

    public function test_list_command_finds_edit_from_access_log_and_changes_nothing(): void
    {
        DB::table('purchase_order_items')->update(['created_at' => '2026-12-10 08:00:00', 'updated_at' => '2026-12-10 08:00:00']);
        // B được ghi lại trong lần lưu -> chắc chắn còn trên form
        DB::table('purchase_order_items')->where('id', $this->poItems['B']->id)->update(['updated_at' => '2026-12-18 09:00:00']);
        ActivityLog::query()->delete();
        $before = DB::table('purchase_order_items')->get()->toJson() . DB::table('purchase_orders')->get()->toJson();

        $at = \Carbon\Carbon::parse('2026-12-18 09:00:00', config('app.timezone'))->format('d/M/Y:H:i:s O');
        $log = tempnam(sys_get_temp_dir(), 'acc');
        file_put_contents($log, "1.1.1.1 - - [{$at}] \"POST /purchase-orders/{$this->po->id} HTTP/1.1\" 302 500\n"
            . "1.1.1.1 - - [{$at}] \"POST /purchase-orders/{$this->po->id}/receive HTTP/1.1\" 302 500\n");
        try {
            $range = ['--since' => '2026-12-17', '--until' => '2026-12-19'];
            Artisan::call('purchase-orders:list-undeleted-items', $range);
            $this->assertStringContainsString('SÓT', Artisan::output());

            Artisan::call('purchase-orders:list-undeleted-items', $range + ['--access-log' => [$log]]);
            $output = Artisan::output();
        } finally {
            @unlink($log);
        }

        $this->assertStringContainsString('1 PO cần kiểm tra', $output);
        $this->assertSame(2, substr_count($output, 'Không rõ có bị bấm xóa không'), $output);
        $this->assertSame($before, DB::table('purchase_order_items')->get()->toJson() . DB::table('purchase_orders')->get()->toJson());
    }
}
