<?php

namespace App\Exports;

use App\Models\ExportItem;
use App\Models\ImportItem;
use App\Models\InvoiceRequest;
use App\Models\PurchaseOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sổ theo dõi PO theo mẫu PO Team ("Theo dõi doanh số & thanh toán"):
 * mỗi hãng một sheet, mỗi dòng sản phẩm của PO một dòng, nhóm theo Quý; kèm sheet Note
 * ghi nhận note của Sales / PO Team theo từng SO.
 * File Excel và tab "Theo dõi PO" trên Báo cáo mua hàng cùng lấy dữ liệu từ data().
 */
class PurchaseOrderLedgerExport
{
    public const HEADERS = [
        'B' => ['Stt', 5.3],
        'C' => ['CPQ', 13],
        'D' => ['Tình trạng XHĐ', 13],
        'E' => ['Hàng đã nhập kho', 11],
        'F' => ['Xuất thực', 9],
        'G' => ['Số PO', 18],
        'H' => ['Ngày PO', 11],
        'I' => ['Hàng hóa', 30],
        'J' => ['SL', 6],
        'K' => ['S.N', 22],
        'L' => ['Quote ID', 14],
        'M' => ['ListPrice', 13],
        'N' => ['Discount', 9],
        'O' => ['Unit Price', 13],
        'P' => ['Thành Tiền', 14],
        'Q' => ['Expired date', 16],
        'R' => ['Khách hàng', 36],
        'S' => ['Ghi chú', 40],
        'T' => ['Partner', 26],
        'U' => ['EU', 30],
    ];

    public const NOTE_HEADERS = ['A' => ['STT', 6], 'B' => ['Mã SO', 20], 'C' => ['Số PO', 22], 'D' => ['Hãng', 14], 'E' => ['Người note', 28], 'F' => ['Nội dung note', 80]];

    // Ghim ký hiệu USD ([$$-409]); dùng mã Accounting có sẵn Excel sẽ đổi theo vùng máy (vd ra £)
    private const MONEY_USD = '_([$$-409]* #,##0.00_);_([$$-409]* \(#,##0.00\);_([$$-409]* "-"??_);_(@_)';
    private const MONEY_VND = '#,##0" ₫";-#,##0" ₫";"-"';

    public function __construct(
        private string $dateFrom,
        private string $dateTo,
        private ?string $supplierId = null,
        private array $productIds = [],
        private array $excludedStatuses = ['cancelled', 'draft', 'pending_approval'],
    ) {
    }

    /**
     * @return array{sheets: array<int, array{title: string, heading: string, rows: array}>, notes: array}
     */
    public function data(): array
    {
        $orders = $this->orders();
        $exported = $this->exportedQuantities($orders);
        $imported = $this->importedQuantities($orders);
        $invoicedSaleIds = $this->invoicedSaleIds($orders);

        $bySupplier = $orders->groupBy('supplier_id')->sortBy(fn ($pos) => mb_strtolower($pos->first()->supplier->name ?? ''));
        $usedTitles = [];
        $sheets = [];
        foreach ($bySupplier as $pos) {
            $vendor = $pos->first()->supplier->name ?? 'Khác';
            $sheets[] = [
                'title' => $this->sheetTitle($vendor, $usedTitles),
                'heading' => $this->heading($vendor),
                'rows' => $this->vendorRows($pos, $exported, $imported, $invoicedSaleIds),
            ];
        }

        if (!$sheets) {
            $sheets[] = ['title' => 'P.O', 'heading' => $this->heading('CÁC HÃNG'), 'rows' => []];
        }

        return ['sheets' => $sheets, 'notes' => $this->notes($orders)];
    }

