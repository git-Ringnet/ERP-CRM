<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SupplierSeeder extends Seeder
{
    /**
     * Nhà cung cấp mẫu cho bản demo: toàn bộ là tên hư cấu, không dùng danh sách NCC thật của khách hàng nào.
     */
    public function run(): void
    {
        $suppliers = [
            ['code' => 'NCC001', 'name' => 'Công ty TNHH Phân phối Thiết bị Mạng Sao Mai', 'email' => 'sales@saomai-network.demo', 'phone' => '02838000101', 'address' => '12 Đường số 3, KDC Demo, TP. Thủ Đức, TP.HCM', 'tax_code' => '0319000101', 'contact_person' => 'Nguyễn Minh Tuấn', 'payment_terms' => 30, 'base_discount' => 5, 'product_type' => 'Firewall, Switch, Wifi', 'note' => 'Nhà phân phối thiết bị bảo mật chính'],
            ['code' => 'NCC002', 'name' => 'Công ty CP Công nghệ Bảo mật Thiên Long', 'email' => 'order@thienlong-sec.demo', 'phone' => '02438000102', 'address' => '45 Phố Demo, Quận Cầu Giấy, Hà Nội', 'tax_code' => '0109000102', 'contact_person' => 'Trần Thu Hà', 'payment_terms' => 45, 'base_discount' => 7, 'product_type' => 'License bảo mật, Antivirus', 'note' => null],
            ['code' => 'NCC003', 'name' => 'Công ty TNHH Giải pháp Lưu trữ Đại Dương', 'email' => 'contact@daiduong-storage.demo', 'phone' => '02838000103', 'address' => '88 Đường Demo, Quận 7, TP.HCM', 'tax_code' => '0319000103', 'contact_person' => 'Lê Quốc Bảo', 'payment_terms' => 30, 'base_discount' => 4, 'product_type' => 'NAS, Storage, Backup', 'note' => null],
            ['code' => 'NCC004', 'name' => 'Công ty TNHH Thiết bị Văn phòng Hưng Phát', 'email' => 'kinhdoanh@hungphat-office.demo', 'phone' => '02838000104', 'address' => '200 Đường Demo, Quận 10, TP.HCM', 'tax_code' => '0319000104', 'contact_person' => 'Phạm Thị Lan', 'payment_terms' => 15, 'base_discount' => 3, 'product_type' => 'Laptop, Màn hình, Phụ kiện', 'note' => 'Giao hàng nhanh nội thành'],
            ['code' => 'NCC005', 'name' => 'Công ty CP Camera An Ninh Kim Cương', 'email' => 'sales@kimcuong-cam.demo', 'phone' => '02368000105', 'address' => '17 Đường Demo, Quận Hải Châu, Đà Nẵng', 'tax_code' => '0409000105', 'contact_person' => 'Võ Thành Nam', 'payment_terms' => 30, 'base_discount' => 6, 'product_type' => 'Camera, NVR', 'note' => null],
            ['code' => 'NCC006', 'name' => 'Công ty TNHH Phần mềm Bản quyền Ánh Sao', 'email' => 'license@anhsao-soft.demo', 'phone' => '02438000106', 'address' => '9 Ngõ Demo, Quận Đống Đa, Hà Nội', 'tax_code' => '0109000106', 'contact_person' => 'Đỗ Hoàng Yến', 'payment_terms' => 30, 'base_discount' => 10, 'product_type' => 'Phần mềm, License', 'note' => 'Hỗ trợ kích hoạt license online'],
            ['code' => 'NCC007', 'name' => 'Công ty TNHH Viễn thông Phương Đông', 'email' => 'info@phuongdong-tel.demo', 'phone' => '02838000107', 'address' => '33 Đường Demo, Quận Tân Bình, TP.HCM', 'tax_code' => '0319000107', 'contact_person' => 'Hoàng Gia Huy', 'payment_terms' => 60, 'base_discount' => 5, 'product_type' => 'Router, Thiết bị quang', 'note' => null],
            ['code' => 'NCC008', 'name' => 'Công ty CP Máy chủ và Hạ tầng Bắc Sơn', 'email' => 'server@bacson-infra.demo', 'phone' => '02438000108', 'address' => '71 Đường Demo, Quận Long Biên, Hà Nội', 'tax_code' => '0109000108', 'contact_person' => 'Bùi Văn Khánh', 'payment_terms' => 45, 'base_discount' => 4, 'product_type' => 'Server, Rack, UPS', 'note' => null],
            ['code' => 'NCC009', 'name' => 'Công ty TNHH Linh kiện Điện tử Minh Châu', 'email' => 'order@minhchau-parts.demo', 'phone' => '02748000109', 'address' => 'Lô A5 KCN Demo, Bình Dương', 'tax_code' => '3709000109', 'contact_person' => 'Ngô Thị Mai', 'payment_terms' => 15, 'base_discount' => 2, 'product_type' => 'Cáp mạng, Module quang, Phụ kiện', 'note' => null],
            ['code' => 'NCC010', 'name' => 'Công ty TNHH Dịch vụ Kỹ thuật Hoàn Mỹ', 'email' => 'service@hoanmy-tech.demo', 'phone' => '02838000110', 'address' => '150 Đường Demo, Quận Phú Nhuận, TP.HCM', 'tax_code' => '0319000110', 'contact_person' => 'Đặng Quang Vinh', 'payment_terms' => 30, 'base_discount' => 0, 'product_type' => 'Dịch vụ lắp đặt, bảo trì', 'note' => 'Đối tác thi công'],
        ];

        $now = Carbon::now();
        foreach ($suppliers as $supplier) {
            DB::table('suppliers')->updateOrInsert(
                ['code' => $supplier['code']],
                array_merge($supplier, ['created_at' => $now, 'updated_at' => $now])
            );
        }
    }
}
