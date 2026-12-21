<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Tab "Theo dõi PO (theo hãng)" phải khớp từng ô với file Excel cùng bộ lọc. */
class PurchaseOrderLedgerTabTest extends TestCase
{
    use RefreshDatabase;

    private array $suppliers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $user->roles()->attach($role->id);
        $this->actingAs($user);

        foreach (['Fortinet', 'TP-Link'] as $i => $name) {
            $this->suppliers[$name] = Supplier::create(['code' => "S{$i}", 'name' => $name, 'email' => "s{$i}@example.com", 'phone' => '0900000000']);
        }
        $this->makePo('PO-Q3', 'Fortinet', '2026-09-15', 'sent', 1234.5, 'Gộp <b>đơn</b>');
        $this->makePo('PO-Q4', 'Fortinet', '2026-12-02', 'sent', 90);
        $this->makePo('PO-TP', 'TP-Link', '2026-12-03', 'sent', 0);
        $this->makePo('PO-WAIT', 'Fortinet', '2026-12-04', 'pending_approval', 90);
    }

    private function makePo(string $code, string $supplier, string $date, string $status, float $price, ?string $note = null): void
    {
        PurchaseOrder::create([
            'code' => $code, 'supplier_id' => $this->suppliers[$supplier]->id, 'order_date' => $date, 'status' => $status,
            'created_by' => auth()->id(), 'note' => $note, 'cpq_number' => 'CPQ-' . $code,
        ])->items()->create([
            'product_name' => "FG-60F {$code} & 1 YEAR", 'quantity' => 2, 'ordered_quantity' => 2, 'unit' => 'Cái',
            'warehouse_unit_price' => 100, 'discount_percent' => 10, 'unit_price' => $price, 'total' => $price * 2,
        ]);
    }

    /** @return array<int, array<int, array<int, string>>> bảng => dòng => ô */
    private function tabTables(array $query): array
    {
        $html = $this->get(route('purchase-reports.po-ledger', $query))->assertOk()->getContent();
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $tables = [];
        foreach ($doc->getElementsByTagName('table') as $table) {
            $rows = [];
            foreach ($table->getElementsByTagName('tr') as $tr) {
                $cells = [];
                foreach ($tr->childNodes as $cell) {
                    if ($cell instanceof \DOMElement) {
                        $cells[] = trim($cell->textContent);
                    }
                }
                // Dòng báo trống chỉ có trên trang, file Excel để trống
                if ($cells !== ['Không có note nào']) {
                    $rows[] = $cells;
                }
            }
            $tables[] = $rows;
        }

        return $tables;
    }

    private function excelTables(array $query): array
    {
        $file = tempnam(sys_get_temp_dir(), 'ledger');
        file_put_contents($file, $this->get(route('purchase-reports.export', ['report_type' => 'po_ledger'] + $query))->assertOk()->streamedContent());
        $book = IOFactory::createReader('Xlsx')->load($file);
        @unlink($file);

        $tables = [];
        foreach ($book->getAllSheets() as $sheet) {
            $isNote = $sheet->getTitle() === 'Note';
            $rows = [];
            foreach ($isNote ? range(1, $sheet->getHighestRow()) : array_merge([3], range(5, max(5, $sheet->getHighestRow()))) as $r) {
                $row = [];
                foreach (range($isNote ? 'A' : 'B', $isNote ? 'F' : 'U') as $col) {
                    $value = $sheet->getCell("{$col}{$r}")->getValue();
                    if (is_numeric($value) && !$isNote && $r > 3) {
                        $value = match (true) {
                            in_array($col, ['M', 'O', 'P'], true) => $value == 0 ? '-' : '$' . number_format($value, 2),
                            $col === 'N' => number_format($value * 100, 2) . '%',
                            $col === 'H' => \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value)->format('d/m/Y'),
                            default => $value,
                        };
                    }
                    $row[] = trim((string) $value);
                }
                $rows[] = str_starts_with($row[0], 'Quý') ? [$row[0]] : $row;
            }
            $tables[] = $rows;
        }

        return $tables;
    }

    public function test_tab_matches_excel_for_the_same_filters(): void
    {
        Gate::before(fn () => true);
        $range = ['date_from' => '2026-07-01', 'date_to' => '2026-12-31'];

        $all = $this->tabTables($range);
        $this->assertSame($this->excelTables($range), $all);
        $this->assertCount(3, $all); // Fortinet, TP-Link, Note
        $this->assertSame(['Quý III/2026'], $all[0][1]);
        $this->assertSame(['Quý IV/2026'], $all[0][3]);
        $this->assertStringNotContainsString('PO-WAIT', json_encode($all));

        foreach ([
            $range + ['supplier_id' => $this->suppliers['TP-Link']->id],
            ['date_from' => '2026-12-01', 'date_to' => '2026-12-31'],
        ] as $query) {
            $this->assertSame($this->excelTables($query), $this->tabTables($query));
        }
    }

    public function test_page_has_tab_and_keeps_it_open_after_filtering(): void
    {
        Gate::before(fn () => true);
        $this->get(route('purchase-reports.index', ['tab' => 'po-ledger', 'supplier_id' => $this->suppliers['Fortinet']->id]))
            ->assertOk()
            ->assertSee('data-tab="po-ledger"', false)
            ->assertSee('id="activeReportTab" value="po-ledger"', false)
            ->assertSee('po-ledger?supplier_id=' . $this->suppliers['Fortinet']->id, false);
        $this->get(route('purchase-reports.po-ledger', ['date_from' => '2020-01-01', 'date_to' => '2020-01-31']))
            ->assertOk()->assertSee('Không có PO nào');
    }

    public function test_tab_needs_report_permission(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('purchase-reports.po-ledger'))->assertForbidden();
    }
}
