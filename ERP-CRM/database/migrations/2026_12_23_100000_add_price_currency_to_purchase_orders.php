<?php

use App\Models\ExchangeRatePeriod;
use App\Models\PurchaseOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PO Team chọn giá nhập là VND hay USD (price_currency), và mỗi PO chụp lại tỷ giá USD
     * theo ngày tạo PO (usd_rate) để quy đổi tổng VND <-> USD theo tỷ giá lúc đó.
     *
     * PO cũ: loại tiền lấy theo cách phần mềm đang nhận diện (PurchaseOrder::isVndPriced),
     * tỷ giá lấy tỷ giá đã lưu trên PO USD, PO VND lấy tỷ giá cấu hình theo ngày tạo PO.
     */
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_orders', 'price_currency')) {
                $table->string('price_currency', 3)->nullable()->after('currency_id')
                    ->comment('Loại tiền của giá nhập PO Team chọn: VND / USD');
            }
            if (!Schema::hasColumn('purchase_orders', 'usd_rate')) {
                $table->decimal('usd_rate', 18, 6)->nullable()->after('exchange_rate')
                    ->comment('Tỷ giá USD theo ngày tạo PO, để quy đổi tổng VND <-> USD');
            }
        });

        $ratesByDate = [];
        PurchaseOrder::with('items:id,purchase_order_id,unit_price')
            ->select(['id', 'currency_id', 'exchange_rate', 'order_date', 'price_currency', 'usd_rate'])
            ->chunkById(200, function ($orders) use (&$ratesByDate) {
                foreach ($orders as $po) {
                    $isVnd = $po->isVndPriced();
                    $rate = (float) $po->usd_rate;
                    if ($rate <= 0) {
                        if (!$isVnd && (float) $po->exchange_rate > 1) {
                            $rate = (float) $po->exchange_rate;
                        } else {
                            $date = ($po->order_date ?? now())->toDateString();
                            $rate = $ratesByDate[$date] ??= (ExchangeRatePeriod::usdRateFor($date) ?? PurchaseOrder::DEFAULT_USD_RATE);
                        }
                    }

                    DB::table('purchase_orders')->where('id', $po->id)->update([
                        'price_currency' => $po->price_currency ?: ($isVnd ? 'VND' : ($po->resolvedCurrency()?->code ?? 'USD')),
                        'usd_rate' => $rate,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['price_currency', 'usd_rate']);
        });
    }
};
