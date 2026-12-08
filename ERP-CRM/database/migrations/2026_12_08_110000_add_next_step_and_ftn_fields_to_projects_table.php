<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            if (!Schema::hasColumn('projects', 'ftn_status')) {
                $table->string('ftn_status')->nullable()->after('registration_status');
            }
            if (!Schema::hasColumn('projects', 'next_step')) {
                $table->text('next_step')->nullable()->after('support_request_note');
            }
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $cols = array_filter(['ftn_status', 'next_step'], fn ($c) => Schema::hasColumn('projects', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
