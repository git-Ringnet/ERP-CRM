<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectVendorQuote;
use App\Models\ProjectRegistrationNote;
use App\Models\ProjectStatusUpdate;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Services\NotificationService;
use App\Exports\ProjectsExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;

class ProjectController extends Controller
{
    /**
     * Master data: Danh sách ngành nghề chuẩn.
     */
    public const INDUSTRIES = [
        'banking_finance'     => 'Banking & Finance (Ngân hàng & Tài chính)',
        'government'          => 'Government & Public Sector (Chính phủ & Công)',
        'healthcare'          => 'Healthcare (Y tế & Sức khỏe)',
        'education'           => 'Education (Giáo dục)',
        'manufacturing'       => 'Manufacturing (Sản xuất)',
        'retail'              => 'Retail & E-commerce (Bán lẻ & TMĐT)',
        'telecom'             => 'Telecommunications (Viễn thông)',
        'energy'              => 'Energy & Utilities (Năng lượng & Tiện ích)',
        'transportation'      => 'Transportation & Logistics (Vận tải & Logistics)',
        'real_estate'         => 'Real Estate & Construction (BĐS & Xây dựng)',
        'media'               => 'Media & Entertainment (Truyền thông & Giải trí)',
        'technology'          => 'Information Technology (Công nghệ thông tin)',
        'hospitality'         => 'Hospitality & Tourism (Khách sạn & Du lịch)',
        'agriculture'         => 'Agriculture (Nông nghiệp)',
        'insurance'           => 'Insurance (Bảo hiểm)',
        'legal'               => 'Legal & Consulting (Pháp lý & Tư vấn)',
        'other'               => 'Others (Khác)',
    ];

    /**
     * Display a listing of projects.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Project::class);

        $query = Project::with(['customer', 'collaborateCustomer', 'manager', 'secondaryManager', 'followers', 'vendor', 'initialProcessedBy', 'sales'])
            ->forUser(Auth::user());

        // Search
        if ($request->filled('search')) {
            $query->search($request->search);
        }

        // Filter by team, duplicate tab, or Active Forecast tab (SAL-PRJ-021..025)
        if ($request->team === 'duplicate') {
            $query->where('registration_status', 'duplicate');
        } elseif ($request->team === 'expired') {
            $query->where('registration_status', 'expired');
        } elseif ($request->team === 'rejected') {
            $query->where('registration_status', 'vendor_rejected');
        } elseif ($request->team === 'active_forecast') {
            $query->activeForecast();
            $currentUser = Auth::user();
            if ($currentUser && !$currentUser->hasAnyRole(['super_admin', 'admin', 'director', 'sales_manager'])) {
                $query->where(function ($q) use ($currentUser) {
                    $q->where('manager_id', $currentUser->id)
                        ->orWhere('secondary_manager_id', $currentUser->id);
                });
            }
        } elseif ($request->filled('team')) {
            $query->where('assigned_team', $request->team);
        }

        // Dự án Expired / Reject nằm ở tab riêng; vẫn tìm thấy khi gõ tìm kiếm hoặc lọc đúng trạng thái
        if (!in_array($request->team, ['expired', 'rejected'], true)
            && !$request->filled('search') && !$request->filled('registration_status')
            && !$request->filled('col_filter.status')) {
            $query->withoutVendorClosed();
        }

        // Filter by registration status
        if ($request->filled('registration_status')) {
            $query->where('registration_status', $request->registration_status);
        }

        // Filter by forecast stage (Commit / Best Case / Close Deal)
        if ($request->filled('forecast_stage')) {
            $query->where('forecast_stage', $request->forecast_stage);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by customer
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        // Filter by vendor
        if ($request->filled('vendor_id')) {
            $query->where('vendor_id', $request->vendor_id);
        }

        // Filter by Sales / manager (PUR-FLT-002)
        if ($request->filled('manager_id')) {
            $query->where('manager_id', $request->manager_id);
        }

        // Filter by SLA alert: projects overdue for monthly Sales status update (same rule as the red banner)
        if (in_array($request->sla_alert, ['sales_update_overdue', 'sales_update_due_soon'], true)) {
            $query->whereIn('projects.id', Project::salesUpdateAlertIds($request->sla_alert));
        } elseif (in_array($request->sla_alert, ['expiring_soon', 'expiry_passed'], true)) {
            $query->whereIn('projects.id', Project::expiryAlertIds($request->sla_alert));
        } elseif ($request->sla_alert === 'needs_revision') {
            $query->needsSalesRevision();
        }

        // Filter by date range (Active during period)
        if ($request->filled('date_from')) {
            $query->where(function ($q) use ($request) {
                $q->whereDate('end_date', '>=', $request->date_from)
                    ->orWhereNull('end_date');
            });
        }
        if ($request->filled('date_to')) {
            $query->whereDate('start_date', '<=', $request->date_to);
        }

        // Apply Excel table column filters & sorting
        $query = \App\Services\TableColumnFilterService::apply($query, $request, [
            'code' => 'projects.code',
            'name' => 'projects.name',
            // Cột "Trạng thái ĐKDA" hiển thị nhãn của registration_status -> đổi nhãn về mã
            'status' => function ($q, $op, $val) {
                if ($op === 'sort') {
                    $q->reorder('projects.registration_status', $val === 'desc' ? 'desc' : 'asc');
                    return;
                }
                $labels = \App\Services\TableColumnFilterService::projectRegistrationStatusLabels();
                $known = array_keys($labels);
                // "Mới tạo" = chưa có trạng thái hoặc trạng thái ngoài danh sách
                $isDefault = fn ($w) => $w->whereNull('projects.registration_status')->orWhereNotIn('projects.registration_status', $known);

                if ($op === 'in') {
                    $keys = array_keys(array_intersect($labels, (array) $val));
                    $withDefault = (bool) array_intersect(['Mới tạo', '(Trống / N/A)'], (array) $val);
                    $q->where(function ($sub) use ($keys, $withDefault, $isDefault) {
                        $sub->whereIn('projects.registration_status', $keys);
                        if ($withDefault) {
                            $sub->orWhere($isDefault);
                        }
                    });
                    return;
                }
                if ($op === 'is_empty') {
                    $q->where($isDefault);
                    return;
                }
                if ($op === 'is_not_empty') {
                    $q->whereIn('projects.registration_status', $known);
                    return;
                }
                $needle = mb_strtolower(trim((string) $val));
                if ($needle === '') {
                    return;
                }
                $keys = array_keys(array_filter($labels, fn ($label) => match ($op) {
                    'equals' => mb_strtolower($label) === $needle,
                    'starts_with' => str_starts_with(mb_strtolower($label), $needle),
                    'ends_with' => str_ends_with(mb_strtolower($label), $needle),
                    default => str_contains(mb_strtolower($label), $needle),
                }));
                $op === 'not_contains'
                    ? $q->where(fn ($w) => $w->whereNotIn('projects.registration_status', $keys)->orWhereNull('projects.registration_status'))
                    : $q->whereIn('projects.registration_status', $keys);
            },
            'start_date' => 'projects.start_date',
            'end_date' => 'projects.end_date',
            // Cột "End-User / MST": khớp cả tên EU (Anh/Việt), MST và tên khách hàng / partner
            'customer' => function ($q, $op, $val) {
                if ($op === 'sort') {
                    $q->reorder('projects.eu_name_en', $val === 'desc' ? 'desc' : 'asc');
                    return;
                }
                $match = function ($w, \Closure $cond) {
                    $w->where(fn ($x) => $cond($x, 'projects.eu_name_en'))
                        ->orWhere(fn ($x) => $cond($x, 'projects.eu_name_vi'))
                        ->orWhere(fn ($x) => $cond($x, 'projects.eu_tax_code'))
                        ->orWhere(fn ($x) => $cond($x, 'projects.collaborate_company'))
                        ->orWhereHas('customer', fn ($c) => $c->where(fn ($x) => $cond($x, 'name'))->orWhere(fn ($x) => $cond($x, 'tax_code')));
                };
                if ($op === 'in') {
                    $q->where(fn ($w) => $match($w, fn ($x, $col) => $x->whereIn($col, (array) $val)));
                    return;
                }
                $needle = addcslashes(trim((string) $val), '%_');
                if ($needle === '' || in_array($op, ['is_empty', 'is_not_empty'], true)) {
                    return;
                }
                $pattern = match ($op) {
                    'starts_with' => "{$needle}%",
                    'ends_with' => "%{$needle}",
                    'equals' => $needle,
                    default => "%{$needle}%",
                };
                $op === 'not_contains'
                    ? $q->whereNot(fn ($w) => $match($w, fn ($x, $col) => $x->where($col, 'like', $pattern)))
                    : $q->where(fn ($w) => $match($w, fn ($x, $col) => $x->where($col, 'like', $pattern)));
            },
            'manager' => \App\Services\TableColumnFilterService::relationColumn('manager', 'name'),
            // Cột "Hãng / Team": lọc theo tên hãng
            'brand' => \App\Services\TableColumnFilterService::relationColumn('vendor', 'name'),
        ]);

        if (!$request->filled('col_sort')) {
            // Sắp xếp theo lần gửi đăng ký gần nhất (gồm cả gửi lại sau điều chỉnh), không giữ mốc tạo cũ
            $query->orderByRaw('COALESCE(projects.submitted_at, projects.created_at) DESC')
                ->orderBy('projects.id', 'desc');
        }

        $projects = $query->paginate(15)->withQueryString();
        $customers = Customer::orderBy('name')->get();
        $suppliers = Supplier::orderBy('name')->get();
        $projectOwnerIds = Project::forUser(Auth::user())
            ->get(['manager_id', 'secondary_manager_id'])
            ->flatMap(fn ($p) => [$p->manager_id, $p->secondary_manager_id])
            ->filter()
            ->unique()
            ->values();
        $salespersons = User::whereIn('id', $projectOwnerIds)->orderBy('name')->get(['id', 'name']);

        $statusCounts = Project::forUser(Auth::user())
            ->whereIn('registration_status', ['duplicate', 'expired', 'vendor_rejected'])
            ->selectRaw('registration_status, COUNT(*) as total')
            ->groupBy('registration_status')
            ->pluck('total', 'registration_status');
        $duplicateProjectsCount = (int) ($statusCounts['duplicate'] ?? 0);
        $expiredProjectsCount = (int) ($statusCounts['expired'] ?? 0);
        $rejectedProjectsCount = (int) ($statusCounts['vendor_rejected'] ?? 0);

        return view('projects.index', compact('projects', 'customers', 'suppliers', 'salespersons', 'duplicateProjectsCount', 'expiredProjectsCount', 'rejectedProjectsCount'));
    }

    /**
     * Show the form for creating a new project.
     */
    public function create(Request $request)
    {
        $this->authorize('create', Project::class);

        $managers = User::orderBy('name')->get();
        $suppliers = Supplier::orderBy('name')->get();
        $code = $this->generateProjectCode();

        // Auto-fill Distributor AM from logged-in user (format: email | name)
        $distributorAm = (Auth::user()->email ?: '') . ' | ' . (Auth::user()->name ?: '');

        // Handle pre-filling from MarketingEvent, Opportunity, or Duplication from existing Project
        $preFill = [];
        $duplicateSource = null;

        if ($request->filled('duplicate_from')) {
            $duplicateSource = Project::with(['customer', 'collaborateCustomer'])->find($request->duplicate_from);
            if ($duplicateSource) {
                $preFill['name'] = $duplicateSource->name;
                $preFill['name_en'] = $duplicateSource->name_en;
                $preFill['address'] = $duplicateSource->address;
                $preFill['description'] = $duplicateSource->description;
                $preFill['budget'] = $duplicateSource->budget;
                $preFill['customer_id'] = $duplicateSource->customer_id;
                $preFill['eu_name_vi'] = $duplicateSource->eu_name_vi;
                $preFill['eu_name_en'] = $duplicateSource->eu_name_en;
                $preFill['eu_name_abbr'] = $duplicateSource->eu_name_abbr;
                $preFill['eu_tax_code'] = $duplicateSource->eu_tax_code;
                $preFill['eu_province'] = $duplicateSource->eu_province;
                $preFill['eu_industry'] = $duplicateSource->eu_industry;
                $preFill['collaborate_type'] = $duplicateSource->collaborate_type;
                $preFill['collaborate_customer_id'] = $duplicateSource->collaborate_customer_id;
                $preFill['collaborate_company'] = $duplicateSource->collaborate_company;
                $preFill['collaborate_tax_code'] = $duplicateSource->collaborate_tax_code;
                $preFill['collaborate_pic_name'] = $duplicateSource->collaborate_pic_name;
                $preFill['collaborate_pic_title'] = $duplicateSource->collaborate_pic_title;
                $preFill['collaborate_pic_phone'] = $duplicateSource->collaborate_pic_phone;
                $preFill['collaborate_pic_email'] = $duplicateSource->collaborate_pic_email;
                $preFill['bom_data'] = $duplicateSource->bom_data;
                $preFill['deal_type'] = $duplicateSource->deal_type;
                $preFill['special_request_type'] = $duplicateSource->special_request_type;
                $preFill['special_request_note'] = $duplicateSource->special_request_note;
                $preFill['sn_numbers'] = $duplicateSource->sn_numbers;
                $preFill['note'] = $duplicateSource->note;
                $preFill['duplicate_from_code'] = $duplicateSource->code;
            }
        }

        if ($request->filled('marketing_event_id')) {
            $mktEvent = \App\Models\MarketingEvent::find($request->marketing_event_id);
            if ($mktEvent) {
                $preFill['marketing_event_id'] = $mktEvent->id;
                $preFill['name'] = "DA từ " . $mktEvent->title;
                $preFill['budget'] = $mktEvent->budget;
                $preFill['description'] = "Dự án phát sinh từ sự kiện: " . $mktEvent->title . "\n" . $mktEvent->description;
                $preFill['note'] = "Dự án phát sinh từ sự kiện: " . $mktEvent->title;
            }
        }

        if ($request->filled('customer_id')) {
            $eventCustomer = Customer::find($request->customer_id);
            if ($eventCustomer) {
                $preFill['customer_id'] = $eventCustomer->id;
                $preFill['eu_name_vi'] = $eventCustomer->name;
                $preFill['eu_tax_code'] = $eventCustomer->tax_code;
            }
        }
        if ($request->filled('opportunity_id')) {
            $opp = \App\Models\Opportunity::find($request->opportunity_id);
            if ($opp) {
                $preFill['opportunity_id'] = $opp->id;
                $preFill['customer_type'] = $opp->customer_type;
                $preFill['customer_id'] = $opp->customer_id;
                $preFill['contact_id'] = $opp->contact_id;
                $preFill['name'] = $opp->name;
                $preFill['description'] = $opp->description;
                $preFill['eu_name_vi'] = $opp->eu_company_name;
                $preFill['eu_contact_name'] = $opp->eu_contact_name;
                $preFill['eu_phone'] = $opp->eu_phone;
                $preFill['eu_email'] = $opp->eu_email;
                $preFill['eu_position'] = $opp->eu_position;
            }
        }
        if ($request->filled('customer_id')) {
            $preFill['customer_id'] = $request->customer_id;
        }

        if ($request->filled('duplicate_from')) {
            $sourceProject = Project::find($request->duplicate_from);
            if ($sourceProject) {
                $preFill = array_merge($preFill, [
                    'name' => $sourceProject->name . ' (Copy)',
                    'name_en' => $sourceProject->name_en,
                    'address' => $sourceProject->address,
                    'description' => $sourceProject->description,
                    'customer_id' => $sourceProject->customer_id,
                    'vendor_id' => $sourceProject->vendor_id,
                    'distributor_am' => $sourceProject->distributor_am,
                    'eu_name_vi' => $sourceProject->eu_name_vi,
                    'eu_name_en' => $sourceProject->eu_name_en,
                    'eu_name_abbr' => $sourceProject->eu_name_abbr,
                    'eu_tax_code' => $sourceProject->eu_tax_code,
                    'eu_province' => $sourceProject->eu_province,
                    'eu_industry' => $sourceProject->eu_industry,
                    'collaborate_type' => $sourceProject->collaborate_type,
                    'collaborate_customer_id' => $sourceProject->collaborate_customer_id,
                    'collaborate_company' => $sourceProject->collaborate_company,
                    'collaborate_tax_code' => $sourceProject->collaborate_tax_code,
                    'collaborate_pic_name' => $sourceProject->collaborate_pic_name,
                    'collaborate_pic_title' => $sourceProject->collaborate_pic_title,
                    'collaborate_pic_phone' => $sourceProject->collaborate_pic_phone,
                    'collaborate_pic_email' => $sourceProject->collaborate_pic_email,
                    'end_date' => $sourceProject->end_date ? Carbon::parse($sourceProject->end_date)->format('Y-m-d') : null,
                    'budget' => $sourceProject->budget,
                    'stage' => $sourceProject->stage,
                    'deal_type' => $sourceProject->deal_type,
                    'sn_numbers' => $sourceProject->sn_numbers,
                    'net_to_tech_horizon' => $sourceProject->net_to_tech_horizon,
                    'bom_data' => $sourceProject->bom_data,
                    'special_request_type' => $sourceProject->special_request_type,
                    'special_request_note' => $sourceProject->special_request_note,
                ]);
            }
        }

        // Only load the selected customer to prevent performance issues with large datasets
        $selectedCustomerId = old('collaborate_customer_id') ?? $preFill['collaborate_customer_id'] ?? $preFill['customer_id'] ?? null;
        $customers = $selectedCustomerId 
            ? Customer::where('id', $selectedCustomerId)->get() 
            : collect();

        $industries = self::INDUSTRIES;

        return view('projects.create', compact('customers', 'managers', 'suppliers', 'code', 'preFill', 'distributorAm', 'industries', 'duplicateSource'));
    }

