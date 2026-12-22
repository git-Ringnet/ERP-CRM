<?php

namespace Tests\Feature;

use App\Exports\InventoryExport;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Import;
use App\Models\Product;
use App\Models\ProductItem;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleOrderRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class InventoryIndexTest extends TestCase
{
    use RefreshDatabase;

    private array $warehouses = [];

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $this->actingAs(User::factory()->create());
        foreach (['WH_PROJECT', 'WH_RUNRATE', 'WH_LICENSE', 'WH_WARRANTY'] as $code) {
            $this->warehouses[$code] = Warehouse::firstOrCreate(['code' => $code], ['name' => $code, 'type' => 'physical', 'status' => 'active'])->id;
        }
    }

    private function item(string $warehouse, Product $product, string $sku, array $extra = []): ProductItem
    {
        return ProductItem::create($extra + [
            'product_id' => $product->id, 'warehouse_id' => $this->warehouses[$warehouse], 'sku' => $sku,
            'quantity' => 1, 'status' => ProductItem::STATUS_IN_STOCK, 'cost_usd' => 10,
        ]);
    }

    public function test_tabs_group_by_po_and_paginate_without_duplicates(): void
    {
        $codes = [];
        for ($i = 1; $i <= 25; $i++) {
            $product = Product::factory()->create(['code' => sprintf('LIC-%03d', $i)]);
            $codes[] = $product->code;
            // Cùng Số PO (khác hoa thường) gom một dòng; dòng không có PO lẫn phiếu nhập vẫn hiện
            $this->item('WH_LICENSE', $product, "SN-{$i}-A", $i > 1 ? ['po_code' => 'PO-x'] : []);
            $this->item('WH_LICENSE', $product, "SN-{$i}-B", $i > 1 ? ['po_code' => 'po-X'] : []);
        }
        DB::table('product_items')->update(['updated_at' => '2026-12-01 00:00:00']);

        $seen = [];
        foreach ([1 => 20, 2 => 5] as $page => $count) {
            $response = $this->get(route('inventory.index', ['tab' => 'license', 'page_license' => $page]))->assertOk();
            $items = $response->viewData('licenseItems');
            $this->assertCount($count, $items);
            $this->assertSame(25, $items->total());
            $this->assertTrue($items->every(fn ($item) => (int) $item->quantity === 2));
            $seen = array_merge($seen, $items->map(fn ($item) => $item->product->code)->all());
        }
        sort($seen);
        $this->assertSame($codes, $seen);
        $this->assertSame(['project' => 0, 'runrate' => 0, 'license' => 25, 'rmodel' => 0], $response->viewData('tabCounts'));
        $summary = $response->viewData('filteredSummary');
        $this->assertSame([25, 50, 500.0], [$summary['total_rows'], $summary['total_quantity'], $summary['total_import_usd']]);
    }

    public function test_search_finds_short_and_long_comments_and_switches_tab(): void
    {
        $long = implode('; ', array_map(fn ($i) => "S-SERIAL-{$i}", range(1, 300)));
        $product = Product::factory()->create(['code' => 'LIC-LONG']);
        $this->item('WH_LICENSE', $product, 'A1', ['comments' => $long]);
        $this->item('WH_LICENSE', $product, 'A2', ['comments' => $long]);
        $other = Product::factory()->create(['code' => 'LIC-SHORT']);
        $this->item('WH_LICENSE', $other, 'B1', ['comments' => 'Hàng mượn demo']);

        foreach (['s-serial-299' => 2, 'mượn demo' => 1] as $search => $quantity) {
            $items = $this->get(route('inventory.index', ['tab' => 'license', 'search' => $search]))->assertOk()->viewData('licenseItems');
            $this->assertCount(1, $items);
            $this->assertSame($quantity, (int) $items->first()->quantity);
        }

        // Ghi chú dài thu gọn kèm nút Xem thêm (vẫn có đủ nội dung), ghi chú ngắn hiện nguyên
        $html = $this->get(route('inventory.index', ['tab' => 'license']))->assertOk()->assertSee('S-SERIAL-300')->assertSee('Hàng mượn demo')->getContent();
        $this->assertSame(1, substr_count($html, 'onclick="toggleComment(this)"'));

        $this->get(route('inventory.index', ['tab' => 'project', 'search' => 'S-SERIAL-299', 'auto_switch_tab' => 1]))
            ->assertRedirect(route('inventory.index', ['tab' => 'license', 'search' => 'S-SERIAL-299']));

        foreach (['project', 'runrate', 'license', 'rmodel'] as $tab) {
            $this->get(route('inventory.index', ['tab' => $tab, 'search' => 'khongcogi', 'auto_switch_tab' => 1]))->assertOk();
        }
    }

    public function test_sales_and_project_filters_apply_to_every_view(): void
    {
        $holder = User::factory()->create(['name' => 'Người Giữ']);
        $orderer = User::factory()->create(['name' => 'Trùng Tên', 'employee_code' => 'NV901']);
        $sameName = User::factory()->create(['name' => 'Trùng Tên', 'employee_code' => 'NV902']);
        $noData = User::factory()->create(['name' => 'Không Có Hàng']);
        $supplier = Supplier::create(['code' => 'S1', 'name' => 'Sup', 'email' => 's@example.com', 'phone' => '0900000000']);
        $customer = Customer::create(['code' => 'C1', 'name' => 'Cus', 'email' => 'c@example.com', 'phone' => '0900000001', 'type' => 'normal', 'tax_code' => '0101']);
        $project = Project::create(['code' => 'DA-1', 'name' => 'Dự án có hàng', 'eu_province' => 'Hà Nội']);
        $empty = Project::create(['code' => 'DA-2', 'name' => 'Dự án không hàng', 'eu_province' => 'Hà Nội']);
        $product = Product::factory()->create(['code' => 'RR-1']);

        // Một PO, hai dòng cùng mã hàng cho hai Sales: thẻ [POItem:id] quyết định thiết bị thuộc đơn nào
        $po = PurchaseOrder::create(['code' => 'PO1', 'supplier_id' => $supplier->id, 'order_date' => '2026-12-01', 'status' => 'received', 'created_by' => $holder->id]);
        $import = Import::create(['code' => 'IMP1', 'warehouse_id' => $this->warehouses['WH_RUNRATE'], 'date' => '2026-12-01', 'status' => 'completed',
            'reference_type' => 'purchase_order', 'reference_id' => $po->id, 'supplier_id' => $supplier->id]);
        foreach ([[$orderer, $project], [$sameName, null]] as $i => [$user, $saleProject]) {
            $sale = Sale::create(['code' => "SO-{$i}", 'type' => 'project', 'customer_id' => $customer->id, 'customer_name' => 'Cus', 'date' => '2026-12-01',
                'user_id' => $user->id, 'status' => 'approved', 'pl_status' => 'approved', 'total' => 1000, 'project_id' => $saleProject?->id]);
            $sor = SaleOrderRequest::create(['code' => "SOR{$i}", 'sale_id' => $sale->id, 'created_by' => $user->id, 'status' => 'completed']);
            $line = $sor->items()->create(['part_number' => 'RR-1', 'quantity' => 1, 'vendor_id' => $supplier->id]);
            $poItem = $po->items()->create(['product_id' => $product->id, 'product_name' => 'RR-1', 'quantity' => 1, 'ordered_quantity' => 1, 'unit' => 'Cái',
                'unit_price' => 10, 'total' => 10, 'sale_order_request_item_id' => $line->id]);
            foreach (['WH_RUNRATE', 'WH_LICENSE'] as $warehouse) {
                $this->item($warehouse, $product, "PO-{$i}-{$warehouse}", ['import_id' => $import->id, 'comments' => "[POItem:{$poItem->id}]"]);
            }
        }
        $this->item('WH_RUNRATE', $product, 'HELD', ['borrower' => 'Người Giữ']);

        foreach ([['sales_id' => $orderer->id], ['project_id' => $project->id], ['sales_id' => $holder->id]] as $filter) {
            $model = $this->get(route('inventory.index', $filter))->assertOk()->assertSee('số lượng chỉ tính phần hàng phù hợp');
            $this->assertSame([1], $model->viewData('runrateModelRows')->pluck('total_qty')->all());
            $this->assertSame(1, $model->viewData('tabCounts')['runrate']);

            $byPo = $this->get(route('inventory.index', $filter + ['runrate_view' => 'po']))->assertOk()->viewData('runrateItems');
            $this->assertSame([1], $byPo->map(fn ($item) => (int) $item->quantity)->all());
            $this->assertSame($byPo->pluck('sku')->all(), (new InventoryExport($filter))->collection()->pluck('sku')->all());
        }
        $this->assertSame(1, (new InventoryExport(['po_code' => 'PO1', 'sales_id' => $orderer->id]))->collection()->count());
        $this->assertSame(0, (new InventoryExport(['vendor_id' => $supplier->id + 1]))->collection()->count());

        // Nút Xuất Excel chuyển đủ bộ lọc đang chọn sang file
        Excel::fake();
        $this->get(route('inventory.export', ['tab' => 'license', 'project_id' => $project->id]))->assertOk();
        Excel::assertDownloaded('ton-kho-hang-license-' . date('Y-m-d') . '.xlsx',
            fn (InventoryExport $export) => $export->collection()->pluck('sku')->all() === ['PO-0-WH_LICENSE']);
        $license = $this->get(route('inventory.index', ['tab' => 'license', 'project_id' => $project->id]))->assertOk();
        $this->assertSame(['PO-0-WH_LICENSE'], $license->viewData('licenseItems')->pluck('sku')->all());

        $page = $this->get(route('inventory.index', ['project_id' => $empty->id]))->assertOk()->assertSee('Trùng Tên (NV901)')->assertSee('Trùng Tên (NV902)');
        // Bộ lọc Sales chỉ liệt kê người có đơn / đang giữ hàng
        $this->assertNotContains($noData->id, $page->viewData('salesUsers')->pluck('id')->all());
        $this->assertContains($holder->id, $page->viewData('salesUsers')->pluck('id')->all());
        $this->assertCount(0, $page->viewData('runrateModelRows'));
        $this->assertSame(0, $page->viewData('tabCounts')['runrate']);
        $this->assertSame([$project->id], $this->get(route('inventory.index'))->viewData('projects')->pluck('id')->all());
    }

    public function test_base_currency_id_is_refreshed_when_currency_changes(): void
    {
        $this->assertSame(Currency::base()->value('id'), Currency::getBaseCurrencyId());
        Currency::query()->update(['is_base' => false]);
        $base = Currency::create(['code' => 'XTS', 'name' => 'Test', 'name_vi' => 'Test', 'symbol' => 'X', 'is_base' => true, 'is_active' => true]);
        $this->assertSame($base->id, Currency::getBaseCurrencyId());
    }
}
