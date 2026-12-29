<?php
 
namespace App\Exports;
 
use App\Models\ProductItem;
use App\Models\InventoryCustomColumn;
use App\Services\InventoryStockFilter;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Illuminate\Support\Facades\DB;
 
class InventoryExport implements FromCollection, WithHeadings, WithMapping, WithStyles, ShouldAutoSize
{
    protected $filters;
    protected $columns;
 
    public function __construct($filters = [])
    {
        $this->filters = $filters;
         
        $tab = $filters['tab'] ?? 'runrate';
        // Load custom columns for the active tab
        $this->columns = InventoryCustomColumn::where('tab', $tab)->get();
    }
 
    public function collection()
    {
        $tab = $this->filters['tab'] ?? 'runrate';
 
        $query = ProductItem::with([
            'product', 
            'warehouse', 
            'import.purchaseOrder.creator',
            'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.creator',
            'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.sale.user',
            'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.sale.project.manager',
            'import.purchaseOrder.items.saleOrderRequestItem.saleOrderRequest.sale.project.secondaryManager',
            'import.purchaseOrder.sale.user',
            'import.purchaseOrder.sale.project.manager',
            'import.purchaseOrder.sale.project.secondaryManager',
        ])
        ->select(
            'product_id',
            'import_id',
            'po_code',
            'warehouse_id',
            'borrower',
            'comments',
            'custom_fields',
            DB::raw('SUM(quantity) as quantity'),
            DB::raw('GROUP_CONCAT(sku ORDER BY sku SEPARATOR ", ") as sku'),
            DB::raw('GROUP_CONCAT(id) as item_ids'),
            DB::raw('MAX(updated_at) as updated_at')
        )
        ->where('status', ProductItem::STATUS_IN_STOCK)
        ->groupBy('product_id', 'import_id', 'po_code', 'warehouse_id', 'borrower', 'comments', 'custom_fields');
 
        // Lọc giống hệt trang Tồn kho
        $filters = $this->filters;
        $matching = InventoryStockFilter::joinSources(ProductItem::query());
        if ($tab === 'runrate' && ($filters['runrate_view'] ?? 'model') !== 'po' && filled($filters['search'] ?? null)) {
            $matching->join('products as inventory_products', 'inventory_products.id', '=', 'product_items.product_id');
            InventoryStockFilter::searchModel($matching, $filters['search'], 'product_items', 'inventory_products', 'inventory_imports', 'inventory_pos');
            unset($filters['search']);
        }
        InventoryStockFilter::apply($matching, $filters);
        $query->whereIn('id', $matching->select('product_items.id'));
 
        // Resolve warehouse IDs
        $warehouseMap = [
            'project' => \App\Models\Warehouse::where('code', 'WH_PROJECT')->value('id'),
            'runrate' => \App\Models\Warehouse::where('code', 'WH_RUNRATE')->value('id'),
            'license' => \App\Models\Warehouse::where('code', 'WH_LICENSE')->value('id'),
            'rmodel' => \App\Models\Warehouse::where('code', 'WH_WARRANTY')->value('id'),
        ];
        
        $targetWarehouseId = $warehouseMap[$tab] ?? $warehouseMap['runrate'];
        $query->where('warehouse_id', $targetWarehouseId);
 
        return $query->orderBy('updated_at', 'desc')->get();
    }
 
    public function headings(): array
    {
        $tab = $this->filters['tab'] ?? 'runrate';
 
        if ($tab === 'rmodel') {
            $headers = [
                'Mã thiết bị',
                'Tên thiết bị',
                'Số Serial (S/N)',
                'Số lượng',
                'Người đặt hàng / Thông tin đơn',
                'Người mượn thiết bị',
                'Ghi chú',
            ];
        } elseif ($tab === 'project') {
            $headers = [
                'Mã thiết bị',
                'Tên thiết bị',
                'Số Serial (S/N)',
                'Số lượng',
                'Số PO',
                'Đơn hàng bán',
                'Dự án',
                'End User',
                'Người phụ trách dự án',
                'Người đặt hàng',
                'Ghi chú',
            ];
        } else {
            $headers = [
                'Mã thiết bị',
                'Tên thiết bị',
                'Số Serial (S/N)',
                'Số lượng',
                'Người đặt hàng',
                'Số PO',
                'Dự án / End User',
                'Người giữ hàng',
                'Ghi chú',
            ];
        }
 
        // Add custom columns to headers
        foreach ($this->columns as $col) {
            $headers[] = $col->name;
        }
 
        return $headers;
    }
 
    public function map($item): array
    {
        $tab = $this->filters['tab'] ?? 'runrate';
         
        $serial = '';
        if (!$item->isNoSku()) {
            $serial = $item->sku;
        } else {
            $serial = 'Không serial';
        }
 
        if ($tab === 'rmodel') {
            $row = [
                $item->product->code ?? '',
                $item->product->name ?? '',
                $serial,
                $item->quantity,
                $item->r_model_orderer_info ?? '',
                $item->borrower ?? '',
                $item->comments ?? '',
            ];
        } elseif ($tab === 'project') {
            $row = [
                $item->product->code ?? '',
                $item->product->name ?? '',
                $serial,
                $item->quantity,
                $item->purchase_order_code ?? '',
                $item->linked_sale?->code ?? '',
                $item->linked_project_label ?? '',
                $item->end_user_name ?? '',
                $item->project_owner_name ?? '',
                $item->order_creator_name ?? '',
                $item->comments ?? '',
            ];
        } else {
            $row = [
                $item->product->code ?? '',
                $item->product->name ?? '',
                $serial,
                $item->quantity,
                $item->order_creator_name ?? '',
                $item->purchase_order_code ?? '',
                $item->project_name ?? '',
                $item->borrower ?? '',
                $item->comments ?? '',
            ];
        }
 
        // Add custom fields values
        foreach ($this->columns as $col) {
            $row[] = $item->custom_fields[$col->key] ?? '';
        }
 
        return $row;
    }
 
    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '27ae60']]],
        ];
    }
}
