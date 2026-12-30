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
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class FortinetPurchaseOrderExport implements FromView, WithStyles, WithTitle, WithColumnWidths, WithPreCalculateFormulas
{
    protected PurchaseOrder $po;
    protected PoTemplate $template;

    public function __construct(PurchaseOrder $po, ?PoTemplate $template = null)
    {
        $this->po = $po;
        if ($po->exists) {
            $this->po->load(['supplier', 'items.product', 'items.saleOrderRequestItem.saleItem', 'currency']);
        }
        $this->template = ($template ?? PoTemplate::for($po->supplier, 'fortinet'))->withOrder($po);
    }

    public function title(): string
    {
        $title = str_replace(['\\', '/', '?', '*', ':', '[', ']'], '-', $this->po->code);
        return substr($title, 0, 31);
    }

    public function view(): View
    {
        return view('reports.vouchers.po-fortinet', ['po' => $this->po, 't' => $this->template]);
    }

    public function columnWidths(): array
    {
        return [
            'A' => 5,     // Item
            'B' => 28.5,  // SKU
            'C' => 6,     // Qty
            'D' => 21.5,  // S/N
            'E' => 14.5,  // Quote ID
            'F' => 14,    // List Price
            'G' => 13,    // Discount
            'H' => 14,    // Unit Price
            'I' => 15,    // Total Net Price
        ];
    }

    public function styles(Worksheet $sheet)
    {
        // Set default font for the entire workbook to Arial
        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Arial');
        $sheet->getParent()->getDefaultStyle()->getFont()->setSize(9);

        // Apply Arial font to the entire expected active range
        $sheet->getStyle('A1:I250')->getFont()->setName('Arial');
        $sheet->getStyle('A1:I250')->getFont()->setSize(9);

        // Explicitly set PURCHASE ORDER (A1) to Times New Roman
        $sheet->getStyle('A1')->getFont()->setName('Times New Roman')->setSize(16)->setBold(true);

        // Explicitly set Order No (A2) to Arial and not bold
        $sheet->getStyle('A2')->getFont()->setName('Arial')->setBold(false);

        // Enable gridlines visibility
        $sheet->setShowGridlines(true);

        // Enable wrap text and vertical center alignment for all cells in this range globally
        $sheet->getStyle('A1:I250')->getAlignment()->setWrapText(true);
        $sheet->getStyle('A1:I250')->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

        // Fix spacing between Tel and Fax in row 7 (Buyer & Seller cards)
        $cellA7 = $sheet->getCell('A7');
        $valA7 = $cellA7->getValue();
        if (is_string($valA7)) {
            $sheet->getCell('A7')->setValue(preg_replace('/\s+Fax:/', '   Fax:', $valA7));
        }

        $cellE7 = $sheet->getCell('E7');
        $valE7 = $cellE7->getValue();
        if (is_string($valE7)) {
            $sheet->getCell('E7')->setValue(str_replace(' Fax', '     Fax', $valE7));
        }

        $cellE14 = $sheet->getCell('E14');
        $valE14 = $cellE14->getValue();
        if (is_string($valE14)) {
            $sheet->getCell('E14')->setValue(str_replace('; BANK', ';  BANK', $valE14));
        }

        $itemCount = $this->po->items->count();
        $lastItemRow = 22 + $itemCount;

        // Set row heights explicitly for all active rows to prevent Excel auto-fit when wrap text is enabled
        $lastRow = $lastItemRow + 50;
        for ($r = 1; $r <= $lastRow; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(17.5);
        }

        // Vị trí các dòng ghi chú, theo số dòng của mẫu PO
        $grandTotalRow = $lastItemRow + 1;
        $sayInWordsRow = $lastItemRow + 2;
        $noteRow = $lastItemRow + 3;
        $notes = $this->template->noteRows();
        $lastNoteRow = $noteRow + count($notes);
        $signatureSpaceRow = $lastNoteRow + 4;
        $signerRow = $lastNoteRow + 5;

        // Explicitly set specific taller rows
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getRowDimension(22)->setRowHeight(36);
        for ($r = 23; $r <= $lastItemRow; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(36);
        }
        $sheet->getRowDimension($grandTotalRow)->setRowHeight(27);
        $sheet->getRowDimension($sayInWordsRow)->setRowHeight(26);
        $sheet->getRowDimension($signatureSpaceRow)->setRowHeight(50);

        // Thin border style definition
        $thinBorder = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ];

        // Outline border style definition
        $outlineBorder = [
            'borders' => [
                'outline' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ];

        // Apply outline borders to Buyer/Seller and Ship/Invoice cards
        $sheet->getStyle('A4:D14')->applyFromArray($outlineBorder); // THE BUYER
        $sheet->getStyle('E4:I14')->applyFromArray($outlineBorder); // THE SELLER
        $sheet->getStyle('A15:D18')->applyFromArray($outlineBorder); // SHIP TO
        $sheet->getStyle('E15:I18')->applyFromArray($outlineBorder); // INVOICE TO
        $sheet->getStyle('A19:D19')->applyFromArray($outlineBorder); // Port of loading
        $sheet->getStyle('E19:I19')->applyFromArray($outlineBorder); // Port of discharge

        // Apply programmatical RichText to Buyer/Seller/Ship/Invoice headers
        $this->makeRichTextColonCell($sheet, 'A4', true, true, true, false);
        $this->makeRichTextColonCell($sheet, 'E4', true, true, true, true);
        $this->makeRichTextColonCell($sheet, 'A15', true, true, true, true);
        $this->makeRichTextColonCell($sheet, 'E15', true, true, true, false);

        // Apply programmatical RichText to Ports
        $this->makeRichTextColonCell($sheet, 'A19', false, true, true, false);
        $this->makeRichTextColonCell($sheet, 'E19', false, false, true, false);

        // Apply full grid borders to items table including headers, total, and say-in-words rows
        $sheet->getStyle('A22:I' . $sayInWordsRow)->applyFromArray($thinBorder);

        // Header Alignments
        $sheet->getStyle('A22:I22')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A22:I22')->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        
        // Items Alignments
        $sheet->getStyle('A23:A' . $lastItemRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('C23:E' . $lastItemRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        
        $sheet->getStyle('F23:I' . $lastItemRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('I' . $grandTotalRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // Định dạng số tiền và phần trăm
        $sheet->getStyle('F23:F' . $lastItemRow)->getNumberFormat()->setFormatCode('"$"#,##0.00');
        $sheet->getStyle('G23:G' . $lastItemRow)->getNumberFormat()->setFormatCode('0.00%');
        $sheet->getStyle('H23:I' . $grandTotalRow)->getNumberFormat()->setFormatCode('"$"#,##0.00');

        // Header font style
        $sheet->getStyle('A22:I22')->getFont()->setBold(true);
        
        // Grand total font style
        $sheet->getStyle('A' . $grandTotalRow . ':I' . $grandTotalRow)->getFont()->setBold(true);
        $sheet->getStyle('A' . $sayInWordsRow)->getFont()->setItalic(true);

        // Ghi chú: định dạng theo kiểu dòng, chiều cao theo độ dài nội dung
        foreach ($notes as $i => $note) {
            $r = $noteRow + 1 + $i;
            if ($note['type'] === 'term') {
                $this->makeTermCell($sheet, 'B' . $r, $note['label'], $note['value']);
                $height = PoTemplate::rowHeight($note['label'] . ' ' . $note['value'], 126.5);
            } elseif ($note['type'] === 'block') {
                $this->makeBlockCell($sheet, 'B' . $r, $note['value']);
                $height = PoTemplate::rowHeight($note['value'], 126.5);
            } elseif ($note['value'] === '') {
                $height = PoTemplate::rowHeight($note['label'], $note['type'] === 'heading' ? 126.5 : 28.5);
            } else {
                $height = max(PoTemplate::rowHeight($note['label'], 28.5), PoTemplate::rowHeight($note['value'], 98));
            }
            $sheet->getRowDimension($r)->setRowHeight($height);
        }

        // Khối Buyer / Seller / Ship to / Invoice to: giãn dòng khi nội dung dài
        for ($r = 4; $r <= 19; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(max(
                PoTemplate::rowHeight((string) $sheet->getCell('A' . $r)->getValue(), 61),
                PoTemplate::rowHeight((string) $sheet->getCell('E' . $r)->getValue(), 70.5)
            ));
        }

        // Phần giá trị của ghi chú căn trái
        $sheet->getStyle('A' . $noteRow . ':I' . $lastNoteRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT);

        // Vùng in vừa một trang giấy theo chiều ngang
        $sheet->getPageSetup()
            ->setPrintArea('A1:I' . $signerRow)
            ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        return [];
    }

    private function makeTermCell(Worksheet $sheet, string $cellCoordinate, string $label, string $value): void
    {
        $richText = new RichText();
        $richText->createTextRun($label)->getFont()->setName('Arial')->setSize(9)->setBold(true);
        $richText->createTextRun(' ' . $value)->getFont()->setName('Arial')->setSize(9);

        $sheet->getCell($cellCoordinate)->setValue($richText);
    }

    /** Đoạn nhiều dòng (vd. Forwarder): gộp một ô, gạch chân tên từng mục */
    private function makeBlockCell(Worksheet $sheet, string $cellCoordinate, string $text): void
    {
        $lines = explode("\n", $text);
        $richText = new RichText();

        foreach ($lines as $index => $line) {
            $line = trim($line);
            $pos = strpos($line, ':');
            $label = $pos === false ? $line : substr($line, 0, $pos + 1);
            $value = $pos === false ? '' : ' ' . ltrim(substr($line, $pos + 1));

            $labelRun = $richText->createTextRun($label);
            $labelRun->getFont()->setName('Arial')->setSize(9)->setUnderline(true);

            $valueRun = $richText->createTextRun($value . ($index < count($lines) - 1 ? "\n" : ''));
            $valueRun->getFont()->setName('Arial')->setSize(9);
        }

        $sheet->getCell($cellCoordinate)->setValue($richText);
    }

    private function makeRichTextColonCell(Worksheet $sheet, string $cellCoordinate, bool $underlinePrefix = false, bool $boldSuffix = false, bool $boldPrefix = true, bool $underlineSuffix = false)
    {
        $cell = $sheet->getCell($cellCoordinate);
        $text = $cell->getValue();
        if (is_string($text) && strpos($text, ':') !== false) {
            $parts = explode(':', $text, 2);
            $prefix = $parts[0] . ':';
            $suffix = ' ' . ltrim($parts[1]);
            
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