    public function build(): Spreadsheet
    {
        $data = $this->data();

        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        $book->getDefaultStyle()->getFont()->setName('Arial')->setSize(8);

        foreach ($data['sheets'] as $vendorSheet) {
            $sheet = $book->createSheet();
            $sheet->setTitle($vendorSheet['title']);
            $this->fillVendorSheet($sheet, $vendorSheet['heading'], $vendorSheet['rows']);
        }

        $this->fillNoteSheet($book->createSheet(), $data['notes']);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    private function orders(): Collection
    {
        $productIds = $this->productIds;

        return PurchaseOrder::query()
            ->whereNotIn('status', $this->excludedStatuses)
            ->whereBetween('order_date', [$this->dateFrom, $this->dateTo])
            ->when($this->supplierId, fn ($q) => $q->where('supplier_id', $this->supplierId))
            ->when(!empty($productIds), fn ($q) => $q->whereHas('items', fn ($i) => $i->whereIn('product_id', $productIds)))
            ->with([
                'supplier', 'currency', 'creator',
                'sale.customer', 'sale.user', 'sale.endUserRecord',
                'items' => fn ($q) => $q->when(!empty($productIds), fn ($i) => $i->whereIn('product_id', $productIds))->orderBy('id'),
                'items.product',
                'items.saleOrderRequestItem.saleOrderRequest.sale.customer',
                'items.saleOrderRequestItem.saleOrderRequest.sale.user',
                'items.saleOrderRequestItem.saleOrderRequest.sale.endUserRecord',
                'items.saleOrderRequestItem.saleOrderRequest.creator',
                'items.saleOrderRequestItem.saleOrderRequest.representativeUser',
            ])
            ->orderBy('order_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Số lượng đã xuất kho thực tế cho khách theo [sale_id][product_id] (phiếu xuất đã hoàn thành).
     */
    private function exportedQuantities(Collection $orders): array
    {
        $saleIds = $this->saleIds($orders);
        if ($saleIds->isEmpty()) {
            return [];
        }

        $rows = ExportItem::query()
            ->join('exports', 'exports.id', '=', 'export_items.export_id')
            ->where('exports.reference_type', 'sale')
            ->whereIn('exports.reference_id', $saleIds)
            ->where('exports.status', 'completed')
            ->groupBy('exports.reference_id', 'export_items.product_id')
            ->selectRaw('exports.reference_id as sale_id, export_items.product_id, SUM(export_items.quantity) as qty')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[$row->sale_id][$row->product_id] = (float) $row->qty;
        }

        return $result;
    }

    /**
     * SO của dòng PO: lấy qua yêu cầu đặt hàng, nếu PO tạo thẳng từ SO thì lấy SO gắn trên PO.
     */
    private function saleOf(PurchaseOrder $po, $item)
    {
        return $item->saleOrderRequestItem?->saleOrderRequest?->sale ?? $po->sale;
    }

    private function saleIds(Collection $orders): Collection
    {
        return $orders->flatMap(fn ($po) => $po->items->map(fn ($i) => $this->saleOf($po, $i)?->id))
            ->filter()->unique()->values();
    }

    /**
     * Số lượng Kho đã duyệt nhập theo [po_id][product_id] (phiếu nhập tự sinh từ PO, trạng thái Hoàn thành).
     */
    private function importedQuantities(Collection $orders): array
    {
        $poIds = $orders->pluck('id')->filter()->values();
        if ($poIds->isEmpty()) {
            return [];
        }

        $rows = ImportItem::query()
            ->join('imports', 'imports.id', '=', 'import_items.import_id')
            ->where('imports.reference_type', 'purchase_order')
            ->whereIn('imports.reference_id', $poIds)
            ->where('imports.status', 'completed')
            ->groupBy('imports.reference_id', 'import_items.product_id')
            ->selectRaw('imports.reference_id as po_id, import_items.product_id, SUM(import_items.quantity) as qty')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[$row->po_id][$row->product_id] = (float) $row->qty;
        }

        return $result;
    }

    private function invoicedSaleIds(Collection $orders): array
    {
        $saleIds = $this->saleIds($orders);

        return $saleIds->isEmpty() ? [] : InvoiceRequest::whereIn('sale_id', $saleIds)
            ->where('status', 'official_issued')
            ->pluck('sale_id')->unique()->flip()->all();
    }

    private function heading(string $vendor): string
    {
        $from = Carbon::parse($this->dateFrom);
        $to = Carbon::parse($this->dateTo);
        $period = $from->year === $to->year ? (string) $to->year : $from->format('d/m/Y') . ' - ' . $to->format('d/m/Y');

        return 'THEO DÕI DOANH SỐ & THANH TOÁN VỚI ' . mb_strtoupper($vendor) . ' - ' . $period;
    }

    /**
     * Mỗi phần tử là một dòng của sheet: dòng nhóm ['quarter' => ...] hoặc dòng sản phẩm ['values' => [cột => giá trị], ...].
     */
    private function vendorRows(Collection $pos, array &$exported, array &$imported, array $invoicedSaleIds): array
    {
        $rows = [];
        $stt = 0;
        $currentQuarter = null;
        foreach ($pos as $po) {
            $date = $po->order_date ? Carbon::parse($po->order_date) : null;
            $quarter = $date ? 'Quý ' . ['I', 'II', 'III', 'IV'][$date->quarter - 1] . '/' . $date->year : 'Chưa có ngày PO';
            if ($quarter !== $currentQuarter) {
                $currentQuarter = $quarter;
                $rows[] = ['quarter' => $quarter];
            }

            $poIsVnd = $po->isVndPriced();
            foreach ($po->items as $item) {
                $sori = $item->saleOrderRequestItem;
                $sor = $sori?->saleOrderRequest;
                $sale = $this->saleOf($po, $item);
                $qty = (float) $item->quantity;
                $qty = floor($qty) == $qty ? (int) $qty : $qty;

                $exportedQty = 0;
                if ($sale && $item->product_id && !empty($exported[$sale->id][$item->product_id])) {
                    $exportedQty = min($qty, $exported[$sale->id][$item->product_id]);
                    $exported[$sale->id][$item->product_id] -= $exportedQty;
                }

                // Hàng đã nhập kho: tính theo phiếu nhập Kho đã duyệt (mọi loại hàng, không chỉ HW).
                // PO đã bấm nhận nhưng Kho chưa duyệt phiếu nhập thì ghi "Chờ nhập kho".
                $stocked = 0;
                if ($item->product_id && !empty($imported[$po->id][$item->product_id])) {
                    $stocked = min($qty, $imported[$po->id][$item->product_id]);
                    $imported[$po->id][$item->product_id] -= $stocked;
                }
                $received = (float) $item->received_quantity;
                if ($stocked >= $qty && $qty > 0) {
                    $receivedMark = '✓';
                } elseif ($stocked > 0) {
                    $receivedMark = $this->num($stocked) . '/' . $this->num($qty);
                } elseif ($received > 0) {
                    $receivedMark = 'Chờ nhập kho';
                } else {
                    $receivedMark = '';
                }

                $goods = $item->product_name ?: ($sori?->part_number ?: ($item->product->code ?? ''));
                $partner = $sori?->si_name ?: ($sale?->si_name_en ?: null);
                $endUser = $sori?->eu_name_mst ?: ($sale?->eu_name ?: ($sale?->endUserRecord?->name ?: null));
                $requester = $sor?->representative_name ?: ($sor?->representativeUser?->name ?: ($sor?->creator?->name ?: $sale?->user?->name));

                $values = [
                    'B' => ++$stt,
                    'C' => $po->cpq_number,
                    'D' => $sale ? (isset($invoicedSaleIds[$sale->id]) ? 'Đã xuất HĐ' : 'Chưa xuất HĐ') : '',
                    'E' => $receivedMark,
                    'F' => $exportedQty > 0 ? $exportedQty : null,
                    'G' => $po->code,
                    'H' => $date?->copy()->startOfDay(),
                    'I' => $goods,
                    'J' => $qty,
                    'K' => $this->serials($sori?->serial_number ?: $item->serial_number),
                    'L' => $po->quote_id,
                    'M' => (float) $item->warehouse_unit_price ?: null,
                    'N' => (float) $item->discount_percent ? (float) $item->discount_percent / 100 : null,
                    'O' => (float) $item->unit_price,
                    'P' => (float) $item->total,
                    'Q' => $this->expiredDate($sori),
                    'R' => $sale?->customer_name ?: ($sale?->customer?->name ?? ''),
                    'S' => $this->shortNote($goods, $partner, $endUser, $requester),
                    'T' => $partner,
                    'U' => $endUser,
                ];
                $rows[] = [
                    'po_id' => $po->id,
                    'values' => $values,
                    // Loại tiền giá nhập PO Team chọn (PO cũ đã được nhận diện theo đơn giá khi thêm cột price_currency)
                    'is_vnd' => $poIsVnd,
                    'fully_stocked' => $receivedMark === '✓',
                ];
            }

            foreach ($this->costLines($po) as [$label, $amount]) {
                $rows[] = [
                    'po_id' => $po->id,
                    'values' => ['G' => $po->code, 'H' => $date?->copy()->startOfDay(), 'I' => $label, 'P' => $amount]
                        + array_fill_keys(array_keys(self::HEADERS), null),
                    'is_vnd' => $poIsVnd,
                    'fully_stocked' => false,
                    'is_cost' => true,
                ];
            }
        }

        return $rows;
    }

    /**
     * Chiết khấu, phí vận chuyển, chi phí khác tính trên cả PO: thêm thành dòng riêng để cộng cột Thành Tiền
     * ra đúng tổng PO (chưa VAT). Đang lọc theo sản phẩm thì bảng chỉ có một phần PO nên không thêm.
     */
    private function costLines(PurchaseOrder $po): array
    {
        if ($this->productIds) {
            return [];
        }

        $discount = (float) $po->discount_percent;

        return array_values(array_filter([
            ['Chiết khấu' . ($discount ? ' (' . $this->num($discount) . '%)' : ''), -1 * (float) $po->discount_amount],
            ['Phí vận chuyển', (float) $po->shipping_cost],
            ['Chi phí khác', (float) $po->other_cost],
        ], fn ($line) => round($line[1], 2) != 0));
    }

    private function fillVendorSheet(Worksheet $sheet, string $heading, array $rows): void
    {
        $sheet->setShowGridlines(false);
        $sheet->getColumnDimension('A')->setWidth(2.2);
        foreach (self::HEADERS as $col => [$label, $width]) {
            $sheet->getColumnDimension($col)->setWidth($width);
            $sheet->setCellValue("{$col}3", $label);
            $sheet->mergeCells("{$col}3:{$col}4");
        }

        $sheet->setCellValue('A1', $heading);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(11);

        $head = $sheet->getStyle('B3:U4');
        $head->getFont()->setBold(true);
        $head->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DDEBF7');
        $head->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $head->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getRowDimension(3)->setRowHeight(23);
        $sheet->freezePane('A5');

        $row = 5;
        foreach ($rows as $line) {
            if (isset($line['quarter'])) {
                $sheet->setCellValue("B{$row}", $line['quarter']);
                $sheet->mergeCells("B{$row}:U{$row}");
                $style = $sheet->getStyle("B{$row}:U{$row}");
                $style->getFont()->setBold(true)->setSize(12);
                $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF2CC');
                $style->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN);
                $sheet->getRowDimension($row)->setRowHeight(22);
                $row++;
                continue;
            }

            foreach ($line['values'] as $col => $value) {
                if ($value instanceof \DateTimeInterface) {
                    $value = \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel($value);
                }
                if ($value !== null && $value !== '') {
                    $sheet->setCellValueExplicit("{$col}{$row}", $value, is_string($value)
                        ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                        : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
                }
            }
            $money = $line['is_vnd'] ? self::MONEY_VND : self::MONEY_USD;
            $sheet->getStyle("M{$row}")->getNumberFormat()->setFormatCode($money);
            $sheet->getStyle("O{$row}:P{$row}")->getNumberFormat()->setFormatCode($money);
            $sheet->getStyle("N{$row}")->getNumberFormat()->setFormatCode('0.00%');
            $sheet->getStyle("H{$row}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            if (!empty($line['is_cost'])) {
                $sheet->getStyle("G{$row}:P{$row}")->getFont()->setItalic(true);
            }
            if ($line['fully_stocked']) {
                $sheet->getStyle("E{$row}")->getFont()->setBold(true)->getColor()->setRGB('15803D');
            }
            $row++;
        }

        if ($row > 5) {
            $body = $sheet->getStyle('B5:U' . ($row - 1));
            $body->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $body->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            foreach (['B', 'C', 'D', 'E', 'F', 'G', 'H', 'J', 'L', 'N', 'Q'] as $col) {
                $sheet->getStyle("{$col}5:{$col}" . ($row - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $sheet->setAutoFilter('B4:U' . ($row - 1));
        }
    }

    private function notes(Collection $orders): array
    {
        $notes = [];
        $seenSor = [];
        foreach ($orders as $po) {
            $soCodes = collect();
            foreach ($po->items as $item) {
                $sori = $item->saleOrderRequestItem;
                $sor = $sori?->saleOrderRequest;
                $soCode = $sor?->sale?->code ?: ($sor?->code ?: $po->sale?->code);
                if ($soCode) {
                    $soCodes->push($soCode);
                }
                $salesName = $sor?->representative_name ?: ($sor?->representativeUser?->name ?: ($sor?->creator?->name ?: $sor?->sale?->user?->name));

                if ($sor && !isset($seenSor[$sor->id]) && filled(trim((string) $sor->note))) {
                    $seenSor[$sor->id] = true;
                    $notes[] = [$soCode, $po->code, $po->supplier->name ?? '', 'Sales note' . ($salesName ? ' - ' . $salesName : ''), trim($sor->note)];
                }
                if ($sori && filled(trim((string) $sori->note))) {
                    $notes[] = [$soCode, $po->code, $po->supplier->name ?? '', 'Sales note' . ($salesName ? ' - ' . $salesName : ''), ($sori->part_number ? $sori->part_number . ': ' : '') . trim($sori->note)];
                }
            }

            $poNote = $this->cleanPoNote($po->note);
            if ($poNote !== '') {
                $notes[] = [$soCodes->unique()->implode(', '), $po->code, $po->supplier->name ?? '', 'PO note' . ($po->creator?->name ? ' - ' . $po->creator->name : ''), $poNote];
            }
        }

        return $notes;
    }

    private function fillNoteSheet(Worksheet $sheet, array $notes): void
    {
        $sheet->setTitle('Note');
        $sheet->setShowGridlines(false);
        foreach (self::NOTE_HEADERS as $col => [$label, $width]) {
            $sheet->setCellValue("{$col}1", $label);
            $sheet->getColumnDimension($col)->setWidth($width);
        }
        $head = $sheet->getStyle('A1:F1');
        $head->getFont()->setBold(true);
        $head->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DDEBF7');
        $head->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->freezePane('A2');

        $row = 2;
        foreach ($notes as $i => $note) {
            $sheet->setCellValue("A{$row}", $i + 1);
            foreach (['B', 'C', 'D', 'E', 'F'] as $k => $col) {
                $sheet->setCellValueExplicit("{$col}{$row}", (string) $note[$k], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $row++;
        }
        $last = max(1, $row - 1);
        $sheet->getStyle("A1:F{$last}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("A2:F{$last}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $sheet->getStyle("A2:A{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        if ($row > 2) {
            $sheet->setAutoFilter("A1:F{$last}");
        }
    }

    /**
     * Ghi chú nhanh: [Tên sản phẩm rút gọn] [thời hạn 1y/2y/3y] - [Reseller] - [End user] - [Người yêu cầu đơn hàng]
     */
    private function shortNote(string $goods, ?string $partner, ?string $endUser, ?string $requester): string
    {
        $term = null;
        if (preg_match('/\b(\d+)\s*(?:YEARS?|YRS?|NĂM|Y)\b/iu', $goods, $m)) {
            $term = $m[1] . 'y';
        } elseif (preg_match('/\b(12|24|36|48|60)\s*(?:MONTHS?|THÁNG|M)\b/iu', $goods, $m)) {
            $term = ((int) $m[1] / 12) . 'y';
        } elseif (preg_match('/-\s*(12|24|36|48|60)$/', trim($goods), $m)) {
            $term = ((int) $m[1] / 12) . 'y';
        }

        // Tên rút gọn: bỏ phần S/N, ngày, thời hạn ở sau (vd "COTERM UTP - 2 YEARS - FGT81F..." -> "COTERM UTP")
        $short = trim(preg_split('/\s+[-+]\s+/u', $goods)[0] ?? $goods);
        if ($term && preg_match('/-\s*(12|24|36|48|60)$/', $short)) {
            $short = trim(preg_replace('/-\s*(12|24|36|48|60)$/', '', $short));
        }

        $euName = $endUser ? trim(preg_replace('/\s+-\s+[\d\-]{8,}$/', '', $endUser)) : null;

        return collect([trim($short . ($term ? ' ' . $term : '')), $partner, $euName, $requester])
            ->map(fn ($v) => trim((string) $v))->filter()->implode(' - ');
    }

    /**
     * S/N giữ nguyên theo dòng Sales gửi: một dòng nhiều serial thì ghi chung một ô, cách nhau dấu phẩy.
     */
    private function serials($value): ?string
    {
        if (is_array($value)) {
            $list = $value;
        } else {
            $value = trim((string) $value);
            if ($value === '') {
                return null;
            }
            $decoded = json_decode($value, true);
            $list = is_array($decoded) ? $decoded : [$value];
        }

        $list = collect($list)->map(fn ($v) => trim((string) $v))->filter()->unique();

        return $list->isEmpty() ? null : $list->implode(', ');
    }

    private function expiredDate($sori): ?string
    {
        if (!$sori) {
            return null;
        }
        $raw = $sori->serial_expiry_dates;
        $dates = collect(is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []))->filter();
        if ($dates->isNotEmpty()) {
            $formatted = $dates->map(fn ($d) => $this->fmtDate($d));
            return $formatted->count() === 1 ? $formatted->first() : $formatted->map(fn ($d, $sn) => "{$sn}: {$d}")->implode("\n");
        }

        return $sori->exp_date ? $this->fmtDate($sori->exp_date) : null;
    }

    private function fmtDate($value): string
    {
        try {
            return Carbon::parse($value)->format('d/m/Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function cleanPoNote(?string $note): string
    {
        $lines = collect(preg_split('/\R/u', (string) $note))
            ->map(fn ($l) => trim($l))
            ->reject(fn ($l) => $l === '' || str_starts_with($l, '[Vừa gộp'))
            ->unique();

        return $lines->implode("\n");
    }

    private function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    private function sheetTitle(string $vendor, array &$used): string
    {
        $base = mb_substr(trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $vendor)) ?: 'Hang', 0, 28);
        $title = $base;
        $n = 2;
        while (in_array(mb_strtolower($title), $used, true) || mb_strtolower($title) === 'note') {
            $title = $base . ' ' . $n++;
        }
        $used[] = mb_strtolower($title);

        return $title;
    }
}
