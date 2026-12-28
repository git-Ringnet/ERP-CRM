<?php

namespace App\Exports;

use App\Models\PurchaseOrder;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class FortinetPurchaseOrderExport implements FromView, WithStyles, WithTitle, WithColumnWidths
{
    /**
     * Form Fortinet dùng địa chỉ mới và người nhận hóa đơn khác cấu hình công ty chung.
     * [trường => [giá trị cũ trong cấu hình chung, giá trị trên form Fortinet]]
     */
    private const COMPANY_OVERRIDES = [
        'buyer_address_line2' => ['Binh Hung Commune, Binh Chanh Dist, Ho Chi Minh City, VietNam', 'Binh Hung Commune, Ho Chi Minh City 700000, VietNam'],
        'buyer_bank_address_line2' => ['Binh Hung commune, Hochiminh city, Vietnam', 'Binh Hung commune, Hochiminh city 700000, Vietnam'],
        'ship_to_address_line2' => ['Binh Hung Commune, Binh Chanh Dist, Ho Chi Minh City, VietNam', 'Binh Hung Commune, Ho Chi Minh City 700000, VietNam'],
        'invoice_to_address_line2' => ['Binh Hung Commune, Binh Chanh Dist, Ho Chi Minh City, VietNam', 'Binh Hung Commune, Ho Chi Minh City 700000, VietNam'],
        'invoice_to_attn' => ['Tax code: 0303746883', 'Mr. TRAN QUOC TRUNG - Mail: trung.tran@techhorizonvn.com'],
    ];

    protected PurchaseOrder $po;

    public function __construct(PurchaseOrder $po)
    {
        $this->po = $po;
        $this->po->load(['supplier', 'items.product', 'items.saleOrderRequestItem.saleItem', 'currency']);
    }

    /**
     * Thông tin công ty hiển thị trên form Fortinet. Chỉ thay khi cấu hình chung còn giá trị cũ:
     * PO Team đã sửa trong phần cài đặt thì dùng đúng giá trị đã sửa. Không ghi vào CSDL.
     */
    public static function fortinetCompany(\App\Models\PoCompanyConfig $company): \App\Models\PoCompanyConfig
    {
        $company = clone $company;
        foreach (self::COMPANY_OVERRIDES as $field => [$old, $new]) {
            if (trim((string) $company->{$field}) === $old) {
                $company->{$field} = $new;
            }
        }

        return $company;
    }

    public function title(): string
    {
        $title = str_replace(['\\', '/', '?', '*', ':', '[', ']'], '-', $this->po->code);
        return substr($title, 0, 31);
    }

    public function view(): View
    {
        $company = \App\Models\PoCompanyConfig::getConfig();
        $config = $this->po->supplier->poConfig ?: new \App\Models\SupplierPoConfig([
            'template_type' => 'fortinet',
            'seller_name' => 'FORTINET INC',
            'seller_address_line1' => 'US Headquarters, 909 Kifer Road, Sunnyvale, CA 94086 US',
            'seller_address_line2' => '',
            'seller_tel' => '(408) 486-4816',
            'seller_fax' => '(408) 235-7737',
            'seller_contact' => "ANSON HA - Order Coordinator",
            'seller_beneficiary' => 'Fortinet Inc., 909 Kifer Road',
            'seller_beneficiary_address' => 'Sunnyvale, CA 94086 United States',
            'seller_bank_name' => 'WELLS FARGO BANK, N.A',
            'seller_bank_account' => '4040006199',
            'seller_bank_address_line1' => 'Santa Clara Valley RCBO, 420 Montgomery St,',
            'seller_bank_address_line2' => 'San Francisco, CA 94104',
            'seller_bank_aba' => '121000248',
            'seller_swift_code' => 'WFBIUS6SSFO',
            'port_loading' => 'TAIWAN/ USA',
            'port_discharge' => 'HOCHIMINH CITY, VIETNAM',
        ]);

        return view('reports.vouchers.po-fortinet', [
            'po' => $this->po,
            'company' => $company,
            'config' => $config,
        ]);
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

        // Vị trí các dòng ghi chú, khớp thứ tự trong view po-fortinet
        $grandTotalRow = $lastItemRow + 1;
        $sayInWordsRow = $lastItemRow + 2;
        $noteRow = $lastItemRow + 3;
        $commercialFirstRow = $lastItemRow + 19;
        $commercialLastRow = $lastItemRow + 23;
        $forwarderRow = $lastItemRow + 29;
        $signatureSpaceRow = $lastItemRow + 33;
        $signerRow = $lastItemRow + 34;

        // Explicitly set specific taller rows
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getRowDimension(22)->setRowHeight(36);
        for ($r = 23; $r <= $lastItemRow; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(36);
        }
        $sheet->getRowDimension($grandTotalRow)->setRowHeight(27);
        $sheet->getRowDimension($sayInWordsRow)->setRowHeight(26);
        $sheet->getRowDimension($lastItemRow + 8)->setRowHeight(27); // Address của End-User
        $sheet->getRowDimension($forwarderRow)->setRowHeight(106);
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

        // Commercial Terms: tên điều khoản in đậm
        for ($r = $commercialFirstRow; $r <= $commercialLastRow; $r++) {
            $this->makeRichTextColonCell($sheet, 'B' . $r, false, false, true, false);
        }

        // Forwarder: gộp một ô nhiều dòng, gạch chân tên từng mục
        $this->makeForwarderCell($sheet, 'B' . $forwarderRow);

        // Phần giá trị của ghi chú căn trái
        $sheet->getStyle('A' . $noteRow . ':I' . $forwarderRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT);

        // Vùng in vừa một trang giấy theo chiều ngang
        $sheet->getPageSetup()
            ->setPrintArea('A1:I' . $signerRow)
            ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        return [];
    }

    private function makeForwarderCell(Worksheet $sheet, string $cellCoordinate): void
    {
        $lines = preg_split('/\R/', trim((string) $sheet->getCell($cellCoordinate)->getValue()));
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
