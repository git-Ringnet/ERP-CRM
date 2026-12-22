<?php

namespace App\Http\Controllers;

use App\Http\Requests\WarehouseRequest;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    /**
     * Display a listing of warehouses.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Warehouse::class);
        
        $query = Warehouse::with('manager');

        // Filter by status
        if ($request->filled('status')) {
            $query->byStatus($request->status);
        }

        // Filter by type
        if ($request->filled('type')) {
            $query->byType($request->type);
        }

        // Search by name or code
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $warehouses = $query->orderBy('created_at', 'desc')->paginate(10);

        return view('warehouses.index', compact('warehouses'));
    }

    /**
     * Show the form for creating a new warehouse.
     */
    public function create()
    {
        $this->authorize('create', Warehouse::class);
        
        $managers = User::whereNotNull('employee_code')->get();
        $code = Warehouse::generateCode();
        
        return view('warehouses.create', compact('managers', 'code'));
    }

    /**
     * Store a newly created warehouse.
     */
    public function store(WarehouseRequest $request)
    {
        $this->authorize('create', Warehouse::class);
        
        $data = $request->validated();


        Warehouse::create($data);

        return redirect()->route('warehouses.index')
            ->with('success', 'Tạo kho mới thành công.');
    }

    /**
     * Display the specified warehouse.
     */
    public function show(Request $request, Warehouse $warehouse)
    {
        $this->authorize('view', $warehouse);
        
        $warehouse->load('manager');
        
        // Get inventory items for this warehouse with search
        $inventoryQuery = $warehouse->inventories()->with('product');
        
        if ($request->filled('search')) {
            $search = $request->search;
            $inventoryQuery->whereHas('product', function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%");
            });
        }
        
        // Filter by stock status
        if ($request->filled('stock_status')) {
            if ($request->stock_status === 'low') {
                $inventoryQuery->whereRaw('stock <= min_stock');
            } elseif ($request->stock_status === 'out') {
                $inventoryQuery->where('stock', '<=', 0);
            } elseif ($request->stock_status === 'available') {
                $inventoryQuery->whereRaw('stock > min_stock');
            }
        }
        
        $inventories = $inventoryQuery->orderBy('stock', 'asc')->paginate(10);
        
        // Calculate statistics
        $stats = [
            'total_products' => $warehouse->inventories()->count(),
            'total_stock' => $warehouse->inventories()->sum('stock'),
            'low_stock_count' => $warehouse->inventories()->whereRaw('stock <= min_stock')->count(),
            'out_of_stock_count' => $warehouse->inventories()->where('stock', '<=', 0)->count(),
        ];
        
        return view('warehouses.show', compact('warehouse', 'inventories', 'stats'));
    }

    /**
     * Show the form for editing the specified warehouse.
     */
    public function edit(Warehouse $warehouse)
    {
        $this->authorize('update', $warehouse);
        
        $managers = User::whereNotNull('employee_code')->get();
        
        return view('warehouses.edit', compact('warehouse', 'managers'));
    }

    /**
     * Update the specified warehouse.
     */
    public function update(WarehouseRequest $request, Warehouse $warehouse)
    {
        $this->authorize('update', $warehouse);
        
        $data = $request->validated();


        $warehouse->update($data);

        return redirect()->route('warehouses.index')
            ->with('success', 'Cập nhật kho thành công.');
    }

    /**
     * Remove the specified warehouse.
     */
    public function destroy(Warehouse $warehouse)
    {
        $this->authorize('delete', $warehouse);
        
        // Check if warehouse has inventory
        if ($warehouse->hasInventory()) {
            return redirect()->route('warehouses.index')
                ->with('error', 'Không thể xóa kho đang có hàng tồn kho.');
        }

        // Xóa kho sẽ xóa luôn các chứng từ này (khóa ngoại CASCADE), nên chặn lại
        if ($documents = $warehouse->cascadingDocumentCounts()) {
            $detail = collect($documents)->map(fn ($n, $label) => "{$n} {$label}")->implode(', ');

            return redirect()->route('warehouses.index')
                ->with('error', "Không thể xóa kho vì đang gắn với {$detail}. Hãy chuyển kho sang Ngừng hoạt động để ẩn khỏi các màn hình chọn kho.");
        }

        $warehouse->delete();

        return redirect()->route('warehouses.index')
            ->with('success', 'Xóa kho thành công.');
    }

    /**
     * Export warehouses to Excel
     */
    public function export()
    {
        $this->authorize('viewAny', Warehouse::class);
        
        return \Excel::download(new \App\Exports\WarehousesExport(), 'danh-sach-kho-' . date('Y-m-d') . '.xlsx');
    }
}
