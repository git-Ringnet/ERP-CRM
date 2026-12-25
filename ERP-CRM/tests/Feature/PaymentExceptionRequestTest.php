<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Notification;
use App\Models\PaymentExceptionRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Ngoại lệ thanh toán: Sales chỉ gửi yêu cầu, BOD (hoặc người được BOD ủy quyền) duyệt / từ chối.
 */
class PaymentExceptionRequestTest extends TestCase
{
    use RefreshDatabase;

    protected User $salesUser;
    protected User $directorUser;
    protected User $otherUser;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->salesUser = $this->userWithRole('sales_staff');
        $this->directorUser = $this->userWithRole('director');
        $this->otherUser = $this->userWithRole('sales_staff');

        $this->customer = new Customer();
        $this->customer->name = 'Exception Cust';
        $this->customer->debt_days = 10;
        $this->customer->tax_code = '0987654321';
        $this->customer->save();
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['slug' => $slug], ['name' => $slug]);
        $user->roles()->syncWithoutDetaching([$role->id]);
        if ($slug === 'sales_staff') {
            $permission = Permission::firstOrCreate(['slug' => 'view_own_sales'], [
                'name' => 'Xem đơn bán của mình', 'module' => 'sales', 'action' => 'view_own',
            ]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return $user;
    }

    private function makeSale(): Sale
    {
        return Sale::create([
            'code' => 'EXC' . uniqid(),
            'type' => 'project',
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'user_id' => $this->salesUser->id,
            'date' => now(),
            'total' => 10000000,
            'pl_status' => 'approved',
            'payment_term_type' => 'milestones',
            'payment_terms' => [
                [
                    'milestone_name' => 'Đợt 1',
                    'percentage' => 50,
                    'amount' => 5000000,
                    'required_before' => 'before_order',
                    'timing' => 'after_contract',
                    'required_docs' => 'unc',
                    'due_days' => 5,
                    'status' => 'unpaid',
                ],
                [
                    'milestone_name' => 'Đợt 2',
                    'percentage' => 50,
                    'amount' => 5000000,
                    'required_before' => 'before_export',
                    'timing' => 'after_delivery',
                    'required_docs' => 'unc',
                    'due_days' => 5,
                    'status' => 'unpaid',
                ],
            ],
        ]);
    }

    public function test_sales_cannot_self_approve_whole_order_exception_even_with_note(): void
    {
        $sale = $this->makeSale();

        $this->actingAs($this->salesUser)
            ->post(route('sales.approvePaymentException', $sale), ['note' => 'Khách quen'])
            ->assertSessionHas('error');

        $this->assertFalse((bool) $sale->fresh()->is_payment_exception);
    }

    public function test_sales_request_then_bod_approves_whole_order(): void
    {
        $sale = $this->makeSale();

        $this->actingAs($this->salesUser)
            ->post(route('sales.requestPaymentException', $sale), [
                'note' => 'Khách đã chuyển cọc, chờ kế toán xác nhận',
                'payment_exception_files' => [UploadedFile::fake()->create('unc.pdf', 50)],
            ])
            ->assertSessionHas('success');

        $request = PaymentExceptionRequest::where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame('pending', $request->status);
        $this->assertNull($request->schedule_id);
        $this->assertCount(1, $request->attachment_paths);
        $this->assertFalse((bool) $sale->fresh()->is_payment_exception);
        $this->assertTrue(Notification::where('user_id', $this->directorUser->id)->where('type', 'payment_exception_request')->exists());

        // Gửi trùng khi đang chờ -> báo lỗi
        $this->actingAs($this->salesUser)
            ->post(route('sales.requestPaymentException', $sale), ['note' => 'Gửi lại'])
            ->assertSessionHas('error');
        $this->assertSame(1, PaymentExceptionRequest::where('sale_id', $sale->id)->count());

        // Trang đơn hàng hiển thị yêu cầu đang chờ cho cả Sales và BOD
        $this->actingAs($this->salesUser)->get(route('sales.show', $sale))->assertOk()->assertSee('Đang chờ BOD duyệt');
        $this->actingAs($this->directorUser)->get(route('sales.show', $sale))->assertOk()->assertSee('Từ chối')
            ->assertSee('Cần bạn duyệt:')->assertSee('Ngoại lệ thanh toán toàn đơn')->assertSee('flex flex-col gap-4', false);
        $this->actingAs($this->salesUser)->get(route('sales.show', $sale))->assertDontSee('Cần bạn duyệt:');

        $this->actingAs($this->directorUser)
            ->post(route('sales.approvePaymentException', $sale), ['note' => 'Đồng ý'])
            ->assertSessionHas('success');

        $sale->refresh();
        $this->assertTrue((bool) $sale->is_payment_exception);
        $this->assertNotNull($sale->payment_exception_file);

        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertSame($this->directorUser->id, $request->decided_by);
        $this->assertSame('Đồng ý', $request->decision_note);

        $log = $sale->paymentApprovalLogs()->where('action', 'bod_exception_approved')->firstOrFail();
        $this->assertStringContainsString('Khách đã chuyển cọc', $log->reason);
        $this->assertStringContainsString('BOD: Đồng ý', $log->reason);
    }

    public function test_request_requires_reason_and_only_owner_can_request(): void
    {
        $sale = $this->makeSale();

        $this->actingAs($this->salesUser)
            ->post(route('sales.requestPaymentException', $sale), ['note' => '   '])
            ->assertSessionHas('error');

        $this->actingAs($this->otherUser)
            ->post(route('sales.requestPaymentException', $sale), ['note' => 'Không phải đơn của tôi'])
            ->assertSessionHas('error');

        $this->assertSame(0, PaymentExceptionRequest::count());
    }

    public function test_bod_rejects_request_and_sales_can_send_again(): void
    {
        $sale = $this->makeSale();

        $this->actingAs($this->salesUser)
            ->post(route('sales.requestPaymentException', $sale), ['note' => 'Lý do 1']);
        $request = PaymentExceptionRequest::firstOrFail();

        // Sales không tự từ chối / duyệt được
        $this->actingAs($this->salesUser)
            ->post(route('sales.paymentExceptionRequests.reject', $request), ['rejection_reason' => 'x'])
            ->assertSessionHas('error');

        // BOD phải nhập lý do khi từ chối
        $this->actingAs($this->directorUser)
            ->post(route('sales.paymentExceptionRequests.reject', $request), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');

        $this->actingAs($this->directorUser)
            ->post(route('sales.paymentExceptionRequests.reject', $request), ['rejection_reason' => 'Chưa đủ chứng từ'])
            ->assertSessionHas('success');

        $request->refresh();
        $this->assertSame('rejected', $request->status);
        $this->assertSame('Chưa đủ chứng từ', $request->decision_note);
        $this->assertFalse((bool) $sale->fresh()->is_payment_exception);
        $this->assertTrue(Notification::where('user_id', $this->salesUser->id)->where('message', 'like', '%Chưa đủ chứng từ%')->exists());
        $this->assertTrue($sale->paymentApprovalLogs()->where('action', 'bod_exception_rejected')->exists());

        $this->actingAs($this->salesUser)->get(route('sales.show', $sale))->assertOk()->assertSee('Chưa đủ chứng từ');

        $this->actingAs($this->salesUser)
            ->post(route('sales.requestPaymentException', $sale), ['note' => 'Lý do 2, đã bổ sung UNC'])
            ->assertSessionHas('success');
        $this->assertSame(1, PaymentExceptionRequest::pending()->count());
    }

    public function test_delegate_can_approve_whole_order(): void
    {
        $sale = $this->makeSale();
        $sale->update(['payment_exception_delegated_to' => $this->otherUser->id]);

        $this->actingAs($this->salesUser)
            ->post(route('sales.requestPaymentException', $sale), ['note' => 'Cần xuất gấp']);
        $this->assertTrue(Notification::where('user_id', $this->otherUser->id)->where('type', 'payment_exception_request')->exists());

        $this->actingAs($this->otherUser)
            ->post(route('sales.approvePaymentException', $sale), [])
            ->assertSessionHas('success');

        $this->assertTrue((bool) $sale->fresh()->is_payment_exception);
        $this->assertSame('approved', PaymentExceptionRequest::firstOrFail()->status);
    }

    public function test_milestone_request_approve_and_reject(): void
    {
        $sale = $this->makeSale();
        [$first, $second] = $sale->paymentSchedules()->get()->all();

        // Sales không tự duyệt đợt
        $this->actingAs($this->salesUser)
            ->post(route('sales.milestones.approveException', [$sale->id, 0]), ['exception_reason' => 'Tự duyệt'])
            ->assertSessionHas('error');
        $this->assertNotSame('exception_approved', $first->fresh()->status);

        // Gửi yêu cầu cho cả hai đợt
        $this->actingAs($this->salesUser)
            ->post(route('sales.milestones.requestException', [$sale->id, 0]), ['exception_reason' => 'Đợt 1 khách chuyển sau'])
            ->assertSessionHas('success');
        $this->actingAs($this->salesUser)
            ->post(route('sales.milestones.requestException', [$sale->id, 1]), ['exception_reason' => 'Đợt 2 xuất trước'])
            ->assertSessionHas('success');

        $req1 = PaymentExceptionRequest::where('schedule_id', $first->id)->firstOrFail();
        $req2 = PaymentExceptionRequest::where('schedule_id', $second->id)->firstOrFail();
        $this->assertSame('pending', $req1->status);
        $this->assertNotSame('exception_approved', $first->fresh()->status);

        $this->actingAs($this->directorUser)->get(route('sales.show', $sale))->assertOk()->assertSee('_milestoneExceptions', false);

        // BOD duyệt đợt 1 -> dùng lý do của Sales
        $this->actingAs($this->directorUser)
            ->post(route('sales.milestones.approveException', [$sale->id, 0]), [])
            ->assertSessionHas('success');
        $this->assertSame('exception_approved', $first->fresh()->status);
        $this->assertSame('approved', $req1->fresh()->status);
        $this->assertSame('pending', $req2->fresh()->status);

        // BOD từ chối đợt 2
        $this->actingAs($this->directorUser)
            ->post(route('sales.paymentExceptionRequests.reject', $req2), ['rejection_reason' => 'Không đồng ý'])
            ->assertSessionHas('success');
        $this->assertSame('rejected', $req2->fresh()->status);
        $this->assertNotSame('exception_approved', $second->fresh()->status);

        // Đợt đã duyệt ngoại lệ thì không gửi yêu cầu nữa
        $this->actingAs($this->salesUser)
            ->post(route('sales.milestones.requestException', [$sale->id, 0]), ['exception_reason' => 'Lại'])
            ->assertSessionHas('error');
    }

    public function test_things_to_approve_are_listed_on_top_for_the_right_person(): void
    {
        $accountant = $this->userWithRole('accountant');
        $permission = Permission::firstOrCreate(['slug' => 'view_all_sales'], ['name' => 'Xem đơn bán', 'module' => 'sales', 'action' => 'view_all']);
        foreach (['accountant', 'director'] as $slug) {
            Role::where('slug', $slug)->first()->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $sale = $this->makeSale();
        $url = route('sales.show', $sale);

        // Chưa có gì chờ duyệt: Kế toán vẫn thấy điều khoản thanh toán ở trên, Sales giữ bố cục cũ
        $this->actingAs($accountant)->get($url)->assertOk()->assertDontSee('Cần bạn duyệt:')->assertSee('style="order: -2"', false);
        $this->actingAs($this->salesUser)->get($url)->assertOk()->assertDontSee('style="order: -2"', false);

        $sale->paymentSchedules()->firstOrFail()->update(['status' => 'pending_finance']);
        \App\Models\PnlReopenRequest::create(['sale_id' => $sale->id, 'requested_by' => $this->salesUser->id, 'reason' => 'Bổ sung hàng', 'status' => 'pending']);
        \App\Models\SaleCancelRequest::create(['sale_id' => $sale->id, 'requested_by' => $this->salesUser->id, 'reason' => 'Khách hủy', 'status' => 'pending']);

        $this->actingAs($this->directorUser)->get($url)->assertOk()
            ->assertSee('Cần bạn duyệt:')->assertSee('UNC 1 đợt thanh toán')
            ->assertSee('</i> Mở lại P&L', false)->assertSee('</i> Hủy đơn hàng', false)->assertSee('order: -3', false);
        // Kế toán chỉ thấy phần UNC, không thấy việc của BOD
        $this->actingAs($accountant)->get($url)->assertOk()
            ->assertSee('UNC 1 đợt thanh toán')->assertDontSee('</i> Mở lại P&L', false)->assertDontSee('order: -3', false);
        $this->actingAs($this->salesUser)->get($url)->assertOk()->assertDontSee('Cần bạn duyệt:');
    }
}
