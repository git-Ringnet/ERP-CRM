<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu demo: 10 thông báo cho tài khoản admin demo (khách dùng thử đăng nhập bằng tài khoản này).
 */
class NotificationSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();
        $admin = User::where('email', 'admin@demo.com')->first() ?? User::orderBy('id')->first();
        if (!$admin) {
            return;
        }

        $sale = DB::table('sales')->orderBy('id')->first(['id', 'code']);
        $po = DB::table('purchase_orders')->orderBy('id')->first(['id', 'code']);
        $quotation = DB::table('quotations')->orderBy('id')->first(['id', 'code']);

        // [loại, tiêu đề, nội dung, link, icon, màu, đã đọc, cách đây (giờ)]
        $rows = [
            ['sale_approval', 'Đơn hàng chờ duyệt', 'Đơn hàng ' . ($sale->code ?? 'SO-DEMO') . ' đang chờ bạn duyệt P&L.', $sale ? route('sales.show', $sale->id, false) : null, 'fas fa-file-invoice-dollar', 'blue', false, 1],
            ['quotation_approval', 'Báo giá cần duyệt', 'Báo giá ' . ($quotation->code ?? 'QT-DEMO') . ' vừa được gửi duyệt.', $quotation ? route('quotations.show', $quotation->id, false) : null, 'fas fa-file-alt', 'indigo', false, 3],
            ['purchase_order', 'Đơn mua hàng đã được xác nhận', 'Nhà cung cấp đã xác nhận đơn mua ' . ($po->code ?? 'PO-DEMO') . '.', $po ? route('purchase-orders.show', $po->id, false) : null, 'fas fa-shopping-cart', 'green', false, 5],
            ['warehouse_alert', 'Hàng đã về kho', 'Lô hàng thiết bị mạng đã nhập Kho Chính HCM.', route('imports.index', [], false), 'fas fa-truck-loading', 'teal', false, 8],
            ['low_stock', 'Cảnh báo tồn kho thấp', 'Sản phẩm Chuột không dây Logitech M185 sắp hết hàng.', route('inventory.index', [], false), 'fas fa-exclamation-triangle', 'orange', true, 20],
            ['opportunity', 'Lịch gặp khách hàng ngày mai', 'Bạn có lịch demo giải pháp WiFi với khách hàng lúc 09:00.', route('opportunities.index', [], false), 'fas fa-handshake', 'purple', false, 24],
            ['payment', 'Khách hàng đã thanh toán', 'Công ty TNHH ABC đã thanh toán 50% giá trị đơn hàng.', route('customer-debts.index', [], false), 'fas fa-money-bill-wave', 'green', true, 30],
            ['marketing', 'Sự kiện marketing được duyệt', 'Roadshow Giải pháp WiFi tại Hà Nội đã được phê duyệt ngân sách.', route('marketing-events.index', [], false), 'fas fa-bullhorn', 'pink', true, 48],
            ['work_schedule', 'Công việc sắp đến hạn', 'Họp tổng kết kinh doanh tháng sẽ diễn ra trong tuần tới.', route('work-schedules.index', [], false), 'fas fa-calendar-alt', 'yellow', true, 60],
            ['system', 'Chào mừng bạn đến với bản demo', 'Dữ liệu trên hệ thống là dữ liệu mẫu, bạn có thể thao tác thử mọi chức năng.', route('dashboard', [], false), 'fas fa-info-circle', 'gray', true, 72],
        ];

        foreach ($rows as [$type, $title, $message, $link, $icon, $color, $isRead, $hoursAgo]) {
            $at = $now->copy()->subHours($hoursAgo);
            DB::table('notifications')->insert([
                'user_id' => $admin->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => null,
                'link' => $link,
                'icon' => $icon,
                'color' => $color,
                'is_read' => $isRead,
                'read_at' => $isRead ? $at->copy()->addHour() : null,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }
    }
}
