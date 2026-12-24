<?php

namespace Tests\Feature;

use App\Exports\ExportsExport;
use App\Models\Customer;
use App\Models\Export;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Bộ lọc Danh sách phiếu xuất kho: lọc kho theo kho thật của dòng hàng, file Excel ra đúng các phiếu đang lọc.
 */
class ExportListFilterTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $this->actingAs(User::factory()->create());
    }

    private function warehouse(string $code): Warehouse
    {
        return Warehouse::create(['code' => $code, 'name' => "Kho {$code}", 'type' => 'physical', 'status' => 'active']);
    }

    private function product(string $brand): Product
    {
        return Product::create(['code' => 'P-' . $brand, 'name' => 'SP ' . $brand, 'unit' => 'Cái', 'category' => 'A', 'brand' => $brand]);
    }

    private function export(?Warehouse $header, array $itemWarehouses, ?Product $product = null, array $attrs = []): Export
    {
        $export = Export::create(array_merge([
            'code' => 'EXPTEST' . ++$this->seq, 'warehouse_id' => $header?->id, 'date' => '2026-12-10', 'status' => 'pending',
        ], $attrs));
        $product ??= Product::first() ?? $this->product('Fortinet');
        foreach ($itemWarehouses as $wh) {
            $export->items()->create(['product_id' => $product->id, 'warehouse_id' => $wh?->id, 'quantity' => 1]);
        }

        return $export;
    }

    /** Màn hình và file Excel phải ra cùng danh sách phiếu. */
    private function assertFiltered(array $filters, array $expected): void
    {
        $codes = collect($expected)->pluck('code')->sort()->values()->all();
        $page = $this->get(route('exports.index', $filters))->assertOk()->viewData('exports');
        $this->assertSame($codes, collect($page->items())->pluck('code')->sort()->values()->all(), 'Màn hình: ' . json_encode($filters));
        $this->assertSame($codes, (new ExportsExport($filters))->collection()->pluck('code')->sort()->values()->all(), 'Excel: ' . json_encode($filters));
    }

    public function test_warehouse_filter_follows_the_lines(): void
    {
        [$project, $license] = [$this->warehouse('DA'), $this->warehouse('LIC')];
        $staleHeader = $this->export($project, [$license]);       // đầu phiếu ghi Kho dự án, hàng xuất từ Kho license
        $unassigned = $this->export($project, [null]);            // dòng chưa ghi kho: theo đầu phiếu
        $multi = $this->export(null, [$project, $license]);
        $empty = $this->export($license, []);

        $this->assertFiltered(['warehouse_id' => $license->id], [$staleHeader, $multi, $empty]);
        $this->assertFiltered(['warehouse_id' => $project->id], [$unassigned, $multi]);
        $this->assertFiltered([], [$staleHeader, $unassigned, $multi, $empty]);

        $names = Warehouse::pluck('name', 'id');
        $this->assertSame('Kho LIC', $staleHeader->lineWarehouseNames($names));
        $this->assertSame('Kho DA', $unassigned->lineWarehouseNames($names));
        $this->assertSame('Kho DA, Kho LIC', $multi->lineWarehouseNames($names));
        $this->get(route('exports.index'))->assertSee('Kho DA, Kho LIC');
    }

    public function test_every_filter_applies_to_page_and_excel(): void
    {
        $wh = $this->warehouse('DA');
        $customer = Customer::factory()->create(['name' => 'Cong ty Alpha']);
        $a = $this->export($wh, [$wh], $this->product('Fortinet'), ['customer_id' => $customer->id]);
        $b = $this->export($wh, [$wh], $this->product('Sonicwall'), ['status' => 'cancelled', 'date' => '2026-12-20']);

        $this->assertFiltered(['customer_id' => $customer->id], [$a]);
        $this->assertFiltered(['brand' => 'Sonicwall'], [$b]);
        $this->assertFiltered(['status' => 'cancelled'], [$b]);
        $this->assertFiltered(['date_from' => '2026-12-15'], [$b]);
        $this->assertFiltered(['date_to' => '2026-12-15'], [$a]);
        $this->assertFiltered(['search' => 'Alpha'], [$a]);
        $this->assertFiltered(['search' => $b->code, 'brand' => 'Fortinet'], []);
        $this->assertFiltered(['project_id' => 999999], []);
        $this->assertFiltered(['invoice_status' => 'invoiced'], []);
        $this->get(route('exports.export', ['brand' => 'Sonicwall', 'search' => $b->code]))->assertOk();
    }

    public function test_license_files_are_downloadable_from_list_and_detail(): void
    {
        $license = Warehouse::create(['code' => 'WH_LICENSE', 'name' => 'Kho license', 'type' => 'virtual', 'status' => 'active']);
        $customer = Customer::factory()->create();
        $sale = \App\Models\Sale::create(['code' => 'SO-LIC', 'type' => 'retail', 'customer_id' => $customer->id,
            'customer_name' => $customer->name, 'date' => '2026-12-10', 'user_id' => auth()->id(), 'total' => 0]);
        $export = $this->export($license, [$license], null, ['reference_type' => 'sale', 'reference_id' => $sale->id]);
        $noFile = 'Chưa có file license';

        $this->get(route('exports.index'))->assertOk()->assertSee($noFile);
        $this->get(route('exports.show', $export))->assertOk()->assertSee($noFile);

        $supplier = \App\Models\Supplier::create(['code' => 'NCC-LIC', 'name' => 'NCC', 'email' => 'ncc@example.com', 'phone' => '0900000000']);
        $po = \App\Models\PurchaseOrder::create(['code' => 'PO-LIC', 'supplier_id' => $supplier->id, 'sale_id' => $sale->id,
            'order_date' => '2026-12-10', 'status' => 'approved', 'created_by' => auth()->id()]);
        $item = $po->items()->create(['product_name' => 'License', 'product_id' => Product::first()->id, 'quantity' => 1, 'unit_price' => 0, 'total' => 0,
            'license_file' => json_encode(['po-licenses/lic-a.zip', 'po-licenses/lic-b.pdf'])]);

        foreach ([route('exports.index'), route('exports.show', $export)] as $url) {
            $this->get($url)->assertOk()->assertDontSee($noFile)
                ->assertSee(route('purchase-orders.items.download-license', [$item->id, 0]), false)
                ->assertSee(route('purchase-orders.items.download-license', [$item->id, 1]), false)
                // zip không xem / in trên trình duyệt được, chỉ PDF có nút Xem
                ->assertDontSee('href="' . route('purchase-orders.items.preview-license', [$item->id, 0]) . '"', false)
                ->assertSee('href="' . route('purchase-orders.items.preview-license', [$item->id, 1]) . '"', false);
        }
    }
}
