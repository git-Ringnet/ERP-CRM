<?php

namespace App\Exports;

use App\Models\PurchaseOrder;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PurchaseOrdersExport implements FromCollection, WithHeadings, WithMapping, WithStyles
{
    protected $filters;

    public function __construct($filters = [])
    {
        $this->filters = $filters;
    }

    public function collection()
    {
        $query = PurchaseOrder::with(['supplier', 'currency'])->orderBy('created_at', 'desc');

        if (!empty($this->filters['search'])) {
            $search = $this->filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhereHas('supplier', fn($q) => $q->where('name', 'like', "%{$search}%"));
            });
        }
        if (!empty($this->filters['status'])) {
            $query->where('status', $this->filters['status']);
        }
        if (!empty($this->filters['supplier_id'])) {
            $query->where('supplier_id', $this->filters['supplier_id']);
        }

        return $query->get();
    }

    public function headings(): array
    {
        return [
            'Mã PO',
            'Nhà cung cấp',
            'Ngày tạo',
            'Ngày giao dự kiến',
            'Loại tiền giá nhập',
            'Tạm tính',
            'Chiết khấu',
            'Phí vận chuyển',
            'Chi phí khác',
            'Thuế VAT',
            'Tổng tiền chưa VAT (theo loại tiền giá nhập)',
            'Tỷ giá USD',
            'Tổng chưa VAT quy ra VNĐ',
            'Tổng chưa VAT quy ra USD',
            'Trạng thái',
            'Ghi chú',
        ];
    }

    public function map($order): array
    {
        $statusLabels = [
            'draft' => 'Nháp',
            'pending_approval' => 'Chờ duyệt',
            'approved' => 'Đã duyệt',
            'sent' => 'Đã gửi NCC',
            'confirmed' => 'NCC xác nhận',
            'shipping' => 'Đang giao',
            'partial_received' => 'Nhận một phần',
            'received' => 'Đã nhận hàng',
            'cancelled' => 'Đã hủy',
        ];

        $value = $order->valueAmounts();

        return [
            $order->code,
            $order->supplier->name ?? '',
            $order->order_date->format('d/m/Y'),
            $order->expected_delivery ? $order->expected_delivery->format('d/m/Y') : '',
            $value['is_vnd'] ? 'VND' : ($order->resolvedCurrency()?->code ?? 'USD'),
            // Tạm tính, chiết khấu, chi phí nhập theo loại tiền giá nhập của PO
            $order->subtotal,
            $order->discount_amount,
            $order->shipping_cost,
            $order->other_cost,
            $order->vat_amount,
            round((float) $order->subtotal - (float) $order->discount_amount + (float) $order->shipping_cost + (float) $order->other_cost, 2),
            $order->usdRate(),
            round($value['vnd']),
            round($value['usd'], 2),
            $statusLabels[$order->status] ?? $order->status,
            $order->note ?? '',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '3B82F6']]],
        ];
    }
}
