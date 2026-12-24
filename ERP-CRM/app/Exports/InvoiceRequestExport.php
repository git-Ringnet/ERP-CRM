<?php

namespace App\Exports;

use App\Models\InvoiceRequest;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * File Excel nội dung yêu cầu xuất hóa đơn: thông tin bên mua / giao hàng và bảng hàng hóa,
 * cùng dữ liệu với trang chi tiết yêu cầu (InvoiceRequest::invoiceLines).
 */
class InvoiceRequestExport
{
    // [tiêu đề, độ rộng]
    private const HEADERS = [
        'A' => ['STT', 6],
        'B' => ['Mã hàng', 24],
        'C' => ['Tên sản phẩm', 42],
        'D' => ['Nội dung xuất HĐ', 60],
        'E' => ['Số lượng', 10],
        'F' => ['Giá bán (VNĐ)', 17],
        'G' => ['VAT', 8],
        'H' => ['Thành tiền chưa VAT', 20],
        'I' => ['Tiền VAT', 17],
        'J' => ['Thành tiền gồm VAT', 20],
    ];

    public function __construct(private InvoiceRequest $invoiceRequest)
    {
    }

    public function fileName(): string
    {
        $code = preg_replace('/[\\\\\/:*?"<>|\s]+/', '-', (string) ($this->invoiceRequest->sale->code ?? ''));

        return "YC-xuat-hoa-don-{$code}-{$this->invoiceRequest->id}.xlsx";
    }

    public function build(): Spreadsheet
    {
        $book = new Spreadsheet();
        $book->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Yeu cau xuat HD');
        $sheet->setShowGridlines(false);
        foreach (self::HEADERS as $col => [, $width]) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $sheet->setCellValue('A1', 'YÊU CẦU XUẤT HÓA ĐƠN');
        $sheet->mergeCells('A1:J1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(15);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $row = 3;
        foreach ($this->info() as [$label, $value]) {
            $this->text($sheet, "A{$row}", $label);
            $this->text($sheet, "C{$row}", $value);
            $sheet->mergeCells("A{$row}:B{$row}");
            $sheet->mergeCells("C{$row}:J{$row}");
            $sheet->getStyle("A{$row}")->getFont()->setBold(true);
            $sheet->getStyle("A{$row}:J{$row}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            // Excel không tự giãn dòng của ô gộp: tính chiều cao theo số dòng chữ
            $textLines = array_sum(array_map(
                fn ($part) => max(1, (int) ceil(mb_strlen($part) / 170)),
                preg_split('/\R/u', (string) $value)
            ));
            $sheet->getRowDimension($row)->setRowHeight(max(1, $textLines) * 14);
            $row++;
        }

        $this->fillLines($sheet, $row + 1);

        $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);

        return $book;
    }

    /** @return array<int, array{0: string, 1: ?string}> */
    private function info(): array
    {
        $r = $this->invoiceRequest;
        $sale = $r->sale;

        return [
            ['Số SO', $sale->code ?? ''],
            ['Yêu cầu', "#{$r->id} - " . $r->status_label],
            ['Người yêu cầu', trim(($r->requester->name ?? '') . ' - ' . $r->created_at?->format('d/m/Y H:i'), ' -')],
            ['Số hóa đơn', $r->invoice_number ?: 'Chưa có'],
            ['Ngày hóa đơn', $r->invoiced_at?->format('d/m/Y') ?: 'Chưa có'],
            ['Đơn vị bán hàng', $r->seller_company ?: 'TECH HORIZON CORP'],
            ['Tên đơn vị xuất hóa đơn', $r->tax_name],
            ['Mã số thuế', $r->tax_code],
            ['Địa chỉ xuất hóa đơn', $r->tax_address],
            ['Email nhận hóa đơn', $r->billing_email ?: '-'],
            ['Địa chỉ nhận hàng', $r->delivery_address ?: '-'],
            ['Người nhận hàng', trim(($r->delivery_contact ?? '') . ' - ' . ($r->delivery_phone ?? ''), ' -') ?: '-'],
            ['Điều khoản thanh toán', $r->payment_terms_note ?: 'Theo hợp đồng'],
            ['Nội dung xuất hóa đơn', $r->invoice_content_note ?: 'Danh sách thiết bị'],
        ];
    }

    private function fillLines(Worksheet $sheet, int $headerRow): void
    {
        foreach (self::HEADERS as $col => [$label]) {
            $sheet->setCellValue("{$col}{$headerRow}", $label);
        }
        $head = $sheet->getStyle("A{$headerRow}:J{$headerRow}");
        $head->getFont()->setBold(true);
        $head->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DDEBF7');
        $head->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);

        $row = $headerRow;
        $totals = ['H' => 0.0, 'I' => 0.0, 'J' => 0.0];
        foreach ($this->invoiceRequest->invoiceLines() as $i => $line) {
            $row++;
            $sheet->setCellValue("A{$row}", $i + 1);
            $this->text($sheet, "B{$row}", $line['code']);
            $this->text($sheet, "C{$row}", $line['name']);
            $this->text($sheet, "D{$row}", $line['content']);
            $sheet->setCellValue("E{$row}", $line['quantity']);
            $sheet->setCellValue("F{$row}", $line['price']);
            $this->text($sheet, "G{$row}", $line['vat_label']);
            foreach (['H' => 'subtotal', 'I' => 'vat_amount', 'J' => 'total'] as $col => $key) {
                $sheet->setCellValue("{$col}{$row}", $line[$key]);
                $totals[$col] += $line[$key];
            }
        }

        $row++;
        $sheet->setCellValue("A{$row}", 'Tổng tiền đề nghị xuất hóa đơn');
        $sheet->mergeCells("A{$row}:G{$row}");
        foreach ($totals as $col => $total) {
            $sheet->setCellValue("{$col}{$row}", $total);
        }
        $sheet->getStyle("A{$row}:J{$row}")->getFont()->setBold(true);
        $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $first = $headerRow + 1;
        $body = $sheet->getStyle("A{$headerRow}:J{$row}");
        $body->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("A{$first}:J{$row}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $sheet->getStyle("A{$first}:A" . ($row - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("G{$first}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("E{$first}:F{$row}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("H{$first}:J{$row}")->getNumberFormat()->setFormatCode('#,##0');
    }

    /** Ghi dạng chữ để giữ số 0 đầu của MST và không bị hiểu thành công thức */
    private function text(Worksheet $sheet, string $cell, $value): void
    {
        $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
    }
}
