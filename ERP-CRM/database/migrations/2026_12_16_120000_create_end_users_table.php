<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Danh sách End User (EU) tách riêng khỏi danh sách Khách hàng (Partner).
 * Dự án (ĐKDA) và đơn bán (SO) liên kết tới EU qua end_user_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('end_users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 500)->comment('Tên tiếng Việt');
            $table->string('name_en', 500)->nullable()->comment('Tên tiếng Anh');
            $table->string('abbr', 100)->nullable()->comment('Tên viết tắt');
            $table->string('tax_code', 100)->nullable()->comment('MST hoặc website');
            $table->string('tax_key', 100)->nullable()->index()->comment('MST chuẩn hóa để so khớp');
            $table->string('province', 100)->nullable();
            $table->string('industry', 255)->nullable();
            $table->text('address')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_position')->nullable();
            $table->string('contact_phone', 50)->nullable();
            $table->string('contact_email')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('end_user_id')->nullable()->after('customer_id')
                ->constrained('end_users')->nullOnDelete();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('end_user_id')->nullable()->after('customer_id')
                ->constrained('end_users')->nullOnDelete();
        });
        // Không gom dữ liệu cũ: chỉ áp dụng cho ĐKDA / SO lưu từ sau khi cập nhật
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('end_user_id');
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('end_user_id');
        });
        Schema::dropIfExists('end_users');
    }
};
