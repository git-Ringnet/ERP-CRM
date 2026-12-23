<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Notification;
use App\Models\Sale;
use App\Models\SalePaymentSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * payment:recalculate-due-dates sửa hạn đợt thanh toán cũ (tính từ ngày duyệt P&L / PO) theo ngày giao hàng,
 * mặc định chỉ xem trước, không gửi thông báo.
 */
class RecalculatePaymentDueDatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_then_apply_without_notifications(): void
    {
        $customer = Customer::factory()->create();
        $notExported = Sale::factory()->create(['customer_id' => $customer->id, 'status' => 'approved', 'delivery_date' => null, 'total' => 1000]);
        $delivered = Sale::factory()->create(['customer_id' => $customer->id, 'status' => 'approved', 'total' => 1000]);
        $delivered->forceFill(['delivery_date' => '2026-12-10'])->saveQuietly();

        $stale = fn (Sale $sale, array $extra = []) => SalePaymentSchedule::create($extra + [
            'sale_id' => $sale->id, 'sort_order' => 1, 'milestone_name' => 'Thanh toán sau giao hàng', 'percentage' => 100,
            'amount' => 1000, 'trigger_type' => 'ON_CONTRACT_SIGNED', 'due_base' => 'contract_date', 'due_days' => 30,
            'status' => 'overdue', 'due_date' => '2026-10-01', 'trigger_date' => '2026-09-01',
        ]);
        $waiting = $stale($notExported);
        $partly = $stale($notExported, ['sort_order' => 2, 'paid_amount' => 200]);
        $dated = $stale($delivered, ['status' => 'pending']);
        $paid = $stale($notExported, ['sort_order' => 3, 'status' => 'paid', 'paid_amount' => 1000]);
        $notifications = Notification::count();

        // Xem trước: không ghi gì
        $this->artisan('payment:recalculate-due-dates')
            ->expectsOutputToContain('Xem trước: 3 đợt sẽ đổi')
            ->assertSuccessful();
        $this->assertSame(['2026-10-01', 'overdue'], [$waiting->fresh()->due_date->toDateString(), $waiting->fresh()->status]);

        $this->artisan('payment:recalculate-due-dates --apply')
            ->expectsOutputToContain('Đã cập nhật 3 đợt')
            ->assertSuccessful();

        // Chưa giao hàng: bỏ hạn, không còn Quá hạn (đợt đã thu một phần về Thanh toán một phần)
        $this->assertNull($waiting->fresh()->due_date);
        $this->assertSame('pending', $waiting->fresh()->status);
        $this->assertSame('partially_paid', $partly->fresh()->status);
        // Đã giao hàng: hạn = ngày giao + 30 ngày
        $this->assertSame('2027-01-09', $dated->fresh()->due_date->toDateString());
        // Đợt đã thu giữ nguyên hạn cũ
        $this->assertSame(['2026-10-01', 'paid'], [$paid->fresh()->due_date->toDateString(), $paid->fresh()->status]);
        $this->assertSame($notifications, Notification::count());
    }
}
