<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Imports\CustomersImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Services\ExportService;
use Maatwebsite\Excel\Facades\Excel;

class CustomerController extends Controller
{
    /**
     * Display a listing of customers with search and filter functionality.
     * Requirements: 1.1, 1.9, 1.10
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Customer::class);
        
        $query = Customer::query();

        // Search functionality (Requirement 1.9)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('tax_code', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('name_en', 'like', "%{$search}%")
                  ->orWhere('pos_id', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  // Tìm theo End User (EU) mà khách hàng làm cùng
                  ->orWhereIn('customers.id', function ($sub) use ($search) {
                      $sub->select('projects.customer_id')->from('projects')
                          ->join('end_users', 'end_users.id', '=', 'projects.end_user_id')
                          ->where(fn ($w) => $w->where('end_users.name', 'like', "%{$search}%")->orWhere('end_users.tax_code', 'like', "%{$search}%"))
                          ->whereNotNull('projects.customer_id')
                          ->union(\DB::table('projects')->select('projects.collaborate_customer_id')
                              ->join('end_users', 'end_users.id', '=', 'projects.end_user_id')
                              ->where(fn ($w) => $w->where('end_users.name', 'like', "%{$search}%")->orWhere('end_users.tax_code', 'like', "%{$search}%"))
                              ->whereNotNull('projects.collaborate_customer_id'))
                          ->union(\DB::table('sales')->select('sales.customer_id')
                              ->join('end_users', 'end_users.id', '=', 'sales.end_user_id')
                              ->where(fn ($w) => $w->where('end_users.name', 'like', "%{$search}%")->orWhere('end_users.tax_code', 'like', "%{$search}%")));
                  });
            });
        }

        // Filter by type (Requirement 1.10)
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        // Filter by debt limit
        if ($request->filled('has_debt_limit')) {
            if ($request->has_debt_limit === 'yes') {
                $query->where('debt_limit', '>', 0);
            } else {
                $query->where(function($q) {
                    $q->whereNull('debt_limit')->orWhere('debt_limit', 0);
                });
            }
        }

        // Apply Excel table column filters & sorting
        $query = \App\Services\TableColumnFilterService::apply($query, $request, [
            'tax_code' => 'customers.tax_code',
            'name' => 'customers.name',
            'email' => 'customers.email',
            'phone' => 'customers.phone',
            'type' => 'customers.type',
            'am' => 'customers.am',
            'debt_limit' => 'customers.debt_limit',
        ]);

        if (!$request->filled('col_sort')) {
            $query->orderBy('created_at', 'desc');
        }

        $customers = $query->with(['contacts', 'creationLog'])->paginate(10)->withQueryString();
        $this->attachLinkedEndUsers($customers->getCollection());

        return view('customers.index', compact('customers'));
    }

    /**
     * AJAX customer search for marketing events (lightweight).
     * Returns latest 10 matched customers excluding existing invited ones.
     */
    public function ajaxSearch(Request $request)
    {
        $this->authorize('viewAny', Customer::class);

        $q = trim((string) $request->get('q', ''));
        $marketingEventId = $request->integer('marketing_event_id');

        $excludeIds = [];
        if ($marketingEventId) {
            $excludeIds = DB::table('marketing_event_customers')
                ->where('marketing_event_id', $marketingEventId)
                ->pluck('customer_id')
                ->all();
        }

        $query = Customer::query()
            ->select(['id', 'name', 'name_en', 'pos_id', 'tax_code', 'phone', 'email'])
            ->when(!empty($excludeIds), fn ($qb) => $qb->whereNotIn('id', $excludeIds));

        if ($q !== '') {
            $query->where(function ($qb) use ($q) {
                $qb->where('name', 'like', "%{$q}%")
                    ->orWhere('name_en', 'like', "%{$q}%")
                    ->orWhere('pos_id', 'like', "%{$q}%")
                    ->orWhere('tax_code', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%");
            });
        }

        $customers = $query->orderByDesc('created_at')->limit(10)->get();

        return response()->json($customers);
    }

    /**
     * AJAX fetch contacts for a customer.
     */
    public function getContacts(Customer $customer)
    {
        $this->authorize('view', $customer);
        return response()->json($customer->contacts()->orderBy('is_primary', 'desc')->get());
    }

    /**
     * AJAX: Tạo mới Contact Point cho Customer.
     * Được gọi từ form đăng ký dự án khi Partner chưa có contact.
     */
    public function storeContact(Request $request, Customer $customer)
    {
        $this->authorize('view', $customer);

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name'  => 'nullable|string|max:255',
            'title'      => 'nullable|string|max:50',
            'position'   => 'required|string|max:255',
            'phone'      => 'required|string|max:50',
            'email'      => 'required|email|max:255',
        ], [
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không đúng định dạng.',
        ]);

