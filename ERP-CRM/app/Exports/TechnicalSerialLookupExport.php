<?php

namespace App\Exports;

use App\Models\ProductItem;
use App\Models\Sale;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Tra cứu S/N (kỹ thuật): Company (EU theo SO), Serial Number, Reseller (SI của đơn), Model Name, AM (Sales phụ trách).
 * License áp dụng nhiều thiết bị: mỗi S/N một dòng.
 */
class TechnicalSerialLookupExport implements FromArray, WithHeadings, WithStyles, WithTitle, ShouldAutoSize
{
    public function __construct(private Collection $items)
    {
    }

    public function title(): string
    {
        return 'Detail + AM';
    }

    public function headings(): array
    {
        return ['Company', 'Serial Number', 'Reseller', 'Model Name', 'AM'];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->items as $item) {
            /** @var ProductItem $item */
            $export = $item->export;
            $sale = $export?->sale;
            $sori = $item->sale_order_request_item;

            $eu = trim(explode(' - ', (string) $sori?->eu_name_mst)[0] ?? '');
            if (Sale::isPlaceholderEu($eu)) {
                $eu = '';
            }
            if ($eu === '' && $sale) {
                $eu = trim(explode(' - ', (string) $sale->end_user)[0] ?? '');
            }
            $reseller = trim((string) $sori?->si_name)
                ?: (trim((string) $sale?->si_name_en)
                    ?: ($export?->customer?->name ?: (string) $sale?->customer_name));
            $am = collect([$sale?->user?->name, $sale?->secondaryUser?->name])->filter()->unique()->implode(' / ');

            $serials = $item->isNoSku() ? $item->applied_serials : [$item->sku];
            foreach ($serials ?: [''] as $serial) {
                $rows[] = [$eu, $serial, $reseller, (string) $item->product?->code, $am];
            }
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
