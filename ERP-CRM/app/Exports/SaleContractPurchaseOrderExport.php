<?php

namespace App\Exports;

use App\Models\PurchaseOrder;
use App\Services\PoTemplate;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithPreCalculateFormulas;
use Maatwebsite\Excel\Concerns\WithDrawings;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

class SaleContractPurchaseOrderExport implements FromView, WithStyles, WithTitle, WithColumnWidths, WithPreCalculateFormulas, WithDrawings
{
    protected PurchaseOrder $po;
    protected PoTemplate $template;

    public function __construct(PurchaseOrder $po, ?PoTemplate $template = null)
    {
        $this->po = $po;
        if ($po->exists) {
            $this->po->load(['supplier', 'items.product', 'items.saleOrderRequestItem.saleItem', 'currency']);
        }
        $this->template = ($template ?? PoTemplate::for($po->supplier, 'sale_contract'))->withOrder($po);
    }

    public function title(): string
    {
        $title = str_replace(['\\', '/', '?', '*', ':', '[', ']'], '-', $this->po->code);
        return substr($title, 0, 31);
    }

    public function view(): View
    {
        return view('reports.vouchers.po-sale-contract', ['po' => $this->po, 't' => $this->template]);
    }

    public function columnWidths(): array
    {
        return [
            'A' => 8,   // ITEM
            'B' => 45,  // Goods Description
            'C' => 25,  // Model/Part
            'D' => 20,  // Project ID
            'E' => 20,  // Unit Price
            'F' => 10,  // QTY
            'G' => 25,  // Total Net Price
        ];
    }

    public function drawings()
    {
        $drawings = [];
        $company = $this->template->company;
        $bannerPath = $this->template->bannerPath();

        if ($bannerPath) {
            // Full-width banner image spanning all header rows
            $drawing = new Drawing();
            $drawing->setName('Header Banner');
            $drawing->setDescription('Company Header Banner');
            $drawing->setPath(public_path($bannerPath));
            // Vừa phần đầu trang: 6 dòng cao 20pt, bề ngang các cột A-G
            $drawing->setHeight(150);
            if ($drawing->getWidth() > 1060) {
                $drawing->setWidth(1060);
            }
            $drawing->setCoordinates('A1');
            $drawing->setOffsetX(2);
            $drawing->setOffsetY(2);
            $drawings[] = $drawing;
        } elseif ($company->header_logo_path && file_exists(public_path($company->header_logo_path))) {
            // Small logo fallback
            $drawing = new Drawing();
            $drawing->setName('Company Logo');
            $drawing->setDescription('Logo');
            $drawing->setPath(public_path($company->header_logo_path));
            $drawing->setHeight(50);
            $drawing->setCoordinates('A1');
            $drawing->setOffsetX(5);
            $drawing->setOffsetY(5);
            $drawings[] = $drawing;
        }
        
        return $drawings;
    }

