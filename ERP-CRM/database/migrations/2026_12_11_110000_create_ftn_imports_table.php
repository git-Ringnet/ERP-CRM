<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ftn_imports')) {
            return;
        }

        Schema::create('ftn_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('file_name');
            $table->unsignedInteger('updated_rows')->default(0);
            $table->json('summary');
            // Chi tiết đối chiếu (dòng hợp lệ / bỏ qua / dự án không khớp dòng nào) để tải lại Excel
            $table->longText('report');
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ftn_imports');
    }
};
