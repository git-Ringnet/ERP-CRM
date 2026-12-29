<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\ExchangeRatePeriod;
use App\Models\Import;
use App\Models\ImportItem;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleOrderRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Hãng mua trong nước: PO mới tự lấy VND, giá P&L quy ra VND. PO cũ lưu nhầm USD: sửa được loại tiền và giá
 * mua kể cả khi đã nhận hàng.
 */
class PurchaseOrderVndSupplierTest extends TestCase
{
    use RefreshDatabase;

    private Currency $usd;
    private Supplier $vietnet;
    private Supplier $fortinet;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        (new \ReflectionProperty(PurchaseOrder::class, 'usdCurrencyCache'))->setValue(null, null);
        Currency::firstOrCreate(['code' => 'VND'], ['name' => 'Dong', 'name_vi' => 'Đồng', 'symbol' => '₫', 'is_base' => true, 'is_active' => true]);
        $this->usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'name_vi' => 'Đô la Mỹ', 'symbol' => '$', 'is_base' => false, 'is_active' => true]);
        $this->vietnet = Supplier::create(['code' => 'VN', 'name' => 'VIETNET', 'email' => 'v@example.com', 'phone' => '0900000000', 'po_currency' => 'VND']);
        $this->fortinet = Supplier::create(['code' => 'FN', 'name' => 'Fortinet', 'email' => 'f@example.com', 'phone' => '0900000001']);
        ExchangeRatePeriod::create(['currency_id' => $this->usd->id, 'rate' => 26000, 'start_date' => now()->subYear()->toDateString(), 'end_date' => now()->addYear()->toDateString()]);

        Gate::before(fn ($user) => $user->is($this->user) ? true : null);
        $this->user = User::factory()->create();
        $this->user->roles()->attach(Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin'])->id);
        $this->actingAs($this->user);
    }

    /** Yêu cầu đặt hàng: A giá USD trên P&L (tỷ giá 25.000), B giá đã là VND (tỷ giá 1) */
    private function requestItems(Supplier $vendor): array
    {
        $customer = Customer::firstOrCreate(['tax_code' => '0101'], ['code' => 'C1', 'name' => 'Cus', 'email' => 'c@example.com', 'phone' => '0900000002', 'type' => 'normal']);
        $sale = Sale::create([
            'code' => 'SO-' . $vendor->code, 'type' => 'project', 'customer_id' => $customer->id, 'customer_name' => 'Cus', 'date' => now()->toDateString(),
            'user_id' => $this->user->id, 'status' => 'approved', 'pl_status' => 'approved', 'total' => 1000,
        ]);
        $sor = SaleOrderRequest::create(['code' => 'SOR-' . $vendor->code, 'sale_id' => $sale->id, 'created_by' => $this->user->id, 'status' => 'approved']);
        $items = [];
        foreach (['A' => [100.5, 25000], 'B' => [600000, 1]] as $name => [$price, $rate]) {
            $saleItem = $sale->items()->create(['product_name' => $name, 'quantity' => 2, 'price' => 10, 'total' => 20, 'usd_price' => $price, 'exchange_rate' => $rate, 'discount_rate' => 10]);
            $items[] = $sor->items()->create(['part_number' => $name, 'quantity' => 2, 'vendor_id' => $vendor->id, 'sale_item_id' => $saleItem->id]);
        }

        return $items;
    }

    private function gather(string $route, Supplier $vendor, array $items): PurchaseOrder
    {
        $this->post(route($route), [
            'vendor_id' => $vendor->id, 'cpq_number' => 'CPQ', 'note' => '', 'currency_id' => $this->usd->id, 'exchange_rate' => 25000,
            'items' => array_map(fn ($item) => ['pr_item_id' => $item->id, 'quantity' => 1], $items),
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return PurchaseOrder::with('items')->latest('id')->firstOrFail();
    }

    public function test_migration_marks_the_confirmed_suppliers_as_vnd(): void
    {
        $names = ['TP-Link' => 'VND', 'Other' => 'VND', 'Bitdefender' => 'VND', 'Zyxel Network' => null];
        foreach (array_keys($names) as $i => $name) {
            Supplier::create(['code' => "M{$i}", 'name' => $name, 'email' => 'm@example.com', 'phone' => '09']);
        }
        (require database_path('migrations/2026_12_29_100000_add_po_currency_to_suppliers.php'))->up();
        foreach ($names as $name => $currency) {
            $this->assertSame($currency, Supplier::where('name', $name)->value('po_currency'), $name);
        }
        $this->assertNull($this->fortinet->fresh()->po_currency);
    }

    public function test_gathering_creates_po_in_the_currency_of_the_supplier(): void
    {
        $items = $this->requestItems($this->vietnet);
        foreach (['purchase-orders.store-draft-from-pr', 'purchase-orders.store-from-pr'] as $route) {
            $po = $this->gather($route, $this->vietnet, $items);
            $this->assertSame('VND', $po->price_currency, $route);
            $this->assertEquals([2512500, 600000], $po->items->pluck('warehouse_unit_price')->map(fn ($v) => (float) $v)->all());
            $this->assertEquals([2261250, 540000], $po->items->pluck('unit_price')->map(fn ($v) => (float) $v)->all());
            $this->assertEquals(2801250, (float) $po->total);
            $this->assertNull($po->total_foreign);
            $this->assertEquals(26000, (float) $po->usd_rate);
        }

        $usdPo = $this->gather('purchase-orders.store-draft-from-pr', $this->fortinet, [$this->requestItems($this->fortinet)[0]]);
        $this->assertSame('USD', $usdPo->price_currency);
        $this->assertEquals(90.45, (float) $usdPo->total_foreign);

        $this->get(route('purchase-requests.needs-ordering', ['tab' => 'drafts']))->assertOk()->assertSee('2,801,250đ')->assertSee('$90.45');
    }

    public function test_drafts_in_different_currencies_cannot_be_merged(): void
    {
        [$a, $b] = $this->requestItems($this->vietnet);
        $vnd = $this->gather('purchase-orders.store-draft-from-pr', $this->vietnet, [$a]);
        $this->vietnet->update(['po_currency' => 'USD']);
        $usd = $this->gather('purchase-orders.store-draft-from-pr', $this->vietnet, [$b]);

        $this->post(route('purchase-orders.draft.merge'), ['draft_ids' => [$vnd->id, $usd->id]])->assertSessionHas('error');
        $this->assertSame(2, PurchaseOrder::where('status', 'draft')->count());
    }

    private function receivedPo(): PurchaseOrder
    {
        $po = PurchaseOrder::create([
            'code' => 'PO-OLD', 'supplier_id' => $this->vietnet->id, 'order_date' => now()->toDateString(), 'status' => 'received', 'actual_delivery' => now(), 'created_by' => $this->user->id,
            'currency_id' => $this->usd->id, 'price_currency' => 'USD', 'exchange_rate' => 25000, 'usd_rate' => 25000,
        ]);
        $po->items()->create(['product_name' => 'LIC', 'quantity' => 2, 'ordered_quantity' => 2, 'received_quantity' => 2, 'status' => 'received', 'unit' => 'Cái',
            'warehouse_unit_price' => 1000, 'discount_percent' => 40, 'unit_price' => 600, 'total' => 1200, 'vat_percent' => 10]);
        $po->load('items')->calculateTotals();
        $po->updateDebt();
        $po->save();

        return $po;
    }

    public function test_received_po_can_be_corrected_to_vnd_with_real_prices(): void
    {
        $po = $this->receivedPo();
        $item = $po->items->first();
        $warehouse = Warehouse::create(['code' => 'WH', 'name' => 'Kho', 'type' => 'physical', 'status' => 'active']);
        $import = Import::create(['code' => 'PO-OLD', 'warehouse_id' => $warehouse->id, 'supplier_id' => $this->vietnet->id, 'date' => now(), 'employee_id' => $this->user->id,
            'reference_type' => 'purchase_order', 'reference_id' => $po->id, 'status' => 'completed', 'total_qty' => 2]);
        $product = \App\Models\Product::create(['code' => 'LIC', 'name' => 'LIC', 'unit' => 'Cái']);
        $line = ImportItem::create(['import_id' => $import->id, 'product_id' => $product->id, 'quantity' => 2, 'cost' => 15000000, 'comments' => "[POItem:{$item->id}] Hàng về"]);

        $this->get(route('purchase-orders.show', $po))->assertOk()->assertSee('Sửa loại tiền');
        $this->post(route('purchase-orders.correct-prices', $po), [
            'price_currency' => 'VND', 'shipping_cost' => 50000, 'other_cost' => 0,
            // Giá list USD còn sót lại thấp hơn giá mua: lấy bằng giá mua
            'items' => [$item->id => ['warehouse_unit_price' => 1000, 'unit_price' => 14000000]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('purchase-orders.show', $po));

        $po->refresh();
        $item->refresh();
        $this->assertTrue($po->isVndPriced());
        $this->assertSame('received', $po->status);
        $this->assertEquals(28050000, (float) $po->total);
        $this->assertEquals(28050000, (float) $po->debt_amount);
        $this->assertEquals(2800000, (float) $po->vat_amount);
        $this->assertNull($po->total_foreign);
        $this->assertEquals(25000, (float) $po->usd_rate);
        $this->assertEquals([14000000, 0, 2], [(float) $item->warehouse_unit_price, (float) $item->discount_percent, (float) $item->received_quantity]);
        $this->assertEquals(14000000, (float) $line->fresh()->cost);

        $log = ActivityLog::where('action', 'price_corrected')->firstOrFail();
        $this->assertSame('USD', $log->properties['old']['price_currency']);
        $this->assertEquals(600, $log->properties['old']['items'][$item->id]['unit_price']);

        // Sửa ngược lại USD
        $this->post(route('purchase-orders.correct-prices', $po), ['price_currency' => 'USD', 'shipping_cost' => 0, 'items' => [$item->id => ['warehouse_unit_price' => 1000, 'unit_price' => 600]]]);
        $po->refresh();
        $this->assertEquals(1200, (float) $po->total_foreign);
        $this->assertEquals(30000000, (float) $po->total);
        $this->assertEquals(40, (float) $item->fresh()->discount_percent);
        $this->assertEquals(15000000, (float) $line->fresh()->cost);
    }

    public function test_price_correction_needs_permission_and_a_live_po(): void
    {
        $po = $this->receivedPo();
        $data = ['price_currency' => 'VND', 'items' => [$po->items->first()->id => ['unit_price' => 1]]];

        $this->actingAs(User::factory()->create())->post(route('purchase-orders.correct-prices', $po), $data)->assertForbidden();

        $po->update(['status' => 'cancelled']);
        $this->actingAs($this->user)->post(route('purchase-orders.correct-prices', $po), $data)->assertSessionHas('error');
        $this->assertSame('USD', $po->fresh()->price_currency);
    }

    public function test_supplier_form_saves_po_currency_and_create_form_knows_it(): void
    {
        $this->put(route('suppliers.update', $this->fortinet), ['code' => 'FN', 'name' => 'Fortinet', 'email' => 'f@example.com', 'phone' => '0900000001', 'po_currency' => 'VND'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($this->fortinet->fresh()->buysInVnd());
        $this->get(route('purchase-orders.create'))->assertOk()->assertSee('vndSupplierIds', false);
    }
}