    public function styles(Worksheet $sheet)
    {
        // Set default font for the entire workbook to Arial
        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Arial');
        $sheet->getParent()->getDefaultStyle()->getFont()->setSize(9);

        // Apply Arial font to the entire expected active range
        $sheet->getStyle('A1:G250')->getFont()->setName('Arial');
        $sheet->getStyle('A1:G250')->getFont()->setSize(9);

        // Header section styling
        $sheet->getStyle('D1:G1')->getFont()->setName('Arial')->setSize(14)->setBold(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('153E7E'));
        $sheet->getStyle('D2:G6')->getFont()->setName('Arial')->setSize(8);
        $sheet->getStyle('D2:D2')->getFont()->setBold(true);
        $sheet->getStyle('D4:D4')->getFont()->setBold(true);

        // Title styling: SALE CONTRACT
        $sheet->getStyle('A8')->getFont()->setName('Times New Roman')->setSize(16)->setBold(true);
        $sheet->getStyle('A9:G9')->getFont()->setName('Arial')->setSize(9)->setBold(false);

        // Enable gridlines visibility
        $sheet->setShowGridlines(true);

        // Alignment globally
        $sheet->getStyle('A1:G250')->getAlignment()->setWrapText(true);
        $sheet->getStyle('A1:G250')->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

        $itemCount = $this->po->items->count();
        $startItemRow = 32; // Table starts at row 32 in view (row 31 is the header)
        $lastItemRow = $startItemRow + $itemCount - 1;
        $grandTotalRow = $lastItemRow + 1;
        $sayInWordsRow = $lastItemRow + 2;

        // Vị trí các điều khoản và chữ ký, theo số dòng của mẫu PO
        $firstTermRow = $lastItemRow + 4;
        $termLines = $this->template->noteLines();
        $signatureRow = $firstTermRow + count($termLines) + 1;

        // Apply row heights globally for active rows
        $lastRow = $sayInWordsRow + 60;
        for ($r = 1; $r <= $lastRow; $r++) {
            if ($r >= 11 && $r <= 26) {
                // Card rows: auto height to prevent cutoff (rows 11-21 and 22-26)
                $sheet->getRowDimension($r)->setRowHeight(-1);
            } elseif ($r >= 27 && $r <= 29) {
                // Paragraphs and description title outside table: auto height
                $sheet->getRowDimension($r)->setRowHeight(-1);
            } elseif ($r == 30) {
                // Spacer row above table: 15px height, borderless
                $sheet->getRowDimension($r)->setRowHeight(15);
            } elseif ($r == 31) {
                // Table Header row: 26px height
                $sheet->getRowDimension($r)->setRowHeight(26);
            } elseif ($r >= 32 && $r <= $lastItemRow) {
                // Item rows: auto height
                $sheet->getRowDimension($r)->setRowHeight(-1);
            } elseif ($r >= $lastItemRow + 4) {
                // Terms, spacer, and signatures: auto height (excluding signature spacer)
                if ($r == $signatureRow + 2) {
                    $sheet->getRowDimension($r)->setRowHeight(50);
                } else {
                    $sheet->getRowDimension($r)->setRowHeight(-1);
                }
            } else {
                $sheet->getRowDimension($r)->setRowHeight(17.5);
            }
        }

        // Ô gộp thì Excel không tự giãn dòng: tính chiều cao theo độ dài nội dung
        for ($r = 11; $r <= 28; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(max(
                PoTemplate::rowHeight((string) $sheet->getCell('A' . $r)->getValue(), $r === 28 ? 153 : 98),
                PoTemplate::rowHeight((string) $sheet->getCell('E' . $r)->getValue(), 55)
            ));
        }

        // Taller row heights for static header
        $sheet->getRowDimension(1)->setRowHeight(20);
        $sheet->getRowDimension(2)->setRowHeight(20);
        $sheet->getRowDimension(3)->setRowHeight(20);
        $sheet->getRowDimension(4)->setRowHeight(20);
        $sheet->getRowDimension(5)->setRowHeight(20);
        $sheet->getRowDimension(6)->setRowHeight(20);
        $sheet->getRowDimension(7)->setRowHeight(10); // Separation line row
        $sheet->getRowDimension(8)->setRowHeight(28); // Title row (SALE CONTRACT)
        $sheet->getRowDimension(9)->setRowHeight(20); // Order No & Date

        // Borders
        $thinBorder = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ];

