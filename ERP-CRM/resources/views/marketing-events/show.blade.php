@extends('layouts.app')
@include('marketing-events._delete-confirm-script')
@section('title', $marketingEvent->title ?? 'Chương trình Marketing')
@section('page-title', 'Chi tiết sự kiện Marketing')

@section('content')
@php
    // Permission check for approval actions
    $mktWorkflow  = \App\Models\ApprovalWorkflow::getForDocumentType('marketing_budget');
    $mktNextLevel = null;
    $canApprove   = false;
    if ($mktWorkflow && $marketingEvent->status === 'pending') {
        $pendingHist = \App\Models\ApprovalHistory::where('document_type', 'marketing_budget')
            ->where('document_id', $marketingEvent->id)
            ->where('action', 'pending')
            ->orderBy('level')->first();
        if ($pendingHist) {
            $mktNextLevel = $mktWorkflow->levels()->where('level', $pendingHist->level)->first();
            $canApprove   = $mktNextLevel?->canApprove(auth()->user(), $marketingEvent->budget ?? 0) ?? false;
        }
    }

    $isMarketingOrBOD = auth()->user()->hasRole('super_admin') || auth()->user()->hasRole('director') || auth()->user()->hasRole('marketing') || auth()->user()->hasRole('order_management');
    // Chỉ để XEM tab Ngân sách & Thanh toán: thêm Kế toán, Admin và người đang được giao duyệt ngân sách.
    // Các nút thao tác (nghiệm thu, quản lý khách mời...) vẫn dùng $isMarketingOrBOD.
    $canViewBudgetTab = $isMarketingOrBOD || auth()->user()->hasAnyRole(['admin', 'accountant']) || $canApprove;
    
    // Tính tổng tiền thanh toán đã hoàn thành chi
    $actualPaymentsCost = $marketingEvent->requests()
        ->whereHas('ticket', fn($q) => $q->where('type', 'payment'))
        ->where('status', 'completed')
        ->sum('amount');
    $effectiveActualCost = $marketingEvent->actual_cost ?? $actualPaymentsCost;
@endphp

@include('marketing-events.partials.complete-fund-picker')