        // Check if contact with this email already exists for THIS customer
        $existingContact = \App\Models\Contact::where('customer_id', $customer->id)
            ->where('email', $validated['email'])
            ->first();

        if ($existingContact) {
            return response()->json([
                'success' => false,
                'message' => 'Người liên hệ có email "' . $validated['email'] . '" đã tồn tại thuộc khách hàng này (' . $existingContact->name . ').',
                'errors' => [
                    'email' => ['Email này đã tồn tại trong danh sách người liên hệ của khách hàng này.']
                ]
            ], 422);
        }

        $validated['name'] = trim($validated['first_name'] . ' ' . ($validated['last_name'] ?? ''));
        $validated['is_primary'] = $customer->contacts()->count() === 0;

        $contact = $customer->contacts()->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Đã tạo người liên hệ mới.',
            'contact' => $contact,
        ]);
    }

    /**
     * AJAX: Tạo mới Customer nhanh.
     */
    public function storeAjax(Request $request)
    {
        // Sales chỉ xem danh mục Khách hàng, nhưng vẫn được tạo nhanh khách mới ngay trên form Đơn hàng bán / Cơ hội
        $user = auth()->user();
        if (!$user->can('create', Customer::class)
            && !$user->can('create', \App\Models\Sale::class)
            && !$user->can('create', \App\Models\Opportunity::class)) {
            abort(403, 'Bạn không có quyền tạo khách hàng.');
        }

        $isOpportunity = $request->input('source') === 'opportunity' || !$request->has('contacts');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'name_en' => 'nullable|string|max:500',
            'pos_id' => 'nullable|string|max:100',
            'tax_code' => 'required|string|max:100|unique:customers,tax_code',
            'abv_name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string',
            'delivery_address' => 'nullable|string|max:500',

            // Contacts array
            'contacts' => $isOpportunity ? 'nullable|array' : 'required|array|min:1',
            'contacts.*.name' => 'required|string|max:255',
            'contacts.*.position' => 'required|string|max:255',
            'contacts.*.phone' => 'required|string|max:50',
            'contacts.*.email' => 'required|email|max:255',
            'contacts.*.title' => 'nullable|string|max:50',
            'contacts.*.is_primary' => 'nullable|boolean',
        ]);

        // Check for duplicate emails within the contacts array for this new customer
        if (!empty($validated['contacts'])) {
            $emails = array_map('strtolower', array_column($validated['contacts'], 'email'));
            if (count($emails) !== count(array_unique($emails))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Trong danh sách khai báo có người liên hệ bị trùng email với nhau.',
                    'errors' => [
                        'contacts' => ['Các người liên hệ của cùng 1 khách hàng không được dùng trùng email.']
                    ]
                ], 422);
            }
        }

        DB::beginTransaction();
        try {
            $customer = Customer::create([
                'name' => $validated['name'],
                'name_en' => $validated['name_en'] ?? $validated['name'],
                'pos_id' => $validated['pos_id'] ?? 'New Partner',
                'tax_code' => $validated['tax_code'],
                'abv_name' => $validated['abv_name'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'delivery_address' => $validated['delivery_address'] ?? null,
                'type' => 'normal',
            ]);

            // Create all contacts if provided
            $primaryContact = null;
            if (!empty($validated['contacts'])) {
                foreach ($validated['contacts'] as $contactData) {
                    $contact = $customer->contacts()->create([
                        'name' => $contactData['name'],
                        'first_name' => $contactData['name'],
                        'position' => $contactData['position'],
                        'phone' => $contactData['phone'],
                        'email' => $contactData['email'],
                        'title' => $contactData['title'] ?? null,
                        'is_primary' => !empty($contactData['is_primary']),
                    ]);

                    if (!empty($contactData['is_primary'])) {
                        $primaryContact = $contact;
                    }
                }

                // If no contact was marked primary, use the first one
                if (!$primaryContact && $customer->contacts()->exists()) {
                    $primaryContact = $customer->contacts()->first();
                    $primaryContact->update(['is_primary' => true]);
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Đã tạo công ty' . ($primaryContact ? ' và người liên hệ' : '') . ' thành công.',
                'customer' => $customer,
                'contact' => $primaryContact,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Có lỗi xảy ra khi lưu: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Show the form for creating a new customer.
     * Requirements: 1.2
     */
    public function create()
    {
        $this->authorize('create', Customer::class);
        
        return view('customers.create');
    }

    /**
     * Store a newly created customer in storage.
     * Requirements: 1.3, 1.4
     */
    public function store(\App\Http\Requests\CustomerRequest $request)
    {
        $this->authorize('create', Customer::class);
        
        $validated = $request->validated();
        
        DB::transaction(function() use ($validated) {
            $customer = Customer::create($validated);
            
            if (!empty($validated['contacts'])) {
                foreach ($validated['contacts'] as $contactData) {
                    $customer->contacts()->create($contactData);
                }
            }
        });

        return redirect()->route('customers.index')
            ->with('success', 'Khách hàng đã được tạo thành công.');
    }

    /**
     * Display the specified customer.
     * Requirements: 1.1
     */
    /**
     * Gắn danh sách End User (EU) mà từng khách hàng (Partner) làm cùng – qua dự án và đơn bán.
     */
    private function attachLinkedEndUsers($customers): void
    {
        $ids = $customers->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        $pairs = DB::table('projects')->whereNotNull('end_user_id')->whereIn('customer_id', $ids)
            ->select('customer_id', 'end_user_id')
            ->union(DB::table('projects')->whereNotNull('end_user_id')->whereIn('collaborate_customer_id', $ids)
                ->select('collaborate_customer_id as customer_id', 'end_user_id'))
            ->union(DB::table('sales')->whereNotNull('end_user_id')->whereIn('customer_id', $ids)
                ->select('customer_id', 'end_user_id'))
            ->get();

        $endUsers = \App\Models\EndUser::whereIn('id', $pairs->pluck('end_user_id')->unique())
            ->get(['id', 'name', 'abbr', 'tax_code'])->keyBy('id');
        $byCustomer = $pairs->groupBy('customer_id');

        foreach ($customers as $customer) {
            $customer->setAttribute('linked_end_users', ($byCustomer[$customer->id] ?? collect())
                ->pluck('end_user_id')->unique()
                ->map(fn ($id) => $endUsers[$id] ?? null)->filter()
                ->sortBy('name')->values());
        }
    }

    public function show(Customer $customer)
    {
        $this->authorize('view', $customer);
        
        $customer->load([
            'contacts',
            'projects' => function($query) {
                $query->with('exports')->latest();
            },
            'exports' => function($query) {
                $query->latest()->limit(10);
            },
            'activities' => function($query) {
                $query->with('user', 'createdBy')->latest()->limit(20);
            }
        ]);

        // End User (EU) mà khách hàng (Partner) này làm cùng – qua dự án và đơn bán
        $partnerProjects = fn ($q) => $q->where(fn ($w) => $w->where('customer_id', $customer->id)
            ->orWhere('collaborate_customer_id', $customer->id));
        $partnerSales = fn ($q) => $q->where('customer_id', $customer->id);
        $endUsers = \App\Models\EndUser::query()
            ->where(fn ($q) => $q->whereHas('projects', $partnerProjects)->orWhereHas('sales', $partnerSales))
            ->withCount(['projects' => $partnerProjects, 'sales' => $partnerSales])
            ->orderBy('name')
            ->get();

        return view('customers.show', compact('customer', 'endUsers'));
    }

    /**
     * Show the form for editing the specified customer.
     * Requirements: 1.5
     */
    public function edit(Customer $customer)
    {
        $this->authorize('update', $customer);
        
        return view('customers.edit', compact('customer'));
    }

    /**
     * Update the specified customer in storage.
     * Requirements: 1.6
     */
    public function update(\App\Http\Requests\CustomerRequest $request, Customer $customer)
    {
        $this->authorize('update', $customer);
        
        $validated = $request->validated();
        
        DB::transaction(function() use ($validated, $customer) {
            $customer->update($validated);
            
            if (isset($validated['contacts'])) {
                // Simplest way: delete all and recreate or sync
                $customer->contacts()->delete();
                foreach ($validated['contacts'] as $contactData) {
                    $customer->contacts()->create($contactData);
                }
            }
        });

        return redirect()->route('customers.index')
            ->with('success', 'Khách hàng đã được cập nhật thành công.');
    }

    /**
     * Remove the specified customer from storage.
     * Requirements: 1.7, 1.8
     */
    public function destroy(Customer $customer)
    {
        $this->authorize('delete', $customer);
        
        // Check if customer has related projects
        if ($customer->projects()->exists()) {
            return redirect()->route('customers.index')
                ->with('error', 'Không thể xóa khách hàng này vì còn dự án liên quan.');
        }

        // Check if customer has related exports through projects
        $hasExports = \App\Models\Export::whereHas('project', function($query) use ($customer) {
            $query->where('customer_id', $customer->id);
        })->exists();

        if ($hasExports) {
            return redirect()->route('customers.index')
                ->with('error', 'Không thể xóa khách hàng này vì còn đơn xuất kho liên quan.');
        }

        $customer->delete();

        return redirect()->route('customers.index')
            ->with('success', 'Khách hàng đã được xóa thành công.');
    }

    /**
     * Export customers to Excel
     * Requirements: 7.1, 7.2, 7.6, 7.7
     */
    public function export(Request $request, ExportService $exportService)
    {
        $this->authorize('viewAny', Customer::class);
        
        $query = Customer::query();

        // Apply filters if present (Requirement 7.6)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('tax_code', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        $customers = $query->with('contacts')->get();
        
        // Flatten to contacts for export
        $contactsToExport = collect();
        foreach ($customers as $customer) {
            if ($customer->contacts->isEmpty()) {
                // If no contacts, still export the customer info with empty PIC fields
                $contactsToExport->push($customer);
            } else {
                foreach ($customer->contacts as $contact) {
                    $contactsToExport->push($contact);
                }
            }
        }

        // Generate Excel file (Requirement 7.7)
        $filepath = $exportService->exportCustomers($contactsToExport);

        return response()->download($filepath)->deleteFileAfterSend(true);
    }

    /**
     * Download import template
     */
    public function importTemplate()
    {
        $this->authorize('create', Customer::class);
        
        $tempFile = CustomersImport::generateTemplate();
        $filename = 'customer_import_template_' . date('Y-m-d') . '.xlsx';

        return response()->download($tempFile, $filename)->deleteFileAfterSend(true);
    }

    /**
     * Import customers from Excel
     */
    public function import(Request $request)
    {
        $this->authorize('create', Customer::class);
        
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
        ]);

        try {
            $import = new CustomersImport();
            Excel::import($import, $request->file('file'));

            $errors = $import->getErrors();
            if (!empty($errors)) {
                return redirect()->route('customers.index')
                    ->with('error', 'Import thất bại: ' . implode(', ', array_slice($errors, 0, 5)));
            }

            $imported = $import->getImported();
            $updated = $import->getUpdated();
            $message = "Import thành công: {$imported} khách hàng mới";
            if ($updated > 0) {
                $message .= ", cập nhật {$updated} khách hàng";
            }

            return redirect()->route('customers.index')
                ->with('success', $message);

        } catch (\Exception $e) {
            return redirect()->route('customers.index')
                ->with('error', 'Lỗi khi import: ' . $e->getMessage());
        }
    }
}