        $outlineBorder = [
            'borders' => [
                'outline' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ];

        // Apply outline border to Buyer and Seller boxes
        $sheet->getStyle('A11:D21')->applyFromArray($outlineBorder); // THE BUYER
        $sheet->getStyle('E11:G21')->applyFromArray($outlineBorder); // THE SELLER
        $sheet->getStyle('A22:D25')->applyFromArray($outlineBorder); // SHIP TO
        $sheet->getStyle('E22:G25')->applyFromArray($outlineBorder); // INVOICE TO
        $sheet->getStyle('A26:D26')->applyFromArray($outlineBorder); // Port of loading
        $sheet->getStyle('E26:G26')->applyFromArray($outlineBorder); // Port of discharge

        // Apply RichText parsing to Card Details (rows 11 to 26)
        for ($r = 11; $r <= 26; $r++) {
            $this->makeRichTextColonCell($sheet, 'A' . $r, false, false, true, false);
            $this->makeRichTextColonCell($sheet, 'E' . $r, false, false, true, false);
        }

        // Apply thin borders to items table (starts at row 31 - Table Header)
        $sheet->getStyle('A31:G' . $sayInWordsRow)->applyFromArray($thinBorder);

        // Alignments inside items table
        $sheet->getStyle('A31:G31')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A32:A' . $lastItemRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('C32:D' . $lastItemRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('F32:F' . $lastItemRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        
        // Right alignment for values
        $sheet->getStyle('E32:E' . $lastItemRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle('G32:G' . $lastItemRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle('G' . $grandTotalRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);

        // Font formatting inside items table
        $sheet->getStyle('A31:G31')->getFont()->setBold(true);
        $sheet->getStyle('A' . $grandTotalRow . ':G' . $grandTotalRow)->getFont()->setBold(true);
        $sheet->getStyle('A' . $sayInWordsRow)->getFont()->setBold(true);
        $sheet->getStyle('A' . $sayInWordsRow)->getFont()->setItalic(true);

        // Parse Order No and Date labels
        $sheet->getStyle('A9')->getFont()->setBold(true);
        $sheet->getStyle('E9')->getFont()->setBold(true);
        $sheet->getStyle('E9')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);

        // Parse Signatures styling 
        $sheet->getStyle('A' . ($signatureRow) . ':G' . ($signatureRow + 3))->getFont()->setBold(true);
        $sheet->getStyle('A' . ($signatureRow) . ':G' . ($signatureRow + 3))->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // Điều khoản: chỉ gạch chân tên, chiều cao theo độ dài nội dung
        foreach ($termLines as $i => $line) {
            $r = $firstTermRow + $i;
            $height = 17.5;
            foreach ($line as $j => $note) {
                if ($note['type'] === 'term') {
                    $this->makeTermCell($sheet, ($j === 0 ? 'A' : 'E') . $r, $note);
                }
                $width = count($line) === 1 ? 153 : ($j === 0 ? 98 : 55);
                $height = max($height, PoTemplate::rowHeight($note['label'] . $note['value'], $width));
            }
            $sheet->getRowDimension($r)->setRowHeight($height);
        }

        return [];
    }

    private function makeTermCell(Worksheet $sheet, string $cellCoordinate, array $note): void
    {
        $richText = new RichText();
        $add = fn (string $text, bool $underline = false) => $richText->createTextRun($text)
            ->getFont()->setName('Arial')->setSize(9)->setBold(false)->setUnderline($underline);

        $add($note['no'] . '. ');
        if ($note['label'] !== '') {
            $add($note['label'], true);
        }
        $add(($note['label'] !== '' ? ': ' : '') . $note['value']);

        $sheet->getCell($cellCoordinate)->setValue($richText);
    }

    private function makeRichTextColonCell(Worksheet $sheet, string $cellCoordinate, bool $underlinePrefix = false, bool $boldSuffix = false, bool $boldPrefix = true, bool $underlineSuffix = false)
    {
        $cell = $sheet->getCell($cellCoordinate);
        $text = $cell->getValue();
        if (is_string($text) && strpos($text, ':') !== false) {
            $parts = explode(':', $text, 2);
            $prefix = $parts[0] . ':';
            $suffix = $parts[1];
            
            $richText = new RichText();
            
            $run1 = $richText->createTextRun($prefix);
            $run1->getFont()->setBold($boldPrefix);
            if ($underlinePrefix) {
                $run1->getFont()->setUnderline(true);
            }
            $run1->getFont()->setName('Arial');
            $run1->getFont()->setSize(9);
            
            $run2 = $richText->createTextRun($suffix);
            $run2->getFont()->setBold($boldSuffix);
            if ($underlineSuffix) {
                $run2->getFont()->setUnderline(true);
            }
            $run2->getFont()->setName('Arial');
            $run2->getFont()->setSize(9);
            
            $cell->setValue($richText);
        }
    }
}
