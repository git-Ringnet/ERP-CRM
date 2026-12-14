<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu demo: ngoại tệ USD / EUR và 10 dòng tỷ giá (giá trị minh họa, không phải tỷ giá thật).
 */
class ExchangeRateSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();
        $creator = User::orderBy('id')->value('id');

        $usd = Currency::updateOrCreate(['code' => 'USD'], [
            'name' => 'US Dollar', 'name_vi' => 'Đô la Mỹ', 'symbol' => '$', 'decimal_places' => 2,
            'is_base' => false, 'is_active' => true, 'sort_order' => 2,
        ]);
        $eur = Currency::updateOrCreate(['code' => 'EUR'], [
            'name' => 'Euro', 'name_vi' => 'Euro', 'symbol' => '€', 'decimal_places' => 2,
            'is_base' => false, 'is_active' => true, 'sort_order' => 3,
        ]);

        $rows = [];
        foreach (range(0, 5) as $week) {
            $rows[] = [$usd->id, 25400 - $week * 15, $now->copy()->subWeeks($week)];
        }
        foreach (range(0, 3) as $week) {
            $rows[] = [$eur->id, 27500 - $week * 20, $now->copy()->subWeeks($week)];
        }

        foreach ($rows as $i => [$currencyId, $rate, $date]) {
            DB::table('exchange_rates')->insert([
                'currency_id' => $currencyId,
                'rate' => $rate,
                'effective_date' => $date->toDateString(),
                'source' => $i % 2 === 0 ? 'manual' : 'auto',
                'created_by' => $creator,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
