<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PoTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PoTemplateEditorTest extends TestCase
{
    use RefreshDatabase;

    private function editor(array $extra = []): User
    {
        $user = User::factory()->create();
        foreach (['edit_suppliers', 'view_all_purchase_orders', ...$extra] as $slug) {
            $permission = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'test', 'action' => $slug]);
            $user->directPermissions()->syncWithoutDetaching([$permission->id => ['assigned_by' => $user->id]]);
        }

        return $user;
    }

    private function supplier(string $name): Supplier
    {
        return Supplier::create(['code' => 'T' . uniqid(), 'name' => $name, 'email' => uniqid() . '@example.com', 'phone' => '0900000000']);
    }

    private function save(Supplier $supplier, string $type, array $content)
    {
        return $this->putJson(route('suppliers.po-config.update', $supplier), ['template_type' => $type, 'payload' => json_encode($content)]);
    }

    private function cells(PurchaseOrder $po, string $exportClass): array
    {
        $file = tempnam(sys_get_temp_dir(), 'po');
        file_put_contents($file, Excel::raw(new $exportClass($po), \Maatwebsite\Excel\Excel::XLSX));
        $rows = IOFactory::createReader('Xlsx')->load($file)->getActiveSheet()->toArray(null, false, false);
        unlink($file);

        return array_map(fn ($row) => trim(implode(' ', array_filter($row, fn ($v) => $v !== null && $v !== ''))), $rows);
    }

    public function test_fortinet_without_config_opens_with_fortinet_template(): void
    {
        $this->actingAs($this->editor());
        $supplier = $this->supplier('Fortinet');

        $this->get(route('suppliers.po-config', $supplier))->assertOk()
            ->assertViewHas('type', 'fortinet');

        $json = $this->postJson(route('suppliers.po-config.preview', $supplier), ['template_type' => 'fortinet'])->assertOk()->json();
        $this->assertStringContainsString('data-key="seller_bank_account"', $json['html']);
        $this->assertSame(PoTemplate::defaultNotes('fortinet'), $json['notes']);
        $this->assertDatabaseCount('supplier_po_configs', 0);
    }

    public function test_saved_changes_reach_excel_of_that_supplier_only(): void
    {
        $this->actingAs($this->editor());
        $supplier = $this->supplier('Fortinet');
        $notes = PoTemplate::defaultNotes('fortinet');
        array_splice($notes, 3, 1); // bỏ dòng Website
        $notes[] = ['type' => 'heading', 'label' => 'Penalty', 'value' => '', 'half' => false];
        $notes[] = ['type' => 'pair', 'label' => 'Rate:', 'value' => '0.1% - {po_code}', 'half' => false];

        $this->save($supplier, 'fortinet', [
            'seller' => ['seller_contact' => 'NEW CONTACT'],
            'texts' => ['company.buyer_contact' => 'NEW BUYER', 'lbl_buyer_contact' => '-Attention'],
            'notes' => $notes,
        ])->assertOk();

        $supplier->refresh();
        $this->assertSame('4040006199', $supplier->poConfig->seller_bank_account); // giữ thông tin mặc định

        $rows = $this->cells(PoTemplate::sampleOrder($supplier), \App\Exports\FortinetPurchaseOrderExport::class);
        $this->assertContains('-Attention: NEW BUYER Contact : NEW CONTACT', $rows);
        $this->assertContains('8 Penalty', $rows);
        $this->assertContains('Rate: 0.1% - PO-MAU', $rows);
        $this->assertNotContains('Website:', $rows);

        $other = $this->cells(PoTemplate::sampleOrder($this->supplier('Fortinet khác')), \App\Exports\FortinetPurchaseOrderExport::class);
        $this->assertContains('Website:', $other);
        $this->assertStringNotContainsString('NEW BUYER', implode("\n", $other));
    }

    public function test_fortinet_always_uses_its_own_form(): void
    {
        $this->actingAs($this->editor());
        $supplier = $this->supplier('Fortinet');
        // Đã bị lưu nhầm sang mẫu chung, thông tin người bán trống
        $supplier->poConfig()->create(['template_type' => 'sale_contract', 'seller_name' => 'Fortinet']);

        $this->get(route('suppliers.po-config', $supplier))->assertOk()->assertViewHas('type', 'fortinet')->assertDontSee('SALE CONTRACT (chung)');
        $rows = implode("\n", $this->cells(PoTemplate::sampleOrder($supplier->refresh()), \App\Exports\FortinetPurchaseOrderExport::class));
        $this->assertStringContainsString('FORTINET INC', $rows);
        $this->assertStringContainsString('4040006199', $rows);

        $this->save($supplier, 'sale_contract', ['seller' => ['seller_contact' => 'NEW CONTACT']])->assertOk();
        $config = $supplier->refresh()->poConfig;
        $this->assertSame(['fortinet', 'NEW CONTACT', '4040006199'], [$config->template_type, $config->seller_contact, $config->seller_bank_account]);
        $this->assertDatabaseCount('supplier_po_configs', 1);
    }

    public function test_excel_keeps_amounts_when_opened_without_recalculation(): void
    {
        $this->actingAs($this->editor());
        foreach (['Fortinet' => \App\Exports\FortinetPurchaseOrderExport::class, 'Vendor A' => \App\Exports\SaleContractPurchaseOrderExport::class] as $name => $class) {
            $file = tempnam(sys_get_temp_dir(), 'po');
            file_put_contents($file, Excel::raw(new $class(PoTemplate::sampleOrder($this->supplier($name))), \Maatwebsite\Excel\Excel::XLSX));
            $formulas = 0;
            $sheet = IOFactory::createReader('Xlsx')->load($file)->getActiveSheet();
            foreach ($sheet->getCoordinates() as $at) {
                if ($sheet->getCell($at)->isFormula()) {
                    $formulas++;
                    $this->assertGreaterThan(0, (float) $sheet->getCell($at)->getOldCalculatedValue(), "$name $at");
                }
            }
            unlink($file);
            $this->assertGreaterThan(0, $formulas, $name);
        }
    }

    public function test_sale_contract_terms_and_reset(): void
    {
        $this->actingAs($this->editor());
        $supplier = $this->supplier('Vendor A');
        $notes = PoTemplate::defaultNotes('sale_contract');
        $notes[3]['value'] = 'NET 60 <b>DAYS</b>';

        $this->save($supplier, 'sale_contract', ['seller' => ['seller_name' => 'VENDOR A LTD'], 'texts' => [], 'notes' => $notes])->assertOk();
        $rows = $this->cells(PoTemplate::sampleOrder($supplier->refresh()), \App\Exports\SaleContractPurchaseOrderExport::class);
        $this->assertContains('2. Delivery time: ASAP 3. Payment term: NET 60 <b>DAYS</b>', $rows);
        $this->assertContains('confirm by VENDOR A LTD TECH HORIZON CORP', $rows);

        // Trùng mẫu gốc thì không lưu riêng, để sau này theo mẫu gốc
        $this->save($supplier, 'sale_contract', ['seller' => [], 'texts' => [], 'notes' => PoTemplate::defaultNotes('sale_contract')])->assertOk();
        $this->assertNull($supplier->refresh()->poConfig->template_texts);
        $this->assertSame('VENDOR A LTD', $supplier->poConfig->seller_name);
    }

    public function test_invalid_content_and_permission_are_rejected(): void
    {
        $supplier = $this->supplier('Vendor B');
        $this->actingAs(User::factory()->create());
        $this->save($supplier, 'fortinet', [])->assertForbidden();
        $this->postJson(route('suppliers.po-config.preview', $supplier), ['template_type' => 'fortinet'])->assertForbidden();

        $this->actingAs($this->editor());
        $this->save($supplier, 'fortinet', ['texts' => ['title' => '=1+1']])->assertStatus(422);
        $this->save($supplier, 'fortinet', ['notes' => [['type' => 'khac', 'label' => '', 'value' => '']]])->assertStatus(422);
        $this->save($supplier, 'fortinet', ['seller' => ['supplier_id' => '1']])->assertStatus(422);
        $this->assertDatabaseCount('supplier_po_configs', 0);
    }

    public function test_header_banner_can_be_replaced_and_needs_settings_permission(): void
    {
        $url = route('settings.po-company.update');
        $image = fn (string $name) => ['header_banner' => \Illuminate\Http\UploadedFile::fake()->image($name, 600, 100)];

        $this->actingAs($this->editor());
        $this->put($url, $image('a.png'), ['Accept' => 'application/json'])->assertForbidden();

        $this->actingAs($this->editor(['edit_settings']));

        $this->put($url, ['header_banner' => \Illuminate\Http\UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')], ['Accept' => 'application/json'])->assertStatus(422);
        $before = \App\Models\PoCompanyConfig::getConfig()->buyer_name;
        $this->put($url, $image('a.png'), ['Accept' => 'application/json'])->assertOk();

        $company = \App\Models\PoCompanyConfig::getConfig();
        try {
            $this->assertSame($before, $company->buyer_name);
            $this->assertSame($company->header_banner_path, PoTemplate::for($this->supplier('Vendor C'))->bannerPath());
        } finally {
            @unlink(public_path($company->header_banner_path));
        }
    }
}
