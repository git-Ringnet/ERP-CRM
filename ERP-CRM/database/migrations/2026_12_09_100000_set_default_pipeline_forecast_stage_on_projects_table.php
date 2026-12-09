<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('projects', 'forecast_stage')) {
            DB::table('projects')
                ->where(function ($q) {
                    $q->whereNull('forecast_stage')->orWhere('forecast_stage', '');
                })
                ->update(['forecast_stage' => 'pipeline']);
        }
    }

    public function down(): void
    {
        // No destructive rollback needed
    }
};
