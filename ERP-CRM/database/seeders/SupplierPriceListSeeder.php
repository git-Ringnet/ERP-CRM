<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu demo: 10 bảng giá nhà cung cấp (NCC hư cấu), mỗi bảng 5 mã hàng.
 */
class SupplierPriceListSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();
        $creator = User::orderBy('id')->value('id');
        $suppliers = DB::table('suppliers')->orderBy('id')->limit(10)->get(['id', 'name', 'product_type']);
        if ($suppliers->isEmpty()) {
            $this->command->warn('Cần có nhà cung cấp trước.');
            return;
        }

        $catalog = [
            ['FW-100', 'Tường lửa doanh nghiệp 100 user', 'Firewall', 1850],
            ['SW-24G', 'Switch 24 cổng Gigabit PoE', 'Switch', 620],
            ['AP-AX', 'Access Point WiFi 6 trong nhà', 'Wifi', 310],
            ['NAS-4B', 'NAS 4 khay doanh nghiệp', 'Storage', 980],
            ['LIC-SEC', 'License bảo mật 1 năm', 'License', 450],
            ['CAM-4MP', 'Camera IP 4MP ngoài trời', 'Camera', 120],
            ['SRV-1U', 'Máy chủ rack 1U', 'Server', 3200],
            ['UPS-3K', 'Bộ lưu điện 3kVA online', 'UPS', 760],
            ['SFP-10G', 'Module quang SFP+ 10G', 'Phụ kiện', 85],
            ['SVC-INST', 'Dịch vụ lắp đặt theo ngày công', 'Dịch vụ', 150],
        ];
        $types = ['list', 'partner', 'cost'];

        foreach ($suppliers as $i => $supplier) {
            $priceListId = DB::table('supplier_price_lists')->insertGetId([
                'code' => 'BGNCC-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'name' => 'Bảng giá ' . ($supplier->product_type ?: 'thiết bị') . ' - Quý ' . $now->quarter . '/' . $now->year,
                'supplier_id' => $supplier->id,
                'file_name' => null,
                'effective_date' => $now->copy()->startOfQuarter()->toDateString(),
                'expiry_date' => $now->copy()->endOfQuarter()->addMonths(3)->toDateString(),
                'currency' => $i % 3 === 2 ? 'VND' : 'USD',
                'exchange_rate' => $i % 3 === 2 ? 1 : 25400,
                'custom_columns' => null,
                'primary_price_column' => 'list_price',
                'price_type' => $types[$i % 3],
                'supplier_discount_percent' => 5 + $i % 4,
                'shipping_percent' => 2,
                'shipping_fixed' => 0,
                'margin_percent' => 15,
                'other_fees' => 0,
                'pricing_formula' => null,
                'notes' => 'Bảng giá demo',
                'import_log' => null,
                'is_active' => $i < 8,
                'created_by' => $creator,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            for ($k = 0; $k < 5; $k++) {
                [$sku, $name, $category, $price] = $catalog[($i + $k) % count($catalog)];
                $listPrice = $i % 3 === 2 ? $price * 25400 : $price;
                DB::table('supplier_price_list_items')->insert([
                    'supplier_price_list_id' => $priceListId,
                    'sku' => $sku . '-' . chr(65 + $i),
                    'product_name' => $name,
                    'description' => null,
                    'category' => $category,
                    'unit' => 'Cái',
                    'list_price' => $listPrice,
                    'price_1yr' => $category === 'License' ? $listPrice : null,
                    'price_2yr' => $category === 'License' ? round($listPrice * 1.9, 2) : null,
                    'price_3yr' => $category === 'License' ? round($listPrice * 2.7, 2) : null,
                    'price_4yr' => null,
                    'price_5yr' => null,
                    'source_sheet' => 'Sheet1',
                    'extra_data' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
