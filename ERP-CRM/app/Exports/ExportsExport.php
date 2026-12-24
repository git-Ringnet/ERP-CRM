<?php

namespace App\Exports;

use App\Models\Export;
use App\Models\Warehouse;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ExportsExport implements FromCollection, WithHeadings, WithMapping, WithStyles
{
    protected $filters;

    protected $warehouseNames;

    public function __construct($filters = [])
    {
        $this->filters = $filters;
        $this->warehouseNames = Warehouse::pluck('name', 'id');
    }

    public function collection()
    {
        $query = Export::with(['items', 'employee', 'project', 'customer'])
            ->forUser(auth()->user())
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc');

        // Cùng bộ lọc với màn hình danh sách
        $query->filter($this->filters);

        return $query->get();
    }

    public function headings(): array
    {
        return [
            'Mã phiếu',
            'Ngày xuất',
            'Kho',
            'Dự án / Khách hàng',
            'Nhân viên',
            'Tổng số lượng',
            'Trạng thái',
            'Ghi chú',
        ];
    }

    public function map($export): array
    {
        $statusLabels = [
            'pending' => 'Chờ duyệt',
            'completed' => 'Hoàn thành',
            'rejected' => 'Từ chối',
        ];

        // Determine project or customer
        $projectOrCustomer = '';
        if ($export->project) {
            $projectOrCustomer = $export->project->code . ' - ' . $export->project->name;
        } elseif ($export->customer) {
            $projectOrCustomer = $export->customer->code . ' - ' . $export->customer->name;
        }

        return [
            $export->code,
            $export->date->format('d/m/Y'),
            $export->lineWarehouseNames($this->warehouseNames),
            $projectOrCustomer,
            $export->employee->name ?? '',
            $export->total_qty,
            $statusLabels[$export->status] ?? $export->status_label,
            $export->note ?? '',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'f39c12']]],
        ];
    }
}
