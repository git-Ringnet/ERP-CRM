<?php

namespace Tests\Feature;

use App\Models\Export;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductItem;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SaleExportSyncService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Xuất kho ngoài Kho license: không tự gán S/N; S/N đã quét + số hàng không S/N phải bằng số lượng xuất mới duyệt được.
 */
class ExportSerialDeclarationTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;
    private Warehouse $runrate;
    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $this->sales = User::factory()->create(['name' => 'Sales A']);
        $this->actingAs($this->sales);
        $this->product = Product::create(['code' => 'FG-60F', 'name' => 'FortiGate 60F', 'unit' => 'Cái', 'category' => 'A']);
        $this->runrate = Warehouse::create(['code' => 'WH_RUNRATE', 'name' => 'Kho runrate', 'type' => 'physical', 'status' => 'active']);
    }

    /** @return array<int, ProductItem> */
    private function stock(int $serials, int $noSerials, ?Warehouse $wh = null): array
    {
        $wh ??= $this->runrate;
        $items = [];
        for ($i = 1; $i <= $serials + $noSerials; $i++) {
            $sku = $i <= $serials ? "SN{$wh->id}-{$i}" : "NOSERIAL_{$wh->id}_{$i}";
            $items[] = ProductItem::create(['product_id' => $this->product->id, 'sku' => $sku, 'warehouse_id' => $wh->id,
                'status' => ProductItem::STATUS_IN_STOCK, 'quantity' => 1]);
        }
        Inventory::create(['product_id' => $this->product->id, 'warehouse_id' => $wh->id, 'stock' => $serials + $noSerials, 'avg_cost' => 100]);

        return $items;
    }

    private function saleExport(int $qty, array $line = [], bool $fromStock = false, ?Warehouse $wh = null): Export
    {
        $wh ??= $this->runrate;
        $sale = Sale::factory()->create(['user_id' => $this->sales->id]);
        $sale->items()->create(['product_id' => $this->product->id, 'product_name' => 'FG', 'quantity' => $qty, 'price' => 100, 'is_from_stock' => $fromStock]);
        $export = Export::create(['code' => 'EXP' . uniqid(), 'warehouse_id' => $wh->id, 'date' => now()->toDateString(),
            'status' => 'pending', 'reference_type' => 'sale', 'reference_id' => $sale->id]);
        $export->items()->create(array_merge(['product_id' => $this->product->id, 'warehouse_id' => $wh->id, 'quantity' => $qty], $line));

        return $export;
    }

    private function sync(Export $export): void
    {
        app(SaleExportSyncService::class)->syncExportSerialsFromSale(Sale::find($export->reference_id));
    }

    private function approveError(Export $export): ?string
    {
        try {
            app(TransactionService::class)->processExport([], $export->fresh());
        } catch (\Exception $e) {
            return $e->getMessage();
        }

        return null;
    }

    private function save(Export $export, int $qty, array $serials, $noSerial = null)
    {
        return $this->put(route('exports.update', $export), ['date' => now()->toDateString(), 'items' => [[
            'product_id' => $this->product->id, 'warehouse_id' => $this->runrate->id, 'quantity' => $qty,
            'serial_list' => implode("\n", $serials), 'no_serial_qty' => $noSerial,
        ]]]);
    }

    public function test_opening_old_voucher_no_longer_takes_serial_from_newer_one(): void
    {
        [$device] = $this->stock(1, 0);
        $old = $this->saleExport(1);
        $this->get(route('exports.show', $old))->assertOk()->assertSee('Chưa chọn đủ S/N (0/1)');
        $this->assertNull($old->items()->first()->serial_number);

        $new = $this->saleExport(1);
        $this->save($new, 1, [$device->sku])->assertSessionHasNoErrors();
        $this->assertSame([$device->id], $new->items()->first()->selectedItemIds());

        // S/N kho đã quét ở phiếu đang chờ thì vẫn chặn
        $this->save($old, 1, [$device->sku])->assertSessionHasErrors('items.0.serial_list');
    }

    public function test_serial_goods_cannot_be_approved_without_scanning(): void
    {
        $this->stock(3, 0);
        $export = $this->saleExport(2);
        $this->sync($export);

        $this->assertStringContainsString('mới khai 0/2', $this->approveError($export));
        $this->assertSame('pending', $export->fresh()->status);
        $this->assertSame(3, ProductItem::where('status', ProductItem::STATUS_IN_STOCK)->count());
        $this->assertSame(3, (int) Inventory::value('stock'));
    }

    public function test_no_serial_goods_are_approved_without_declaration(): void
    {
        $this->stock(0, 5);
        $export = $this->saleExport(3);
        $this->sync($export);

        $this->assertNull($this->approveError($export));
        $this->assertSame(3, ProductItem::where('export_id', $export->id)->count());
        $this->assertSame(2, (int) Inventory::value('stock'));
    }

    /** Xuất 5, kho có 4 S/N và 3 không S/N. */
    public function test_mixed_goods_need_declaration_equal_to_quantity(): void
    {
        $items = $this->stock(4, 3);
        $ids = fn (int $n) => json_encode(array_map(fn ($i) => $i->id, array_slice($items, 0, $n)));

        foreach ([[1, 4], [4, 0], [4, null], [0, null], [4, 2]] as [$scanned, $noSerial]) {
            $export = $this->saleExport(5, ['serial_number' => $ids($scanned), 'no_serial_qty' => $noSerial]);
            $this->assertNotNull($this->approveError($export), "{$scanned} S/N + " . json_encode($noSerial));
            $export->update(['status' => 'cancelled']);
        }

        $export = $this->saleExport(5, ['serial_number' => $ids(4), 'no_serial_qty' => 1]);
        $this->assertNull($this->approveError($export));
        $sold = ProductItem::where('export_id', $export->id);
        $this->assertSame(4, (clone $sold)->hasSerial()->count());
        $this->assertSame(1, (clone $sold)->noSerial()->count());
    }

    public function test_form_requires_and_keeps_declaration(): void
    {
        $items = $this->stock(4, 3);
        $export = $this->saleExport(5);

        $this->save($export, 5, [$items[0]->sku, $items[1]->sku, $items[2]->sku])->assertSessionHasErrors('items.0.no_serial_qty');
        $this->save($export, 5, [$items[0]->sku], 4)->assertSessionHasErrors('items.0.no_serial_qty');
        $this->save($export, 5, [$items[0]->sku, $items[1]->sku], 3)->assertSessionHasNoErrors();
        $this->sync($export);
        $line = $export->items()->first();
        $this->assertSame(3, $line->no_serial_qty);
        $this->assertCount(2, $line->selectedItemIds());
        $this->get(route('exports.edit', $export))->assertOk()->assertSee('"no_serial_qty":3', false);
        $this->get(route('exports.show', $export))->assertOk()->assertDontSee('Chưa chọn đủ S/N');
    }

    public function test_license_is_still_auto_assigned(): void
    {
        $license = Warehouse::create(['code' => 'WH_LICENSE', 'name' => 'Kho license', 'type' => 'virtual', 'status' => 'active']);
        $this->stock(2, 1, $license);
        $export = $this->saleExport(2, [], false, $license);
        $this->sync($export);

        $this->assertCount(2, $export->items()->first()->selectedItemIds());
        $this->assertNull($this->approveError($export));
    }

    public function test_hold_moves_when_scanning_or_shipping_no_serial_goods(): void
    {
        $items = $this->stock(3, 2);
        $items[0]->update(['borrower' => 'Sales A']);
        $items[1]->update(['borrower' => 'Sales B']);
        User::factory()->create(['name' => 'Sales B']);

        // Quét máy Sales B đang giữ: B được chuyển sang máy Sales A nhường
        $export = $this->saleExport(1, ['serial_number' => json_encode([$items[1]->id])], true);
        $this->assertNull($this->approveError($export));
        $this->assertSame('Sales B', $items[0]->fresh()->borrower);

        // Xuất hàng không S/N trong khi Sales A giữ máy có S/N: trừ suất giữ của A, không tự xuất máy có S/N
        $items[2]->update(['borrower' => 'Sales A']);
        $export = $this->saleExport(1, ['no_serial_qty' => 1], true);
        $this->assertNull($this->approveError($export));
        $this->assertNull($items[2]->fresh()->borrower);
        $this->assertSame(ProductItem::STATUS_IN_STOCK, $items[2]->fresh()->status);
        $this->assertSame('Sales B', $items[0]->fresh()->borrower);
    }

    public function test_sync_keeps_warehouse_with_enough_stock_and_moves_when_short(): void
    {
        $project = Warehouse::create(['code' => 'WH_PROJECT', 'name' => 'Kho dự án', 'type' => 'physical', 'status' => 'active']);
        $this->stock(2, 0);
        $this->stock(1, 0, $project);

        $enough = $this->saleExport(1, [], false, $project);
        $this->sync($enough);
        $this->assertSame($project->id, (int) $enough->items()->first()->warehouse_id);

        $empty = Warehouse::create(['code' => 'WH_X', 'name' => 'Kho trống', 'type' => 'physical', 'status' => 'active']);
        $short = $this->saleExport(1, [], false, $empty);
        $this->sync($short);
        $this->assertNotSame($empty->id, (int) $short->items()->first()->warehouse_id);
        $this->assertNull($short->items()->first()->serial_number);
    }

    /** Máy nhập từ một PO gộp cho nhiều đơn, mỗi dòng PO một đơn. */
    private function orderFor(Export $export, \App\Models\PurchaseOrder $po, \App\Models\Import $import, array $items, string $type): void
    {
        $sale = Sale::find($export->reference_id);
        $saleItem = $sale->items()->first();
        $saleItem->update(['deal_item_type' => $type]);
        $request = \App\Models\SaleOrderRequest::create(['code' => 'YC' . uniqid(), 'sale_id' => $sale->id, 'created_by' => $this->sales->id, 'status' => 'approved']);
        $requestItem = $request->items()->create(['sale_item_id' => $saleItem->id, 'product_id' => $this->product->id, 'product_name' => 'FG', 'quantity' => count($items)]);
        $poItem = $po->items()->create(['product_id' => $this->product->id, 'product_name' => 'FG', 'quantity' => count($items),
            'unit_price' => 1, 'total' => 1, 'sale_order_request_item_id' => $requestItem->id]);
        foreach ($items as $item) {
            $item->update(['import_id' => $import->id, 'comments' => "[POItem:{$poItem->id}] Từ PO"]);
        }
    }

    public function test_project_goods_are_prefilled_with_items_of_own_po_line(): void
    {
        $items = $this->stock(6, 0);
        $supplier = \App\Models\Supplier::create(['code' => 'NCC1', 'name' => 'NCC', 'email' => 'ncc@example.com', 'phone' => '0900000000']);
        $po = \App\Models\PurchaseOrder::create(['code' => 'PO1', 'supplier_id' => $supplier->id, 'order_date' => now(), 'status' => 'received', 'created_by' => $this->sales->id]);
        $import = \App\Models\Import::create(['code' => 'IMP1', 'warehouse_id' => $this->runrate->id, 'date' => now()->toDateString(),
            'status' => 'completed', 'reference_type' => 'purchase_order', 'reference_id' => $po->id]);
        [$other, $mine, $partial, $runrate] = [$this->saleExport(1), $this->saleExport(2), $this->saleExport(1), $this->saleExport(1)];
        $this->orderFor($other, $po, $import, [$items[0]], 'project');
        $this->orderFor($mine, $po, $import, [$items[1], $items[2]], 'project');
        $this->orderFor($partial, $po, $import, [$items[3], $items[4]], 'project');
        $this->orderFor($runrate, $po, $import, [$items[5]], 'runrate_no_cq');

        foreach ([$mine, $partial, $runrate] as $export) {
            $this->sync($export);
        }

        $this->assertSame([$items[1]->id, $items[2]->id], $mine->items()->first()->selectedItemIds(), 'Đúng máy của dòng PO đặt cho đơn');
        $this->assertSame([], $partial->items()->first()->selectedItemIds(), 'Còn 2 máy, xuất 1: kho tự chọn');
        $this->assertSame([], $runrate->items()->first()->selectedItemIds(), 'Runrate: kho quét');

        // Phiếu cũ: gán đúng máy của đơn thì giữ, gán máy của đơn khác thì gỡ
        $runrate->items()->update(['serial_number' => json_encode([$items[5]->id])]);
        $other->items()->update(['serial_number' => json_encode([$items[3]->id])]);
        $this->artisan('exports:clear-auto-serials', ['--apply' => true])->assertSuccessful();
        $this->assertSame([$items[5]->id], $runrate->items()->first()->selectedItemIds());
        $this->assertNull($other->items()->first()->serial_number);
        $this->sync($other);
        $this->assertSame([$items[0]->id], $other->items()->first()->selectedItemIds());
        $this->assertNull($this->approveError($mine));
    }

    public function test_clear_command_previews_then_clears_only_auto_assigned(): void
    {
        $items = $this->stock(3, 0);
        $auto = $this->saleExport(1, ['serial_number' => json_encode([$items[0]->id])]);
        $edited = $this->saleExport(1, ['serial_number' => json_encode([$items[1]->id])]);
        app(\App\Services\ActivityLogService::class)->log('updated', $edited, ['serial_changes' => [['new' => ['x']]]]);

        $this->artisan('exports:clear-auto-serials')->assertSuccessful();
        $this->assertNotNull($auto->items()->first()->serial_number);

        $this->artisan('exports:clear-auto-serials', ['--apply' => true])->assertSuccessful();
        $this->assertNull($auto->items()->first()->serial_number);
        $this->assertNotNull($edited->items()->first()->serial_number);
    }
}
