<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Báo cáo đối chiếu file FTN Deal Reg với dự án trong ERP.
 */
class FtnImportReportExport implements WithMultipleSheets
{
    public function __construct(private array $report)
    {
    }

    public function sheets(): array
    {
        return [
            $this->sheet('Dòng bị bỏ qua', ['Tab', 'Dòng trong file', 'Mã / Dự án', 'End User (trong file)', 'Lý do'], array_map(
                fn ($r) => [$r['tab'], $r['row'], $r['identifier'], $r['end_user'] ?? '', $r['reason']],
                $this->report['invalid']
            )),
            $this->sheet('Dòng hợp lệ', ['Tab', 'Dòng trong file', 'Mã FTN', 'End User (trong file)', 'Mã dự án', 'Tên dự án', 'Tình trạng mới', 'Expired date mới'], array_map(
                fn ($r) => [$r['tab'], $r['row'], $r['ftn_project_code'], $r['end_user'] ?? '', $r['project_code'], $r['project_name'], $r['new_status'], $r['new_expired_date_display']],
                $this->report['valid']
            )),
            $this->sheet('Dự án sẽ tạo mới', ['Tab', 'Dòng trong file', 'End User', 'MST', 'Tên dự án', 'Sales phụ trách', 'Tình trạng', 'Expired date'], array_map(
                fn ($r) => [$r['tab'], $r['row'], $r['end_user'] ?? '', $r['tax_code'] ?? '', $r['project_name'] ?? '', $r['sales_name'] ?? '', $r['new_status'] ?? '', $r['new_expired_date_display'] ?? '-'],
                $this->report['new_projects'] ?? []
            )),
            $this->sheet('Không khớp dòng nào', ['Mã dự án', 'Tên dự án', 'End User', 'MST', 'Trạng thái ĐKDA'], array_map(
                fn ($p) => [$p['code'], $p['name'], $p['end_user'], $p['tax_code'], $p['status']],
                $this->report['missing']
            )),
        ];
    }

    private function sheet(string $title, array $headings, array $rows): object
    {
        // StringValueBinder: giữ số 0 đầu của MST và không để dữ liệu từ file chạy thành công thức
        return new class($title, $headings, $rows) extends StringValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithStyles, WithTitle {
            public function __construct(private string $title, private array $headings, private array $rows)
            {
            }

            public function array(): array
            {
                return [$this->headings, ...$this->rows];
            }

            public function title(): string
            {
                return $this->title;
            }

            public function styles(Worksheet $sheet): array
            {
                return [1 => ['font' => ['bold' => true]]];
            }
        };
    }
}
