<?php

namespace Tests\Feature;

use App\Models\Export;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductItem;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Kho đầu phiếu xuất lấy theo kho các dòng hàng; xóa kho dư (chỉ có dòng tồn = 0) mà không mất chứng từ.
 */
class WarehouseHeaderFromItemsTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $this->actingAs(User::factory()->create());
        $this->product = Product::create(['code' => 'FG-60F', 'name' => 'FortiGate 60F', 'unit' => 'Cái', 'category' => 'A']);
    }

    private function warehouse(string $code): Warehouse
    {
        return Warehouse::create(['code' => $code, 'name' => "Kho {$code}", 'type' => 'physical', 'status' => 'active']);
    }

    private function export(?Warehouse $header, array $itemWarehouses, array $attrs = []): Export
    {
        $export = Export::create(array_merge([
            'code' => 'EXP' . uniqid(),
            'warehouse_id' => $header?->id,
            'date' => now()->toDateString(),
            'status' => 'pending',
        ], $attrs));
        foreach ($itemWarehouses as $wh) {
            $export->items()->create(['product_id' => $this->product->id, 'warehouse_id' => $wh?->id, 'quantity' => 1]);
        }

        return $export;
    }

    public function test_header_follows_item_warehouses(): void
    {
        [$old, $project, $license] = [$this->warehouse('WH0001'), $this->warehouse('WH_PROJECT'), $this->warehouse('WH_LICENSE')];

        $single = $this->export($old, [$project, $project]);
        $single->syncWarehouseFromItems();
        $this->assertSame($project->id, (int) $single->fresh()->warehouse_id);

        $multi = $this->export($old, [$project, $license]);
        $multi->syncWarehouseFromItems();
        $this->assertNull($multi->fresh()->warehouse_id);
        $this->assertSame("Kho WH_LICENSE, Kho WH_PROJECT", $multi->fresh()->warehouse_label);

        // Còn dòng chưa có kho: kho phiếu đang là kho mặc định khi duyệt → giữ nguyên
        $partial = $this->export($old, [$project, null]);
        $partial->syncWarehouseFromItems();
        $this->assertSame($old->id, (int) $partial->fresh()->warehouse_id);
    }

    public function test_multi_warehouse_export_is_listed_and_viewable(): void
    {
        [$project, $license] = [$this->warehouse('WH_PROJECT'), $this->warehouse('WH_LICENSE')];
        $multi = $this->export(null, [$project, $license]);

        $this->get(route('exports.index', ['warehouse_id' => $license->id]))->assertOk()->assertSee($multi->code);
        $this->get(route('exports.show', $multi))->assertOk()->assertSee('Nhiều kho');
        $this->get(route('exports.edit', $multi))->assertOk()
            ->assertSee('const defaultWarehouseId = null;', false);
    }

    public function test_changing_sale_export_warehouse_moves_unassigned_lines_only(): void
    {
        [$project, $runrate] = [$this->warehouse('WH_PROJECT'), $this->warehouse('WH_RUNRATE')];
        $export = $this->export($project, [$project], ['reference_type' => 'sale', 'reference_id' => 999]);
        $assigned = $export->items()->create([
            'product_id' => $this->product->id, 'warehouse_id' => $project->id, 'quantity' => 1, 'serial_number' => json_encode([123]),
        ]);

        $this->post(route('exports.update-warehouse', $export), ['warehouse_id' => $runrate->id])->assertRedirect();

        $this->assertSame($runrate->id, (int) $export->fresh()->warehouse_id);
        $this->assertSame(1, $export->items()->where('warehouse_id', $runrate->id)->count());
        $this->assertSame($project->id, (int) $assigned->fresh()->warehouse_id);
    }

    public function test_unused_warehouse_with_only_zero_stock_rows_can_be_deleted(): void
    {
        $unused = $this->warehouse('WH0002');
        Inventory::create(['product_id' => $this->product->id, 'warehouse_id' => $unused->id, 'stock' => 0]);

        $this->delete(route('warehouses.destroy', $unused))->assertSessionHas('success');
        $this->assertDatabaseMissing('warehouses', ['id' => $unused->id]);
    }

    public function test_warehouse_with_stock_or_vouchers_is_not_deleted(): void
    {
        $withStock = $this->warehouse('WH_STOCK');
        ProductItem::create(['product_id' => $this->product->id, 'sku' => 'SN1', 'warehouse_id' => $withStock->id, 'status' => ProductItem::STATUS_IN_STOCK, 'quantity' => 1]);
        $this->delete(route('warehouses.destroy', $withStock))->assertSessionHas('error');
        $this->assertDatabaseHas('warehouses', ['id' => $withStock->id]);

        $withVoucher = $this->warehouse('WH0001');
        $export = $this->export($withVoucher, [null]);
        $this->delete(route('warehouses.destroy', $withVoucher))->assertSessionHas('error');
        $this->assertDatabaseHas('warehouses', ['id' => $withVoucher->id]);
        $this->assertDatabaseHas('exports', ['id' => $export->id]);
    }

    public function test_reports_and_excel_with_multi_warehouse_vouchers(): void
    {
        [$project, $license, $other] = [$this->warehouse('WH_PROJECT'), $this->warehouse('WH_LICENSE'), $this->warehouse('WH_OTHER')];
        $multi = $this->export(null, [$project, $license], ['status' => 'completed']);
        $import = \App\Models\Import::create(['code' => 'IMP-MULTI', 'warehouse_id' => null, 'date' => now()->toDateString(), 'status' => 'completed']);
        $import->items()->create(['product_id' => $this->product->id, 'warehouse_id' => $license->id, 'quantity' => 1]);

        // Báo cáo nhập xuất (truy vấn UNION) lọc theo kho của dòng
        $this->get(route('reports.transaction-report', ['warehouse_id' => $license->id]))->assertOk()
            ->assertSee($multi->code)->assertSee('IMP-MULTI');
        $this->get(route('reports.transaction-report', ['warehouse_id' => $other->id]))->assertOk()
            ->assertDontSee($multi->code)->assertDontSee('IMP-MULTI');
        $this->get(route('reports.transaction-report', ['warehouse_id' => $license->id, 'type' => 'export']))->assertOk();
        $this->get(route('reports.transaction-report.export', ['warehouse_id' => $license->id]))->assertOk();

        $this->get(route('exports.export', ['warehouse_id' => $license->id]))->assertOk();
        $this->get(route('exports.export-misa', ['warehouse_id' => $license->id]))->assertOk();
        $this->get(route('exports.export-misa-single', $multi))->assertOk();
        $this->get(route('exports.export-excel', $multi))->assertOk();
        $this->get(route('exports.print', $multi))->assertOk()->assertSee('Kho WH_LICENSE, Kho WH_PROJECT');

        $this->get(route('reconciliation.inventory'))->assertOk();
        $this->get(route('reconciliation.sale-export'))->assertOk();
    }

    public function test_journal_uses_item_warehouse_cost(): void
    {
        [$project, $license] = [$this->warehouse('WH_PROJECT'), $this->warehouse('WH_LICENSE')];
        Inventory::create(['product_id' => $this->product->id, 'warehouse_id' => $license->id, 'stock' => 5, 'avg_cost' => 1000]);
        $multi = $this->export(null, [$project, $license]);

        $journal = app(\App\Services\WarehouseJournalService::class)->createForExport($multi->load('items'), 'create');
        $this->assertEquals(1000, (float) $journal->amount);
    }

    public function test_cancelling_sale_returns_stock_to_line_warehouse(): void
    {
        [$project, $license] = [$this->warehouse('WH_PROJECT'), $this->warehouse('WH_LICENSE')];
        $sale = \App\Models\Sale::factory()->create();
        $this->export(null, [$license], ['status' => 'completed', 'reference_type' => 'sale', 'reference_id' => $sale->id]);
        $this->export($project, [null], ['status' => 'completed', 'reference_type' => 'sale', 'reference_id' => $sale->id]);

        app(\App\Services\SaleExportSyncService::class)->cancelExportFromSale($sale);

        $this->assertSame(1, (int) Inventory::where('warehouse_id', $license->id)->value('stock'));
        $this->assertSame(1, (int) Inventory::where('warehouse_id', $project->id)->value('stock'), 'Dòng chưa có kho dùng kho phiếu');
    }

    public function test_sale_export_serial_sync_sets_header_from_allocated_items(): void
    {
        [$old, $license] = [$this->warehouse('WH0001'), $this->warehouse('WH_LICENSE')];
        $sale = \App\Models\Sale::factory()->create();
        $sale->items()->create(['product_id' => $this->product->id, 'product_name' => $this->product->name, 'quantity' => 1, 'price' => 100]);
        $device = ProductItem::create(['product_id' => $this->product->id, 'sku' => 'LIC-1', 'warehouse_id' => $license->id, 'status' => ProductItem::STATUS_IN_STOCK, 'quantity' => 1]);
        // Phiếu cũ: đầu phiếu ghi kho mặc định WH0001, dòng chưa gán hàng
        $export = $this->export($old, [$old], ['reference_type' => 'sale', 'reference_id' => $sale->id]);

        app(\App\Services\SaleExportSyncService::class)->syncExportSerialsFromSale($sale);

        $line = $export->items()->first();
        $this->assertSame([$device->id], json_decode($line->serial_number, true));
        $this->assertSame($license->id, (int) $line->warehouse_id);
        $this->assertSame($license->id, (int) $export->fresh()->warehouse_id);
    }

    public function test_manual_export_creation_sets_header_from_items(): void
    {
        [$project, $license] = [$this->warehouse('WH_PROJECT'), $this->warehouse('WH_LICENSE')];
        $export = app(\App\Services\TransactionService::class)->processExport([
            'date' => now()->toDateString(),
            'items' => [
                ['product_id' => $this->product->id, 'warehouse_id' => $project->id, 'quantity' => 1],
                ['product_id' => $this->product->id, 'warehouse_id' => $license->id, 'quantity' => 1],
            ],
        ]);

        $this->assertNull($export->fresh()->warehouse_id);
        $this->assertSame('pending', $export->fresh()->status);
    }

    public function test_retire_command_delete_option(): void
    {
        $old = $this->warehouse('WH0001');
        $project = $this->warehouse('WH_PROJECT');
        $export = $this->export($old, [$project], ['status' => 'completed']);

        $this->artisan('warehouses:retire', ['codes' => ['WH0001'], '--delete' => true])->assertFailed();
        $this->assertDatabaseHas('warehouses', ['id' => $old->id]);

        $this->artisan('warehouses:retire', ['codes' => ['WH0001'], '--apply' => true, '--delete' => true])->assertSuccessful();
        $this->assertDatabaseMissing('warehouses', ['id' => $old->id]);
        $this->assertSame($project->id, (int) $export->fresh()->warehouse_id);

        // Kho còn hàng hỏng: không xóa
        $damaged = $this->warehouse('WH0002');
        ProductItem::create(['product_id' => $this->product->id, 'sku' => 'SN-HONG', 'warehouse_id' => $damaged->id, 'status' => ProductItem::STATUS_DAMAGED, 'quantity' => 1]);
        $this->artisan('warehouses:retire', ['codes' => ['WH0002'], '--apply' => true, '--delete' => true])->assertFailed();
        $this->assertDatabaseHas('warehouses', ['id' => $damaged->id]);
        $this->delete(route('warehouses.destroy', $damaged))->assertSessionHas('error');
    }

    public function test_retire_command_moves_headers_then_warehouse_deletes_without_losing_vouchers(): void
    {
        [$old, $project, $license] = [$this->warehouse('WH0001'), $this->warehouse('WH_PROJECT'), $this->warehouse('WH_LICENSE')];
        $single = $this->export($old, [$project], ['status' => 'completed']);
        $multi = $this->export($old, [$project, $license], ['status' => 'completed']);

        $this->artisan('warehouses:retire', ['codes' => ['WH0001']])->assertSuccessful();
        $this->assertSame($old->id, (int) $single->fresh()->warehouse_id, 'Xem trước không được ghi');

        $this->artisan('warehouses:retire', ['codes' => ['WH0001'], '--apply' => true])->assertSuccessful();
        $this->assertSame($project->id, (int) $single->fresh()->warehouse_id);
        $this->assertNull($multi->fresh()->warehouse_id);

        $this->delete(route('warehouses.destroy', $old))->assertSessionHas('success');
        $this->assertDatabaseMissing('warehouses', ['id' => $old->id]);
        $this->assertDatabaseHas('exports', ['id' => $single->id]);
        $this->assertDatabaseHas('exports', ['id' => $multi->id]);
    }
}
