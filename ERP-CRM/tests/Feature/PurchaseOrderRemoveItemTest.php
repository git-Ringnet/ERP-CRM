<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class PurchaseOrderRemoveItemTest extends TestCase
{
    use RefreshDatabase;

    public function test_item_removed_from_edit_form_is_deleted_and_others_are_kept(): void
    {
        Gate::before(fn () => true);

        $supplier = Supplier::create(['code' => 'SUP1', 'name' => 'Supplier', 'email' => 's@example.com', 'phone' => '0900000000']);
        $po = PurchaseOrder::create([
            'code' => 'PO-TEST-1', 'supplier_id' => $supplier->id, 'order_date' => '2026-12-21', 'status' => 'draft',
        ]);
        [$keep, $remove] = collect(['Giữ lại', 'Bị xóa'])->map(fn ($name) => $po->items()->create([
            'product_name' => $name, 'quantity' => 2, 'unit' => 'Cái', 'unit_price' => 100, 'total' => 200,
        ]))->all();

        $this->actingAs(User::factory()->create())
            ->put(route('purchase-orders.update', $po->id), [
                'code' => $po->code,
                'order_date' => '2026-12-21',
                'items' => [
                    0 => ['id' => $keep->id, 'product_name' => 'Giữ lại', 'quantity' => 2, 'unit_price' => 100],
                    5 => ['product_name' => 'Dòng mới', 'quantity' => 1, 'unit_price' => 50],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('purchase-orders.show', $po->id))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('purchase_order_items', ['id' => $remove->id]);
        $this->assertDatabaseHas('purchase_order_items', ['id' => $keep->id, 'product_name' => 'Giữ lại']);
        $this->assertSame(['Giữ lại', 'Dòng mới'], $po->items()->orderBy('id')->pluck('product_name')->all());
    }
}
