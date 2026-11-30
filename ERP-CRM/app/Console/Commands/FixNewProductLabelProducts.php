<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sản phẩm tự tạo từ dòng đơn bán / PO gõ tay bị dính nhãn "[SP Mới]" vào mã (VD "[SP MỚI] FG-120G-BDL-950-12").
 * - Có mã thật trùng (sau khi bỏ nhãn, so theo mã chuẩn hóa) → GỘP vào mã thật: chuyển toàn bộ tham chiếu,
 *   cộng tồn kho, xóa sản phẩm rác.
 * - Không có mã thật → ĐỔI mã / tên bỏ nhãn "[SP Mới]".
 * - Còn lại không phải mã (VD "NA") → bỏ qua, cần chỉ định mã thật bằng tay.
 */
class FixNewProductLabelProducts extends Command
{
    protected $signature = 'products:fix-new-product-label
                            {--dry-run : Chỉ liệt kê, không cập nhật}
                            {--force : Không hỏi xác nhận}';

    protected $description = 'Gộp / đổi tên sản phẩm có mã dính nhãn "[SP Mới]" về đúng mã thật.';

    public function handle(): int
    {
        $plans = Product::where('code', 'like', '[%')->get()
            ->filter(fn (Product $p) => Product::stripNewProductLabel($p->code) !== trim($p->code))
            ->map(fn (Product $p) => $this->plan($p))
            ->values();

        if ($plans->isEmpty()) {
            $this->info('Không có sản phẩm nào dính nhãn "[SP Mới]".');
            return self::SUCCESS;
        }

        $this->table(['ID', 'Mã hiện tại', 'Xử lý', 'Dòng tham chiếu'], $plans->map(fn ($p) => [
            $p['product']->id,
            mb_strimwidth($p['product']->code, 0, 50, '…'),
            $p['label'],
            $p['refs'],
        ])->all());

        if ($this->option('dry-run')) {
            $this->warn('DRY-RUN: chưa cập nhật. Chạy lại không có --dry-run để áp dụng.');
            return self::SUCCESS;
        }
        if (!$this->option('force') && !$this->confirm('Áp dụng gộp / đổi tên như trên?', false)) {
            $this->warn('Đã huỷ, không thay đổi dữ liệu.');
            return self::SUCCESS;
        }

        $rows = [];
        foreach ($plans as $plan) {
            $p = $plan['product'];
            $oldCode = $p->code;
            try {
                $result = match ($plan['action']) {
                    'merge'  => DB::transaction(fn () => $this->merge($p, $plan['target'])),
                    'rename' => DB::transaction(fn () => $this->rename($p, $plan['code'], $plan['name'])),
                    default  => 'Bỏ qua: ' . $plan['label'],
                };
            } catch (\Throwable $e) {
                $result = 'Lỗi: ' . $e->getMessage();
            }
            $rows[] = [$p->id, mb_strimwidth($oldCode, 0, 50, '…'), $result];
        }
        $this->table(['ID', 'Mã cũ', 'Kết quả'], $rows);

        return self::SUCCESS;
    }

    private function plan(Product $p): array
    {
        $code = mb_strtoupper(Product::stripNewProductLabel($p->code));
        $name = Product::stripNewProductLabel($p->name) ?: $code;
        $refs = collect($this->referenceColumns())
            ->map(fn ($c) => [$c, DB::table($c[0])->where($c[1], $p->id)->count()])
            ->filter(fn ($x) => $x[1] > 0)
            ->map(fn ($x) => "{$x[0][0]}:{$x[1]}")
            ->join(', ') ?: '-';

        if ($code === '' || in_array($code, ['NA', 'N/A', '-'], true)) {
            return ['product' => $p, 'action' => 'skip', 'refs' => $refs,
                'label' => 'không phải mã hàng – cần chỉ định mã thật bằng tay'];
        }

        $target = Product::findByNormalizedCode($code);
        if ($target && $target->id === $p->id) {
            $target = null;
        }
        $target ??= Product::where('id', '!=', $p->id)->whereRaw('UPPER(TRIM(name)) = ?', [mb_strtoupper($name)])->first();

        if ($target) {
            return ['product' => $p, 'action' => 'merge', 'target' => $target, 'refs' => $refs,
                'label' => "GỘP vào #{$target->id} {$target->code}"];
        }

        return ['product' => $p, 'action' => 'rename', 'code' => $code, 'name' => $name, 'refs' => $refs,
            'label' => "ĐỔI mã thành \"{$code}\""];
    }

