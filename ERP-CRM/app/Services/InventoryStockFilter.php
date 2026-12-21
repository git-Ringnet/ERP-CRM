<?php

namespace App\Services;

use App\Models\ProductItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bộ lọc tồn kho dùng chung cho trang Tồn kho và file Xuất Excel, để hai nơi luôn ra cùng một tập hàng.
 */
class InventoryStockFilter
{
    /** Ghi chú dài hơn mức này (byte) coi là danh sách S/N dán vào, thường lặp nguyên văn ở cả lô thiết bị. */
    private const LONG_COMMENT_BYTES = 1000;

    /** Nối phiếu nhập (inventory_imports) và PO (inventory_pos) của thiết bị; apply() cần hai bảng này. */
    public static function joinSources($query)
    {
        return $query
            ->leftJoin('imports as inventory_imports', 'product_items.import_id', '=', 'inventory_imports.id')
            ->leftJoin('purchase_orders as inventory_pos', function ($join) {
                $join->on('inventory_pos.id', '=', 'inventory_imports.reference_id')
                    ->where('inventory_imports.reference_type', '=', 'purchase_order');
            });
    }

    /** Lọc danh sách chi tiết (theo PO) trên truy vấn ProductItem đã qua joinSources(). */
    public static function apply($query, array $filters)
    {
        // Filter by warehouse for detail lists
        if (filled($filters['warehouse_id'] ?? null)) {
            $query->where('product_items.warehouse_id', $filters['warehouse_id']);
        }

        // Operational filters: allow warehouse staff to narrow stock by the
        // commercial source of the item, not only by product name.
        if (filled($filters['vendor_id'] ?? null)) {
            $vendorId = $filters['vendor_id'];
            $query->whereHas('import', function ($query) use ($vendorId) {
                $query->where('supplier_id', $vendorId)
                    ->orWhereHas('purchaseOrder', fn ($po) => $po->where('supplier_id', $vendorId));
            });
        }

        if (filled($filters['po_code'] ?? null)) {
            $poCode = $filters['po_code'];
            $query->where(function ($query) use ($poCode) {
                $query->where('product_items.po_code', 'like', "%{$poCode}%")
                    ->orWhere('inventory_imports.po_code', 'like', "%{$poCode}%")
                    ->orWhere('inventory_pos.code', 'like', "%{$poCode}%");
            });
        }

        if (filled($filters['sales_id'] ?? null)) {
            $query->whereRaw(...ProductItem::salesFilterSql((int) $filters['sales_id']));
        }

        if (filled($filters['project_id'] ?? null)) {
            $query->whereRaw(...ProductItem::projectFilterSql((int) $filters['project_id']));
        }

        // Filter by search for detail lists (searches across all visible attributes)
        if (filled($filters['search'] ?? null)) {
            $search = $filters['search'];
            $longCommentMatches = self::longCommentMatches($search);
            $query->where(function ($q) use ($search, $longCommentMatches) {
                $q->whereHas('product', function ($pQ) use ($search) {
                    $pQ->where('name', 'like', "%{$search}%")
                       ->orWhere('code', 'like', "%{$search}%");
                })
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('borrower', 'like', "%{$search}%")
                ->orWhere(fn ($cQ) => $cQ->whereRaw('LENGTH(product_items.comments) <= ' . self::LONG_COMMENT_BYTES)
                    ->where('product_items.comments', 'like', "%{$search}%"))
                ->when($longCommentMatches->isNotEmpty(), fn ($lQ) => $lQ->orWhere(function ($cQ) use ($longCommentMatches) {
                    foreach ($longCommentMatches as $match) {
                        $cQ->orWhereRaw('(LENGTH(product_items.comments) = ? AND CRC32(product_items.comments) = ?)', [$match->len, $match->crc]);
                    }
                }))
                // Số PO hiển thị có thể là mã ghi trên phiếu nhập (VD hàng tồn nhập từ Excel: "FTN STOCK")
                ->orWhere('product_items.po_code', 'like', "%{$search}%")
                ->orWhere('inventory_imports.po_code', 'like', "%{$search}%")
                ->orWhere('inventory_imports.code', 'like', "%{$search}%")
                ->orWhereHas('import.supplier', function ($supQ) use ($search) {
                    $supQ->where('name', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                })
                ->orWhereHas('import.purchaseOrder.supplier', function ($supQ) use ($search) {
                    $supQ->where('name', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                })
                ->orWhereHas('import.purchaseOrder', function ($poQ) use ($search) {
                    $poQ->where('code', 'like', "%{$search}%")
                        ->orWhereHas('sale', function ($sQ) use ($search) {
                            $sQ->where('customer_name', 'like', "%{$search}%")
                               ->orWhereHas('project', function ($projQ) use ($search) {
                                   $projQ->where('name', 'like', "%{$search}%");
                               });
                        })
                        ->orWhereHas('creator', function ($uQ) use ($search) {
                            $uQ->where('name', 'like', "%{$search}%");
                        });
                })
                ->orWhereHas('import.purchaseOrder.items.saleOrderRequestItem', function ($soriQ) use ($search) {
                    $soriQ->where('eu_name_mst', 'like', "%{$search}%")
                          ->orWhereHas('saleOrderRequest.creator', function ($uQ) use ($search) {
                              $uQ->where('name', 'like', "%{$search}%");
                          });
                });
            });
        }

        return $query;
    }

    /** Ô tìm kiếm của Kho runrate ở chế độ "Theo model": mã, tên, S/N, người giữ, Số PO. */
    public static function searchModel($query, string $search, string $item = 'pi', string $product = 'p', string $import = 'i', string $po = 'po')
    {
        $columns = ["{$product}.code", "{$product}.name", "{$item}.sku", "{$item}.borrower", "{$item}.po_code", "{$import}.po_code", "{$po}.code"];

        return $query->where(function ($w) use ($columns, $search) {
            foreach ($columns as $column) {
                $w->orWhere($column, 'like', "%{$search}%");
            }
        });
    }

    /**
     * Các ghi chú dài có chứa từ khoá, nhận diện bằng độ dài + CRC32.
     *
     * Cả lô hàng nghìn thiết bị thường mang cùng một ghi chú dài: dò LIKE mỗi nội dung một lần thay vì từng thiết bị.
     */
    private static function longCommentMatches(string $search): Collection
    {
        $distinct = DB::table('product_items')
            ->where('status', ProductItem::STATUS_IN_STOCK)
            ->whereRaw('LENGTH(comments) > ' . self::LONG_COMMENT_BYTES)
            ->groupByRaw('LENGTH(comments), CRC32(comments)')
            ->selectRaw('MIN(id) as id, LENGTH(comments) as len, CRC32(comments) as crc');

        return DB::query()->fromSub($distinct, 'd')
            ->join('product_items as pi', 'pi.id', '=', 'd.id')
            ->where('pi.comments', 'like', "%{$search}%")
            ->get(['d.len', 'd.crc']);
    }
}
