<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Export;
use App\Models\InvoiceRequest;
use App\Models\Notification;
use App\Models\Product;
use App\Models\ProductItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Yêu cầu xuất HĐ → Kế toán được báo, Kho thấy ngay phiếu xuất "Chờ KT xuất hóa đơn";
 * Kế toán ghi nhận đã xuất HĐ → phiếu chuyển "Sẵn sàng xuất kho"; tạo YC xuất hàng → Kho được báo.
 */
class InvoiceRequestExportFlowTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $role = Role::firstOrCreate(['slug' => $slug], ['name' => $slug]);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    public function test_invoice_request_creates_export_and_notifies_accountant_and_warehouse(): void
    {
        Gate::before(fn () => true);

        $sales = $this->userWithRole('sales_staff');
        $accountant = $this->userWithRole('accountant');
        $warehouseUser = $this->userWithRole('warehouse_manager');

        $warehouse = Warehouse::create(['name' => 'Kho dự án', 'code' => 'WH_PROJECT', 'type' => 'physical', 'status' => 'active']);
        $product = Product::factory()->create(['code' => 'FG-TEST']);
        foreach (['SN-1', 'SN-2'] as $sku) {
            ProductItem::create([
                'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'sku' => $sku,
                'quantity' => 1, 'status' => ProductItem::STATUS_IN_STOCK, 'cost_usd' => 10,
            ]);
        }

        $customer = new Customer();
        $customer->name = 'Flow Cust';
        $customer->debt_days = 30;
        $customer->tax_code = '0101010101';
        $customer->save();

        $sale = Sale::create([
            'code' => 'SO-FLOW-1', 'type' => 'retail', 'customer_id' => $customer->id, 'customer_name' => $customer->name,
            'user_id' => $sales->id, 'date' => now(), 'subtotal' => 2000000, 'vat' => 8, 'vat_amount' => 160000,
            'total' => 2160000, 'pl_status' => 'approved', 'status' => 'approved',
        ]);
        SaleItem::create([
            'sale_id' => $sale->id, 'product_id' => $product->id, 'product_name' => 'Firewall test',
            'quantity' => 2, 'price' => 1000000, 'total' => 2000000, 'vat' => 8, 'is_from_stock' => true, 'is_service' => false,
        ]);

        $this->actingAs($sales)->post(route('invoice-requests.store', $sale), [
            'tax_name' => 'Flow Cust', 'tax_address' => 'HN', 'tax_code' => '0101010101',
            'seller_name' => 'Sales', 'seller_company' => 'Công ty',
        ])->assertSessionHasNoErrors();

        $invoiceRequest = InvoiceRequest::where('sale_id', $sale->id)->firstOrFail();
        $export = Export::findOrFail($invoiceRequest->export_id);
        $this->assertSame('pending_invoice', $export->status);
        $this->assertEquals(2, (int) $export->items()->sum('quantity'));
        $this->assertTrue(Notification::where('user_id', $accountant->id)->where('title', 'like', 'Yêu cầu xuất hóa đơn mới%')->exists());
        $this->assertTrue(Notification::where('user_id', $warehouseUser->id)->where('title', 'like', 'Chuẩn bị hàng%')->exists());

        // File Excel tải được ngay khi có yêu cầu, đúng nội dung và số tiền trên trang chi tiết
        $invoiceRequest->update(['requested_items' => array_map(
            fn ($i) => ['custom_description' => '=Tường lửa FG-TEST'] + $i,
            $invoiceRequest->requested_items
        )]);
        $this->actingAs($sales)->get(route('invoice-requests.show', $invoiceRequest))->assertOk()
            ->assertSee(route('invoice-requests.excel', $invoiceRequest))->assertSee('=Tường lửa FG-TEST')->assertSee('2,160,000 đ');
        $response = $this->get(route('invoice-requests.excel', $invoiceRequest))->assertOk();
        $this->assertStringContainsString("YC-xuat-hoa-don-SO-FLOW-1-{$invoiceRequest->id}.xlsx", $response->headers->get('content-disposition'));
        $file = tempnam(sys_get_temp_dir(), 'inv');
        file_put_contents($file, $response->streamedContent());
        $cells = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray(null, false, false);
        unlink($file);
        $text = json_encode($cells, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('SO-FLOW-1', $text);
        $this->assertStringContainsString('"0101010101"', $text);
        $line = collect($cells)->firstWhere(1, 'FG-TEST');
        $this->assertSame('=Tường lửa FG-TEST', $line[3]);
        $this->assertEquals([2, 1000000, '8%', 2000000, 160000, 2160000], array_slice($line, 4));

        // Chưa xuất HĐ thì chưa tạo YC xuất hàng được
        $this->actingAs($sales)->post(route('invoice-requests.notify-warehouse', $invoiceRequest))->assertSessionHas('error');

        // Ghi nhận đã xuất HĐ bắt buộc có số và ngày HĐ
        $this->actingAs($accountant)->post(route('invoice-requests.mark-invoiced', $invoiceRequest), [])
            ->assertSessionHasErrors(['invoice_number', 'invoice_date']);
        $this->actingAs($accountant)->post(route('invoice-requests.mark-invoiced', $invoiceRequest), [
            'invoice_number' => '0001234', 'invoice_date' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame('official_issued', $invoiceRequest->fresh()->status);
        $this->assertSame('pending', $export->fresh()->status);
        $this->assertSame('invoiced', $export->fresh()->invoiceStatus()['key']);

        Notification::where('user_id', $warehouseUser->id)->delete();
        $this->actingAs($sales)->post(route('invoice-requests.notify-warehouse', $invoiceRequest))->assertSessionHas('success');
        $this->assertTrue(Notification::where('user_id', $warehouseUser->id)->where('title', 'like', 'Yêu cầu xuất hàng%')->exists());
        $this->assertSame(1, Export::where('reference_type', 'sale')->where('reference_id', $sale->id)->count());
    }
}
