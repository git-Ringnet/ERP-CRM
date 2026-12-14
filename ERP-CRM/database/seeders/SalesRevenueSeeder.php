<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu demo: 10 dòng doanh thu Sales, lấy từ dòng hàng của đơn bán mẫu (dữ liệu hư cấu).
 */
class SalesRevenueSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();
        $creator = User::orderBy('id')->value('id');
        $saleItems = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->select('sale_items.*', 'sales.customer_id', 'sales.customer_name', 'sales.project_id as sale_project_id', 'sales.date as sale_date', 'products.name as catalog_name')
            ->orderBy('sale_items.id')
            ->limit(10)
            ->get();
        if ($saleItems->isEmpty()) {
            $this->command->warn('Cần có đơn bán trước.');
            return;
        }

        $supplierIds = DB::table('suppliers')->orderBy('id')->pluck('id');
        $purchaseOrders = DB::table('purchase_orders')->orderBy('id')->get(['id', 'code', 'order_date']);
        $invoiceStatuses = ['official_issued', 'official_issued', 'draft_issued', 'pending', 'not_issued'];
        $industries = ['Giáo dục', 'Y tế', 'Bán lẻ', 'Sản xuất', 'Logistics', 'Tài chính'];

        foreach ($saleItems as $i => $item) {
            $po = $purchaseOrders[$i % max(1, $purchaseOrders->count())] ?? null;
            $qty = max(1, (int) $item->quantity);
            $unitCost = round((float) $item->price * 0.82, 2);
            DB::table('sales_revenues')->insert([
                'purchase_order_id' => $po?->id,
                'sale_id' => $item->sale_id,
                'sale_item_id' => $item->id,
                'project_id' => $item->project_id ?? $item->sale_project_id,
                'customer_id' => $item->customer_id,
                'product_id' => $item->product_id,
                'supplier_id' => $supplierIds[$i % max(1, $supplierIds->count())] ?? null,
                'cpq_number' => 'CPQ-DEMO-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                'invoice_status' => $invoiceStatuses[$i % count($invoiceStatuses)],
                'warehouse_status' => $i % 3 === 0 ? 'Chưa xuất kho' : 'Đã xuất kho',
                'license_exported' => $i % 2 === 0 ? 'Đã gửi' : 'Chưa gửi',
                'po_code' => $po?->code,
                'po_date' => $po?->order_date,
                'product_name' => $item->product_name ?: $item->catalog_name,
                'quantity' => $qty,
                'serial_number' => 'DEMO' . str_pad((string) (1000 + $i), 8, '0', STR_PAD_LEFT),
                'quote_id' => 'Q-DEMO-' . (2000 + $i),
                'list_price' => round((float) $item->price * 1.1, 2),
                'discount_percent' => 10,
                'unit_price' => $unitCost,
                'total_amount' => $unitCost * $qty,
                'expired_date' => $now->copy()->addYears(1 + $i % 3)->toDateString(),
                'customer_name' => $item->customer_name,
                'selling_price' => (float) $item->price,
                'end_user_partner' => 'EU',
                'equipment' => $item->product_name ?: $item->catalog_name,
                'partner_name' => null,
                'end_user' => $item->customer_name,
                'industry' => $industries[$i % count($industries)],
                'year' => (int) Carbon::parse($item->sale_date ?? $now)->format('Y'),
                'note' => null,
                'created_by' => $creator,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
