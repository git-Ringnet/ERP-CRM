<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Đơn nháp mang số riêng, số PO chính thức cấp khi xác nhận, theo từng hãng và theo năm xác nhận.
 * Từ 2027, số của PO đã hủy được cấp lại cho PO tạo sau đó.
 */
class PurchaseOrderNumberingTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $fortinet;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        (new \ReflectionProperty(PurchaseOrder::class, 'usdCurrencyCache'))->setValue(null, null);
        $this->user = User::factory()->create();
        Gate::before(fn ($user) => $user->is($this->user) ? true : null);
        $this->user->roles()->attach(Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin'])->id);
        $this->actingAs($this->user);
        $this->fortinet = Supplier::create(['code' => 'FN', 'name' => 'Fortinet', 'email' => 'f@example.com', 'phone' => '0900000001']);
        $this->travelTo('2026-12-30 09:00:00');
    }

    private function po(string $code, string $status = 'pending_approval', array $extra = []): PurchaseOrder
    {
        $po = PurchaseOrder::create(['code' => $code, 'supplier_id' => $this->fortinet->id, 'order_date' => now(), 'status' => $status, 'created_by' => $this->user->id] + $extra);
        $po->items()->create(['product_name' => 'A', 'quantity' => 1, 'ordered_quantity' => 1, 'unit' => 'Cái', 'unit_price' => 10, 'total' => 10]);
        $po->items()->create(['product_name' => 'B', 'quantity' => 1, 'ordered_quantity' => 1, 'unit' => 'Cái', 'unit_price' => 10, 'total' => 10]);

        return $po;
    }

    private function storeForm(string $code, array $extra = []): PurchaseOrder
    {
        $this->post(route('purchase-orders.store'), [
            'code' => $code, 'supplier_id' => $this->fortinet->id, 'order_date' => now()->toDateString(),
            'items' => [['product_name' => 'A', 'quantity' => 1, 'unit_price' => 10]],
        ] + $extra)->assertSessionHasNoErrors()->assertSessionMissing('error');

        return PurchaseOrder::latest('id')->firstOrFail();
    }

    private function confirm(PurchaseOrder $po, array $extra = []): void
    {
        $this->post(route('purchase-orders.draft.confirm', $po->id), ['cpq_number' => 'CPQ1', 'note' => ''] + $extra)
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
    }

    public function test_draft_gets_official_number_of_the_year_it_is_confirmed(): void
    {
        $this->po('0118/2026/TH-Fortinet');
        $draft = $this->storeForm('0119/2026/TH-Fortinet');
        $this->assertStringStartsWith('NHAP-', $draft->code);
        $oldDraft = $this->po('0117/2026/TH-Fortinet', 'draft'); // nháp tạo trước khi có số nháp
        $second = $this->storeForm('0119/2026/TH-Fortinet');
        $this->assertNotSame($draft->code, $second->code);

        // Xác nhận trong 2026: nối tiếp 2026
        $this->confirm($second);
        $this->assertSame('0119/2026/TH-Fortinet', $second->fresh()->code);

        $this->travelTo('2027-01-01 00:05:00');
        $this->confirm($draft);
        $this->assertSame('0001/2027/TH-Fortinet', $draft->fresh()->code);
        $this->post(route('purchase-orders.submit-approval', $oldDraft))->assertSessionMissing('error');
        $this->assertSame(['0002/2027/TH-Fortinet', 'pending_approval'], [$oldDraft->fresh()->code, $oldDraft->fresh()->status]);

        // Hãng khác đếm riêng
        $this->assertSame('0001/2027/TH-Qnap', PurchaseOrder::generateCode('Qnap'));
    }

    public function test_po_date_and_rate_follow_the_confirmation_date(): void
    {
        \App\Models\Currency::firstOrCreate(['code' => 'VND'], ['name' => 'Dong', 'name_vi' => 'Đồng', 'symbol' => '₫', 'is_base' => true, 'is_active' => true]);
        $usd = \App\Models\Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'name_vi' => 'Đô la Mỹ', 'symbol' => '$', 'is_base' => false, 'is_active' => true]);
        foreach ([[25000, '2026-12-28', '2026-12-31'], [26000, '2027-01-01', '2027-01-07']] as [$rate, $from, $to]) {
            \App\Models\ExchangeRatePeriod::create(['currency_id' => $usd->id, 'rate' => $rate, 'start_date' => $from, 'end_date' => $to]);
        }
        $drafts = [$this->storeForm(PurchaseOrder::generateCode('Fortinet')), $this->storeForm(PurchaseOrder::generateCode('Fortinet'))];
        $manual = $this->storeForm('T.H-ABC-2026-1');
        $this->assertEquals(250000, (float) $drafts[0]->total);

        $this->travelTo('2027-01-02 09:00:00');
        $this->confirm($drafts[0]);
        $this->post(route('purchase-orders.submit-approval', $drafts[1]))->assertSessionMissing('error');
        $this->post(route('purchase-orders.submit-approval', $manual))->assertSessionMissing('error');

        foreach ($drafts as $i => $po) {
            $po->refresh();
            $this->assertSame(['000' . ($i + 1) . '/2027/TH-Fortinet', '2027-01-02'], [$po->code, $po->order_date->toDateString()]);
            $this->assertEquals([26000, 260000, 10], [(float) $po->usd_rate, (float) $po->total, (float) $po->total_foreign]);
        }
        $manual->refresh();
        $this->assertSame('2026-12-30', $manual->order_date->toDateString());
        $this->assertEquals(250000, (float) $manual->total);
    }

    public function test_partial_confirm_keeps_the_draft_number_on_the_rest(): void
    {
        $this->travelTo('2027-01-02 09:00:00');
        $draft = $this->po(PurchaseOrder::generateDraftCode(), 'draft');
        $draftCode = $draft->code;
        $this->confirm($draft, ['item_ids' => [$draft->items()->first()->id]]);

        $this->assertSame([$draftCode, 'draft'], [$draft->fresh()->code, $draft->fresh()->status]);
        $this->assertSame(1, PurchaseOrder::where('code', '0001/2027/TH-Fortinet')->where('status', 'pending_approval')->count());
        $this->assertSame(2, PurchaseOrder::count());
    }

    public function test_cancelled_number_is_reused_from_2027_only(): void
    {
        $this->po('0113/2026/TH-Fortinet-HUY', 'cancelled');
        $this->po('0118/2026/TH-Fortinet');
        $this->assertSame('0119/2026/TH-Fortinet', PurchaseOrder::generateCode('Fortinet'));

        $this->travelTo('2027-03-01 09:00:00');
        $pos = collect(range(1, 6))->map(fn ($i) => $this->po("000{$i}/2027/TH-Fortinet"));
        $this->post(route('purchase-orders.cancel', $pos[4]), ['reason' => 'Sai', 'cancel_reason' => 'Sai'])->assertSessionMissing('error');
        $this->assertSame('0005/2027/TH-Fortinet-HUY', $pos[4]->fresh()->code);
        $this->post(route('purchase-orders.return-to-needs-ordering', $pos[2]))->assertSessionMissing('error');
        $this->assertSame('0003/2027/TH-Fortinet-HUY', $pos[2]->fresh()->code);

        $new = collect(range(1, 3))->map(fn () => $this->storeForm(PurchaseOrder::generateCode('Fortinet'), ['submit_approval' => 1])->code);
        $this->assertSame(['0003/2027/TH-Fortinet', '0005/2027/TH-Fortinet', '0007/2027/TH-Fortinet'], $new->all());

        // Hủy lần nữa rồi vẫn cấp lại được
        $this->post(route('purchase-orders.cancel', PurchaseOrder::where('code', '0005/2027/TH-Fortinet')->first()), ['reason' => 'Sai', 'cancel_reason' => 'Sai']);
        $this->assertDatabaseHas('purchase_orders', ['code' => '0005/2027/TH-Fortinet-HUY2']);
        $this->assertSame('0005/2027/TH-Fortinet', PurchaseOrder::generateCode('Fortinet'));
    }

    public function test_existing_official_or_manual_number_is_kept(): void
    {
        $manual = $this->storeForm('T.H-ABC-2026-1');
        $this->assertSame('T.H-ABC-2026-1', $manual->code);

        // Đã đặt với hãng rồi Hold, bị từ chối: sang năm mới vẫn giữ số đã chốt với hãng
        $ordered = $this->po('0100/2026/TH-Fortinet', 'draft', ['revision_previous_status' => 'approved']);
        $this->travelTo('2027-01-05 09:00:00');
        $rejected = $this->po('0009/2027/TH-Fortinet', 'draft');
        foreach ([$manual, $ordered, $rejected] as $po) {
            $code = $po->code;
            $this->post(route('purchase-orders.submit-approval', $po))->assertSessionMissing('error');
            $this->assertSame([$code, 'pending_approval'], [$po->fresh()->code, $po->fresh()->status]);
        }
    }
}