    /**
     * Duplicate project to register with another vendor or clone directly.
     */
    public function duplicate(Request $request, Project $project)
    {
        $this->authorize('create', Project::class);

        if ($request->isMethod('get')) {
            return redirect()->route('projects.create', ['duplicate_from' => $project->id])
                ->with('info', "Đang nhân bản từ dự án [{$project->code}] {$project->name}. Vui lòng chọn Vendor (Hãng) mới để tiếp tục đăng ký.");
        }

        $newCode = $this->generateProjectCode();
        $user = Auth::user();
        $distributorAm = ($user->email ?: '') . ' | ' . ($user->name ?: '');

        $newProject = Project::create([
            'code' => $newCode,
            'name' => $project->name . ' (Bản sao)',
            'name_en' => $project->name_en,
            'customer_id' => $project->customer_id,
            'customer_name' => $project->customer_name,
            'address' => $project->address,
            'description' => $project->description,
            'budget' => $project->budget,
            'start_date' => now()->format('Y-m-d'),
            'end_date' => $project->end_date ? Carbon::parse($project->end_date)->format('Y-m-d') : null,
            'status' => 'planning',
            'manager_id' => $user->id,
            'note' => $project->note,
            'marketing_event_id' => $project->marketing_event_id,
            'vendor_id' => $project->vendor_id,
            'distributor_am' => $distributorAm ?: $project->distributor_am,
            'assigned_team' => $project->assigned_team,
            'eu_name_vi' => $project->eu_name_vi,
            'eu_name_en' => $project->eu_name_en,
            'eu_name_abbr' => $project->eu_name_abbr,
            'eu_tax_code' => $project->eu_tax_code,
            'eu_province' => $project->eu_province,
            'eu_industry' => $project->eu_industry,
            'collaborate_type' => $project->collaborate_type,
            'collaborate_customer_id' => $project->collaborate_customer_id,
            'collaborate_company' => $project->collaborate_company,
            'collaborate_tax_code' => $project->collaborate_tax_code,
            'collaborate_pic_name' => $project->collaborate_pic_name,
            'collaborate_pic_title' => $project->collaborate_pic_title,
            'collaborate_pic_phone' => $project->collaborate_pic_phone,
            'collaborate_pic_email' => $project->collaborate_pic_email,
            'estimated_close_months' => $project->estimated_close_months,
            'bom_file' => $project->bom_file,
            'bom_data' => $project->bom_data,
            'net_to_tech_horizon' => $project->net_to_tech_horizon,
            'stage' => $project->stage,
            'deal_type' => $project->deal_type,
            'sn_numbers' => $project->sn_numbers,
            'special_request_type' => $project->special_request_type,
            'special_request_note' => $project->special_request_note,
            'registration_status' => 'submitted',
            'intake_status' => 'pending',
            'initial_sla_due_at' => now()->addHours(4),
            'submitted_at' => now(),
        ]);

        app(\App\Services\ActivityLogService::class)->logCreated($newProject, "Nhân bản từ dự án {$project->code}");

        return redirect()->route('projects.show', $newProject->id)
            ->with('success', "Đã nhân bản dự án thành công! Mã dự án mới: {$newProject->code} - {$newProject->name}");
    }


    /**
     * Generate unique project code
     */
    private function generateProjectCode(): string
    {
        $prefix = 'DA-';
        $codes = Project::where('code', 'like', $prefix . '%')->pluck('code');
        $maxNumber = 0;
        foreach ($codes as $code) {
            $numPart = substr($code, strlen($prefix));
            if (is_numeric($numPart)) {
                $maxNumber = max($maxNumber, (int)$numPart);
            }
        }

        $newNumber = $maxNumber + 1;
        $candidate = $prefix . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
        while (Project::where('code', $candidate)->exists()) {
            $newNumber++;
            $candidate = $prefix . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    /**
     * Chuẩn hóa MST EU khi lưu: bỏ dấu ' ` (do copy từ Excel) và khoảng trắng;
     * MST dạng số thì bỏ luôn dấu chấm / khoảng trắng giữa các chữ số.
     */
    private function cleanTaxCode(?string $tax): string
    {
        $tax = trim((string) $tax);
        $tax = trim(ltrim($tax, "'`‘’"));
        if (preg_match('/^[\d\s\.\-]+$/', $tax)) {
            $tax = preg_replace('/[\s\.]/', '', $tax);
        }

        return $tax;
    }

    /** Khóa so khớp MST (bỏ ' ` khoảng trắng dấu chấm) – dùng chung PHP & SQL để dữ liệu cũ vẫn khớp. */
    private const TAX_KEY_SQL = "REPLACE(REPLACE(REPLACE(REPLACE(TRIM(eu_tax_code), CHAR(39), ''), CHAR(96), ''), ' ', ''), '.', '')";

    private function taxKey(string $tax): string
    {
        return str_replace(["'", '`', ' ', '.'], '', trim($tax));
    }

    /**
     * Dự án tương tự để CẢNH BÁO (không chặn, không tự đánh dấu trùng – PO/PM tự kiểm tra):
     * cùng Hãng + cùng MST EU, và cùng tên dự án hoặc được đăng ký trong 24h.
     */
    private function findSimilarProjects($vendorId, string $taxCode, string $name, ?int $excludeId = null)
    {
        if ($taxCode === '') {
            return collect();
        }

        return Project::whereNotIn('registration_status', ['expired', 'cancelled', 'closed_lost', 'rejected'])
            ->whereNotIn('status', ['cancelled'])
            ->whereRaw(self::TAX_KEY_SQL . ' = ?', [$this->taxKey($taxCode)])
            ->when($vendorId, fn ($q) => $q->where('vendor_id', $vendorId))
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->where(function ($q) use ($name) {
                if ($name !== '') {
                    $q->whereRaw('TRIM(name) = ?', [$name]);
                }
                $q->orWhere('created_at', '>=', now()->subHours(24));
            })
            ->with(['manager', 'vendor'])
            ->orderBy('created_at', 'asc')
            ->get();
    }

    private function dealTypeLabel(?string $deal): string
    {
        return match ($deal) {
            'new_buy' => 'Newbuy',
            'trade_up' => 'Trade up',
            null, '' => 'Chưa rõ',
            default => $deal,
        };
    }

    /**
     * AJAX: Cảnh báo dự án tương tự (Hãng + MST EU + Tên dự án / trong 24h). Chỉ cảnh báo, không chặn đăng ký.
     */
    public function checkDuplicate(Request $request)
    {
        $vendorId = $request->input('vendor_id');
        $taxCode = trim((string) $request->input('tax_code', ''));
        $name = trim((string) $request->input('name', ''));

        if ($taxCode === '' && $name === '') {
            return response()->json(['duplicate' => false]);
        }

        $matchingProjects = $this->findSimilarProjects($vendorId, $taxCode, $name);
        if ($matchingProjects->isEmpty()) {
            return response()->json(['duplicate' => false]);
        }

        $me = (int) Auth::id();
        $isSameUser = $matchingProjects->every(fn ($p) => (int) $p->manager_id === $me);
        $firstOther = $matchingProjects->first(fn ($p) => (int) $p->manager_id !== $me) ?? $matchingProjects->first();
        $vendorInfo = $firstOther->vendor ? ($firstOther->vendor->name . ($firstOther->vendor->contact_person ? ' - ' . $firstOther->vendor->contact_person : '') . ($firstOther->vendor->phone ? ' (' . $firstOther->vendor->phone . ')' : '')) : 'N/A';
        $recent24h = $matchingProjects->filter(fn ($p) => $p->created_at && $p->created_at->gte(now()->subHours(24)));

        return response()->json([
            'duplicate' => true,
            'is_same_user' => $isSameUser,
            'project_id' => $firstOther->id,
            'project_code' => $firstOther->code,
            'project_name' => $firstOther->name,
            'sales_name' => $firstOther->manager->name ?? 'N/A',
            'sales_email' => $firstOther->manager->email ?? 'N/A',
            'sales_phone' => $firstOther->manager->phone ?? 'N/A',
            'vendor_info' => $vendorInfo,
            'created_at' => $firstOther->created_at ? $firstOther->created_at->format('d/m/Y H:i') : '',
            'recent_24h_count' => $recent24h->count(),
            'matching_projects' => $matchingProjects->map(fn ($p) => [
                'id' => $p->id,
                'url' => route('projects.show', $p->id),
                'code' => $p->code,
                'name' => $p->name,
                'deal' => $this->dealTypeLabel($p->deal_type),
                'status' => $p->registration_status_badge['label'] ?? $p->registration_status,
                'sales_name' => $p->manager?->name ?? 'N/A',
                'is_mine' => (int) $p->manager_id === $me,
                'within_24h' => $p->created_at && $p->created_at->gte(now()->subHours(24)),
                'created_at' => $p->created_at ? $p->created_at->format('d/m/Y H:i') : '',
            ])->values()->all(),
        ]);
    }

    /**
     * AJAX: Check tax code in customer database
     */
    public function checkTaxCode(Request $request)
    {
        $taxCode = trim($request->input('tax_code', ''));

        if (empty($taxCode) || strlen($taxCode) < 3) {
            return response()->json(['exists' => false]);
        }

        $customer = Customer::where('tax_code', $taxCode)->first();

        if ($customer) {
            return response()->json([
                'exists' => true,
                'customer' => [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'tax_code' => $customer->tax_code,
                    'address' => $customer->address,
                ],
            ]);
        }

        return response()->json(['exists' => false]);
    }

    /**
     * Lưu ngay file BOM vừa tải lên và gộp với file đã giữ lại từ lần gửi trước (bom_kept_files),
     * ghi danh sách vào request để form bị trả về do lỗi vẫn giữ tệp đính kèm.
     *
     * @return array<int, string> Đường dẫn file BOM (disk public)
     */
    private function keepUploadedBomFiles(Request $request): array
    {
        $kept = collect((array) $request->input('bom_kept_files', []))
            ->filter(fn ($path) => is_string($path) && str_starts_with($path, 'bom/') && !str_contains($path, '..')
                && \Illuminate\Support\Facades\Storage::disk('public')->exists($path))
            ->values()
            ->all();

        $invalidNames = [];
        $files = $request->file('bom_file', []);
        foreach (is_array($files) ? $files : [$files] as $file) {
            if (!$file instanceof \Illuminate\Http\UploadedFile) {
                continue;
            }
            $valid = $file->isValid()
                && in_array(strtolower($file->getClientOriginalExtension()), ['xlsx', 'xls', 'pdf', 'doc', 'docx'], true)
                && $file->getSize() <= 10240 * 1024;
            if (!$valid) {
                $invalidNames[] = $file->getClientOriginalName();
                continue;
            }
            $safeName = time() . '_' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $file->getClientOriginalName());
            $kept[] = $file->storeAs('bom', $safeName, 'public');
        }

        $request->merge(['bom_kept_files' => $kept]);

        if (!empty($invalidNames)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'bom_file' => 'File BOM không hợp lệ (chỉ nhận xlsx, xls, pdf, doc, docx, tối đa 10MB): ' . implode(', ', $invalidNames),
            ]);
        }

