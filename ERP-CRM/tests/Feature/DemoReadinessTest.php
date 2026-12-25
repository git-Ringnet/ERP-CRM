<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Export;
use App\Models\Product;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\SupplierQuotation;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Các chức năng từng báo lỗi 500 và thao tác lưu chính, chạy với quyền thật.
 */
class DemoReadinessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->roles()->attach($this->role('super_admin'));
        $this->actingAs($this->admin);
    }

    private function role(string $slug): int
    {
        return Role::firstOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 'active'])->id;
    }

    private function customer(): Customer
    {
        return Customer::create(['name' => 'Khách A', 'tax_code' => '0100000001', 'email' => 'a@abc.example', 'phone' => '0900000001', 'type' => 'normal']);
    }

    private function xlsxText($response): string
    {
        $zip = new \ZipArchive();
        $zip->open($response->baseResponse->getFile()->getPathname());
        $text = $zip->getFromName('xl/sharedStrings.xml') . $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        return $text;
    }

    public function test_supplier_export_downloads_excel_with_suppliers_and_contacts(): void
    {
        $noContact = Supplier::create(['code' => 'NCC01', 'name' => 'Hãng Một', 'email' => 'm@abc.example', 'phone' => '0900000002']);
        $withContact = Supplier::create(['code' => 'NCC02', 'name' => 'Hãng Hai', 'email' => 'h@abc.example', 'phone' => '0900000003']);
        $withContact->contacts()->create(['name' => 'Liên hệ Hai', 'phone' => '0900000004']);

        $text = $this->xlsxText($this->get(route('suppliers.export'))->assertOk());

        $this->assertStringContainsString($noContact->name, $text);
        $this->assertStringContainsString('Liên hệ Hai', $text);
        $this->xlsxText($this->get(route('suppliers.export', ['search' => 'NCC01']))->assertOk());
    }

    public function test_customer_debt_export_downloads_excel_with_totals(): void
    {
        $customer = $this->customer();
        $sale = Sale::create(['code' => 'SO-1', 'type' => 'project', 'customer_id' => $customer->id, 'customer_name' => $customer->name, 'date' => now(), 'total' => 1234567]);
        Sale::whereKey($sale->id)->update(['status' => 'approved', 'total' => 1234567, 'paid_amount' => 0, 'debt_amount' => 1234567]);

        $text = $this->xlsxText($this->get(route('customer-debts.export'))->assertOk());

        $this->assertStringContainsString('Khách A', $text);
        $this->assertStringContainsString('1234567', $text);
    }

    public function test_request_export_for_sale_moves_to_pending_admin(): void
    {
        $customer = $this->customer();
        $sale = Sale::create(['code' => 'SO-2', 'type' => 'project', 'customer_id' => $customer->id, 'customer_name' => $customer->name, 'date' => now(), 'total' => 1000, 'user_id' => $this->admin->id]);
        $export = Export::create(['code' => 'XK-2', 'warehouse_id' => Warehouse::firstOrCreate(['code' => 'KHO-TEST'], ['name' => 'Kho test', 'type' => 'physical', 'status' => 'active'])->id, 'customer_id' => $customer->id, 'date' => now(), 'employee_id' => $this->admin->id, 'total_qty' => 0, 'reference_type' => 'sale', 'reference_id' => $sale->id, 'status' => 'draft']);

        $this->post(route('exports.request-export', $export->id))->assertRedirect()->assertSessionMissing('error');
        $this->assertSame('pending_admin', $export->fresh()->status);
    }

    public function test_roles_can_be_assigned_synced_and_revoked(): void
    {
        $user = User::factory()->create();
        $sales = $this->role('sales_staff');
        $accountant = $this->role('accountant');

        $this->post(route('users.roles.assign', $user->id), ['role_id' => $sales])->assertSessionHas('success');
        $this->assertTrue($user->roles()->whereKey($sales)->exists());
        $this->putJson(route('users.roles.sync', $user->id), ['role_ids' => [$sales, $accountant]])->assertOk();
        $this->assertSame(2, $user->roles()->count());
        $this->delete(route('users.roles.revoke', [$user->id, $sales]))->assertSessionHas('success');
        $this->assertSame(1, $user->roles()->count());
    }

    public function test_main_lists_and_create_forms_open(): void
    {
        foreach (['customers', 'suppliers', 'products', 'projects', 'quotations', 'sales', 'purchase-orders', 'imports', 'exports'] as $page) {
            $this->get(route("$page.index"))->assertOk();
            $this->get(route("$page.create"))->assertOk();
        }
    }

    public function test_routes_without_a_page_are_not_server_errors(): void
    {
        foreach (['/reminders', '/milestone-templates', '/supplier-debts/aging', '/activities/create', '/work-schedules/create', '/roles/1', '/users/1/activity-logs'] as $uri) {
            $this->assertContains($this->get($uri)->status(), [404, 405], $uri);
        }
    }

    public function test_supplier_quotation_linked_to_a_request_opens(): void
    {
        $supplier = Supplier::create(['code' => 'NCC03', 'name' => 'Hãng Ba', 'email' => 'b@abc.example', 'phone' => '0900000005']);
        $request = PurchaseRequest::create(['code' => 'YCBG-1', 'title' => 'Yêu cầu', 'deadline' => now()->addDay(), 'status' => 'sent', 'created_by' => $this->admin->id]);
        $quotation = SupplierQuotation::create(['code' => 'BGNCC-1', 'supplier_id' => $supplier->id, 'purchase_request_id' => $request->id, 'quotation_date' => now(), 'valid_until' => now()->addDay(), 'status' => 'pending', 'created_by' => $this->admin->id]);

        $this->get(route('supplier-quotations.show', $quotation->id))->assertOk()->assertSee('YCBG-1');
    }
}
