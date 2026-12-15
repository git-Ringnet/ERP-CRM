<?php

namespace App\Http\Controllers;

use App\Models\TechnicalTicket;
use App\Models\TechnicalTicketAttachment;
use App\Models\TechnicalTicketComment;
use App\Models\Customer;
use App\Models\Project;
use App\Models\Opportunity;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserGroup;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class TechnicalTicketController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Display a listing of technical tickets.
     */
    public function index(Request $request)
    {
        if (!Gate::allows('view_technical_tickets')) {
            abort(403, 'Bạn không có quyền xem ticket kỹ thuật.');
        }

        // Auto-close: Tickets confirmed completed (status=completed) for more than 3 days → auto-close
        TechnicalTicket::where('status', 'completed')
            ->where('resolved_at', '<=', Carbon::now()->subDays(3))
            ->update(['status' => 'closed']);

        $query = TechnicalTicket::with(['customer', 'project', 'assignedTo', 'creator', 'assignedEngineers', 'activeEngineers', 'formerEngineers'])
            ->withCount(['comments', 'supportLogs', 'attachments']);

        $currentUser = auth()->user();
        $currentUserId = $currentUser->id;
        $isManagerOrAdmin = $currentUser->hasAnyRole(['super_admin', 'director', 'sales_manager']);
        $isTechStaff = $currentUser->hasAnyRole(['technical_engineer', 'technical_lead']) || TechnicalTicket::isTechnicalStaff($currentUser);
        $pickupTypes = $this->pickupWorkTypesFor($currentUser);

        if (!$isManagerOrAdmin) {
            $query->where(function ($q) use ($currentUserId, $isTechStaff, $pickupTypes) {
                $q->where('created_by', $currentUserId)
                  ->orWhere('sales_owner_id', $currentUserId)
                  ->orWhere('team_lead_id', $currentUserId)
                  ->orWhereJsonContains('co_lead_ids', (int)$currentUserId)
                  ->orWhereJsonContains('co_lead_ids', (string)$currentUserId)
                  ->orWhereHas('assignedEngineers', function ($sq) use ($currentUserId) {
                      $sq->where('users.id', $currentUserId);
                  });
                
                // If technical staff: can view tickets assigned to any non-lead engineer
                if ($isTechStaff) {
                    $q->orWhereHas('activeEngineers', function ($sq) {
                        $sq->whereRaw('users.id != technical_tickets.team_lead_id');
                    });
                }

                // Ticket từ Marketing đánh dấu "Cả team tự nhận" -> toàn bộ kỹ thuật có quyền pickup đều thấy
                if ($isTechStaff && auth()->user()->can('pickup_technical_tickets')) {
                    $q->orWhere(function ($sq) {
                        $sq->where('ticket_details->allow_self_pickup', true)
                            ->whereNull('assigned_to')
                            ->whereNotIn('status', ['completed', 'closed'])
                            ->whereDoesntHave('activeEngineers');
                    });
                }

                // TECH 3-7: ticket loại tự nhận chưa phân công -> toàn bộ kỹ thuật có quyền pickup đều thấy
                if (!empty($pickupTypes)) {
                    $q->orWhere(function ($sq) use ($pickupTypes) {
                        $sq->whereIn('work_type', $pickupTypes)
                            ->whereNull('assigned_to')
                            ->whereNotIn('status', ['completed', 'closed'])
                            ->whereDoesntHave('activeEngineers');
                    });
                }
            });
        }

        // Lọc nhanh ticket đang chờ pickup
        if ($request->input('pickup') === 'available') {
            $canPickupFlagged = $isTechStaff && $currentUser->can('pickup_technical_tickets');
            $query->where(fn ($pq) => $pq->whereIn('work_type', $pickupTypes ?: ['__none__'])
                    ->when($canPickupFlagged, fn ($x) => $x->orWhere('ticket_details->allow_self_pickup', true)))
                ->whereNull('assigned_to')
                ->whereNotIn('status', ['completed', 'closed'])
                ->whereDoesntHave('activeEngineers');
        }

        // Search code or title
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('title', 'like', "%{$search}%");
            });
        }

        // Filters
        if ($request->filled('status')) {
            if ($request->input('status') !== 'all') {
                $query->where('status', $request->input('status'));
            }
        } else {
            // Mặc định: Chỉ ẩn các ticket Đã đóng (closed); giữ ticket Hoàn thành (completed) để Sales yêu cầu đóng & Tech Lead đóng
            // Chỉ hiển thị ticket Đã đóng khi người dùng tìm kiếm từ khóa hoặc chủ động lọc trạng thái
            if (!$request->filled('search')) {
                $query->where('status', '!=', 'closed');
            }
        }

        if ($request->filled('work_type')) {
            $query->where('work_type', $request->input('work_type'));
        }
        if ($request->filled('priority')) {
            $query->where('priority', $request->input('priority'));
        }
        if ($request->filled('assigned_to')) {
            $query->where('assigned_to', $request->input('assigned_to'));
        }
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->input('customer_id'));
        }
        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->input('supplier_id'));
        }
        if ($request->filled('project_id')) {
            $query->where('project_id', $request->input('project_id'));
        }
        if ($request->filled('created_by')) {
            $query->where('created_by', $request->input('created_by'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        // TECH 1: SLA tính theo thời điểm pickup/phân công
        if ($request->filled('sla_status')) {
            $sla = $request->input('sla_status');
            if ($sla === 'overdue') {
                $query->slaOverdue();
            } elseif ($sla === 'ontime') {
                $query->slaOntime();
            }
        }

        // Sắp xếp: Ưu tiên những ticket có trao đổi (bình luận / nhật ký / cập nhật) gần đây nhất lên đầu
        $query->select('technical_tickets.*')
            ->selectRaw("GREATEST(
                COALESCE(technical_tickets.updated_at, technical_tickets.created_at),
                COALESCE((SELECT MAX(created_at) FROM technical_ticket_comments WHERE technical_ticket_comments.technical_ticket_id = technical_tickets.id), '1970-01-01 00:00:00'),
                COALESCE((SELECT MAX(created_at) FROM technical_support_logs WHERE technical_support_logs.technical_ticket_id = technical_tickets.id), '1970-01-01 00:00:00')
            ) as last_activity_at")
            ->orderBy('last_activity_at', 'desc')
            ->orderBy('technical_tickets.id', 'desc');

        $tickets = $query->paginate(15);

        $engineers = $this->getTechnicalEngineers();
        $customers = Customer::orderBy('name')->get();
        $suppliers = Supplier::orderBy('name')->get();
        $projects = $this->getProjectsForTicketUser();
        $salesUsers = User::where('status', 'active')
            ->whereHas('roles', function($q) {
                $q->whereIn('slug', ['sales_manager', 'sales_staff', 'sales', 'super_admin', 'director']);
            })
            ->orderBy('name')
            ->get();

        // Yêu cầu phối hợp từ Marketing gửi team Kỹ thuật (hoặc giao trực tiếp cho user) còn đang mở
        $marketingRequests = \App\Models\MarketingRequest::with(['event', 'assignee'])
            ->whereNotNull('marketing_event_id')
            ->whereNull('technical_ticket_id') // đã có ticket kỹ thuật thì nằm trong danh sách ticket bên dưới
            ->where(fn ($q) => $q->where('support_team', 'technical')->orWhere('assigned_to', $currentUserId))
            ->whereNotIn('status', ['completed', 'rejected'])
            // Chỉ yêu cầu của sự kiện đã được duyệt (bỏ sự kiện nháp / chờ duyệt / từ chối / hủy)
            ->whereHas('event', fn ($e) => $e->whereIn('status', ['approved', 'completed']))
            ->forUser($currentUser)
            ->orderByRaw('deadline IS NULL')
            ->orderBy('deadline')
            ->latest('id')
            ->get();

        return view('technical.tickets.index', compact('tickets', 'engineers', 'customers', 'suppliers', 'projects', 'salesUsers', 'marketingRequests'));
    }

    /**
     * Show the form for creating a new technical ticket.
     */
    public function create(Request $request)
    {
        if (!Gate::allows('create_technical_tickets')) {
            abort(403, 'Bạn không có quyền tạo ticket kỹ thuật.');
        }

        $customers = Customer::orderBy('name')->get();
        $projects = $this->getProjectsForTicketUser();
        $selectedProjectId = $request->input('project_id');
        $opportunities = Opportunity::orderBy('name')->get();
        $sales = Sale::orderBy('code')->get();
        $suppliers = Supplier::orderBy('name')->get(); // Vendors
        $engineers = $this->getTechnicalEngineers();
$users = User::where('status', 'active')->orderBy('name')->get();
        
        $userGroups = UserGroup::where('status', 'active')->with(['leader', 'members'])->orderBy('name')->get();
        $leads = $this->getTechnicalLeads();

        $departments = User::whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->pluck('department');

        $currentUser = auth()->user();
        $isTechnicalLead = $currentUser->hasAnyRole(['super_admin', 'director', 'admin', 'technical_lead'])
            || UserGroup::where('leader_id', $currentUser->id)->exists();

        return view('technical.tickets.create', compact('customers', 'projects', 'opportunities', 'sales', 'suppliers', 'engineers', 'users', 'userGroups', 'leads', 'departments', 'selectedProjectId', 'isTechnicalLead'));
    }

    /**
     * Check duplicate / existing tickets for a project or project name.
     */
    public function checkDuplicate(Request $request)
    {
        $projectId = $request->input('project_id');
        $projectName = trim((string) $request->input('project_name'));
        $excludeId = $request->input('exclude_id');

        if (!$projectId && mb_strlen($projectName) < 2) {
            return response()->json([
                'has_duplicate' => false,
                'has_active' => false,
                'count' => 0,
                'duplicates' => []
            ]);
        }

        $query = TechnicalTicket::with(['creator', 'assignedEngineers', 'customer', 'project']);

        if ($projectId) {
            $query->where(function ($q) use ($projectId, $projectName) {
                $q->where('project_id', $projectId);
                if (mb_strlen($projectName) >= 3) {
                    $q->orWhere('project_name', 'like', "%{$projectName}%")
                      ->orWhere('title', 'like', "%{$projectName}%");
                }
            });
        } else {
            $query->where(function ($q) use ($projectName) {
                $q->where('project_name', 'like', "%{$projectName}%")
                  ->orWhere('title', 'like', "%{$projectName}%");
            });
        }

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        $tickets = $query->latest()->limit(10)->get();

        $duplicates = $tickets->map(function ($ticket) {
            $engineers = $ticket->assignedEngineers->pluck('name')->join(', ');
            return [
                'id' => $ticket->id,
                'code' => $ticket->code,
                'title' => $ticket->title,
                'work_type' => $ticket->work_type,
                'work_type_label' => $ticket->work_type_label,
                'status' => $ticket->status,
                'status_label' => $ticket->status_label,
                'status_color' => $ticket->status_color,
                'is_active_status' => in_array($ticket->status, ['open', 'assigned', 'pending', 'escalate']),
                'creator_name' => $ticket->creator ? $ticket->creator->name : '-',
                'engineers' => $engineers ?: 'Chưa phân công',
                'created_at' => $ticket->created_at ? $ticket->created_at->format('d/m/Y H:i') : '-',
                'created_at_humans' => $ticket->created_at ? $ticket->created_at->diffForHumans() : '-',
                'show_url' => route('technical-tickets.show', $ticket->id)
            ];
        });

        $activeCount = $duplicates->where('is_active_status', true)->count();

        return response()->json([
            'has_duplicate' => $duplicates->isNotEmpty(),
            'has_active' => $activeCount > 0,
            'count' => $duplicates->count(),
            'active_count' => $activeCount,
            'duplicates' => $duplicates->values()
        ]);
    }

    public function store(Request $request)
    {
        if (!Gate::allows('create_technical_tickets')) {
            abort(403, 'Bạn không có quyền tạo ticket kỹ thuật.');
        }

        $currentUser = auth()->user();
        $isManagerOrAdmin = $currentUser->hasAnyRole(['super_admin', 'director', 'admin', 'sales_manager']);
        $isTechLeadRole = $currentUser->hasRole('technical_lead');
        $isGroupLead = UserGroup::where('leader_id', $currentUser->id)->exists();
        $isTechnicalLead = $isTechLeadRole || $isManagerOrAdmin || $isGroupLead;

        // If creator is not technical lead, do not allow setting assigned_to or co_lead_ids
        if (!$isTechnicalLead) {
            $request->merge([
                'assigned_to' => [],
                'co_lead_ids' => []
            ]);
        }

        // Normalize assigned_to to array if single value
        if ($request->has('assigned_to') && !is_array($request->assigned_to)) {
            $request->merge(['assigned_to' => array_filter([$request->assigned_to])]);
        }

        if ($request->has('co_lead_ids') && !is_array($request->co_lead_ids)) {
            $request->merge(['co_lead_ids' => array_filter([$request->co_lead_ids])]);
        }

        $request->validate([
            'title' => 'required|string|max:255',
            'work_type' => 'required|string',
            'priority' => 'required|string|in:high,medium',
            'team_lead_id' => 'required|exists:users,id',
            'customer_id' => 'nullable|exists:customers,id',
            'project_id' => 'nullable|exists:projects,id',
            'opportunity_id' => 'nullable|exists:opportunities,id',
            'sale_id' => 'nullable|exists:sales,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'supplier_ids' => 'nullable|array',
            'supplier_ids.*' => 'exists:suppliers,id',
            'assigned_to' => 'nullable|array',
            'assigned_to.*' => 'exists:users,id',
            'sla_deadline' => 'nullable|date',
            'description' => 'nullable|string',
            'sales_owner_id' => 'nullable|exists:users,id',
            'user_group_id' => 'nullable|exists:user_groups,id',
            'co_lead_ids' => 'nullable|array',
            'co_lead_ids.*' => 'exists:users,id',
            'department' => 'nullable|string|max:255',
            'project_name' => 'nullable|string|max:255',
            'solution' => 'nullable|string',
            'ticket_details' => 'nullable|array',
            'attachments.*' => 'nullable|file|max:20480', // 20MB max per file
        ], [
            'team_lead_id.required' => 'Vui lòng chọn Trưởng nhóm (Lead chính) phụ trách quản lý ticket này.',
            'team_lead_id.exists' => 'Trưởng nhóm được chọn không hợp lệ.',
        ]);
        $this->validateTicketDetails($request);

        $data = $request->all();
        $supplierIds = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('supplier_ids', [])))));
        if (empty($supplierIds) && $request->filled('supplier_id')) {
            $supplierIds = [(int) $request->input('supplier_id')];
        }
        $data['supplier_ids'] = !empty($supplierIds) ? $supplierIds : null;
        $data['supplier_id'] = $supplierIds[0] ?? null;

        // Constraint 1: When changing status to assigned or in_progress, must specify assigned_to
        $assignedIds = $request->assigned_to ? (array) $request->assigned_to : [];
        $this->ensureTechnicalEngineers($assignedIds);
        if (in_array($request->status ?? 'open', ['assigned', 'in_progress']) && empty($assignedIds)) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['assigned_to' => 'Trạng thái "' . ($request->status === 'assigned' ? 'Đã phân công' : 'Đang thực hiện') . '" yêu cầu phải chỉ định Kỹ sư thực hiện.']);
        }

        // Constraint 2: Self-Pickup & Assignment limits on creation
        $currentUserId = auth()->id();
        $isTeamLead = $isTechnicalLead;

        if (!$isTeamLead && !empty($assignedIds)) {
            if (count($assignedIds) > 1 || $assignedIds[0] != $currentUserId) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['assigned_to' => 'Chỉ Team Lead hoặc Quản trị viên mới có quyền phân công cho Kỹ sư khác. Kỹ sư chỉ được phép tự nhận (self-pickup) ticket cho chính mình.']);
            }
            if (in_array($request->work_type, TechnicalTicket::getLeaderOnlyWorkTypes())) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['assigned_to' => 'Đối với loại ticket này, chỉ Technical Team Lead hoặc Quản trị viên mới có quyền tiếp nhận và phân công. Kỹ sư không được phép tự nhận (self-pickup).']);
            }
        }

        $data['code'] = TechnicalTicket::generateCode();
        $data['created_by'] = Auth::id();

        // Calculate SLA if blank
        if (empty($data['sla_deadline'])) {
            $data['sla_deadline'] = TechnicalTicket::calculateSlaDeadline($data['priority']);
        }
        
        $data['assigned_to'] = !empty($assignedIds) ? $assignedIds[0] : null;

        // Normalize POC devices if present
        if (isset($data['ticket_details']['poc_devices']) && is_array($data['ticket_details']['poc_devices'])) {
            $filteredDevices = [];
            foreach ($data['ticket_details']['poc_devices'] as $dev) {
                if (!empty($dev['name'])) {
                    $filteredDevices[] = [
                        'name' => trim($dev['name']),
                        'quantity' => max(1, intval($dev['quantity'] ?? 1)),
                        'note' => trim($dev['note'] ?? ''),
                    ];
                }
            }
            $data['ticket_details']['poc_devices'] = $filteredDevices;
            if (!empty($filteredDevices)) {
                $data['ticket_details']['poc_model'] = implode(', ', array_filter(array_column($filteredDevices, 'name')));
                $data['ticket_details']['poc_quantity'] = array_sum(array_column($filteredDevices, 'quantity'));
            }
        }

        // If assigned to an engineer and status is default (open), switch to assigned
        if (!empty($assignedIds) && (!isset($data['status']) || $data['status'] === 'open')) {
            $data['status'] = 'assigned';
        }

        // Resolve customer_id, project_name, and sales_owner_id automatically from system links
        if (!empty($data['project_id'])) {
            $project = \App\Models\Project::find($data['project_id']);
            if ($project) {
                if (empty($data['customer_id'])) {
                    $data['customer_id'] = $project->customer_id;
                }
                if (empty($data['project_name'])) {
                    $data['project_name'] = $project->name;
                }
                if (empty($data['sales_owner_id'])) {
                    $data['sales_owner_id'] = $project->manager_id;
                }
            }
        }
        if (empty($data['customer_id']) && !empty($data['opportunity_id'])) {
            $opportunity = \App\Models\Opportunity::find($data['opportunity_id']);
            if ($opportunity) {
                $data['customer_id'] = $opportunity->customer_id;
            }
        }
        if (empty($data['customer_id']) && !empty($data['sale_id'])) {
            $sale = \App\Models\Sale::find($data['sale_id']);
            if ($sale) {
                $data['customer_id'] = $sale->customer_id;
            }
        }

        $ticket = TechnicalTicket::create($data);

        if (!empty($assignedIds)) {
            $ticket->assignedEngineers()->sync($assignedIds);
        }

        // Notify designated primary team lead
        if (!empty($ticket->team_lead_id) && $ticket->team_lead_id != Auth::id()) {
            \App\Models\Notification::create([
                'user_id' => $ticket->team_lead_id,
                'type' => 'technical_ticket',
                'title' => 'Bạn được chỉ định phụ trách Ticket Kỹ thuật mới',
                'message' => "Bạn là Lead chính phụ trách ticket: {$ticket->code} - {$ticket->title}. Vui lòng kiểm tra và phân công kỹ sư xử lý.",
                'link' => route('technical-tickets.show', $ticket->id),
                'icon' => 'user-tie',
                'color' => 'purple',
                'is_read' => false,
            ]);
        }

        // Send notifications
        $requiresLeadAssign = $ticket->isLeaderOnly();
        $isFromProject = !empty($data['project_id']);

        if (empty($assignedIds) && $ticket->isSelfPickupAllowed()) {
            // TECH 3-7: loại tự nhận -> báo toàn bộ kỹ thuật có quyền pickup
            $msg = "Có ticket kỹ thuật mới sẵn sàng pickup: {$ticket->code} - {$ticket->title}";
            foreach (TechnicalTicket::technicalStaffQuery()->get() as $recipient) {
                if ($recipient->id == Auth::id() || !$ticket->canUserPickup($recipient)) {
                    continue;
                }
                \App\Models\Notification::create([
                    'user_id' => $recipient->id,
                    'type' => 'technical_ticket',
                    'title' => 'Ticket Kỹ thuật mới (Tự nhận)',
                    'message' => $msg,
                    'link' => route('technical-tickets.show', $ticket->id),
                    'icon' => 'ticket-alt',
                    'color' => 'blue',
                    'is_read' => false,
                ]);
            }
        } elseif ($isFromProject && !empty($data['assigned_to'])) {
            // Notify assigned Tech Lead about project ticket
            $assignedUser = User::find($data['assigned_to']);
            if ($assignedUser) {
                \App\Models\Notification::create([
                    'user_id' => $assignedUser->id,
                    'type' => 'technical_ticket',
                    'title' => 'Ticket mới từ Dự án',
                    'message' => "Bạn được phân công phụ trách ticket kỹ thuật từ dự án: {$ticket->code} - {$ticket->title}. Vui lòng kiểm tra và phân công kỹ sư xử lý nếu cần.",
                    'link' => route('technical-tickets.show', $ticket->id),
                    'icon' => 'project-diagram',
                    'color' => 'blue',
                    'is_read' => false,
                ]);
            }
        } elseif ($requiresLeadAssign) {
            // ONLY Technical Leads
            $recipients = User::where('status', 'active')
                ->whereHas('roles', function($q) {
                    $q->where('slug', 'technical_lead');
                })->get();
            $msg = "Có ticket kỹ thuật mới cần phân công (Chỉ Lead): {$ticket->code} - {$ticket->title}";
            foreach ($recipients as $recipient) {
                \App\Models\Notification::create([
                    'user_id' => $recipient->id,
                    'type' => 'technical_ticket',
                    'title' => 'Phân công Ticket Kỹ thuật',
                    'message' => $msg,
                    'link' => route('technical-tickets.show', $ticket->id),
                    'icon' => 'exclamation-circle',
                    'color' => 'orange',
                    'is_read' => false,
                ]);
            }
        } elseif (empty($assignedIds)) {
            // ALL Tech staff
            $recipients = TechnicalTicket::technicalStaffQuery()->get();
            $msg = "Có ticket kỹ thuật mới sẵn sàng pickup: {$ticket->code} - {$ticket->title}";
            foreach ($recipients as $recipient) {
                \App\Models\Notification::create([
                    'user_id' => $recipient->id,
                    'type' => 'technical_ticket',
                    'title' => 'Ticket Kỹ thuật mới (Tự nhận)',
                    'message' => $msg,
                    'link' => route('technical-tickets.show', $ticket->id),
                    'icon' => 'ticket-alt',
                    'color' => 'blue',
                    'is_read' => false,
                ]);
            }
        }

        // Notify assigned engineers if any
        if (!empty($assignedIds)) {
            foreach ($assignedIds as $engId) {
                \App\Models\Notification::create([
                    'user_id' => $engId,
                    'type' => 'technical_ticket',
                    'title' => 'Phân công Ticket Kỹ thuật',
                    'message' => "Bạn đã được phân công phụ trách ticket: {$ticket->code} - {$ticket->title}",
                    'link' => route('technical-tickets.show', $ticket->id),
                    'icon' => 'exclamation-circle',
                    'color' => 'green',
                    'is_read' => false,
                ]);
            }
        }

        // Handle file uploads if present (Initial attachments created with ticket)
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                if ($file->isValid()) {
                    $originalName = $file->getClientOriginalName();
                    $path = $file->storeAs(
                        'technical_tickets/' . $ticket->id,
                        time() . '_' . $originalName
                    );

                    TechnicalTicketAttachment::create([
                        'technical_ticket_id' => $ticket->id,
                        'file_path' => $path,
                        'file_name' => $originalName,
                        'file_size' => $file->getSize(),
                        'document_type' => 'Khác',
                        'uploaded_by' => Auth::id(),
                        'is_initial' => true,
                    ]);
                }
            }
        }

        return redirect()->route('technical-tickets.show', $ticket->id)
            ->with('success', 'Tạo ticket kỹ thuật thành công.');
    }

    /**
     * Self-pickup a ticket.
     */
    public function pickup($id)
    {
        $ticket = TechnicalTicket::findOrFail($id);
        $currentUserId = auth()->id();

        // Check if already assigned
        if ($ticket->assignedEngineers()->exists()) {
            return redirect()->back()
                ->withErrors(['general' => 'Ticket này đã được nhận hoặc phân công cho Kỹ sư khác.']);
        }

        // Kiểm tra quyền nhận ticket từ ma trận phân quyền
        if (!auth()->user()->can('pickup_technical_tickets')) {
            return redirect()->back()
                ->withErrors(['general' => 'Bạn không có quyền nhận (pickup) ticket kỹ thuật theo cấu hình ma trận phân quyền.']);
        }

        // Check if user has pickup permission based on work type permission matrix
        if (!$ticket->canUserPickup(auth()->user())) {
            return redirect()->back()
                ->withErrors(['general' => 'Bạn không có quyền tự nhận (pickup) loại ticket này theo cấu hình ma trận phân quyền.']);
        }

        // Assign to current user and change status to assigned
        $ticket->update([
            'assigned_to' => $currentUserId,
            'status' => 'assigned'
        ]);
        $ticket->assignedEngineers()->sync([$currentUserId]);

        TechnicalTicketComment::create([
            'technical_ticket_id' => $ticket->id,
            'user_id' => $currentUserId,
            'comment' => '[Pickup] ' . auth()->user()->name . ' đã nhận ticket. Thời gian phản hồi (giờ làm việc): ' . $ticket->fresh()->sla_response_label . '.',
        ]);

        return redirect()->route('technical-tickets.show', $ticket->id)
            ->with('success_swal', 'Bạn đã nhận (pickup) ticket kỹ thuật thành công.');
    }

    /**
     * Display the specified technical ticket.
     */
    public function show($id)
    {
        $ticket = TechnicalTicket::with([
            'customer', 'project', 'opportunity', 'sale', 'supplier', 
            'assignedTo', 'creator', 'teamLead', 'supportLogs.user', 'attachments.uploader', 
            'assignedEngineers', 'activeEngineers', 'formerEngineers'
        ])->findOrFail($id);

        if (!$ticket->canUserView(auth()->user())) {
            abort(403, 'Bạn không có quyền xem ticket kỹ thuật này.');
        }

        $canComment = $ticket->canUserComment(auth()->user());
        $canUpdateProgress = $ticket->canUserUpdateProgress(auth()->user());
        $canAttachFile = $ticket->canUserAttachFile(auth()->user());
        $canHandover = $ticket->canUserHandover(auth()->user());
        $canComplete = $ticket->canUserComplete(auth()->user());
        $canEditContent = $ticket->canUserEditContent(auth()->user());
        $canRequestClose = $ticket->canUserRequestClose(auth()->user());
        $isReadOnly = !$canComment && !$canUpdateProgress;

        $engineers = $this->getTechnicalEngineers();
        // Bàn giao: chỉ liệt kê tài khoản Kỹ sư
        $handoverEngineers = $this->getHandoverEngineers();

        $leads = $this->getTechnicalLeads($ticket);

        $customers = Customer::orderBy('name')->get();

        // Categorized Document Types
        $documentTypes = [
            'biên bản mượn thiết bị' => 'Biên bản mượn thiết bị',
            'biên bản bàn giao' => 'Biên bản bàn giao',
            'biên bản nghiệm thu' => 'Biên bản nghiệm thu',
            'BOM' => 'Bản chào giá / BOM thiết bị',
            'Datasheet' => 'Datasheet sản phẩm',
            'Spec' => 'Specification (Thông số kỹ thuật)',
            'HLD/LLD' => 'Thiết kế HLD/LLD',
            'Proposal' => 'Đề xuất giải pháp (Proposal)',
            'Slide' => 'Slide trình bày / Demo',
            'File cấu hình' => 'File cấu hình hệ thống',
            'Logs' => 'Logs thiết bị / lỗi',
            'hình ảnh hiện trường' => 'Hình ảnh hiện trường',
            'Plan/Báo cáo PoC' => 'Kế hoạch / Báo cáo PoC',
            'tài liệu hướng dẫn' => 'Tài liệu hướng dẫn sử dụng',
            'Khác' => 'Tài liệu khác',
        ];

        return view('technical.tickets.show', compact('ticket', 'engineers', 'handoverEngineers', 'leads', 'documentTypes', 'customers', 'canComment', 'canUpdateProgress', 'canAttachFile', 'canHandover', 'canComplete', 'canEditContent', 'canRequestClose', 'isReadOnly'));
    }

    public function edit($id)
    {
        if (!Gate::allows('edit_technical_tickets')) {
            abort(403, 'Bạn không có quyền chỉnh sửa ticket kỹ thuật.');
        }

        $ticket = TechnicalTicket::with('assignedEngineers')->findOrFail($id);

        if (in_array($ticket->status, ['in_progress', 'waiting', 'completed', 'closed'])) {
            abort(403, 'Ticket đã chuyển sang trạng thái "' . $ticket->status_label . '", không được phép chỉnh sửa.');
        }

        // TECH 8: Sales không sửa ticket đã gửi
        if (!$ticket->canUserEditContent(auth()->user())) {
            abort(403, 'Ticket đã gửi không được chỉnh sửa. Nếu cần thay đổi, vui lòng tạo ticket mới và gửi "Yêu cầu đóng ticket" cũ cho Kỹ thuật.');
        }

        $currentUserId = auth()->id();
        $isManagerOrAdmin = auth()->user()->hasAnyRole(['super_admin', 'director', 'admin', 'sales_manager']);
        $isTechLeadRole = auth()->user()->hasRole('technical_lead');
        $isGroupLead = UserGroup::where('leader_id', $currentUserId)->exists();
        $isTicketTeamLead = ($ticket->team_lead_id === $currentUserId);
        $isTechnicalLead = $isTicketTeamLead || $isManagerOrAdmin || $isTechLeadRole || $isGroupLead;
        $isTeamLead = $isTechnicalLead;
        $isRequester = ($ticket->created_by === $currentUserId);
        $isSalesOwner = ($ticket->sales_owner_id === $currentUserId);
        $isAssignedEngineer = $ticket->assignedEngineers()->where('users.id', $currentUserId)->exists();

        if ($ticket->isLeaderOnly()) {
            if (!$isTeamLead && !$isRequester && !$isSalesOwner && !$isAssignedEngineer) {
                abort(403, 'Bạn không có quyền chỉnh sửa ticket này. Đối với các loại ticket chỉ Leader tiếp nhận, bạn chỉ được phép chỉnh sửa khi được phân công.');
            }
        }
        $customers = Customer::orderBy('name')->get();
        $projects = $this->getProjectsForTicketUser($ticket->project_id);
        $opportunities = Opportunity::orderBy('name')->get();
        $sales = Sale::orderBy('code')->get();
        $suppliers = Supplier::orderBy('name')->get(); // Vendors
        $engineers = $this->getTechnicalEngineers();
$users = User::where('status', 'active')->orderBy('name')->get();
        
        $userGroups = UserGroup::where('status', 'active')->with(['leader', 'members'])->orderBy('name')->get();
        $leads = $this->getTechnicalLeads($ticket);

        $departments = User::whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->pluck('department');

        return view('technical.tickets.edit', compact('ticket', 'customers', 'projects', 'opportunities', 'sales', 'suppliers', 'engineers', 'users', 'userGroups', 'leads', 'departments', 'isTechnicalLead'));
    }

    public function update(Request $request, $id)
    {
        if (!Gate::allows('edit_technical_tickets')) {
            abort(403, 'Bạn không có quyền chỉnh sửa ticket kỹ thuật.');
        }

        // Normalize assigned_to to array if single value
        if ($request->has('assigned_to') && !is_array($request->assigned_to)) {
            $request->merge(['assigned_to' => array_filter([$request->assigned_to])]);
        }

        if ($request->has('co_lead_ids') && !is_array($request->co_lead_ids)) {
            $request->merge(['co_lead_ids' => array_filter([$request->co_lead_ids])]);
        }

        $request->validate([
            'title' => 'required|string|max:255',
            'work_type' => 'required|string',
            'priority' => 'required|string|in:high,medium',
            'team_lead_id' => 'required|exists:users,id',
            'status' => 'nullable|string',
            'customer_id' => 'nullable|exists:customers,id',
            'project_id' => 'nullable|exists:projects,id',
            'opportunity_id' => 'nullable|exists:opportunities,id',
            'sale_id' => 'nullable|exists:sales,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'supplier_ids' => 'nullable|array',
            'supplier_ids.*' => 'exists:suppliers,id',
            'assigned_to' => 'nullable|array',
            'assigned_to.*' => 'exists:users,id',
            'sla_deadline' => 'nullable|date',
            'description' => 'nullable|string',
            'sales_owner_id' => 'nullable|exists:users,id',
            'user_group_id' => 'nullable|exists:user_groups,id',
            'co_lead_ids' => 'nullable|array',
            'co_lead_ids.*' => 'exists:users,id',
            'department' => 'nullable|string|max:255',
            'project_name' => 'nullable|string|max:255',
            'solution' => 'nullable|string',
            'ticket_details' => 'nullable|array',
        ], [
            'team_lead_id.required' => 'Vui lòng chọn Trưởng nhóm (Lead chính) phụ trách quản lý ticket này.',
            'team_lead_id.exists' => 'Trưởng nhóm được chọn không hợp lệ.',
        ]);
        $this->validateTicketDetails($request);

        $ticket = TechnicalTicket::findOrFail($id);

        if (in_array($ticket->status, ['in_progress', 'waiting', 'completed', 'closed'])) {
            abort(403, 'Ticket đã chuyển sang trạng thái "' . $ticket->status_label . '", không được phép chỉnh sửa.');
        }

        // TECH 8: Sales không sửa ticket đã gửi
        if (!$ticket->canUserEditContent(auth()->user())) {
            abort(403, 'Ticket đã gửi không được chỉnh sửa. Nếu cần thay đổi, vui lòng tạo ticket mới và gửi "Yêu cầu đóng ticket" cũ cho Kỹ thuật.');
        }

        $currentUserId = auth()->id();
        $isRequester = ($ticket->created_by === $currentUserId);
        $isTicketTeamLead = ($ticket->team_lead_id === $currentUserId);
        $isCoLead = is_array($ticket->co_lead_ids) && in_array($currentUserId, $ticket->co_lead_ids);
          $isManagerOrAdmin = auth()->user()->hasAnyRole(['super_admin', 'director', 'sales_manager']);
        $isTechLeadRole = auth()->user()->hasRole('technical_lead');
        $isGroupLead = UserGroup::where('leader_id', $currentUserId)->exists();
        $isTeamLead = $isTicketTeamLead || $isCoLead || $isManagerOrAdmin || $isTechLeadRole || $isGroupLead;
        $isAssignedEngineer = $ticket->assignedEngineers()->where('users.id', $currentUserId)->exists();
        $isTechStaff = auth()->user()->can('manage_technical_support_logs') || auth()->user()->can('edit_technical_tickets');

        // Check overall edit permission
        if (!$isRequester && !$isAssignedEngineer && !$isTeamLead && !$isTechStaff) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['general' => 'Bạn không có quyền chỉnh sửa ticket này. Chỉ Người yêu cầu, Kỹ sư thực hiện, Team Lead hoặc Quản trị viên mới được phép chỉnh sửa.']);
        }

        // Constraint 1: When changing status to assigned or in_progress, must specify assigned_to
        $assignedIds = $request->assigned_to ? (array) $request->assigned_to : [];
        $this->ensureTechnicalEngineers($assignedIds, $ticket);
        $statusToCheck = $request->status ?? $ticket->status;
        if (in_array($statusToCheck, ['assigned', 'in_progress']) && empty($assignedIds)) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['assigned_to' => 'Trạng thái "' . ($statusToCheck === 'assigned' ? 'Đã phân công' : 'Đang thực hiện') . '" yêu cầu phải chỉ định Kỹ sư thực hiện.']);
        }

        // Check complete permission on status change
        if ($statusToCheck === 'completed' && !$ticket->canUserComplete(auth()->user())) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['status' => 'Bạn không có quyền chuyển trạng thái ticket sang Hoàn tất.']);
        }
        if ($statusToCheck === 'closed' && !$isTeamLead) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['status' => 'Chỉ Technical Team Lead hoặc Quản trị viên mới được phép Đóng ticket.']);
        }

        // Constraint 2: Self-Pickup & Assignment limits on update
        if (!$isTeamLead && !empty($assignedIds)) {
            if (count($assignedIds) > 1 || $assignedIds[0] != $currentUserId) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['assigned_to' => 'Chỉ Team Lead hoặc Quản trị viên mới có quyền phân công cho Kỹ sư khác. Kỹ sư chỉ được phép tự nhận (self-pickup) ticket cho chính mình.']);
            }
            
            if ($ticket->assigned_to != $assignedIds[0] && $ticket->isLeaderOnly()) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['assigned_to' => 'Đối với loại ticket này, chỉ Technical Team Lead hoặc Quản lý mới có quyền phân công. Kỹ sư không được phép tự nhận (self-pickup).']);
            }
        }

        // Constraint 2.5: Once assigned, only Team Lead can re-assign to someone else
        if (!$isTeamLead && $ticket->assignedEngineers()->exists()) {
            $existingIds = $ticket->assignedEngineers()->pluck('users.id')->toArray();
            sort($existingIds);
            sort($assignedIds);
            if ($existingIds !== $assignedIds) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['assigned_to' => 'Ticket này đã được nhận hoặc phân công cho Kỹ sư khác. Chỉ Technical Team Lead mới có quyền thay đổi Kỹ sư phụ trách.']);
            }
        }

        // Constraint 3: Phản hồi kết quả (Bước 6)
        if ($request->status === 'completed' && $ticket->status !== 'completed') {
            $hasLogs = $ticket->supportLogs()->exists();
            $hasAttachments = $ticket->attachments()->exists();
            $hasSolution = !empty($request->solution) || !empty($ticket->solution);
            
            if (!$hasLogs && !$hasAttachments && !$hasSolution) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['solution' => 'Để hoàn thành ticket (Bước 6: Phản hồi kết quả), bạn phải điền giải pháp kỹ thuật, viết nhật ký hỗ trợ (support log) hoặc đính kèm tài liệu bàn giao.']);
            }
        }

        // Constraint 4: Xác nhận hoàn tất (Bước 7)
        if ($ticket->status === 'completed' && $statusToCheck !== 'completed' && !$isRequester && !$isTeamLead) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['status' => 'Ticket đang ở trạng thái Hoàn thành. Chỉ Người yêu cầu hoặc Team Lead mới có quyền xác nhận điều chỉnh hoặc đóng ticket.']);
        }

        // Constraint 5: Đóng Ticket (Bước 8)
        if ($statusToCheck === 'closed' && $ticket->status !== 'closed' && !$isTeamLead) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['status' => 'Chỉ Technical Team Lead hoặc Quản trị viên mới được phép chuyển trạng thái Đóng (Closed) ticket.']);
        }

        $data = $request->all();
        $supplierIds = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('supplier_ids', [])))));
        if (empty($supplierIds) && $request->filled('supplier_id')) {
            $supplierIds = [(int) $request->input('supplier_id')];
        }
        $data['supplier_ids'] = !empty($supplierIds) ? $supplierIds : null;
        $data['supplier_id'] = $supplierIds[0] ?? null;

        // Preserve status if not submitted
        if (!isset($data['status'])) {
            $data['status'] = $ticket->status;
        }

        // If assigned to an engineer and status is default (open), switch to assigned automatically
        if (!empty($assignedIds) && $data['status'] === 'open') {
            $data['status'] = 'assigned';
        }

        // Calculate SLA if blank or if priority changed and SLA was blank or matches previous auto-calculation
        if (empty($data['sla_deadline'])) {
            $data['sla_deadline'] = TechnicalTicket::calculateSlaDeadline($data['priority'], $ticket->created_at);
        }

        // Handle timestamps on resolution
        if (in_array($data['status'], ['completed', 'closed'])) {
            if (!in_array($ticket->status, ['completed', 'closed'])) {
                $data['resolved_at'] = Carbon::now();
            }
        } else {
            $data['resolved_at'] = null;
        }

        if (!$isTeamLead) {
            $data['co_lead_ids'] = $ticket->co_lead_ids;
            if (empty($assignedIds)) {
                $assignedIds = $ticket->assignedEngineers()->pluck('users.id')->toArray();
                $data['assigned_to'] = $ticket->assigned_to;
            }
        }

        $data['assigned_to'] = !empty($assignedIds) ? $assignedIds[0] : null;

        // Normalize POC devices if present
        if (isset($data['ticket_details']['poc_devices']) && is_array($data['ticket_details']['poc_devices'])) {
            $filteredDevices = [];
            foreach ($data['ticket_details']['poc_devices'] as $dev) {
                if (!empty($dev['name'])) {
                    $filteredDevices[] = [
                        'name' => trim($dev['name']),
                        'quantity' => max(1, intval($dev['quantity'] ?? 1)),
                        'note' => trim($dev['note'] ?? ''),
                    ];
                }
            }
            $data['ticket_details']['poc_devices'] = $filteredDevices;
            if (!empty($filteredDevices)) {
                $data['ticket_details']['poc_model'] = implode(', ', array_filter(array_column($filteredDevices, 'name')));
                $data['ticket_details']['poc_quantity'] = array_sum(array_column($filteredDevices, 'quantity'));
            }
        }

        // Resolve customer_id, project_name, and sales_owner_id automatically from system links
        if (!empty($data['project_id'])) {
            $project = \App\Models\Project::find($data['project_id']);
            if ($project) {
                if (empty($data['customer_id'])) {
                    $data['customer_id'] = $project->customer_id;
                }
                if (empty($data['project_name'])) {
                    $data['project_name'] = $project->name;
                }
                if (empty($data['sales_owner_id'])) {
                    $data['sales_owner_id'] = $project->manager_id;
                }
            }
        }
        if (empty($data['customer_id']) && !empty($data['opportunity_id'])) {
            $opportunity = \App\Models\Opportunity::find($data['opportunity_id']);
            if ($opportunity) {
                $data['customer_id'] = $opportunity->customer_id;
            }
        }
        if (empty($data['customer_id']) && !empty($data['sale_id'])) {
            $sale = \App\Models\Sale::find($data['sale_id']);
            if ($sale) {
                $data['customer_id'] = $sale->customer_id;
            }
        }

        $previousAssignedIds = $ticket->assignedEngineers()->pluck('users.id')->toArray();
        $ticket->update($data);
        $ticket->assignedEngineers()->sync($assignedIds);

        // Find newly assigned engineers (in $assignedIds but not in $previousAssignedIds)
        $newlyAssignedIds = array_diff($assignedIds, $previousAssignedIds);
        foreach ($newlyAssignedIds as $engId) {
            \App\Models\Notification::create([
                'user_id' => $engId,
                'type' => 'technical_ticket',
                'title' => 'Phân công Ticket Kỹ thuật',
                'message' => "Bạn đã được phân công phụ trách ticket: {$ticket->code} - {$ticket->title}",
                'link' => route('technical-tickets.show', $ticket->id),
                'icon' => 'exclamation-circle',
                'color' => 'green',
                'is_read' => false,
            ]);
        }

        return redirect()->route('technical-tickets.show', $ticket->id)
            ->with('success', 'Cập nhật ticket kỹ thuật thành công.');
    }

    /**
     * Remove the specified technical ticket.
     */
    public function destroy($id)
    {
        if (!Gate::allows('delete_technical_tickets')) {
            abort(403, 'Bạn không có quyền xóa ticket kỹ thuật.');
        }

        $ticket = TechnicalTicket::findOrFail($id);

        if (!in_array($ticket->status, ['open', 'assigned'])) {
            abort(403, 'Ticket đã chuyển sang trạng thái "' . $ticket->status_label . '", không được phép xóa.');
        }
        
        // Delete attachments from storage
        foreach ($ticket->attachments as $attachment) {
            Storage::delete($attachment->file_path);
            $attachment->delete();
        }

        $ticket->delete();

        return redirect()->route('technical-tickets.index')
            ->with('success', 'Xóa ticket kỹ thuật thành công.');
    }

    public function uploadAttachment(Request $request, $id)
    {
        $ticket = TechnicalTicket::findOrFail($id);

        if (!$ticket->canUserAttachFile(auth()->user())) {
            abort(403, 'Bạn chỉ có quyền xem ticket này, không được phép tải lên tài liệu.');
        }

        $request->validate([
            'files' => 'required|array',
            'files.*' => 'file|max:20480', // Max 20MB per file
            'document_type' => 'required|string',
        ]);

        $uploadedCount = 0;

        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                if ($file->isValid()) {
                    $originalName = $file->getClientOriginalName();
                    $path = $file->storeAs(
                        'technical_tickets/' . $ticket->id,
                        time() . '_' . uniqid() . '_' . $originalName
                    );

                    TechnicalTicketAttachment::create([
                        'technical_ticket_id' => $ticket->id,
                        'file_path' => $path,
                        'file_name' => $originalName,
                        'file_size' => $file->getSize(),
                        'document_type' => $request->input('document_type'),
                        'uploaded_by' => Auth::id(),
                        'is_initial' => false,
                    ]);
                    $uploadedCount++;
                }
            }
        }

        if ($uploadedCount > 0) {
            return redirect()->back()->with('success', "Tải lên thành công {$uploadedCount} tài liệu.");
        }

        return redirect()->back()->with('error', 'Không có tài liệu tải lên nào hợp lệ.');
    }

    /**
     * Download a ticket attachment.
     */
    public function downloadAttachment($ticketId, $attachmentId)
    {
        if (!Gate::allows('view_technical_tickets')
            && !TechnicalTicket::findOrFail($ticketId)->canUserView(auth()->user())) {
            abort(403);
        }

        $attachment = TechnicalTicketAttachment::where('technical_ticket_id', $ticketId)
            ->findOrFail($attachmentId);

        if (!Storage::exists($attachment->file_path)) {
            abort(404, 'Tài liệu không tồn tại trên hệ thống.');
        }

        return Storage::download($attachment->file_path, $attachment->file_name);
    }

    /**
     * Delete a ticket attachment.
     */
    public function deleteAttachment($ticketId, $attachmentId)
    {
        abort(403, 'Tài liệu đính kèm trên ticket kỹ thuật không được phép xóa.');
    }

    /**
     * Quick progress update (status and solution).
     */
    public function updateProgress(Request $request, $id)
    {
        $ticket = TechnicalTicket::findOrFail($id);

        $currentUserId = auth()->id();
        $isRequester = ($ticket->created_by === $currentUserId);
        $isManagerOrAdmin = auth()->user()->hasAnyRole(['super_admin', 'director', 'sales_manager']);
        $isTechLeadRole = auth()->user()->hasRole('technical_lead');
        $isTicketTeamLead = in_array((int) $currentUserId, $ticket->getAllLeadIds());
        $isTeamLead = $isTicketTeamLead || $isManagerOrAdmin || $isTechLeadRole;

        // Determine action first to apply correct permission check
        $action = $request->input('action', 'update_solution');

        // For progress updates (update_solution), only active assignees or leads can do it
        if ($action === 'update_solution') {
            if (!$ticket->canUserUpdateProgress(auth()->user())) {
                return redirect()->back()
                    ->withErrors(['general' => 'Bạn không có quyền cập nhật tiến độ cho ticket này (chỉ Kỹ sư đang thực hiện hoặc Lead mới có quyền).']);
            }
        } elseif ($action === 'confirm_complete') {
            // TECH 2: kỹ sư được phân công / Lead của ticket luôn có quyền hoàn thành
            if (!$ticket->canUserComplete(auth()->user()) && !auth()->user()->hasAnyRole(['super_admin', 'director'])) {
                return redirect()->back()
                    ->withErrors(['general' => 'Bạn không có quyền bấm hoàn thành ticket kỹ thuật.']);
            }
            if (!$isRequester && !auth()->user()->hasAnyRole(['super_admin', 'director']) && !$isTechLeadRole
                && !$ticket->isActiveAssignee(auth()->user()) && !in_array((int) $currentUserId, $ticket->getAllLeadIds())) {
                return redirect()->back()
                    ->withErrors(['general' => 'Bạn không có quyền thực hiện hành động này.']);
            }
        } elseif ($action === 'request_close') {
            if (!$ticket->canUserRequestClose(auth()->user())) {
                return redirect()->back()
                    ->withErrors(['general' => 'Chỉ người tạo / Sales phụ trách mới được gửi yêu cầu đóng ticket.']);
            }
        } elseif ($action === 'close_ticket') {
            $canCloseCompletedTicket = $isTeamLead || ($ticket->status === 'completed' && $ticket->isActiveAssignee(auth()->user()));
            if (!$canCloseCompletedTicket) {
                abort(403, 'Chỉ Technical Team Lead, Kỹ sư đang phụ trách (khi đã Hoàn thành) hoặc Quản trị viên mới được phép Đóng ticket.');
            }
        } else {
            if (!$ticket->canUserUpdateProgress(auth()->user())) {
                return redirect()->back()
                    ->withErrors(['general' => 'Bạn không có quyền chỉnh sửa ticket này.']);
            }
        }

        if ($action === 'update_solution') {
            $request->validate([
                'solution' => 'nullable|string',
            ]);

            $data = ['solution' => $request->solution];

            // If engineer checked "completed" checkbox → mark completed and notify sales to review & close
            if ($request->has('is_completed') && $request->is_completed == 1) {
                if (!$ticket->canUserComplete(auth()->user())) {
                    return redirect()->back()
                        ->withErrors(['general' => 'Bạn không có quyền đánh dấu hoàn thành ticket kỹ thuật.']);
                }
                $data['status'] = 'completed';
                $data['resolved_at'] = Carbon::now();

                // Log to discussion
                $commentText = "[Hoàn thành kỹ thuật] Kỹ sư đã xử lý xong công việc kỹ thuật.";
                if ($request->solution) {
                    $commentText .= "\nPhương án xử lý: " . $request->solution;
                }
                TechnicalTicketComment::create([
                    'technical_ticket_id' => $ticket->id,
                    'user_id' => $currentUserId,
                    'comment' => $commentText,
                ]);

                // Notify Sales / Requester / Owner / Tech Lead to review and close ticket
                $leadIds = $ticket->getAllLeadIds();
                if (empty($leadIds)) {
                    $leadIds = User::where('status', 'active')
                        ->whereHas('roles', fn ($q) => $q->where('slug', 'technical_lead'))
                        ->pluck('id')->all();
                }
                $salesNotifyIds = array_filter(array_unique(array_merge([$ticket->created_by, $ticket->sales_owner_id, $ticket->team_lead_id], $leadIds)));
                foreach ($salesNotifyIds as $notifyUserId) {
                    if ($notifyUserId && $notifyUserId !== $currentUserId) {
                        \App\Models\Notification::create([
                            'user_id' => $notifyUserId,
                            'type' => 'technical_ticket_completed',
                            'title' => 'Ticket Kỹ thuật đã hoàn thành',
                            'message' => "Kỹ sư đã hoàn thành xử lý ticket: {$ticket->code} - {$ticket->title}. Vui lòng xem xét và Đóng (Close) ticket.",
                            'link' => route('technical-tickets.show', $ticket->id),
                            'icon' => 'check-circle',
                            'color' => 'green',
                            'is_read' => false,
                        ]);
                    }
                }
            } elseif ($request->has('is_waiting') && $request->is_waiting == 1) {
                // Waiting for Customer/Partner/Vendor
                $data['status'] = 'waiting';

                $commentText = "[Cập nhật tiến độ] Chuyển sang trạng thái Chờ phản hồi từ Khách hàng / Đối tác / Nhà cung cấp.";
                if ($request->solution) {
                    $commentText .= "\nPhương án xử lý: " . $request->solution;
                }
                TechnicalTicketComment::create([
                    'technical_ticket_id' => $ticket->id,
                    'user_id' => $currentUserId,
                    'comment' => $commentText,
                ]);
            } else {
                // If it is currently open/assigned/waiting, promote to in_progress
                if (in_array($ticket->status, ['open', 'assigned', 'waiting'])) {
                    $data['status'] = 'in_progress';
                }

                // Log solution update to discussion
                if ($request->solution) {
                    TechnicalTicketComment::create([
                        'technical_ticket_id' => $ticket->id,
                        'user_id' => $currentUserId,
                        'comment' => "[Cập nhật tiến độ] Cập nhật phương án xử lý:\n" . $request->solution,
                    ]);
                }
            }

            $ticket->update($data);
            return redirect()->back()->with('success_swal', 'Cập nhật tiến độ ticket thành công.');

        } elseif ($action === 'confirm_complete') {
            // Step 7: Requester confirms → Completed
            $ticket->update([
                'status' => 'completed',
                'resolved_at' => $ticket->resolved_at ?? \Carbon\Carbon::now(),
            ]);

            TechnicalTicketComment::create([
                'technical_ticket_id' => $ticket->id,
                'user_id' => $currentUserId,
                'comment' => '[Xác nhận hoàn tất] Người yêu cầu đã xác nhận kết quả xử lý hoàn tất.',
            ]);

            return redirect()->back()->with('success_swal', 'Xác nhận hoàn tất ticket thành công.');

        } elseif ($action === 'request_close') {
            // TECH 8: Sales không sửa ticket đã gửi -> tạo ticket mới và yêu cầu Kỹ thuật đóng ticket cũ
            $request->validate([
                'close_reason' => 'required|string|max:2000',
                'replacement_code' => 'nullable|string|max:50',
            ], ['close_reason.required' => 'Vui lòng nhập lý do yêu cầu đóng ticket.']);

            $commentText = "[Yêu cầu đóng ticket] Lý do: " . $request->close_reason;
            if ($request->filled('replacement_code')) {
                $commentText .= "\nTicket thay thế: " . $request->replacement_code;
            }
            TechnicalTicketComment::create([
                'technical_ticket_id' => $ticket->id,
                'user_id' => $currentUserId,
                'comment' => $commentText,
            ]);

            $notifyIds = array_merge($ticket->getAllLeadIds(), $ticket->activeEngineers->pluck('id')->all());
            if (empty($ticket->getAllLeadIds())) {
                $notifyIds = array_merge($notifyIds, User::where('status', 'active')
                    ->whereHas('roles', fn ($q) => $q->where('slug', 'technical_lead'))->pluck('id')->all());
            }
            foreach (array_unique(array_filter($notifyIds)) as $notifyUserId) {
                if ((int) $notifyUserId === (int) $currentUserId) {
                    continue;
                }
                \App\Models\Notification::create([
                    'user_id' => $notifyUserId,
                    'type' => 'technical_ticket',
                    'title' => 'Yêu cầu đóng Ticket Kỹ thuật',
                    'message' => auth()->user()->name . " yêu cầu đóng ticket {$ticket->code} - {$ticket->title}. Lý do: " . \Illuminate\Support\Str::limit($request->close_reason, 150),
                    'link' => route('technical-tickets.show', $ticket->id),
                    'icon' => 'folder-closed',
                    'color' => 'orange',
                    'is_read' => false,
                ]);
            }

            return redirect()->back()->with('success_swal', 'Đã gửi yêu cầu đóng ticket cho Kỹ thuật.');

        } elseif ($action === 'close_ticket') {
            // Step 8: Tech Lead / Kỹ sư phụ trách (khi đã hoàn thành) / Quản trị đóng ticket
            $canCloseCompletedTicket = $isTeamLead || ($ticket->status === 'completed' && $ticket->isActiveAssignee(auth()->user()));
            if (!$canCloseCompletedTicket) {
                abort(403, 'Chỉ Technical Team Lead, Kỹ sư đang phụ trách (khi đã Hoàn thành) hoặc Quản trị viên mới được phép Đóng ticket.');
            }

            $ticket->update([
                'status' => 'closed',
                'resolved_at' => $ticket->resolved_at ?? \Carbon\Carbon::now(),
            ]);

            TechnicalTicketComment::create([
                'technical_ticket_id' => $ticket->id,
                'user_id' => $currentUserId,
                'comment' => '[Đóng Ticket] Ticket đã được đóng bởi Technical Team Lead / Quản trị viên.',
            ]);

            $requesterIds = array_unique(array_filter([$ticket->created_by, $ticket->sales_owner_id]));
            foreach ($requesterIds as $reqId) {
                if ((int) $reqId === (int) $currentUserId) {
                    continue;
                }
                \App\Models\Notification::create([
                    'user_id' => $reqId,
                    'type' => 'technical_ticket_closed',
                    'title' => 'Ticket Kỹ thuật đã đóng',
                    'message' => "Ticket {$ticket->code} - {$ticket->title} đã được Tech Lead xác nhận đóng (Closed).",
                    'link' => route('technical-tickets.show', $ticket->id),
                    'icon' => 'folder-closed',
                    'color' => 'gray',
                    'is_read' => false,
                ]);
            }

            return redirect()->back()->with('success_swal', 'Đóng ticket thành công.');
        }

        return redirect()->back()->with('error_swal', 'Hành động không hợp lệ.');
    }

    /**
     * Store a comment on a technical ticket.
     */
    public function storeComment(Request $request, $id)
    {
        $ticket = TechnicalTicket::with(['activeEngineers', 'formerEngineers'])->findOrFail($id);

        if (!$ticket->canUserComment(auth()->user())) {
            abort(403, 'Bạn chỉ có quyền xem ticket này, không được phép gửi trao đổi.');
        }

        $request->validate([
            'comment' => 'required|string',
        ]);

        $comment = TechnicalTicketComment::create([
            'technical_ticket_id' => $ticket->id,
            'user_id' => Auth::id(),
            'comment' => $request->comment,
        ]);

        // Gửi thông báo cho tất cả người liên quan đến ticket
        try {
            app(NotificationService::class)->notifyTechnicalTicketComment($ticket, $comment, Auth::id());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Failed sending technical ticket comment notification: ' . $e->getMessage());
        }

        return redirect()->route('technical-tickets.show', ['technical_ticket' => $ticket->id, 'tab' => 'comments'])
            ->with('success_swal', 'Gửi ý kiến trao đổi thành công.');
    }

    /**
     * Handover (Bàn giao) ticket to new engineers / leads.
     */
    public function handover(Request $request, $id)
    {
        $ticket = TechnicalTicket::findOrFail($id);

        if (!$ticket->canUserHandover(auth()->user())) {
            abort(403, 'Bạn không có quyền thực hiện bàn giao ticket này.');
        }

        $request->validate([
            'assigned_to' => 'required|array|min:1',
            'assigned_to.*' => 'exists:users,id',
            'new_team_lead_id' => 'nullable|exists:users,id',
            'new_co_lead_ids' => 'nullable|array',
            'new_co_lead_ids.*' => 'exists:users,id',
            'handover_note' => 'nullable|string',
        ]);

        $currentUserId = auth()->id();
        $newAssignedIds = array_map('intval', (array)$request->assigned_to);

        // TECH 9: chỉ bàn giao cho tài khoản Kỹ sư đang hoạt động
        $validIds = $this->getHandoverEngineers()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $invalidIds = array_diff($newAssignedIds, $validIds);
        if (!empty($invalidIds)) {
            return redirect()->back()
                ->withErrors(['assigned_to' => 'Kỹ sư mới tiếp nhận phải là tài khoản Kỹ sư đang hoạt động: ' . User::whereIn('id', $invalidIds)->pluck('name')->implode(', ')]);
        }

        // Get current active engineer IDs
        $currentActiveIds = $ticket->activeEngineers->pluck('id')->toArray();
        if (empty($currentActiveIds) && $ticket->assigned_to) {
            $currentActiveIds = [(int)$ticket->assigned_to];
        }

        // Deactivate current active engineers who are not in newAssignedIds
        $toDeactivate = array_diff($currentActiveIds, $newAssignedIds);
        foreach ($toDeactivate as $oldId) {
            \DB::table('technical_ticket_engineers')
                ->where('technical_ticket_id', $ticket->id)
                ->where('user_id', $oldId)
                ->update([
                    'is_active' => false,
                    'handed_over_at' => Carbon::now(),
                    'handed_over_by' => $currentUserId,
                    'handover_note' => $request->handover_note,
                    'updated_at' => Carbon::now(),
                ]);
        }

        // Attach or activate new assignees
        foreach ($newAssignedIds as $newId) {
            $exists = \DB::table('technical_ticket_engineers')
                ->where('technical_ticket_id', $ticket->id)
                ->where('user_id', $newId)
                ->first();
            
            if ($exists) {
                \DB::table('technical_ticket_engineers')
                    ->where('technical_ticket_id', $ticket->id)
                    ->where('user_id', $newId)
                    ->update([
                        'is_active' => true,
                        'updated_at' => Carbon::now(),
                    ]);
            } else {
                \DB::table('technical_ticket_engineers')->insert([
                    'technical_ticket_id' => $ticket->id,
                    'user_id' => $newId,
                    'is_active' => true,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);
            }
        }

        $updateData = [
            'assigned_to' => $newAssignedIds[0] ?? null,
        ];
        if ($ticket->status === 'open' && !empty($newAssignedIds)) {
            $updateData['status'] = 'assigned';
        }

        if ($request->filled('new_team_lead_id')) {
            $updateData['team_lead_id'] = $request->new_team_lead_id;
        }
        if ($request->has('new_co_lead_ids')) {
            $updateData['co_lead_ids'] = array_map('intval', (array)$request->new_co_lead_ids);
        }

        $ticket->update($updateData);

        $newUsers = User::whereIn('id', $newAssignedIds)->pluck('name')->toArray();
        $oldUsers = User::whereIn('id', $toDeactivate)->pluck('name')->toArray();
        $oldText = !empty($oldUsers) ? implode(', ', $oldUsers) : 'Kỹ sư cũ';
        $newText = implode(', ', $newUsers);

        // Log discussion comment
        $commentText = "[Bàn giao Ticket] Bàn giao từ {$oldText} sang Kỹ sư phụ trách mới: {$newText}.";
        if (filled($request->handover_note)) {
            $commentText .= "\nNội dung / Ghi chú bàn giao: " . $request->handover_note;
        }
        TechnicalTicketComment::create([
            'technical_ticket_id' => $ticket->id,
            'user_id' => $currentUserId,
            'comment' => $commentText,
        ]);

        // Notify new assignees
        foreach ($newAssignedIds as $engId) {
            if ($engId !== $currentUserId) {
                \App\Models\Notification::create([
                    'user_id' => $engId,
                    'type' => 'technical_ticket_handover',
                    'title' => 'Bàn giao Ticket Kỹ thuật',
                    'message' => "Bạn đã nhận bàn giao ticket: {$ticket->code} - {$ticket->title}",
                    'link' => route('technical-tickets.show', $ticket->id),
                    'icon' => 'exchange-alt',
                    'color' => 'blue',
                    'is_read' => false,
                ]);
            }
        }

        return redirect()->route('technical-tickets.show', $ticket->id)
            ->with('success_swal', 'Đã bàn giao ticket thành công cho Kỹ sư mới.');
    }

    /**
     * Get list of projects visible for the current user when creating/editing/filtering technical tickets.
     * For sales accounts, only show projects they registered (manager_id = auth id).
     */
    protected function getProjectsForTicketUser(?int $includeProjectId = null)
    {
        $user = auth()->user();
        if (!$user) {
            return collect();
        }

        $isPrivilegedUser = $user->hasAnyRole([
            'super_admin', 'director', 'technical_lead', 'technical_engineer', 
            'admin', 'purchase_manager', 'purchase_staff'
        ]);
        $isSales = $user->hasAnyRole(['sales_staff', 'sales_manager', 'sales']) || in_array($user->department, ['Sales', 'Phòng Kinh doanh', 'Kinh doanh', 'BU1', 'BU2', 'BU3']);

        if (!$isPrivilegedUser || $isSales) {
            return Project::where(function ($q) use ($user, $includeProjectId) {
                $q->where('manager_id', $user->id);
                if ($includeProjectId) {
                    $q->orWhere('id', $includeProjectId);
                }
            })->orderBy('name')->get();
        }

        return Project::orderBy('name')->get();
    }

    /**
     * Get list of technical leads (for primary lead and co-leads).
     * Strictly restricted to technical roles and technical groups.
     */
    protected function getTechnicalLeads($ticket = null)
    {
        $leads = User::where('status', 'active')
            ->where(function($q) {
                $q->whereHas('roles', function($rq) {
                    $rq->whereIn('slug', ['technical_lead']);
                })->orWhereHas('leadingGroups', function($gq) {
                    $gq->where(function($sq) {
                        $sq->where('department', 'like', '%kỹ thuật%')
                           ->orWhere('department', 'like', '%technical%')
                           ->orWhere('name', 'like', '%kỹ thuật%')
                           ->orWhere('name', 'like', '%technical%')
                           ->orWhereHas('members.roles', function($mrq) {
                               $mrq->whereIn('slug', ['technical_lead', 'technical_engineer']);
                           });
                    });
                });
            })
            ->with(['userGroups:id,name,code', 'roles:id,name,slug'])
            ->orderBy('name')
            ->get();

        if ($leads->isEmpty()) {
            $leads = User::where('status', 'active')
                ->whereHas('roles', function($rq) {
                    $rq->whereIn('slug', ['technical_lead']);
                })
                ->with(['userGroups:id,name,code', 'roles:id,name,slug'])
                ->orderBy('name')
                ->get();
        }

        if ($ticket) {
            $selectedLeadIds = array_filter(array_merge([$ticket->team_lead_id], is_array($ticket->co_lead_ids) ? $ticket->co_lead_ids : []));
            if (!empty($selectedLeadIds)) {
                $existingLeads = User::whereIn('id', $selectedLeadIds)
                    ->with(['userGroups:id,name,code', 'roles:id,name,slug'])
                    ->get();
                $leads = $leads->merge($existingLeads)->unique('id')->sortBy('name')->values();
            }
        }

        return $leads;
    }

    /**
     * Danh sách nhận bàn giao: chỉ tài khoản có role Kỹ sư (technical_engineer) đang hoạt động.
     */
    protected function getHandoverEngineers()
    {
        return User::where('status', 'active')
            ->whereHas('roles', fn ($rq) => $rq->where('slug', 'technical_engineer'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    /**
     * TECH 9: Kỹ sư kỹ thuật đang hoạt động (role kỹ thuật hoặc thành viên nhóm Kỹ thuật).
     */
    protected function getTechnicalEngineers()
    {
        return TechnicalTicket::technicalStaffQuery()
            ->with(['userGroups:id,name,code', 'roles:id,name,slug'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Kỹ sư được phân công phải thuộc team/role kỹ thuật và đang hoạt động
     * (giữ nguyên các kỹ sư đã gán trước đó trên ticket).
     */
    protected function ensureTechnicalEngineers(array $assignedIds, ?TechnicalTicket $ticket = null): void
    {
        $assignedIds = array_map('intval', array_filter($assignedIds));
        if (empty($assignedIds)) {
            return;
        }
        $allowed = TechnicalTicket::technicalStaffQuery()->whereIn('users.id', $assignedIds)->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        if ($ticket) {
            $allowed = array_merge($allowed, $ticket->assignedEngineers()->pluck('users.id')->map(fn ($id) => (int) $id)->all());
        }
        $invalid = array_diff($assignedIds, $allowed);
        if (!empty($invalid)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'assigned_to' => 'Kỹ sư thực hiện phải là tài khoản thuộc team/role Kỹ thuật và đang hoạt động: ' . User::whereIn('id', $invalid)->pluck('name')->implode(', '),
            ]);
        }
    }

    /**
     * Loại ticket mà user có thể tự pickup (TECH 3-7).
     */
    protected function pickupWorkTypesFor(User $user): array
    {
        if (!$user->can('pickup_technical_tickets')) {
            return [];
        }

        return collect(TechnicalTicket::getSelfPickupWorkTypes())
            ->filter(fn ($type) => (new TechnicalTicket(['work_type' => $type]))->canUserPickup($user))
            ->values()
            ->all();
    }

    /**
     * TECH 10-12: Dữ liệu bắt buộc theo loại ticket.
     */
    protected function validateTicketDetails(Request $request): void
    {
        $rules = match ($request->input('work_type')) {
            'after_sales' => [
                'ticket_details.after_sales_contact' => 'required|string|max:255',
                'ticket_details.after_sales_serial' => 'required|string|max:1000',
                'ticket_details.after_sales_problem' => 'required|string',
            ],
            'training' => [
                'ticket_details.training_audience' => 'required|string',
                'ticket_details.training_format' => 'required|in:Online,Offline',
                'ticket_details.training_time' => 'required|date',
                'ticket_details.training_location' => 'required|string|max:500',
                'ticket_details.training_goal' => 'required|string',
            ],
            'event' => [
                'ticket_details.event_name' => 'required|string|max:255',
                'ticket_details.event_time' => 'required|date',
                'ticket_details.event_location' => 'required|string|max:500',
                'ticket_details.event_speaker' => 'required|in:Yes,No',
                'ticket_details.event_speaker_request' => 'required|string',
                'ticket_details.event_slide' => 'required|in:Yes,No',
                'ticket_details.event_material_info' => 'required|string',
            ],
            default => [],
        };
        if (empty($rules)) {
            return;
        }

        $request->validate($rules, [
            'required' => 'Vui lòng nhập :attribute.',
            'date' => ':attribute không hợp lệ.',
            'in' => ':attribute không hợp lệ.',
        ], [
            'ticket_details.after_sales_contact' => 'Người liên hệ',
            'ticket_details.after_sales_serial' => 'Serial Number',
            'ticket_details.after_sales_problem' => 'Mô tả vấn đề',
            'ticket_details.training_audience' => 'Đối tượng đào tạo',
            'ticket_details.training_format' => 'Hình thức đào tạo',
            'ticket_details.training_time' => 'Thời gian đào tạo',
            'ticket_details.training_location' => 'Địa điểm / Link đào tạo',
            'ticket_details.training_goal' => 'Nội dung / Mục tiêu đào tạo',
            'ticket_details.event_name' => 'Tên sự kiện',
            'ticket_details.event_time' => 'Thời gian sự kiện',
            'ticket_details.event_location' => 'Địa điểm sự kiện',
            'ticket_details.event_speaker' => 'Cử Speaker tham gia',
            'ticket_details.event_speaker_request' => 'Yêu cầu Speaker',
            'ticket_details.event_slide' => 'Chuẩn bị Slide trình bày',
            'ticket_details.event_material_info' => 'Thông tin tài liệu / slide liên quan',
        ]);
    }

    /**
     * Resolve default Technical Lead user if needed.
     */
    protected function resolveTechnicalLead(): ?User
    {
        return User::where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->where('slug', 'technical_lead'))
            ->first()
            ?: User::where('status', 'active')
                ->whereHas('leadingGroups', fn ($gq) => $gq->where('department', 'like', '%kỹ thuật%')->orWhere('name', 'like', '%kỹ thuật%'))
                ->first();
    }
}