        return $kept;
    }

    /**
     * Store a newly created project.
     */
    /**
     * Net to FTN (USD) được nhập có dấu phân cách hàng nghìn (1,000.50) → bỏ dấu phẩy trước khi validate.
     */
    private function normalizeNetToFtn(Request $request): void
    {
        if ($request->has('net_to_tech_horizon')) {
            $value = str_replace([',', ' '], '', (string) $request->input('net_to_tech_horizon'));
            $request->merge(['net_to_tech_horizon' => $value === '' ? null : $value]);
        }

        if ($request->has('budget')) {
            $value = str_replace([',', '.', ' '], '', (string) $request->input('budget'));
            $request->merge(['budget' => $value === '' ? null : $value]);
        }
    }

    public function store(Request $request, NotificationService $notificationService)
    {
        $this->authorize('create', Project::class);

        $collabRequired = $request->input('collaborate_type') === 'partner' ? 'required' : 'nullable';

        $projectCode = $request->input('code');
        if (empty($projectCode) || Project::where('code', $projectCode)->exists()) {
            $projectCode = $this->generateProjectCode();
        }
        $request->merge(['code' => $projectCode]);
        $this->normalizeNetToFtn($request);

        // Lưu file BOM ngay để form bị trả về do lỗi vẫn giữ tệp đính kèm (bom_kept_files)
        $keptBomFiles = $this->keepUploadedBomFiles($request);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:projects,code'],
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'address' => ['required', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'in:planning,in_progress,completed,cancelled,on_hold'],
            'manager_id' => ['nullable', 'exists:users,id'],
            'secondary_manager_id' => ['nullable', 'exists:users,id', 'different:manager_id'],
            'follower_ids' => ['nullable', 'array'],
            'follower_ids.*' => ['exists:users,id'],
            'note' => ['nullable', 'string'],
            'marketing_event_id' => ['nullable', 'exists:marketing_events,id'],
            'opportunity_id' => ['nullable', 'exists:opportunities,id'],
            // Distributor
            'vendor_id' => ['required', 'exists:suppliers,id'],
            'distributor_am' => ['required', 'string', 'max:255'],
            // End-User
            'eu_name_vi' => ['required', 'string', 'max:500'],
            'eu_name_en' => ['required', 'string', 'max:500'],
            'eu_name_abbr' => ['nullable', 'string', 'max:100'],
            'eu_tax_code' => ['required', 'string', 'max:100'],
            'eu_province' => ['required', 'string', 'max:100'],
            'eu_industry' => ['nullable', 'string'],
            'eu_industry_other' => ['required_if:eu_industry,other', 'nullable', 'string', 'max:255'],
            // Collaboration
            'collaborate_type' => ['required', 'in:partner,end_user'],
            'collaborate_customer_id' => ['nullable', 'exists:customers,id'],
            'collaborate_company' => [$collabRequired, 'string', 'max:500'],
            'collaborate_tax_code' => [$collabRequired, 'string', 'max:100'],
            'collaborate_pic_name' => [$collabRequired, 'string', 'max:255'],
            'collaborate_pic_title' => [$collabRequired, 'string', 'max:255'],
            'collaborate_pic_phone' => [$collabRequired, 'string', 'max:50'],
            'collaborate_pic_email' => [$collabRequired, 'string', 'email', 'max:255'],
            'end_date' => ['required', 'date'],
            'vendor_quote_valid_until' => ['nullable', 'date'],
            'bom_file' => ['nullable', 'array'],
            'bom_file.*' => ['file', 'mimes:xlsx,xls,pdf,doc,docx', 'max:10240'],
            'bom_data' => ['nullable', 'string'],
            'net_to_tech_horizon' => ['nullable', 'numeric', 'min:0'],
            'stage' => ['nullable', 'string', 'max:50'],
            'deal_type' => ['nullable', 'string', 'max:50'],
            'sn_numbers' => ['required_if:deal_type,trade_up', 'nullable', 'string'],
            'special_request_type' => ['nullable', 'string'],
            'special_request_note' => ['required_with:special_request_type', 'nullable', 'string'],
        ], [], $this->validationAttributes());

        $validated['status'] = $validated['status'] ?? 'planning';

        $validated['name_en'] = $validated['name_en'] ?? $validated['name'];

        if (($validated['eu_industry'] ?? null) === 'other') {
            $validated['eu_industry'] = $request->input('eu_industry_other');
        } elseif (!empty($validated['eu_industry'])) {
            if (!array_key_exists($validated['eu_industry'], self::INDUSTRIES)) {
                return back()->withInput()->withErrors(['eu_industry' => 'Ngành nghề không hợp lệ.']);
            }
        }

        $hasBom = !empty(trim($validated['bom_data'] ?? '')) || !empty($keptBomFiles);
        if (!$hasBom) {
            return back()->withInput()->withErrors(['bom_data' => 'Bắt buộc phải nhập Danh mục BOM hoặc đính kèm File BOM trước khi đăng ký dự án.']);
        }

        // Cảnh báo dự án tương tự khi lưu (chỉ cảnh báo – PO/PM tự kiểm tra)
        $validated['eu_tax_code'] = $this->cleanTaxCode($validated['eu_tax_code']);
        $similarProjects = $this->findSimilarProjects($validated['vendor_id'], $validated['eu_tax_code'], trim($validated['name']));
        $existing = $similarProjects->first();

        // Auto-determine assigned_team based on Vendor configuration (config/projects.php)
        $supplier = Supplier::find($validated['vendor_id']);
        $validated['assigned_team'] = $supplier ? $supplier->assigned_team : 'pm_team';
        $isFtn = ($validated['assigned_team'] === 'po_team') || ($supplier && stripos($supplier->name, 'Fortinet') !== false);

        // Validation ĐKDA 4: Net to FTN bắt buộc với dự án FTN
        if ($isFtn && (!$request->filled('net_to_tech_horizon') || (float)$request->input('net_to_tech_horizon') <= 0)) {
            return back()->withInput()->withErrors([
                'net_to_tech_horizon' => 'Dự án Fortinet (FTN) bắt buộc phải nhập giá trị Net to FTN hợp lệ (> 0).',
            ]);
        }

        // Validation ĐKDA 9: BOM dự án bắt buộc chọn/điền với những dự án FTN / ĐKDA
        $hasBomData = !empty(trim($request->input('bom_data', '')));
        $hasBomFile = !empty($keptBomFiles);
        if (!$hasBomData && !$hasBomFile) {
            return back()->withInput()->withErrors([
                'bom_data' => 'Đăng ký dự án bắt buộc phải nhập danh mục thiết bị (BOM) hoặc đính kèm file BOM/YCKT.',
            ]);
        }
        // Auto-set dates
        $validated['start_date'] = now()->format('Y-m-d');
        $validated['end_date'] = Carbon::parse($validated['end_date'])->format('Y-m-d');
        $validated['estimated_close_months'] = (int) max(1, round(Carbon::parse($validated['start_date'])->diffInMonths(Carbon::parse($validated['end_date']))));
        $validated['customer_name'] = $validated['eu_name_vi'];
        $validated['manager_id'] = $validated['manager_id'] ?? Auth::id();

        // 4-Hour Initial Processing SLA
        $validated['initial_sla_due_at'] = now()->addHours(4);
        $validated['submitted_at'] = now();

        $validated['intake_status'] = 'pending';
        $validated['registration_status'] = 'submitted';
        $duplicateWarningMsg = null;

        if ($existing) {
            // Chỉ hiện cảnh báo trùng để PO/PM tự kiểm tra (vẫn mở để Sales chào giá cạnh tranh, không tự đánh dấu trùng)
            $vendorContact = $existing->vendor ? ($existing->vendor->name . ($existing->vendor->contact_person ? ' - ' . $existing->vendor->contact_person : '') . ($existing->vendor->phone ? ' (' . $existing->vendor->phone . ')' : '')) : 'N/A';
            $salesContact = ($existing->manager ? $existing->manager->name : 'N/A') . ' (' . ($existing->manager ? $existing->manager->email : 'N/A') . ($existing->manager && $existing->manager->phone ? ' - ' . $existing->manager->phone : '') . ')';
            $dealLabel = $this->dealTypeLabel($existing->deal_type);
            $within24h = $existing->created_at && $existing->created_at->gte(now()->subHours(24));
            $reason = $within24h ? 'cùng Hãng + MST EU, đăng ký trong 24h' : 'cùng Hãng + MST EU + tên dự án';
            $codes = $similarProjects->pluck('code')->join(', ');
            $validated['duplicate_sales_info'] = "Cảnh báo dự án tương tự ({$reason}): {$existing->code} - {$existing->name}, Deal: {$dealLabel}, do Sales {$salesContact} đăng ký " . $existing->created_at?->format('d/m/Y H:i') . ". Liên hệ Hãng: {$vendorContact}"
                . ($similarProjects->count() > 1 ? " (Các dự án tương tự: {$codes})" : '');
            $duplicateWarningMsg = "Lưu ý: Có dự án tương tự {$codes} ({$reason}). Hệ thống chỉ cảnh báo, dự án vẫn được gửi đăng ký bình thường để PO/PM kiểm tra.";
        }

        // Collaboration handling
        if ($validated['collaborate_type'] === 'end_user') {
            $validated['collaborate_company'] = $validated['eu_name_vi'];
            $validated['collaborate_tax_code'] = $validated['eu_tax_code'];
            $validated['collaborate_customer_id'] = null;
        }

        // BOM file: đã lưu ở keepUploadedBomFiles (gồm cả tệp giữ lại từ lần gửi bị lỗi trước)
        $validated['bom_file'] = $keptBomFiles;

        $project = Project::create($validated);
        $project->findOrCreateCustomerFromProject();

        app(\App\Services\ActivityLogService::class)->logCreated($project);

        if ($request->filled('opportunity_id')) {
            $opp = \App\Models\Opportunity::find($request->opportunity_id);
            if ($opp) {
                $opp->update(['project_id' => $project->id]);
                \App\Models\TechnicalTicket::where('opportunity_id', $opp->id)
                    ->whereNull('project_id')
                    ->update([
                        'project_id' => $project->id,
                        'project_name' => $project->name,
                    ]);
            }
        }

        // Trigger notification to target team
        $notificationService->notifyProjectSubmittedToTeam($project);

        if ($project->secondary_manager_id && $project->secondary_manager_id !== Auth::id()) {
            \App\Models\Notification::create([
                'user_id' => $project->secondary_manager_id,
                'type' => 'project_assigned_secondary',
                'title' => 'Bạn được chỉ định làm P.I.C phụ dự án',
                'message' => "Bạn vừa được phân công làm người phụ trách thứ 2 (P.I.C phụ) cho dự án [{$project->code}] {$project->name}",
                'link' => route('projects.show', $project->id),
                'icon' => 'user-plus',
                'color' => 'blue',
                'data' => [
                    'project_id' => $project->id,
                    'project_code' => $project->code,
                ],
            ]);
        }

        if ($request->filled('follower_ids')) {
            $followerIds = array_filter(array_map('intval', (array)$request->input('follower_ids')));
            $followerIds = array_values(array_diff($followerIds, array_filter([$project->manager_id, $project->secondary_manager_id])));
            $project->followers()->sync($followerIds);
            foreach ($followerIds as $fId) {
                if ($fId !== Auth::id() && $fId !== $project->secondary_manager_id) {
                    \App\Models\Notification::create([
                        'user_id' => $fId,
                        'type' => 'project_added_follower',
                        'title' => 'Bạn được thêm theo dõi dự án',
                        'message' => "Bạn vừa được thêm vào danh sách người theo dõi / tham gia dự án [{$project->code}] {$project->name}",
                        'link' => route('projects.show', $project->id),
                        'icon' => 'users',
                        'color' => 'teal',
                        'data' => [
                            'project_id' => $project->id,
                            'project_code' => $project->code,
                        ],
                    ]);
                }
            }
        }

        $redirect = redirect()->route('projects.show', $project->id)
            ->with('success', 'Đăng ký dự án thành công. Đã chuyển ticket sang cho ' . ($project->assigned_team === 'po_team' ? 'PO Team (FTN)' : 'PM Team (Non-FTN)') . ' tiếp nhận xử lý.');

        return $duplicateWarningMsg ? $redirect->with('warning', e($duplicateWarningMsg)) : $redirect;
    }

    /**
     * Display the specified project.
     */
    /**
     * Số liệu tài chính của dự án từ các đơn hàng bán liên quan.
     * - Bỏ qua đơn đã hủy.
     * - Đơn có dòng hàng thuộc nhiều dự án: chỉ tính phần tỷ lệ theo giá trị các dòng thuộc dự án này
     *   (dòng không gắn dự án riêng thì thuộc dự án chính của đơn).
     */
    protected function computeProjectSalesStats(Project $project, $salesQuery): array
    {
        $sales = $salesQuery
            ->where(fn($q) => $q->where('status', '!=', 'cancelled')->orWhereNull('status'))
            ->with('items:id,sale_id,project_id,total')
            ->get(['id', 'project_id', 'total', 'cost', 'margin', 'debt_amount']);

        $stats = ['total_orders' => 0, 'total_revenue' => 0, 'total_cost' => 0, 'profit' => 0, 'total_debt' => 0];

        foreach ($sales as $sale) {
            $isMainProject = (int) $sale->project_id === (int) $project->id;
            $itemsTotal = 0;
            $projectItemsTotal = 0;
            foreach ($sale->items as $item) {
                $value = (float) $item->total;
                $itemsTotal += $value;
                $itemProjectId = $item->project_id ?: $sale->project_id;
                if ((int) $itemProjectId === (int) $project->id) {
                    $projectItemsTotal += $value;
                }
            }

            $ratio = $itemsTotal > 0 ? $projectItemsTotal / $itemsTotal : ($isMainProject ? 1 : 0);
            if ($ratio <= 0) {
                continue;
            }

            $stats['total_orders']++;
            $stats['total_revenue'] += (float) $sale->total * $ratio;
            $stats['total_cost'] += (float) $sale->cost * $ratio;
            $stats['profit'] += (float) $sale->margin * $ratio;
            $stats['total_debt'] += (float) $sale->debt_amount * $ratio;
        }

        $stats['profit_percent'] = $stats['total_revenue'] > 0 ? ($stats['profit'] / $stats['total_revenue']) * 100 : 0;

        return $stats;
    }

    public function show(Project $project)
    {
        $this->authorize('view', $project);

        $project->load([
            'customer', 'manager', 'secondaryManager', 'followers', 'vendor', 'collaborateCustomer',
            'initialProcessedBy', 'vendorQuoteVersions.creator',
            'notes.user', 'statusUpdates.user', 'sales.items'
        ]);

        $salesQuery = Sale::where(function ($q) use ($project) {
            $q->where('project_id', $project->id)
                ->orWhereHas('items', fn($iq) => $iq->where('project_id', $project->id));
        });

        $salesStats = $this->computeProjectSalesStats($project, (clone $salesQuery));

        $recentSales = (clone $salesQuery)
            ->with(['customer', 'items.product'])
            ->orderBy('date', 'desc')
            ->limit(10)
            ->get();

        $technicalTickets = $project->technicalTickets()
            ->with(['assignedTo', 'assignedEngineers', 'creator', 'customer'])
            ->get();

        $exportStats = [
            'total_exports' => $project->exports()->count(),
            'total_export_value' => $project->total_export_value,
        ];

        $recentExports = $project->exports()
            ->with(['warehouse', 'items.product'])
            ->orderBy('date', 'desc')
            ->limit(10)
            ->get();

        $activityLogs = \App\Models\ActivityLog::with('user.roles')
            ->where('subject_type', Project::class)
            ->where('subject_id', $project->id)
            ->orderBy('created_at', 'desc')
            ->get();

        $quotations = \App\Models\Quotation::where('project_id', $project->id)
            ->with(['customer', 'creator', 'currency'])
            ->orderBy('created_at', 'desc')
            ->get();

        $latestSaleForClosure = (clone $salesQuery)
            ->where('status', '!=', 'cancelled')
            ->latest('date')
            ->latest('id')
            ->with('items.product')
            ->first();

        $canCloseWon = ($project->intake_status === 'registered')
            || in_array($project->registration_status, ['registered', 'approved', 'update_status', 'vendor_quoted', 'vendor_processing', 'ordered', 'delivered', 'invoiced', 'closed_won'], true)
            || (\Illuminate\Support\Facades\Auth::check() && \Illuminate\Support\Facades\Auth::user()->hasAnyRole(['admin', 'super_admin', 'pm', 'po']));

        $salesUsers = User::orderBy('name')->get();

        return view('projects.show', compact('project', 'salesStats', 'recentSales', 'technicalTickets', 'quotations', 'exportStats', 'recentExports', 'activityLogs', 'latestSaleForClosure', 'canCloseWon', 'salesUsers'));
    }

    /**
     * Process Intake Decision (PO or PM Team action).
     */
    public function processIntake(Request $request, Project $project, NotificationService $notificationService)
    {
        $this->authorize('processIntake', $project);

        $validated = $request->validate([
            'intake_status' => ['required', 'in:registered,duplicate,incomplete'],
            'intake_note' => ['required_if:intake_status,incomplete', 'nullable', 'string'],
            'duplicate_sales_info' => ['required_if:intake_status,duplicate', 'nullable', 'string'],
            'duplicate_vendor_sales_info' => ['nullable', 'string'],
        ]);

        $status = $validated['intake_status'];
        $now = now();

        $updateData = [
            'intake_status' => $status,
            'initial_processed_at' => $now,
            'initial_processed_by' => Auth::id(),
            'intake_note' => $validated['intake_note'] ?? null,
            'duplicate_sales_info' => $validated['duplicate_sales_info'] ?? null,
            'duplicate_vendor_sales_info' => $validated['duplicate_vendor_sales_info'] ?? null,
        ];

        if ($status === 'registered') {
            // Lưu trạng thái trước tiếp nhận để PO/PM hoàn tác nếu bấm nhầm "Đã đăng ký"
            $updateData['return_undo_snapshot'] = $this->buildProjectReturnSnapshot($project);
            $updateData['vendor_submitted_at'] = $now;
            // 3 Working days SLA for Vendor response
            $updateData['vendor_due_at'] = Project::addWorkingDays($now, 3);
            
            if ($project->assigned_team === 'po_team') {
                // FTN: PO registers and done; transitions to update_status for Sales
                $updateData['registration_status'] = 'update_status';
            } else {
                // Non-FTN: waiting for PM to request vendor quote/BOM
                $updateData['registration_status'] = 'vendor_processing';
            }
        } elseif ($status === 'duplicate') {
            $updateData['registration_status'] = 'duplicate';
            $updateData['status'] = 'cancelled';
            $updateData['return_undo_snapshot'] = $this->buildProjectReturnSnapshot($project);
        } elseif ($status === 'incomplete') {
            $updateData['registration_status'] = 'incomplete';
            $updateData['return_undo_snapshot'] = $this->buildProjectReturnSnapshot($project);
        }

        $old = $project->getAttributes();
        $project->update($updateData);
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());
        $intakeLabel = ['registered' => 'Đã tiếp nhận / đăng ký với hãng', 'duplicate' => 'Dự án trùng', 'incomplete' => 'Cần bổ sung thông tin'][$status] ?? $status;
        $intakeNote = $validated['intake_note'] ?? ($validated['duplicate_sales_info'] ?? null);
        app(\App\Services\ActivityLogService::class)->log(
            'intake_result',
            $project,
            ['intake_status' => $status, 'note' => $intakeNote],
            "đã trả kết quả tiếp nhận: {$intakeLabel}" . ($intakeNote ? " – {$intakeNote}" : '')
        );

        $notificationService->notifyProjectIntakeOutcome($project, $status, $validated['intake_note'] ?? $validated['duplicate_sales_info']);

        $intakeMsg = match ($status) {
            'registered' => "Dự án [{$project->code}] {$project->name} đã được phê duyệt tiếp nhận và chuyển sang bước xử lý với Hãng.",
            'duplicate' => "Dự án [{$project->code}] {$project->name} bị báo trùng thông tin đăng ký.",
            'incomplete' => "Dự án [{$project->code}] {$project->name} cần bổ sung thêm thông tin: " . ($validated['intake_note'] ?? ''),
            default => "Dự án [{$project->code}] {$project->name} vừa được cập nhật trạng thái tiếp nhận: {$status}",
        };
        $project->notifyParticipants(
            'Cập nhật trạng thái tiếp nhận ĐKDA',
            $intakeMsg,
            'project_intake_' . $status,
            $status === 'duplicate' ? 'exclamation-triangle' : 'clipboard-check',
            $status === 'duplicate' ? 'red' : 'green',
            Auth::id()
        );

        return redirect()->route('projects.show', $project->id)
            ->with('success', 'Đã cập nhật trạng thái tiếp nhận dự án thành công.');
    }

    /**
     * Re-open intake or return project for Sales revision (Undo duplicate/reject or request edits)
     */
    /**
     * Sales phản hồi "không trùng" cho dự án bị báo trùng, kèm lý do -> PO/PM Team xem và mở lại tiếp nhận.
     */
    public function respondDuplicate(Request $request, Project $project)
    {
        $user = Auth::user();
        $isOwner = in_array($user->id, array_filter([$project->manager_id, $project->secondary_manager_id]), true);
        if (!$isOwner && !$user->hasAnyRole(['super_admin', 'admin', 'sales_manager'])) {
            abort(403, 'Chỉ Sales phụ trách dự án được phản hồi.');
        }
        if ($project->registration_status !== 'duplicate') {
            return back()->with('error', 'Dự án không ở trạng thái "Dự án trùng".');
        }

        $validated = $request->validate([
            'duplicate_response_note' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'duplicate_response_note.required' => 'Vui lòng ghi rõ lý do dự án không trùng.',
        ]);

        $old = $project->getAttributes();
        $project->update([
            'duplicate_response_note' => trim($validated['duplicate_response_note']),
            'duplicate_response_at' => now(),
            'duplicate_response_by' => $user->id,
            'return_undo_snapshot' => null,
        ]);
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());

        // Báo cho PO Team (FTN) / PM Team (Non-FTN) đang xử lý dự án
        $department = $project->assigned_team === 'po_team' ? ['PO', 'PO Team'] : ['PM', 'PM Team'];
        $roles = $project->assigned_team === 'po_team' ? ['super_admin', 'admin', 'director', 'purchase_manager'] : ['super_admin', 'admin', 'director', 'pm_staff'];
        $targetIds = \App\Models\User::where('status', 'active')->where('is_locked', false)
            ->where(fn ($q) => $q->whereIn('department', $department)->orWhereHas('roles', fn ($r) => $r->whereIn('slug', $roles)))
            ->where('id', '!=', $user->id)
            ->pluck('id');
        foreach ($targetIds as $targetId) {
            \App\Models\Notification::create([
                'user_id' => $targetId,
                'type' => 'project_duplicate_response',
                'title' => "Sales phản hồi dự án KHÔNG TRÙNG (#{$project->code})",
                'message' => "{$user->name} phản hồi dự án [{$project->code}] {$project->name} không trùng: \"{$project->duplicate_response_note}\". Vui lòng kiểm tra và mở lại tiếp nhận nếu hợp lệ.",
                'link' => route('projects.show', $project->id),
                'icon' => 'reply',
                'color' => 'orange',
            ]);
        }

        return back()->with('success', 'Đã gửi phản hồi "không trùng" cho PO/PM Team.');
    }

    private function buildProjectReturnSnapshot(Project $project): array
    {
        return [
            'intake_status' => $project->intake_status,
            'registration_status' => $project->registration_status,
            'status' => $project->status,
            'intake_note' => $project->intake_note,
            'initial_processed_at' => $project->initial_processed_at?->toIso8601String(),
            'initial_processed_by' => $project->initial_processed_by,
            'duplicate_sales_info' => $project->duplicate_sales_info,
            'duplicate_vendor_sales_info' => $project->duplicate_vendor_sales_info,
            'vendor_submitted_at' => $project->vendor_submitted_at?->toIso8601String(),
            'vendor_due_at' => $project->vendor_due_at?->toIso8601String(),
            'returned_by' => Auth::id(),
            'returned_at' => now()->toIso8601String(),
        ];
    }

    public function reopenIntake(Request $request, Project $project, NotificationService $notificationService)
    {
        $this->authorize('processIntake', $project);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $reason = $validated['reason'] ?? 'PO/PM Team đã hoàn trả / mở khóa để Sales điều chỉnh lại thông tin dự án.';

        // Đang ở Yêu cầu chỉnh sửa (đã có bản chụp): chỉ cập nhật lại ghi chú, giữ bản chụp cũ để vẫn hoàn tác được về trạng thái gốc
        $snapshot = ($project->intake_status === 'incomplete' && !empty($project->return_undo_snapshot))
            ? $project->return_undo_snapshot
            : $this->buildProjectReturnSnapshot($project);

        $updateData = [
            'intake_status' => 'incomplete',
            'registration_status' => 'incomplete',
            'status' => 'planning',
            'intake_note' => $reason,
            'initial_processed_at' => now(),
            'initial_processed_by' => Auth::id(),
            'duplicate_sales_info' => null,
            'duplicate_vendor_sales_info' => null,
            'return_undo_snapshot' => $snapshot,
        ];

        $old = $project->getAttributes();
        $project->update($updateData);
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());
        app(\App\Services\ActivityLogService::class)->log(
            'intake_reopened',
            $project,
            ['reason' => $reason],
            "đã mở lại tiếp nhận, hoàn trả cho Sales sửa và gửi đăng ký lại – {$reason}"
        );

        $notificationService->notifyProjectIntakeOutcome($project, 'incomplete', $reason);

        return redirect()->route('projects.show', $project->id)
            ->with('success', 'Đã hoàn trả dự án về trạng thái yêu cầu bổ sung thông tin. Sales có thể chỉnh sửa trực tiếp thông tin dự án.');
    }

    /**
     * Hoàn tác thao tác trả về Deal reg cho Sales (PUR-UNDO-001).
     */
    public function undoReturn(Request $request, Project $project)
    {
        $this->authorize('processIntake', $project);

        $snapshot = $project->return_undo_snapshot;
        if (!$project->canUndoReturn()) {
            return back()->with('error', $project->intake_status === 'registered'
                ? 'Không thể hoàn tác vì dự án đã được xử lý tiếp với Hãng (báo giá / hoàn tất ĐKDA).'
                : 'Không thể hoàn tác trả về vì Sales đã chỉnh sửa hoặc gửi lại dự án.');
        }

        $vendorDates = [];
        foreach (['vendor_submitted_at', 'vendor_due_at'] as $field) {
            // Bản chụp cũ chưa có 2 trường này: giữ nguyên giá trị hiện tại
            if (array_key_exists($field, $snapshot)) {
                $vendorDates[$field] = !empty($snapshot[$field]) ? \Carbon\Carbon::parse($snapshot[$field]) : null;
            }
        }

        $old = $project->getAttributes();
        $project->update($vendorDates + [
            'intake_status' => $snapshot['intake_status'] ?? 'pending',
            'registration_status' => $snapshot['registration_status'] ?? 'pending',
            'status' => $snapshot['status'] ?? 'planning',
            'intake_note' => $snapshot['intake_note'] ?? null,
            'initial_processed_at' => !empty($snapshot['initial_processed_at']) ? \Carbon\Carbon::parse($snapshot['initial_processed_at']) : null,
            'initial_processed_by' => $snapshot['initial_processed_by'] ?? null,
            'duplicate_sales_info' => $snapshot['duplicate_sales_info'] ?? null,
            'duplicate_vendor_sales_info' => $snapshot['duplicate_vendor_sales_info'] ?? null,
            'return_undo_snapshot' => null,
        ]);

        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());
        app(\App\Services\ActivityLogService::class)->log(
            'intake_return_undone',
            $project,
            [],
            'đã hoàn tác thao tác trả về dự án, khôi phục trạng thái trước khi trả'
        );

        $salesIds = array_values(array_unique(array_filter([
            $project->manager_id,
            $project->secondary_manager_id,
        ])));
        foreach ($salesIds as $salesId) {
            if ((int) $salesId === (int) Auth::id()) {
                continue;
            }
            \App\Models\Notification::create([
                'user_id' => $salesId,
                'type' => 'project_return_undone',
                'title' => "Đã thu hồi thao tác trả về dự án (#{$project->code})",
                'message' => Auth::user()->name . " đã thu hồi thao tác trả về dự án [{$project->code}] {$project->name} về trạng thái trước đó.",
                'link' => route('projects.show', $project->id),
                'icon' => 'fas fa-undo',
                'color' => 'blue',
            ]);
        }

        return redirect()->route('projects.show', $project->id)
            ->with('success', 'Đã hoàn tác trả về và khôi phục trạng thái trước đó của dự án.');
    }

    /**
     * Add Interactive Discussion Note (PM & Sales exchange).
     * If note is posted by PM/PO, automatically extends vendor SLA by +1 working day.
     */
    public function addNote(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'content' => ['required', 'string'],
            'attachments.*' => ['nullable', 'file', 'max:10240'],
        ]);

        $userRole = 'sales';
        if (Auth::user()->isPmTeam()) {
            $userRole = 'pm';
        } elseif (Auth::user()->department === 'PO' || Auth::user()->department === 'PO Team') {
            $userRole = 'po';
        }

        $attachments = [];
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('project_notes', 'public');
                $attachments[] = [
                    'name' => $file->getClientOriginalName(),
                    'path' => $path,
                ];
            }
        }

        $extendDays = 0;
        // PM note extends vendor SLA by +1 working day
        if ($userRole === 'pm' && $project->vendor_due_at) {
            $extendDays = 1;
            $project->update([
                'vendor_due_at' => Project::addWorkingDays($project->vendor_due_at, 1),
                'registration_status' => 'vendor_reminded',
            ]);
        }

        $note = $project->notes()->create([
            'user_id' => Auth::id(),
            'user_role' => $userRole,
            'content' => $validated['content'],
            'attachments' => $attachments,
            'sla_extended_days' => $extendDays,
        ]);

        $project->notifyParticipants(
            'Có trao đổi mới trong dự án',
            Auth::user()->name . " vừa đăng ghi chú / trao đổi trong dự án [{$project->code}] {$project->name}",
            'project_note_added',
            'comments',
            'indigo',
            Auth::id()
        );

        return redirect()->route('projects.show', $project->id)
            ->with('success', 'Đã gửi note thành công' . ($extendDays > 0 ? ' (Đã gia hạn SLA Hãng +1 ngày làm việc)' : '') . '.');
    }

    /**
     * Remind Vendor action (PM extends Vendor SLA by +3 working days)
     */
    public function remindVendor(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $request->validate([
            'remind_note' => ['nullable', 'string'],
        ]);

        $now = now();
        $currentDue = $project->vendor_due_at ? max($now, $project->vendor_due_at) : $now;
        $newDue = Project::addWorkingDays(Carbon::parse($currentDue), 3);

        $old = $project->getAttributes();
        $project->increment('vendor_reminder_count');
        $project->update([
            'vendor_due_at' => $newDue,
            'last_vendor_reminded_at' => $now,
            'registration_status' => 'vendor_reminded',
        ]);
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());

        if ($request->filled('remind_note')) {
            $project->notes()->create([
                'user_id' => Auth::id(),
                'user_role' => 'pm',
                'content' => "🔴 [Nhắc Hãng lần " . $project->vendor_reminder_count . "]: " . $request->remind_note,
                'sla_extended_days' => 3,
            ]);
        }

        $project->notifyParticipants(
            'Nhắc hạn phản hồi của Hãng',
            "Đã gửi nhắc Hãng và gia hạn SLA cho dự án [{$project->code}] {$project->name}",
            'project_vendor_reminded',
            'clock',
            'orange',
            Auth::id()
        );

        return redirect()->route('projects.show', $project->id)
            ->with('success', 'Đã ghi nhận nhắc Hãng và gia hạn thời hạn Hãng phản hồi thêm +3 ngày làm việc.');
    }

    /**
     * Submit Vendor Price Quote (PM action - Quotation Versioning v1, v2, v3...)
     */
    public function submitVendorQuote(Request $request, Project $project, NotificationService $notificationService)
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'vendor_deal_id' => ['nullable', 'string', 'max:100'],
            'quote_file.*' => ['nullable', 'file', 'mimes:xlsx,xls,pdf,doc,docx,jpg,png', 'max:10240'],
            'quote_note' => ['nullable', 'string'],
            'valid_until' => ['nullable', 'date'],
            'requote_reason' => ['nullable', 'string'],
        ]);

        $paths = [];
        if ($request->hasFile('quote_file')) {
            $files = $request->file('quote_file');
            if (!is_array($files)) {
                $files = [$files];
            }
            foreach ($files as $file) {
                $originalName = $file->getClientOriginalName();
                $safeName = time() . '_' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $originalName);
                $paths[] = $file->storeAs('vendor_quotes', $safeName, 'public');
            }
        }

        // Determine version number
        $lastVersion = $project->vendorQuoteVersions()->max('version_number') ?? 0;
        $newVersion = $lastVersion + 1;

        // Create Quote Version record (preserving past files without overwriting)
        $quoteVersion = $project->vendorQuoteVersions()->create([
            'version_number' => $newVersion,
            'vendor_deal_id' => $validated['vendor_deal_id'] ?? $project->vendor_deal_id,
            'quote_file' => $paths,
            'quote_note' => $validated['quote_note'] ?? null,
            'valid_until' => $validated['valid_until'] ?? null,
            'requote_reason' => $validated['requote_reason'] ?? null,
            'created_by' => Auth::id(),
        ]);

        // Update current project quote fields
        $old = $project->getAttributes();
        $project->update([
            'vendor_deal_id' => $quoteVersion->vendor_deal_id,
            'vendor_quote_file' => array_merge($project->vendor_quote_file ?? [], $paths),
            'vendor_quote_note' => $quoteVersion->quote_note,
            'vendor_quote_valid_until' => $quoteVersion->valid_until,
            'registration_status' => 'vendor_quoted',
        ]);
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());

        $notificationService->notifyProjectVendorQuoted($project);

        $project->notifyParticipants(
            'Dự án có Báo giá Hãng mới',
            "PM đã đính kèm / cập nhật Báo giá Hãng (v{$newVersion}) cho dự án [{$project->code}] {$project->name}",
            'project_vendor_quote',
            'file-invoice-dollar',
            'emerald',
            Auth::id()
        );

        return redirect()->route('projects.show', $project->id)
            ->with('success', "Đã gửi Báo giá Hãng cho Sales thành công (Phiên bản v{$newVersion}).");
    }

    /**
     * Delete a single file from a Vendor Quote version
     */
    public function deleteVendorQuoteFile(Request $request, Project $project, ProjectVendorQuote $quote)
    {
        $this->authorize('update', $project);

        $request->validate([
            'file_path' => ['required', 'string'],
        ]);

        $filePath = $request->input('file_path');
        $files = $quote->quote_file ?? [];

        if (is_array($files) && in_array($filePath, $files)) {
            // Remove file from disk
            if (Storage::disk('public')->exists($filePath)) {
                Storage::disk('public')->delete($filePath);
            }

            // Update quote version files
            $updatedFiles = array_values(array_filter($files, fn($f) => $f !== $filePath));
            $quote->update(['quote_file' => $updatedFiles]);

            // Also update project's vendor_quote_file array
            $projectFiles = $project->vendor_quote_file ?? [];
            if (is_array($projectFiles)) {
                $updatedProjectFiles = array_values(array_filter($projectFiles, fn($f) => $f !== $filePath));
                $project->update(['vendor_quote_file' => $updatedProjectFiles]);
            }

            app(\App\Services\ActivityLogService::class)->logUpdated(
                $project,
                ['vendor_quote_file' => $filePath],
                ['vendor_quote_file' => 'deleted']
            );

            return back()->with('success', 'Đã xóa file báo giá đính kèm thành công.');
        }

        return back()->with('error', 'Không tìm thấy file cần xóa trong phiên bản báo giá này.');
    }

    /**
     * Delete an entire Vendor Quote version
     */
    public function deleteVendorQuoteVersion(Project $project, ProjectVendorQuote $quote)
    {
        $this->authorize('update', $project);

        $versionNumber = $quote->version_number;
        $files = $quote->quote_file ?? [];

        // Delete all files in this version from disk
        if (is_array($files)) {
            foreach ($files as $file) {
                if (Storage::disk('public')->exists($file)) {
                    Storage::disk('public')->delete($file);
                }
            }

            // Clean from project vendor_quote_file
            $projectFiles = $project->vendor_quote_file ?? [];
            if (is_array($projectFiles)) {
                $updatedProjectFiles = array_values(array_filter($projectFiles, fn($f) => !in_array($f, $files)));
                $project->update(['vendor_quote_file' => $updatedProjectFiles]);
            }
        }

        $quote->delete();

        // Check remaining quote versions
        $latestQuote = $project->vendorQuoteVersions()->orderBy('version_number', 'desc')->first();
        if ($latestQuote) {
            $project->update([
                'vendor_deal_id' => $latestQuote->vendor_deal_id,
                'vendor_quote_note' => $latestQuote->quote_note,
                'vendor_quote_valid_until' => $latestQuote->valid_until,
            ]);
        } else {
            // No quote versions remaining -> revert quote fields
            $revertData = [
                'vendor_deal_id' => null,
                'vendor_quote_file' => [],
                'vendor_quote_note' => null,
                'vendor_quote_valid_until' => null,
            ];
            // If status is vendor_quoted, revert back to vendor_processing
            if ($project->registration_status === 'vendor_quoted') {
                $revertData['registration_status'] = 'vendor_processing';
            }
            $project->update($revertData);
        }

        return back()->with('success', "Đã xóa toàn bộ phiên bản báo giá v{$versionNumber} thành công.");
    }

    /**
     * Complete Registration Workflow (PM Action -> Transition to Update Status mode)
     */
    public function completeRegistration(Project $project)
    {
        $this->authorize('update', $project);

        $old = $project->getAttributes();
        $completePayload = [
            'registration_status' => 'update_status',
        ];
        if (!$project->last_sales_updated_at && !$project->first_vendor_quote_at) {
            $completePayload['last_sales_updated_at'] = now();
        }
        $project->update($completePayload);
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());

        $project->notifyParticipants(
            'Hoàn tất ĐKDA - Chuyển sang Cập nhật tiến độ',
            "Dự án [{$project->code}] {$project->name} đã hoàn tất đăng ký và chuyển sang giai đoạn Cập nhật tiến độ hàng tháng",
            'project_registration_completed',
            'check-double',
            'teal',
            Auth::id()
        );

        return redirect()->route('projects.show', $project->id)
            ->with('success', 'Đã hoàn tất quy trình Đăng ký dự án. Dự án chuyển sang giai đoạn Cập nhật tiến độ hàng tháng (Update Status).');
    }

    /**
     * Monthly Project Status Update (Sales Action)
     */
    /**
     * Nối một dòng Next step mới vào cuối lịch sử (giữ nguyên các dòng cũ) và ghi nhận thời điểm cập nhật Next step,
     * để dự án không còn bị nhắc update. Không đụng last_sales_updated_at (mốc nhắc Forecast cuối tháng).
     */
    private function nextStepAppendPayload(Project $project, string $text): array
    {
        $entry = now()->format('Y-m-d H:i') . ' - ' . (Auth::user()->name ?? 'Sales') . ': ' . trim(preg_replace("/\R/u", "\n", $text));
        $existing = trim((string) $project->next_step);

        return [
            'next_step' => $existing === '' ? $entry : $existing . "\n" . $entry,
            'last_next_step_updated_at' => now(),
            'last_sales_reminded_at' => null,
            'missed_update_count' => 0,
        ];
    }

    /** Đánh dấu đã đọc các thông báo nhắc Sales cập nhật dự án (NotificationService::notifyProjectSalesUpdateRequested). */
    private function clearProjectUpdateReminder(Project $project): void
    {
        \App\Models\Notification::where('type', 'project_update_requested')
            ->where('is_read', false)
            ->where('link', 'like', '%/projects/' . $project->id)
            ->update(['is_read' => true]);
    }

    public function updateProjectStatus(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'forecast_stage' => ['required', 'in:pipeline,commit,best_case,close_deal'],
            'support_request_type' => ['nullable', 'string'],
            'support_request_note' => ['nullable', 'string'],
            'next_step' => ['nullable', 'string'],
        ]);

        $now = now();

        // Record update entry
        $project->statusUpdates()->create([
            'user_id' => Auth::id(),
            'forecast_stage' => $validated['forecast_stage'],
            'support_request_type' => $validated['support_request_type'] ?? null,
            'support_request_note' => $validated['support_request_note'] ?? null,
        ]);

        $updateData = [
            'forecast_stage' => $validated['forecast_stage'],
            'support_request_type' => $validated['support_request_type'] ?? null,
            'support_request_note' => $validated['support_request_note'] ?? null,
            'last_sales_updated_at' => $now,
            'last_sales_reminded_at' => null,
            'missed_update_count' => 0, // Reset missed count
        ];
        if (trim((string) ($validated['next_step'] ?? '')) !== '') {
            $updateData += $this->nextStepAppendPayload($project, $validated['next_step']);
        }

        if ($validated['forecast_stage'] === 'close_deal') {
            // Handled via closeProject modal if closing
        } elseif ($validated['support_request_type'] === 'request_update_price') {
            // Non-FTN re-quote request: starts 3 working days SLA for PM
            $updateData['vendor_due_at'] = Project::addWorkingDays($now, 3);
            $updateData['registration_status'] = 'vendor_processing';
        }

        $old = $project->getAttributes();
        $project->update($updateData);
        $this->clearProjectUpdateReminder($project);
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());

        $project->notifyParticipants(
            'Tiến độ dự án được cập nhật',
            Auth::user()->name . " vừa cập nhật tiến độ dự án [{$project->code}] {$project->name}: " . ($validated['forecast_stage'] ?? ''),
            'project_status_updated',
            'sync-alt',
            'cyan',
            Auth::id()
        );

        return redirect()->route('projects.show', $project->id)
            ->with('success', 'Đã cập nhật tiến độ dự án định kỳ thành công.');
    }

    /**
     * Close Project Action
     */
    public function closeProject(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'close_status' => ['required', 'in:closed_won,closed_lost,cancelled,on_hold'],
            'close_reason' => ['required_if:close_status,closed_lost,cancelled', 'nullable', 'string'],
            'close_note' => ['nullable', 'string'],
            'source_mode' => ['nullable', 'in:sync_sale,manual'],
            'sale_id' => ['nullable', 'exists:sales,id'],
            'sync_bom' => ['nullable', 'boolean'],
            'po_code' => ['nullable', 'string', 'max:100'],
            'order_value' => ['nullable', 'numeric', 'min:0'],
            'order_date' => ['nullable', 'date'],
        ]);

        $closeStatus = $validated['close_status'];
        $updateData = [
            'registration_status' => $closeStatus,
            'status' => $closeStatus === 'closed_won' ? 'completed' : ($closeStatus === 'on_hold' ? 'on_hold' : 'cancelled'),
            'intake_status' => in_array($closeStatus, ['closed_won', 'closed_lost', 'cancelled'])
                ? ($project->intake_status === 'pending' ? 'registered' : $project->intake_status)
                : $project->intake_status,
            'close_reason' => $validated['close_reason'] ?? null,
            'close_note' => $validated['close_note'] ?? null,
        ];

        if (in_array($closeStatus, ['closed_won', 'closed_lost', 'cancelled']) && $project->intake_status === 'pending') {
            if (!$project->initial_processed_at) {
                $updateData['initial_processed_at'] = now();
            }
            if (!$project->initial_processed_by) {
                $updateData['initial_processed_by'] = Auth::id();
            }
        }

        if ($closeStatus === 'closed_won') {
            $isApprovedByTeam = ($project->intake_status === 'registered') || in_array($project->registration_status, ['registered', 'approved', 'update_status', 'vendor_quoted', 'vendor_processing', 'ordered', 'delivered', 'invoiced', 'closed_won'], true);
            $canBypass = Auth::user()->hasAnyRole(['admin', 'super_admin', 'pm', 'po']);
            if (!$isApprovedByTeam && !$canBypass) {
                return back()->withInput()->withErrors([
                    'close_status' => 'Không thể chuyển sang Close Won: Dự án chưa được ' . ($project->assigned_team === 'po_team' ? 'PO Team (FTN)' : 'PM Team (Non-FTN)') . ' tiếp nhận và duyệt ĐKDA.',
                ]);
            }

            $sourceMode = $validated['source_mode'] ?? ($request->filled('sale_id') ? 'sync_sale' : 'manual');
            $selectedSale = null;

            if ($sourceMode === 'sync_sale') {
                if ($request->filled('sale_id')) {
                    $selectedSale = Sale::with('items.product')->find($validated['sale_id']);
                } else {
                    $selectedSale = Sale::where(function ($q) use ($project) {
                            $q->where('project_id', $project->id)
                              ->orWhereHas('items', fn($iq) => $iq->where('project_id', $project->id));
                        })
                        ->where('status', '!=', 'cancelled')
                        ->latest('date')
                        ->latest('id')
                        ->with('items.product')
                        ->first();
                }

                if ($selectedSale) {
                    $updateData['po_code'] = $selectedSale->code;
                    $updateData['order_value'] = $selectedSale->total;
                    $updateData['order_date'] = $selectedSale->date ? $selectedSale->date->format('Y-m-d') : now()->format('Y-m-d');

                    // Đồng bộ danh mục BOM & Đơn giá bán thực tế nếu được kích hoạt
                    if ($request->boolean('sync_bom', true) && $selectedSale->items->isNotEmpty()) {
                        $bomLines = ["STT\tMã SP (P/N)\tTên hàng hóa / Mô tả\tSố lượng\tĐơn giá\tThành tiền"];
                        foreach ($selectedSale->items as $idx => $item) {
                            $pn = $item->product ? $item->product->code : ($item->sku ?? '');
                            $name = $item->product ? $item->product->name : ($item->item_name ?? '');
                            $qty = (float) $item->quantity;
                            $price = number_format((float)$item->price, 0, ',', '.');
                            $lineTotal = number_format((float)$item->total, 0, ',', '.');
                            $bomLines[] = ($idx + 1) . "\t" . $pn . "\t" . $name . "\t" . $qty . "\t" . $price . "\t" . $lineTotal;
                        }
                        $updateData['bom_data'] = implode("\n", $bomLines);
                    }
                } else {
                    // Fallback to manual inputs if no sale order exists
                    $updateData['po_code'] = $validated['po_code'] ?? null;
                    $updateData['order_value'] = $validated['order_value'] ?? null;
                    $updateData['order_date'] = $validated['order_date'] ?? null;
                }
            } else {
                // Nhập thủ công (trường hợp gộp nhiều hãng / nhiều đơn dự án đăng ký)
                $updateData['po_code'] = $validated['po_code'] ?? null;
                $updateData['order_value'] = $validated['order_value'] ?? null;
                $updateData['order_date'] = $validated['order_date'] ?? null;
            }

            if (!$updateData['po_code'] || $updateData['order_value'] === null || !$updateData['order_date']) {
                return back()->withInput()->withErrors([
                    'po_code' => 'Vui lòng cung cấp số đơn đặt hàng (PO Code), giá trị và ngày đặt hàng.',
                ]);
            }
        }

        $old = $project->getAttributes();
        $project->update($updateData);
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());

        $project->notifyParticipants(
            'Dự án đã đóng deal',
            Auth::user()->name . " đã cập nhật đóng dự án [{$project->code}] {$project->name} với kết quả: {$closeStatus}",
            'project_closed',
            'flag-checkered',
            'purple',
            Auth::id()
        );

        return redirect()->back()
            ->with('success', 'Đã cập nhật đóng dự án và đồng bộ dữ liệu thành công.');
    }

    /**
     * Chuyển dự án sang Hết hạn (Expired) / Hãng từ chối (Reject) thủ công, dùng cho cả FTN và Non-FTN
     */
    public function markVendorOutcome(Request $request, Project $project)
    {
        $this->authorize('markVendorOutcome', $project);

        $validated = $request->validate([
            'vendor_outcome' => ['required', 'in:expired,vendor_rejected'],
            'vendor_outcome_reason' => ['required', 'string', 'max:1000'],
        ], [
            'vendor_outcome.required' => 'Vui lòng chọn Hết hạn hoặc Hãng từ chối.',
            'vendor_outcome.in' => 'Kết quả không hợp lệ, vui lòng chọn Hết hạn hoặc Hãng từ chối.',
            'vendor_outcome_reason.required' => 'Vui lòng nhập lý do.',
            'vendor_outcome_reason.max' => 'Lý do không được quá 1000 ký tự.',
        ]);

        if (!$project->canMarkVendorOutcome()) {
            return redirect()->route('projects.show', $project->id)
                ->with('error', 'Dự án chưa được tiếp nhận hoặc đã kết thúc nên không thể chuyển sang Hết hạn / Hãng từ chối.');
        }

        $old = $project->getAttributes();
        $project->update([
            'registration_status' => $validated['vendor_outcome'],
            'close_reason' => null,
            'close_note' => $validated['vendor_outcome_reason'],
        ]);
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());

        $isExpired = $validated['vendor_outcome'] === 'expired';
        $label = $isExpired ? 'Hết hạn (Expired)' : 'Hãng từ chối ĐKDA';
        $project->notifyParticipants(
            $isExpired ? 'Dự án đã hết hạn' : 'Hãng từ chối dự án',
            Auth::user()->name . " đã chuyển dự án [{$project->code}] {$project->name} sang {$label}. Lý do: {$validated['vendor_outcome_reason']}",
            'project_vendor_outcome',
            $isExpired ? 'history' : 'ban',
            $isExpired ? 'orange' : 'red',
            Auth::id()
        );

        return redirect()->route('projects.show', $project->id)
            ->with('success', "Đã chuyển dự án sang {$label}.");
    }

    /**
     * Restore Expired, Vendor Rejected or Cancelled Project (PM or Manager action)
     */
    public function restoreProject(Request $request, Project $project)
    {
        $isVendorOutcome = in_array($project->registration_status, ['expired', 'vendor_rejected'], true);
        $this->authorize($isVendorOutcome ? 'markVendorOutcome' : 'update', $project);

        // Khôi phục dự án Hết hạn phải kèm Expired date mới (ngày hãng gia hạn), nếu không dự án vẫn quá hạn
        $validated = $request->validate([
            'new_expiry_date' => [$project->registration_status === 'expired' ? 'required' : 'nullable', 'date', 'after:today'],
        ], [
            'new_expiry_date.required' => 'Vui lòng nhập Expired date mới (ngày hãng gia hạn) để khôi phục dự án hết hạn.',
            'new_expiry_date.after' => 'Expired date mới phải sau ngày hôm nay.',
            'new_expiry_date.date' => 'Expired date mới không hợp lệ.',
        ]);
        $newExpiry = !empty($validated['new_expiry_date']) ? \Carbon\Carbon::parse($validated['new_expiry_date']) : null;

        $updateData = [
            'registration_status' => 'update_status',
            'status' => 'in_progress',
            'close_reason' => null,
            'close_note' => null,
            'missed_update_count' => 0,
            'last_sales_updated_at' => now(),
        ];
        if ($newExpiry) {
            // FTN lấy Expired date theo hãng; Non-FTN theo ngày dự kiến kết thúc
            $updateData[$project->isFtnProject() ? 'vendor_quote_valid_until' : 'end_date'] = $newExpiry->toDateString();
        }
        if ($isVendorOutcome && $project->isFtnProject()) {
            // Bỏ tình trạng "[Expired] ..." / "[Reject] ..." lấy từ file FTN
            $updateData['ftn_status'] = $newExpiry ? 'Đã gia hạn đến ' . $newExpiry->format('d/m/Y') : null;
        }

        $old = $project->getAttributes();
        $project->update($updateData);
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());

        if ($isVendorOutcome) {
            $project->notifyParticipants(
                'Dự án được khôi phục',
                Auth::user()->name . " đã khôi phục dự án [{$project->code}] {$project->name}"
                    . ($newExpiry ? ', Expired date mới: ' . $newExpiry->format('d/m/Y') : '') . '.',
                'project_restored',
                'undo',
                'purple',
                Auth::id()
            );
        }

        return redirect()->route('projects.show', $project->id)
            ->with('success', 'Đã khôi phục dự án hoạt động trở lại' . ($newExpiry ? ', Expired date mới: ' . $newExpiry->format('d/m/Y') : '') . '.');
    }



    /**
     * Export single Project detail to Vertical Excel format for Vendor submission
     */
    public function exportVendorExcel(Project $project)
    {
        $this->authorize('view', $project);

        $project->loadMissing(['collaborateCustomer', 'vendor', 'manager', 'customer']);

        $bomParser = app(\App\Services\BomParserService::class);
        $bomItems = [];

        // Parse from bom_data if available
        if (!empty($project->bom_data)) {
            $bomItems = $bomParser->parse($project->bom_data, $project->id);
        }

        // If items are empty and bom_file exists, try parsing the file
        if (empty($bomItems) && !empty($project->bom_file)) {
            $files = is_array($project->bom_file) ? $project->bom_file : [$project->bom_file];
            foreach ($files as $file) {
                if ($file && Storage::exists($file)) {
                    $fullPath = Storage::path($file);
                    $fileObj = new \Illuminate\Http\File($fullPath);
                    $bomItems = $bomParser->parseSpreadsheetFile($fileObj, $project->id);
                    if (!empty($bomItems)) break;
                }
            }
        }

        $filename = 'Form_Gui_Hang_' . $project->code . '_' . ($project->vendor?->code ?? 'Vendor') . '_' . date('Ymd') . '.xlsx';
        return Excel::download(new \App\Exports\ProjectVendorVerticalExport($project, $bomItems), $filename);
    }

    /**
     * Show the form for editing the specified project.
     */
    public function edit(Project $project)
    {
        $this->authorize('update', $project);

        if ($project->registration_status === 'duplicate' && !Auth::user()->hasAnyRole(['admin', 'super_admin', 'pm', 'po'])) {
            return redirect()->route('projects.show', $project->id)
                ->with('error', 'Dự án đã bị xác định trùng lặp với dự án khác và bị khóa chỉnh sửa. Vui lòng liên hệ PM/PO Team để mở lại tiếp nhận / hoàn trả để sửa.');
        }

        $canDirectEdit = (in_array($project->registration_status, ['submitted', 'incomplete', 'pending']) && $project->status !== 'cancelled')
            || $project->intake_status === 'incomplete'
            || Auth::user()->hasAnyRole(['admin', 'super_admin', 'pm', 'po']);
        if (!$canDirectEdit) {
            return redirect()->route('projects.show', $project->id)
                ->with('error', 'Dự án đã được duyệt/đăng ký hoặc đã đóng nên không thể chỉnh sửa nội dung trực tiếp. Nếu muốn điều chỉnh thông tin dự án, vui lòng sử dụng tính năng Nhân bản (Duplicate) để tạo đăng ký dự án mới.');
        }

        if (in_array($project->registration_status, ['vendor_rejected', 'closed_won', 'closed_lost', 'cancelled', 'expired'], true) && !Auth::user()->hasAnyRole(['admin', 'super_admin', 'pm', 'po'])) {
            return redirect()->route('projects.show', $project->id)
                ->with('error', 'Dự án đã kết thúc hoặc bị từ chối nên không thể chỉnh sửa. Vui lòng tạo/nhân bản ĐKDA mới nếu cần điều chỉnh.');
        }

        $selectedCustomerId = old('collaborate_customer_id') ?? $project->collaborate_customer_id;
        $customers = $selectedCustomerId 
            ? Customer::where('id', $selectedCustomerId)->get() 
            : collect();

        $managers = User::orderBy('name')->get();
        $suppliers = Supplier::orderBy('name')->get();
        $industries = self::INDUSTRIES;
        $project->load(['followers']);

        return view('projects.edit', compact('project', 'customers', 'managers', 'suppliers', 'industries'));
    }

    /**
     * Update the specified project.
     */
    public function update(Request $request, Project $project, NotificationService $notificationService)
    {
        $this->authorize('update', $project);

        if ($project->registration_status === 'duplicate' && !Auth::user()->hasAnyRole(['admin', 'super_admin', 'pm', 'po'])) {
            return redirect()->route('projects.show', $project->id)
                ->with('error', 'Dự án đã bị xác định trùng lặp với dự án khác và bị khóa chỉnh sửa. Vui lòng liên hệ PM/PO Team để mở lại tiếp nhận / hoàn trả để sửa.');
        }

        $canDirectEdit = (in_array($project->registration_status, ['submitted', 'incomplete', 'pending']) && $project->status !== 'cancelled')
            || $project->intake_status === 'incomplete'
            || Auth::user()->hasAnyRole(['admin', 'super_admin', 'pm', 'po']);
        if (!$canDirectEdit) {
            return redirect()->route('projects.show', $project->id)
                ->with('error', 'Dự án đã được duyệt/đăng ký hoặc đã đóng nên không thể chỉnh sửa nội dung trực tiếp. Nếu muốn điều chỉnh thông tin dự án, vui lòng sử dụng tính năng Nhân bản (Duplicate) để tạo đăng ký dự án mới.');
        }

        if (in_array($project->registration_status, ['vendor_rejected', 'closed_won', 'closed_lost', 'cancelled', 'expired'], true) && !Auth::user()->hasAnyRole(['admin', 'super_admin', 'pm', 'po'])) {
            return redirect()->route('projects.show', $project->id)
                ->with('error', 'Dự án đã kết thúc hoặc bị từ chối nên không thể cập nhật. Vui lòng tạo/nhân bản ĐKDA mới nếu cần điều chỉnh.');
        }

        $old = $project->getAttributes();
        $this->normalizeNetToFtn($request);

        $collabRequired = $request->input('collaborate_type') === 'partner' ? 'required' : 'nullable';

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('projects')->ignore($project->id)],
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'address' => ['required', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'in:planning,in_progress,completed,cancelled,on_hold'],
            'manager_id' => ['nullable', 'exists:users,id'],
            'secondary_manager_id' => ['nullable', 'exists:users,id', 'different:manager_id'],
            'follower_ids' => ['nullable', 'array'],
            'follower_ids.*' => ['exists:users,id'],
            'note' => ['nullable', 'string'],
            // Distributor
            'vendor_id' => ['required', 'exists:suppliers,id'],
            'distributor_am' => ['required', 'string', 'max:255'],
            // End-User
            'eu_name_vi' => ['required', 'string', 'max:500'],
            'eu_name_en' => ['required', 'string', 'max:500'],
            'eu_name_abbr' => ['nullable', 'string', 'max:100'],
            'eu_tax_code' => ['required', 'string', 'max:100'],
            'eu_province' => ['required', 'string', 'max:100'],
            'eu_industry' => ['nullable', 'string'],
            'eu_industry_other' => ['required_if:eu_industry,other', 'nullable', 'string', 'max:255'],
            // Collaboration
            'collaborate_type' => ['required', 'in:partner,end_user'],
            'collaborate_customer_id' => ['nullable', 'exists:customers,id'],
            'collaborate_company' => [$collabRequired, 'string', 'max:500'],
            'collaborate_tax_code' => [$collabRequired, 'string', 'max:100'],
            'collaborate_pic_name' => [$collabRequired, 'string', 'max:255'],
            'collaborate_pic_title' => [$collabRequired, 'string', 'max:255'],
            'collaborate_pic_phone' => [$collabRequired, 'string', 'max:50'],
            'collaborate_pic_email' => [$collabRequired, 'string', 'email', 'max:255'],
            'end_date' => ['required', 'date'],
            'vendor_quote_valid_until' => ['nullable', 'date'],
            'bom_file' => ['nullable', 'array'],
            'bom_file.*' => ['file', 'mimes:xlsx,xls,pdf,doc,docx', 'max:10240'],
            'keep_bom_files' => ['nullable', 'array'],
            'bom_data' => ['nullable', 'string'],
            'net_to_tech_horizon' => ['nullable', 'numeric', 'min:0'],
            'stage' => ['nullable', 'string', 'max:50'],
            'forecast_stage' => ['required', 'in:pipeline,commit,best_case,close_deal'],
            'next_step' => ['nullable', 'string'],
            'deal_type' => ['nullable', 'string', 'max:50'],
            'sn_numbers' => ['required_if:deal_type,trade_up', 'nullable', 'string'],
            'special_request_type' => ['nullable', 'string'],
            'special_request_note' => ['nullable', 'string'],
        ], [], $this->validationAttributes());

        // Validate Net to FTN for Fortinet / PO Team projects
        $supplier = Supplier::find($validated['vendor_id']);
        $isFTN = ($supplier && (stripos($supplier->name, 'Fortinet') !== false || stripos($supplier->code, 'FTN') !== false || ($project->assigned_team ?? '') === 'po_team'));
        if ($isFTN && (empty($validated['net_to_tech_horizon']) || $validated['net_to_tech_horizon'] <= 0)) {
            return back()->withInput()->withErrors(['net_to_tech_horizon' => 'Dự án Fortinet (FTN) bắt buộc phải nhập Net to FTN.']);
        }

        // Validate BOM
        $keepFiles = $request->input('keep_bom_files', []);
        $hasBom = !empty(trim($validated['bom_data'] ?? '')) || $request->hasFile('bom_file') || !empty($keepFiles);
        if (!$hasBom) {
            return back()->withInput()->withErrors(['bom_data' => 'Bắt buộc phải nhập Danh mục BOM hoặc đính kèm File BOM.']);
        }

        if ($project->deal_type && $validated['deal_type'] !== $project->deal_type
            && Sale::where('project_id', $project->id)->exists()) {
            return back()->withInput()->withErrors([
                'deal_type' => 'Không thể đổi New buy/Trade up sau khi ĐKDA đã được dùng tạo đơn hàng. Vui lòng tạo ĐKDA mới.',
            ]);
        }

        $validated['status'] = $validated['status'] ?? $project->status ?? 'planning';

        $validated['name_en'] = $validated['name_en'] ?? $validated['name'];

        if (isset($validated['eu_tax_code'])) {
            $validated['eu_tax_code'] = $this->cleanTaxCode($validated['eu_tax_code']);
        }

        if (($validated['eu_industry'] ?? null) === 'other') {
            $validated['eu_industry'] = $request->input('eu_industry_other');
        } elseif (!empty($validated['eu_industry'])) {
            if (!array_key_exists($validated['eu_industry'], self::INDUSTRIES)) {
                return back()->withInput()->withErrors(['eu_industry' => 'Ngành nghề không hợp lệ.']);
            }
        }

        $validated['customer_name'] = $validated['eu_name_vi'];
        // Làm cùng EU: thông tin EU lưu ở danh sách End User, không gắn vào Khách hàng (Partner)
        if ($validated['collaborate_type'] === 'end_user') {
            $validated['collaborate_company'] = $validated['eu_name_vi'];
            $validated['collaborate_tax_code'] = $validated['eu_tax_code'];
            $validated['collaborate_customer_id'] = null;
        }
        $validated['end_date'] = Carbon::parse($validated['end_date'])->format('Y-m-d');
        $startDate = Carbon::parse($project->start_date ?? now());
        $validated['estimated_close_months'] = (int) max(1, round($startDate->diffInMonths(Carbon::parse($validated['end_date']))));

        // Validation ĐKDA 4: Net to FTN bắt buộc với dự án FTN
        $supplier = Supplier::find($validated['vendor_id']);
        $assignedTeam = $supplier ? $supplier->assigned_team : ($project->assigned_team ?? 'pm_team');
        $isFtn = ($assignedTeam === 'po_team') || ($supplier && stripos($supplier->name, 'Fortinet') !== false);

        // Đồng bộ Expired date (vendor_quote_valid_until) khi sửa trực tiếp hoặc khi gia hạn end_date mới hơn Expired date cũ
        $newEndDateCarbon = Carbon::parse($validated['end_date']);
        $explicitExpiry = !empty($validated['vendor_quote_valid_until'])
            ? Carbon::parse($validated['vendor_quote_valid_until'])->format('Y-m-d')
            : null;
        $oldExpiry = $project->vendor_quote_valid_until?->format('Y-m-d');
        if ($explicitExpiry !== null && $explicitExpiry !== $oldExpiry) {
            $validated['vendor_quote_valid_until'] = $explicitExpiry;
        } elseif (($isFtn || $project->isFtnProject()) && $project->vendor_quote_valid_until && $newEndDateCarbon->gt($project->vendor_quote_valid_until)) {
            // Cùng cách nhận diện FTN với cảnh báo hết hạn (Project::expiry_date): team PO, hãng tên Fortinet hoặc mã FTN
            $validated['vendor_quote_valid_until'] = $validated['end_date'];
        } else {
            unset($validated['vendor_quote_valid_until']);
        }

        if ($isFtn && (!$request->filled('net_to_tech_horizon') || (float)$request->input('net_to_tech_horizon') <= 0)) {
            return back()->withInput()->withErrors([
                'net_to_tech_horizon' => 'Dự án Fortinet (FTN) bắt buộc phải nhập giá trị Net to FTN hợp lệ (> 0).',
            ]);
        }

        // File keeping logic
        $currentFiles = is_array($project->bom_file) ? $project->bom_file : [];
        $keepFiles = $request->input('keep_bom_files', []);

        // Validation ĐKDA 9: BOM dự án bắt buộc có
        $hasBomFiles = $request->hasFile('bom_file') || !empty($keepFiles);
        $hasBomData = !empty(trim($request->input('bom_data', '')));
        if (!$hasBomData && !$hasBomFiles) {
            return back()->withInput()->withErrors([
                'bom_data' => 'Đăng ký dự án bắt buộc phải có danh mục thiết bị (BOM) hoặc file đính kèm.',
            ]);
        }

        $deletedFiles = array_diff($currentFiles, $keepFiles);
        foreach ($deletedFiles as $deletedFile) {
            Storage::disk('public')->delete($deletedFile);
        }

        $newFiles = [];
        if ($request->hasFile('bom_file')) {
            $files = $request->file('bom_file');
            if (!is_array($files)) {
                $files = [$files];
            }
            foreach ($files as $file) {
                $originalName = $file->getClientOriginalName();
                $safeName = time() . '_' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $originalName);
                $newFiles[] = $file->storeAs('bom', $safeName, 'public');
            }
        }
        $validated['bom_file'] = array_merge($keepFiles, $newFiles);

        $resubmit = false;
        if ($project->registration_status === 'incomplete' || $project->intake_status === 'incomplete' || $project->registration_status === 'pending' || $project->registration_status === 'duplicate') {
            $validated['intake_status'] = 'pending';
            $validated['registration_status'] = 'submitted';
            $validated['status'] = 'planning';
            $validated['initial_sla_due_at'] = Project::addWorkingHours(now(), 4);
            // Mốc gửi đăng ký mới nhất: dự án gửi lại sẽ nổi lên đầu danh sách của PO/PM Team
            $validated['submitted_at'] = now();
            $validated['initial_processed_at'] = null;
            $validated['initial_processed_by'] = null;
            $resubmit = true;
        }

        // Người theo dõi (không có quyền updateSecondaryPic) không được thay đổi người phụ trách chính hoặc người phụ trách thứ 2
        if (!Auth::user()->can('updateSecondaryPic', $project)) {
            unset($validated['secondary_manager_id'], $validated['manager_id'], $validated['distributor_am']);
        }

        // Next step History chỉ được thêm dòng mới, không ghi đè lịch sử; thêm Next step = Sales đã cập nhật dự án
        $newNextStep = trim((string) ($validated['next_step'] ?? ''));
        unset($validated['next_step']);
        if ($newNextStep !== '') {
            $validated = array_merge($validated, $this->nextStepAppendPayload($project, $newNextStep));
        }

        $validated['return_undo_snapshot'] = null;
        $project->update($validated);
        if ($newNextStep !== '') {
            $this->clearProjectUpdateReminder($project);
        }
        $project->findOrCreateCustomerFromProject();
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());

        if (!empty($validated['secondary_manager_id']) && (int)$validated['secondary_manager_id'] !== (int)($old['secondary_manager_id'] ?? null) && (int)$validated['secondary_manager_id'] !== Auth::id()) {
            \App\Models\Notification::create([
                'user_id' => $validated['secondary_manager_id'],
                'type' => 'project_assigned_secondary',
                'title' => 'Bạn được chỉ định làm P.I.C phụ dự án',
                'message' => "Bạn vừa được phân công làm người phụ trách thứ 2 (P.I.C phụ) cho dự án [{$project->code}] {$project->name}",
                'link' => route('projects.show', $project->id),
                'icon' => 'user-plus',
                'color' => 'blue',
                'data' => [
                    'project_id' => $project->id,
                    'project_code' => $project->code,
                ],
            ]);
        }

        $oldSecondaryId = (int)($old['secondary_manager_id'] ?? 0);
        $newSecondaryId = (int)($project->secondary_manager_id ?? 0);
        if ($oldSecondaryId && $oldSecondaryId !== $newSecondaryId) {
            $project->followers()->detach($oldSecondaryId);
        }
        if ($newSecondaryId) {
            $project->followers()->detach($newSecondaryId);
        }

        if ($request->has('follower_ids') || $request->has('follower_ids_submitted')) {
            $oldFollowerIds = $project->followers()->pluck('users.id')->toArray();
            $followerIds = array_filter(array_map('intval', (array)$request->input('follower_ids', [])));
            $excludeFollowers = array_filter([$project->manager_id, $project->secondary_manager_id]);
            if ($oldSecondaryId && $oldSecondaryId !== $newSecondaryId) {
                $excludeFollowers[] = $oldSecondaryId;
            }
            $followerIds = array_values(array_diff($followerIds, $excludeFollowers));
            $project->followers()->sync($followerIds);
            $newAdded = array_diff($followerIds, $oldFollowerIds);
            foreach ($newAdded as $fId) {
                if ($fId !== Auth::id()) {
                    \App\Models\Notification::create([
                        'user_id' => $fId,
                        'type' => 'project_added_follower',
                        'title' => 'Bạn được thêm theo dõi dự án',
                        'message' => "Bạn vừa được thêm vào danh sách người theo dõi / tham gia dự án [{$project->code}] {$project->name}",
                        'link' => route('projects.show', $project->id),
                        'icon' => 'users',
                        'color' => 'teal',
                        'data' => [
                            'project_id' => $project->id,
                            'project_code' => $project->code,
                        ],
                    ]);
                }
            }
        }

        $project->notifyParticipants(
            'Dự án được cập nhật thông tin',
            Auth::user()->name . " vừa cập nhật thông tin dự án [{$project->code}] {$project->name}",
            'project_updated',
            'project-diagram',
            'blue',
            Auth::id()
        );

        if ($resubmit) {
            // Nhật ký: Sales gửi đăng ký lại (đánh số lần gửi lại)
            $round = \App\Models\ActivityLog::where('subject_type', Project::class)
                ->where('subject_id', $project->id)
                ->where('action', 'resubmitted')
                ->count() + 1;
            $previousLabel = [
                'incomplete' => 'Cần bổ sung thông tin',
                'pending' => 'Chờ xử lý',
                'duplicate' => 'Dự án trùng',
            ][$old['registration_status'] ?? ''] ?? ($old['registration_status'] ?? '-');
            app(\App\Services\ActivityLogService::class)->log(
                'resubmitted',
                $project,
                ['round' => $round, 'previous_status' => $old['registration_status'] ?? null],
                "đã sửa và gửi đăng ký lại dự án (lần {$round}) – trạng thái trước: {$previousLabel}"
            );

            $notificationService->notifyProjectSubmittedToTeam($project);
        }

        return redirect()->route('projects.show', $project->id)
            ->with('success', $resubmit ? 'Dự án đã được cập nhật và gửi lại cho PO/PM Team xử lý.' : 'Dự án đã được cập nhật thành công.');
    }

    /**
     * Update project status via AJAX.
     */
    public function updateStatus(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'status' => ['required', 'in:planning,in_progress,completed,cancelled,on_hold'],
        ]);

        if ($validated['status'] === 'completed') {
            $isApprovedByTeam = ($project->intake_status === 'registered') || in_array($project->registration_status, ['update_status', 'vendor_quoted', 'closed_won'], true);
            $canBypass = Auth::user()->hasAnyRole(['admin', 'super_admin', 'pm', 'po']);
            if (!$isApprovedByTeam && !$canBypass) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không thể chuyển sang Hoàn thành (Close Won): Dự án chưa được PO/PM Team duyệt ĐKDA.',
                ], 422);
            }
        }

        $old = $project->getAttributes();
        $project->update(['status' => $validated['status']]);
        app(\App\Services\ActivityLogService::class)->logUpdated($project, $old, $project->fresh()->getAttributes());

        return response()->json([
            'success' => true,
            'message' => 'Trạng thái đã được cập nhật.',
            'status_label' => $project->fresh()->status_label,
        ]);
    }

    /**
     * Update secondary PIC (P.I.C phụ) at any point in project lifecycle.
     */
    public function updateSecondaryPic(Request $request, Project $project)
    {
        $this->authorize('updateSecondaryPic', $project);

        $validated = $request->validate([
            'secondary_manager_id' => [
                'nullable',
                'exists:users,id',
                function ($attribute, $value, $fail) use ($project) {
                    if ($value && (int)$value === (int)$project->manager_id) {
                        $fail('Người phụ trách thứ 2 không được trùng với Người phụ trách chính.');
                    }
                },
            ],
        ]);

        $oldSecondaryId = $project->secondary_manager_id;
        $newSecondaryId = $validated['secondary_manager_id'] ? (int)$validated['secondary_manager_id'] : null;

        if ($oldSecondaryId !== $newSecondaryId) {
            $project->update(['secondary_manager_id' => $newSecondaryId]);

            // Khi hủy hoặc đổi người phụ trách thứ 2, xóa người cũ khỏi danh sách followers để không còn quyền truy cập ngầm
            if ($oldSecondaryId) {
                $project->followers()->detach($oldSecondaryId);
            }
            // Đảm bảo người phụ trách thứ 2 mới không bị trùng trong bảng followers
            if ($newSecondaryId) {
                $project->followers()->detach($newSecondaryId);
            }

            $oldUser = $oldSecondaryId ? \App\Models\User::find($oldSecondaryId)?->name : 'Chưa có';
            $newUser = $newSecondaryId ? \App\Models\User::find($newSecondaryId)?->name : 'Bỏ chọn';

            app(\App\Services\ActivityLogService::class)->logUpdated(
                $project,
                ['secondary_manager_id' => $oldSecondaryId],
                ['secondary_manager_id' => $newSecondaryId],
                "Cập nhật Người phụ trách thứ 2 (P.I.C phụ) từ '{$oldUser}' sang '{$newUser}'"
            );

            if ($newSecondaryId && $newSecondaryId !== Auth::id()) {
                \App\Models\Notification::create([
                    'user_id' => $newSecondaryId,
                    'type' => 'project_assigned_secondary',
                    'title' => 'Bạn được chỉ định làm P.I.C phụ dự án',
                    'message' => "Bạn vừa được phân công làm người phụ trách thứ 2 (P.I.C phụ) cho dự án [{$project->code}] {$project->name}",
                    'link' => route('projects.show', $project->id),
                    'icon' => 'user-plus',
                    'color' => 'blue',
                    'data' => [
                        'project_id' => $project->id,
                        'project_code' => $project->code,
                    ],
                ]);
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Cập nhật Người phụ trách thứ 2 (P.I.C phụ) thành công!',
                'secondary_manager' => $project->fresh()->secondaryManager,
            ]);
        }

        return back()->with('success', 'Cập nhật Người phụ trách thứ 2 (P.I.C phụ) thành công!');
    }

    /**
     * Update project followers / participants (Người theo dõi / tham gia dự án).
     */
    public function updateFollowers(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'follower_ids' => ['nullable', 'array'],
            'follower_ids.*' => ['exists:users,id'],
        ]);

        $oldFollowerIds = $project->followers()->pluck('users.id')->toArray();
        $rawFollowers = array_filter(array_map('intval', (array)($validated['follower_ids'] ?? [])));
        // Remove primary PIC and secondary PIC if selected in followers
        $newFollowerIds = array_values(array_diff($rawFollowers, array_filter([$project->manager_id, $project->secondary_manager_id])));

        $project->followers()->sync($newFollowerIds);

        $newAdded = array_diff($newFollowerIds, $oldFollowerIds);
        foreach ($newAdded as $fId) {
            if ($fId !== Auth::id()) {
                \App\Models\Notification::create([
                    'user_id' => $fId,
                    'type' => 'project_added_follower',
                    'title' => 'Bạn được thêm theo dõi dự án',
                    'message' => "Bạn vừa được thêm vào danh sách người theo dõi / tham gia dự án [{$project->code}] {$project->name}",
                    'link' => route('projects.show', $project->id),
                    'icon' => 'users',
                    'color' => 'teal',
                    'data' => [
                        'project_id' => $project->id,
                        'project_code' => $project->code,
                    ],
                ]);
            }
        }

        app(\App\Services\ActivityLogService::class)->logUpdated(
            $project,
            ['followers' => $oldFollowerIds],
            ['followers' => $newFollowerIds],
            "Cập nhật danh sách Người theo dõi / tham gia dự án (" . count($newFollowerIds) . " người)"
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Cập nhật danh sách người theo dõi dự án thành công!',
                'followers' => $project->fresh()->followers,
            ]);
        }

        return back()->with('success', 'Cập nhật danh sách người theo dõi / tham gia dự án thành công!');
    }

    /**
     * Remove the specified project.
     */
    public function destroy(Project $project)
    {
        $this->authorize('delete', $project);

        if ($project->sales()->exists() || $project->saleItems()->exists()) {
            return back()->with('error', 'Không thể xóa dự án đã có đơn hàng.');
        }

        if ($project->exports()->exists()) {
            return back()->with('error', 'Không thể xóa dự án đã có phiếu xuất vật tư.');
        }

        app(\App\Services\ActivityLogService::class)->logDeleted($project);
        $project->delete();

        return redirect()->route('projects.index')
            ->with('success', 'Dự án đã được xóa thành công.');
    }

    /**
     * Get projects for AJAX dropdown selection
     */
    public function getList(Request $request)
    {
        $query = Project::query();

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        $query->whereIn('status', ['planning', 'in_progress']);

        $projects = $query->orderBy('name')
            ->limit(50)
            ->get(['id', 'code', 'name', 'customer_name', 'eu_tax_code']);

        return response()->json($projects);
    }

    /**
     * Export projects to Excel
     */
    public function export(Request $request)
    {
        $this->authorize('viewAny', Project::class);

        $filters = $request->only([
            'search', 'status', 'customer_id', 'vendor_id', 'quarter', 'year',
            'manager_id', 'initial_processed_by', 'registration_status', 'forecast_stage', 'is_overdue_sla', 'sla_alert',
            'start_date', 'end_date', 'expiry_start_date', 'expiry_end_date', 'team'
        ]);
        $filters['export_type'] = 'detailed';
        $filters['export_user_id'] = Auth::id();
        // Danh sách dự án tách Expired / Reject ra tab riêng; trang Báo cáo vẫn xuất đủ
        $filters['hide_vendor_closed'] = $request->input('source') !== 'report';
        // Xuất từ trang Báo cáo: người có quyền xem báo cáo được xuất toàn bộ như trên báo cáo.
        // Mọi trường hợp khác: chỉ xuất các dự án người dùng được xem (giống danh sách dự án).
        $filters['restrict_to_user'] = !($request->input('source') === 'report' && Auth::user()->can('viewReport', Project::class));
        $filename = 'bao-cao-du-an-' . date('Y-m-d') . '.xlsx';

        return Excel::download(new ProjectsExport($filters), $filename);
    }

    /**
     * Executive Report & KPI Dashboard
     */
    public function report(Request $request)
    {
        $this->authorize('viewReport', Project::class);

        // Nạp sẵn dữ liệu bảng dùng cho từng dòng (lịch sử cập nhật, ghi chú, hàng bán) để không truy vấn lặp theo từng dự án
        $query = Project::with(['customer', 'vendor', 'manager', 'initialProcessedBy', 'vendorQuoteVersions',
            'statusUpdates', 'notes.user.roles', 'saleItems.product']);

        // Filters
        if ($request->filled('quarter')) {
            $quarter = $request->quarter;
            $year = $request->input('year', date('Y'));
            $quarterMonths = [
                'Q1' => [1, 3],
                'Q2' => [4, 6],
                'Q3' => [7, 9],
                'Q4' => [10, 12],
            ];
            if (isset($quarterMonths[$quarter])) {
                $query->whereYear('created_at', $year)
                      ->whereMonth('created_at', '>=', $quarterMonths[$quarter][0])
                      ->whereMonth('created_at', '<=', $quarterMonths[$quarter][1]);
            }
        }

        if ($request->filled('vendor_id')) {
            $query->where('vendor_id', $request->vendor_id);
        }

        if ($request->filled('manager_id')) {
            $query->where('manager_id', $request->manager_id);
        }

        if ($request->filled('initial_processed_by')) {
            $query->where('initial_processed_by', $request->initial_processed_by);
        }

        if ($request->filled('registration_status')) {
            $query->where('registration_status', $request->registration_status);
        }

        if ($request->filled('forecast_stage')) {
            $query->where('forecast_stage', $request->forecast_stage);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        if ($request->filled('expiry_start_date')) {
            $query->whereDate('end_date', '>=', $request->expiry_start_date);
        }

        if ($request->filled('expiry_end_date')) {
            $query->whereDate('end_date', '<=', $request->expiry_end_date);
        }

        if ($request->filled('is_overdue_sla')) {
            $query->where(function($q) {
                $q->where(function($q1) {
                    $q1->where('intake_status', 'pending')
                       ->whereNotNull('initial_sla_due_at')
                       ->where('initial_sla_due_at', '<', now());
                })->orWhere(function($q2) {
                    $q2->whereIn('registration_status', ['vendor_processing', 'vendor_reminded', 'processing'])
                       ->whereNotNull('vendor_due_at')
                       ->where('vendor_due_at', '<', now());
                });
            });
        }

        $projects = $query->orderBy('created_at', 'desc')->get();

        $totalCount = $projects->count();
        $closedWonCount = $projects->where('registration_status', 'closed_won')->count();
        $duplicateCount = $projects->where('intake_status', 'duplicate')->count();
        $expiredCount = $projects->where('registration_status', 'expired')->count();
        $waitingVendorCount = $projects->whereIn('registration_status', ['vendor_processing', 'vendor_reminded'])->count();
        $overdueSlaCount = $projects->filter(fn($p) => $p->is_initial_overdue || $p->is_vendor_overdue)->count();

        // Projects cancelled because Sales didn't update (expired and cancelled)
        $cancelledByNoUpdateCount = $projects->where('registration_status', 'expired')
            ->where('status', 'cancelled')
            ->count();

        // Calculate PM average turnaround time (hours)
        $pmTimes = $projects->filter(fn($p) => $p->initial_processed_at)
            ->map(fn($p) => $p->created_at->diffInHours($p->initial_processed_at));
        $avgPmHours = $pmTimes->count() > 0 ? round($pmTimes->avg(), 1) : 0;

        // Calculate Vendor average response time (hours)
        $vendorTimes = $projects->filter(fn($p) => $p->vendor_submitted_at && $p->vendorQuoteVersions->count() > 0)
            ->map(fn($p) => $p->vendor_submitted_at->diffInHours($p->vendorQuoteVersions->min('created_at')));
        $avgVendorHours = $vendorTimes->count() > 0 ? round($vendorTimes->avg(), 1) : 0;

        $kpis = [
            'total' => $totalCount,
            'closed_won' => $closedWonCount,
            'closed_won_rate' => $totalCount > 0 ? round(($closedWonCount / $totalCount) * 100, 1) : 0,
            'duplicate_rate' => $totalCount > 0 ? round(($duplicateCount / $totalCount) * 100, 1) : 0,
            'expired_rate' => $totalCount > 0 ? round(($expiredCount / $totalCount) * 100, 1) : 0,
            'waiting_vendor' => $waitingVendorCount,
            'overdue_sla' => $overdueSlaCount,
            'avg_pm_hours' => $avgPmHours,
            'avg_vendor_hours' => $avgVendorHours,
            'cancelled_no_update' => $cancelledByNoUpdateCount,
        ];

        // Cộng doanh thu / lợi nhuận / công nợ của đơn bán trong một truy vấn (cùng công thức total_revenue, profit, total_debt của Project)
        $saleSums = \App\Models\Sale::whereIn('project_id', $projects->modelKeys())
            ->selectRaw('COALESCE(SUM(total), 0) as revenue, COALESCE(SUM(margin), 0) as profit, COALESCE(SUM(debt_amount), 0) as debt')
            ->first();
        $totals = [
            'budget' => $projects->sum('budget'),
            'revenue' => (float) $saleSums->revenue,
            'cost' => (float) $saleSums->revenue - (float) $saleSums->profit,
            'profit' => (float) $saleSums->profit,
            'debt' => (float) $saleSums->debt,
        ];

        $vendors = Supplier::orderBy('name')->get();
        // Bộ lọc Sales: chỉ người phụ trách / P.I.C phụ của dự án
        $managers = User::where(fn ($q) => $q
                ->whereIn('id', Project::select('manager_id')->whereNotNull('manager_id'))
                ->orWhereIn('id', Project::select('secondary_manager_id')->whereNotNull('secondary_manager_id')))
            ->orderBy('name')->get();
        $pms = User::whereIn('department', ['PM', 'PO', 'PM Team', 'PO Team'])
            ->orWhereHas('roles', function($q) {
                $q->whereIn('slug', ['purchase_manager', 'purchase_staff', 'pm_staff']);
            })->orderBy('name')->get();

        return view('projects.report', compact('projects', 'totals', 'kpis', 'vendors', 'managers', 'pms'));
    }

    /**
     * Get BOM details of a project for Quotation & Sales modal/view
     */
    public function getBomDetails(Project $project)
    {
        $this->authorize('view', $project);

        $bomParser = app(\App\Services\BomParserService::class);
        $items = [];

        // Parse from bom_data if available
        if (!empty($project->bom_data)) {
            $items = $bomParser->parse($project->bom_data, $project->id);
        }

        // If items are empty and bom_file exists, try parsing the file
        if (empty($items) && !empty($project->bom_file)) {
            $files = is_array($project->bom_file) ? $project->bom_file : [$project->bom_file];
            foreach ($files as $file) {
                if ($file && Storage::exists($file)) {
                    $fullPath = Storage::path($file);
                    $fileObj = new \Illuminate\Http\File($fullPath);
                    $items = $bomParser->parseSpreadsheetFile($fileObj, $project->id);
                    if (!empty($items)) break;
                }
            }
        }

        $filesData = [];
        if (!empty($project->bom_file)) {
            $files = is_array($project->bom_file) ? $project->bom_file : [$project->bom_file];
            foreach ($files as $f) {
                if (empty($f)) continue;
                $filename = basename($f);
                if (preg_match('/^\d+_(.+)$/', $filename, $m)) {
                    $filename = $m[1];
                }
                $filesData[] = [
                    'name' => $filename,
                    'url' => Storage::url($f),
                    'ext' => strtolower(pathinfo($f, PATHINFO_EXTENSION)),
                ];
            }
        }

        $effectiveCustomer = $project->findOrCreateCustomerFromProject();

        return response()->json([
            'success' => true,
            'project' => [
                'id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'customer_id' => $effectiveCustomer?->id ?? $project->customer_id,
                'customer_name' => $effectiveCustomer?->name ?? ($project->customer?->name ?? $project->partner_name),
                'partner_name' => $project->customer?->name ?? $project->partner_name,
                'end_user_name' => $project->end_user_name,
                'bom_data' => $project->bom_data,
                'files' => $filesData,
            ],
            'items' => $items,
            'count' => count($items),
        ]);
    }

    /**
     * Vietnamese validation attribute names
     */
    private function validationAttributes(): array
    {
        return [
            'code' => 'Mã dự án',
            'name' => 'Tên tiếng Việt (Dự án)',
            'name_en' => 'Tên tiếng Anh (Dự án)',
            'vendor_id' => 'Hãng (Vendor)',
            'distributor_am' => 'Distributor AM',
            'eu_name_vi' => 'Tên tiếng Việt (End-User)',
            'eu_name_en' => 'Tên tiếng Anh (End-User)',
            'eu_tax_code' => 'Website / Mã số thuế (End-User)',
            'address' => 'Địa chỉ (End-User)',
            'eu_province' => 'Tỉnh / Thành phố',
            'eu_industry' => 'Ngành nghề',
            'collaborate_type' => 'Hình thức hợp tác',
            'collaborate_company' => 'Tên công ty hợp tác',
            'collaborate_tax_code' => 'Mã số thuế (hợp tác)',
            'collaborate_pic_name' => 'Tên người liên hệ (PIC)',
            'collaborate_pic_title' => 'Chức danh (PIC)',
            'collaborate_pic_phone' => 'Số điện thoại (PIC)',
            'collaborate_pic_email' => 'Email (PIC)',
            'end_date' => 'Ngày chốt dự kiến (Estimated Close Date)',
            'bom_file' => 'File BOM / YCKT',
            'deal_type' => 'Loại deal (Fortinet)',
            'sn_numbers' => 'Note (Fortinet Dealreg Only)',
            'note' => 'Note',
            'special_request_note' => 'Ghi chú yêu cầu thêm',
        ];
    }

    /**
     * SAL-PRJ-017, 019, 20: Upload & preview FTN Deal Reg Excel before applying updates.
     */
    public function previewFtnImport(Request $request, \App\Services\FtnDealRegImportService $service)
    {
        $request->validate([
            'ftn_file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ], [
            'ftn_file.required' => 'Vui lòng chọn file Excel/CSV mẫu FTN.',
            'ftn_file.mimes' => 'File không đúng định dạng (.xlsx, .xls, .csv).',
        ]);

        $result = $service->parseAndPreview($request->file('ftn_file')->getRealPath());
        if (!$result['ok']) {
            return response()->json($result, 422);
        }

        $token = bin2hex(random_bytes(12));
        session()->put("ftn_import_preview_{$token}", [
            'valid' => $result['valid'],
            'new_projects' => $result['new_projects'] ?? [],
        ]);

        // Chỉ đối chiếu các dự án người dùng được xem
        $visibleIds = Project::forUser(Auth::user())->pluck('id')->flip();
        $missing = array_values(array_filter($result['missing'], fn ($p) => $visibleIds->has($p['project_id'])));
        $result['summary']['missing'] = count($missing);

        // Chỉ giữ báo cáo của lần kiểm tra gần nhất
        session()->put('ftn_import_report', [
            'token' => $token,
            'file_name' => mb_substr($request->file('ftn_file')->getClientOriginalName(), 0, 255),
            'summary' => $result['summary'],
            'valid' => $result['valid'],
            'new_projects' => $result['new_projects'] ?? [],
            'invalid' => $result['invalid'],
            'missing' => $missing,
        ]);

        return response()->json([
            'ok' => true,
            'token' => $token,
            'valid' => $result['valid'],
            'new_projects' => $result['new_projects'] ?? [],
            'invalid' => $result['invalid'],
            'summary' => $result['summary'],
            'report_url' => route('projects.ftn-import.report', $token),
        ]);
    }

    /**
     * Tải file Excel đối chiếu của lần kiểm tra file FTN gần nhất: dòng bỏ qua, dòng hợp lệ, dự án không có trong file.
     */
    public function downloadFtnImportReport(string $token)
    {
        $report = session('ftn_import_report');
        if (!$report || !hash_equals((string) $report['token'], $token)) {
            return redirect()->route('projects.index')
                ->with('error', 'Báo cáo đối chiếu đã hết hạn, vui lòng kiểm tra lại file FTN.');
        }

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\FtnImportReportExport($report),
            'Doi_chieu_file_FTN_' . now()->format('Ymd_Hi') . '.xlsx'
        );
    }

    /**
     * SAL-PRJ-018, 019: Confirm & apply validated FTN Deal Reg updates (logged in Project History).
     */
    public function confirmFtnImport(Request $request, \App\Services\FtnDealRegImportService $service)
    {
        $token = (string) $request->input('token', '');
        $sessionKey = "ftn_import_preview_{$token}";
        $payload = session()->pull($sessionKey, []);
        $validRows = is_array($payload) && array_key_exists('valid', $payload) ? ($payload['valid'] ?? []) : (is_array($payload) ? $payload : []);
        $newRows = is_array($payload) && array_key_exists('new_projects', $payload) ? ($payload['new_projects'] ?? []) : [];

        if (empty($validRows) && empty($newRows)) {
            return response()->json([
                'ok' => false,
                'error' => 'Không có dữ liệu hợp lệ để cập nhật/tạo mới hoặc phiên xem trước đã hết hạn.',
            ], 422);
        }

        $report = session('ftn_import_report');
        $hasReport = $report && ($report['token'] ?? null) === $token;

        // Cập nhật dự án cũ, tạo dự án mới và ghi lịch sử import trong cùng transaction
        $resultCounts = DB::transaction(function () use ($service, $validRows, $newRows, $report, $hasReport) {
            $updatedCount = $service->applyUpdates($validRows);
            $createdCount = $service->applyCreates($newRows);
            $processed = $updatedCount + $createdCount;
            $total = $hasReport ? $report['summary']['total_rows'] : (count($validRows) + count($newRows));
            $fileName = $hasReport ? $report['file_name'] : '(không rõ)';

            \App\Models\FtnImport::create([
                'user_id' => Auth::id(),
                'user_name' => Auth::user()->name,
                'file_name' => $fileName,
                'updated_rows' => $processed,
                'summary' => array_merge($hasReport ? $report['summary'] : ['total_rows' => $total], [
                    'create_failed' => count($service->createFailures()),
                ]),
                'report' => [
                    'valid' => $validRows,
                    'new_projects' => $newRows,
                    'invalid' => $hasReport ? $report['invalid'] : [],
                    'missing' => $hasReport ? $report['missing'] : [],
                ],
            ]);

            app(\App\Services\ActivityLogService::class)->log(
                'updated',
                null,
                null,
                "Import file FTN \"{$fileName}\": cập nhật {$updatedCount} dự án, tạo mới {$createdCount} dự án, bỏ qua " . max(0, $total - $processed) . " dòng (tổng {$total} dòng)"
            );

            return ['updated' => $updatedCount, 'created' => $createdCount];
        });

        $parts = [];
        if ($resultCounts['updated'] > 0) {
            $parts[] = "cập nhật {$resultCounts['updated']} dự án";
        }
        if ($resultCounts['created'] > 0) {
            $parts[] = "tạo mới {$resultCounts['created']} dự án";
        }

        return response()->json([
            'ok' => true,
            'updated_count' => $resultCounts['updated'],
            'created_count' => $resultCounts['created'],
            'message' => 'Đã ' . ($parts ? implode(' và ', $parts) : 'xử lý 0 dự án') . ' từ file FTN.'
                . ($service->createFailures()
                    ? ' Có ' . count($service->createFailures()) . ' dòng không tạo được dự án mới (dòng '
                        . collect($service->createFailures())->map(fn ($f) => ($f['tab'] ? $f['tab'] . ' ' : '') . $f['row'])->implode(', ') . ').'
                    : ''),
        ]);
    }

    /**
     * Lịch sử các lần cập nhật dự án từ file FTN.
     */
    public function ftnImportHistory()
    {
        $this->authorize('viewAny', Project::class);

        $imports = \App\Models\FtnImport::visibleTo(Auth::user())
            ->select('id', 'user_id', 'user_name', 'file_name', 'updated_rows', 'summary', 'created_at')
            ->with('user:id,name')
            ->latest('id')
            ->paginate(20);

        return view('projects.ftn-import-history', compact('imports'));
    }

    /**
     * Tải lại file đối chiếu của một lần import FTN.
     */
    public function downloadFtnImportHistory(int $id)
    {
        $this->authorize('viewAny', Project::class);

        $import = \App\Models\FtnImport::visibleTo(Auth::user())->findOrFail($id);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\FtnImportReportExport($import->report),
            'Doi_chieu_file_FTN_' . $import->created_at->format('Ymd_Hi') . '.xlsx'
        );
    }

    /**
     * SAL-PRJ-022 & SAL-PRJ-025: Lưu hàng loạt Forecast Category & Expected Close Date cho dự án Active.
     */
    public function bulkForecastUpdate(Request $request)
    {
        $validated = $request->validate([
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.project_id' => ['required', 'integer', 'exists:projects,id'],
            // Close Deal phải đi qua quy trình Đóng dự án (closeProject) để cập nhật trạng thái Won/Lost
            'rows.*.forecast_stage' => ['required', 'in:pipeline,best_case,commit'],
            'rows.*.end_date' => ['nullable', 'date'],
        ]);

        $user = Auth::user();
        $projects = Project::whereIn('id', array_column($validated['rows'], 'project_id'))
            ->get()
            ->keyBy('id');

        foreach ($validated['rows'] as $row) {
            $project = $projects->get((int) $row['project_id']);
            if (!$project || !$project->canUserEditForecast($user)) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Bạn chỉ có quyền chỉnh sửa các dự án Active/Approved thuộc quyền phụ trách của mình.',
                ], 403);
            }
        }

        $now = now();
        $updatedCount = 0;
        $activityLog = app(\App\Services\ActivityLogService::class);

        DB::transaction(function () use ($validated, $projects, $user, $now, $activityLog, &$updatedCount) {
            foreach ($validated['rows'] as $row) {
                $project = $projects->get((int) $row['project_id']);

                // Ghi lịch sử cập nhật tiến độ giống cập nhật từng dự án (updateProjectStatus)
                $project->statusUpdates()->create([
                    'user_id' => $user->id,
                    'forecast_stage' => $row['forecast_stage'],
                ]);

                $updateData = [
                    'forecast_stage' => $row['forecast_stage'],
                    'last_sales_updated_at' => $now,
                    'last_sales_reminded_at' => null,
                    'missed_update_count' => 0, // Đã cập nhật trong tháng: reset bộ đếm bỏ lỡ
                ];
                if (!empty($row['end_date'])) {
                    $newEndDate = Carbon::parse($row['end_date'])->format('Y-m-d');
                    $updateData['end_date'] = $newEndDate;
                    if ($project->isFtnProject() && $project->vendor_quote_valid_until && Carbon::parse($newEndDate)->gt($project->vendor_quote_valid_until)) {
                        $updateData['vendor_quote_valid_until'] = $newEndDate;
                    }
                }

                $old = $project->getAttributes();
                $project->update($updateData);
                $activityLog->logUpdated($project, $old, $project->fresh()->getAttributes());
                $updatedCount++;
            }
        });

        return response()->json([
            'ok' => true,
            'updated_count' => $updatedCount,
            'message' => "Đã cập nhật Forecast cho {$updatedCount} dự án Active.",
        ]);
    }
}
