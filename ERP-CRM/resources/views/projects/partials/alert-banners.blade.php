{{-- Cảnh báo dự án quá hạn cập nhật Status / sắp hết hạn, chia theo FTN và Non-FTN --}}
@php
    $alertUser = auth()->user();
    $alertTab = request()->routeIs('projects.index') ? request('team') : null;
    $alertIsManager = $alertUser->hasAnyRole(['super_admin', 'admin', 'sales_manager']);
    $alertBlocks = [];

    // Tab Expired / Reject / trùng: không liên quan dự án đang chạy nên không hiện cảnh báo
    if (!in_array($alertTab, ['expired', 'rejected', 'duplicate'], true)) {
        $overdueSales = \App\Models\Project::salesUpdateOverdueQuery()
            ->when(!$alertIsManager, fn ($q) => $q->where('manager_id', $alertUser->id))
            ->with('manager')
            ->get()
            ->filter(fn ($p) => $p->is_sales_update_overdue)
            ->sortByDesc('sales_update_days_since_anchor')
            ->values();

        // Cảnh báo hết hạn: quản lý / PM / PO xem mọi dự án được phép xem, Sales xem dự án mình phụ trách
        $alertSeesAll = $alertIsManager || $alertUser->can('viewReport', \App\Models\Project::class);
        $expiryProjects = \App\Models\Project::expiryAlertProjects(fn ($q) => $alertSeesAll
            ? $q->forUser($alertUser)
            : $q->where(fn ($w) => $w->where('manager_id', $alertUser->id)->orWhere('secondary_manager_id', $alertUser->id)));

        $alertBlocks = [
            [
                'id' => 'overdue-project-alert-banner', 'sla' => 'sales_update_overdue', 'items' => $overdueSales,
                'icon' => 'fa-bell', 'box' => 'bg-red-50 border-red-500 text-red-900', 'chip' => 'bg-red-600 hover:bg-red-700 text-white', 'link' => 'text-red-700',
                'title' => 'CẢNH BÁO KHẨN: Có :n dự án đã quá hạn 1 tháng chưa cập nhật Status!',
                'days' => fn ($p) => $p->sales_update_days_since_anchor . ' ngày',
            ],
            [
                'id' => 'expiring-project-alert-banner', 'sla' => 'expiring_soon', 'items' => $expiryProjects->filter(fn ($p) => $p->days_to_expiry >= 0)->values(),
                'icon' => 'fa-hourglass-half', 'box' => 'bg-orange-50 border-orange-500 text-orange-900', 'chip' => 'bg-orange-600 hover:bg-orange-700 text-white', 'link' => 'text-orange-700',
                'title' => 'Có :n dự án sắp hết hạn trong ' . \App\Models\Project::EXPIRY_WARNING_DAYS . ' ngày tới!',
                'days' => fn ($p) => $p->days_to_expiry === 0 ? 'hết hạn hôm nay' : 'còn ' . $p->days_to_expiry . ' ngày',
            ],
            [
                'id' => 'expired-project-alert-banner', 'sla' => 'expiry_passed', 'items' => $expiryProjects->filter(fn ($p) => $p->days_to_expiry < 0)->values(),
                'icon' => 'fa-hourglass-end', 'box' => 'bg-gray-50 border-gray-400 text-gray-900', 'chip' => 'bg-gray-600 hover:bg-gray-700 text-white', 'link' => 'text-gray-700',
                'title' => 'Có :n dự án đã quá Expired date, cần gia hạn hoặc chuyển Hết hạn',
                'days' => fn ($p) => 'quá ' . abs($p->days_to_expiry) . ' ngày',
            ],
        ];
    }
@endphp

@foreach($alertBlocks as $block)
    @php
        $groups = collect([
            'po_team' => ['label' => 'FTN (Fortinet)', 'items' => $block['items']->where('assigned_team', 'po_team')],
            'pm_team' => ['label' => 'Non-FTN', 'items' => $block['items']->where('assigned_team', '!=', 'po_team')],
        ]);
        // Đứng ở tab FTN hoặc Non-FTN thì chỉ hiện dự án của nhóm đó
        if ($groups->has((string) $alertTab)) {
            $groups = $groups->only($alertTab);
        }
        $groups = $groups->filter(fn ($g) => $g['items']->isNotEmpty());
        $total = $groups->sum(fn ($g) => $g['items']->count());
    @endphp
    @if($total > 0)
        <div id="{{ $block['id'] }}" class="mb-4 border-2 px-4 py-3 rounded-xl shadow-md flex-shrink-0 {{ $block['box'] }}">
            <p class="text-sm font-bold">
                <i class="fas {{ $block['icon'] }} mr-1.5"></i>{{ str_replace(':n', $total, $block['title']) }}
            </p>
            @foreach($groups as $teamKey => $group)
                @php
                    $listUrl = fn (array $extra = []) => route('projects.index', ['team' => $teamKey, 'sla_alert' => $block['sla']] + $extra);
                    $byVendor = $group['items']->groupBy('vendor_id')->sortByDesc(fn ($g) => $g->count());
                    $bySales = $group['items']->groupBy('manager_id')->sortByDesc(fn ($g) => $g->count());
                @endphp
                <div class="mt-2 pt-2 border-t border-gray-200 text-xs space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ $listUrl() }}" class="font-bold text-sm underline {{ $block['link'] }}">{{ $group['label'] }}: {{ $group['items']->count() }} dự án</a>
                        @foreach($group['items']->take(3) as $p)
                            <a href="{{ route('projects.show', $p->id) }}" title="{{ $p->name }}"
                                class="inline-flex items-center px-2.5 py-0.5 font-semibold rounded-full {{ $block['chip'] }}">{{ $p->code }} ({{ $block['days']($p) }})</a>
                        @endforeach
                        @if($group['items']->count() > 3)
                            <a href="{{ $listUrl() }}" class="font-bold underline {{ $block['link'] }}">+{{ $group['items']->count() - 3 }} dự án khác</a>
                        @endif
                    </div>
                    @if($byVendor->count() > 1)
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold">Theo hãng:</span>
                            @foreach($byVendor as $vendorId => $items)
                                @if($vendorId)
                                    <a href="{{ $listUrl(['vendor_id' => $vendorId]) }}" class="underline {{ $block['link'] }}">{{ $items->first()->vendor->name ?? 'Khác' }} ({{ $items->count() }})</a>
                                @else
                                    <span>Chưa chọn hãng ({{ $items->count() }})</span>
                                @endif
                            @endforeach
                        </div>
                    @endif
                    @if($alertIsManager && $bySales->count() > 1)
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold">Theo Sales:</span>
                            @foreach($bySales->take(6) as $salesId => $items)
                                <a href="{{ $listUrl($salesId ? ['manager_id' => $salesId] : []) }}" class="underline {{ $block['link'] }}">{{ $items->first()->manager->name ?? 'Chưa phân công' }} ({{ $items->count() }})</a>
                            @endforeach
                            @if($bySales->count() > 6)
                                <span>và {{ $bySales->count() - 6 }} Sales khác</span>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
@endforeach