<div id="mkt-page-root" class="space-y-5" x-data="{ 
    showReject: new URLSearchParams(window.location.search).get('reject') === '1',
    showCompleteModal: false,
    completeData: {
        eventId: {{ $marketingEvent->id }},
        eventTitle: {{ Js::from($marketingEvent->title) }},
        eventCode: {{ Js::from($marketingEvent->code) }},
        budget: {{ (float)($marketingEvent->budget ?? 0) }},
        actualCost: '{{ (int)($marketingEvent->actual_cost ?? $effectiveActualCost ?? 0) }}',
        sources: {{ Js::from(!empty($marketingEvent->actual_funding_sources) ? $marketingEvent->actual_funding_sources : (!empty($marketingEvent->funding_sources) ? $marketingEvent->funding_sources : [['name' => $marketingEvent->vendor?->name ?? 'Hãng tài trợ', 'type' => 'brand', 'planned_amount' => $marketingEvent->budget ?? 0, 'actual_amount' => $marketingEvent->budget ?? 0]])) }},
        varianceSource: '{{ $marketingEvent->variance_funding_source ?? 'Ngân sách công ty bù thêm' }}',
        varianceSalesName: {{ Js::from($marketingEvent->variance_sales_name ?? '') }},
        note: '{{ addslashes($marketingEvent->completion_note ?? '') }}'
    },
    init() {
        if (window.mktPrepareCompletionSources) window.mktPrepareCompletionSources(this.completeData.sources);
    },
    formatMoneyNumber(val) {
        if (!val && val !== 0) return '0';
        return Number(val).toLocaleString('vi-VN');
    },
    getCompletionTotalFunding() {
        return (this.completeData.sources || []).reduce((sum, s) => sum + (parseFloat(s.actual_amount) || 0), 0);
    },
    getCompletionVariance() {
        const actual = parseFloat(this.completeData.actualCost) || 0;
        const funding = this.getCompletionTotalFunding();
        return actual - funding;
    }
}">
    {{-- ── Workflow Progress Guide ── --}}
    @php
        $steps = [
            ['id' => 1, 'name' => 'Kế hoạch', 'icon' => 'fa-file-alt'],
            ['id' => 2, 'name' => 'Duyệt ngân sách', 'icon' => 'fa-check-double'],
            ['id' => 3, 'name' => 'Mở Ticket hỗ trợ', 'icon' => 'fa-ticket-alt'],
            ['id' => 4, 'name' => 'Nghiệm thu quyết toán', 'icon' => 'fa-flag-checkered'],
        ];

        // Determine current step logic
        $currentStep = 1;
        if ($marketingEvent->status === 'completed') {
            $currentStep = 5; // Hoàn tất toàn bộ
        } elseif ($marketingEvent->status === 'approved') {
            $currentStep = 3;
            if ($marketingEvent->tickets->count() > 0) {
                $allRequests = \App\Models\MarketingRequest::where('marketing_event_id', $marketingEvent->id)->get();
                $allCompleted = $allRequests->isNotEmpty() && $allRequests->every(fn($r) => $r->status === 'completed');
                if ($allCompleted) {
                    $currentStep = 4; // Sẵn sàng quyết toán
                }
            }
        } elseif ($marketingEvent->status === 'pending') {
            $currentStep = 2;
        }
    @endphp

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 overflow-x-auto">
        <div class="flex items-center justify-between min-w-[800px] relative">
            {{-- Background line --}}
            <div class="absolute top-5 left-0 w-full h-0.5 bg-gray-100 -z-0"></div>
            
            @foreach($steps as $step)
                @php
                    $isCompleted = $step['id'] < $currentStep;
                    $isActive = $step['id'] === $currentStep;
                    $isUpcoming = $step['id'] > $currentStep;
                @endphp
                <div class="relative z-10 flex flex-col items-center flex-1">
                    <div class="w-10 h-10 rounded-full flex items-center justify-center text-sm shadow-sm transition-all duration-300
                        {{ $isCompleted ? 'bg-emerald-500 text-white' : ($isActive ? 'bg-violet-600 text-white ring-4 ring-violet-100 scale-110' : 'bg-gray-50 text-gray-400 border border-gray-200') }}">
                        @if($isCompleted)
                            <i class="fas fa-check"></i>
                        @else
                            <i class="fas {{ $step['icon'] }}"></i>
                        @endif
                    </div>
                    <span class="mt-3 text-[10px] font-bold uppercase tracking-wider text-center px-1
                        {{ $isActive ? 'text-violet-600' : ($isCompleted ? 'text-emerald-600' : 'text-gray-400') }}">
                        {{ $step['name'] }}
                    </span>
                    @if($isActive)
                        <div class="mt-1 w-1 h-1 rounded-full bg-violet-600 animate-bounce"></div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- Rejection Warning --}}
    @if($marketingEvent->status === 'rejected' && $marketingEvent->rejection_reason)
    <div class="flex items-start gap-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-2xl">
        <div class="flex-shrink-0 w-10 h-10 bg-red-100 rounded-full flex items-center justify-center text-lg shadow-sm">
            <i class="fas fa-exclamation-circle"></i>
        </div>
        <div class="flex-1 min-w-0">
            <h4 class="font-bold text-red-800">Ngân sách bị từ chối</h4>
            <p class="text-sm mt-1 leading-relaxed"><strong>Lý do:</strong> {{ $marketingEvent->rejection_reason }}</p>
            <p class="text-xs mt-2 text-red-500 italic">Vui lòng kiểm tra lại thông tin, điều chỉnh và nhấn <strong>"Gửi duyệt lại"</strong> bên dưới.</p>
        </div>
    </div>
    @endif

    {{-- ── Header Card ────────────────────────────────────── --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        {{-- Color accent bar --}}
        <div class="h-1 w-full
            @if($marketingEvent->status === 'approved') bg-gradient-to-r from-emerald-400 to-teal-500
            @elseif($marketingEvent->status === 'pending') bg-gradient-to-r from-amber-400 to-orange-500
            @elseif($marketingEvent->status === 'rejected') bg-gradient-to-r from-red-400 to-rose-500
            @else bg-gradient-to-r from-violet-400 to-purple-600
            @endif">
        </div>

        <div class="p-5 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
            <div>
                <div class="flex items-center gap-3 flex-wrap">
                    <h1 class="text-2xl font-bold text-gray-800">
                        {{ $marketingEvent->title ?: 'Chương trình ' . $marketingEvent->code }}
                    </h1>
                    <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold {{ $marketingEvent->status_color }}">
                        @if($marketingEvent->status === 'approved') <i class="fas fa-check-circle shrink-0"></i>
                        @elseif($marketingEvent->status === 'pending') <i class="fas fa-clock shrink-0"></i>
                        @elseif($marketingEvent->status === 'rejected') <i class="fas fa-times-circle shrink-0"></i>
                        @else <i class="fas fa-file-alt shrink-0"></i>
                        @endif
                        <span>{{ $marketingEvent->status_label }}</span>
                    </span>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-800">
                        {{ $marketingEvent->code }}
                    </span>
                    @if($marketingEvent->is_public_to_sales)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <i class="fas fa-globe text-emerald-500"></i>
                            <span>Hãng lớn / Toàn công ty</span>
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-50 text-slate-600 border border-slate-200">
                            <i class="fas fa-lock text-slate-400"></i>
                            <span>Chỉ định / Riêng tư</span>
                        </span>
                    @endif
                </div>
                <ul class="text-sm text-gray-400 mt-1.5 flex flex-wrap items-center">
                    <li class="inline-flex items-center gap-1.5 mr-4 mb-1">
                        <i class="fas fa-user-circle shrink-0 mr-1"></i>
                        <span>{{ $marketingEvent->creator->name }}</span>
                    </li>
                    <li class="inline-flex items-center gap-1.5 mr-4 mb-1">
                        <i class="fas fa-calendar shrink-0 mr-1"></i>
                        <span>{{ $marketingEvent->event_date->format('d/m/Y') }}</span>
                    </li>
                    @if($marketingEvent->location)
                    <li class="inline-flex items-center gap-1.5 mb-1">
                        <i class="fas fa-map-marker-alt shrink-0 mr-1"></i>
                        <span>{{ $marketingEvent->location }}</span>
                    </li>
                    @endif
                </ul>
            </div>

            {{-- Action buttons --}}
            <div class="w-full sm:w-auto sm:ml-auto flex items-center justify-end gap-2 flex-wrap sm:flex-nowrap sm:shrink-0">
                <a href="{{ route('marketing-events.index') }}"
                   class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-gray-100 text-gray-600 text-sm font-medium hover:bg-gray-200 transition-colors">
                    <i class="fas fa-arrow-left text-xs"></i> Quay lại
                </a>

                @if($marketingEvent->canBeEditedBy(auth()->user()) || $marketingEvent->status === 'cancelled')
                    <a href="{{ route('marketing-events.edit', $marketingEvent) }}"
                       class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-700 text-sm font-medium hover:bg-amber-100 transition-colors">
                        <i class="fas fa-pen text-xs"></i><span>Chỉnh sửa</span>
                    </a>
                @endif

                @if($marketingEvent->isEditable() || $marketingEvent->status === 'cancelled' || auth()->user()->hasRole('super_admin'))
                    <form action="{{ route('marketing-events.destroy', $marketingEvent) }}" method="POST" class="inline">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                            data-status="{{ $marketingEvent->status }}"
                            data-code="{{ $marketingEvent->code }}"
                            data-status-label="{{ $marketingEvent->status_label }}"
                            onclick="return confirmDeleteMarketingEvent(this)"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-medium hover:bg-red-100 transition-colors">
                            <i class="fas fa-trash text-xs"></i><span>Xóa</span>
                        </button>
                    </form>
                @endif

                @if($marketingEvent->isEditable() || $marketingEvent->status === 'cancelled')
                    <form action="{{ route('marketing-events.submit-approval', $marketingEvent) }}" method="POST" class="inline">
                        @csrf
                        <button type="submit"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-purple-600 text-white text-sm font-medium hover:bg-purple-700 shadow-sm transition-colors">
                            <i class="fas fa-paper-plane text-xs"></i>
                            {{ $marketingEvent->status === 'rejected' ? 'Gửi duyệt lại' : 'Gửi duyệt ngân sách' }}
                        </button>
                    </form>
                @endif

                @if($marketingEvent->status === 'approved')
                    @if($isMarketingOrBOD)
                    <button type="button" @click="showCompleteModal = true"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-teal-600 text-white text-sm font-semibold hover:bg-teal-700 shadow-sm transition-colors">
                        <i class="fas fa-check-double text-xs"></i><span>Hoàn thành & Nghiệm thu</span>
                    </button>
                    @endif
                @elseif($marketingEvent->status === 'completed')
                    @if($canViewBudgetTab)
                    {{-- Bấm để xem kết quả nghiệm thu: mở tab Ngân sách và cuộn tới Bảng đối chiếu quyết toán --}}
                    <button type="button" @click="$dispatch('mkt-open-tab', { tab: 'budget', anchor: 'settlement-summary' })"
                        title="Xem kết quả nghiệm thu quyết toán"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-teal-50 border border-teal-200 text-teal-700 text-xs font-bold hover:bg-teal-100 transition-colors">
                        <i class="fas fa-flag-checkered text-teal-600"></i> Đã hoàn tất & Nghiệm thu
                    </button>
                    @else
                    <span class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-teal-50 border border-teal-200 text-teal-700 text-xs font-bold">
                        <i class="fas fa-flag-checkered text-teal-600"></i> Đã hoàn tất & Nghiệm thu
                    </span>
                    @endif
                    @if($isMarketingOrBOD)
                    <button type="button" @click="showCompleteModal = true"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold transition-colors">
                        <i class="fas fa-edit text-xs"></i><span>Điều chỉnh quyết toán</span>
                    </button>
                    @endif
                @endif

                @if($marketingEvent->status === 'pending' && $canApprove)
                    <form data-ajax-swap action="{{ route('marketing-events.approve', $marketingEvent) }}" method="POST" class="inline">
                        @csrf
                        <button type="submit"
                            onclick="return confirm('Duyệt ngân sách sự kiện này?')"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700 shadow-sm transition-colors">
                            <i class="fas fa-check text-xs"></i> Duyệt
                        </button>
                    </form>
                    <button @click="showReject = !showReject"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-medium hover:bg-red-100 transition-colors">
                        <i class="fas fa-times text-xs"></i> Từ chối
                    </button>
                @elseif($marketingEvent->status === 'pending' && !$canApprove)
                    <span class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-600 text-xs">
                        <i class="fas fa-hourglass-half"></i>
                        Chờ duyệt bởi: <strong class="ml-1">{{ $mktNextLevel?->approver_label ?? '—' }}</strong>
                    </span>
                @endif
            </div>
        </div>

        {{-- Reject form (slide down) --}}
        <div x-show="showReject" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 -translate-y-2" x-transition:enter-end="opacity-100 translate-y-0" class="border-t border-red-100 bg-red-50 px-5 py-4">
            <form data-ajax-swap action="{{ route('marketing-events.reject', $marketingEvent) }}" method="POST" class="flex gap-3 items-end">
                @csrf
                <div class="flex-1">
                    <label class="block text-xs font-semibold text-red-700 mb-1"><i class="fas fa-exclamation-triangle mr-1"></i>Lý do từ chối (bắt buộc)</label>
                    <textarea name="comment" rows="2" required placeholder="Nhập lý do từ chối..."
                        class="w-full border border-red-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-red-400 bg-white"></textarea>
                </div>
                <div class="flex gap-2 pb-0.5">
                    <button type="submit" class="px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700 transition-colors">
                        Xác nhận từ chối
                    </button>
                    <button type="button" @click="showReject = false" class="px-4 py-2 bg-white border border-gray-300 text-gray-600 text-sm rounded-lg hover:bg-gray-50">
                        Hủy
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- ── 360-degree Dashboard Tabs ────────────────────── --}}
    @php
        $authUser = auth()->user();
        $canAssignAllTeams = $authUser->hasAnyRole(['super_admin', 'director', 'marketing']);
        $myLeadTeams = \App\Models\MarketingRequest::leadTeamsForUser($authUser);
        $myTeams = \App\Models\MarketingRequest::teamsForUser($authUser);
        $myAssistantTeams = \App\Models\MarketingRequest::assistantTeamsForUser($authUser);
    @endphp
    <div x-data="{
        // Gửi ticket bị lỗi (server trả về kèm dữ liệu cũ) → mở lại tab Yêu cầu & Đầu việc
        activeTab: '{{ old('type') ? 'requests' : 'plan' }}',
        currentRequest: null,
        showRequestDetailModal: false,
        allUsers: {{ json_encode($users) }},
        canAssignAllTeams: {{ $canAssignAllTeams ? 'true' : 'false' }},
        myLeadTeams: {{ json_encode($myLeadTeams) }},
        myTeams: {{ json_encode($myTeams) }},
        myAssistantTeams: {{ json_encode($myAssistantTeams) }},
        coordinates(req) {
            const team = (req.support_team || '').toLowerCase();
            return this.myLeadTeams.includes(team) || (req.pic_type === 'assistant' && this.myAssistantTeams.includes(team));
        },
        canPickup(req) {
            if (!req || req.assigned_to || !['received', 'overdue'].includes(req.status)) return false;
            const team = (req.support_team || '').toLowerCase();
            if (!this.myTeams.includes(team)) return false;
            if (['lead', 'assistant'].includes(req.pic_type)) return this.coordinates(req);
            return true;
        },
        canAssign(req) {
            if (!req) return false;
            if (req.ticket && ['payment', 'business_trip'].includes(req.ticket.type) && ['completed', 'rejected'].includes(req.status)) return false;
            return this.canAssignAllTeams || this.coordinates(req);
        },
        initFromUrl() {
            @if(old('type'))
            this.$nextTick(() => document.getElementById('ticket-create-form')?.scrollIntoView({ block: 'start' }));
            @endif
            const params = new URLSearchParams(window.location.search);
            const tab = params.get('tab');
            if (tab && ['plan', 'budget', 'requests', 'customers'].includes(tab)) this.activeTab = tab;
            const reqId = params.get('request');
            if (reqId) {
                this.activeTab = 'requests';
                this.$nextTick(() => {
                    const btn = document.querySelector('[data-request-id=&quot;' + reqId + '&quot;]');
                    if (btn) btn.click();
                });
            }
        },
        getAvailableAssignees(team) {
            if (!team) return this.allUsers;
            const t = team.toLowerCase();
            const byRole = this.allUsers.filter(u => (u.teams || []).includes(t));
            if (byRole.length) return byRole;
            if (t === 'technical' || t === 'tech') {
                return this.allUsers.filter(u => {
                    const dept = (u.department || '').toLowerCase();
                    const pos = (u.position || '').toLowerCase();
                    return dept.includes('tech') || dept.includes('it') || pos.includes('tech') || pos.includes('engineer');
                });
            }
            if (t === 'sales') {
                return this.allUsers.filter(u => {
                    const dept = (u.department || '').toLowerCase();
                    const pos = (u.position || '').toLowerCase();
                    return dept.includes('sale') || pos.includes('sale') || pos.includes('am');
                });
            }
            if (t === 'accounting' || t === 'finance' || t === 'accountant') {
                return this.allUsers.filter(u => {
                    const dept = (u.department || '').toLowerCase();
                    return dept.includes('finance') || dept.includes('account') || dept.includes('kế toán') || dept.includes('accounting');
                });
            }
            return this.allUsers;
        }
    }" x-init="initFromUrl()"
       @mkt-open-tab.window="activeTab = $event.detail.tab; if ($event.detail.anchor) $nextTick(() => document.getElementById($event.detail.anchor)?.scrollIntoView({ behavior: 'smooth', block: 'start' }))"
       class="space-y-4">
        
        {{-- Navigation Tabs --}}
        <div class="flex border-b border-gray-200 bg-white rounded-2xl p-4 gap-2 overflow-x-auto shadow-sm">
            <button @click="activeTab = 'plan'" :class="activeTab === 'plan' ? 'bg-violet-50 text-violet-700 border border-violet-100 shadow-sm' : 'text-gray-500 hover:text-gray-700 hover:bg-gray-50'" class="px-4 py-2 rounded-xl text-sm font-bold transition-all whitespace-nowrap">
                <i class="fas fa-file-alt mr-2 text-violet-500"></i>Kế hoạch & Chủ trương
            </button>
            @if($canViewBudgetTab)
            <button @click="activeTab = 'budget'" :class="activeTab === 'budget' ? 'bg-violet-50 text-violet-700 border border-violet-100 shadow-sm' : 'text-gray-500 hover:text-gray-700 hover:bg-gray-50'" class="px-4 py-2 rounded-xl text-sm font-bold transition-all whitespace-nowrap">
                <i class="fas fa-coins mr-2 text-emerald-500"></i>Ngân sách & Thanh toán
            </button>
            @endif
            <button @click="activeTab = 'requests'" :class="activeTab === 'requests' ? 'bg-violet-50 text-violet-700 border border-violet-100 shadow-sm' : 'text-gray-500 hover:text-gray-700 hover:bg-gray-50'" class="px-4 py-2 rounded-xl text-sm font-bold transition-all whitespace-nowrap">
                <i class="fas fa-tasks mr-2 text-blue-500"></i>Yêu cầu & Đầu việc
            </button>
            <button @click="activeTab = 'customers'" :class="activeTab === 'customers' ? 'bg-violet-50 text-violet-700 border border-violet-100 shadow-sm' : 'text-gray-500 hover:text-gray-700 hover:bg-gray-50'" class="px-4 py-2 rounded-xl text-sm font-bold transition-all whitespace-nowrap">
                <i class="fas fa-users mr-2 text-indigo-500"></i>Khách mời & Dự án ({{ $marketingEvent->customers->count() }})
            </button>

        </div>

        {{-- ── TAB 1: KẾ HOẠCH & CHỦ TRƯƠNG ── --}}
        <div x-show="activeTab === 'plan'" class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            {{-- Thông tin hoạt động --}}
            <div class="lg:col-span-2 space-y-5">
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 space-y-4">
                    <h3 class="text-sm font-bold text-gray-500 uppercase tracking-wider border-b border-gray-100 pb-3"><i class="fas fa-info-circle mr-2 text-violet-500"></i>Chi tiết hoạt động</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                        <div>
                            <span class="text-gray-400">Phạm vi hoạt động:</span>
                            <span class="font-bold text-gray-700 uppercase block">
                                {{ $marketingEvent->scope === 'internal' ? 'Internal (Nội bộ)' : 'External (Đối ngoại)' }}
                            </span>
                        </div>
                        <div>
                            <span class="text-gray-400">Loại hình tổ chức:</span>
                            <span class="font-bold text-gray-700 block notranslate" translate="no">
                                {{ $marketingEvent->organize_type_label }}
                            </span>
                        </div>

                        @if($marketingEvent->scope === 'internal')
                            {{-- Thông tin đặc thù sự kiện nội bộ --}}
                            <div>
                                <span class="text-gray-400">Phòng ban phụ trách:</span>
                                <span class="font-bold text-violet-700 block">{{ $marketingEvent->internal_department ?: 'Chưa chỉ định' }}</span>
                            </div>
                            <div class="md:col-span-2">
                                <span class="text-gray-400">Mục đích tổ chức nội bộ:</span>
                                <span class="font-bold text-gray-800 block mt-0.5">{{ $marketingEvent->internal_purpose ?: 'Không có' }}</span>
                            </div>
                            <div>
                                <span class="text-gray-400">Thời gian tổ chức:</span>
                                <span class="font-bold text-gray-700 block">
                                    {{ $marketingEvent->event_date->format('d/m/Y') }}
                                    @if($marketingEvent->start_time)
                                        ({{ date('H:i', strtotime($marketingEvent->start_time)) }} - {{ date('H:i', strtotime($marketingEvent->end_time)) }})
                                    @endif
                                </span>
                            </div>
                            <div>
                                <span class="text-gray-400">Địa điểm:</span>
                                <span class="font-bold text-gray-700 block">{{ $marketingEvent->location ?? 'N/A' }}</span>
                            </div>
                            <div class="md:col-span-2">
                                <span class="text-gray-400">Quy mô CBNV tham gia:</span>
                                <span class="font-bold text-gray-700 block">
                                    {{ $marketingEvent->target_audience_count }} nhân sự / CBNV
                                    @if($marketingEvent->target_audience_note)
                                        ({{ $marketingEvent->target_audience_note }})
                                    @endif
                                </span>
                            </div>
                        @else
                            {{-- Sự kiện Đối ngoại --}}
                            <div class="md:col-span-2">
                                <span class="text-gray-400">Vendor / Các Hãng phối hợp:</span>
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    @if($marketingEvent->suppliers && $marketingEvent->suppliers->count() > 0)
                                        @foreach($marketingEvent->suppliers as $sup)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold bg-violet-50 text-violet-700 border border-violet-200">
                                                <i class="fas fa-building text-[10px]"></i> {{ $sup->name }}
                                            </span>
                                        @endforeach
                                    @elseif($marketingEvent->vendor)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold bg-violet-50 text-violet-700 border border-violet-200">
                                            <i class="fas fa-building text-[10px]"></i> {{ $marketingEvent->vendor->name }}
                                        </span>
                                    @else
                                        <span class="font-bold text-gray-400">Chưa chỉ định</span>
                                    @endif
                                </div>
                            </div>
                            <div>
                                <span class="text-gray-400">Ghi chú hãng khác:</span>
                                <span class="font-bold text-gray-700 block">{{ $marketingEvent->vendor_other_note ?? 'Không' }}</span>
                            </div>
                            <div>
                                <span class="text-gray-400">Có phối hợp Partner?</span>
                                <span class="font-bold text-gray-700 block">
                                    @if($marketingEvent->partner_cooperation === 'yes') Có
                                    @elseif($marketingEvent->partner_cooperation === 'other') Khác / Chưa chốt
                                    @else Không @endif
                                </span>
                            </div>
                            <div>
                                <span class="text-gray-400">Chi tiết Partner & PIC:</span>
                                <span class="font-bold text-gray-700 block">{{ $marketingEvent->partner_info ?? '—' }}</span>
                            </div>
                            <div>
                                <span class="text-gray-400">Thời gian tổ chức:</span>
                                <span class="font-bold text-gray-700 block">
                                    {{ $marketingEvent->event_date->format('d/m/Y') }}
                                    @if($marketingEvent->start_time)
                                        ({{ date('H:i', strtotime($marketingEvent->start_time)) }} - {{ date('H:i', strtotime($marketingEvent->end_time)) }})
                                    @endif
                                </span>
                            </div>
                            <div>
                                <span class="text-gray-400">Địa điểm:</span>
                                <span class="font-bold text-gray-700 block">{{ $marketingEvent->location ?? 'N/A' }}</span>
                            </div>
                            <div>
                                <span class="text-gray-400">Đối tượng & Số lượng khách:</span>
                                <span class="font-bold text-gray-700 block">{{ $marketingEvent->target_audience_count }} khách ({{ $marketingEvent->target_audience_note ?? 'Chưa note' }})</span>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Nguồn ngân sách (hiển thị cho mọi người xem sự kiện, gồm BOD khi duyệt) --}}
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 space-y-3">
                    <h3 class="text-sm font-bold text-gray-500 uppercase tracking-wider border-b border-gray-100 pb-3 flex items-center justify-between">
                        <span><i class="fas fa-coins mr-2 text-emerald-500"></i>Nguồn ngân sách dự kiến</span>
                        @php
                            $planCommitted = collect(is_array($marketingEvent->funding_sources) ? $marketingEvent->funding_sources : [])
                                ->sum(fn ($f) => (float) ($f['planned_amount'] ?? 0));
                        @endphp
                        <span class="normal-case text-xs font-semibold text-gray-600 text-right">
                            Cam kết tài trợ: <span class="text-amber-700">{{ number_format($planCommitted) }} đ</span>
                            · Đề xuất chi phí: <span class="text-violet-700">{{ number_format($marketingEvent->budget ?? 0) }} đ</span>
                        </span>
                    </h3>
                    @if(!empty($marketingEvent->funding_sources) && is_array($marketingEvent->funding_sources))
                        <div class="divide-y divide-gray-100 text-sm">
                            @foreach($marketingEvent->funding_sources as $f)
                                @php $fMeta = \App\Models\MarketingEvent::fundingSourceMeta($f); @endphp
                                <div class="py-2 flex items-start justify-between gap-3">
                                    <div>
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $fMeta['badge'] }}">{{ $fMeta['label'] }}</span>
                                        <span class="font-bold text-gray-800 ml-1">{{ $f['name'] ?? 'Nguồn kinh phí' }}</span>
                                        @if(!empty($f['note']))
                                            <div class="text-xs text-gray-500 mt-0.5">{{ $f['note'] }}</div>
                                        @endif
                                    </div>
                                    <span class="font-black text-gray-800 whitespace-nowrap">{{ number_format((float)($f['planned_amount'] ?? 0)) }} đ</span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="text-sm text-gray-600">
                            Nguồn tiền: <strong>{{ $marketingEvent->funding_source ?: 'Chưa khai báo' }}</strong>
                        </div>
                    @endif
                </div>

                @if($marketingEvent->description || $marketingEvent->special_notes)
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 space-y-4">
                    <h3 class="text-sm font-bold text-gray-500 uppercase tracking-wider border-b border-gray-100 pb-3"><i class="fas fa-clipboard-list mr-2 text-violet-500"></i>Mô tả & Điều kiện rủi ro</h3>
                    @if($marketingEvent->description)
                    <div>
                        <span class="text-xs text-gray-400 uppercase font-semibold">Mục tiêu & Kế hoạch sơ bộ</span>
                        <p class="text-sm text-gray-700 leading-relaxed mt-1">{{ $marketingEvent->description }}</p>
                    </div>
                    @endif
                    @if($marketingEvent->special_notes)
                    <div class="pt-3 border-t border-gray-100">
                        <span class="text-xs text-gray-400 uppercase font-semibold">Các điều kiện đặc biệt / Rủi ro xin ý kiến BOD</span>
                        <p class="text-sm text-gray-700 leading-relaxed mt-1">{{ $marketingEvent->special_notes }}</p>
                    </div>
                    @endif
                </div>
                @endif
            </div>

            {{-- Phê duyệt & Hồ sơ đính kèm --}}
            <div class="space-y-5">
                {{-- Lịch sử duyệt ngân sách --}}
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
                    <h3 class="text-sm font-bold text-gray-500 uppercase tracking-wide mb-4 flex items-center gap-2 border-b border-gray-100 pb-3">
                        <i class="fas fa-history text-blue-500"></i> Tiến trình phê duyệt
                    </h3>
                    @if($approvalHistory->isEmpty())
                        <div class="text-center py-6 text-gray-300">
                            <i class="fas fa-clipboard-list text-3xl mb-2 block"></i>
                            <p class="text-sm">Chưa có lịch sử duyệt.</p>
                        </div>
                    @else
                    <div class="space-y-3">
                        @foreach($approvalHistory as $h)
                        <div class="flex items-start gap-3 p-3 rounded-xl
                            @if($h->action === 'approved') bg-emerald-50 border border-emerald-100
                            @elseif($h->action === 'rejected') bg-red-50 border border-red-100
                            @elseif($h->action === 'pending') bg-amber-50 border border-amber-100
                            @else bg-gray-50 border border-gray-100 @endif">
                            <div class="flex-shrink-0 w-8 h-8 rounded-full flex items-center justify-center text-sm
                                @if($h->action === 'approved') bg-emerald-500 text-white
                                @elseif($h->action === 'rejected') bg-red-500 text-white
                                @elseif($h->action === 'pending') bg-amber-400 text-white
                                @else bg-gray-300 text-gray-600 @endif">
                                @if($h->action === 'approved') <i class="fas fa-check"></i>
                                @elseif($h->action === 'rejected') <i class="fas fa-times"></i>
                                @elseif($h->action === 'pending') <i class="fas fa-clock"></i>
                                @else <i class="fas fa-forward"></i>
                                @endif
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between flex-wrap gap-1">
                                    <span class="text-xs font-bold text-gray-800">Cấp {{ $h->level }}: {{ $h->level_name }}</span>
                                    @if($h->action_at)
                                    <span class="text-[10px] text-gray-400">{{ $h->action_at->format('d/m/Y H:i') }}</span>
                                    @else
                                    <span class="text-[10px] text-amber-500 font-semibold animate-pulse">Chờ duyệt...</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-gray-500 mt-0.5">{{ $h->approver_name }}</div>
                                @if($h->comment)
                                <div class="text-[11px] text-gray-600 mt-1.5 italic bg-white/75 rounded px-2 py-1 border border-gray-100">"{{ $h->comment }}"</div>
                                @endif
                            </div>
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>

                {{-- Hồ sơ tài liệu --}}
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
                    <h3 class="text-sm font-bold text-gray-500 uppercase tracking-wide mb-4 flex items-center gap-2 border-b border-gray-100 pb-3">
                        <i class="fas fa-folder-open text-amber-500"></i> Hồ sơ tài liệu đính kèm
                    </h3>
                    @if(empty($marketingEvent->attachments))
                        <p class="text-xs text-gray-400 italic text-center py-4">Chưa có tài liệu đính kèm nào được tải lên.</p>
                    @else
                        <div class="space-y-2">
                            @foreach([
                                'cost_estimation_file' => ['Bảng dự toán chi phí', 'fa-file-excel', 'text-emerald-500'],
                                'event_plan_file'      => ['Kế hoạch tổ chức (Proposal)', 'fa-file-word', 'text-blue-500'],
                                'quotation_file'       => ['Báo giá nhà cung cấp', 'fa-file-pdf', 'text-red-500'],
                                'agenda_file'          => ['Agenda chương trình', 'fa-file-alt', 'text-gray-500'],
                                'guest_list_file'      => ['Danh sách khách mời dự kiến', 'fa-users', 'text-purple-500'],
                            ] as $key => [$label, $icon, $color])
                                @if(isset($marketingEvent->attachments[$key]))
                                <a href="{{ $marketingEvent->attachments[$key]['url'] }}" target="_blank"
                                    class="flex items-center justify-between p-2.5 rounded-xl border border-gray-100 bg-gray-50 hover:bg-violet-50/50 hover:border-violet-100 transition-colors group">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <i class="fas {{ $icon }} {{ $color }} text-lg"></i>
                                        <div class="min-w-0">
                                            <p class="text-xs font-bold text-gray-700 truncate">{{ $label }}</p>
                                            <p class="text-[10px] text-gray-400 truncate">{{ $marketingEvent->attachments[$key]['name'] }}</p>
                                        </div>
                                    </div>
                                    <i class="fas fa-download text-xs text-gray-300 group-hover:text-violet-600 mr-1"></i>
                                </a>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- ── TAB 2: NGÂN SÁCH & THANH TOÁN (BẢO MẬT) ── --}}
        @if($canViewBudgetTab)
        <div x-show="activeTab === 'budget'" class="space-y-5">
            {{-- Ngân sách Card --}}
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3 flex-wrap gap-2">
                    <h3 class="text-sm font-bold text-gray-700 uppercase tracking-wide flex items-center gap-2">
                        <i class="fas fa-coins text-yellow-500"></i> Quản lý Ngân sách & Quyết toán chương trình
                    </h3>
                    @if($isMarketingOrBOD)
                    <button type="button" @click="showCompleteModal = true"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all shadow-sm flex items-center gap-1.5
                            {{ $marketingEvent->isCompleted() ? 'bg-gray-100 hover:bg-gray-200 text-gray-700' : 'bg-emerald-600 hover:bg-emerald-700 text-white' }}">
                        <i class="fas fa-check-circle"></i>
                        <span>{{ $marketingEvent->isCompleted() ? 'Cập nhật lại Quyết toán' : 'Nghiệm thu Hoàn thành Sự kiện' }}</span>
                    </button>
                    @endif
                </div>

                {{-- Thẻ chỉ số: 3 con số tách biệt (Hãng/nguồn cam kết, Đề xuất chi phí với Công ty, Thực tế) + chênh lệch --}}
                @php
                    $totalCommitted = collect(is_array($marketingEvent->funding_sources) ? $marketingEvent->funding_sources : [])
                        ->sum(fn ($f) => (float) ($f['planned_amount'] ?? 0));
                @endphp
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-5">
                    <div class="relative overflow-hidden bg-gradient-to-br from-amber-50 to-yellow-100 rounded-2xl p-5 text-center border border-amber-100">
                        <div class="text-xs text-amber-600 font-bold uppercase tracking-wider mb-1">Hãng / nguồn cam kết tài trợ</div>
                        <div class="text-3xl font-black text-amber-700">{{ number_format($totalCommitted) }}</div>
                        <div class="text-xs text-amber-500 mt-1">VND</div>
                    </div>

                    <div class="relative overflow-hidden bg-gradient-to-br from-violet-50 to-purple-100 rounded-2xl p-5 text-center border border-violet-100">
                        <div class="text-xs text-violet-500 font-bold uppercase tracking-wider mb-1">Đề xuất chi phí với Công ty</div>
                        <div class="text-3xl font-black text-violet-700">{{ number_format($marketingEvent->budget) }}</div>
                        <div class="text-xs text-violet-400 mt-1">VND</div>
                    </div>
                    
                    <div class="relative overflow-hidden bg-gradient-to-br from-blue-50 to-indigo-100 rounded-2xl p-5 text-center border border-blue-100">
                        <div class="text-xs text-blue-500 font-bold uppercase tracking-wider mb-1">
                            {{ $marketingEvent->isCompleted() ? 'Chi phí thực tế (Đã nghiệm thu)' : 'Chi phí thực tế (Đã chi qua ticket)' }}
                        </div>
                        <div class="text-3xl font-black text-blue-700">
                            {{ number_format($marketingEvent->isCompleted() ? ($marketingEvent->actual_cost ?? 0) : $actualPaymentsCost) }}
                        </div>
                        <div class="text-xs text-blue-400 mt-1">VND</div>
                    </div>

                    @if($marketingEvent->isCompleted())
                        @php $var = $marketingEvent->variance_amount ?? (($marketingEvent->actual_cost ?? 0) - ($marketingEvent->budget ?? 0)); @endphp
                        <div class="relative overflow-hidden rounded-2xl p-5 text-center border {{ $var > 0 ? 'bg-gradient-to-br from-rose-50 to-red-100 border-rose-200' : ($var < 0 ? 'bg-gradient-to-br from-emerald-50 to-teal-100 border-emerald-200' : 'bg-gradient-to-br from-gray-50 to-slate-100 border-gray-200') }}">
                            <div class="text-xs font-bold uppercase tracking-wider mb-1 {{ $var > 0 ? 'text-rose-600' : ($var < 0 ? 'text-emerald-600' : 'text-gray-600') }}">
                                {{ $var > 0 ? 'Vượt chi (Thiếu hụt)' : ($var < 0 ? 'Dư ngân sách' : 'Chênh lệch Quyết toán') }}
                            </div>
                            {{-- Hiển thị theo Nguồn tài trợ − Chi phí thực tế: dư là số dương, vượt chi là số âm --}}
                            <div class="text-3xl font-black {{ $var > 0 ? 'text-rose-700' : ($var < 0 ? 'text-emerald-700' : 'text-gray-700') }}">
                                {{ ($var < 0 ? '+' : '') . number_format(0 - (float) $var + 0) }}
                            </div>
                            <div class="text-[10px] mt-0.5 {{ $var > 0 ? 'text-rose-500' : ($var < 0 ? 'text-emerald-500' : 'text-gray-500') }}">Nguồn tài trợ − Chi phí thực tế</div>
                            <div class="text-xs mt-1 {{ $var > 0 ? 'text-rose-400' : ($var < 0 ? 'text-emerald-400' : 'text-gray-400') }}">VND</div>
                        </div>
                    @else
                        @php $remainingBudget = $marketingEvent->budget - $actualPaymentsCost; @endphp
                        <div class="relative overflow-hidden bg-gradient-to-br from-emerald-50 to-teal-100 rounded-2xl p-5 text-center border border-emerald-100">
                            <div class="text-xs text-emerald-500 font-bold uppercase tracking-wider mb-1">Ngân sách còn lại (Ước tính)</div>
                            <div class="text-3xl font-black {{ $remainingBudget >= 0 ? 'text-emerald-700' : 'text-red-700' }}">{{ number_format($remainingBudget) }}</div>
                            <div class="text-xs text-emerald-400 mt-1">VND</div>
                        </div>
                    @endif
                </div>

                {{-- BẢNG PHÂN BỔ KẾ HOẠCH NGUỒN TIỀN (HÃNG, CÔNG ĐOÀN, CÔNG TY) --}}
                <div class="pt-4 border-t border-gray-100">
                    <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                        <i class="fas fa-hand-holding-usd text-violet-600"></i> Cơ cấu Nguồn vốn tài trợ (Dự kiến)
                    </h4>
                    @if(!empty($marketingEvent->funding_sources) && is_array($marketingEvent->funding_sources))
                        <div class="border border-gray-200 rounded-xl overflow-hidden">
                            <table class="w-full text-xs">
                                <thead class="bg-gray-50 text-gray-500 font-bold uppercase">
                                    <tr>
                                        <th class="p-2.5 text-left">Nguồn kinh phí</th>
                                        <th class="p-2.5 text-center">Phân loại</th>
                                        <th class="p-2.5 text-right">Dự toán cam kết</th>
                                        <th class="p-2.5 text-right">Tỷ trọng (%)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    {{-- Tỷ trọng theo tổng cam kết (không theo đề xuất chi phí) --}}
                                    @php $totPlan = max(1, collect($marketingEvent->funding_sources)->sum(fn ($x) => (float) ($x['planned_amount'] ?? 0))); @endphp
                                    @foreach($marketingEvent->funding_sources as $f)
                                        @php
                                            $pAmt = (float)($f['planned_amount'] ?? 0);
                                            $pct = round(($pAmt / $totPlan) * 100, 1);
                                        @endphp
                                        @php $fMeta = \App\Models\MarketingEvent::fundingSourceMeta($f); @endphp
                                        <tr class="hover:bg-gray-50/50">
                                            <td class="p-2.5 font-bold text-gray-800">
                                                <i class="fas {{ $fMeta['icon'] }} mr-1.5"></i>
                                                {{ $f['name'] ?? 'Nguồn kinh phí' }}
                                                @if(!empty($f['note']))
                                                    <div class="text-[11px] font-normal text-gray-500 mt-0.5">{{ $f['note'] }}</div>
                                                @endif
                                            </td>
                                            <td class="p-2.5 text-center">
                                                <span class="px-2 py-0.5 rounded-full font-semibold {{ $fMeta['badge'] }}">
                                                    {{ $fMeta['label'] }}
                                                </span>
                                            </td>
                                            <td class="p-2.5 text-right font-black text-gray-800">{{ number_format($pAmt) }} đ</td>
                                            <td class="p-2.5 text-right font-bold text-gray-500">{{ $pct }}%</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="p-3 bg-gray-50 rounded-xl text-xs text-gray-600 flex items-center justify-between">
                            <span>Nguồn tiền tài trợ chính: <strong>{{ $marketingEvent->funding_source ?: ($marketingEvent->vendor?->name ?? 'Công ty / Hãng') }}</strong></span>
                            <span>Dự toán: <strong class="text-violet-700">{{ number_format($marketingEvent->budget) }} đ</strong></span>
                        </div>
                    @endif
                </div>

                {{-- BẢNG NGHIỆM THU QUYẾT TOÁN THỰC TẾ (NẾU ĐÃ HOÀN TẤT) --}}
                @if($marketingEvent->isCompleted())
                <div id="settlement-summary" class="pt-4 border-t border-emerald-100 bg-emerald-50/30 rounded-xl p-4 border border-emerald-100 scroll-mt-24">
                    <div class="flex items-center justify-between mb-3">
                        <h4 class="text-xs font-bold text-emerald-900 uppercase tracking-wider flex items-center gap-1.5">
                            <i class="fas fa-balance-scale text-emerald-600"></i> Bảng Đối chiếu Quyết toán Thực tế từng Hãng & Nguồn tiền
                        </h4>
                        <span class="text-2xs font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">
                            Đã nghiệm thu lúc {{ $marketingEvent->completed_at ? $marketingEvent->completed_at->format('d/m/Y H:i') : '' }}
                        </span>
                    </div>

                    @if(!empty($marketingEvent->actual_funding_sources) && is_array($marketingEvent->actual_funding_sources))
                    <div class="border border-emerald-200 rounded-xl overflow-hidden bg-white mb-3">
                        <table class="w-full text-xs">
                            <thead class="bg-emerald-50 text-emerald-800 font-bold uppercase">
                                <tr>
                                    <th class="p-2.5 text-left">Nguồn tài trợ / Hãng</th>
                                    <th class="p-2.5 text-right">Dự toán cam kết</th>
                                    <th class="p-2.5 text-right">Thực tế chi trả / tài trợ</th>
                                    <th class="p-2.5 text-right">Chênh lệch</th>
                                    <th class="p-2.5 text-left">Tình trạng Claim</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-emerald-50">
                                @foreach($marketingEvent->actual_funding_sources as $af)
                                    @php
                                        $plan = (float)($af['planned_amount'] ?? 0);
                                        $act  = (float)($af['actual_amount'] ?? 0);
                                        $diff = $act - $plan;
                                    @endphp
                                    @php $afMeta = \App\Models\MarketingEvent::fundingSourceMeta($af); @endphp
                                    <tr class="hover:bg-emerald-50/30">
                                        <td class="p-2.5 font-bold text-gray-800">
                                            {{ $af['name'] ?? 'Nguồn' }}
                                            <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-semibold {{ $afMeta['badge'] }}">{{ $afMeta['label'] }}</span>
                                        </td>
                                        <td class="p-2.5 text-right text-gray-500">{{ number_format($plan) }} đ</td>
                                        <td class="p-2.5 text-right font-black text-emerald-700">{{ number_format($act) }} đ</td>
                                        <td class="p-2.5 text-right font-bold {{ $diff > 0 ? 'text-emerald-600' : ($diff < 0 ? 'text-red-600' : 'text-gray-500') }}">
                                            {{ ($diff > 0 ? '+' : '') . number_format($diff) }} đ
                                        </td>
                                        <td class="p-2.5">
                                            @if(\App\Models\MarketingEvent::sourceHasClaim($af))
                                                @php $claim = \App\Models\MarketingEvent::claimInfo($af); @endphp
                                                <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-semibold whitespace-nowrap {{ $claim['badge'] }}">{{ $claim['label'] }}</span>
                                                @if($claim['received'] > 0)
                                                    <span class="block text-[10px] text-gray-500 mt-0.5 whitespace-nowrap">Đã nhận {{ number_format($claim['received']) }} / {{ number_format($act) }} đ</span>
                                                @endif
                                            @else
                                                <span class="text-gray-400">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs bg-white p-3 rounded-xl border border-emerald-100">
                        <div>
                            <span class="text-gray-500 block">Nguồn xử lý con số chênh lệch / vượt dự toán:</span>
                            <span class="font-bold text-emerald-900 text-sm mt-0.5 block">
                                <i class="fas fa-check-circle text-emerald-500 mr-1"></i>
                                {{ $marketingEvent->variance_funding_source ?: 'Ngân sách công ty bù thêm' }}
                            </span>
                            @if($marketingEvent->variance_sales_name)
                                <span class="text-amber-700 font-semibold mt-0.5 block">Sales: {{ $marketingEvent->variance_sales_name }}</span>
                            @endif
                        </div>
                        <div>
                            <span class="text-gray-500 block">Người xác nhận nghiệm thu:</span>
                            <span class="font-bold text-gray-800 text-sm mt-0.5 block">
                                {{ $marketingEvent->completer?->name ?? 'Hệ thống' }}
                            </span>
                        </div>
                        @if($marketingEvent->completion_note)
                        <div class="md:col-span-2 pt-2 border-t border-gray-100">
                            <span class="text-gray-500 block">Ghi chú tổng kết / Nghiệm thu:</span>
                            <p class="text-gray-700 italic mt-0.5">{{ $marketingEvent->completion_note }}</p>
                        </div>
                        @endif
                    </div>
                </div>
                @endif
            </div>

            {{-- Lịch sử Yêu cầu thanh toán con --}}
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-sm font-bold text-gray-500 uppercase tracking-wide mb-4 flex items-center gap-2 border-b border-gray-100 pb-3">
                    <i class="fas fa-file-invoice-dollar text-emerald-500"></i> Các khoản thanh toán / tạm ứng liên kết
                </h3>
                @php
                    $paymentRequests = $marketingEvent->requests()
                        ->whereHas('ticket', fn($q) => $q->where('type', 'payment'))
                        ->latest()
                        ->get();
                @endphp
                @if($paymentRequests->isEmpty())
                    <p class="text-xs text-gray-400 italic text-center py-6">Chưa có yêu cầu thanh toán nào được tạo.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left text-gray-500">
                            <thead class="text-xs text-gray-400 uppercase bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3">Mã Request</th>
                                    <th class="px-4 py-3">Nội dung</th>
                                    <th class="px-4 py-3">Số tiền (VND)</th>
                                    <th class="px-4 py-3">Số tiền (USD)</th>
                                    <th class="px-4 py-3">Nguồn tiền</th>
                                    <th class="px-4 py-3 text-center">Trạng thái</th>
                                    <th class="px-4 py-3 text-center">Ngày tạo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($paymentRequests as $req)
                                <tr class="border-b border-gray-100 hover:bg-gray-50/50">
                                    <td class="px-4 py-3 font-bold text-gray-700">{{ $req->code }}</td>
                                    <td class="px-4 py-3 font-semibold text-gray-800">{{ $req->description }}</td>
                                    @php $reqTotals = $req->payment_totals; @endphp
                                    <td class="px-4 py-3 font-bold text-emerald-600 whitespace-nowrap">{{ $reqTotals['VND'] > 0 ? number_format($reqTotals['VND']) : '—' }}</td>
                                    <td class="px-4 py-3 font-bold text-blue-600 whitespace-nowrap">
                                        {{ $reqTotals['USD'] > 0 ? \App\Models\MarketingRequest::formatUsd($reqTotals['USD']) : '—' }}
                                        @if($reqTotals['USD'] > 0 && !$req->needs_exchange_rate)
                                            <span class="block text-[10px] font-normal text-gray-500">Tỷ giá {{ number_format($req->payment_exchange_rate) }}, quy đổi cả phiếu {{ number_format($req->amount) }} đ</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">{{ $req->funding_source ?? '—' }}</td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="inline-block px-2.5 py-0.5 text-xs font-bold rounded-full {{ $req->status_color }}">
                                            {{ $req->status_label }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-center">{{ $req->created_at->format('d/m/Y') }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                            @php $payTotals = \App\Models\MarketingRequest::sumTotals($paymentRequests->where('status', '!=', 'rejected')); @endphp
                            <tfoot class="bg-gray-50 text-xs">
                                <tr>
                                    <td colspan="2" class="px-4 py-3 font-bold text-gray-700 text-right">Tổng (không tính phiếu bị từ chối):</td>
                                    <td class="px-4 py-3 font-black text-emerald-700 whitespace-nowrap">{{ number_format($payTotals['VND']) }} VND</td>
                                    <td class="px-4 py-3 font-black text-blue-700 whitespace-nowrap">{{ \App\Models\MarketingRequest::formatUsd($payTotals['USD']) }} USD</td>
                                    <td colspan="3"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>
        </div>
        @endif

        {{-- ── TAB 3: YÊU CẦU & ĐẦU VIỆC (STEP 2 & STEP 3) ── --}}
        <div x-show="activeTab === 'requests'" class="space-y-5">
            {{-- Form tạo Ticket (nếu được phép) --}}
            <div x-data="{ showCreateTicket: {{ ($errors->any() || session('error')) ? 'true' : 'false' }}, ticketType: '{{ old('type', 'internal_collaboration') }}' }" class="bg-white rounded-2xl border border-gray-100 p-5 shadow-sm">
                <div class="flex justify-between items-center">
                    <h4 class="text-sm font-bold text-gray-700 uppercase tracking-wide"><i class="fas fa-ticket-alt mr-2 text-violet-500"></i>Đầu việc & Yêu cầu hỗ trợ liên phòng ban</h4>
                    @if($marketingEvent->status === 'approved')
                        @if(auth()->user()->hasRole('super_admin') || auth()->user()->hasRole('marketing'))
                        <button @click="showCreateTicket = !showCreateTicket" class="px-4 py-1.5 bg-purple-600 text-white rounded-xl text-xs font-bold hover:bg-purple-700 shadow-sm transition-colors">
                            <i class="fas fa-plus mr-1"></i> Tạo Ticket hỗ trợ
                        </button>
                        @endif
                    @elseif($marketingEvent->status === 'completed')
                    <span class="text-xs text-emerald-700 font-bold bg-emerald-50 border border-emerald-100 px-3 py-1 rounded-xl"><i class="fas fa-flag-checkered mr-1"></i>Sự kiện đã hoàn thành – không tạo thêm ticket</span>
                    @else
                    <span class="text-xs text-amber-600 font-bold bg-amber-50 border border-amber-100 px-3 py-1 rounded-xl"><i class="fas fa-exclamation-triangle mr-1"></i>Chờ BOD phê duyệt ngân sách để mở các ticket</span>
                    @endif
                </div>
                @if($marketingEvent->status === 'approved')
                <p class="mt-2 text-[11px] text-gray-500">
                    <i class="fas fa-route text-violet-400 mr-1"></i>
                    Trình tự: <strong>Tổ chức sự kiện</strong> (Ticket Phối hợp với các team) → <strong>Xong sự kiện</strong> (Ticket Payment thanh toán các hạng mục với Kế toán) → <strong>Hoàn thành &amp; Nghiệm thu</strong>.
                </p>
                @endif

                {{-- FORM TOGGLE SLIDE DOWN --}}
                <div x-show="showCreateTicket" x-transition class="bg-gray-50 rounded-xl p-4 mt-4 border border-gray-200">
                    <form id="ticket-create-form" action="{{ route('marketing-events.tickets.store', $marketingEvent) }}" method="POST" enctype="multipart/form-data" class="space-y-4 scroll-mt-24"
                          onsubmit="return mktValidateTicketForm(this)">
                        <div data-ticket-errors class="hidden rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700"></div>
                        @csrf
                        <div>
                            <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Loại Ticket cần tạo</label>
                            <select name="type" x-model="ticketType" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-white text-sm focus:ring-2 focus:ring-purple-400">
                                <option value="internal_collaboration">1. Ticket Internal Collaboration (Phối hợp nội bộ)</option>
                                <option value="business_trip">2. Ticket Business Trip (Đi công tác tỉnh ngoài)</option>
                                <option value="payment">3. Ticket Payment (Thanh toán / Tạm ứng)</option>
                                <option value="others">4. Ticket Others (Khác / Giao việc trực tiếp)</option>
                            </select>
                        </div>

                        {{-- TYPE 1: Collaboration --}}
                        <div x-show="ticketType === 'internal_collaboration'" class="space-y-3" x-data="{ 
                            rows: [{support_team: 'technical', support_team_other: '', pic_type: 'all', support_content: 'speaker', support_content_other: '', description: '', deadline: ''}],
                            getPics(team) {
                                if (team === 'technical') {
                                    return [{val: 'all', label: 'Cả team (Kỹ thuật tự nhận việc)'}, {val: 'lead', label: 'Trưởng nhóm phân công'}];
                                } else if (team === 'sales') {
                                    return [{val: 'assistant', label: 'Sales Director Assistant'}, {val: 'all', label: 'All Members'}];
                                } else {
                                    return [{val: 'lead', label: 'Lead Team / Trưởng bộ phận'}, {val: 'all', label: 'All Members / Thành viên'}];
                                }
                            },
                            getContents(team) {
                                if (team === 'technical') {
                                    return [{val: 'speaker', label: 'Speaker'}, {val: 'technical_support', label: 'Hỗ trợ kỹ thuật'}, {val: 'others', label: 'Others: Điền nội dung'}];
                                } else if (team === 'sales') {
                                    return [{val: 'customer_list', label: 'Danh sách khách hàng'}, {val: 'invite_customers', label: 'Mời khách hàng'}, {val: 'others', label: 'Others: Điền nội dung'}];
                                } else if (team === 'accounting') {
                                    return [{val: 'invoice', label: 'Xuất / nhận hóa đơn'}, {val: 'contract', label: 'Hợp đồng / Thanh lý hợp đồng'}, {val: 'document_check', label: 'Kiểm tra chứng từ thanh toán'}, {val: 'advance_settlement', label: 'Quyết toán tạm ứng'}, {val: 'others', label: 'Others: Điền nội dung'}];
                                } else {
                                    return [{val: 'others', label: 'Others: Điền nội dung'}];
                                }
                            }
                        }">
                            <template x-for="(row, idx) in rows" :key="idx">
                                <div class="bg-white rounded-xl p-4 border border-gray-200 space-y-3 relative">
                                    <button type="button" @click="if(rows.length > 1) rows.splice(idx, 1)" class="absolute top-2 right-2 text-gray-400 hover:text-red-500">
                                        <i class="fas fa-times"></i>
                                    </button>
                                    <h5 class="text-xs font-bold text-purple-600">Yêu cầu phối hợp con <span x-text="idx + 1"></span></h5>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-[10px] font-bold text-gray-500 uppercase">Team hỗ trợ</label>
                                            <select :name="'requests['+idx+'][support_team]'" x-model="row.support_team" 
                                                @change="
                                                    if(row.support_team === 'technical') {
                                                        row.pic_type = 'all';
                                                        row.support_content = 'speaker';
                                                    } else if(row.support_team === 'sales') {
                                                        row.pic_type = 'assistant';
                                                        row.support_content = 'customer_list';
                                                    } else if(row.support_team === 'accounting') {
                                                        row.pic_type = 'lead';
                                                        row.support_content = 'invoice';
                                                    } else {
                                                        row.pic_type = 'lead';
                                                        row.support_content = 'others';
                                                    }
                                                "
                                                class="w-full border border-gray-300 rounded-lg px-2 py-1 bg-white text-xs">
                                                <option value="technical">Technical Team</option>
                                                <option value="sales">Sales Team</option>
                                                <option value="accounting">Team Kế toán</option>
                                                <option value="other">Team khác (Nhập tay)</option>
                                            </select>
                                        </div>
                                        
                                        <div x-show="row.support_team === 'accounting'" class="md:col-span-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] text-amber-800 flex flex-wrap items-center justify-between gap-2">
                                            <span><i class="fas fa-lightbulb mr-1"></i>Cần <strong>thanh toán / tạm ứng</strong> cho nhà cung cấp? Dùng <strong>Ticket Payment</strong>: nhập được nhiều nhà cung cấp, số tiền, ngân hàng; BOD duyệt chi rồi Kế toán chi và tự trừ Quỹ Hãng.</span>
                                            <button type="button" @click="ticketType = 'payment'" class="px-2.5 py-1 rounded-md bg-purple-600 text-white font-semibold hover:bg-purple-700 shrink-0">Chuyển sang Ticket Payment</button>
                                        </div>

                                        <div x-show="row.support_team === 'other'">
                                            <label class="block text-[10px] font-bold text-gray-500 uppercase">Tên Team khác (*)</label>
                                            <input type="text" :name="'requests['+idx+'][support_team_other]'" x-model="row.support_team_other" 
                                                class="w-full border border-gray-300 rounded-lg px-2 py-1 text-xs" placeholder="Nhập tên bộ phận hỗ trợ...">
                                        </div>

                                        <div>
                                            <label class="block text-[10px] font-bold text-gray-500 uppercase">Người tiếp nhận (P.I.C Group)</label>
                                            <select :name="'requests['+idx+'][pic_type]'" x-model="row.pic_type" class="w-full border border-gray-300 rounded-lg px-2 py-1 bg-white text-xs">
                                                <template x-for="p in getPics(row.support_team)">
                                                    <option :value="p.val" x-text="p.label" :selected="row.pic_type === p.val"></option>
                                                </template>
                                            </select>
                                            <p x-show="row.support_team === 'technical'" class="mt-1 text-[10px] text-blue-600">
                                                <i class="fas fa-ticket-alt mr-0.5"></i> Hệ thống tự tạo Ticket kỹ thuật (Event / Speaker). Kỹ thuật xử lý trên ticket, trạng thái tự cập nhật về đây.
                                            </p>
                                        </div>
                                        
                                        <div>
                                            <label class="block text-[10px] font-bold text-gray-500 uppercase">Nội dung hỗ trợ</label>
                                            <select :name="'requests['+idx+'][support_content]'" x-model="row.support_content" class="w-full border border-gray-300 rounded-lg px-2 py-1 bg-white text-xs">
                                                <template x-for="c in getContents(row.support_team)">
                                                    <option :value="c.val" x-text="c.label" :selected="row.support_content === c.val"></option>
                                                </template>
                                            </select>
                                        </div>
                                        
                                        <div x-show="row.support_content === 'others'">
                                            <label class="block text-[10px] font-bold text-gray-500 uppercase">Điền nội dung khác</label>
                                            <input type="text" :name="'requests['+idx+'][support_content_other]'" x-model="row.support_content_other" class="w-full border border-gray-300 rounded-lg px-2 py-1 text-xs" placeholder="VD: Gửi thư mời, chụp hình...">
                                        </div>
                                        
                                        <div>
                                            <label class="block text-[10px] font-bold text-gray-500 uppercase">Hạn hoàn thành (Deadline)</label>
                                            <input type="datetime-local" :name="'requests['+idx+'][deadline]'" x-model="row.deadline" class="w-full border border-gray-300 rounded-lg px-2 py-1 text-xs">
                                        </div>
                                        
                                        <div class="md:col-span-2">
                                            <label class="block text-[10px] font-bold text-gray-500 uppercase">Ghi chi tiết yêu cầu / Kịch bản / Tiêu chí</label>
                                            <textarea :name="'requests['+idx+'][description]'" x-model="row.description" rows="2" class="w-full border border-gray-300 rounded-lg px-2 py-1 text-xs" placeholder="Mô tả công việc chi tiết, kịch bản mời khách, tiêu chí chọn lọc danh sách..."></textarea>
                                        </div>
                                        
                                        <div class="md:col-span-2">
                                            <label class="block text-[10px] font-bold text-gray-500 uppercase">Đính kèm file liên quan (nếu có)</label>
                                            <input type="file" :name="'request_files_'+idx+'[]'" multiple data-accumulate-files class="w-full text-xs text-gray-500 file:mr-3 file:py-1 file:px-2 file:rounded-md file:border-0 file:text-[10px] file:font-semibold file:bg-violet-50 file:text-violet-700">
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <button type="button" @click="rows.push({support_team: 'technical', support_team_other: '', pic_type: 'all', support_content: 'speaker', support_content_other: '', description: '', deadline: ''})" class="w-full py-1.5 border border-dashed border-purple-300 text-purple-600 rounded-lg text-xs font-semibold hover:bg-purple-50">
                                <i class="fas fa-plus mr-1"></i> Thêm yêu cầu con
                            </button>
                        </div>

                        {{-- TYPE 2: Business Trip --}}
                        <div x-show="ticketType === 'business_trip'" class="bg-white rounded-xl p-4 border border-gray-200 space-y-3">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Ngày xuất phát <span class="text-red-500">*</span></label>
                                    <input type="date" name="departure_date" value="{{ old('departure_date') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-400">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Số lượng nhân sự tham gia <span class="text-red-500">*</span></label>
                                    <input type="number" name="personnel_count" min="1" value="{{ old('personnel_count') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-400" placeholder="VD: 3">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Ghi chú ngày đi (nếu nhiều đoàn khác nhau)</label>
                                    <textarea name="departure_date_note" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-400" placeholder="VD: 2 nhân sự bay ngày 26/04, 1 nhân sự đi xe ngày 27/04...">{{ old('departure_date_note') }}</textarea>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Chi phí dự toán công tác (VND) <span class="text-red-500">*</span></label>
                                    <input type="text" name="amount" value="{{ old('amount') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-400" placeholder="Nhập số tiền">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Đính kèm vé máy bay / Booking <span class="text-gray-400 text-[11px] font-normal">(Tùy chọn)</span></label>
                                    <input type="file" name="trip_files[]" multiple data-accumulate-files class="w-full text-xs text-gray-500 mt-1 file:mr-3 file:py-1 file:px-2 file:rounded-md file:border-0 file:text-[10px] file:bg-violet-50 file:text-violet-700">
                                </div>
                            </div>
                        </div>

                        @php
                            $eventSources = is_array($marketingEvent->funding_sources) ? $marketingEvent->funding_sources : [];
                            $declaredFundsForPayment = ($supplierFunds ?? collect())->map(function($f) {
                                return [
                                    'id' => $f->id,
                                    'fund_type' => $f->fund_type ?: 'brand',
                                    'supplier_id' => $f->supplier_id,
                                    'supplier_name' => $f->owner_name,
                                    'name' => $f->owner_name . ' - ' . $f->name,
                                    'remaining_amount' => (float)$f->remaining_amount,
                                ];
                            })->values();

                            $initialPaymentAllocations = [];
                            if (!empty($eventSources)) {
                                foreach ($eventSources as $es) {
                                    $fId = $es['fund_id'] ?? '';
                                    // Nguồn của sự kiện chưa gắn quỹ: tự khớp với Quỹ hãng đã khai báo cùng hãng (còn nhiều số dư nhất)
                                    if (!$fId && ($es['source_type'] ?? '') === 'brand') {
                                        $srcName = mb_strtolower(trim($es['name'] ?? ''));
                                        $match = $declaredFundsForPayment
                                            ->filter(fn ($f) => $f['fund_type'] !== 'union')
                                            ->filter(fn ($f) => (!empty($es['supplier_id']) && (int) $f['supplier_id'] === (int) $es['supplier_id'])
                                                || ($srcName !== '' && mb_strtolower($f['supplier_name']) === $srcName))
                                            ->sortByDesc('remaining_amount')
                                            ->first();
                                        $fId = $match['id'] ?? '';
                                    } elseif (!$fId && ($es['source_type'] ?? '') === 'union') {
                                        // Nguồn Công đoàn chưa gắn quỹ: khớp với Quỹ Công đoàn còn nhiều số dư nhất
                                        $match = $declaredFundsForPayment
                                            ->filter(fn ($f) => $f['fund_type'] === 'union')
                                            ->sortByDesc('remaining_amount')
                                            ->first();
                                        $fId = $match['id'] ?? '';
                                    }
                                    $fObj = $fId ? $declaredFundsForPayment->firstWhere('id', (int)$fId) : null;
                                    $initialPaymentAllocations[] = [
                                        'fund_id'          => $fId ? (string)$fId : '',
                                        'source_type'      => $es['source_type'] ?? 'fund',
                                        'name'             => $fObj['name'] ?? ($es['name'] ?? ''),
                                        // Không điền sẵn ngân sách kế hoạch của sự kiện: số tiền chi do người lập phiếu nhập
                                        'amount'           => 0,
                                        'remaining_amount' => $fObj['remaining_amount'] ?? 0,
                                        'debt_checked'     => false,
                                    ];
                                }
                            }
                            if (empty($initialPaymentAllocations)) {
                                $initialPaymentAllocations[] = [
                                    'fund_id'          => '',
                                    'source_type'      => 'fund',
                                    'name'             => '',
                                    'amount'           => 0,
                                    'remaining_amount' => 0,
                                    'debt_checked'     => false,
                                ];
                            }
                        @endphp

                        {{-- TYPE 3: Payment --}}
                        <div x-show="ticketType === 'payment'" class="bg-white rounded-xl p-4 border border-gray-200 space-y-4" x-data="{
                            availableFunds: {{ json_encode($declaredFundsForPayment) }},
                            allocations: {{ json_encode($initialPaymentAllocations) }},
                            paymentAmount: '{{ old('amount', '') }}',
                            // Danh sách khoản chi: 1 ticket thanh toán cho nhiều nhà cung cấp
                            paymentLines: {{ Js::from(old('payment_lines') ?: [['content' => '', 'payee' => '', 'amount' => '', 'currency' => 'VND', 'category' => '', 'category_other' => '', 'method' => 'transfer', 'bank_info' => '', 'transfer_note' => '']]) }},
                            addLine() {
                                this.paymentLines.push({ content: '', payee: '', amount: '', currency: 'VND', category: '', category_other: '', method: 'transfer', bank_info: '', transfer_note: '' });
                            },
                            removeLine(idx) {
                                if (this.paymentLines.length > 1) { this.paymentLines.splice(idx, 1); this.recalcFromLines(); }
                            },
                            parseNum(v) {
                                return parseFloat((v + '').replace(/[^\d.]/g, '')) || 0;
                            },
                            linesTotal(currency) {
                                const total = this.paymentLines
                                    .filter(l => (l.currency === 'USD' ? 'USD' : 'VND') === currency)
                                    .reduce((t, l) => t + this.parseNum(l.amount), 0);
                                return Math.round(total * 100) / 100;
                            },
                            hasUsd() {
                                return this.paymentLines.some(l => l.currency === 'USD');
                            },
                            // VND: số nguyên; USD: cho phép 2 số lẻ
                            formatLineAmount(val, currency) {
                                if (currency !== 'USD') {
                                    const digits = (val + '').replace(/[^\d]/g, '');
                                    return digits ? this.formatMoney(digits) : '';
                                }
                                const parts = (val + '').replace(/[^\d.]/g, '').split('.');
                                if (parts[0] === '' && parts.length === 1) return '';
                                const whole = new Intl.NumberFormat('en-US').format(parseInt(parts[0] || '0', 10));
                                return parts.length > 1 ? whole + '.' + parts.slice(1).join('').slice(0, 2) : whole;
                            },
                            formatUsd(val) {
                                return new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(this.parseNum(val));
                            },
                            onLineCurrencyChange(line) {
                                const plain = line.currency === 'USD' ? line.amount : Math.round(this.parseNum(line.amount));
                                line.amount = this.parseNum(line.amount) > 0 ? this.formatLineAmount(plain, line.currency) : '';
                                this.recalcFromLines();
                            },
                            recalcFromLines() {
                                const total = this.linesTotal('VND');
                                this.paymentAmount = total > 0 ? this.formatMoney(total) : '';
                            },
                            addAllocation() {
                                this.allocations.push({
                                    fund_id: '',
                                    source_type: 'fund',
                                    name: '',
                                    amount: 0,
                                    amount_usd: '',
                                    remaining_amount: 0,
                                    debt_checked: false
                                });
                                this.syncPaymentAmount();
                            },
                            removeAllocation(idx) {
                                if (this.allocations.length > 1) {
                                    this.allocations.splice(idx, 1);
                                    this.syncPaymentAmount();
                                }
                            },
                            onFundSelect(item, fundId) {
                                if (!fundId) {
                                    item.fund_id = '';
                                    item.remaining_amount = 0;
                                    return;
                                }
                                const fund = this.availableFunds.find(f => f.id == fundId);
                                if (fund) {
                                    item.fund_id = fund.id;
                                    item.name = fund.name;
                                    item.remaining_amount = fund.remaining_amount;
                                    // Quỹ Công đoàn không phải tiền hãng: không có công nợ hãng
                                    if (fund.fund_type === 'union') item.debt_checked = false;
                                }
                            },
                            isUnionAlloc(item) {
                                if (!item.fund_id) return false;
                                const fund = this.availableFunds.find(f => f.id == item.fund_id);
                                return !!fund && fund.fund_type === 'union';
                            },
                            formatMoney(val) {
                                if (val === null || val === undefined || val === '') return '0';
                                const str = (val + '').replace(/[^\d.-]/g, '');
                                const num = parseFloat(str) || 0;
                                return (num < 0 ? '-' : '') + new Intl.NumberFormat('en-US').format(Math.abs(Math.round(num)));
                            },
                            syncPaymentAmount() {
                                // Có danh sách khoản chi thì tổng tiền lấy theo danh sách khoản chi
                                if (this.linesTotal('VND') > 0 || this.linesTotal('USD') > 0) return;
                                let total = 0;
                                this.allocations.forEach(a => {
                                    total += parseFloat((a.amount + '').replace(/[^\d.]/g, '')) || 0;
                                });
                                if (total > 0) {
                                    this.paymentAmount = this.formatMoney(total);
                                }
                            },
                            getTotalAllocatedUsd() {
                                return this.allocations.reduce((t, a) => t + this.parseNum(a.amount_usd || 0), 0);
                            },
                            // Một nguồn thì tự nhận toàn bộ; nhiều nguồn thì tổng từng loại tiền phải khớp
                            allocationsMatch() {
                                if (this.allocations.length === 1) return this.linesTotal('VND') > 0 || this.linesTotal('USD') > 0;
                                return (this.getTotalAllocated() > 0 || this.getTotalAllocatedUsd() > 0)
                                    && Math.abs(this.getTotalAllocated() - this.linesTotal('VND')) < 1
                                    && Math.abs(this.getTotalAllocatedUsd() - this.linesTotal('USD')) < 0.01;
                            },
                            getTotalAllocated() {
                                let total = 0;
                                this.allocations.forEach(a => {
                                    total += parseFloat((a.amount + '').replace(/[^\d.]/g, '')) || 0;
                                });
                                return total;
                            }
                        }">
                            <input type="hidden" name="funding_allocations" :value="JSON.stringify(allocations)">

                            {{-- 1. THÔNG TIN YÊU CẦU --}}
                            <div>
                                <h5 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">1. Thông tin yêu cầu</h5>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Loại yêu cầu <span class="text-red-500">*</span></label>
                                        <select name="payment_request_type" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-white text-sm focus:ring-2 focus:ring-purple-400">
                                            @foreach(\App\Models\MarketingRequest::PAYMENT_REQUEST_TYPES as $val => $label)
                                                <option value="{{ $val }}" {{ old('payment_request_type', 'payment') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Người đề xuất</label>
                                        <input type="text" value="{{ auth()->user()->name }}" disabled class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 text-gray-600">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Bộ phận</label>
                                        <input type="text" value="{{ auth()->user()->department ?: 'Marketing' }}" disabled class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 text-gray-600">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Hạn thanh toán <span class="text-red-500">*</span></label>
                                        <input type="date" name="payment_due_date" value="{{ old('payment_due_date') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-400">
                                    </div>
                                </div>
                            </div>

                            {{-- 2. THÔNG TIN THANH TOÁN: nhiều nhà cung cấp / khoản chi --}}
                            <div class="pt-3 border-t border-gray-100">
                                <div class="flex flex-wrap items-end justify-between gap-2 mb-2">
                                    <h5 class="text-xs font-bold text-gray-700 uppercase tracking-wider">2. Thông tin thanh toán <span class="normal-case font-normal text-gray-400">(mỗi nhà cung cấp / khoản chi một dòng)</span></h5>
                                </div>

                                <div class="space-y-3">
                                    <template x-for="(line, lIdx) in paymentLines" :key="lIdx">
                                        <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-3 relative">
                                            <div class="flex items-center justify-between mb-2">
                                                <span class="text-xs font-bold text-purple-700">Khoản chi <span x-text="lIdx + 1"></span></span>
                                                <button type="button" x-show="paymentLines.length > 1" @click="removeLine(lIdx)" class="text-gray-400 hover:text-red-500 text-xs"><i class="fas fa-times"></i> Xóa</button>
                                            </div>
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                                                <div>
                                                    <label class="block text-[10px] font-bold text-gray-500 uppercase">Người nhận thanh toán / Nhà cung cấp <span class="text-red-500">*</span></label>
                                                    <input type="text" :name="'payment_lines[' + lIdx + '][payee]'" x-model="line.payee" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white" placeholder="Nhập tên người nhận / nhà cung cấp...">
                                                </div>
                                                <div>
                                                    <label class="block text-[10px] font-bold text-gray-500 uppercase">Nội dung thanh toán</label>
                                                    <input type="text" :name="'payment_lines[' + lIdx + '][content]'" x-model="line.content" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white" placeholder="VD: Thanh toán chi phí tiệc, in backdrop...">
                                                </div>
                                                <div>
                                                    <label class="block text-[10px] font-bold text-gray-500 uppercase">Số tiền đề xuất <span class="text-red-500">*</span></label>
                                                    <div class="flex gap-1">
                                                        <input type="text" inputmode="decimal" :name="'payment_lines[' + lIdx + '][amount]'" :value="line.amount"
                                                               @input="line.amount = formatLineAmount($event.target.value, line.currency); $event.target.value = line.amount; recalcFromLines()"
                                                               class="flex-1 min-w-0 border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white text-right font-bold" placeholder="0">
                                                        <select :name="'payment_lines[' + lIdx + '][currency]'" x-model="line.currency" @change="onLineCurrencyChange(line)"
                                                                class="w-20 border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white font-semibold">
                                                            <option value="VND">VND</option>
                                                            <option value="USD">USD</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div>
                                                    <label class="block text-[10px] font-bold text-gray-500 uppercase">Hạng mục chi phí <span class="text-red-500">*</span></label>
                                                    <select :name="'payment_lines[' + lIdx + '][category]'" x-model="line.category" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white">
                                                        <option value="">-- Chọn hạng mục --</option>
                                                        @foreach(\App\Models\MarketingRequest::PAYMENT_CATEGORIES as $val => $label)
                                                            <option value="{{ $val }}">{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                    <template x-if="line.category === 'other'">
                                                        <input type="text" maxlength="150" :name="'payment_lines[' + lIdx + '][category_other]'" x-model="line.category_other"
                                                               class="mt-1 w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white" placeholder="Ghi rõ hạng mục khác là gì *">
                                                    </template>
                                                </div>
                                                <div>
                                                    <label class="block text-[10px] font-bold text-gray-500 uppercase">Hình thức thanh toán</label>
                                                    <select :name="'payment_lines[' + lIdx + '][method]'" x-model="line.method" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white">
                                                        @foreach(\App\Models\MarketingRequest::PAYMENT_METHODS as $val => $label)
                                                            <option value="{{ $val }}">{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div x-show="line.method === 'transfer'">
                                                    <label class="block text-[10px] font-bold text-gray-500 uppercase">Thông tin ngân hàng <span class="text-red-500">*</span></label>
                                                    <input type="text" :name="'payment_lines[' + lIdx + '][bank_info]'" x-model="line.bank_info" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white" placeholder="Tên ngân hàng – Số tài khoản – Chủ tài khoản">
                                                </div>
                                                <div x-show="line.method === 'transfer'" class="md:col-span-2">
                                                    <label class="block text-[10px] font-bold text-gray-500 uppercase">Nội dung chuyển khoản</label>
                                                    <input type="text" :name="'payment_lines[' + lIdx + '][transfer_note]'" x-model="line.transfer_note" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white" placeholder="Nhập nội dung chuyển khoản...">
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2 mt-2">
                                    <button type="button" @click="addLine()" class="px-3 py-1.5 border border-dashed border-purple-300 text-purple-600 rounded-lg text-xs font-semibold hover:bg-purple-50">
                                        <i class="fas fa-plus mr-1"></i> Thêm nhà cung cấp / khoản chi
                                    </button>
                                    <div class="text-sm text-right">
                                        <div><span class="text-gray-500">Tổng VND:</span> <strong class="text-purple-700" x-text="formatMoney(linesTotal('VND')) + ' VND'"></strong></div>
                                        <div x-show="hasUsd()"><span class="text-gray-500">Tổng USD:</span> <strong class="text-blue-700" x-text="formatUsd(linesTotal('USD')) + ' USD'"></strong></div>
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-3 border-t border-gray-100">
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Ghi chú chung <span class="text-gray-400 text-[11px] font-normal normal-case">(để trống sẽ tự tóm tắt từ các khoản chi)</span></label>
                                    <textarea name="payment_content" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-400" placeholder="VD: Thanh toán chi phí tổ chức sự kiện...">{{ old('payment_content') }}</textarea>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Tổng số tiền cần chi (VND)</label>
                                    <input type="text" name="amount" x-model="paymentAmount" readonly
                                        class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm font-bold text-gray-900 bg-gray-50"
                                        placeholder="Tự tính từ các khoản chi">
                                    <p class="text-[11px] text-gray-400 mt-0.5">Tự cộng từ các khoản chi VND ở trên.</p>
                                </div>
                                <div x-show="hasUsd()">
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Tổng số tiền cần chi (USD)</label>
                                    <input type="text" :value="formatUsd(linesTotal('USD'))" readonly
                                        class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm font-bold text-blue-700 bg-gray-50">
                                    <p class="text-[11px] text-gray-400 mt-0.5">Tự cộng từ các khoản chi USD. Kế toán nhập tỷ giá quy ra VND khi xác nhận đã chi.</p>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Số tiền bằng chữ</label>
                                    <input type="text" name="amount_in_words" value="{{ old('amount_in_words') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-400" placeholder="Bằng chữ (VD: Bốn trăm nghìn đồng)">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Mã request phối hợp liên kết (nếu có)</label>
                                    <input type="text" name="reference_request_code" value="{{ old('reference_request_code') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-400" placeholder="VD: REQ-2026-0001">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Hóa đơn / Bảng tính đính kèm <span class="text-gray-400 text-[11px] font-normal">(Tùy chọn)</span></label>
                                    <input type="file" name="payment_files[]" multiple data-accumulate-files class="w-full text-xs text-gray-500 mt-1 file:mr-3 file:py-1 file:px-2 file:rounded-md file:border-0 file:text-[10px] file:bg-violet-50 file:text-violet-700">
                                </div>
                            </div>

                            {{-- PHÂN BỔ NGUỒN TIỀN / QUỸ HÃNG ĐÃ KHAI BÁO --}}
                            <div class="pt-3 border-t border-gray-100 space-y-3">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <h5 class="text-xs font-bold text-gray-700 uppercase tracking-wider flex items-center gap-1.5">
                                            <i class="fas fa-coins text-emerald-600"></i> Phân bổ nguồn tiền chi trả (Đồng bộ nhiều quỹ & Cảnh báo số dư)
                                        </h5>
                                        <p class="text-[11px] text-gray-400">Chọn quỹ hãng đã khai báo, nhập số tiền tương ứng và nhận cảnh báo nếu vượt quá số dư trong quỹ.</p>
                                    </div>
                                    <button type="button" @click="addAllocation()" class="px-2.5 py-1 text-xs font-bold rounded-lg bg-purple-50 text-purple-700 hover:bg-purple-100 transition-colors">
                                        <i class="fas fa-plus mr-1"></i> Thêm nguồn chi
                                    </button>
                                </div>

                                <div class="border border-gray-200 rounded-xl overflow-hidden">
                                    <table class="w-full text-xs text-left">
                                        <thead class="bg-gray-50 text-gray-500 font-bold uppercase text-[11px]">
                                            <tr>
                                                <th class="p-2.5 min-w-[220px]">Nguồn tiền / Quỹ Hãng</th>
                                                <th class="p-2.5 w-44 text-right">Số tiền chi (VND)</th>
                                                <th class="p-2.5 w-28 text-right" x-show="hasUsd()">Số tiền chi (USD)</th>
                                                <th class="p-2.5 w-44">Ghi nhận công nợ hãng</th>
                                                <th class="p-2.5 w-10 text-center">Xóa</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100">
                                            <template x-for="(alloc, aIdx) in allocations" :key="aIdx">
                                                <tr class="hover:bg-gray-50/50" :class="alloc.fund_id && parseFloat((alloc.amount + '').replace(/[^\d.-]/g, '')) > parseFloat(alloc.remaining_amount || 0) ? 'bg-amber-50/30' : ''">
                                                    <td class="p-2.5 align-top space-y-1">
                                                        <select x-model="alloc.fund_id" @change="onFundSelect(alloc, $event.target.value)"
                                                            class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white focus:ring-1 focus:ring-purple-400">
                                                            <option value="">-- Chọn Quỹ đã khai báo (hoặc nguồn khác) --</option>
                                                            <optgroup label="Quỹ Hãng">
                                                                <template x-for="f in availableFunds.filter(f => f.fund_type !== 'union')" :key="f.id">
                                                                    <option :value="f.id" :selected="alloc.fund_id == f.id" x-text="f.name + ' (Số dư: ' + formatMoney(f.remaining_amount) + ' đ' + (f.remaining_amount < 0 ? ' - Đang âm / Hãng nợ' : '') + ')'"></option>
                                                                </template>
                                                            </optgroup>
                                                            <optgroup label="Quỹ Công đoàn" x-show="availableFunds.some(f => f.fund_type === 'union')">
                                                                <template x-for="f in availableFunds.filter(f => f.fund_type === 'union')" :key="f.id">
                                                                    <option :value="f.id" :selected="alloc.fund_id == f.id" x-text="f.name + ' (Số dư: ' + formatMoney(f.remaining_amount) + ' đ' + (f.remaining_amount < 0 ? ' - Đang âm' : '') + ')'"></option>
                                                                </template>
                                                            </optgroup>
                                                        </select>
                                                        <div x-show="!alloc.fund_id">
                                                            <input type="text" x-model="alloc.name" placeholder="Gõ tên nguồn chi (VD: Ngân sách CT, Margin Sales...)"
                                                                class="w-full border border-gray-300 rounded-lg px-2 py-1 text-xs focus:ring-1 focus:ring-purple-400">
                                                            <p class="mt-1 text-[11px] text-amber-700">
                                                                <i class="fas fa-info-circle mr-0.5"></i>Nguồn ngoài các quỹ đã khai báo: khi thanh toán sẽ <b>không trừ</b> vào Quỹ hãng / Quỹ Công đoàn. Muốn trừ quỹ, hãy chọn quỹ ở ô trên.
                                                            </p>
                                                        </div>
                                                        <template x-if="alloc.fund_id">
                                                            <div class="flex items-center gap-1.5 text-[11px]" :class="alloc.remaining_amount < 0 ? 'text-rose-600 font-semibold' : 'text-gray-500'">
                                                                <i class="fas fa-wallet" :class="alloc.remaining_amount < 0 ? 'text-rose-500' : 'text-emerald-600'"></i>
                                                                <span>Số dư khả dụng:</span>
                                                                <span :class="alloc.remaining_amount < 0 ? 'font-bold text-rose-600' : 'font-bold text-emerald-700'" x-text="formatMoney(alloc.remaining_amount) + ' đ' + (alloc.remaining_amount < 0 ? (isUnionAlloc(alloc) ? ' (Đang âm)' : ' (Đang âm / Hãng nợ)') : '')"></span>
                                                            </div>
                                                        </template>
                                                    </td>
                                                    <td class="p-2.5 align-top text-right">
                                                        <input type="text"
                                                            :value="formatMoney(alloc.amount)"
                                                            @input="alloc.amount = $event.target.value.replace(/[^\d]/g, ''); syncPaymentAmount()"
                                                            class="w-full border rounded-lg px-2.5 py-1.5 text-xs text-right font-bold text-gray-800 focus:ring-1 focus:ring-purple-400"
                                                            :class="alloc.fund_id && parseFloat((alloc.amount + '').replace(/[^\d.-]/g, '')) > parseFloat(alloc.remaining_amount || 0) ? 'border-amber-400 bg-amber-50/40 text-amber-900' : 'border-gray-300'"
                                                            placeholder="0">
                                                        <template x-if="alloc.fund_id && parseFloat((alloc.amount + '').replace(/[^\d.-]/g, '')) > parseFloat(alloc.remaining_amount || 0)">
                                                            <div class="mt-1 text-[11px] font-medium text-amber-800 bg-amber-50 border border-amber-300 rounded-lg px-2.5 py-1 text-left flex items-start gap-1.5">
                                                                <i class="fas fa-exclamation-triangle text-amber-500 mt-0.5 shrink-0 text-xs"></i>
                                                                <div>
                                                                    <span class="font-bold">Cảnh báo vượt quỹ:</span> Số tiền chi vượt quá số dư khả dụng (<span x-text="formatMoney(alloc.remaining_amount)"></span> đ).
                                                                    <span class="text-amber-700 block text-[10px] mt-0.5" x-text="isUnionAlloc(alloc) ? 'Vẫn được phép tạo ticket chi (Quỹ Công đoàn sẽ âm, cần bổ sung quỹ sau).' : 'Vẫn được phép tạo ticket chi (quỹ sẽ âm, ghi nhận hãng nợ để cập nhật/bổ sung sau).'"></span>
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </td>
                                                    <td class="p-2.5 align-top text-right" x-show="hasUsd()">
                                                        <input type="text" inputmode="decimal" :value="alloc.amount_usd || ''"
                                                            @input="alloc.amount_usd = formatLineAmount($event.target.value, 'USD'); $event.target.value = alloc.amount_usd"
                                                            class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs text-right font-bold text-gray-800 focus:ring-1 focus:ring-purple-400" placeholder="0">
                                                    </td>
                                                    <td class="p-2.5 align-top">
                                                        <label x-show="!isUnionAlloc(alloc)" class="inline-flex items-center gap-1.5 cursor-pointer mt-1.5">
                                                            <input type="checkbox" x-model="alloc.debt_checked" class="rounded border-gray-300 text-purple-600 focus:ring-purple-400 h-4 w-4">
                                                            <span class="text-[11px] text-gray-600 select-none">Hãng hoàn trả sau</span>
                                                        </label>
                                                        <span x-show="isUnionAlloc(alloc)" class="inline-block mt-1.5 text-[11px] text-amber-700" title="Quỹ Công đoàn không phát sinh công nợ hãng">
                                                            <i class="fas fa-users-cog mr-0.5"></i>Quỹ Công đoàn
                                                        </span>
                                                    </td>
                                                    <td class="p-2.5 align-top text-center">
                                                        <button type="button" @click="removeAllocation(aIdx)" :disabled="allocations.length <= 1"
                                                            class="text-gray-400 hover:text-red-600 disabled:opacity-30 transition-colors p-1 mt-1">
                                                            <i class="fas fa-trash-alt"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                        <tfoot class="bg-gray-50 border-t border-gray-200">
                                            <tr>
                                                <td class="p-2.5 font-bold text-gray-700 text-right">Tổng phân bổ:</td>
                                                <td class="p-2.5 text-right font-black text-purple-700 text-sm">
                                                    <span x-text="formatMoney(getTotalAllocated()) + ' đ'"></span>
                                                </td>
                                                <td class="p-2.5 text-right font-black text-blue-700 text-sm" x-show="hasUsd()">
                                                    <span x-text="formatUsd(getTotalAllocatedUsd()) + ' USD'"></span>
                                                </td>
                                                <td colspan="2" class="p-2.5 text-gray-400 text-[11px]">
                                                    <span x-show="allocationsMatch()" class="text-emerald-600 font-semibold">✓ Đã khớp với phiếu chi</span>
                                                </td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        </div>

                        {{-- TYPE 4: Others --}}
                        <div x-show="ticketType === 'others'" class="bg-white rounded-xl p-4 border border-gray-200 space-y-3">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Chọn người hỗ trợ phối hợp <span class="text-red-500">*</span></label>
                                    <select name="assigned_to" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-white text-sm focus:ring-2 focus:ring-purple-400">
                                        <option value="">-- Chọn nhân sự --</option>
                                        @foreach($users as $u)
                                            <option value="{{ $u->id }}" {{ old('assigned_to') == $u->id ? 'selected' : '' }}>{{ $u->name }} ({{ $u->department }} - {{ $u->position }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Tài liệu đính kèm (nếu có)</label>
                                    <input type="file" name="other_files[]" multiple data-accumulate-files class="w-full text-xs text-gray-500 mt-1 file:mr-3 file:py-1 file:px-2 file:rounded-md file:border-0 file:text-[10px] file:bg-violet-50 file:text-violet-700">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Nội dung yêu cầu phối hợp chi tiết <span class="text-red-500">*</span></label>
                                    <textarea name="description" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-400" placeholder="Chi tiết các nội dung phối hợp khác...">{{ old('description') }}</textarea>
                                </div>
                            </div>
                        </div>

                        <div class="flex gap-2 justify-end pt-2 border-t border-gray-200">
                            <div data-ticket-errors-bottom class="hidden flex-1 self-center text-xs font-semibold text-red-600"></div>
                            <button type="submit" class="px-5 py-2 bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold rounded-xl shadow-sm transition-colors">Gửi Ticket yêu cầu</button>
                            <button type="button" @click="showCreateTicket = false" class="px-5 py-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-600 text-xs rounded-xl">Hủy</button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- BẢNG THEO DÕI CÁC YÊU CẦU (STEP 3) --}}
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-sm font-bold text-gray-500 uppercase tracking-wide mb-4 flex items-center gap-2 border-b border-gray-100 pb-3">
                    <i class="fas fa-list-ol text-blue-500"></i> Bảng tiến độ theo dõi yêu cầu (SLA)
                </h3>
                @php
                    // Lọc yêu cầu theo quyền hiển thị
                    $allRequestsQuery = \App\Models\MarketingRequest::where('marketing_event_id', $marketingEvent->id)
                        ->with(['assignee', 'ticket', 'comments.user', 'technicalTicket.assignedTo']);
                    $requestsList = $allRequestsQuery->forUser(auth()->user())->latest()->get();
                @endphp
                @if($requestsList->isEmpty())
                    <p class="text-xs text-gray-400 italic text-center py-6">Chưa có yêu cầu hỗ trợ nào cho hoạt động này.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left text-gray-500">
                            <thead class="text-xs text-gray-400 uppercase bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3">Yêu cầu</th>
                                    <th class="px-4 py-3">Mô tả chi tiết</th>
                                    <th class="px-4 py-3">Người/Bộ phận xử lý</th>
                                    @if($isMarketingOrBOD)
                                    <th class="px-4 py-3">Giá trị phát sinh</th>
                                    @endif
                                    <th class="px-4 py-3 text-center">Trạng thái</th>
                                    <th class="px-4 py-3 text-center">Thời hạn (SLA)</th>
                                    <th class="px-4 py-3 text-center">Thảo luận & Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($requestsList as $req)
                                    @php
                                        // Kiểm tra quá hạn
                                        $isOverdue = false;
                                        $slaLabel = '';
                                        $slaColor = '';
                                        
                                        // Chỉ hiển thị cảnh báo quá hạn, KHÔNG ghi đè trạng thái trong DB
                                        // (trước đây ghi đè làm mất trạng thái Chờ duyệt / Chờ thanh toán / Đang thực hiện,
                                        // và hạn chỉ có ngày bị tính quá hạn ngay từ 00:00 của ngày đó)
                                        $isOverdue = $req->is_overdue;

                                        if ($req->status === 'completed') {
                                            $slaLabel = '✅ Hoàn thành';
                                            $slaColor = 'text-green-600 bg-green-50 border border-green-100';
                                        } elseif ($req->status === 'overdue' || $isOverdue) {
                                            $slaLabel = '⚠️ Quá hạn';
                                            $slaColor = 'text-red-700 bg-red-50 border border-red-200 font-bold';
                                        } elseif ($req->deadline) {
                                            // Dùng hạn thực tế (hạn chỉ có ngày → hết ngày) để không ra "Còn -11h"
                                            $deadline = $req->effective_deadline;
                                            $remaining = max(1, (int) ceil(now()->diffInMinutes($deadline, false) / 60));
                                            if ($remaining > 24) {
                                                $days = ceil($remaining / 24);
                                                $slaLabel = "⏳ Còn {$days} ngày";
                                                $slaColor = 'text-blue-600 bg-blue-50 border border-blue-100';
                                            } else {
                                                $slaLabel = "⏳ Còn {$remaining}h";
                                                $slaColor = 'text-amber-600 bg-amber-50 border border-amber-100';
                                            }
                                        } else {
                                            $slaLabel = '—';
                                            $slaColor = 'text-gray-400 bg-gray-50 border border-gray-100';
                                        }
                                    @endphp
                                    <tr class="border-b border-gray-100 hover:bg-gray-50/50 {{ $isOverdue ? 'bg-red-50/30' : '' }}">
                                        <td class="px-4 py-3 min-w-[200px]">
                                            <p class="font-bold text-gray-900">{{ $req->support_content_label }}</p>
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-[11px] font-semibold">
                                                    <i class="fas fa-users mr-1 text-[10px]"></i>{{ $req->support_team_label }}
                                                </span>
                                                @if($req->ticket && $req->ticket->type !== 'internal_collaboration')
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 text-[11px] font-semibold">{{ $req->ticket->type_label }}</span>
                                                @endif
                                            </div>
                                            @if($req->technicalTicket)
                                                <div class="mt-1.5 inline-flex items-center gap-1 rounded-md border border-blue-200 bg-blue-50 pl-2 pr-1 py-0.5">
                                                    <i class="fas fa-ticket-alt text-[10px] text-blue-500"></i>
                                                    <a href="{{ route('technical-tickets.show', $req->technical_ticket_id) }}" target="_blank"
                                                       class="font-mono text-[11px] font-bold text-blue-700 hover:underline">{{ $req->technicalTicket->code }}</a>
                                                    <button type="button" title="Copy mã ticket"
                                                        onclick="navigator.clipboard.writeText('{{ $req->technicalTicket->code }}').then(() => { this.innerHTML = '<i class=&quot;fas fa-check text-[10px]&quot;></i>'; setTimeout(() => this.innerHTML = '<i class=&quot;far fa-copy text-[10px]&quot;></i>', 1500); })"
                                                        class="w-5 h-5 inline-flex items-center justify-center rounded text-blue-500 hover:bg-blue-100">
                                                        <i class="far fa-copy text-[10px]"></i>
                                                    </button>
                                                </div>
                                            @endif
                                            <p class="mt-1 text-[11px] text-gray-400">{{ $req->code }} · tạo {{ $req->created_at?->format('d/m H:i') }}</p>
                                        </td>
                                        <td class="px-4 py-3 text-gray-700">
                                            @if($req->description)
                                                <p class="text-xs whitespace-pre-line line-clamp-3 max-w-[260px]" title="{{ $req->description }}">{{ $req->description }}</p>
                                            @else
                                                <p class="text-xs text-gray-300 italic">Không có mô tả</p>
                                            @endif
                                            @if($req->support_content === 'invite_customers')
                                                <div class="mt-2 p-2 bg-purple-50/50 rounded-lg border border-purple-100/50 space-y-1">
                                                    <span class="text-[9px] uppercase font-black text-purple-700 tracking-wider"><i class="fas fa-tasks mr-1"></i>Tiến độ Sales mời khách:</span>
                                                    @php
                                                        $amGrouped = $marketingEvent->customers->groupBy('am');
                                                    @endphp
                                                    @if($amGrouped->isEmpty())
                                                        <p class="text-[10px] text-gray-400 italic">Chưa gán khách mời nào.</p>
                                                    @else
                                                        <div class="space-y-1">
                                                            @foreach($amGrouped as $amId => $amGuests)
                                                                @php
                                                                    $amUser = \App\Models\User::find($amId);
                                                                    $amTotal = $amGuests->count();
                                                                    $amUpdated = $amGuests->filter(fn($g) => $g->pivot->status !== 'not_contacted')->count();
                                                                    $isAmCompleted = $amTotal > 0 && $amTotal === $amUpdated;
                                                                @endphp
                                                                @if($amUser)
                                                                    <div class="flex items-center justify-between text-[10px] gap-3">
                                                                        <span class="font-semibold text-gray-600 truncate max-w-[120px]">{{ $amUser->name }}</span>
                                                                        <span class="font-bold {{ $isAmCompleted ? 'text-green-600' : 'text-amber-600' }} shrink-0">
                                                                            {{ $amUpdated }}/{{ $amTotal }} {{ $isAmCompleted ? '✓' : '' }}
                                                                        </span>
                                                                    </div>
                                                                @endif
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3">
                                            @if($req->assigned_to)
                                                <span class="font-semibold text-gray-700"><i class="fas fa-user-circle mr-1 text-gray-400"></i>{{ $req->assignee->name }}</span>
                                                <p class="text-[10px] text-gray-400">{{ $req->assignee->department }} - {{ $req->assignee->position }}</p>
                                            @else
                                                @if($req->ticket && in_array($req->ticket->type, ['payment', 'business_trip'], true))
                                                    @php
                                                        $flowLabel = match ($req->status) {
                                                            'pending_approval' => ['Chờ BOD duyệt', 'text-amber-700 bg-amber-50 border-amber-100', 'fa-user-tie'],
                                                            'pending_payment'  => ['Chờ Kế toán chi', 'text-blue-700 bg-blue-50 border-blue-100', 'fa-money-check-alt'],
                                                            'completed'        => [$req->ticket->type === 'payment' ? 'Kế toán đã chi' : 'BOD đã duyệt', 'text-emerald-700 bg-emerald-50 border-emerald-100', 'fa-check-circle'],
                                                            'rejected'         => ['Bị từ chối', 'text-gray-600 bg-gray-50 border-gray-200', 'fa-ban'],
                                                            default            => [$req->status_label, 'text-gray-600 bg-gray-50 border-gray-200', 'fa-circle'],
                                                        };
                                                    @endphp
                                                    <span class="text-xs font-bold px-2 py-0.5 rounded-full border {{ $flowLabel[1] }}"><i class="fas {{ $flowLabel[2] }} mr-1"></i>{{ $flowLabel[0] }}</span>
                                                    <p class="text-[10px] text-gray-400 mt-0.5">{{ $req->ticket->type === 'payment' ? 'BOD duyệt → Kế toán chi' : 'BOD duyệt' }}</p>
                                                @else
                                                @php $isTeamPickup = $req->technicalTicket ? $req->technicalTicket->isSelfPickupAllowed() : !in_array($req->pic_type, ['lead', 'assistant'], true); @endphp
                                                <span class="text-xs font-bold px-2 py-0.5 rounded-full border {{ $isTeamPickup ? 'text-emerald-700 bg-emerald-50 border-emerald-100' : 'text-amber-600 bg-amber-50 border-amber-100' }}">
                                                    <i class="fas {{ $isTeamPickup ? 'fa-hand-paper' : 'fa-users-cog' }} mr-1"></i>{{ $req->pending_pic_label }}
                                                </span>
                                                <p class="text-[10px] text-gray-400 mt-0.5">Team {{ $req->support_team_label }}</p>
                                                @endif
                                            @endif
                                        </td>
                                        @if($isMarketingOrBOD)
                                        <td class="px-4 py-3 font-bold text-gray-700">
                                            {{ ($req->amount || $req->payment_totals['USD'] > 0) ? \App\Models\MarketingRequest::formatTotals($req->payment_totals) : '—' }}
                                        </td>
                                        @endif
                                        <td class="px-4 py-3 text-center">
                                            <span class="inline-block px-2.5 py-0.5 text-xs font-bold rounded-full {{ $req->status_color }}">
                                                {{ $req->technicalTicket ? $req->technicalTicket->status_label_vi : $req->status_label }}
                                            </span>
                                            @if($req->technicalTicket)
                                                <p class="mt-1 text-[10px] text-gray-400">theo ticket kỹ thuật</p>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <span class="inline-block px-2.5 py-0.5 text-xs font-bold rounded-full {{ $slaColor }}">
                                                {{ $slaLabel }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <button data-request="{{ json_encode(array_merge($req->toArray(), ['payment_totals' => $req->payment_totals, 'needs_exchange_rate' => $req->needs_exchange_rate, 'payment_total_label' => \App\Models\MarketingRequest::formatTotals($req->payment_totals), 'support_content_label' => $req->support_content_label, 'support_team_label' => $req->support_team_label, 'status_label' => $req->status_label, 'pending_pic_label' => $req->pending_pic_label, 'technical_ticket_code' => $req->technicalTicket?->code, 'technical_ticket_url' => $req->technical_ticket_id ? route('technical-tickets.show', $req->technical_ticket_id) : null, 'technical_ticket_status' => $req->technicalTicket?->status_label_vi])) }}" data-request-id="{{ $req->id }}" @click="currentRequest = JSON.parse($el.dataset.request); showRequestDetailModal = true"
                                                class="px-3 py-1 bg-violet-600 text-white text-xs font-bold rounded-lg hover:bg-violet-700 transition-colors">
                                                <i class="fas fa-folder-open mr-1"></i> Chi tiết & xử lý
                                            </button>
                                            @if($req->technicalTicket)
                                                <a href="{{ route('technical-tickets.show', $req->technical_ticket_id) }}" target="_blank"
                                                   class="mt-1.5 inline-flex items-center px-3 py-1 bg-blue-600 text-white text-xs font-bold rounded-lg hover:bg-blue-700 transition-colors">
                                                    <i class="fas fa-external-link-alt mr-1"></i> Mở ticket KT
                                                </a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>






        {{-- ── SLIDE PANEL / MODAL CHI TIẾT TICKET & COMM (STEP 3 DETAIL) ── --}}
        <div x-show="showRequestDetailModal" class="relative z-50" aria-labelledby="modal-title" role="dialog" aria-modal="true" style="display: none;">
            <div class="fixed inset-0 bg-gray-500/75 transition-opacity" @click="showRequestDetailModal = false" x-show="showRequestDetailModal" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>

            <div class="fixed inset-0 z-50 w-screen overflow-y-auto">
                <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                    
                    <div class="relative transform overflow-hidden rounded-2xl bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg" x-show="showRequestDetailModal" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">
                        
                        <template x-if="currentRequest">
                            <div class="px-5 py-4 border-b border-gray-100 flex justify-between items-center bg-violet-50/50">
                                <h3 class="text-sm font-bold text-violet-800">
                                    <i class="fas fa-ticket-alt mr-2"></i> <span x-text="(currentRequest.support_content_label || 'Đầu việc') + ' · Team ' + (currentRequest.support_team_label || currentRequest.support_team)"></span> <span class="ml-2 text-xs font-normal opacity-70" x-text="currentRequest.code"></span>
                                </h3>
                                <button type="button" @click="showRequestDetailModal = false" class="text-gray-400 hover:text-gray-600">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </template>

                        <div class="px-6 py-4 space-y-4 max-h-[480px] overflow-y-auto">
                            <template x-if="currentRequest">
                                <div class="space-y-3">
                                    {{-- Status and content --}}
                                    <div class="flex items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                        <div>
                                            <span class="text-[10px] uppercase font-bold text-gray-400 block">Nội dung hỗ trợ</span>
                                            <span class="text-sm font-bold text-gray-800" x-text="currentRequest.support_content === 'others' ? currentRequest.support_content_other : currentRequest.support_content"></span>
                                        </div>
                                        <span class="px-2.5 py-0.5 text-xs font-bold rounded-full" :class="currentRequest.status === 'completed' ? 'bg-green-100 text-green-800' : (currentRequest.status === 'overdue' ? 'bg-red-100 text-red-800 animate-pulse' : 'bg-amber-100 text-amber-800')" x-text="currentRequest.status_label || currentRequest.status"></span>
                                    </div>

                                    {{-- Description --}}
                                    <div>
                                        <span class="text-[10px] uppercase font-bold text-gray-400 block">Mô tả công việc</span>
                                        <p class="text-xs text-gray-700 bg-gray-50 p-2.5 rounded-lg border border-gray-100 whitespace-pre-line" x-text="currentRequest.description || 'Không có mô tả chi tiết'"></p>
                                    </div>

                                    {{-- Deadline / Departure details --}}
                                    <div class="grid grid-cols-2 gap-3 text-xs border-b border-gray-100 pb-3">
                                        <div>
                                            <span class="text-[10px] uppercase font-bold text-gray-400 block">Hạn hoàn thành (SLA)</span>
                                            <span class="font-semibold text-gray-700" x-text="currentRequest.deadline ? new Date(currentRequest.deadline).toLocaleString('vi-VN') : '—'"></span>
                                        </div>
                                        <div>
                                            <span class="text-[10px] uppercase font-bold text-gray-400 block">Bộ phận phụ trách</span>
                                            <span class="font-semibold text-gray-700 uppercase" x-text="currentRequest.support_team"></span>
                                        </div>

                                        {{-- If Business Trip fields exist --}}
                                        <template x-if="currentRequest.departure_date">
                                            <div class="col-span-2 grid grid-cols-2 gap-2 pt-2 border-t border-gray-50">
                                                <div>
                                                    <span class="text-[10px] uppercase font-bold text-gray-400 block">Ngày đi</span>
                                                    <span class="font-semibold text-gray-700" x-text="currentRequest.departure_date"></span>
                                                </div>
                                                <div>
                                                    <span class="text-[10px] uppercase font-bold text-gray-400 block">Số nhân sự đi</span>
                                                    <span class="font-semibold text-gray-700" x-text="currentRequest.personnel_count + ' người'"></span>
                                                </div>
                                                <div class="col-span-2" x-show="currentRequest.departure_date_note">
                                                    <span class="text-[10px] uppercase font-bold text-gray-400 block">Note ngày đi</span>
                                                    <span class="text-xs text-gray-600 block" x-text="currentRequest.departure_date_note"></span>
                                                </div>
                                            </div>
                                        </template>

                                        {{-- If Payment fields exist (Kế toán cũng cần xem để chi) --}}
                                        @if($isMarketingOrBOD || auth()->user()->hasRole('accountant'))
                                        <template x-if="currentRequest.amount">
                                             <div class="col-span-2 pt-2 border-t border-gray-50 space-y-1">
                                                 <div class="flex justify-between">
                                                     <span class="text-[10px] uppercase font-bold text-gray-400">Số tiền yêu cầu</span>
                                                     <span class="font-bold text-emerald-600 text-right" x-text="currentRequest.payment_total_label || (new Intl.NumberFormat('vi-VN').format(currentRequest.amount) + ' VND')"></span>
                                                 </div>
                                                 <div class="text-[11px] text-right" x-show="Number((currentRequest.payment_totals || {}).USD || 0) > 0">
                                                     <span class="text-amber-700" x-show="currentRequest.needs_exchange_rate">Phần USD sẽ quy ra VND khi Kế toán nhập tỷ giá lúc chi.</span>
                                                     <span class="text-gray-500" x-show="!currentRequest.needs_exchange_rate" x-text="'Tỷ giá ' + new Intl.NumberFormat('en-US').format(currentRequest.payment_exchange_rate || 0) + ' → quy đổi: ' + new Intl.NumberFormat('en-US').format(currentRequest.amount) + ' VND'"></span>
                                                 </div>
                                                 <div x-show="currentRequest.amount_in_words">
                                                     <span class="text-[10px] uppercase font-bold text-gray-400 block">Bằng chữ</span>
                                                     <span class="text-xs text-gray-600 italic block" x-text="currentRequest.amount_in_words"></span>
                                                 </div>
                                                 <div class="grid grid-cols-2 gap-2 text-xs" x-show="currentRequest.payment_request_type || currentRequest.payment_due_date">
                                                     <div x-show="currentRequest.payment_request_type">
                                                         <span class="text-[10px] uppercase font-bold text-gray-400 block">Loại yêu cầu</span>
                                                         <span class="font-semibold text-gray-700" x-text="({{ Js::from(\App\Models\MarketingRequest::PAYMENT_REQUEST_TYPES) }})[currentRequest.payment_request_type] || currentRequest.payment_request_type"></span>
                                                     </div>
                                                     <div x-show="currentRequest.payment_due_date">
                                                         <span class="text-[10px] uppercase font-bold text-gray-400 block">Hạn thanh toán</span>
                                                         <span class="font-semibold text-rose-600" x-text="currentRequest.payment_due_date ? currentRequest.payment_due_date.substring(0, 10).split('-').reverse().join('/') : ''"></span>
                                                     </div>
                                                 </div>
                                                 <template x-if="currentRequest.payment_lines && currentRequest.payment_lines.length > 0">
                                                     <div class="mt-2 pt-2 border-t border-gray-100">
                                                         <span class="text-[10px] uppercase font-bold text-gray-500 block mb-1">
                                                             <i class="fas fa-list-ul text-purple-600 mr-1"></i> Danh sách khoản chi:
                                                         </span>
                                                         <div class="space-y-1.5">
                                                             <template x-for="(pl, plIdx) in currentRequest.payment_lines" :key="plIdx">
                                                                 <div class="text-xs bg-gray-50 px-2.5 py-2 rounded-lg border border-gray-200">
                                                                     <div class="flex items-start justify-between gap-2">
                                                                         <div>
                                                                             <span class="font-bold text-gray-800" x-text="(plIdx + 1) + '. ' + pl.payee"></span>
                                                                             <span class="text-gray-500" x-show="pl.content" x-text="' – ' + pl.content"></span>
                                                                         </div>
                                                                         <span class="font-black text-purple-700 whitespace-nowrap" x-text="new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(pl.amount || 0) + ' ' + (pl.currency || currentRequest.payment_currency || 'VND')"></span>
                                                                     </div>
                                                                     <div class="text-[11px] text-gray-500 mt-0.5">
                                                                         <span x-text="(({{ Js::from(\App\Models\MarketingRequest::PAYMENT_CATEGORIES) }})[pl.category] || '') + (pl.category_other ? ': ' + pl.category_other : '')"></span>
                                                                         · <span x-text="({{ Js::from(\App\Models\MarketingRequest::PAYMENT_METHODS) }})[pl.method] || ''"></span>
                                                                     </div>
                                                                     <div class="text-[11px] text-gray-700 mt-0.5" x-show="pl.bank_info"><i class="fas fa-university text-gray-400 mr-1"></i><span x-text="pl.bank_info"></span></div>
                                                                     <div class="text-[11px] text-gray-500 mt-0.5" x-show="pl.transfer_note">ND CK: <span x-text="pl.transfer_note"></span></div>
                                                                 </div>
                                                             </template>
                                                         </div>
                                                     </div>
                                                 </template>
                                                 <div class="grid grid-cols-2 gap-2 text-xs">
                                                     <div x-show="currentRequest.reference_request_code">
                                                         <span class="text-[10px] uppercase font-bold text-gray-400 block">Mã request tham chiếu</span>
                                                         <span class="font-semibold text-gray-700" x-text="currentRequest.reference_request_code"></span>
                                                     </div>
                                                     <div x-show="currentRequest.funding_source">
                                                         <span class="text-[10px] uppercase font-bold text-gray-400 block">Nguồn tiền chi trả</span>
                                                         <span class="font-semibold text-gray-700" x-text="currentRequest.funding_source"></span>
                                                     </div>
                                                 </div>
                                                 <template x-if="currentRequest.funding_allocations && currentRequest.funding_allocations.length > 0">
                                                     <div class="mt-2 pt-2 border-t border-gray-100">
                                                         <span class="text-[10px] uppercase font-bold text-gray-500 block mb-1">
                                                             <i class="fas fa-coins text-emerald-600 mr-1"></i> Phân bổ theo Quỹ / Nguồn tiền:
                                                         </span>
                                                         <div class="space-y-1">
                                                             <template x-for="(alloc, aIdx) in currentRequest.funding_allocations" :key="aIdx">
                                                                 <div class="flex items-center justify-between text-xs bg-gray-50 px-2.5 py-1.5 rounded-lg border border-gray-200">
                                                                     <span class="font-medium text-gray-800" x-text="alloc.name || 'Quỹ Hãng'"></span>
                                                                     <span class="font-black text-purple-700" x-text="new Intl.NumberFormat('en-US').format(alloc.amount || 0) + ' đ' + (currentRequest.needs_exchange_rate && Number(alloc.amount_usd || 0) > 0 ? ' + ' + new Intl.NumberFormat('en-US').format(alloc.amount_usd) + ' USD' : '')"></span>
                                                                 </div>
                                                             </template>
                                                         </div>
                                                     </div>
                                                 </template>
                                             </div>
                                        </template>
                                        @endif
                                    </div>

                                    {{-- File đính kèm của request --}}
                                    <div x-show="currentRequest.attachment_path && currentRequest.attachment_path.length > 0">
                                        <span class="text-[10px] uppercase font-bold text-gray-400 block mb-1">Tài liệu đính kèm</span>
                                        <div class="space-y-1">
                                            <template x-for="(file, fIdx) in currentRequest.attachment_path" :key="fIdx">
                                                <a :href="file.url" target="_blank" class="flex items-center justify-between p-2 rounded-lg bg-gray-50 border border-gray-100 hover:bg-violet-50 transition-colors">
                                                    <span class="text-xs text-gray-600 font-bold truncate max-w-[320px]" x-text="file.name"></span>
                                                    <i class="fas fa-download text-[10px] text-gray-400"></i>
                                                </a>
                                            </template>
                                        </div>
                                    </div>

                                    {{-- Yêu cầu gửi Kỹ thuật: xử lý trên Ticket kỹ thuật --}}
                                    <template x-if="currentRequest.technical_ticket_code">
                                        <div class="bg-blue-50 border border-blue-200 p-3.5 rounded-2xl space-y-2">
                                            <h5 class="text-xs font-bold text-blue-800 uppercase tracking-wide"><i class="fas fa-ticket-alt mr-1"></i>Xử lý trên Ticket kỹ thuật</h5>
                                            <p class="text-xs text-blue-900">
                                                Ticket <b class="font-mono" x-text="currentRequest.technical_ticket_code"></b> ·
                                                <span x-text="currentRequest.technical_ticket_status"></span>
                                            </p>
                                            <p class="text-[11px] text-blue-700">Kỹ thuật nhận việc, cập nhật tiến độ và hoàn thành trên ticket. Trạng thái ở đây tự cập nhật theo ticket. Trao đổi / đính kèm file trực tiếp trên ticket.</p>
                                            <div class="flex gap-2">
                                                <a :href="currentRequest.technical_ticket_url" target="_blank"
                                                   class="inline-flex items-center px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-lg">
                                                    <i class="fas fa-external-link-alt mr-1"></i> Mở ticket kỹ thuật
                                                </a>
                                                <button type="button" @click="navigator.clipboard.writeText(currentRequest.technical_ticket_code)"
                                                    class="inline-flex items-center px-3 py-1.5 bg-white border border-blue-200 text-blue-700 text-xs font-bold rounded-lg hover:bg-blue-100">
                                                    <i class="far fa-copy mr-1"></i> Copy mã
                                                </button>
                                            </div>
                                        </div>
                                    </template>

                                    {{-- ACTIONS FORM --}}
                                    <div x-show="!currentRequest.technical_ticket_code" class="bg-gray-50 border border-gray-100 p-3.5 rounded-2xl space-y-3">
                                        <h5 class="text-xs font-bold text-gray-700 uppercase tracking-wide border-b border-gray-200 pb-1.5"><i class="fas fa-cogs mr-1"></i>Hành động xử lý</h5>
                                        
                                        {{-- 1. Phân công PIC (Lead Technical / Sales Manager) --}}
                                        {{-- 0. Tự nhận việc (thành viên team khi PIC = Cả team) --}}
                                        <template x-if="canPickup(currentRequest)">
                                            <form :action="'/marketing-requests/' + currentRequest.id + '/pickup'" method="POST">
                                                @csrf
                                                <button type="submit" class="w-full flex justify-center items-center gap-1.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-lg transition-colors">
                                                    <i class="fas fa-hand-paper"></i> Nhận việc này
                                                </button>
                                            </form>
                                        </template>

                                        <template x-if="canAssign(currentRequest)">
                                            <form :action="'/marketing-requests/' + currentRequest.id + '/assign'" method="POST" class="space-y-2">
                                                @csrf
                                                <div>
                                                    <label class="block text-[10px] font-bold text-gray-500 uppercase">Giao/Phân công nhân sự phụ trách (P.I.C)</label>
                                                    <div class="flex gap-2">
                                                        <select name="assigned_to" required class="flex-1 text-xs border border-gray-300 rounded-lg px-2 py-1 bg-white focus:outline-none">
                                                            <option value="">-- Chọn người thực hiện --</option>
                                                            <template x-for="u in getAvailableAssignees(currentRequest.support_team)" :key="u.id">
                                                                <option :value="u.id" x-text="u.name + ' (' + (u.department || 'Không phòng ban') + ' - ' + (u.position || 'Nhân viên') + ')'"></option>
                                                            </template>
                                                        </select>
                                                        <button type="submit" class="px-4 py-1 bg-purple-600 text-white text-xs font-bold rounded-lg hover:bg-purple-700">Phân công</button>
                                                    </div>
                                                </div>
                                            </form>
                                        </template>

                                        {{-- 2. Xác nhận hoàn thành công việc (Bao gồm slide check cho Speaker) --}}
                                        <div class="pt-2 border-t border-gray-200/60">
                                            <form data-ajax-swap :action="'/marketing-requests/' + currentRequest.id + '/status'" method="POST" enctype="multipart/form-data" class="space-y-2">
                                                @csrf

                                                {{-- Nếu chưa được gán PIC, PIC được gán bấm accept --}}
                                                <template x-if="currentRequest.assigned_to == {{ auth()->id() }} && currentRequest.status === 'received'">
                                                    {{-- Route accept là POST: dùng formaction để gửi qua form cha (đã có @csrf) --}}
                                                    <button type="submit" formnovalidate :formaction="'/marketing-requests/' + currentRequest.id + '/accept'" class="w-full flex justify-center py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-lg transition-colors mb-2">
                                                        <i class="fas fa-play mr-1"></i> Bấm để xác nhận tiếp nhận công việc
                                                    </button>
                                                </template>

                                                {{-- Form nộp kết quả của PIC (khi trạng thái chưa phải pending_approval) --}}
                                                <template x-if="currentRequest.status !== 'completed' && currentRequest.status !== 'pending_approval' && currentRequest.ticket.type !== 'payment' && currentRequest.ticket.type !== 'business_trip' && (currentRequest.assigned_to == {{ auth()->id() }} || coordinates(currentRequest) || canAssignAllTeams)">
                                                    <div class="space-y-2">
                                                        <span class="block text-[10px] font-bold text-gray-500 uppercase">Nộp báo cáo kết quả / sản phẩm</span>
                                                        
                                                        {{-- Slide upload check for speaker --}}
                                                        <template x-if="currentRequest.support_content === 'speaker'">
                                                            <div>
                                                                <label class="block text-[10px] font-bold text-red-600 uppercase mb-1">Đính kèm Slide thuyết trình/Tài liệu trình bày (* bắt buộc)</label>
                                                                <input type="file" name="presentation_file" required class="w-full text-xs text-gray-500">
                                                            </div>
                                                        </template>

                                                        {{-- Excel check for customer list --}}
                                                        <template x-if="currentRequest.support_team === 'sales' && currentRequest.support_content === 'customer_list'">
                                                            <div>
                                                                <label class="block text-[10px] font-bold text-red-600 uppercase mb-1">Đính kèm File Excel danh sách khách hàng (* bắt buộc)</label>
                                                                <input type="file" name="presentation_file" required class="w-full text-xs text-gray-500">
                                                            </div>
                                                        </template>
                                                        
                                                        <template x-if="currentRequest.support_content !== 'speaker' && !(currentRequest.support_team === 'sales' && currentRequest.support_content === 'customer_list')">
                                                            <div>
                                                                <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Đính kèm tài liệu kết quả/Báo cáo (nếu có)</label>
                                                                <input type="file" name="presentation_file" class="w-full text-xs text-gray-500">
                                                            </div>
                                                        </template>
                                                        
                                                        <div class="flex gap-2">
                                                            <input type="hidden" name="status" value="pending_approval">
                                                            <input type="text" name="comment" placeholder="Mô tả kết quả thực hiện gửi Marketing..." class="flex-1 text-xs border border-gray-300 rounded-lg px-2.5 py-1 focus:outline-none">
                                                            <button type="submit" class="px-4 py-1 bg-blue-600 text-white text-xs font-bold rounded-lg hover:bg-blue-700">Gửi kết quả (Chờ duyệt)</button>
                                                        </div>
                                                    </div>
                                                </template>

                                                {{-- Form duyệt của Marketing / Admin (khi trạng thái là pending_approval) --}}
                                                <template x-if="currentRequest.status === 'pending_approval' && currentRequest.ticket.type !== 'payment' && currentRequest.ticket.type !== 'business_trip'">
                                                    <div class="space-y-2">
                                                        <span class="block text-[10px] font-bold text-purple-700 uppercase">Đánh giá kết quả của Marketing</span>
                                                        @if(auth()->user()->hasRole('super_admin') || auth()->user()->hasRole('marketing'))
                                                        <div class="flex gap-2">
                                                            <input type="text" name="comment" id="mktApproveComment" placeholder="Ghi chú đánh giá, nhận xét..." class="flex-1 text-xs border border-gray-300 rounded-lg px-2 py-1">
                                                            
                                                            <button type="submit" name="status" value="completed" 
                                                                onclick="document.getElementById('mktApproveComment').form.action = '/marketing-requests/' + currentRequest.id + '/status'"
                                                                class="px-3 py-1 bg-green-600 text-white text-xs font-bold rounded-lg hover:bg-green-700">
                                                                Đồng ý & Hoàn thành (OK)
                                                            </button>
                                                            <button type="submit" name="status" value="rejected" 
                                                                onclick="document.getElementById('mktApproveComment').form.action = '/marketing-requests/' + currentRequest.id + '/status'"
                                                                class="px-3 py-1 bg-red-600 text-white text-xs font-bold rounded-lg hover:bg-red-700">
                                                                Yêu cầu làm lại
                                                            </button>
                                                        </div>
                                                        @else
                                                        <div class="text-xs text-gray-500 italic bg-gray-50 p-2 rounded-lg border border-gray-200/50">
                                                            <i class="fas fa-info-circle mr-1"></i> Chờ bộ phận Marketing kiểm duyệt kết quả đã nộp.
                                                        </div>
                                                        @endif
                                                    </div>
                                                </template>
                                            </form>
                                        </div>

                                        {{-- Ticket Payment / Công tác: cho biết đang chờ ai xử lý tiếp --}}
                                        @php
                                            $canBodApprove = auth()->user()->hasRole('director') || auth()->user()->hasRole('super_admin');
                                            $canPayOut = auth()->user()->hasRole('accountant') || auth()->user()->hasRole('super_admin');
                                        @endphp
                                        <template x-if="currentRequest.ticket && ['payment', 'business_trip'].includes(currentRequest.ticket.type)">
                                            <div class="text-xs rounded-lg border border-blue-100 bg-blue-50 text-blue-800 px-2.5 py-2">
                                                <i class="fas fa-info-circle mr-1"></i>
                                                <span x-show="currentRequest.status === 'pending_approval'">{{ $canBodApprove ? 'Bước hiện tại: chờ BOD duyệt. Bấm duyệt hoặc từ chối bên dưới.' : 'Bước hiện tại: chờ BOD duyệt. Với yêu cầu thanh toán, Kế toán xác nhận chi tiền sau khi BOD duyệt.' }}</span>
                                                <span x-show="currentRequest.status === 'pending_payment'">{{ $canPayOut ? 'BOD đã duyệt. Kế toán chuyển tiền rồi bấm "Đã chi tiền" bên dưới.' : 'BOD đã duyệt. Bước hiện tại: chờ Kế toán chi tiền.' }}</span>
                                                <span x-show="currentRequest.status === 'completed'">Đã xử lý xong.</span>
                                                <span x-show="currentRequest.status === 'rejected'">Yêu cầu đã bị từ chối.</span>
                                            </div>
                                        </template>

                                        {{-- 3. BOD duyệt công tác / thanh toán --}}
                                        @if(auth()->user()->hasRole('director') || auth()->user()->hasRole('super_admin'))
                                            <template x-if="currentRequest.status === 'pending_approval'">
                                                <div class="pt-2 border-t border-gray-200/60 space-y-2">
                                                    <span class="block text-[10px] font-bold text-gray-500 uppercase">Phê duyệt chi / Duyệt công tác (BOD)</span>
                                                    <form data-ajax-swap :action="'/marketing-requests/' + currentRequest.id + '/status'" method="POST" class="flex gap-2">
                                                        @csrf
                                                        <input type="text" name="comment" placeholder="Ý kiến chỉ đạo..." class="flex-1 text-xs border border-gray-300 rounded-lg px-2 py-1">
                                                        
                                                        {{-- Nếu là thanh toán thì BOD duyệt chi chuyển sang pending_payment (chờ kế toán) --}}
                                                        <template x-if="currentRequest.ticket.type === 'payment'">
                                                            <button type="submit" name="status" value="pending_payment" class="px-3 py-1 bg-emerald-600 text-white text-xs font-bold rounded-lg hover:bg-emerald-700">Duyệt chi</button>
                                                        </template>
                                                        {{-- Nếu là công tác thì BOD duyệt thẳng sang completed --}}
                                                        <template x-if="currentRequest.ticket.type === 'business_trip'">
                                                            <button type="submit" name="status" value="completed" class="px-3 py-1 bg-emerald-600 text-white text-xs font-bold rounded-lg hover:bg-emerald-700">Duyệt đi</button>
                                                        </template>
                                                        
                                                        <button type="submit" name="status" value="rejected" class="px-3 py-1 bg-red-600 text-white text-xs font-bold rounded-lg hover:bg-red-700">Từ chối</button>
                                                    </form>
                                                </div>
                                            </template>
                                        @endif

                                        {{-- 4. Kế toán xác nhận đã chi tiền --}}
                                        @if(auth()->user()->hasRole('accountant') || auth()->user()->hasRole('super_admin'))
                                            <template x-if="currentRequest.status === 'pending_payment'">
                                                <div class="pt-2 border-t border-gray-200/60">
                                                    <span class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Xác nhận chi tiền (Kế toán)</span>
                                                    <form data-ajax-swap :action="'/marketing-requests/' + currentRequest.id + '/status'" method="POST" class="flex gap-2">
                                                        @csrf
                                                        <input type="hidden" name="status" value="completed">
                                                        <template x-if="currentRequest.needs_exchange_rate">
                                                            <input type="text" inputmode="decimal" name="payment_exchange_rate" required placeholder="Tỷ giá USD *" title="Tỷ giá quy ra VND, VD: 25,400" class="w-28 text-xs border border-amber-400 bg-amber-50 rounded-lg px-2 py-1 text-right font-bold">
                                                        </template>
                                                        <input type="text" name="comment" placeholder="Mã phiếu chi / Chứng từ giao dịch..." class="flex-1 text-xs border border-gray-300 rounded-lg px-2 py-1">
                                                        <button type="submit" class="px-4 py-1 bg-green-600 text-white text-xs font-bold rounded-lg hover:bg-green-700">Đã chi tiền</button>
                                                    </form>
                                                </div>
                                            </template>
                                        @endif
                                    </div>

                                    {{-- KHUNG THẢO LUẬN / CHAT LOG --}}
                                    <div class="border-t border-gray-200 pt-3 space-y-3">
                                        <h5 class="text-xs font-bold text-gray-600 uppercase tracking-wide"><i class="fas fa-comments text-violet-500 mr-1"></i>Thảo luận & Lịch sử log</h5>
                                        
                                        {{-- Lịch sử comment --}}
                                        <div class="space-y-2 max-h-[220px] overflow-y-auto pr-1">
                                            <template x-for="(cmt, cIdx) in currentRequest.comments" :key="cIdx">
                                                <div class="bg-gray-50 rounded-xl p-2.5 border border-gray-100">
                                                    <div class="flex justify-between items-center text-[10px] text-gray-400">
                                                        <span class="font-bold text-gray-700" x-text="cmt.user.name"></span>
                                                        <span x-text="new Date(cmt.created_at).toLocaleString('vi-VN')"></span>
                                                    </div>
                                                    <p class="text-xs text-gray-600 mt-1 whitespace-pre-line" x-text="cmt.comment"></p>
                                                    <template x-if="cmt.attachment_path">
                                                        <a :href="'/storage/' + cmt.attachment_path" target="_blank" class="inline-flex items-center gap-1 text-[10px] text-purple-600 hover:underline mt-1">
                                                            <i class="fas fa-paperclip"></i> File đính kèm: <span x-text="cmt.attachment_path.split('/').pop()"></span>
                                                        </a>
                                                    </template>
                                                </div>
                                            </template>
                                        </div>

                                        {{-- Add comment form --}}
                                        <form :action="'/marketing-requests/' + currentRequest.id + '/comments'" method="POST" enctype="multipart/form-data" class="space-y-2">
                                            @csrf
                                            <div class="flex gap-2 items-end">
                                                <textarea name="comment" rows="1" required placeholder="Gửi phản hồi nhanh..." class="flex-1 text-xs border border-gray-300 rounded-lg px-3 py-1.5 focus:outline-none focus:ring-1 focus:ring-purple-400 bg-white"></textarea>
                                                <input type="file" name="attachment" class="hidden" id="cmtFileUpload">
                                                <button type="button" onclick="document.getElementById('cmtFileUpload').click()" class="w-8 h-8 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-500 flex items-center justify-center border border-gray-200" title="Đính kèm tài liệu">
                                                    <i class="fas fa-paperclip text-xs"></i>
                                                </button>
                                                <button type="submit" class="px-3.5 py-1.5 bg-violet-600 text-white text-xs font-bold rounded-lg hover:bg-violet-700 shadow-sm transition-colors">Gửi</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 4: Customers & Projects -->
        <div x-show="activeTab === 'customers'" class="space-y-6" style="display: none;">
            @php
                $assignedCustomerIds = $marketingEvent->customers->pluck('id')->toArray();
                $availableCustomers = \App\Models\Customer::whereNotIn('id', $assignedCustomerIds)
                    ->orderBy('name')
                    ->get(['id', 'name', 'tax_code'])
                    ->map(fn($c) => ['id' => $c->id, 'name' => $c->name, 'tax_code' => $c->tax_code]);
                $customerStatusLabels = [
                    'invited' => ['label' => 'Đã mời', 'class' => 'bg-blue-50 text-blue-700 border-blue-200'],
                    'attended' => ['label' => 'Đã tham gia', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                    'cancelled' => ['label' => 'Đã hủy', 'class' => 'bg-red-50 text-red-700 border-red-200'],
                ];
            @endphp

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                @if($isMarketingOrBOD)
                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-sm">
                    <h3 class="text-base font-bold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-user-plus text-indigo-500 mr-2"></i>Thêm khách mời vào sự kiện
                    </h3>
                    <form action="{{ route('marketing-events.customers.add', $marketingEvent) }}" method="POST" class="space-y-4">
                        @csrf
                        <div>
                            <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Tìm kiếm khách hàng</label>
                            <input type="text" id="customerSearch-{{ $marketingEvent->id }}" placeholder="Nhập tên hoặc MST..." class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                        </div>

                        <div class="flex items-center justify-between text-xs">
                            <label class="inline-flex items-center gap-2 font-semibold text-gray-700 cursor-pointer">
                                <input type="checkbox" id="customerSelectAll-{{ $marketingEvent->id }}" class="rounded border-gray-300 text-indigo-600">
                                <span>Chọn tất cả đang hiển thị</span>
                            </label>
                            <span id="customerCount-{{ $marketingEvent->id }}" class="text-gray-500">{{ $availableCustomers->count() }} khách khả dụng</span>
                        </div>

                        <div id="customerList-{{ $marketingEvent->id }}" data-initial='@json($availableCustomers)' class="max-h-60 overflow-y-auto border border-gray-200 rounded-xl divide-y divide-gray-100 p-1"></div>

                        <div id="selectedCustomersWrap-{{ $marketingEvent->id }}" class="hidden bg-indigo-50/70 border border-indigo-100 rounded-xl p-3">
                            <div class="text-xs font-bold text-indigo-700 mb-1">Đã chọn:</div>
                            <div id="selectedCustomersList-{{ $marketingEvent->id }}" class="flex flex-wrap gap-1.5"></div>
                        </div>
                        <div id="selectedCustomerInputs-{{ $marketingEvent->id }}"></div>

                        <button type="submit" class="w-full py-2.5 px-4 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold rounded-xl transition-colors">
                            <i class="fas fa-plus mr-1.5"></i>Thêm khách hàng đã chọn
                        </button>
                    </form>
                </div>
                @endif

                <div class="{{ $isMarketingOrBOD ? 'lg:col-span-2' : 'lg:col-span-3' }} bg-white rounded-2xl border border-gray-200 p-6 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <h3 class="text-base font-bold text-gray-800 flex items-center">
                            <i class="fas fa-users text-indigo-500 mr-2"></i>Danh sách khách mời ({{ $marketingEvent->customers->count() }})
                        </h3>

                        @if($isMarketingOrBOD && $marketingEvent->customers->count() > 0)
                        <form id="bulkCustomerStatusForm-{{ $marketingEvent->id }}" action="{{ route('marketing-events.customers.status.bulk', $marketingEvent) }}" method="POST" class="flex items-center gap-2">
                            @csrf
                            @method('PATCH')
                            <div id="bulkCustomerStatusInputs-{{ $marketingEvent->id }}"></div>
                            <select id="bulkStatusSelect-{{ $marketingEvent->id }}" name="status" class="px-3 py-1.5 text-xs border border-gray-300 rounded-lg font-medium">
                                <option value="invited">Đã mời</option>
                                <option value="attended">Đã tham gia</option>
                                <option value="cancelled">Đã hủy</option>
                            </select>
                            <button type="submit" id="bulkStatusSubmitBtn-{{ $marketingEvent->id }}" disabled class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-bold rounded-lg transition-colors">
                                Cập nhật hàng loạt
                            </button>
                        </form>
                        @endif
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    @if($isMarketingOrBOD)
                                    <th class="px-3 py-2.5 text-left w-10">
                                        <input type="checkbox" id="bulkSelectAllCustomers-{{ $marketingEvent->id }}" class="rounded border-gray-300 text-indigo-600">
                                    </th>
                                    @endif
                                    <th class="px-3 py-2.5 text-left text-xs font-bold text-gray-500 uppercase">Khách hàng</th>
                                    <th class="px-3 py-2.5 text-left text-xs font-bold text-gray-500 uppercase">Trạng thái tham gia</th>
                                    <th class="px-3 py-2.5 text-right text-xs font-bold text-gray-500 uppercase">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white">
                                @forelse($marketingEvent->customers as $cust)
                                    @php
                                        $cStatus = $cust->pivot->status ?? 'invited';
                                        $cBadge = $customerStatusLabels[$cStatus] ?? $customerStatusLabels['invited'];
                                    @endphp
                                    <tr class="hover:bg-gray-50/60">
                                        @if($isMarketingOrBOD)
                                        <td class="px-3 py-3">
                                            <input type="checkbox" class="bulk-customer-checkbox rounded border-gray-300 text-indigo-600" data-customer-id="{{ $cust->id }}">
                                        </td>
                                        @endif
                                        <td class="px-3 py-3">
                                            <div class="font-semibold text-gray-800">{{ $cust->name }}</div>
                                            @if($cust->tax_code)
                                            <div class="text-xs text-gray-500">MST: {{ $cust->tax_code }}</div>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3">
                                            @if($isMarketingOrBOD)
                                            <form action="{{ route('marketing-events.customers.status', [$marketingEvent, $cust]) }}" method="POST" class="inline-flex items-center gap-2">
                                                @csrf
                                                @method('PATCH')
                                                <select name="status" onchange="this.form.submit()" class="px-2.5 py-1 text-xs font-semibold rounded-lg border {{ $cBadge['class'] }}">
                                                    <option value="invited" {{ $cStatus === 'invited' ? 'selected' : '' }}>Đã mời</option>
                                                    <option value="attended" {{ $cStatus === 'attended' ? 'selected' : '' }}>Đã tham gia</option>
                                                    <option value="cancelled" {{ $cStatus === 'cancelled' ? 'selected' : '' }}>Đã hủy</option>
                                                </select>
                                            </form>
                                            @else
                                            <span class="px-2.5 py-1 text-xs font-semibold rounded-full border {{ $cBadge['class'] }}">{{ $cBadge['label'] }}</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 text-right">
                                            <div class="inline-flex items-center gap-2">
                                                <a href="{{ route('projects.create', ['marketing_event_id' => $marketingEvent->id, 'customer_id' => $cust->id]) }}" class="px-2.5 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-lg text-xs font-bold transition-colors">
                                                    <i class="fas fa-folder-plus mr-1"></i>Tạo dự án
                                                </a>
                                                @if($isMarketingOrBOD)
                                                <form action="{{ route('marketing-events.customers.remove', [$marketingEvent, $cust]) }}" method="POST" class="inline" onsubmit="return confirm('Xóa khách hàng khỏi sự kiện?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="px-2.5 py-1 bg-red-50 hover:bg-red-100 text-red-600 border border-red-200 rounded-lg text-xs font-bold transition-colors" title="Xóa khỏi sự kiện">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $isMarketingOrBOD ? 4 : 3 }}" class="px-4 py-8 text-center text-gray-400 text-sm">
                                            Chưa có khách mời nào trong sự kiện này.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>

    {{-- MODAL HOÀN THÀNH SỰ KIỆN & QUYẾT TOÁN THỰC TẾ --}}
    <div x-show="showCompleteModal"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-xs p-4 overflow-y-auto"
         x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100">
        <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl space-y-4 my-8 max-h-[90vh] overflow-y-auto"
             @click.away="showCompleteModal = false">
            
            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                <div>
                    <h3 class="text-base font-bold text-gray-800 flex items-center gap-2">
                        <i class="fas fa-flag-checkered text-emerald-600"></i> Hoàn thành Sự kiện & Nghiệm thu Chi phí Thực tế
                    </h3>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Chương trình: <strong class="text-gray-700" x-text="completeData.eventCode + ' - ' + completeData.eventTitle"></strong>
                    </p>
                </div>
                <button type="button" @click="showCompleteModal = false" class="text-gray-400 hover:text-gray-600 p-1">
                    <i class="fas fa-times text-base"></i>
                </button>
            </div>

            <form :action="'/marketing-events/' + completeData.eventId + '/complete'" method="POST" class="space-y-4">
                @csrf
                
                {{-- Tổng ngân sách & Chi phí thực tế --}}
                <div class="p-4 bg-emerald-50/60 rounded-xl border border-emerald-100">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <span class="text-xs font-semibold text-emerald-800 uppercase block">Đề xuất chi phí đã duyệt</span>
                            <span class="text-lg font-black text-emerald-950 block mt-0.5" x-text="formatMoneyNumber(completeData.budget) + ' đ'"></span>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-emerald-900 uppercase mb-1">
                                Tổng Chi phí Thực tế Phát sinh (VND) <span class="text-red-500">*</span>
                            </label>
                            <input type="text"
                                   :value="formatMoneyNumber(completeData.actualCost)"
                                   @input="completeData.actualCost = $event.target.value.replace(/[^\d]/g, '')"
                                   name="actual_cost"
                                   required
                                   class="w-full border border-emerald-300 rounded-lg px-3 py-2 text-base font-black text-emerald-800 bg-white focus:ring-2 focus:ring-emerald-400 text-right">
                        </div>
                    </div>
                </div>

                {{-- Bảng chi tiết thực tế tài trợ của từng Hãng / Nguồn tiền --}}
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="text-xs font-bold text-gray-700 uppercase tracking-wider">
                            <i class="fas fa-hand-holding-usd text-emerald-600 mr-1"></i> Số tiền thực tế tài trợ từng Hãng & Nguồn tiền
                        </label>
                        <span class="text-xs text-gray-500">
                            Tổng tài trợ thực tế: <strong class="text-emerald-700" x-text="formatMoneyNumber(getCompletionTotalFunding()) + ' đ'"></strong>
                        </span>
                    </div>

                    <p class="text-[11px] text-gray-500 mb-2">
                        <i class="fas fa-info-circle text-blue-500 mr-1"></i>
                        Khi lưu, quỹ được chọn sẽ bị trừ số <strong>thực tế chi trả</strong>, sau khi đã trừ phần đã thanh toán qua Ticket Payment của sự kiện này (không trừ trùng). Sửa lại nghiệm thu thì quỹ tự điều chỉnh theo số mới.
                        <br><i class="fas fa-file-signature text-violet-500 mr-1"></i>
                        <strong>Tình trạng Claim</strong> chỉ để theo dõi Hãng hoàn tiền, không ảnh hưởng quỹ. Khi Hãng chuyển tiền, ghi nhận ở <em>Quỹ Hãng → Bổ sung quỹ → chọn sự kiện</em>: tình trạng tự chuyển sang "Đã nhận một phần" / "Đã nhận đủ".
                    </p>
                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <table class="w-full text-xs">
                            <thead class="bg-gray-50 font-bold uppercase text-gray-500">
                                <tr>
                                    <th class="p-2.5 text-left">Nguồn tài trợ / Hãng</th>
                                    <th class="p-2.5 text-right w-36">Dự toán cam kết</th>
                                    <th class="p-2.5 text-right w-44">Thực tế chi trả (VND) <span class="text-red-500">*</span></th>
                                    <th class="p-2.5 text-left w-64">Trừ vào quỹ / Tình trạng Claim</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <template x-for="(src, idx) in completeData.sources" :key="idx">
                                    <tr class="hover:bg-gray-50/50">
                                        <td class="p-2.5 font-semibold text-gray-800" x-text="src.name || ('Nguồn ' + (idx + 1))"></td>
                                        <td class="p-2.5 text-right text-gray-500" x-text="formatMoneyNumber(src.planned_amount) + ' đ'"></td>
                                        <td class="p-2.5 text-right">
                                            <input type="text"
                                                   :name="'actual_funding_sources[' + idx + ']'"
                                                   :value="formatMoneyNumber(src.actual_amount)"
                                                   @input="src.actual_amount = $event.target.value.replace(/[^\d]/g, '')"
                                                   class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs text-right font-bold text-gray-800 focus:ring-1 focus:ring-emerald-400">
                                        </td>
                                        <td class="p-2.5">
                                            <select :name="'actual_fund_ids[' + idx + ']'" x-model="src.fund_id"
                                                    class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white focus:ring-1 focus:ring-emerald-400">
                                                <option value="">— Không trừ quỹ —</option>
                                                <template x-for="f in (window.MKT_COMPLETION_FUNDS || [])" :key="f.id">
                                                    <option :value="String(f.id)" x-text="f.label" :selected="String(f.id) === String(src.fund_id)"></option>
                                                </template>
                                            </select>
                                            <template x-if="window.mktSourceHasClaim(src)">
                                                <div class="mt-1.5">
                                                    <select :name="'actual_claim_status[' + idx + ']'" x-model="src.claim_status"
                                                            class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white focus:ring-1 focus:ring-emerald-400">
                                                        <template x-for="(label, key) in (window.MKT_CLAIM_STATUSES || {})" :key="key">
                                                            <option :value="key" x-text="label" :selected="key === src.claim_status"></option>
                                                        </template>
                                                    </select>
                                                    <p class="text-[10px] text-gray-500 mt-0.5" x-show="Number(src.claim_received_amount || 0) > 0">
                                                        Hãng đã chuyển: <strong class="text-emerald-700" x-text="formatMoneyNumber(src.claim_received_amount) + ' đ'"></strong>
                                                    </p>
                                                </div>
                                            </template>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Con số chênh lệch & Nguồn xử lý chênh lệch --}}
                <div class="p-4 rounded-xl border"
                     :class="getCompletionVariance() > 0 ? 'bg-rose-50/70 border-rose-200' : (getCompletionVariance() < 0 ? 'bg-emerald-50/70 border-emerald-200' : 'bg-gray-50 border-gray-200')">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-bold uppercase"
                              :class="getCompletionVariance() > 0 ? 'text-rose-800' : (getCompletionVariance() < 0 ? 'text-emerald-800' : 'text-gray-700')">
                            <i class="fas fa-balance-scale mr-1"></i> Chênh lệch (Tổng chi thực tế - Tổng tài trợ):
                        </span>
                        <span class="text-base font-black"
                              :class="getCompletionVariance() > 0 ? 'text-rose-700' : (getCompletionVariance() < 0 ? 'text-emerald-700' : 'text-gray-700')"
                              x-text="(getCompletionVariance() > 0 ? '▲ Thiếu hụt (Vượt chi): ' : (getCompletionVariance() < 0 ? '▼ Dư tiền tài trợ: ' : 'Cân bằng: ')) + formatMoneyNumber(Math.abs(getCompletionVariance())) + ' đ'">
                        </span>
                    </div>

                    {{-- Nguồn tiền bù đắp / xử lý phần dư --}}
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">
                            <span x-text="getCompletionVariance() > 0 ? 'Con số thiếu hụt / phát sinh vượt dự toán lấy nguồn bù từ đâu? *' : 'Con số dư tài trợ xử lý như thế nào? *'"></span>
                        </label>
                        <select name="variance_funding_source" x-model="completeData.varianceSource" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-purple-400 bg-white">
                            <option value="Ngân sách công ty bù thêm">Trích bổ sung từ Ngân sách Công ty</option>
                            <option value="Đàm phán Hãng hỗ trợ thêm">Đàm phán Hãng hỗ trợ thanh toán thêm</option>
                            <option value="Quỹ Marketing nội bộ dự phòng">Trích từ Quỹ Marketing dự phòng của năm</option>
                            <option value="Quỹ Công đoàn hỗ trợ">Trích từ Quỹ Công đoàn hỗ trợ</option>
                            <option value="Trừ vào Margin Sales">Trừ vào Margin Sales</option>
                            <option value="Hoàn trả quỹ hãng / chuyển kỳ sau">Hoàn trả nguồn tài trợ / Chuyển sang sự kiện sau</option>
                            <option value="Khác">Khác (Ghi chú chi tiết bên dưới)</option>
                        </select>
                        <div x-show="completeData.varianceSource === 'Trừ vào Margin Sales'" class="mt-2">
                            <label class="block text-xs font-bold text-gray-700 mb-1">Trừ margin của Sales nào? <span class="text-red-500">*</span></label>
                            <input type="text" name="variance_sales_name" x-model="completeData.varianceSalesName"
                                   :disabled="completeData.varianceSource !== 'Trừ vào Margin Sales'"
                                   :required="completeData.varianceSource === 'Trừ vào Margin Sales'"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-purple-400"
                                   placeholder="Nhập tên Sales để Kế toán lưu ý">
                        </div>
                    </div>
                </div>

                {{-- Ghi chú nghiệm thu --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Ghi chú tổng kết / Nghiệm thu tài chính</label>
                    <textarea name="completion_note" x-model="completeData.note" rows="2"
                              class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-purple-400"
                              placeholder="Ghi chú kết quả sự kiện, đối soát hóa đơn với các hãng..."></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="showCompleteModal = false" class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 text-xs font-bold transition-colors">
                        Đóng
                    </button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-lg shadow-sm transition-all flex items-center gap-1.5">
                        <i class="fas fa-check-circle"></i> Xác nhận Hoàn thành & Lưu quyết toán
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
// Kiểm tra form tạo ticket ngay khi bấm gửi: báo thiếu trường tại chỗ, không tải lại trang / nhảy tab
function mktValidateTicketForm(form) {
  const errors = [];
  const bad = [];
  const type = (form.querySelector('[name="type"]')?.value || '').trim();
  // Chỉ gửi các ô của loại ticket đang chọn (các loại khác có ô trùng tên, VD "amount" của Công tác và Payment)
  const sections = Array.from(form.querySelectorAll('[x-show^="ticketType === "]'));
  // Chỉ bật lại các ô do hàm này tắt (giữ nguyên ô vốn disabled như "Người đề xuất")
  const setSectionsDisabled = (onlyInactive) => sections.forEach(sec => {
    const secType = (sec.getAttribute('x-show').match(/'([^']+)'/) || [])[1];
    sec.querySelectorAll('input, select, textarea').forEach(el => {
      if (onlyInactive && secType !== type && !el.disabled) {
        el.disabled = true;
        el.dataset.mktDisabled = '1';
      } else if (!onlyInactive && el.dataset.mktDisabled) {
        el.disabled = false;
        delete el.dataset.mktDisabled;
      }
    });
  });
  setSectionsDisabled(true);
  const val = (name) => (form.querySelector(`[name="${name}"]:not(:disabled)`)?.value || '').trim();
  const num = (v) => parseFloat(String(v || '').replace(/[^\d.]/g, '')) || 0;
  const need = (el, message) => { if (el) bad.push(el); errors.push(message); };

  form.querySelectorAll('.mkt-field-error').forEach(el => el.classList.remove('mkt-field-error', 'border-red-500', 'ring-1', 'ring-red-300'));

  if (type === 'payment') {
    if (!val('payment_request_type')) need(form.querySelector('[name="payment_request_type"]'), 'Chọn loại yêu cầu.');
    if (!val('payment_due_date')) need(form.querySelector('[name="payment_due_date"]'), 'Chọn hạn thanh toán.');
    const payees = form.querySelectorAll('[name^="payment_lines["][name$="[payee]"]');
    let filled = 0, totalUsd = 0;
    payees.forEach((payeeEl, i) => {
      const prefix = payeeEl.name.replace('[payee]', '');
      const f = (k) => form.querySelector(`[name="${prefix}[${k}]"]`);
      const amountEl = f('amount'), categoryEl = f('category'), methodEl = f('method'), bankEl = f('bank_info'), contentEl = f('content');
      const empty = !payeeEl.value.trim() && !(contentEl?.value || '').trim() && num(amountEl?.value) <= 0;
      if (empty && payees.length > 1) return; // dòng trống bị bỏ qua khi lưu
      filled++;
      if (f('currency')?.value === 'USD') totalUsd += num(amountEl?.value);
      const no = i + 1;
      if (!payeeEl.value.trim()) need(payeeEl, `Khoản chi ${no}: nhập người nhận / nhà cung cấp.`);
      if (num(amountEl?.value) <= 0) need(amountEl, `Khoản chi ${no}: nhập số tiền.`);
      if (!categoryEl?.value) need(categoryEl, `Khoản chi ${no}: chọn hạng mục chi phí.`);
      if (categoryEl?.value === 'other' && !(f('category_other')?.value || '').trim()) need(f('category_other') || categoryEl, `Khoản chi ${no}: ghi rõ hạng mục "Khác" là gì.`);
      if (methodEl?.value === 'transfer' && !(bankEl?.value || '').trim()) need(bankEl, `Khoản chi ${no}: chuyển khoản cần nhập thông tin ngân hàng.`);
    });
    if (filled === 0) errors.push('Nhập ít nhất 1 khoản chi.');

    // Nhiều nguồn quỹ: tổng phân bổ phải bằng tổng tiền thanh toán
    try {
      const allocs = JSON.parse(val('funding_allocations') || '[]').filter(a => a && (a.fund_id || a.name || num(a.amount) > 0 || num(a.amount_usd) > 0));
      const total = num(val('amount'));
      if (allocs.length > 1) {
        const allocTotal = allocs.reduce((t, a) => t + num(a.amount), 0);
        if (Math.abs(allocTotal - total) >= 1) {
          errors.push(`Tổng phân bổ nguồn chi (${allocTotal.toLocaleString('en-US')} đ) phải bằng tổng tiền thanh toán (${total.toLocaleString('en-US')} đ).`);
        }
        const allocUsd = totalUsd > 0 ? allocs.reduce((t, a) => t + num(a.amount_usd), 0) : 0;
        if (Math.abs(allocUsd - totalUsd) >= 0.01) {
          errors.push(`Tổng phân bổ nguồn chi USD (${allocUsd.toLocaleString('en-US')}) phải bằng tổng khoản chi USD (${totalUsd.toLocaleString('en-US')}).`);
        }
      }
    } catch (e) {}
  } else if (type === 'business_trip') {
    if (!val('departure_date')) need(form.querySelector('[name="departure_date"]'), 'Chọn ngày xuất phát.');
    if (num(val('personnel_count')) < 1) need(form.querySelector('[name="personnel_count"]'), 'Nhập số lượng nhân sự.');
    if (!val('amount')) need(form.querySelector('[name="amount"]:not(:disabled)'), 'Nhập chi phí dự toán công tác.');
  } else if (type === 'others') {
    if (!val('assigned_to')) need(form.querySelector('[name="assigned_to"]'), 'Chọn người hỗ trợ phối hợp.');
    if (!val('description')) need(form.querySelector('textarea[name="description"]:not(:disabled)'), 'Nhập nội dung yêu cầu phối hợp.');
  } else if (type === 'internal_collaboration') {
    form.querySelectorAll('[name^="requests["][name$="[support_team]"]').forEach((teamEl, i) => {
      if (teamEl.value === 'other') {
        const other = form.querySelector(`[name="${teamEl.name.replace('[support_team]', '[support_team_other]')}"]`);
        if (!(other?.value || '').trim()) need(other, `Yêu cầu ${i + 1}: nhập tên Team khác.`);
      }
    });
  }

  const box = form.querySelector('[data-ticket-errors]');
  const bottom = form.querySelector('[data-ticket-errors-bottom]');
  if (errors.length === 0) {
    box?.classList.add('hidden');
    bottom?.classList.add('hidden');
    return true;
  }

  setSectionsDisabled(false); // chưa gửi: bật lại để người dùng sửa / đổi loại ticket
  bad.forEach(el => {
    el.classList.add('mkt-field-error', 'border-red-500', 'ring-1', 'ring-red-300');
    el.addEventListener('input', () => el.classList.remove('mkt-field-error', 'border-red-500', 'ring-1', 'ring-red-300'), { once: true });
    el.addEventListener('change', () => el.classList.remove('mkt-field-error', 'border-red-500', 'ring-1', 'ring-red-300'), { once: true });
  });
  if (box) {
    box.innerHTML = '<div class="font-bold mb-1"><i class="fas fa-exclamation-circle mr-1"></i>Vui lòng bổ sung:</div><ul class="list-disc pl-5 space-y-0.5">'
      + errors.map(e => `<li>${e.replace(/</g, '&lt;')}</li>`).join('') + '</ul>';
    box.classList.remove('hidden');
  }
  if (bottom) {
    bottom.textContent = `Còn ${errors.length} mục chưa nhập đủ (xem các ô viền đỏ).`;
    bottom.classList.remove('hidden');
  }
  (bad[0] || box)?.scrollIntoView({ behavior: 'smooth', block: 'center' });
  bad[0]?.focus?.({ preventScroll: true });
  return false;
}

function initEventCustomerPicker() {
  const eventId = @json($marketingEvent->id);
  const searchEl = document.getElementById(`customerSearch-${eventId}`);
  const listEl = document.getElementById(`customerList-${eventId}`);
  const selectAllEl = document.getElementById(`customerSelectAll-${eventId}`);
  const countEl = document.getElementById(`customerCount-${eventId}`);
  const selectedWrapEl = document.getElementById(`selectedCustomersWrap-${eventId}`);
  const selectedListEl = document.getElementById(`selectedCustomersList-${eventId}`);
  const selectedInputsEl = document.getElementById(`selectedCustomerInputs-${eventId}`);

  if (!searchEl || !listEl || !selectAllEl || !selectedWrapEl || !selectedListEl || !selectedInputsEl) return;

  const initialCustomers = (() => {
    try { return JSON.parse(listEl.getAttribute('data-initial') || '[]'); } catch { return []; }
  })();
  const selectedCustomers = new Map(); // id -> name

  function renderCustomers(customers) {
    listEl.innerHTML = (customers || []).map(c => `
      <label class="customer-item flex items-center gap-2 px-2 py-1.5 rounded-lg hover:bg-white transition-colors cursor-pointer">
        <input type="checkbox" name="customer_ids[]" value="${c.id}"
          class="customer-checkbox rounded border-gray-300 text-purple-600 focus:ring-purple-400">
        <span class="text-sm text-gray-700 truncate">${escapeHtml(c.name || '')}</span>
      </label>
    `).join('') || `<div class="px-2 py-3 text-xs text-gray-400 italic">Không có kết quả.</div>`;
    syncRenderedChecks();
  }

  function escapeHtml(str) {
    return String(str)
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  function getVisibleItems() {
    return Array.from(listEl.querySelectorAll('.customer-item'))
      .filter(el => el.style.display !== 'none');
  }

  function updateCount() {
    const visible = getVisibleItems().length;
    const total = listEl.querySelectorAll('.customer-item').length;
    if (countEl) countEl.textContent = `${visible}/${total} khách | Đã chọn: ${selectedCustomers.size}`;
  }

  function updateSelectAllState() {
    const visibleItems = getVisibleItems();
    const visibleChecks = visibleItems
      .map(el => el.querySelector('.customer-checkbox'))
      .filter(Boolean);

    if (visibleChecks.length === 0) {
      selectAllEl.checked = false;
      selectAllEl.indeterminate = false;
      return;
    }

    const checkedCount = visibleChecks.filter(cb => cb.checked).length;
    selectAllEl.checked = checkedCount === visibleChecks.length;
    selectAllEl.indeterminate = checkedCount > 0 && checkedCount < visibleChecks.length;
  }

  function syncRenderedChecks() {
    listEl.querySelectorAll('.customer-checkbox').forEach(cb => {
      cb.checked = selectedCustomers.has(String(cb.value));
    });
    updateSelectAllState();
  }

  function renderSelectedSummary() {
    if (selectedCustomers.size === 0) {
      selectedWrapEl.classList.add('hidden');
      selectedListEl.innerHTML = '';
      selectedInputsEl.innerHTML = '';
      updateCount();
      return;
    }

    selectedWrapEl.classList.remove('hidden');
    selectedListEl.innerHTML = Array.from(selectedCustomers.entries()).map(([id, name]) => `
      <span class="inline-flex items-center gap-1 bg-purple-100 text-purple-700 text-xs px-2 py-1 rounded-full">
        <span class="max-w-[180px] truncate">${escapeHtml(name)}</span>
        <button type="button" class="remove-selected text-purple-500 hover:text-purple-700" data-id="${id}" title="Bỏ chọn">
          <i class="fas fa-times text-[10px]"></i>
        </button>
      </span>
    `).join('');

    selectedInputsEl.innerHTML = Array.from(selectedCustomers.keys()).map(id =>
      `<input type="hidden" name="customer_ids[]" value="${id}">`
    ).join('');

    updateCount();
    syncRenderedChecks();
  }

  let debounceTimer = null;
  searchEl.addEventListener('input', function () {
    const q = (searchEl.value || '').trim();
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(async () => {
      if (!q) {
        renderCustomers(initialCustomers);
        updateCount();
        updateSelectAllState();
        return;
      }

      listEl.innerHTML = `<div class="px-2 py-3 text-xs text-gray-400 italic">Đang tìm...</div>`;
      selectAllEl.checked = false;
      selectAllEl.indeterminate = false;
      if (countEl) countEl.textContent = '';

      try {
        const res = await fetch(@json(route('customers.ajax-search')) + `?q=${encodeURIComponent(q)}&marketing_event_id=${encodeURIComponent(eventId)}`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        renderCustomers(data);
      } catch (e) {
        listEl.innerHTML = `<div class="px-2 py-3 text-xs text-red-500 italic">Lỗi tìm kiếm.</div>`;
      }

      updateCount();
      updateSelectAllState();
    }, 250);
  });

  selectAllEl.addEventListener('change', function () {
    const targetChecked = !!selectAllEl.checked;
    getVisibleItems().forEach(el => {
      const cb = el.querySelector('.customer-checkbox');
      if (!cb) return;
      cb.checked = targetChecked;
      const label = cb.closest('.customer-item');
      const name = label ? (label.querySelector('span')?.textContent || '') : '';
      if (targetChecked) {
        selectedCustomers.set(String(cb.value), name.trim());
      } else {
        selectedCustomers.delete(String(cb.value));
      }
    });
    renderSelectedSummary();
    updateSelectAllState();
  });

  listEl.addEventListener('change', function (e) {
    if (e.target && e.target.classList && e.target.classList.contains('customer-checkbox')) {
      const cb = e.target;
      const label = cb.closest('.customer-item');
      const name = label ? (label.querySelector('span')?.textContent || '') : '';
      if (cb.checked) {
        selectedCustomers.set(String(cb.value), name.trim());
      } else {
        selectedCustomers.delete(String(cb.value));
      }
      renderSelectedSummary();
      updateSelectAllState();
    }
  });

  selectedListEl.addEventListener('click', function (e) {
    const btn = e.target.closest('.remove-selected');
    if (!btn) return;
    selectedCustomers.delete(String(btn.dataset.id));
    renderSelectedSummary();
  });

  renderSelectedSummary();
  updateCount();
  updateSelectAllState();
}
document.addEventListener('DOMContentLoaded', initEventCustomerPicker);
// Gắn lại sau khi nội dung được cập nhật bằng AJAX (partials/ajax-swap)
document.addEventListener('mkt:content-swapped', initEventCustomerPicker);

function initEventBulkCustomerStatus() {
  const eventId = @json($marketingEvent->id);
  const bulkSelectAll = document.getElementById(`bulkSelectAllCustomers-${eventId}`);
  const bulkInputs = document.getElementById(`bulkCustomerStatusInputs-${eventId}`);
  const bulkSubmit = document.getElementById(`bulkStatusSubmitBtn-${eventId}`);
  const bulkStatusSelect = document.getElementById(`bulkStatusSelect-${eventId}`);
  const bulkForm = document.getElementById(`bulkCustomerStatusForm-${eventId}`);
  const checkboxes = Array.from(document.querySelectorAll('.bulk-customer-checkbox'));

  if (!bulkSelectAll || !bulkInputs || !bulkSubmit || !bulkStatusSelect || !bulkForm || checkboxes.length === 0) {
    return;
  }

  function refreshBulkInputs() {
    const selected = checkboxes.filter(cb => cb.checked).map(cb => cb.dataset.customerId);
    bulkInputs.innerHTML = selected.map(id => `<input type="hidden" name="customer_ids[]" value="${id}">`).join('');
    bulkInputs.insertAdjacentHTML('beforeend', `<input type="hidden" name="status" value="${bulkStatusSelect.value}">`);
    bulkSubmit.disabled = selected.length === 0;
  }

  function refreshSelectAllState() {
    const selectedCount = checkboxes.filter(cb => cb.checked).length;
    bulkSelectAll.checked = selectedCount > 0 && selectedCount === checkboxes.length;
    bulkSelectAll.indeterminate = selectedCount > 0 && selectedCount < checkboxes.length;
  }

  bulkSelectAll.addEventListener('change', function () {
    checkboxes.forEach(cb => {
      cb.checked = bulkSelectAll.checked;
    });
    refreshSelectAllState();
    refreshBulkInputs();
  });

  checkboxes.forEach(cb => cb.addEventListener('change', function () {
    refreshSelectAllState();
    refreshBulkInputs();
  }));

  bulkStatusSelect.addEventListener('change', refreshBulkInputs);

  bulkForm.addEventListener('submit', function (e) {
    const selectedCount = checkboxes.filter(cb => cb.checked).length;
    if (selectedCount === 0) {
      e.preventDefault();
      return;
    }
  });

  refreshSelectAllState();
  refreshBulkInputs();
}
document.addEventListener('DOMContentLoaded', initEventBulkCustomerStatus);
// Gắn lại sau khi nội dung được cập nhật bằng AJAX (partials/ajax-swap)
document.addEventListener('mkt:content-swapped', initEventBulkCustomerStatus);
</script>
@include('marketing-events.partials.ajax-swap')
@endpush
