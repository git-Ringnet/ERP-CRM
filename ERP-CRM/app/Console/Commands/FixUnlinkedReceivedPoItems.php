<?php

namespace App\Console\Commands;

use App\Models\ImportItem;
use App\Models\PurchaseOrderItem;
use App\Services\PurchaseImportSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixUnlinkedReceivedPoItems extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchase-orders:fix-unlinked-received-items
                            {--link=* : Chỉ định sản phẩm cho dòng PO không tự xác định được, dạng "ID_dòng_PO=MÃ_SẢN_PHẨM" (mã chưa có sẽ được tạo mới, tên lấy theo dòng PO)}
                            {--include-deleted : Vẫn tạo lại phiếu nhập cho PO có phiếu nhập từng bị xóa (mặc định bỏ qua)}
                            {--approve : Duyệt luôn phiếu nhập & cộng tồn kho ngay (mặc định: tạo phiếu Chờ duyệt để kho kiểm tra)}
                            {--pending : (Giữ tương thích) Tạo phiếu Chờ duyệt – nay là mặc định}
                            {--dry-run : Chỉ liệt kê, không cập nhật}
                            {--force : Không hỏi xác nhận}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Liên kết sản phẩm danh mục và bổ sung nhập kho cho các dòng PO đã nhận hàng nhưng chưa có trong kho (do dòng PO chưa liên kết sản phẩm).';

    public function handle(PurchaseImportSyncService $syncService): int
    {
        $links = [];
        foreach ((array) $this->option('link') as $pair) {
            [$poItemId, $code] = array_pad(explode('=', (string) $pair, 2), 2, '');
            if ((int) $poItemId > 0 && trim($code) !== '') {
                $links[(int) $poItemId] = strtoupper(trim($code));
            }
        }
        $items = PurchaseOrderItem::with(['purchaseOrder', 'saleOrderRequestItem.saleItem'])
            ->whereNull('product_id')
            ->where('received_quantity', '>', 0)
            ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', ['received', 'partial_received', 'shipping', 'approved']))
            ->orderBy('purchase_order_id')
            ->get();

        if ($items->isEmpty()) {
            $this->info('Không có dòng PO đã nhận hàng nào chưa liên kết sản phẩm.');
            return self::SUCCESS;
        }

        // PO có phiếu nhập từng bị xóa (VD phiếu sai bị từ chối rồi xóa): mặc định KHÔNG tạo lại
        $includeDeleted = (bool) $this->option('include-deleted');
        $deletedPoIds = $items->pluck('purchase_order_id')->unique()->filter(fn ($poId) => $this->hasDeletedImport((int) $poId))->values()->all();

        $this->table(
            ['PO', 'Dòng PO', 'Mã/Tên hàng', 'Đã nhận', 'Serial trên PO', 'Ghi chú'],
            $items->map(fn ($i) => [
                $i->purchaseOrder->code,
                $i->id,
                mb_strimwidth((string) $i->product_name, 0, 60, '…'),
                $i->received_quantity,
                count(json_decode((string) $i->serial_number, true) ?: []),
                in_array($i->purchase_order_id, $deletedPoIds) ? ($includeDeleted ? 'Phiếu nhập từng bị xóa – SẼ tạo lại' : 'Phiếu nhập từng bị xóa – bỏ qua') : '',
            ])->all()
        );

        if ($this->option('dry-run')) {
            $this->warn('DRY-RUN: chưa cập nhật. Chạy lại không có --dry-run để áp dụng.');
            return self::SUCCESS;
        }
        // Mặc định an toàn: phiếu Chờ duyệt. Chỉ duyệt luôn khi chỉ định rõ --approve
        $pending = !$this->option('approve') || $this->option('pending');
        $this->line($pending
            ? 'Chế độ: tạo phiếu nhập CHỜ DUYỆT (kho duyệt mới cộng tồn kho).'
            : 'Chế độ: tạo phiếu nhập và DUYỆT LUÔN (cộng tồn kho ngay). PO đang có phiếu chưa duyệt vẫn giữ Chờ duyệt.');

        if (!$this->option('force') && !$this->confirm('Liên kết/tạo sản phẩm và bổ sung nhập kho cho các dòng trên?', false)) {
            $this->warn('Đã huỷ, không thay đổi dữ liệu.');
            return self::SUCCESS;
        }

        $rows = [];
        foreach ($items as $item) {
            $po = $item->purchaseOrder;
            if (!$includeDeleted && in_array($item->purchase_order_id, $deletedPoIds)) {
                $rows[] = [$po->code, $item->id, 'Bỏ qua: phiếu nhập của PO này từng bị xóa (chạy lại với --include-deleted nếu cần tạo lại)'];
                continue;
            }
            try {
                $result = DB::transaction(function () use ($item, $po, $syncService, $links, $pending) {
                    // Sản phẩm chỉ định tay qua --link (VD license coterm chỉ có mô tả, không có mã)
                    if (isset($links[$item->id])) {
                        $code = $links[$item->id];
                        $product = \App\Models\Product::where('code', $code)->first()
                            ?? \App\Models\Product::create([
                                'code' => mb_substr($code, 0, 191),
                                'name' => mb_substr((string) ($item->product_name ?: $code), 0, 255),
                                'unit' => $item->unit ?: 'Cái',
                                'category' => 'Z',
                            ]);
                        $item->update(['product_id' => $product->id]);
                    }

                    $productId = $syncService->resolveProductIdForPoItem($item);
                    if (!$productId) {
                        return 'KHÔNG xác định được sản phẩm (tên không phải mã hàng) – cần liên kết tay';
                    }

                    $alreadyImported = ImportItem::whereHas('import', fn ($q) => $q->where('reference_type', 'purchase_order')->where('reference_id', $po->id))
                        ->where('comments', 'like', "%[POItem:{$item->id}]%")
                        ->exists();
                    if ($alreadyImported) {
                        return "Đã liên kết sản phẩm #{$productId} (phiếu nhập đã có dòng này)";
                    }

                    $po->load('items');
                    // PO đã có phiếu nhập CHƯA duyệt (hoặc bị từ chối): chỉ thêm dòng, không tự duyệt cả phiếu
                    // (tránh duyệt luôn các dòng khác kho chưa kiểm tra)
                    $existingImport = \App\Models\Import::where('reference_type', 'purchase_order')->where('reference_id', $po->id)->first();
                    $autoApprove = !$pending && (!$existingImport || $existingImport->status === 'completed');

                    $import = $syncService->createPartialImportFromPO($po, [$item->id => (float) $item->received_quantity], null, $autoApprove);

                    // Phiếu tạo bù từ dòng lệnh: ngày nhập = ngày PO thực tế về, nhân viên = người tạo PO, ghi chú rõ nguồn gốc
                    if ($import && $import->wasRecentlyCreated) {
                        $import->update([
                            'date' => $po->actual_delivery ?? $import->date,
                            'employee_id' => $import->employee_id ?? $po->created_by,
                            'note' => trim($import->note . "\nTạo bù: PO đã chuyển \"Đã về\" nhưng trước đó không tạo được phiếu nhập do dòng hàng chưa liên kết sản phẩm danh mục."),
                        ]);
                    }

                    return $import
                        ? "Đã liên kết sản phẩm #{$productId}, nhập kho {$item->received_quantity} vào phiếu {$import->code} (" . ($import->fresh()->status === 'completed' ? 'đã duyệt' : 'chờ duyệt') . ')'
                        : "Đã liên kết sản phẩm #{$productId} (dòng dịch vụ/không tạo nhập kho)";
                });
            } catch (\Throwable $e) {
                $result = 'Lỗi: ' . $e->getMessage();
            }
            $rows[] = [$po->code, $item->id, $result];
        }

        $this->table(['PO', 'Dòng PO', 'Kết quả'], $rows);

        return self::SUCCESS;
    }

    /** PO đã từng có phiếu nhập bị xóa (theo nhật ký hoạt động). */
    private function hasDeletedImport(int $poId): bool
    {
        return \App\Models\ActivityLog::where('subject_type', \App\Models\Import::class)
            ->where('action', 'deleted')
            ->where(fn ($q) => $q->where('properties', 'like', '%"reference_id": ' . $poId . ',%')
                ->orWhere('properties', 'like', '%"reference_id":' . $poId . ',%'))
            ->where('properties', 'like', '%purchase_order%')
            ->exists();
    }
}
