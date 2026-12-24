<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoiceRequest;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleOrderRequest;
use App\Models\SaleOrderRequestItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PO Team sửa nội dung sản phẩm gõ tay (Coterm...) tại Gom đơn: đồng bộ về dòng đơn bán và báo Sales.
 */
class OrderRequestItemRenameTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'COTERM LIC FG-100GF 2026-12-20 ĐẾN 2028-01-10 386 DAYS';
    private const NEW = 'COTERM LIC FG-100GF 2026-12-21 ĐẾN 2028-01-10 385 DAYS';

    private User $sales;
    private User $po;
    private int $no = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sales = $this->userWithRole('sales_staff');
        $this->po = $this->userWithRole('purchase_staff');
        // Thông báo chỉ gửi cho người mở được link đơn bán
        Role::where('slug', 'sales_staff')->first()->permissions()->attach(Permission::firstOrCreate(['slug' => 'view_own_sales'], [
            'name' => 'Xem đơn bán của mình', 'module' => 'sales', 'action' => 'view_own',
        ])->id);
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->roles()->syncWithoutDetaching([Role::firstOrCreate(['slug' => $slug], ['name' => $slug])->id]);

        return $user;
    }

    private function line(string $name, Product $product, string $dealType = 'coterm_invalid_sku', ?string $saleName = null): SaleOrderRequestItem
    {
        $this->no++;
        $customer = new Customer();
        $customer->name = "KH {$this->no}";
        $customer->tax_code = "010000000{$this->no}";
        $customer->save();
        $sale = Sale::create([
            'code' => "SO-RN-{$this->no}", 'type' => 'project', 'customer_id' => $customer->id, 'customer_name' => $customer->name,
            'user_id' => $this->sales->id, 'date' => now(), 'total' => 1000, 'status' => 'approved', 'pl_status' => 'approved',
        ]);
        $saleItem = SaleItem::create([
            'sale_id' => $sale->id, 'product_id' => $product->id, 'product_name' => $saleName ?? $name, 'deal_item_type' => $dealType,
            'quantity' => 1, 'price' => 1000, 'total' => 1000,
        ]);
        $request = SaleOrderRequest::create(['code' => "SOR-RN-{$this->no}", 'sale_id' => $sale->id, 'created_by' => $this->sales->id, 'status' => 'submitted']);

        return SaleOrderRequestItem::create([
            'sale_order_request_id' => $request->id, 'sale_item_id' => $saleItem->id, 'product_id' => $product->id,
            'part_number' => $name, 'quantity' => 1, 'unit' => 'Bộ', 'serial_number' => 'FG100FTK24029715',
        ]);
    }

    private function rename(SaleOrderRequestItem $item, string $name = self::NEW)
    {
        return $this->actingAs($this->po)->post(route('purchase-requests.items.update-name', $item->id), ['part_number' => $name]);
    }

    public function test_rename_syncs_to_sale_and_notifies_sales(): void
    {
        $product = Product::factory()->create(['code' => self::OLD, 'name' => self::OLD]);
        // Tên trên đơn bán khác hoa thường và kèm S/N phía sau: chỉ thay phần nội dung
        $item = $this->line(self::OLD, $product, 'coterm_invalid_sku', mb_strtolower(self::OLD) . ' (FG100FTK24029715)');

        $this->rename($item)->assertSessionHas('success');

        $item->refresh();
        $this->assertSame(self::NEW, $item->part_number);
        $this->assertSame('FG100FTK24029715', $item->serial_number);
        $this->assertSame(self::NEW . ' (FG100FTK24029715)', $item->saleItem->product_name);
        $this->assertSame($product->id, (int) $item->product_id);
        $this->assertSame(self::NEW, $product->fresh()->code);
        $this->assertTrue(Notification::where('user_id', $this->sales->id)->where('type', 'order_request_item_renamed')->exists());
    }

    public function test_product_used_by_another_order_is_not_renamed(): void
    {
        $product = Product::factory()->create(['code' => self::OLD, 'name' => self::OLD]);
        $item = $this->line(self::OLD, $product);
        $other = $this->line(self::OLD, $product);

        $this->rename($item)->assertSessionHas('success');

        $item->refresh();
        $this->assertSame(self::OLD, $product->fresh()->code);
        $this->assertSame(self::OLD, $other->fresh()->part_number);
        $this->assertNotSame($product->id, (int) $item->product_id);
        $this->assertSame(self::NEW, $item->product->code);
        $this->assertSame((int) $item->product_id, (int) $item->saleItem->product_id);
    }

    public function test_blocked_cases_leave_the_line_unchanged(): void
    {
        $standard = $this->line('FC-10-F100F-950-02-12', Product::factory()->create(['code' => 'FC-10-F100F-950-02-12']), 'license_renewal_ontime');
        $this->rename($standard)->assertSessionHas('error');

        $ordered = $this->line('COTERM A 1', Product::factory()->create(['code' => 'COTERM A 1']));
        $supplier = Supplier::create(['code' => 'FTN', 'name' => 'Fortinet', 'email' => 's@example.com', 'phone' => '0900000000']);
        $po = PurchaseOrder::create(['code' => 'PO-RN', 'supplier_id' => $supplier->id, 'order_date' => now(), 'status' => 'approved']);
        PurchaseOrderItem::create([
            'purchase_order_id' => $po->id, 'sale_order_request_item_id' => $ordered->id, 'product_id' => $ordered->product_id,
            'product_name' => 'COTERM A 1', 'ordered_quantity' => 1, 'quantity' => 1, 'unit' => 'Bộ', 'unit_price' => 1, 'total' => 1,
        ]);
        $this->rename($ordered)->assertSessionHas('error');

        $invoiced = $this->line('COTERM B 1', Product::factory()->create(['code' => 'COTERM B 1']));
        $request = new InvoiceRequest(['tax_name' => 'KH', 'tax_address' => 'HN', 'tax_code' => '01', 'seller_name' => 'A', 'seller_company' => 'B']);
        $request->sale_id = $invoiced->saleItem->sale_id;
        $request->requester_id = $this->sales->id;
        $request->status = 'pending';
        $request->save();
        $this->rename($invoiced)->assertSessionHas('error');

        $this->assertSame('FC-10-F100F-950-02-12', $standard->fresh()->part_number);
        $this->assertSame('COTERM A 1', $ordered->fresh()->part_number);
        $this->assertSame('COTERM B 1', $invoiced->fresh()->part_number);

        $free = $this->line('COTERM C 1', Product::factory()->create(['code' => 'COTERM C 1']));
        $this->actingAs($this->sales)->post(route('purchase-requests.items.update-name', $free->id), ['part_number' => 'X Y'])->assertForbidden();
        $this->assertSame('COTERM C 1', $free->fresh()->part_number);
    }
}