    private function rename(Product $p, string $code, string $name): string
    {
        $p->update(['code' => mb_substr($code, 0, 191), 'name' => mb_substr($name, 0, 255)]);

        return "Đã đổi mã thành \"{$p->code}\"";
    }

    private function merge(Product $junk, Product $target): string
    {
        $junkId = $junk->id;
        $targetId = $target->id;

        // Serial trùng giữa 2 sản phẩm → không tự gộp (tránh mất / nhập nhằng serial)
        $dupSerials = DB::table('product_items as a')
            ->join('product_items as b', 'a.sku', '=', 'b.sku')
            ->where('a.product_id', $junkId)->where('b.product_id', $targetId)
            ->pluck('a.sku');
        if ($dupSerials->isNotEmpty()) {
            throw new \RuntimeException('Serial trùng với mã thật: ' . $dupSerials->take(5)->join(', ') . ' – cần xử lý tay');
        }

        // Tồn kho: cộng vào dòng tồn kho của mã thật (unique product + kho)
        foreach (DB::table('inventories')->where('product_id', $junkId)->get() as $inv) {
            $targetInv = DB::table('inventories')->where('product_id', $targetId)->where('warehouse_id', $inv->warehouse_id)->first();
            if ($targetInv) {
                $totalStock = (int) $targetInv->stock + (int) $inv->stock;
                $avgCost = $totalStock > 0
                    ? (($targetInv->stock * $targetInv->avg_cost) + ($inv->stock * $inv->avg_cost)) / $totalStock
                    : $targetInv->avg_cost;
                DB::table('inventories')->where('id', $targetInv->id)->update(['stock' => $totalStock, 'avg_cost' => $avgCost, 'updated_at' => now()]);
                DB::table('inventories')->where('id', $inv->id)->delete();
            } else {
                DB::table('inventories')->where('id', $inv->id)->update(['product_id' => $targetId]);
            }
        }

        // Bảng giá: unique (bảng giá + sản phẩm + SL tối thiểu) → giữ dòng của mã thật nếu trùng
        foreach (DB::table('price_list_items')->where('product_id', $junkId)->get() as $pl) {
            $exists = DB::table('price_list_items')->where('price_list_id', $pl->price_list_id)
                ->where('product_id', $targetId)->where('min_quantity', $pl->min_quantity)->exists();
            $exists
                ? DB::table('price_list_items')->where('id', $pl->id)->delete()
                : DB::table('price_list_items')->where('id', $pl->id)->update(['product_id' => $targetId]);
        }

        // Các bảng còn lại: chuyển tham chiếu sang mã thật
        $moved = [];
        foreach ($this->referenceColumns() as [$table, $column]) {
            if (in_array($table, ['inventories', 'price_list_items'], true)) {
                continue;
            }
            $n = DB::table($table)->where($column, $junkId)->update([$column => $targetId]);
            if ($n) {
                $moved[] = "{$table}:{$n}";
            }
        }

        $junk->delete();

        return "Đã gộp vào #{$targetId} {$target->code}" . ($moved ? ' (' . implode(', ', $moved) . ')' : '');
    }

    /** Mọi cột tham chiếu sản phẩm: khóa ngoại tới products + các cột product_id. */
    private function referenceColumns(): array
    {
        static $cols = null;
        if ($cols !== null) {
            return $cols;
        }

        $fk = DB::select("SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'products'");
        $named = DB::select("SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'product_id' AND TABLE_NAME <> 'products'");

        return $cols = collect(array_merge($fk, $named))
            ->map(fn ($r) => [$r->t, $r->c])
            ->unique(fn ($x) => $x[0] . '.' . $x[1])
            ->values()
            ->all();
    }
}
