<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Yêu cầu duyệt ngoại lệ thanh toán: Sales gửi lý do (kèm file nếu có), BOD / người được ủy quyền duyệt hoặc từ chối.
 * schedule_id trống = ngoại lệ toàn đơn; có giá trị = ngoại lệ từng đợt thanh toán.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_exception_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            // Lộ trình được tạo lại khi sửa điều khoản -> yêu cầu của đợt cũ không còn ý nghĩa
            $table->foreignId('schedule_id')->nullable()->constrained('sale_payment_schedules')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->json('attachment_paths')->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['sale_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_exception_requests');
    }
};
