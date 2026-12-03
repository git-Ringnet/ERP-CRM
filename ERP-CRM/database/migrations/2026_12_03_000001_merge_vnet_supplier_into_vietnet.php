<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gộp nhà cung cấp trùng "Vnet" vào "VIETNET" và xóa "Vnet" khỏi danh mục Nhà cung cấp.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('suppliers')) {
            return;
        }

        DB::transaction(function () {
            $vnet = DB::table('suppliers')
                ->whereRaw("LOWER(REPLACE(TRIM(name), ' ', '')) = ?", ['vnet'])
                ->first();

            $vietnet = DB::table('suppliers')
                ->whereRaw("LOWER(REPLACE(TRIM(name), ' ', '')) = ?", ['vietnet'])
                ->first();

            if ($vnet && !$vietnet) {
                DB::table('suppliers')
                    ->where('id', $vnet->id)
                    ->update(['name' => 'VIETNET']);
            } elseif ($vnet && $vietnet && $vnet->id !== $vietnet->id) {
                $idColumns = [
                    ['imports', 'supplier_id'],
                    ['marketing_events', 'vendor_id'],
                    ['marketing_supplier_funds', 'supplier_id'],
                    ['marketing_supplier_transactions', 'supplier_id'],
                    ['projects', 'vendor_id'],
                    ['purchase_orders', 'supplier_id'],
                    ['sales_revenues', 'supplier_id'],
                    ['sale_items', 'supplier_id'],
                    ['sale_order_request_items', 'vendor_id'],
                    ['supplier_contacts', 'supplier_id'],
                    ['supplier_payment_histories', 'supplier_id'],
                    ['supplier_price_lists', 'supplier_id'],
                    ['supplier_quotations', 'supplier_id'],
                    ['technical_tickets', 'supplier_id'],
                ];

                foreach ($idColumns as [$table, $column]) {
                    if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                        DB::table($table)
                            ->where($column, $vnet->id)
                            ->update([$column => $vietnet->id]);
                    }
                }

                // Tables with potential unique constraints on supplier_id
                if (Schema::hasTable('supplier_po_configs') && Schema::hasColumn('supplier_po_configs', 'supplier_id')) {
                    $vietnetHasConfig = DB::table('supplier_po_configs')->where('supplier_id', $vietnet->id)->exists();
                    if ($vietnetHasConfig) {
                        DB::table('supplier_po_configs')->where('supplier_id', $vnet->id)->delete();
                    } else {
                        DB::table('supplier_po_configs')->where('supplier_id', $vnet->id)->update(['supplier_id' => $vietnet->id]);
                    }
                }

                if (Schema::hasTable('marketing_event_suppliers') && Schema::hasColumn('marketing_event_suppliers', 'supplier_id')) {
                    $rows = DB::table('marketing_event_suppliers')->where('supplier_id', $vnet->id)->get();
                    foreach ($rows as $row) {
                        $exists = DB::table('marketing_event_suppliers')
                            ->where('marketing_event_id', $row->marketing_event_id)
                            ->where('supplier_id', $vietnet->id)
                            ->exists();
                        if ($exists) {
                            DB::table('marketing_event_suppliers')->where('id', $row->id)->delete();
                        } else {
                            DB::table('marketing_event_suppliers')->where('id', $row->id)->update(['supplier_id' => $vietnet->id]);
                        }
                    }
                }

                if (Schema::hasTable('purchase_request_suppliers') && Schema::hasColumn('purchase_request_suppliers', 'supplier_id')) {
                    $rows = DB::table('purchase_request_suppliers')->where('supplier_id', $vnet->id)->get();
                    foreach ($rows as $row) {
                        $exists = DB::table('purchase_request_suppliers')
                            ->where('purchase_request_id', $row->purchase_request_id)
                            ->where('supplier_id', $vietnet->id)
                            ->exists();
                        if ($exists) {
                            DB::table('purchase_request_suppliers')->where('id', $row->id)->delete();
                        } else {
                            DB::table('purchase_request_suppliers')->where('id', $row->id)->update(['supplier_id' => $vietnet->id]);
                        }
                    }
                }

                if (Schema::hasTable('technical_tickets') && Schema::hasColumn('technical_tickets', 'supplier_ids')) {
                    $tickets = DB::table('technical_tickets')
                        ->whereNotNull('supplier_ids')
                        ->where('supplier_ids', 'like', '%' . $vnet->id . '%')
                        ->get(['id', 'supplier_ids']);

                    foreach ($tickets as $ticket) {
                        $ids = json_decode($ticket->supplier_ids, true);
                        if (!is_array($ids)) {
                            continue;
                        }
                        $updated = array_values(array_unique(array_map(
                            fn ($id) => (int) $id === (int) $vnet->id ? (int) $vietnet->id : $id,
                            $ids
                        )));
                        DB::table('technical_tickets')
                            ->where('id', $ticket->id)
                            ->update(['supplier_ids' => json_encode($updated)]);
                    }
                }

                DB::table('suppliers')->where('id', $vnet->id)->delete();
            }

            if (Schema::hasTable('sale_order_requests') && Schema::hasColumn('sale_order_requests', 'other_distributor_name')) {
                DB::table('sale_order_requests')
                    ->whereRaw("LOWER(REPLACE(TRIM(other_distributor_name), ' ', '')) = ?", ['vnet'])
                    ->update(['other_distributor_name' => 'VIETNET']);
            }

            if (Schema::hasTable('sale_order_request_items') && Schema::hasColumn('sale_order_request_items', 'vendor')) {
                DB::table('sale_order_request_items')
                    ->whereRaw("LOWER(REPLACE(TRIM(vendor), ' ', '')) = ?", ['vnet'])
                    ->update(['vendor' => 'VIETNET']);
            }
        });
    }

    public function down(): void
    {
        // Data merge migration cannot be safely reversed without losing which records originally pointed to Vnet.
    }
};
