<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CustomerSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $customers = [
            [
                'code' => 'KH001',
                'name' => 'Công ty TNHH ABC',
                'email' => 'contact@abc.com.vn',
                'phone' => '0901234567',
                'address' => '123 Nguyễn Huệ, Quận 1, TP.HCM',
                'type' => 'vip',
                'tax_code' => '0123456789',
                'website' => 'https://abc.com.vn',
                'contact_person' => 'Nguyễn Văn A',
                'debt_limit' => 500000000,
                'debt_days' => 30,
                'note' => 'Khách hàng VIP, ưu tiên giao hàng',
            ],
            [
                'code' => 'KH002',
                'name' => 'Công ty CP XYZ',
                'email' => 'info@xyz.vn',
                'phone' => '0912345678',
                'address' => '456 Lê Lợi, Quận 3, TP.HCM',
                'type' => 'vip',
                'tax_code' => '0987654321',
                'website' => 'https://xyz.vn',
                'contact_person' => 'Trần Thị B',
                'debt_limit' => 300000000,
                'debt_days' => 45,
                'note' => 'Đối tác chiến lược',
            ],
            [
                'code' => 'KH003',
                'name' => 'Cửa hàng Minh Phát',
                'email' => 'minhphat@gmail.com',
                'phone' => '0923456789',
                'address' => '789 Trần Hưng Đạo, Quận 5, TP.HCM',
                'type' => 'normal',
                'tax_code' => '0246813579',
                'website' => null,
                'contact_person' => 'Lê Văn C',
                'debt_limit' => 50000000,
                'debt_days' => 15,
                'note' => null,
            ],
            [
                'code' => 'KH004',
                'name' => 'Siêu thị Đại Việt',
                'email' => 'daiviet@email.com',
                'phone' => '0934567890',
                'address' => '321 Hai Bà Trưng, Quận 1, TP.HCM',
                'type' => 'vip',
                'tax_code' => '1234567890',
                'website' => 'https://daiviet.com',
                'contact_person' => 'Phạm Thị D',
                'debt_limit' => 1000000000,
                'debt_days' => 60,
                'note' => 'Khách hàng lớn, thanh toán đúng hạn',
            ],
            [
                'code' => 'KH005',
                'name' => 'Shop Online Hạnh Phúc',
                'email' => 'hanhphuc.shop@gmail.com',
                'phone' => '0945678901',
                'address' => '654 Võ Văn Tần, Quận 3, TP.HCM',
                'type' => 'normal',
                'tax_code' => '1357924680',
                'website' => 'https://hanhphuc.shop',
                'contact_person' => 'Hoàng Văn E',
                'debt_limit' => 20000000,
                'debt_days' => 7,
                'note' => 'Bán hàng online',
            ],
            [
                'code' => 'KH006',
                'name' => 'Công ty TNHH Giải pháp Số Bình Minh',
                'email' => 'it@binhminh-digital.demo',
                'phone' => '0956789012',
                'address' => '18 Đường Demo, Quận Bình Thạnh, TP.HCM',
                'type' => 'vip',
                'tax_code' => '0319100006',
                'website' => null,
                'contact_person' => 'Đinh Văn Phúc',
                'debt_limit' => 400000000,
                'debt_days' => 30,
                'note' => 'Khách hàng doanh nghiệp, mua theo dự án',
            ],
            [
                'code' => 'KH007',
                'name' => 'Công ty CP Thương mại Hoàng Long',
                'email' => 'muahang@hoanglong-trading.demo',
                'phone' => '0967890123',
                'address' => '75 Phố Demo, Quận Hai Bà Trưng, Hà Nội',
                'type' => 'normal',
                'tax_code' => '0109100007',
                'website' => null,
                'contact_person' => 'Lý Thị Hương',
                'debt_limit' => 150000000,
                'debt_days' => 30,
                'note' => null,
            ],
            [
                'code' => 'KH008',
                'name' => 'Trường Cao đẳng Kỹ thuật Nam Sơn',
                'email' => 'phongcntt@namson-college.demo',
                'phone' => '0978901234',
                'address' => '300 Đường Demo, TP. Biên Hòa, Đồng Nai',
                'type' => 'normal',
                'tax_code' => '3609100008',
                'website' => null,
                'contact_person' => 'Thầy Trịnh Quốc Việt',
                'debt_limit' => 200000000,
                'debt_days' => 45,
                'note' => 'Khách hàng giáo dục, mua theo đợt ngân sách',
            ],
            [
                'code' => 'KH009',
                'name' => 'Phòng khám Đa khoa Hòa An',
                'email' => 'admin@hoaan-clinic.demo',
                'phone' => '0989012345',
                'address' => '42 Đường Demo, Quận Ninh Kiều, Cần Thơ',
                'type' => 'normal',
                'tax_code' => '1809100009',
                'website' => null,
                'contact_person' => 'Bác sĩ Mai Thanh Tâm',
                'debt_limit' => 80000000,
                'debt_days' => 15,
                'note' => null,
            ],
            [
                'code' => 'KH010',
                'name' => 'Công ty TNHH Logistics Hải Đăng',
                'email' => 'it@haidang-logistics.demo',
                'phone' => '0990123456',
                'address' => '5 Đường Demo, Quận Hải An, Hải Phòng',
                'type' => 'vip',
                'tax_code' => '0209100010',
                'website' => null,
                'contact_person' => 'Tạ Minh Khoa',
                'debt_limit' => 600000000,
                'debt_days' => 60,
                'note' => 'Nhiều chi nhánh, cần hỗ trợ kỹ thuật tại chỗ',
            ],
        ];

        $now = Carbon::now();
        foreach ($customers as $customerData) {
            $contactPerson = $customerData['contact_person'] ?? null;
            
            // Remove columns that don't exist in the current customers schema
            unset($customerData['code']);
            unset($customerData['contact_person']);
            
            $customerData['created_at'] = $now;
            $customerData['updated_at'] = $now;
            
            $customerId = DB::table('customers')->insertGetId($customerData);
            
            if ($contactPerson) {
                DB::table('contacts')->insert([
                    'customer_id' => $customerId,
                    'name' => $contactPerson,
                    'phone' => $customerData['phone'],
                    'email' => $customerData['email'],
                    'is_primary' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
