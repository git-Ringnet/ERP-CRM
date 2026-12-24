<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\ExchangeRatePeriod;
use App\Models\Notification;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PnlExchangeRateTest extends TestCase
{
    use RefreshDatabase;

    private Currency $vnd;
    private Currency $usd;
    private User $admin;
    private User $accountant;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vnd = Currency::firstOrCreate(['code' => 'VND'], ['name' => 'Dong', 'name_vi' => 'Đồng', 'symbol' => '₫', 'is_base' => true, 'is_active' => true]);
        $this->usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'name_vi' => 'Đô la Mỹ', 'symbol' => '$', 'is_base' => false, 'is_active' => true]);

        $this->admin = $this->userWithRole('super_admin');
        $this->accountant = $this->userWithRole('accountant');
        $this->staff = $this->userWithRole('sales_staff');

        ExchangeRate::create(['currency_id' => $this->usd->id, 'rate' => 25000, 'effective_date' => '2026-12-01', 'source' => 'manual']);
    }

    private function userWithRole(string $slug): User
    {
        $role = Role::where('slug', $slug)->first() ?? Role::factory()->create(['slug' => $slug, 'name' => $slug]);
        $user = User::factory()->create(['status' => 'active', 'is_locked' => false]);
        $user->roles()->attach($role->id);

        return $user->fresh();
    }

    private function period(string $start, string $end, float $rate): ExchangeRatePeriod
    {
        return ExchangeRatePeriod::create(['currency_id' => $this->usd->id, 'rate' => $rate, 'start_date' => $start, 'end_date' => $end]);
    }

    private function sale(string $date): Sale
    {
        $customer = Customer::factory()->create();

        return Sale::create([
            'code' => 'SO-T-' . uniqid(), 'type' => 'retail', 'customer_id' => $customer->id, 'customer_name' => $customer->name,
            'user_id' => $this->staff->id, 'date' => $date, 'subtotal' => 10000000, 'total' => 10000000,
            'currency_id' => $this->vnd->id, 'exchange_rate' => 1, 'status' => 'pending', 'pl_status' => 'draft',
        ]);
    }

    private function item(Sale $sale, array $extra = []): SaleItem
    {
        $product = Product::factory()->create();

        return SaleItem::create($extra + [
            'sale_id' => $sale->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'quantity' => 1, 'price' => 10000000, 'total' => 10000000, 'cost_price' => 0, 'cost_total' => 0,
        ])->fresh();
    }

    private function savePnl(Sale $sale, SaleItem $item, float $rate, float $usd = 100)
    {
        return $this->actingAs($this->admin)->post(route('sales.updatePnL', $sale), [
            'trade_up_matrix' => 'none',
            'items' => [[
                'id' => $item->id, 'usd_price' => $usd, 'exchange_rate' => $rate, 'estimated_cost_usd' => $usd,
                'cost_price' => $usd * $rate, 'cost_total' => $usd * $rate, 'total' => 10000000,
            ]],
        ]);
    }

    private function alerts(): int
    {
        return Notification::where('user_id', $this->accountant->id)->where('type', 'pnl_rate_deviation')->count();
    }

    public function test_rate_lookup_uses_period_then_previous_period_then_daily_rate(): void
    {
        $this->period('2026-12-14', '2026-12-20', 26200);

        $this->assertSame(26200.0, ExchangeRatePeriod::pnlRateFor('2026-12-14'));
        $this->assertSame(26200.0, ExchangeRatePeriod::pnlRateFor('2026-12-20'));
        // Tuần chưa cấu hình: lấy tỷ giá tuần liền trước (giống PO)
        $this->assertSame(26200.0, ExchangeRatePeriod::pnlRateFor('2026-12-21'));
        $this->assertSame(26200.0, ExchangeRatePeriod::pnlRateFor('2027-01-15'));
        // Trước khoảng cấu hình đầu tiên: lấy tỷ giá theo ngày
        $this->assertSame(25000.0, ExchangeRatePeriod::pnlRateFor('2026-12-05'));
        $this->assertNull(ExchangeRatePeriod::pnlRateFor('2026-11-01'));
    }

    public function test_period_crud_rejects_overlap_and_unauthorized_user(): void
    {
        $data = ['currency_id' => $this->usd->id, 'rate' => 26200, 'start_date' => '2026-12-14', 'end_date' => '2026-12-20'];

        $this->actingAs($this->staff)->post(route('exchange-rate-periods.store'), $data)->assertForbidden();
        $this->actingAs($this->accountant)->post(route('exchange-rate-periods.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('exchange-rate-periods.store'), ['start_date' => '2026-12-20', 'end_date' => '2026-12-31'] + $data)
            ->assertSessionHasErrors('start_date');
        $this->assertSame(1, ExchangeRatePeriod::count());

        $period = ExchangeRatePeriod::first();
        $this->put(route('exchange-rate-periods.update', $period), ['rate' => 26300] + $data)->assertSessionHasNoErrors();
        $this->assertEquals(26300, $period->fresh()->rate);

        $this->get(route('exchange-rates.index'))->assertOk()->assertSee('14/12/2026 - 20/12/2026')->assertSee('26,300')->assertDontSee('26,300.00');
        $this->delete(route('exchange-rate-periods.destroy', $period))->assertRedirect();
        $this->assertSame(0, ExchangeRatePeriod::count());
    }

    public function test_new_item_snapshots_rate_and_keeps_it_when_config_changes(): void
    {
        $period = $this->period('2026-12-14', '2026-12-20', 26200);
        $sale = $this->sale('2026-12-16');
        $item = $this->item($sale);
        $this->assertEquals(26200, $item->exchange_rate);
        $this->assertEquals(26200, $item->config_exchange_rate);

        $period->update(['rate' => 27000]);
        $this->savePnl($sale, $item, 26200)->assertSessionHas('success');
        $this->assertEquals(26200, $item->fresh()->exchange_rate);
        $this->assertSame(0, $this->alerts());
    }

    public function test_deviation_is_saved_and_reported_once_per_change(): void
    {
        $this->period('2026-12-14', '2026-12-20', 26200);
        $sale = $this->sale('2026-12-16');
        $item = $this->item($sale);

        $this->savePnl($sale, $item, 26500)->assertSessionHas('success');
        $this->assertEquals(26500, $item->fresh()->exchange_rate);
        $this->assertEquals(26200, $item->fresh()->config_exchange_rate);
        $this->assertSame(1, $this->alerts());

        $this->savePnl($sale, $item, 26500);
        $this->assertSame(1, $this->alerts());

        $this->savePnl($sale, $item, 26600);
        $this->assertSame(2, $this->alerts());

        $this->savePnl($sale, $item, 26200);
        $this->assertSame(2, $this->alerts());
    }

    public function test_legacy_item_is_compared_with_its_own_saved_rate(): void
    {
        $this->period('2026-12-14', '2026-12-20', 26200);
        $sale = $this->sale('2026-12-16');
        $item = $this->item($sale, ['usd_price' => 100, 'exchange_rate' => 26000]);
        $this->assertNull($item->config_exchange_rate);

        $this->savePnl($sale, $item, 26000);
        $this->assertSame(0, $this->alerts());
        $this->savePnl($sale, $item, 26100);
        $this->assertSame(1, $this->alerts());

        // Dòng nhập giá VND với tỷ giá 1 không bị đổi tỷ giá
        $vndItem = $this->item($sale, ['usd_price' => 4000000, 'exchange_rate' => 1]);
        $this->assertEquals(1, $vndItem->exchange_rate);
    }

    public function test_pnl_tab_renders_rate_warning_data(): void
    {
        $this->period('2026-12-14', '2026-12-20', 26200);
        $sale = $this->sale('2026-12-16');
        $item = $this->item($sale);
        // Đơn nháp cũ, chưa từng điền P&L
        $item->forceFill(['exchange_rate' => 1, 'config_exchange_rate' => null])->saveQuietly();

        $this->actingAs($this->admin)->get(route('sales.show', $sale))->assertOk()
            ->assertSee('exchange_rate: 26200', false)
            ->assertSee('ref_rate: 26200', false)
            ->assertSee('Khác tỷ giá chuẩn', false)
            ->assertSee('Tỷ giá chuẩn của đơn');
    }
}
