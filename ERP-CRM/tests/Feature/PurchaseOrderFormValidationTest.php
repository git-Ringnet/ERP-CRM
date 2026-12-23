<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Lưu PO bị lỗi: báo lỗi theo số dòng (không hiện tên biến items.0.product_name) và giữ lại dữ liệu đã nhập.
 */
class PurchaseOrderFormValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_errors_are_readable_and_entered_rows_are_kept(): void
    {
        Gate::before(fn () => true);
        $supplier = Supplier::create(['code' => 'SUP1', 'name' => 'Array Network', 'email' => 's@example.com', 'phone' => '0900000000']);
        $this->actingAs(User::factory()->create());

        $this->from(route('purchase-orders.create'))->post(route('purchase-orders.store'), [
            'code' => 'PO-VALID-1',
            'supplier_id' => $supplier->id,
            'order_date' => '2026-12-23',
            'payment_terms' => 'net45',
            'note' => 'Ghi chú đã nhập',
            'items' => [
                ['product_name' => '', 'quantity' => 14, 'warehouse_unit_price' => '882.05', 'discount_percent' => '30', 'unit_price' => '617.44', 'vat_percent' => 8],
                ['product_name' => 'COTERM 2 years', 'quantity' => 0, 'warehouse_unit_price' => '1181.76', 'discount_percent' => '130', 'unit_price' => '827.23', 'vat_percent' => 8],
            ],
        ])->assertRedirect(route('purchase-orders.create'))
            ->assertSessionHasErrors([
                'items.0.product_name' => 'Dòng 1: chưa nhập Sản phẩm.',
                'items.1.quantity' => 'Dòng 2: Số lượng phải là số nguyên từ 1 trở lên.',
                'items.1.discount_percent' => 'Dòng 2: Discount phải từ 0 đến 100%.',
            ]);
        $this->assertSame(0, PurchaseOrder::count());

        // Trang tạo PO hiện lại đúng nhà cung cấp, điều khoản và các dòng đã nhập
        $this->get(route('purchase-orders.create'))->assertOk()
            ->assertSee('Dòng 1: chưa nhập Sản phẩm.')
            ->assertDontSee('items.0.product_name không')
            ->assertSee('value="' . $supplier->id . '" data-name="Array Network" selected', false)
            ->assertSee('value="net45" selected', false)
            ->assertSee('Ghi chú đã nhập')
            ->assertSee('value="COTERM 2 years"', false)
            ->assertSee('value="882.05"', false)
            ->assertSee('value="617.44"', false)
            ->assertSee('value="1181.76"', false)
            ->assertSee('8,644.16')
            ->assertSee('let itemIndex = 2;', false);
    }

    public function test_edit_keeps_changed_rows_after_error(): void
    {
        Gate::before(fn () => true);
        $supplier = Supplier::create(['code' => 'SUP1', 'name' => 'Array Network', 'email' => 's@example.com', 'phone' => '0900000000']);
        $this->actingAs(User::factory()->create());
        $po = PurchaseOrder::create(['code' => 'PO-EDIT-1', 'supplier_id' => $supplier->id, 'order_date' => '2026-12-01', 'status' => 'draft']);
        $item = $po->items()->create(['product_name' => 'Hàng cũ', 'quantity' => 1, 'unit_price' => 10, 'total' => 10]);

        $this->from(route('purchase-orders.edit', $po))->put(route('purchase-orders.update', $po), [
            'code' => 'PO-EDIT-1',
            'order_date' => '2026-12-01',
            'items' => [
                ['id' => $item->id, 'product_name' => 'Hàng đã sửa', 'quantity' => 3, 'unit_price' => '20.5'],
                ['product_name' => '', 'quantity' => 1, 'unit_price' => '5'],
            ],
        ])->assertRedirect(route('purchase-orders.edit', $po))
            ->assertSessionHasErrors(['items.1.product_name' => 'Dòng 2: chưa nhập Sản phẩm.']);

        $this->get(route('purchase-orders.edit', $po))->assertOk()
            ->assertSee('value="Hàng đã sửa"', false)
            ->assertSee('value="' . $item->id . '"', false)
            ->assertSee('61.50')
            ->assertDontSee('value="Hàng cũ"', false);
        $this->assertSame('Hàng cũ', $item->fresh()->product_name);
    }
}
