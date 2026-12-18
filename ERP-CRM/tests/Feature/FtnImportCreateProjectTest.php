<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FtnDealRegImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class FtnImportCreateProjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_rows_not_in_system_create_projects_and_second_import_updates_them(): void
    {
        Supplier::create(['code' => 'FTN', 'name' => 'Fortinet', 'email' => 'ftn@example.com', 'phone' => '0900000000']);
        $sales = User::factory()->create(['email' => 'am@example.com', 'status' => 'active']);

        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle('Opportunity')->fromArray([
            ['Timestamp', 'Distributor AM', 'Project Name', 'End User Name (Vietnamese)', 'End User Name (English)', 'Tax Code', 'Work with', 'SI/EU Company', 'SI/EU PIC Name', 'Deal Type', 'Approval Status', 'Stage', 'Expired date', 'Next step'],
            ['2026-12-01 08:00:00', 'am@example.com', 'Firewall A', 'Công ty A', 'A Corp', '0101234567', 'SI', 'SI One', 'Anh B', 'New buy', 'Approved', '', '2027-01-31', 'Gửi báo giá'],
            ['2026-12-01 08:00:00', 'am@example.com', 'Firewall C', 'Công ty C', 'C Corp', '0107654321', 'EU', '', '', 'Trade up', 'Approved', '', '2027-02-28', 'Demo'],
            ['2026-12-01 08:00:00', 'am@example.com', 'Thiếu MST', 'Công ty D', 'D Corp', '', 'EU', '', '', 'New buy', 'Approved', '', '2027-02-28', 'Demo'],
            ['2026-12-01 08:00:00', 'la@example.com', 'Sales lạ', 'Công ty E', 'E Corp', '0109999999', 'EU', '', '', 'New buy', 'Approved', '', '2027-02-28', 'Demo'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'ftn') . '.xlsx';
        (new Xlsx($book))->save($path);

        try {
            $service = app(FtnDealRegImportService::class);
            $result = $service->parseAndPreview($path);
            $this->assertTrue($result['ok'], $result['error'] ?? '');
            $this->assertCount(2, $result['new_projects']);
            $this->assertCount(2, $result['invalid']);

            $this->assertSame(2, $service->applyCreates($result['new_projects']));

            $withSi = Project::where('name', 'Firewall A')->firstOrFail();
            $this->assertSame('partner', $withSi->collaborate_type);
            $this->assertSame('SI One', $withSi->collaborate_company);
            $this->assertSame($sales->id, $withSi->manager_id);
            $this->assertSame('2027-01-31', $withSi->vendor_quote_valid_until->toDateString());
            $this->assertSame('end_user', Project::where('name', 'Firewall C')->firstOrFail()->collaborate_type);

            // Import lại cùng file: khớp dự án vừa tạo, không tạo trùng
            $again = app(FtnDealRegImportService::class)->parseAndPreview($path);
            $this->assertCount(0, $again['new_projects']);
            $this->assertCount(2, $again['valid']);
        } finally {
            @unlink($path);
        }
    }
}
