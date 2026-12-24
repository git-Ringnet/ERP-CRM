<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\ExchangeRatePeriod;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * PO Team chọn giá nhập VND / USD; mỗi PO chốt tỷ giá kế toán theo ngày tạo PO (tuần chưa cấu hình lấy
 * tuần liền trước); khung tổng tách mua bằng VND / USD và tổng quy đổi theo tỷ giá của từng PO.
 */
class PurchaseOrderPriceCurrencyTest extends TestCase
{
    use RefreshDatabase;

    private Currency $usd;
    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        (new \ReflectionProperty(PurchaseOrder::class, 'usdCurrencyCache'))->setValue(null, null);
        Currency::firstOrCreate(['code' => 'VND'], ['name' => 'Dong', 'name_vi' => 'Đồng', 'symbol' => '₫', 'is_base' => true, 'is_active' => true]);
        $this->usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'name_vi' => 'Đô la Mỹ', 'symbol' => '$', 'is_base' => false, 'is_active' => true]);
        $this->supplier = Supplier::create(['code' => 'SUP1', 'name' => 'Bitdefender', 'email' => 's@example.com', 'phone' => '0900000000']);

        ExchangeRatePeriod::create(['currency_id' => $this->usd->id, 'rate' => 25000, 'start_date' => '2026-12-14', 'end_date' => '2026-12-20']);
        ExchangeRatePeriod::create(['currency_id' => $this->usd->id, 'rate' => 26000, 'start_date' => '2026-12-21', 'end_date' => '2026-12-27']);

        Gate::before(fn () => true);
        $this->actingAs(User::factory()->create());
    }

    private function storePo(string $code, string $currency, string $date, float $price, int $qty = 1): PurchaseOrder
    {
        $this->post(route('purchase-orders.store'), [
            'code' => $code,
            'supplier_id' => $this->supplier->id,
            'order_date' => $date,
            'price_currency' => $currency,
            'exchange_rate' => 99999, // tỷ giá do phần mềm chốt, không lấy số form gửi lên
            'items' => [['product_name' => 'License', 'quantity' => $qty, 'unit_price' => $price]],
        ])->assertSessionHasNoErrors();

        return PurchaseOrder::where('code', $code)->firstOrFail();
    }

    public function test_po_keeps_selected_currency_and_rate_of_its_order_date(): void
    {
        $vnd = $this->storePo('PO-VND', 'VND', '2026-12-22', 2600000, 2);
        $this->assertSame('VND', $vnd->price_currency);
        $this->assertTrue($vnd->isVndPriced());
        $this->assertEquals(5200000, (float) $vnd->total);
        $this->assertEquals(1, (float) $vnd->exchange_rate);
        $this->assertEquals(26000, (float) $vnd->usd_rate);

        // Đơn giá nhỏ nhưng PO Team chọn VND thì vẫn là VND (không đoán theo độ lớn đơn giá)
        $cheap = $this->storePo('PO-VND-CHEAP', 'VND', '2026-12-22', 50000);
        $this->assertTrue($cheap->isVndPriced());

        $usd = $this->storePo('PO-USD', 'USD', '2026-12-15', 100);
        $this->assertSame('USD', $usd->price_currency);
        $this->assertEquals(25000, (float) $usd->exchange_rate);
        $this->assertEquals(100, (float) $usd->total_foreign);
        $this->assertEquals(2500000, (float) $usd->total);

        // Tuần chưa cấu hình: lấy tỷ giá tuần liền trước
        $nextWeek = $this->storePo('PO-USD-NEXT', 'USD', '2027-01-05', 10);
        $this->assertEquals(26000, (float) $nextWeek->usd_rate);
    }

    public function test_rate_is_kept_on_edit_and_taken_again_when_date_or_currency_changes(): void
    {
        $po = $this->storePo('PO-EDIT', 'USD', '2026-12-15', 100);
        $item = $po->items()->first();
        $update = fn (array $data) => $this->put(route('purchase-orders.update', $po), $data + [
            'code' => 'PO-EDIT',
            'items' => [['id' => $item->id, 'product_name' => 'License', 'quantity' => 1, 'unit_price' => 100]],
        ])->assertSessionHasNoErrors();

        // Kế toán sửa tỷ giá tuần đó: PO đã tạo vẫn giữ tỷ giá lúc tạo
        ExchangeRatePeriod::where('start_date', '2026-12-14')->update(['rate' => 25500]);
        $update(['order_date' => '2026-12-15', 'price_currency' => 'USD']);
        $this->assertEquals(25000, (float) $po->fresh()->usd_rate);

        $update(['order_date' => '2026-12-22', 'price_currency' => 'USD']);
        $this->assertEquals(26000, (float) $po->fresh()->usd_rate);
        $this->assertEquals(2600000, (float) $po->fresh()->total);

        $update(['order_date' => '2026-12-22', 'price_currency' => 'VND']);
        $po->refresh();
        $this->assertTrue($po->isVndPriced());
        $this->assertEquals(100, (float) $po->total);
        $this->assertNull($po->total_foreign);
    }

    public function test_totals_split_vnd_and_usd_and_convert_each_po_with_its_own_rate(): void
    {
        $this->storePo('PO-VND', 'VND', '2026-12-22', 2600000);   // 2.600.000đ, tỷ giá 26.000 → $100
        $this->storePo('PO-USD', 'USD', '2026-12-15', 100);       // $100, tỷ giá 25.000 → 2.500.000đ
        $cancelled = $this->storePo('PO-HUY', 'USD', '2026-12-15', 999);
        $cancelled->update(['status' => 'cancelled']);

        $values = PurchaseOrder::summarizeValues(PurchaseOrder::where('status', '!=', 'cancelled')->get());
        $this->assertEquals(2600000, $values['vnd']);
        $this->assertEquals(100, round($values['vnd_in_usd'], 2));
        $this->assertEquals(100, $values['usd']);
        $this->assertEquals(2500000, $values['usd_in_vnd']);
        $this->assertEquals(200, round($values['total_usd'], 2));
        $this->assertEquals(5100000, $values['total_vnd']);

        // SQL dùng ở các tab báo cáo cùng kết quả
        $sql = PurchaseOrder::where('status', '!=', 'cancelled')
            ->selectRaw('SUM(' . PurchaseOrder::usdAmountSql() . ') as usd, SUM(' . PurchaseOrder::vndAmountSql() . ') as vnd')->first();
        $this->assertEquals(200, round((float) $sql->usd, 2));
        $this->assertEquals(5100000, round((float) $sql->vnd));

        $this->get(route('purchase-orders.index'))->assertOk()
            ->assertSee('Mua bằng VNĐ')->assertSee('2.600.000đ')
            ->assertSee('Mua bằng USD')->assertSee('$100.00')
            ->assertSee('$200.00')->assertSee('5.100.000đ');

        // Khung tổng chạy theo bộ lọc đang chọn
        $this->get(route('purchase-orders.index', ['search' => 'PO-VND']))->assertOk()
            ->assertSee('2.600.000đ')->assertDontSee('5.100.000đ');
    }

    public function test_purchase_report_frames_follow_filters(): void
    {
        $this->storePo('PO-VND', 'VND', '2026-12-22', 2600000)->update(['status' => 'approved']);
        $this->storePo('PO-USD', 'USD', '2026-12-15', 100)->update(['status' => 'approved']);

        $this->get(route('purchase-reports.index', ['date_from' => '2026-12-01', 'date_to' => '2026-12-31']))->assertOk()
            ->assertSee('Mua bằng VNĐ')->assertSee('2.600.000đ')
            ->assertSee('$200.00')->assertSee('5.100.000đ');

        $this->get(route('purchase-reports.index', ['date_from' => '2026-12-20', 'date_to' => '2026-12-31']))->assertOk()
            ->assertSee('2.600.000đ')->assertDontSee('5.100.000đ');
    }

    public function test_costs_follow_po_currency_and_list_shows_vnd(): void
    {
        $this->post(route('purchase-orders.store'), [
            'code' => 'PO-VND-COST',
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-22',
            'price_currency' => 'VND',
            'shipping_cost' => 100000,
            'other_cost' => 50000,
            'items' => [['product_name' => 'License', 'quantity' => 2, 'unit_price' => 1000000]],
        ])->assertSessionHasNoErrors();
        $po = PurchaseOrder::where('code', 'PO-VND-COST')->firstOrFail();

        // Chi phí nhập cùng loại tiền với giá nhập (VND), không nhân tỷ giá
        $this->assertEquals(2150000, (float) $po->total);
        $this->assertEquals(2150000 / 26000, $po->valueAmounts()['usd']);

        $this->get(route('purchase-orders.index'))->assertOk()->assertSee('2.150.000đ')->assertDontSee('$2,150,000');
        $this->get(route('purchase-orders.edit', $po))->assertOk()
            ->assertSee('Chi phí khác (<span class="price-currency-code">', false)
            ->assertSee('value="VND" selected', false);

        $row = (new \App\Exports\PurchaseOrdersExport())->map($po->fresh(['supplier', 'currency']));
        $this->assertSame('VND', $row[4]);
        $this->assertEquals(2150000, $row[10]); // tổng theo loại tiền giá nhập
        $this->assertEquals(26000, $row[11]);   // tỷ giá USD đã chốt
        $this->assertEquals(2150000, $row[12]); // quy ra VNĐ
        $this->assertEquals(round(2150000 / 26000, 2), $row[13]);
    }

    public function test_vat_is_kept_apart_from_total_and_shown_in_detail(): void
    {
        $items = [
            ['product_name' => 'Hàng 8%', 'quantity' => 2, 'unit_price' => 1000000, 'vat_percent' => 8],
            ['product_name' => 'Hàng KCT', 'quantity' => 1, 'unit_price' => 500000, 'vat_percent' => -1],
        ];
        $data = ['code' => 'PO-VAT', 'supplier_id' => $this->supplier->id, 'order_date' => '2026-12-22', 'price_currency' => 'VND',
            'discount_percent' => 10, 'other_cost' => 50000, 'items' => $items];
        $this->post(route('purchase-orders.store'), $data)->assertSessionHasNoErrors();
        $po = PurchaseOrder::where('code', 'PO-VAT')->firstOrFail();

        // 2.500.000 - 10% + 50.000 = 2.300.000 chưa VAT; VAT = 2.000.000 * 90% * 8% = 144.000
        $this->assertEquals(2300000, (float) $po->total);
        $this->assertEquals(144000, (float) $po->vat_amount);
        $this->assertEquals(2444000, $po->totalWithVat());
        $this->assertEquals(2300000, $po->valueAmounts()['vnd']);
        $this->assertEquals(2300000, (float) $po->debt_amount);

        $this->get(route('purchase-orders.index'))->assertOk()->assertSee('2.300.000đ')->assertDontSee('2.444.000');
        foreach (['show', 'print'] as $page) {
            $this->get(route("purchase-orders.$page", $po))->assertOk()->assertSee('2,300,000')->assertSee('144,000')->assertSee('2,444,000');
        }

        // Sửa PO: không gửi VAT thì giữ nguyên, đổi VAT thì tính lại
        $rows = $po->items->map(fn ($i) => ['id' => $i->id, 'product_name' => $i->product_name, 'quantity' => (int) $i->quantity, 'unit_price' => $i->unit_price])->all();
        $this->put(route('purchase-orders.update', $po), ['items' => $rows] + $data)->assertSessionHasNoErrors();
        $this->assertEquals(144000, (float) $po->fresh()->vat_amount);
        $rows[0]['vat_percent'] = 10;
        $this->put(route('purchase-orders.update', $po), ['items' => $rows] + $data)->assertSessionHasNoErrors();
        $this->assertEquals(180000, (float) $po->fresh()->vat_amount);

        // Sửa giá ngay trên trang chi tiết: VAT tính lại theo giá mới
        $this->postJson(route('purchase-orders.items.update-price', $rows[0]['id']), ['unit_price' => 500000])->assertOk();
        $this->assertEquals(90000, (float) $po->fresh()->vat_amount);
    }

    public function test_vendor_contract_uses_po_currency(): void
    {
        $vnd = $this->storePo('PO-CT-VND', 'VND', '2026-12-22', 2600000);
        $usd = $this->storePo('PO-CT-USD', 'USD', '2026-12-22', 100);
        $html = fn (PurchaseOrder $po) => (new \App\Exports\SaleContractPurchaseOrderExport($po))->view()->render();

        $this->assertStringContainsString('TOTAL (EX-WORKS) (VND)', $html($vnd));
        $this->assertStringContainsString('Two million six hundred thousand Vietnamese dong only.', $html($vnd));
        $this->assertStringNotContainsString('US$', $html($vnd));
        $this->assertStringContainsString('TOTAL (EX-WORKS) (US$)', $html($usd));
        $this->assertStringContainsString('One hundred US dollars only.', $html($usd));
    }

    public function test_api_returns_configured_rate_with_previous_week_fallback(): void
    {
        $this->getJson(route('api.exchange-rate', ['config' => 1, 'currency_id' => $this->usd->id, 'date' => '2026-12-23']))
            ->assertOk()->assertJson(['rate' => 26000, 'source' => 'period', 'start_date' => '2026-12-21']);

        $this->getJson(route('api.exchange-rate', ['config' => 1, 'currency_id' => $this->usd->id, 'date' => '2027-01-05']))
            ->assertOk()->assertJson(['rate' => 26000, 'source' => 'previous_period']);
    }

    public function test_submit_and_approve_keep_order_date_and_rate_of_creation(): void
    {
        \Illuminate\Support\Carbon::setTestNow('2026-12-18 09:00:00');
        $usd = $this->storePo('PO-DRAFT', 'USD', '2026-12-18', 100);
        $vnd = $this->storePo('PO-DRAFT-VND', 'VND', '2026-12-18', 2600000);

        // Tuần sau mới gửi duyệt và duyệt, tỷ giá tuần đó là 26.000: PO vẫn giữ ngày và tỷ giá lúc tạo
        \Illuminate\Support\Carbon::setTestNow('2026-12-22 09:00:00');
        foreach ([$usd, $vnd] as $po) {
            $this->post(route('purchase-orders.submit-approval', $po));
            $this->assertSame('pending_approval', $po->refresh()->status);
            $this->post(route('purchase-orders.approve', $po));
            $this->assertSame('approved', $po->refresh()->status);
            $this->assertSame('2026-12-18', $po->order_date->toDateString());
            $this->assertEquals(25000, (float) $po->usd_rate);
        }
        $this->assertEquals(2500000, (float) $usd->total);
        $this->assertEquals(2600000, (float) $vnd->total);
        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_ledger_lists_costs_so_rows_add_up_to_po_total(): void
    {
        $this->post(route('purchase-orders.store'), [
            'code' => 'PO-COST', 'supplier_id' => $this->supplier->id, 'order_date' => '2026-12-22', 'price_currency' => 'USD',
            'discount_percent' => 10, 'shipping_cost' => 30, 'other_cost' => 100,
            'items' => [['product_name' => 'License', 'quantity' => 2, 'unit_price' => 600]],
        ])->assertSessionHasNoErrors();
        $plain = $this->storePo('PO-PLAIN', 'USD', '2026-12-22', 100);
        PurchaseOrder::query()->update(['status' => 'approved']);

        $rows = collect((new \App\Exports\PurchaseOrderLedgerExport('2026-12-01', '2026-12-31'))->data()['sheets'][0]['rows'])->whereNotNull('values');
        $this->assertSame(['License', 'Chiết khấu (10%)', 'Phí vận chuyển', 'Chi phí khác', 'License'], $rows->pluck('values.I')->values()->all());
        $expected = PurchaseOrder::sum('total_foreign');
        $this->assertEquals(1310, (float) $expected);
        $this->assertEquals($expected, $rows->sum('values.P'));

        $sheet = (new \App\Exports\PurchaseOrderLedgerExport('2026-12-01', '2026-12-31'))->build()->getSheet(0);
        $this->assertEquals(-120, $sheet->getCell('P7')->getValue());

        $this->get(route('purchase-reports.po-ledger', ['date_from' => '2026-12-01', 'date_to' => '2026-12-31']))
            ->assertOk()->assertSee('Bitdefender (2)')->assertSee('-$120.00')->assertSee('Chi phí khác');
    }
}
