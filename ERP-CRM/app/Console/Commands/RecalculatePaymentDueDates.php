<?php

namespace App\Console\Commands;

use App\Models\Sale;
use App\Models\SalePaymentSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Tính lại hạn từng đợt thanh toán theo lộ trình hiện hành (giao hàng / xuất kho / xuất HĐ), KHÔNG gửi thông báo.
 * Dùng một lần để sửa hạn của dữ liệu cũ còn tính từ ngày duyệt P&L / PO (SAL-PNL-002).
 * Mặc định chỉ xem trước; thêm --apply để ghi.
 */
class RecalculatePaymentDueDates extends Command
{
    protected $signature = 'payment:recalculate-due-dates {--apply : Ghi thay đổi vào DB (mặc định chỉ xem trước)}';

    protected $description = 'Tính lại hạn các đợt thanh toán chưa thu theo ngày xuất kho / giao hàng / xuất HĐ, không gửi thông báo';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $openStatuses = fn ($q) => $q->whereNotIn('status', ['paid', 'waived', 'exception_approved']);

        $sales = Sale::where('status', '!=', 'cancelled')->whereHas('paymentSchedules', $openStatuses)->get();
        $snapshot = fn () => SalePaymentSchedule::whereIn('sale_id', $sales->modelKeys())
            ->get(['id', 'sale_id', 'milestone_name', 'due_date', 'trigger_date', 'status'])->keyBy('id');

        $before = $snapshot();
        DB::beginTransaction();
        try {
            // Chỉ tính lại hạn (cập nhật thẳng bảng lộ trình), không gọi phần gửi cảnh báo của payment:check-due-dates
            $sales->each(fn (Sale $sale) => $sale->updateMilestoneDueDates());
            // Đợt đã thu / miễn / ngoại lệ: giữ nguyên hạn cũ làm mốc lịch sử, chỉ sửa đợt còn nợ
            foreach ($before as $id => $old) {
                if (in_array($old->status, ['paid', 'waived', 'exception_approved'], true)) {
                    SalePaymentSchedule::whereKey($id)->update([
                        'due_date' => $old->due_date?->toDateString(),
                        'trigger_date' => $old->trigger_date?->toDateString(),
                    ]);
                }
            }
            $after = $snapshot();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $rows = [];
        foreach ($after as $id => $schedule) {
            $old = $before[$id] ?? null;
            $oldDue = $old?->due_date?->format('d/m/Y');
            $newDue = $schedule->due_date?->format('d/m/Y');
            if ($old && ($oldDue !== $newDue || $old->status !== $schedule->status)) {
                $rows[] = [
                    $sales->find($schedule->sale_id)?->code,
                    $schedule->milestone_name,
                    $oldDue ?? '(chưa có)',
                    $newDue ?? '(chưa có – chờ xuất kho / giao hàng / HĐ)',
                    $old->status === $schedule->status ? $schedule->status : "{$old->status} → {$schedule->status}",
                ];
            }
        }

        if ($apply) {
            DB::commit();
        } else {
            DB::rollBack();
        }

        $this->info('Đã kiểm tra ' . $before->count() . ' đợt của ' . $sales->count() . ' đơn hàng còn đợt chưa thu (đợt đã thu / miễn / ngoại lệ giữ nguyên).');
        if (!$rows) {
            $this->info('Không có đợt nào cần đổi hạn.');
            return self::SUCCESS;
        }

        $this->table(['Đơn hàng', 'Đợt', 'Hạn cũ', 'Hạn mới', 'Trạng thái'], $rows);
        $this->line($apply
            ? '<info>Đã cập nhật ' . count($rows) . ' đợt. Không gửi thông báo nào.</info>'
            : '<comment>Xem trước: ' . count($rows) . ' đợt sẽ đổi. Chạy lại với --apply để ghi.</comment>');

        return self::SUCCESS;
    }
}
