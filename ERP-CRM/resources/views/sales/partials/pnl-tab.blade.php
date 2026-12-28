@php
    // Quản trị viên được điều chỉnh P&L đã duyệt (giữ trạng thái duyệt, đồng bộ chứng từ liên quan)
    $canAdjustApprovedPnl = $sale->pl_status === 'approved'
        && $sale->status !== 'cancelled'
        && auth()->user()->can('editApprovedPnl', $sale);
    $pnlEditable = $sale->isPlEditable() || $canAdjustApprovedPnl;

    $standardTypes = \App\Models\SaleExpense::PNL_STANDARD_TYPES;
    
    $allExpenses = $sale->expenses;
    $normalizeExpenseType = function ($type) {
        $normalized = \Illuminate\Support\Str::ascii((string) $type);
        $normalized = \Illuminate\Support\Str::lower($normalized);
        return preg_replace('/[^a-z0-9]+/u', '', $normalized) ?? '';
    };
    $findExpenseByTypes = function ($types) use ($allExpenses, $normalizeExpenseType) {
        foreach ($types as $type) {
            $exact = $allExpenses->firstWhere('type', $type);
            if ($exact) {
                return $exact;
            }
        }
        $needles = array_map($normalizeExpenseType, $types);
        return $allExpenses->first(function ($expense) use ($needles, $normalizeExpenseType) {
            return in_array($normalizeExpenseType($expense->type), $needles, true);
        });
    };
    $standardExpenses = $allExpenses->whereIn('type', $standardTypes);
    // Non-standard expenses (such as OHF, freight, etc.) are order-level extra costs in "Chi phí bổ sung P&L",
    // and are not rendered as per-product columns in the top P&L grid.
    $extraExpenses = collect();
    $financeExpense = $findExpenseByTypes(['Chi phí Tài chính']);
    $financeInputMode = $financeExpense->input_mode ?? 'percent';
    $overdueExpense = $findExpenseByTypes(['Lãi vay phát sinh do nợ quá hạn']);
    $overdueInputMode = $overdueExpense->input_mode ?? 'percent';
    $managementExpense = $findExpenseByTypes(['Chi phí Quản lí, Back Office & kỹ thuật']);
    $managementInputMode = $managementExpense->input_mode ?? 'percent';
    $supportExpense = $findExpenseByTypes(['24x7 Support cost']);
    $supportInputMode = $supportExpense->input_mode ?? 'percent';
    $otherSupportExpense = $findExpenseByTypes(['Other Support']);
    $otherSupportInputMode = $otherSupportExpense->input_mode ?? 'percent';
    
    $totalCostBase = $sale->items->sum('cost_total') ?: 1;

    // Visibility flags
    $expenseTypes = $sale->expenses->pluck('type')->toArray();
    
    $hasFinanceCost = in_array('Chi phí Tài chính', $expenseTypes) || $sale->items->filter(function($item) {
        return !is_null($item->finance_cost_percent) && $item->finance_cost_percent !== '' && $item->finance_cost_percent > 0;
    })->count() > 0;
    
    $hasOverdueInterest = in_array('Lãi vay phát sinh do nợ quá hạn', $expenseTypes) || $sale->items->filter(function($item) {
        return (!is_null($item->overdue_interest_percent) && $item->overdue_interest_percent > 0)
            || (!is_null($item->overdue_interest_cost) && $item->overdue_interest_cost > 0);
    })->count() > 0;
    
    $hasManagementCost = in_array('Chi phí Quản lí, Back Office & kỹ thuật', $expenseTypes) || $sale->items->filter(function($item) {
        return !is_null($item->management_cost_percent) && $item->management_cost_percent !== '' && $item->management_cost_percent > 0;
    })->count() > 0;
    
    $hasSupport247 = in_array('24x7 Support cost', $expenseTypes) || $sale->items->filter(function($item) {
        return !is_null($item->support_247_cost_percent) && $item->support_247_cost_percent !== '' && $item->support_247_cost_percent > 0;
    })->count() > 0;
    
    $hasOtherSupport = in_array('Other Support', $expenseTypes) || $sale->items->filter(function($item) {
        return !is_null($item->other_support_cost) && $item->other_support_cost > 0;
    })->count() > 0;
    
    $hasTechnicalPoc = in_array('Technical support/POC', $expenseTypes)
        || in_array('Technical support/POC 30%', $expenseTypes)
        || $sale->items->filter(function ($item) {
            return ! is_null($item->technical_poc_percent)
                || (! is_null($item->technical_poc_cost) && (float) $item->technical_poc_cost > 0);
        })->count() > 0;
    
    $hasImplementation = in_array('Chi phí triển khai hợp đồng', $expenseTypes) || $sale->items->filter(function ($item) {
        return ! is_null($item->implementation_cost_percent)
            || (! is_null($item->implementation_cost) && (float) $item->implementation_cost > 0);
    })->count() > 0;
    
    $hasContractorTax = in_array('Thuế nhà thầu', $expenseTypes) || $sale->items->filter(function ($item) {
        return ! is_null($item->contractor_tax_percent)
            || (! is_null($item->contractor_tax) && (float) $item->contractor_tax > 0);
    })->count() > 0;
    
    $hasCloudTax = in_array('Thuế cloud', $expenseTypes) || $sale->items->contains(fn ($item) => $item->cloud_tax_enabled || (float) $item->cloud_tax > 0);

    $visibleStandardCols = 0;
    if ($hasFinanceCost) $visibleStandardCols++;
    if ($hasOverdueInterest) $visibleStandardCols++;
    if ($hasManagementCost) $visibleStandardCols++;
    if ($hasSupport247) $visibleStandardCols++;
    if ($hasOtherSupport) $visibleStandardCols++;
    if ($hasTechnicalPoc) $visibleStandardCols++;
    if ($hasImplementation) $visibleStandardCols++;
    if ($hasContractorTax) $visibleStandardCols++;
    if ($hasCloudTax) $visibleStandardCols++;
    
    $totalColspan = $visibleStandardCols + $extraExpenses->count();

    // Pre-compute PNL extra costs data for JavaScript — include ALL expenses (standard + extra)
    $pnlExtraCostsData = $allExpenses
        ->values()
        ->map(function($e) use ($totalCostBase, $standardTypes) {
            $calcAmount = ($e->input_mode === 'percent') 
                ? round($totalCostBase * ($e->percent_value ?? 0) / 100)
                : (float)($e->amount ?? 0);
            return [
                'id' => $e->id,
                'type' => $e->type,
                'input_mode' => $e->input_mode ?? 'fixed',
                'input_value' => ($e->input_mode === 'percent') ? (float)($e->percent_value ?? 0) : (float)($e->amount ?? 0),
                'calculated_amount' => $calcAmount,
                'description' => $e->description ?? '',
                'is_new' => false,
                'is_standard' => in_array($e->type, $standardTypes),
            ];
        })->toArray();
    $pnlSuggestedTypes = \App\Models\SaleExpense::pnlSuggestedTypes();

    // Check Approval & Role context for BOD / Legal / Admin / Approver warnings
    $pnlWorkflow = \App\Models\ApprovalWorkflow::getForDocumentType('sale_pnl');
    $pnlNextLevel = null;
    $canApprovePnl = false;
    if ($pnlWorkflow && auth()->check()) {
        $pendingHist = \App\Models\ApprovalHistory::where('document_type', 'sale_pnl')
            ->where('document_id', $sale->id)
            ->where('action', 'pending')
            ->orderBy('level')
            ->first();
        if ($pendingHist) {
            $pnlNextLevel = $pnlWorkflow->levels()->where('level', $pendingHist->level)->first();
            if ($pnlNextLevel) {
                $canApprovePnl = $pnlNextLevel->canApprove(auth()->user(), $sale->total ?? 0);
            }
        }
    }

    $isBodOrLegalOrAdmin = auth()->check() && (
        auth()->user()->hasAnyRole(['super_admin', 'admin', 'director', 'legal_team', 'accountant', 'sales_manager', 'sales_admin', 'bod'])
        || auth()->user()->can('approve_sales')
        || $canApprovePnl
    );

    // 1. Check Discount compliance per line (STT 1, 2, 3, 5, 6, 7, 8)
    $isTradeUpDeal = in_array($sale->trade_up_matrix, ['correct', 'incorrect'], true);
    $dealTypesConfig = \App\Models\SaleItem::DEAL_ITEM_TYPES;
    $itemsWithIrregularDiscount = collect();

    foreach ($sale->items as $sItem) {
        $rate = (float) ($sItem->discount_rate ?? 0);
        $itemType = $sItem->deal_item_type;

        if ($isTradeUpDeal || in_array($itemType, ['trade_up_correct', 'trade_up_incorrect'], true)) {
            // Standard: HW 55%, License 50%
            if (abs($rate - 50.0) > 0.001 && abs($rate - 55.0) > 0.001) {
                $itemsWithIrregularDiscount->push([
                    'item' => $sItem,
                    'type_name' => 'Trade up (HW 55%, License 50%)',
                    'rate' => $rate,
                    'expected' => '50% hoặc 55%',
                    'code' => $sItem->product->code ?? ($sItem->product_name ?? 'SP'),
                    'name' => $sItem->product_name,
                ]);
            }
        } elseif ($itemType && isset($dealTypesConfig[$itemType])) {
            $expectedDiscount = $dealTypesConfig[$itemType]['standard_discount'];
            if ($expectedDiscount !== null && abs($rate - $expectedDiscount) > 0.001) {
                $itemsWithIrregularDiscount->push([
                    'item' => $sItem,
                    'type_name' => $dealTypesConfig[$itemType]['short_name'],
                    'rate' => $rate,
                    'expected' => $expectedDiscount . '%',
                    'code' => $sItem->product->code ?? ($sItem->product_name ?? 'SP'),
                    'name' => $sItem->product_name,
                ]);
            }
        }
    }

    // 1b. Đối chiếu PriceList USD với bảng giá Fortinet đã upload (chỉ hãng Fortinet).
    // Chỉ cảnh báo khi P&L đang Chờ duyệt, và so với bảng giá có hiệu lực TẠI THỜI ĐIỂM GỬI DUYỆT
    // (bảng giá hết hạn sau khi gửi không làm phát sinh cảnh báo sai).
    $ftnPriceService = app(\App\Services\FortinetPriceListService::class);
    $ftnSupplierIds = $ftnPriceService->supplierIds()->values()->all();
    $checkPricelist = $sale->pl_status === 'pending';
    $priceListAsOf = $checkPricelist && $sale->pl_submitted_at ? $sale->pl_submitted_at : now();
    $ftnPriceRefs = [];
    $itemsPricelistMismatch = collect();
    foreach ($sale->items as $sItem) {
        $ref = $ftnPriceService->lookup($sItem->product->code ?? $sItem->product_name, (float) ($sale->exchange_rate ?: 0), $priceListAsOf);
        $ftnPriceRefs[$sItem->id] = $ref;
        if ($checkPricelist && $ftnPriceService->isFortinetSupplier($sItem->supplier_id) && !$sItem->is_service) {
            $usd = (float) $sItem->usd_price;
            if (!$ref || abs($usd - $ref['price']) >= 0.01) {
                $itemsPricelistMismatch->push([
                    'code' => $sItem->product->code ?? ($sItem->product_name ?? 'SP'),
                    'usd' => $usd,
                    'ref' => $ref,
                ]);
            }
        }
    }

    // 2. Check Margin compliance at order level (STT 10, 11, 12)
    $saleMarginPercent = (float) ($sale->margin_percent ?? 0);
    $isFulfillDeal = (bool) ($sale->is_fulfill ?? false);
    $allVnetItems = $sale->items->isNotEmpty() && $sale->items->every(fn($it) => $it->deal_item_type === 'license_vnet');
    $isVnetOnly = $allVnetItems || ((bool) ($sale->is_license_vnet ?? false) && !$sale->items->contains(fn($it) => in_array($it->deal_item_type, ['runrate_with_cq', ...\App\Models\SaleItem::PROJECT_DEAL_ITEM_TYPES], true)));
    $hasProjectAttached = !empty($sale->project_id) || ($sale->type === 'project');

    $marginThreshold = null;
    $dealCategoryName = null;

    if ($isFulfillDeal) {
        $marginThreshold = 8.0;
        $dealCategoryName = 'Fulfill - Hãng đưa xuống';
    } elseif ($hasProjectAttached && !$isVnetOnly) {
        $marginThreshold = 10.0;
        $dealCategoryName = 'Project - Dự án tiêu chuẩn';
    } elseif ($sale->items->contains(fn($it) => $it->deal_item_type === 'runrate_with_cq')) {
        $marginThreshold = 10.0;
        $dealCategoryName = 'Runrate yêu cầu cấp CQ';
    } elseif ($sale->items->contains(fn($it) => in_array($it->deal_item_type, \App\Models\SaleItem::PROJECT_DEAL_ITEM_TYPES, true))) {
        $marginThreshold = 10.0;
        $dealCategoryName = 'Project (Dự án)';
    }

    $hasLowMarginWarning = ($marginThreshold !== null) && ($saleMarginPercent < $marginThreshold);

    // Tỷ giá cấu hình theo ngày đơn; dòng đã lưu thì giữ tỷ giá của dòng
    $pnlConfigRate = $sale->pnlConfigRate();
    $orderReferenceRate = $sale->items->map(fn ($it) => $it->referenceExchangeRate($pnlConfigRate))->filter(fn ($r) => $r > 1)->first();

    // 3. Check Minimum Price compliance for Runrate without CQ (runrate_no_cq)
    $itemsBelowMinPrice = collect();
    $currentExchangeRate = (float) ($sale->exchange_rate ?: 25400);

    foreach ($sale->items as $sItem) {
        if ($sItem->deal_item_type === 'runrate_no_cq' && $sItem->product) {
            $prodMinPrice = (float) ($sItem->product->min_price ?? 0);
            $prodMinCurrency = $sItem->product->min_price_currency ?? 'VND';
            
            if ($prodMinPrice > 0) {
                $minPriceInVnd = ($prodMinCurrency === 'USD') ? ($prodMinPrice * $currentExchangeRate) : $prodMinPrice;
                $itemSellingPriceVnd = (float) ($sItem->price ?? 0);

                if ($itemSellingPriceVnd > 0 && $itemSellingPriceVnd < $minPriceInVnd) {
                    $itemsBelowMinPrice->push([
                        'item' => $sItem,
                        'code' => $sItem->product->code ?? ($sItem->product_name ?? 'SP'),
                        'name' => $sItem->product_name,
                        'selling_price' => $itemSellingPriceVnd,
                        'min_price' => $minPriceInVnd,
                        'min_price_original' => $prodMinPrice,
                        'currency' => $prodMinCurrency,
                    ]);
                }
            }
        }
    }
@endphp

<script>
    function pnlEditor() {
        return {
            finance_p: {{ ($financeExpense && $financeExpense->input_mode === 'percent') ? (float) ($financeExpense->percent_value ?? 0) : 0 }},
            overdue_p: {{ ($overdueExpense && $overdueExpense->input_mode === 'percent') ? (float) ($overdueExpense->percent_value ?? 0) : 0 }},
            mgmt_p: {{ ($managementExpense && $managementExpense->input_mode === 'percent') ? (float) ($managementExpense->percent_value ?? 0) : 0 }},
            support_p: {{ ($supportExpense && $supportExpense->input_mode === 'percent') ? (float) ($supportExpense->percent_value ?? 0) : 0 }},
            other_p: {{ ($otherSupportExpense && $otherSupportExpense->input_mode === 'percent') ? (float) ($otherSupportExpense->percent_value ?? 0) : 0 }},
            
            finance_amt: {{ (float) ($financeExpense->amount ?? 0) }},
            overdue_amt: {{ (float) ($overdueExpense->amount ?? 0) }},
            mgmt_amt: {{ (float) ($managementExpense->amount ?? 0) }},
            support_amt: {{ (float) ($supportExpense->amount ?? 0) }},
            other_amt: {{ (float) ($otherSupportExpense->amount ?? 0) }},

            extra_modes: {
                @foreach($extraExpenses as $extra)
                    '{{ $extra->id }}': '{{ $extra->input_mode }}',
                @endforeach
            },

            // Fixed amounts for Extra Expenses (Order Level) — used as fallback
            extra_amts: {
                @foreach($extraExpenses as $extra)
                    '{{ $extra->id }}': {{ (float) ($extra->amount ?? 0) }},
                @endforeach
            },

            updateExtraMode(id, mode) {
                this.extra_modes[id] = mode;
                this.$dispatch('pnl-recalc');
            },

            getExtraMode(expenseId) {
                return this.extra_modes[expenseId] || 'fixed';
            },

            // Compute auto-sum of per-item fixed values for a given extra expense
            getExtraFixedTotal(expenseId) {
                return this.extra_amts[expenseId] || 0;
            },

            // Recalculate extra_amts from all row DOM inputs
            syncExtraAmtsFromRows() {
                const sums = {};
                document.querySelectorAll('.extra-item-input').forEach(el => {
                    const eid = el.dataset.expenseId;
                    if (!eid) return;
                    if (!sums[eid]) sums[eid] = 0;
                    sums[eid] += parseFloat(el.value.toString().replace(/,/g, '')) || 0;
                });
                for (const eid of Object.keys(sums)) {
                    this.extra_amts[eid] = Math.round(sums[eid]);
                }
            },
            
            unformat(val) {
                if (typeof val === 'number') return val;
                if (!val) return 0;
                return parseFloat(val.toString().replace(/,/g, '')) || 0;
            },

            cleanMoneyString(val) {
                return cleanMoneyString(val);
            },

            formatNumber(n) {
                return new Intl.NumberFormat('en-US').format(Math.round(n));
            },

            getGlobalBases() {
                let totalCost = 0;
                let totalRevenue = 0;
                let itemCount = 0;

                // Scan all row inputs in the DOM
                document.querySelectorAll('.row-cost-total-input').forEach(el => {
                    totalCost += parseFloat(el.value) || 0;
                    itemCount++;
                });
                document.querySelectorAll('.row-revenue-total-input').forEach(el => {
                    totalRevenue += parseFloat(el.value) || 0;
                });

                return { totalCost, totalRevenue, itemCount };
            },

            global_cost: {{ (float) ($sale->items->sum('cost_total') ?? 0) }},
            global_revenue: {{ (float) ($sale->items->sum('total') ?? 0) }},
            global_profit: {{ (float) ($sale->margin ?? 0) }},
            global_margin_p: {{ round($sale->exactMarginPercent(), 1) }},

            // Tổng từng cột chi phí (cộng giá trị các dòng) - hiển thị ở dòng Tổng cộng
            col_totals: { finance_v: 0, overdue_v: 0, mgmt_v: 0, support_v: 0, other_v: 0, poc_v: 0, imp_v: 0, tax_v: 0, cloud_tax_v: 0, total_costs: 0, extra_vals: [] },

            // Chi phí bổ sung PNL (deal-level, not allocated to items)
            pnl_extra_costs: (@json($pnlExtraCostsData) || []).map(exp => ({ ...exp, is_custom: false })),
            pnl_suggested_types: @json($pnlSuggestedTypes),
            standard_types: @json($standardTypes),

            // Check if an expense is already deducted as a column in the top P&L grid
            isColumnExpense(exp) {
                // Only standard types are grid columns (finance, mgmt, support, etc.)
                return !!(exp.is_standard || this.standard_types.includes(exp.type));
            },

            get totalPnlExtraCosts() {
                let total = 0;
                const costBase = this.global_cost;
                (this.pnl_extra_costs || []).forEach(exp => {
                    // Only deduct in global_profit if it is NOT already a grid column
                    if (!this.isColumnExpense(exp)) {
                        if (exp.input_mode === 'percent') {
                            total += Math.round(costBase * (parseFloat(exp.input_value) || 0) / 100);
                        } else {
                            total += Math.round(parseFloat(exp.input_value) || 0);
                        }
                    }
                });
                return total;
            },

            // Non-column extra costs exist → show the order-level "Chi phí bổ sung P&L" column in the grid
            get hasPnlExtraColumn() {
                return (this.pnl_extra_costs || []).some(exp => !this.isColumnExpense(exp));
            },

            get pnlExtraCostsTitle() {
                return (this.pnl_extra_costs || [])
                    .filter(exp => !this.isColumnExpense(exp))
                    .map(exp => (exp.type || '(chưa đặt tên)') + ': ' + this.formatNumber(exp.input_mode === 'percent'
                        ? Math.round(this.global_cost * (parseFloat(exp.input_value) || 0) / 100)
                        : Math.round(parseFloat(exp.input_value) || 0)))
                    .join('\n');
            },

            // Sum of ALL non-standard extra expenses in the bottom table (for UI display)
            get allPnlExtraCostsDisplayTotal() {
                let total = 0;
                (this.pnl_extra_costs || []).forEach(exp => {
                    if (!exp.is_standard && !this.standard_types.includes(exp.type)) {
                        total += Math.round(exp.calculated_amount || 0);
                    }
                });
                return total;
            },

            addPnlExpense() {
                this.pnl_extra_costs.push({
                    id: null,
                    type: '',
                    input_mode: 'fixed',
                    input_value: 0,
                    calculated_amount: 0,
                    description: '',
                    is_new: true,
                    is_custom: false,
                });
            },

            removePnlExpense(exp) {
                const idx = this.pnl_extra_costs.indexOf(exp);
                if (idx === -1) return;
                if (exp && exp.id && !exp.is_new) {
                    // AJAX delete existing expense
                    if (!confirm('Xóa chi phí "' + (exp.type || '') + '"?')) return;
                    fetch('/sales/{{ $sale->id }}/pnl-expenses/' + exp.id, {
                        method: 'DELETE',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    }).then(r => r.json()).then(data => {
                        if (data.success) {
                            window.location.reload();
                        } else {
                            alert(data.message || 'Lỗi khi xóa.');
                        }
                    }).catch(() => alert('Lỗi kết nối.'));
                } else {
                    this.pnl_extra_costs.splice(idx, 1);
                    this.updateGlobalTotals();
                }
            },

            recalcPnlExpense(exp) {
                if (!exp) return;
                const raw = (exp.input_value !== null && exp.input_value !== undefined) ? exp.input_value.toString().replace(/,/g, '') : '0';
                const val = parseFloat(raw) || 0;
                if (exp.input_mode === 'percent') {
                    exp.calculated_amount = Math.round(this.global_cost * val / 100);
                } else {
                    exp.calculated_amount = Math.round(val);
                }

                // Sync standard expenses from bottom table to top grid variables
                if (exp.is_standard || this.standard_types.includes(exp.type)) {
                    const stdSyncMap = {
                        'Chi phí Tài chính': { p: 'finance_p', amt: 'finance_amt' },
                        'Lãi vay phát sinh do nợ quá hạn': { p: 'overdue_p', amt: 'overdue_amt' },
                        'Chi phí Quản lí, Back Office & kỹ thuật': { p: 'mgmt_p', amt: 'mgmt_amt' },
                        '24x7 Support cost': { p: 'support_p', amt: 'support_amt' },
                        'Other Support': { p: 'other_p', amt: 'other_amt' },
                    };
                    const mapping = stdSyncMap[exp.type];
                    if (mapping) {
                        if (exp.input_mode === 'percent') {
                            this[mapping.p] = val;
                        } else {
                            this[mapping.amt] = val;
                        }
                    }
                    // POC: sync to row-level poc_p or poc
                    if (exp.type === 'Technical support/POC' || exp.type === 'Technical support/POC 30%') {
                        document.querySelectorAll('tr[x-data]').forEach(row => {
                            try {
                                const rd = Alpine.$data(row);
                                if (rd && typeof rd.poc_v !== 'undefined') {
                                    if (exp.input_mode === 'percent') {
                                        rd.poc_mode = 'percent';
                                        rd.poc_p = val;
                                    } else {
                                        rd.poc_mode = 'fixed';
                                        rd.poc = val;
                                    }
                                    rd.calculate();
                                }
                            } catch(e) {}
                        });
                    }
                    // Implementation: sync to row-level imp_p or imp
                    if (exp.type === 'Chi phí triển khai hợp đồng') {
                        document.querySelectorAll('tr[x-data]').forEach(row => {
                            try {
                                const rd = Alpine.$data(row);
                                if (rd && typeof rd.imp_v !== 'undefined') {
                                    if (exp.input_mode === 'percent') {
                                        rd.imp_mode = 'percent';
                                        rd.imp_p = val;
                                    } else {
                                        rd.imp_mode = 'fixed';
                                        rd.imp = val;
                                    }
                                    rd.calculate();
                                }
                            } catch(e) {}
                        });
                    }
                    // Cloud Tax: sync to row-level
                    if (exp.type === 'Thuế cloud') {
                        document.querySelectorAll('tr[x-data]').forEach(row => {
                            try {
                                const rd = Alpine.$data(row);
                                if (rd && typeof rd.cloud_tax_v !== 'undefined') {
                                    rd.cloud_tax_enabled = val > 0;
                                    rd.calculate();
                                }
                            } catch(e) {}
                        });
                    }
                    // Contractor Tax: sync to row-level
                    if (exp.type === 'Thuế nhà thầu') {
                        document.querySelectorAll('tr[x-data]').forEach(row => {
                            try {
                                const rd = Alpine.$data(row);
                                if (rd && typeof rd.tax_v !== 'undefined') {
                                    rd.tax_enabled = val > 0;
                                    rd.calculate();
                                }
                            } catch(e) {}
                        });
                    }
                }

                this.updateGlobalTotals();
                this.$dispatch('pnl-recalc');
            },

            updateGlobalTotals() {
                let cost = 0;
                let rev = 0;
                let profit = 0;
                
                document.querySelectorAll('.row-cost-total-input').forEach(el => cost += parseFloat(el.value) || 0);
                document.querySelectorAll('.row-revenue-total-input').forEach(el => rev += parseFloat(el.value) || 0);
                document.querySelectorAll('.row-net-profit-input').forEach(el => profit += parseFloat(el.value) || 0);
                
                this.global_cost = cost;
                this.global_revenue = rev;

                const colTotals = { finance_v: 0, overdue_v: 0, mgmt_v: 0, support_v: 0, other_v: 0, poc_v: 0, imp_v: 0, tax_v: 0, cloud_tax_v: 0, total_costs: 0, extra_vals: [] };
                document.querySelectorAll('table.table-pnl-editor tbody tr[x-data]').forEach(row => {
                    try {
                        const rd = Alpine.$data(row);
                        if (!rd || typeof rd.total_costs === 'undefined') return;
                        Object.keys(colTotals).forEach(key => {
                            if (key !== 'extra_vals') colTotals[key] += parseFloat(rd[key]) || 0;
                        });
                        (rd.extra_vals || []).forEach((v, i) => {
                            colTotals.extra_vals[i] = (colTotals.extra_vals[i] || 0) + (parseFloat(v) || 0);
                        });
                    } catch(e) {}
                });
                this.col_totals = colTotals;

                // Sync standard expenses from the top grid variables
                (this.pnl_extra_costs || []).forEach(exp => {
                    if (exp.is_standard || this.standard_types.includes(exp.type)) {
                        const typeMap = {
                            'Chi phí Tài chính': { p: 'finance_p', amt: 'finance_amt', mode: '{{ $financeInputMode }}' },
                            'Lãi vay phát sinh do nợ quá hạn': { p: 'overdue_p', amt: 'overdue_amt', mode: '{{ $overdueInputMode }}' },
                            'Chi phí Quản lí, Back Office & kỹ thuật': { p: 'mgmt_p', amt: 'mgmt_amt', mode: '{{ $managementInputMode }}' },
                            '24x7 Support cost': { p: 'support_p', amt: 'support_amt', mode: '{{ $supportInputMode }}' },
                            'Other Support': { p: 'other_p', amt: 'other_amt', mode: '{{ $otherSupportInputMode }}' },
                        };
                        const mapping = typeMap[exp.type];
                        if (mapping) {
                            exp.input_mode = mapping.mode;
                            if (mapping.mode === 'percent') {
                                exp.input_value = parseFloat(this[mapping.p]) || 0;
                            } else {
                                exp.input_value = parseFloat(this[mapping.amt]) || 0;
                            }
                            // Compute calculated_amount by summing row-level values
                            const rowVarMap = {
                                'Chi phí Tài chính': 'finance_v',
                                'Lãi vay phát sinh do nợ quá hạn': 'overdue_v',
                                'Chi phí Quản lí, Back Office & kỹ thuật': 'mgmt_v',
                                '24x7 Support cost': 'support_v',
                                'Other Support': 'other_v',
                            };
                            const rowVar = rowVarMap[exp.type];
                            if (rowVar) {
                                let rowSum = 0;
                                document.querySelectorAll('tr[x-data]').forEach(row => {
                                    try {
                                        const rd = Alpine.$data(row);
                                        if (rd && typeof rd[rowVar] !== 'undefined') rowSum += rd[rowVar] || 0;
                                    } catch(e) {}
                                });
                                exp.calculated_amount = Math.round(rowSum);
                            }
                        }
                        // For POC, Implementation, Contractor Tax — sum from row values
                        if (exp.type === 'Technical support/POC' || exp.type === 'Technical support/POC 30%') {
                            let pocSum = 0;
                            document.querySelectorAll('.row-net-profit-input').forEach((el, i) => {
                                const row = el.closest('tr');
                                if (row && row.__x) {
                                    pocSum += row.__x.$data.poc_v || 0;
                                }
                            });
                            // Fallback: read from Alpine row data via DOM
                            if (pocSum === 0) {
                                document.querySelectorAll('tr[x-data]').forEach(row => {
                                    try {
                                        const rd = Alpine.$data(row);
                                        if (rd && typeof rd.poc_v !== 'undefined') pocSum += rd.poc_v || 0;
                                    } catch(e) {}
                                });
                            }
                            exp.calculated_amount = Math.round(pocSum);
                        } else if (exp.type === 'Chi phí triển khai hợp đồng') {
                            let impSum = 0;
                            document.querySelectorAll('tr[x-data]').forEach(row => {
                                try {
                                    const rd = Alpine.$data(row);
                                    if (rd && typeof rd.imp_v !== 'undefined') impSum += rd.imp_v || 0;
                                } catch(e) {}
                            });
                            exp.calculated_amount = Math.round(impSum);
                        } else if (exp.type === 'Thuế nhà thầu') {
                            let taxSum = 0;
                            document.querySelectorAll('tr[x-data]').forEach(row => {
                                try {
                                    const rd = Alpine.$data(row);
                                    if (rd && typeof rd.tax_v !== 'undefined') taxSum += rd.tax_v || 0;
                                } catch(e) {}
                            });
                            exp.calculated_amount = Math.round(taxSum);
                        } else if (exp.type === 'Thuế cloud') {
                            let cloudTaxSum = 0;
                            document.querySelectorAll('tr[x-data]').forEach(row => {
                                try {
                                    const rd = Alpine.$data(row);
                                    if (rd && typeof rd.cloud_tax_v !== 'undefined') cloudTaxSum += rd.cloud_tax_v || 0;
                                } catch(e) {}
                            });
                            exp.calculated_amount = Math.round(cloudTaxSum);
                        }
                    }
                });

                // Recalc calculated amounts for bottom list (non-standard only, standard handled above)
                (this.pnl_extra_costs || []).forEach(exp => {
                    if (exp.is_standard || this.standard_types.includes(exp.type)) return;
                    const val = parseFloat(exp.input_value) || 0;
                    if (exp.input_mode === 'percent') {
                        exp.calculated_amount = Math.round(cost * val / 100);
                    } else {
                        exp.calculated_amount = Math.round(val);
                    }
                });

                // Deduct only non-column extra costs from profit
                this.global_profit = profit - this.totalPnlExtraCosts;
                
                // Net Revenue tổng = Tổng doanh thu các dòng * (1 - chiết khấu đơn hàng)
                let netRevTotal = rev * (1 - {{ $sale->discount ?? 0 }} / 100);
                this.global_margin_p = netRevTotal > 0 ? ((this.global_profit / netRevTotal) * 100).toFixed(1) : 0;
            },

            init() {
                // Listen for row extra expense changes and sync totals
                this.$watch('extra_amts', () => {
                    this.updateGlobalTotals();
                }, { deep: true });
                
                // Listen for row updates to refresh global totals
                window.addEventListener('pnl-row-updated', () => {
                    this.updateGlobalTotals();
                });

                // Sync extra_amts on initial load after rows render
                setTimeout(() => {
                    this.syncExtraAmtsFromRows();
                    this.updateGlobalTotals();
                }, 500);

            }
        }
    }

    const FTN_SUPPLIER_IDS = @json($ftnSupplierIds);
    const PNL_SHOW_PRICELIST_ALERT = @json((bool) $isBodOrLegalOrAdmin && $checkPricelist);

    function pnlRow(data) {
        return {
            id: data.id,
            row_index: data.row_index || 0,
            product_name: data.product_name || '',            qty: data.qty,
            usd_p: data.usd_price,
            disc: data.discount_rate,
            imp_r: data.import_cost_rate,
            rate: data.exchange_rate,
            ref_rate: data.ref_rate ?? null,
            // Tỷ giá điền khác tỷ giá chuẩn của đơn (chỉ xét dòng có giá USD, vì dòng nhập tay VND không dùng tỷ giá)
            get rateMismatch() {
                return this.ref_rate !== null && !this.isManualCost
                    && Math.abs((parseFloat(this.rate) || 0) - this.ref_rate) >= 0.01;
            },
            cost_price: data.cost_price,
            cost_total: data.cost_total,
            // Giá vốn VND nhập thủ công: dùng khi dòng không có giá USD (không lấy từ bảng giá)
            manual_cp: data.cost_price || 0,
            get isManualCost() { return !(parseFloat(this.usd_p) > 0); },
            revenue_total: data.revenue_total,
            order_discount: data.order_discount || 0,
            net_revenue: 0,
            
            supplier_id: data.supplier_id || null,
            ftn_ref_price: data.ftn_ref_price ?? null,
            ftn_ref_sku: data.ftn_ref_sku || null,

            // Dòng hãng Fortinet có PriceList USD lệch / không có trong bảng giá đã upload
            get pricelistMismatch() {
                if (this.is_service || !FTN_SUPPLIER_IDS.includes(parseInt(this.supplier_id))) return false;
                if (this.ftn_ref_price === null) return true;
                return Math.abs((parseFloat(this.usd_p) || 0) - this.ftn_ref_price) >= 0.01;
            },
            get pricelistTooltip() {
                if (!this.pricelistMismatch) return '';
                return this.ftn_ref_price === null
                    ? 'Không tìm thấy mã trong bảng giá Fortinet đã upload'
                    : 'Bảng giá Fortinet: ' + this.ftn_ref_price.toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' USD (' + this.ftn_ref_sku + ')';
            },
            deal_item_type: data.deal_item_type || '',
            is_service: data.is_service || false,
            vendor_value: data.is_service ? 'service' : (data.supplier_id ? data.supplier_id.toString() : ''),
            
            finance_na: data.finance_na,
            finance_mode: data.finance_mode || 'percent',
            finance_allocated: data.finance_allocated || 0,
            overdue_na: data.overdue_na,
            overdue_mode: data.overdue_mode || 'percent',
            overdue_allocated: data.overdue_allocated || 0,
            mgmt_na: data.mgmt_na,
            mgmt_mode: data.mgmt_mode || 'percent',
            mgmt_allocated: data.mgmt_allocated || 0,
            support_na: data.support_na,
            support_mode: data.support_mode || 'percent',
            support_allocated: data.support_allocated || 0,
            other_na: data.other_na,
            other_mode: data.other_mode || 'percent',
            other_allocated: data.other_allocated || 0,
            
            oic: data.oic,
            poc: data.poc,
            poc_mode: data.poc_mode || 'fixed',
            poc_p: data.poc_p || 0,
            imp: data.imp,
            imp_mode: data.imp_mode || 'fixed',
            imp_p: data.imp_p || 0,
            tax: data.tax,
            tax_mode: data.tax_mode || 'fixed',
            tax_p: data.tax_p || 0,
            tax_allocated: data.tax_allocated || 0,
            has_tax: data.has_tax || false,
            tax_enabled: data.tax_enabled || false,
            has_cloud_tax: data.has_cloud_tax || false,
            cloud_tax_enabled: data.cloud_tax_enabled || false,
            
            extra_costs: data.extra_costs || [],
            extra_vals: [],
            extra_fixed_vals: data.extra_fixed_vals || {},
            
            $sale_editable: {{ $pnlEditable ? 'true' : 'false' }},
            
            est_usd_total: 0,
            gross_profit: 0,
            gross_p: 0,
            finance_v: 0,
            overdue_v: 0,
            mgmt_v: 0,
            support_v: 0,
            other_v: 0,
            total_costs: 0,
            poc_v: 0,
            imp_v: 0,
            tax_v: 0,
            cloud_tax_v: 0,
            net_profit: 0,
            margin_p: 0,
            net_revenue: 0,

            init() {
                // Defer first calculation to ensure all rows are in DOM
                setTimeout(() => {
                    this.calculate();
                }, 200);

                // Watch vendor_value changes
                this.$watch('vendor_value', (val) => {
                    if (val === 'service') {
                        this.is_service = true;
                        this.supplier_id = null;
                    } else if (val) {
                        this.is_service = false;
                        this.supplier_id = parseInt(val);
                    } else {
                        this.is_service = false;
                        this.supplier_id = null;
                    }
                });

                // Lắng nghe sự kiện thay đổi chi phí để cập nhật has_tax
                window.addEventListener('expense-updated', (e) => {
                    const expenses = e.detail.expenses || [];
                    const hasTaxRow = expenses.some(exp => exp.type === 'Thuế nhà thầu');
                    if (this.has_tax !== hasTaxRow) {
                        this.has_tax = hasTaxRow;
                        this.calculate();
                    }
                    const hasCloudTaxRow = expenses.some(exp => exp.type === 'Thuế cloud');
                    if (this.has_cloud_tax !== hasCloudTaxRow) {
                        this.has_cloud_tax = hasCloudTaxRow;
                        if (!hasCloudTaxRow) this.cloud_tax_enabled = false;
                        this.calculate();
                    }
                });
            },

            calculate() {
                // Determine dynamic totals for distribution from parent component
                const bases = this.getGlobalBases();
                
                // Prioritize Dynamic Totals, then Dynamic Revenue, finally initial totals if > 1000
                const totalBase = bases.totalCost > 1000 ? bases.totalCost : (bases.totalRevenue > 1000 ? bases.totalRevenue : ({{ (float) $totalCostBase }} > 1000 ? {{ (float) $totalCostBase }} : 0));
                const revenueBase = bases.totalRevenue > 1000 ? bases.totalRevenue : ({{ (float) ($sale->items->sum('total') ?: 0) }} > 1000 ? {{ (float) ($sale->items->sum('total') ?: 0) }} : 0);
                const itemCount = bases.itemCount || {{ $sale->items->count() }};

                const unformat = (val) => {
                    if (typeof val === 'number') return val;
                    if (!val) return 0;
                    return parseFloat(val.toString().replace(/,/g, '')) || 0;
                };

                function calcShareFromTotal(totalAmtRaw, rowCost, rowRev, idx) {
                    const totalAmt = unformat(totalAmtRaw);
                    if (totalAmt <= 0) return 0;
                    
                    if (itemCount <= 1) return totalAmt;
                    
                    // Distribution logic: Cost share > Revenue share > Equal share
                    if (totalBase > 1000 && rowCost > 0) {
                        return totalAmt * (rowCost / totalBase);
                    }
                    if (revenueBase > 1000 && rowRev > 0) {
                        return totalAmt * (rowRev / revenueBase);
                    }
                    return totalAmt / itemCount;
                }

                // Core Calculations
                if (this.isManualCost) {
                    // Không có giá USD -> giữ / dùng giá vốn VND nhập tay
                    this.est_usd_total = 0;
                    this.cost_price = Math.round(unformat(this.manual_cp));
                } else {
                    this.est_usd_total = Math.round(this.usd_p * (1 - this.disc / 100) * (1 + this.imp_r / 100) * 100) / 100;
                    this.cost_price = Math.round(this.est_usd_total * this.rate);
                }
                this.cost_total = Math.round(this.cost_price * this.qty);
                
                // Doanh thu thuần của dòng = Doanh thu dòng * (1 - chiết khấu tổng đơn)
                this.net_revenue = this.revenue_total * (1 - this.order_discount / 100);
                
                this.gross_profit = this.net_revenue - this.cost_total;
                this.gross_p = this.net_revenue > 0 ? ((this.gross_profit / this.net_revenue) * 100).toFixed(1) : 0;

                this.finance_v = this.finance_na ? 0 : (this.finance_mode === 'fixed' ? Math.round(calcShareFromTotal(this.finance_amt, this.cost_total, this.revenue_total, this.row_index)) : Math.round(this.cost_total * (this.finance_p / 100)));
                this.overdue_v = this.overdue_na ? 0 : (this.overdue_mode === 'fixed' ? Math.round(unformat(this.oic)) : Math.round(this.cost_total * (this.overdue_p / 100)));
                this.mgmt_v = this.mgmt_na ? 0 : (this.mgmt_mode === 'fixed' ? Math.round(calcShareFromTotal(this.mgmt_amt, this.cost_total, this.revenue_total, this.row_index)) : Math.round(this.cost_total * (this.mgmt_p / 100)));
                this.support_v = this.support_na ? 0 : (this.support_mode === 'fixed' ? Math.round(calcShareFromTotal(this.support_amt, this.cost_total, this.revenue_total, this.row_index)) : Math.round(this.cost_total * (this.support_p / 100)));
                this.other_v = this.other_na ? 0 : (this.other_mode === 'fixed' ? Math.round(calcShareFromTotal(this.other_amt, this.cost_total, this.revenue_total, this.row_index)) : Math.round(this.cost_total * (this.other_p / 100)));

                if (this.poc_mode === 'percent') {
                   this.poc_v = Math.round(this.cost_total * ((parseFloat(this.poc_p) || 0) / 100));
                } else {
                    this.poc_v = Math.round(unformat(this.poc));
                }

                if (this.imp_mode === 'percent') {
                   this.imp_v = Math.round(this.cost_total * ((parseFloat(this.imp_p) || 0) / 100));
                } else {
                    this.imp_v = Math.round(unformat(this.imp));
                }

                // Thuế nhà thầu: Formula = Cost / (1 - 10%) * 10% (only if enabled)
                this.tax_v = this.tax_enabled ? Math.round(this.cost_total / 0.9 * 0.1) : 0;

                // Thuế cloud: Formula = Cost / (1 - 5% - 10%) * 5% (only if enabled)
                this.cloud_tax_v = this.cloud_tax_enabled ? Math.round(this.cost_total / 0.85 * 0.05) : 0;
                
                let extraSum = 0;
                this.extra_vals = [];
                
                this.extra_costs.forEach((ec) => {
                    let v = 0;
                    const currentMode = this.getExtraMode(ec.id);
                    
                    if (currentMode === 'percent') {
                        // For percent, find the header input or use ec.val
                        const expenseInput = document.querySelector(`.extra-expense-input[data-expense-id="${ec.id}"][data-mode="percent"]`);
                        const ecVal = expenseInput ? unformat(expenseInput.value) : (parseFloat(ec.val) || 0);
                        v = Math.round(this.cost_total * (ecVal / 100));
                    } else {
                        // For fixed, use per-item value directly (no distribution)
                        v = Math.round(unformat(this.extra_fixed_vals[ec.id] || 0));
                    }
                    this.extra_vals.push(v);
                    extraSum += v;
                });
                
                this.total_costs = Math.round((!this.finance_na ? this.finance_v : 0) + (!this.overdue_na ? this.overdue_v : 0) + (!this.mgmt_na ? this.mgmt_v : 0) + (!this.support_na ? this.support_v : 0) + (!this.other_na ? this.other_v : 0) + this.tax_v + this.cloud_tax_v + this.poc_v + this.imp_v + extraSum);
                this.net_profit = this.gross_profit - this.total_costs;
                this.margin_p = this.net_revenue > 0 ? ((this.net_profit / this.net_revenue) * 100).toFixed(1) : 0;
                
                // Notify parent about update
                this.$nextTick(() => {
                    window.dispatchEvent(new CustomEvent('pnl-row-updated'));
                });
            },

            syncDealTypeDiscount(type) {
                this.deal_item_type = type;
                const stdDiscounts = {
                    'license_newbuy': 30,
                    'license_renewal_ontime': 45,
                    'license_renewal_overdue': 30,
                    'coterm_invalid_sku': 45,
                    'coterm_overdue': 30,
                    'trade_up_correct': 50,
                    'trade_up_incorrect': 50
                };
                if (stdDiscounts[type] !== undefined && (!this.disc || parseFloat(this.disc) === 0)) {
                    this.disc = stdDiscounts[type];
                    this.calculate();
                }
            },

            formatNumber(n, decimals = 0) {
                return new Intl.NumberFormat('en-US', {
                    minimumFractionDigits: decimals,
                    maximumFractionDigits: decimals
                }).format(n);
            },

            cleanMoneyString(val) {
                return cleanMoneyString(val);
            }
        }
    }

    function cleanMoneyString(val) {
        if (val === null || val === undefined || val === '') return '0';
        return val.toString().replace(/,/g, '');
    }

    function formatExpenseMoneyValue(rawValue) {
        if (!rawValue && rawValue !== 0) return '';
        // Remove only commas (thousands separator)
        const clean = rawValue.toString().replace(/,/g, '');
        const numeric = parseFloat(clean);
        if (isNaN(numeric)) return '';
        return new Intl.NumberFormat('en-US', { 
            maximumFractionDigits: 2 
        }).format(numeric);
    }

    function initExtraExpenseMoneyInputs() {
        const inputs = document.querySelectorAll('.extra-expense-money');
        inputs.forEach((input) => {
            if (input.dataset.moneyBound === '1') return;
            input.value = formatExpenseMoneyValue(input.value);
            input.addEventListener('focus', function() { 
                // When focusing, show raw number with dot decimal
                this.value = (this.value || '').toString().replace(/,/g, ''); 
            });
            input.addEventListener('blur', function() { this.value = formatExpenseMoneyValue(this.value); });
            input.dataset.moneyBound = '1';
        });
    }

    function getAlpineData(el) {
        if (typeof Alpine !== 'undefined' && Alpine.$data) {
            return Alpine.$data(el);
        }
        return el.__x ? el.__x.$data : null;
    }

    function preparePnlJsonData(form) {
        // 1. Gom items
        const items = [];
        form.querySelectorAll('tr[x-data]').forEach(row => {
            try {
                const rowData = getAlpineData(row);
                if (rowData && typeof rowData.qty !== 'undefined' && typeof rowData.usd_p !== 'undefined') {
                    const extra_expenses_data = {};
                    if (rowData.extra_costs && Array.isArray(rowData.extra_costs)) {
                        rowData.extra_costs.forEach(ec => {
                            const editorEl = form.closest('[x-data^="pnlEditor"]') || document.querySelector('[x-data^="pnlEditor"]');
                            const editorData = editorEl ? getAlpineData(editorEl) : null;
                            const currentMode = editorData ? editorData.getExtraMode(ec.id) : 'fixed';
                            if (currentMode === 'percent') {
                                const expenseInput = form.querySelector(`.extra-expense-input[data-expense-id="${ec.id}"][data-mode="percent"]`);
                                const ecVal = expenseInput ? parseFloat(expenseInput.value.toString().replace(/,/g, '')) || 0 : (parseFloat(ec.val) || 0);
                                extra_expenses_data[ec.id] = ecVal;
                            } else {
                                extra_expenses_data[ec.id] = parseFloat(rowData.extra_fixed_vals[ec.id]) || 0;
                            }
                        });
                    }

                    items.push({
                        id: rowData.id,
                        product_id: rowData.product_id,
                        supplier_id: rowData.supplier_id,
                        deal_item_type: rowData.deal_item_type || null,
                        product_name: rowData.product_name,                        is_service: rowData.is_service ? 1 : 0,
                        finance_na: rowData.finance_na ? 1 : 0,
                        overdue_na: rowData.overdue_na ? 1 : 0,
                        management_na: rowData.mgmt_na ? 1 : 0,
                        support_na: rowData.support_na ? 1 : 0,
                        other_na: rowData.other_na ? 1 : 0,
                        cost_price: rowData.cost_price,
                        cost_total: rowData.cost_total,
                        total: rowData.revenue_total,
                        estimated_cost_usd: rowData.est_usd_total,
                        usd_price: rowData.usd_p,
                        discount_rate: rowData.disc,
                        import_cost_rate: rowData.imp_r,
                        exchange_rate: rowData.rate,
                        finance_cost_percent: rowData.finance_p,
                        overdue_interest_percent: rowData.overdue_p,
                        overdue_interest_cost: rowData.oic,
                        management_cost_percent: rowData.mgmt_p,
                        support_247_cost_percent: rowData.support_p,
                        other_support_cost: rowData.other_p,
                        technical_poc_percent: rowData.poc_mode === 'percent' ? rowData.poc_p : null,
                        technical_poc_cost: rowData.poc_v,
                        implementation_cost_percent: rowData.imp_mode === 'percent' ? rowData.imp_p : null,
                        implementation_cost: rowData.imp_v,
                        contractor_tax_enabled: rowData.tax_enabled ? 1 : 0,
                        contractor_tax: rowData.tax_v,
                        cloud_tax_enabled: rowData.cloud_tax_enabled ? 1 : 0,
                        cloud_tax: rowData.cloud_tax_v,
                        extra_expenses_data: extra_expenses_data
                    });
                }
            } catch(e) {
                console.error("Error serializing row:", e);
            }
        });

        // 2. Gom expenses (chỉ lấy trong form hiện tại và có id hợp lệ)
        const expenses = {};
        form.querySelectorAll('[name^="expenses["]').forEach(input => {
            const match = input.name.match(/^expenses\[([^\]]+)\]\[([^\]]+)\]/);
            if (match) {
                const idx = match[1];
                const key = match[2];
                if (!expenses[idx]) {
                    expenses[idx] = {};
                }
                let val = input.value;
                if (input.classList.contains('extra-expense-money')) {
                    val = (val ?? '').toString().replace(/,/g, '');
                }
                expenses[idx][key] = val;
            }
        });

        // 3. Gom new_expenses & pnl_extra_expenses
        const new_expenses = [];
        const pnl_extra_expenses = [];
        const editorEl = form.closest('[x-data^="pnlEditor"]') || document.querySelector('[x-data^="pnlEditor"]');
        if (editorEl) {
            try {
                const editorData = getAlpineData(editorEl);
                if (editorData && editorData.pnl_extra_costs) {
                    editorData.pnl_extra_costs.forEach((exp) => {
                        const rawVal = (exp.input_value !== null && exp.input_value !== undefined) ? exp.input_value.toString().replace(/,/g, '') : '0';
                        const numVal = parseFloat(rawVal) || 0;
                        const calcAmt = (exp.calculated_amount !== null && exp.calculated_amount !== undefined) ? (parseFloat(exp.calculated_amount.toString().replace(/,/g, '')) || 0) : 0;
                        
                        const expData = {
                            id: exp.id || null,
                            type: exp.type || '',
                            input_mode: exp.input_mode || 'fixed',
                            percent_value: exp.input_mode === 'percent' ? numVal : 0,
                            amount: exp.input_mode === 'fixed' ? numVal : calcAmt,
                            description: exp.description || ''
                        };
                        
                        if (exp.is_new) {
                            if (expData.type.trim() !== '') {
                                new_expenses.push(expData);
                            }
                        } else if (exp.id) {
                            pnl_extra_expenses.push(expData);
                        }
                    });
                }
            } catch(e) {
                console.error("Error serializing extra costs:", e);
            }
        }

        // Set JSON strings to hidden inputs
        setOrHiddenInput(form, 'items_json', JSON.stringify(items));
        setOrHiddenInput(form, 'expenses_json', JSON.stringify(Object.values(expenses).filter(e => e.id)));
        setOrHiddenInput(form, 'new_expenses_json', JSON.stringify(new_expenses));
        setOrHiddenInput(form, 'pnl_extra_expenses_json', JSON.stringify(pnl_extra_expenses));

        // Disable all old inputs in form to avoid max_input_vars
        form.querySelectorAll('[name^="items["], [name^="expenses["], [name^="new_expenses["], [name^="pnl_extra_expenses["]').forEach(input => {
            input.disabled = true;
        });
    }

    function setOrHiddenInput(form, name, value) {
        let input = form.querySelector(`input[name="${name}"]`);
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            form.appendChild(input);
        }
        input.value = value;
    }

    function submitPnlFormAction(url, message) {
        // Kiểm tra xem đã chọn điều khoản thanh toán chưa
        const paymentTermType = '{{ $sale->payment_term_type }}';
        if (!paymentTermType) {
            Swal.fire({
                icon: 'warning',
                title: 'Chưa cấu hình điều khoản thanh toán',
                text: 'Vui lòng thiết lập và chọn mẫu điều khoản thanh toán cho đơn hàng trước khi gửi duyệt P&L.',
                confirmButtonColor: '#3085d6',
                confirmButtonText: 'Đồng ý'
            });
            return;
        }

        // Kiểm tra xem tất cả các sản phẩm trong P&L đã chọn Vendor chưa
        let missingVendor = false;
        document.querySelectorAll('tr[x-data]').forEach(row => {
            const rd = getAlpineData(row);
            if (rd && typeof rd.vendor_value !== 'undefined' && !rd.vendor_value) {
                missingVendor = true;
            }
        });
        if (missingVendor) {
            Swal.fire({
                icon: 'warning',
                title: 'Chưa chọn Hãng (Vendor)',
                text: 'Vui lòng chọn Hãng (Vendor) cho tất cả các sản phẩm trong bảng P&L trước khi gửi duyệt.',
                confirmButtonColor: '#3085d6',
                confirmButtonText: 'Đóng'
            });
            return;
        }

        // Kiểm tra xem tất cả các sản phẩm trong P&L đã chọn Phân loại SP (PLSP) chưa
        let missingDealItemType = false;
        document.querySelectorAll('tr[x-data]').forEach(row => {
            const rd = getAlpineData(row);
            if (rd && typeof rd.deal_item_type !== 'undefined' && !rd.deal_item_type && !rd.is_service) {
                missingDealItemType = true;
            }
        });
        if (missingDealItemType) {
            Swal.fire({
                icon: 'warning',
                title: 'Chưa chọn Phân loại SP',
                text: 'Vui lòng chọn Phân loại sản phẩm (PLSP) cho tất cả các sản phẩm trong bảng P&L trước khi gửi duyệt.',
                confirmButtonColor: '#3085d6',
                confirmButtonText: 'Đóng'
            });
            return;
        }

        // Kiểm tra xem tổng tỷ lệ các đợt có bằng 100% không
        const milestones = {!! json_encode($sale->payment_terms ?? []) !!};
        let percentSum = 0;
        if (milestones && milestones.length > 0) {
            milestones.forEach(ms => {
                percentSum += parseFloat(ms.percentage || ms.percent || 0);
            });
        }
        if (milestones.length === 0 || Math.abs(percentSum - 100) > 0.01) {
            Swal.fire({
                icon: 'warning',
                title: 'Tỷ lệ thanh toán không hợp lệ',
                text: `Tổng tỷ lệ phần trăm các đợt thanh toán phải bằng chính xác 100% (Hiện tại: ${percentSum.toFixed(1)}%). Vui lòng cấu hình lại trước khi gửi duyệt P&L.`,
                confirmButtonColor: '#3085d6',
                confirmButtonText: 'Đóng'
            });
            return;
        }

        const hasGuarantee = document.getElementById('pnl_has_bank_guarantee')?.checked;
        const guaranteeBadge = hasGuarantee 
            ? '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[11px] font-bold bg-amber-100 text-amber-900 border border-amber-300 ml-1.5"><i class="fas fa-shield-alt text-amber-600"></i> Có bảo lãnh Bank Guarantee</span>'
            : '';
        const ptText = '{{ $sale->payment_term_summary }}';

        const isResubmitting = {{ in_array($sale->pl_status, ['rejected', 'need_revision']) ? 'true' : 'false' }};
        const replyLabel = isResubmitting
            ? 'Phản hồi ghi chú của người duyệt (đã chỉnh / giải thích lý do):'
            : 'Ghi chú gửi người duyệt (tùy chọn):';
        const replyPlaceholder = isResubmitting
            ? 'VD: Đã cập nhật lại giá vốn theo yêu cầu / Giữ nguyên vì...'
            : 'Nhập ghi chú cho Legal / BOD nếu có...';

        Swal.fire({
            title: 'Xác nhận gửi duyệt P&L?',
            html: `<div class="text-left text-sm space-y-2.5">
                     <p>${message}</p>
                     <div class="p-2.5 rounded-lg bg-indigo-50 border border-indigo-200 text-xs text-indigo-950 flex flex-col gap-1">
                       <div><strong><i class="fas fa-file-invoice-dollar text-indigo-600 mr-1"></i> Điều khoản thanh toán:</strong> ${ptText} ${guaranteeBadge}</div>
                     </div>
                     <div>
                       <label for="pnl_submit_comment" class="block text-xs font-semibold text-gray-700 mb-1">${replyLabel}</label>
                       <textarea id="pnl_submit_comment" rows="3" maxlength="500"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-400"
                           placeholder="${replyPlaceholder}"></textarea>
                     </div>
                   </div>`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#aaa',
            confirmButtonText: 'Đồng ý',
            cancelButtonText: 'Hủy',
            reverseButtons: true,
            preConfirm: () => {
                const el = document.getElementById('pnl_submit_comment');
                return el ? el.value.trim() : '';
            }
        }).then((result) => {
            if (result.isConfirmed) {
                const pnlForm = document.getElementById('pnlForm');
                if (pnlForm) {
                    setOrHiddenInput(pnlForm, 'comment', result.value || '');
                    // Unformat money values before submit
                    document.querySelectorAll('.extra-expense-money').forEach((input) => {
                        input.value = (input.value || '').toString().replace(/,/g, '');
                    });
                    
                    // Thêm flag để backend biết cần gửi duyệt sau khi lưu
                    let flag = pnlForm.querySelector('input[name="_submit_for_approval"]');
                    if (!flag) {
                        flag = document.createElement('input');
                        flag.type = 'hidden';
                        flag.name = '_submit_for_approval';
                        pnlForm.appendChild(flag);
                    }
                    flag.value = '1';

                    // Đóng gói dữ liệu JSON và disable input con
                    preparePnlJsonData(pnlForm);
                    
                    pnlForm.submit();
                }
            }
        });
    }

    function applyGlobalVendorPnL() {
        const globalVal = document.getElementById('pnl_global_vendor')?.value;
        if (!globalVal) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Chưa chọn Hãng',
                    text: 'Vui lòng chọn Hãng (Vendor) trước khi nhấn áp dụng.',
                    confirmButtonColor: '#3085d6',
                    confirmButtonText: 'Đóng'
                });
            } else {
                alert('Vui lòng chọn Hãng (Vendor) trước khi nhấn áp dụng.');
            }
            return;
        }

        let count = 0;
        document.querySelectorAll('tr[x-data]').forEach(row => {
            try {
                const rd = getAlpineData(row);
                if (rd && typeof rd.vendor_value !== 'undefined') {
                    rd.vendor_value = globalVal;
                    if (globalVal === 'service') {
                        rd.is_service = true;
                        rd.supplier_id = null;
                    } else {
                        rd.is_service = false;
                        rd.supplier_id = parseInt(globalVal);
                    }
                    count++;
                }
            } catch (e) {
                console.error(e);
            }
        });

        // Update DOM select elements directly
        document.querySelectorAll('table.table-pnl-editor select[x-model="vendor_value"]').forEach(sel => {
            sel.value = globalVal;
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        });

        const vendorSelect = document.getElementById('pnl_global_vendor');
        const vendorName = vendorSelect ? vendorSelect.options[vendorSelect.selectedIndex].text : '';
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'success',
                title: 'Đã áp dụng thành công',
                text: `Đã áp dụng hãng "${vendorName}" cho ${count} sản phẩm trong bảng P&L.`,
                timer: 2000,
                showConfirmButton: false
            });
        }
    }

    function applyGlobalExchangeRatePnL() {
        const rateInput = document.getElementById('pnl_global_exchange_rate');
        const rateVal = parseFloat(rateInput?.value);
        if (!rateVal || rateVal <= 0) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Chưa nhập tỷ giá',
                    text: 'Vui lòng nhập tỷ giá hợp lệ trước khi nhấn đồng bộ.',
                    confirmButtonColor: '#3085d6',
                    confirmButtonText: 'Đóng'
                });
            } else {
                alert('Vui lòng nhập tỷ giá hợp lệ trước khi nhấn đồng bộ.');
            }
            return;
        }

        let count = 0;
        document.querySelectorAll('tr[x-data]').forEach(row => {
            try {
                const rd = getAlpineData(row);
                if (rd && typeof rd.rate !== 'undefined') {
                    rd.rate = rateVal;
                    if (typeof rd.calculate === 'function') {
                        rd.calculate();
                    }
                    count++;
                }
            } catch (e) {
                console.error(e);
            }
        });

        window.dispatchEvent(new CustomEvent('sync-rate', { detail: rateVal }));

        document.querySelectorAll('table.table-pnl-editor input[x-model="rate"]').forEach(input => {
            input.value = rateVal;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });

        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'success',
                title: 'Đã đồng bộ tỷ giá',
                text: `Đã áp dụng tỷ giá ${rateVal.toLocaleString()} cho ${count} sản phẩm trong bảng P&L. Bạn vẫn có thể tùy chỉnh lại từng dòng nếu cần.`,
                timer: 2200,
                showConfirmButton: false
            });
        }
    }

    function applyGlobalItemTypePnL() {
        const itemTypeSelect = document.getElementById('pnl_global_item_type');
        const selectedType = itemTypeSelect?.value;
        if (!selectedType) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Chưa chọn phân loại SP',
                    text: 'Vui lòng chọn phân loại sản phẩm trước khi nhấn áp dụng.',
                    confirmButtonColor: '#3085d6',
                    confirmButtonText: 'Đóng'
                });
            } else {
                alert('Vui lòng chọn phân loại sản phẩm trước khi nhấn áp dụng.');
            }
            return;
        }

        let count = 0;
        document.querySelectorAll('tr[x-data]').forEach(row => {
            try {
                const rd = getAlpineData(row);
                if (rd && typeof rd.deal_item_type !== 'undefined') {
                    rd.deal_item_type = selectedType;
                    if (typeof rd.syncDealTypeDiscount === 'function') {
                        rd.syncDealTypeDiscount(selectedType);
                    }
                    count++;
                }
            } catch (e) {
                console.error(e);
            }
        });

        // Update DOM select elements directly
        document.querySelectorAll('table.table-pnl-editor select.deal-item-type-select').forEach(sel => {
            sel.value = selectedType;
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        });

        const typeName = itemTypeSelect ? itemTypeSelect.options[itemTypeSelect.selectedIndex].text : '';
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'success',
                title: 'Đã áp dụng phân loại SP',
                text: `Đã áp dụng phân loại "${typeName}" cho ${count} sản phẩm trong bảng P&L.`,
                timer: 2200,
                showConfirmButton: false
            });
        }
    }

    document.addEventListener('DOMContentLoaded', () => { 
        initExtraExpenseMoneyInputs(); 
        const pnlForm = document.getElementById('pnlForm');
        if (pnlForm) {
            pnlForm.addEventListener('submit', function(e) {
                let missingVendor = false;
                document.querySelectorAll('tr[x-data]').forEach(row => {
                    const rd = getAlpineData(row);
                    if (rd && typeof rd.vendor_value !== 'undefined' && !rd.vendor_value) {
                        missingVendor = true;
                    }
                });
                if (missingVendor) {
                    e.preventDefault();
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Chưa chọn Hãng (Vendor)',
                            text: 'Vui lòng chọn Hãng (Vendor) cho tất cả các sản phẩm trong bảng P&L.',
                            confirmButtonColor: '#3085d6',
                            confirmButtonText: 'Đóng'
                        });
                    } else {
                        alert('Vui lòng chọn Hãng (Vendor) cho tất cả các sản phẩm trong bảng P&L.');
                    }
                    return false;
                }

                let missingDealItemType = false;
                document.querySelectorAll('tr[x-data]').forEach(row => {
                    const rd = getAlpineData(row);
                    if (rd && typeof rd.deal_item_type !== 'undefined' && !rd.deal_item_type && !rd.is_service) {
                        missingDealItemType = true;
                    }
                });
                if (missingDealItemType) {
                    e.preventDefault();
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Chưa chọn Phân loại SP',
                            text: 'Vui lòng chọn Phân loại sản phẩm (PLSP) cho tất cả các sản phẩm trong bảng P&L.',
                            confirmButtonColor: '#3085d6',
                            confirmButtonText: 'Đóng'
                        });
                    } else {
                        alert('Vui lòng chọn Phân loại sản phẩm (PLSP) cho tất cả các sản phẩm trong bảng P&L.');
                    }
                    return false;
                }

                document.querySelectorAll('.extra-expense-money').forEach((input) => {
                    input.value = (input.value || '').toString().replace(/,/g, '');
                });
                
                // Đóng gói dữ liệu JSON và disable input con
                preparePnlJsonData(this);
            });
        }
    });
</script>

<div x-data="pnlEditor()" class="bg-white rounded-lg shadow overflow-hidden border border-gray-200">
    <div class="p-4 bg-gray-50 border-b border-gray-200 flex justify-between items-center">
        <h3 class="text-lg font-bold text-gray-800">
            <i class="fas fa-chart-line mr-2 text-cyan-600"></i>
            BẢNG PHÂN TÍCH HIỆU QUẢ KINH DOANH (P&L - Profit and Loss Statement)
        </h3>
        <div class="flex items-center space-x-2">
            <form action="{{ route('sales.pnl-export', $sale) }}" method="POST" id="pnlExcelExportForm" class="inline" onsubmit="return preparePnlExcelExport(this)">
                @csrf
                <input type="hidden" name="payload">
                <button type="submit" class="inline-flex items-center px-3 py-1 text-xs font-semibold text-white bg-green-600 hover:bg-green-700 rounded-full" title="Tải bảng P&L đang hiển thị ra file Excel">
                    <i class="fas fa-file-excel mr-1.5"></i>Tải P&L (Excel)
                </button>
            </form>
            <script>
                // Đọc bảng P&L đúng như đang hiển thị (giá trị ô nhập, ô chọn), ghi lại ô gộp (colspan / rowspan) để server dựng file Excel
                function preparePnlExcelExport(form) {
                    const table = document.querySelector('#pnlForm table.table-pnl-editor');
                    if (!table) { alert('Không tìm thấy bảng P&L.'); return false; }
                    const isShown = (el) => getComputedStyle(el).display !== 'none';
                    // Tiêu đề cột: giữ tên cột lẫn giá trị ô nhập trong đó (VD "Chi phí Tài chính" + "1%"), bỏ ô chọn chế độ
                    const headerText = (node) => Array.from(node.childNodes).map((n) => {
                        if (n.nodeType === Node.TEXT_NODE) return n.textContent.replace(/\s+/g, ' ');
                        if (n.nodeType !== Node.ELEMENT_NODE || n.tagName === 'SELECT' || n.type === 'hidden' || !isShown(n)) return '';
                        if (n.tagName === 'BR') return '\n';
                        if (n.tagName === 'INPUT') return n.value;
                        return getComputedStyle(n).display.startsWith('inline') ? headerText(n) : '\n' + headerText(n) + '\n';
                    }).join('');
                    const cellText = (cell) => {
                        if (cell.closest('thead')) {
                            return headerText(cell).split('\n').map(line => line.replace(/\s+/g, ' ').replace(/\s+%$/, '%').trim()).filter(Boolean).join('\n');
                        }
                        const fields = Array.from(cell.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), select, textarea'))
                            .filter(el => el.offsetParent !== null);
                        if (fields.length) {
                            return fields.map(el => el.tagName === 'SELECT' ? (el.value ? el.options[el.selectedIndex].text.trim() : '') : el.value).filter(v => v !== '').join(' ');
                        }
                        return (cell.innerText || '').replace(/\s*\n\s*/g, '\n').trim();
                    };
                    const rows = [], merges = [], taken = [];
                    let headerRows = 0;
                    // Dòng / cột đang ẩn (VD "Chi phí bổ sung P&L" khi không có) không xuất ra, nếu không các cột sau bị lệch.
                    // Số dòng lấy theo thứ tự dòng, không theo rows.length vì ô gộp dọc đã tạo sẵn dòng bên dưới
                    Array.from(table.rows).filter(isShown).forEach((tr, r) => {
                        rows[r] = rows[r] || [];
                        taken[r] = taken[r] || [];
                        if (tr.parentElement.tagName === 'THEAD') headerRows = r + 1;
                        let c = 0;
                        Array.from(tr.cells).filter(isShown).forEach((td) => {
                            while (taken[r][c]) c++;
                            const cs = Math.max(1, td.colSpan || 1), rs = Math.max(1, td.rowSpan || 1);
                            rows[r][c] = cellText(td);
                            for (let i = 0; i < rs; i++) {
                                taken[r + i] = taken[r + i] || [];
                                rows[r + i] = rows[r + i] || [];
                                for (let j = 0; j < cs; j++) taken[r + i][c + j] = true;
                            }
                            if (cs > 1 || rs > 1) merges.push([r, c, r + rs - 1, c + cs - 1]);
                            c += cs;
                        });
                    });
                    const width = Math.max(...rows.map(row => row.length));
                    form.payload.value = JSON.stringify({
                        rows: rows.map(row => Array.from({ length: width }, (_, i) => row[i] ?? '')),
                        merges,
                        header_rows: headerRows,
                    });
                    return true;
                }
            </script>
            <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $sale->pl_status_color }}">
                {{ $sale->pl_status_label }}
            </span>
            
            @if($sale->pl_status === 'approved')
                <div class="text-xs text-gray-500 italic">
                    Được duyệt bởi {{ $sale->plApprover->name ?? 'Hệ thống' }} lúc {{ $sale->pl_approved_at?->format('d/m/Y H:i') ?? '-' }}
                </div>
            @endif
        </div>
    </div>

    @if($itemsPricelistMismatch->isNotEmpty() && $isBodOrLegalOrAdmin)
        <div class="m-4 rounded-xl border-2 border-red-400 bg-red-50 p-4 text-red-900 shadow-sm">
            <div class="flex items-start gap-3">
                <div class="rounded-xl bg-red-200 p-2 text-red-800">
                    <i class="fas fa-tags text-xl"></i>
                </div>
                <div class="flex-1">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <h4 class="font-bold text-red-950 text-sm">CẢNH BÁO CHO BOD / LEGAL TEAM: PRICELIST FORTINET KHÔNG KHỚP BẢNG GIÁ ĐÃ UPLOAD</h4>
                        <span class="w-full text-[11px] text-red-700">Đối chiếu theo bảng giá có hiệu lực tại thời điểm gửi duyệt P&L ({{ $priceListAsOf->format('d/m/Y H:i') }})</span>
                        <span class="rounded-full bg-red-200 border border-red-300 px-2.5 py-0.5 text-xs font-bold text-red-900">{{ $itemsPricelistMismatch->count() }} sản phẩm</span>
                    </div>
                    <ul class="mt-2 space-y-1 text-xs">
                        @foreach($itemsPricelistMismatch as $mm)
                            <li>
                                <span class="font-mono font-bold">{{ $mm['code'] }}</span>:
                                P&L {{ number_format($mm['usd'], 2) }} USD
                                @if($mm['ref'])
                                    ≠ bảng giá {{ number_format($mm['ref']['price'], 2) }} USD
                                    <span class="text-red-700/70">({{ $mm['ref']['sku'] }})</span>
                                @else
                                    — <span class="italic">không tìm thấy mã trong bảng giá Fortinet</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    @if($itemsWithIrregularDiscount->isNotEmpty() && $isBodOrLegalOrAdmin)
        <div class="m-4 rounded-xl border-2 border-amber-400 bg-amber-50 p-4 text-amber-900 shadow-sm">
            <div class="flex items-start gap-3">
                <div class="rounded-xl bg-amber-200 p-2 text-amber-800">
                    <i class="fas fa-exclamation-triangle text-xl"></i>
                </div>
                <div class="flex-1">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <h4 class="font-bold text-amber-950 text-sm flex items-center gap-2">
                            <span>CẢNH BÁO CHO BOD / LEGAL TEAM / QUẢN TRỊ VIÊN: MỨC DISCOUNT SẢN PHẨM KHÁC CHUẨN</span>
                        </h4>
                        <span class="rounded-full bg-amber-200 border border-amber-300 px-2.5 py-0.5 text-xs font-bold text-amber-900">
                            {{ $itemsWithIrregularDiscount->count() }} sản phẩm
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-amber-800">
                        Các sản phẩm sau đây có mức discount thực tế khác so với mức discount tiêu chuẩn theo phân loại tương ứng:
                    </p>
                    <div class="mt-2 grid grid-cols-1 md:grid-cols-2 gap-2 text-xs">
                        @foreach($itemsWithIrregularDiscount as $dItem)
                            <div class="flex items-center justify-between bg-white/90 border border-amber-200 rounded-lg px-3 py-1.5 shadow-xs">
                                <div class="flex items-center gap-2 truncate">
                                    <span class="font-bold text-gray-900">{{ $dItem['code'] }}</span>
                                    <span class="text-gray-500 truncate text-[11px]">({{ $dItem['name'] }})</span>
                                    <span class="text-[10px] px-1.5 py-0.2 rounded bg-indigo-50 text-indigo-700 border border-indigo-200">{{ $dItem['type_name'] }}</span>
                                </div>
                                <div class="whitespace-nowrap ml-2">
                                    <span class="text-rose-700 font-bold bg-rose-50 px-2 py-0.5 rounded border border-rose-200">{{ $dItem['rate'] }}%</span>
                                    <span class="text-gray-400 text-[10px] ml-1">(chuẩn: {{ $dItem['expected'] }})</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-3 text-xs font-medium text-emerald-800 flex items-center gap-2 bg-emerald-50 border border-emerald-200 rounded-lg p-2.5">
                        <i class="fas fa-check-circle text-emerald-600 text-sm"></i>
                        <span>
                            <strong>Quyền duyệt vẫn được mở:</strong> Nếu BOD / Legal Team chấp thuận mức discount này từ hãng, quý vị vẫn có thể nhấn nút <strong>"Duyệt P&L"</strong> bên dưới mà không bị hệ thống chặn.
                        </span>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($itemsBelowMinPrice->isNotEmpty())
        <div class="m-4 rounded-xl border-2 border-rose-400 bg-rose-50 p-4 text-rose-950 shadow-sm">
            <div class="flex items-start gap-3">
                <div class="rounded-xl bg-rose-200 p-2 text-rose-800 flex-shrink-0">
                    <i class="fas fa-tags text-xl"></i>
                </div>
                <div class="flex-1">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <h4 class="font-bold text-rose-950 text-sm flex items-center gap-2">
                            <span>CẢNH BÁO CHO SALES & CẤP DUYỆT: ĐƠN GIÁ BÁN SẢN PHẨM RUNRATE THẤP HƠN GIÁ MIN QUY ĐỊNH</span>
                        </h4>
                        <span class="rounded-full bg-rose-200 border border-rose-300 px-2.5 py-0.5 text-xs font-bold text-rose-900">
                            {{ $itemsBelowMinPrice->count() }} sản phẩm
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-rose-900 leading-relaxed">
                        Các sản phẩm thuộc phân loại <strong>Runrate - Không yêu cầu CQ</strong> sau đây có đơn giá bán thực tế thấp hơn mức giá Min quy định trong danh mục sản phẩm:
                    </p>
                    <div class="mt-2 grid grid-cols-1 md:grid-cols-2 gap-2 text-xs">
                        @foreach($itemsBelowMinPrice as $mItem)
                            <div class="flex items-center justify-between bg-white/90 border border-rose-200 rounded-lg px-3 py-1.5 shadow-xs">
                                <div class="flex items-center gap-2 truncate">
                                    <span class="font-bold text-gray-900">{{ $mItem['code'] }}</span>
                                    <span class="text-gray-500 truncate text-[11px]">({{ $mItem['name'] }})</span>
                                </div>
                                <div class="whitespace-nowrap ml-2">
                                    <span class="text-rose-700 font-bold bg-rose-50 px-2 py-0.5 rounded border border-rose-200">{{ number_format($mItem['selling_price']) }} đ</span>
                                    <span class="text-gray-500 text-[10px] ml-1">(Giá Min: {{ number_format($mItem['min_price_original']) }} {{ $mItem['currency'] }})</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-3 text-xs font-medium text-emerald-900 flex items-center gap-2 bg-emerald-50 border border-emerald-300 rounded-lg p-2.5">
                        <i class="fas fa-check-circle text-emerald-600 text-sm flex-shrink-0"></i>
                        <span>
                            <strong>Quyền gửi và duyệt vẫn được mở:</strong> Sales vẫn có thể gửi duyệt P&L (nếu đã được BOD đồng ý mức giá riêng), và BOD / Legal Team vẫn có toàn quyền phê duyệt P&L này.
                        </span>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($hasLowMarginWarning && $isBodOrLegalOrAdmin)
        <div class="m-4 rounded-xl border-2 border-rose-400 bg-rose-50 p-4 text-rose-950 shadow-sm">
            <div class="flex items-start gap-3">
                <div class="rounded-xl bg-rose-200 p-2 text-rose-800 flex-shrink-0">
                    <i class="fas fa-exclamation-triangle text-xl"></i>
                </div>
                <div class="flex-1">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <h4 class="font-bold text-rose-950 text-sm flex items-center gap-2">
                            <span>CẢNH BÁO CHO BOD / LEGAL TEAM / CẤP DUYỆT: TỶ LỆ MARGIN THẤP HƠN NGƯỠNG QUY ĐỊNH</span>
                        </h4>
                        <span class="rounded-full bg-rose-200 border border-rose-300 px-3 py-0.5 text-xs font-bold text-rose-900">
                            Margin hiện tại: {{ number_format($saleMarginPercent, 1) }}% (Chuẩn tối thiểu: {{ number_format($marginThreshold, 1) }}%)
                        </span>
                    </div>
                    <p class="mt-1.5 text-xs text-rose-900 leading-relaxed">
                        Đơn hàng thuộc phân loại <strong>{{ $dealCategoryName }}</strong> quy định mức tỷ lệ margin thông thường tối thiểu là <strong>{{ number_format($marginThreshold, 1) }}%</strong>. Hiện tại tỷ lệ lợi nhuận ròng của đơn hàng là <strong class="text-rose-700 font-bold underline">{{ number_format($saleMarginPercent, 1) }}%</strong> (thấp hơn ngưỡng {{ number_format($marginThreshold, 1) }}%).
                    </p>
                    <div class="mt-3 text-xs font-medium text-emerald-900 flex items-center gap-2 bg-emerald-50 border border-emerald-300 rounded-lg p-2.5">
                        <i class="fas fa-check-circle text-emerald-600 text-sm flex-shrink-0"></i>
                        <span>
                            <strong>Quyền duyệt vẫn được mở:</strong> Nếu BOD / Legal Team chấp thuận mức margin này, quý vị vẫn có thể nhấn nút <strong>"Duyệt P&L"</strong> bên dưới mà không bị hệ thống chặn.
                        </span>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($pnlEditable)
    <div class="px-4 py-2.5 bg-cyan-50/60 border-b border-cyan-100 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-4">
            {{-- Chọn Hãng chung --}}
            <div class="flex items-center gap-2">
                <span class="text-xs font-bold text-gray-700 uppercase tracking-wide">
                    <i class="fas fa-industry text-cyan-600 mr-1"></i> Chọn Hãng:
                </span>
                <select id="pnl_global_vendor" class="text-xs border border-gray-300 rounded-lg px-3 py-1.5 focus:ring-1 focus:ring-cyan-500 focus:border-cyan-500 bg-white min-w-[180px]">
                    <option value="">-- Chọn Hãng / Vendor --</option>
                    <option value="service">Service (Dịch vụ)</option>
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                    @endforeach
                </select>
                <button type="button" onclick="applyGlobalVendorPnL()"
                        class="px-3 py-1.5 bg-cyan-600 hover:bg-cyan-700 text-white text-xs font-bold rounded-lg shadow-sm transition-all flex items-center gap-1.5 cursor-pointer">
                    <i class="fas fa-check-double"></i> Áp dụng Hãng
                </button>
            </div>

            {{-- Phân loại SP chung --}}
            <div class="flex items-center gap-2 border-l border-cyan-200 pl-4">
                <span class="text-xs font-bold text-gray-700 uppercase tracking-wide">
                    <i class="fas fa-tags text-indigo-600 mr-1"></i> Phân loại SP chung:
                </span>
                <select id="pnl_global_item_type" class="text-xs border border-gray-300 rounded-lg px-3 py-1.5 focus:ring-1 focus:ring-indigo-500 bg-white min-w-[210px]">
                    <option value="">-- Chọn phân loại SP --</option>
                    @foreach(\App\Models\SaleItem::DEAL_ITEM_TYPES as $typeKey => $typeInfo)
                        <option value="{{ $typeKey }}">{{ $typeInfo['name'] }}</option>
                    @endforeach
                </select>
                <button type="button" onclick="applyGlobalItemTypePnL()"
                        class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-lg shadow-sm transition-all flex items-center gap-1.5 cursor-pointer"
                        title="Áp dụng phân loại này cho tất cả sản phẩm trong bảng P&L">
                    <i class="fas fa-check-double"></i> Áp dụng Phân loại
                </button>
            </div>

            <!-- Global Exchange Rate Sync (PNL 3) -->
            <div class="flex items-center gap-2 border-l border-cyan-200 pl-4">
                <span class="text-xs font-bold text-gray-700 uppercase tracking-wide">
                    <i class="fas fa-dollar-sign text-emerald-600 mr-1"></i> Tỷ giá:
                </span>
                <input type="number" id="pnl_global_exchange_rate" value="{{ $orderReferenceRate ?: ($sale->exchange_rate ?: 25400) }}" step="any" min="0" placeholder="VD: 25400"
                       class="text-xs border border-gray-300 rounded-lg px-3 py-1.5 w-24 text-right font-semibold focus:ring-1 focus:ring-emerald-500 bg-white">
                <button type="button" onclick="applyGlobalExchangeRatePnL()"
                        class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-lg shadow-sm transition-all flex items-center gap-1.5 cursor-pointer"
                        title="Đồng bộ tỷ giá này cho tất cả sản phẩm trong bảng P&L">
                    <i class="fas fa-sync-alt"></i> Đồng bộ
                </button>
                @if($orderReferenceRate)
                    <span class="text-[11px] text-gray-500">Tỷ giá chuẩn của đơn: <strong>{{ \App\Models\ExchangeRatePeriod::formatRate($orderReferenceRate) }}</strong></span>
                @endif
            </div>
        </div>
        <div class="text-[11px] text-gray-500 italic">
            * Nhấn đồng bộ/áp dụng để áp dụng cho toàn đơn hàng (vẫn có thể chỉnh tay từng dòng nếu cần).
        </div>
    </div>
    @endif

    <form id="pnlForm" action="{{ route('sales.updatePnL', $sale) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @include('sales.partials.deal-classification', ['isLocked' => $sale->status === 'cancelled' || ($sale->pl_status === 'approved' && !$canAdjustApprovedPnl)])
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse table-pnl-editor min-w-[4200px]" data-no-excel-filter>
                <thead>
                    <!-- Header Row 1: Main sections -->
                    <tr class="bg-yellow-400 text-xs font-bold text-center border border-gray-800">
                        <th class="px-2 py-1 border border-gray-800" style="min-width: 170px; width: 170px;" rowspan="2">P/N<br/>Supplier</th>
                        <th class="px-2 py-1 border border-gray-800" style="min-width: 180px; width: 180px;" rowspan="2">Phân loại SP</th>
                        <th class="px-2 py-1 border border-gray-800" style="min-width: 600px; width: 600px;" rowspan="2">Hàng hóa/Dịch vụ</th>
                        <th class="px-2 py-1 border border-gray-800" style="min-width: 80px; width: 80px;" rowspan="2">SL</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[130px]" rowspan="2">PriceList<br/>USD</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[100px]" rowspan="2">Tỷ lệ<br/>discount</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[100px]" rowspan="2">Tỷ lệ chi phí<br/>nhập hàng</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[150px]" rowspan="2">Giá kho tạm tính<br/>(USD)</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[100px]" rowspan="2">Tỷ giá</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[280px]" colspan="2">Giá đầu vào (chưa VAT)</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[280px]" colspan="2">Giá bán (chưa VAT)</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[200px]" colspan="2">Lợi nhuận gộp</th>
                        <th class="px-2 py-1 border border-gray-800 bg-yellow-400 min-w-[600px]" colspan="{{ max(1, $totalColspan ?? 1) }}" :colspan="Math.max(1, {{ (int) ($totalColspan ?? 0) }} + (hasPnlExtraColumn ? 1 : 0))">Chi phí</th>
                        <th class="px-2 py-1 border border-gray-800 bg-yellow-400 min-w-[180px]" rowspan="2">Tổng chi phí<br/><span class="font-normal text-[10px]">VND</span></th>
                        <th class="px-2 py-1 border border-gray-800 bg-gray-200 min-w-[300px]" colspan="2">Lợi nhuận sau chi phí</th>
                    </tr>
                    <!-- Header Row 2: Column details -->
                    <tr class="bg-yellow-400 text-[10px] font-bold text-center border border-gray-800">
                        <th class="px-2 py-1 border border-gray-800 min-w-[140px]">Giá VND</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[140px]">Thành tiền</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[140px]">Đơn Giá bán</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[140px]">Thành tiền</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[120px]">VND</th>
                        <th class="px-2 py-1 border border-gray-800 min-w-[80px]">%</th>
                        
                        {{-- Standard columns - chỉ hiển thị cột có dữ liệu --}}
                        @if($hasFinanceCost)
                        <th class="px-2 py-1 border border-gray-800 bg-yellow-400 min-w-[120px]">
                            Chi phí Tài chính
                            @if($financeInputMode === 'percent')
                                <div class="text-red-600 font-normal flex items-center justify-center gap-0.5">
                                    <input type="number" step="any" x-model="finance_p" @input="$dispatch('pnl-recalc')" 
                                        class="w-10 text-center text-red-600 text-[10px] p-0 border-0 border-b border-red-400 bg-transparent focus:ring-0"
                                        {{ !$pnlEditable ? 'disabled' : '' }}>%
                                </div>
                            @else
                                <div class="text-red-600 font-normal text-[10px] text-center">VND</div>
                            @endif
                        </th>
                        @endif
                        @if($hasOverdueInterest)
                        <th class="px-2 py-1 border border-gray-800 bg-yellow-400 min-w-[120px]">
                            Lãi vay phát sinh do nợ quá hạn
                            @if($overdueInputMode === 'percent')
                                <div class="text-red-600 font-normal flex items-center justify-center gap-0.5">
                                    <input type="number" step="any" x-model="overdue_p" @input="$dispatch('pnl-recalc')"
                                        class="w-10 text-center text-red-600 text-[10px] p-0 border-0 border-b border-red-400 bg-transparent focus:ring-0"
                                        {{ !$pnlEditable ? 'disabled' : '' }}>%
                                </div>
                            @else
                                <div class="text-red-600 font-normal text-[10px] text-center">VND</div>
                            @endif
                        </th>
                        @endif
                        @if($hasManagementCost)
                        <th class="px-2 py-1 border border-gray-800 bg-yellow-400 min-w-[120px]">
                            Chi phí Quản lí, Back Office & kỹ thuật
                            @if($managementInputMode === 'percent')
                                <div class="text-red-600 font-normal flex items-center justify-center gap-0.5">
                                    <input type="number" step="any" x-model="mgmt_p" @input="$dispatch('pnl-recalc')" 
                                        class="w-10 text-center text-red-600 text-[10px] p-0 border-0 border-b border-red-400 bg-transparent focus:ring-0"
                                        {{ !$pnlEditable ? 'disabled' : '' }}>%
                                </div>
                            @else
                                <div class="text-red-600 font-normal text-[10px] text-center">VND</div>
                            @endif
                        </th>
                        @endif
                        @if($hasSupport247)
                        <th class="px-2 py-1 border border-gray-800 bg-yellow-400 min-w-[120px]">
                            24x7 Support cost
                            @if($supportInputMode === 'percent')
                                <div class="text-red-600 font-normal flex items-center justify-center gap-0.5">
                                    <input type="number" step="any" x-model="support_p" @input="$dispatch('pnl-recalc')" 
                                        class="w-10 text-center text-red-600 text-[10px] p-0 border-0 border-b border-red-400 bg-transparent focus:ring-0"
                                        {{ !$pnlEditable ? 'disabled' : '' }}>%
                                </div>
                            @else
                                <div class="text-red-600 font-normal text-[10px] text-center">VND</div>
                            @endif
                        </th>
                        @endif
                        @if($hasOtherSupport)
                        <th class="px-2 py-1 border border-gray-800 bg-yellow-400 min-w-[120px]">
                            Other Support
                            @if($otherSupportInputMode === 'percent')
                                <div class="text-red-600 font-normal flex items-center justify-center gap-0.5">
                                    <input type="number" step="any" x-model="other_p" @input="$dispatch('pnl-recalc')" 
                                        class="w-10 text-center text-red-600 text-[10px] p-0 border-0 border-b border-red-400 bg-transparent focus:ring-0"
                                        {{ !$pnlEditable ? 'disabled' : '' }}>%
                                </div>
                            @else
                                <div class="text-red-600 font-normal text-[10px] text-center">VND</div>
                            @endif
                        </th>
                        @endif
                        @if($hasTechnicalPoc)
                        <th class="px-2 py-1 border border-gray-800 bg-yellow-400 min-w-[120px]">Technical support/POC 30%</th>
                        @endif
                        @if($hasImplementation)
                        <th class="px-2 py-1 border border-gray-800 bg-yellow-400 min-w-[150px]">Chi phí triển khai hợp đồng (Tiếp khách, cấu hình)</th>
                        @endif
                        @if($hasContractorTax)
                        <th class="px-2 py-1 border border-gray-800 bg-yellow-400 min-w-[120px]">Thuế nhà thầu</th>
                        @endif
                        @if($hasCloudTax)
                        <th class="px-2 py-1 border border-gray-800 bg-yellow-400 min-w-[120px]" title="Giá đầu vào / (1 - 5% - 10%) * 5%">Thuế cloud</th>
                        @endif
                        <th x-show="hasPnlExtraColumn" x-cloak class="px-2 py-1 border border-gray-800 bg-rose-200 min-w-[150px]" :title="pnlExtraCostsTitle">
                            Chi phí bổ sung P&L
                            <div class="font-normal text-[10px] text-rose-700">Cấp đơn hàng (OHF, tiếp khách...)</div>
                        </th>
                        
                        {{-- Extra columns --}}
                        @foreach($extraExpenses->values() as $extraIndex => $extra)
                            <th class="px-2 py-1 border border-gray-800 bg-orange-100 min-w-[200px]">
                                <div class="mb-0.5">{{ $extra->type }}</div>
                                <input type="hidden" name="expenses[{{ $extraIndex }}][id]" value="{{ $extra->id }}">
                                <input type="hidden" name="expenses[{{ $extraIndex }}][type]" value="{{ $extra->type }}">
                                
                                <div class="flex flex-col items-center justify-center min-h-[32px] mt-1 space-y-1">
                                    {{-- Mode Selector --}}
                                    <select name="expenses[{{ $extraIndex }}][input_mode]"
                                            data-expense-id="{{ $extra->id }}"
                                            class="extra-expense-mode text-[10px] text-gray-600 bg-white border border-orange-300 rounded px-1 py-0.5 focus:ring-1 focus:ring-orange-400"
                                            @change="updateExtraMode('{{ $extra->id }}', $event.target.value)"
                                            {{ !$pnlEditable ? 'disabled' : '' }}>
                                        <option value="percent" {{ $extra->input_mode === 'percent' ? 'selected' : '' }}>Chế độ: %</option>
                                        <option value="fixed" {{ $extra->input_mode === 'fixed' ? 'selected' : '' }}>Chế độ: VND</option>
                                    </select>

                                    {{-- Percent Input (Header) --}}
                                    <div x-show="getExtraMode('{{ $extra->id }}') === 'percent'" 
                                         class="text-red-600 font-bold flex items-center justify-center gap-1">
                                        <input type="number" step="any"
                                            data-expense-id="{{ $extra->id }}"
                                            data-mode="percent"
                                            name="expenses[{{ $extraIndex }}][percent_value]"
                                            class="extra-expense-input w-16 text-center text-red-600 font-bold text-[11px] p-0.5 border-0 border-b-2 border-red-400 bg-transparent focus:ring-0"
                                            value="{{ (floatval($extra->percent_value) ?: 0) }}"
                                            @input="$dispatch('pnl-recalc')"
                                            {{ !$pnlEditable ? 'disabled' : '' }}>%
                                    </div>
                                    
                                    {{-- Fixed Mode: Hidden sum total (used for persistence) --}}
                                    <div x-show="getExtraMode('{{ $extra->id }}') === 'fixed'" 
                                         class="w-full text-center">
                                        <input type="hidden" name="expenses[{{ $extraIndex }}][amount]" 
                                               :value="getExtraFixedTotal('{{ $extra->id }}')">
                                    </div>
                                </div>
                            </th>
                        @endforeach
                        
                        <th class="px-2 py-1 border border-gray-800 bg-gray-200 text-xs">VND</th>
                        <th class="px-2 py-1 border border-gray-800 bg-gray-200 text-xs">%</th>
                    </tr>
                </thead>
                <tbody class="text-xs">
                    @foreach($sale->items as $index => $item)
                        @php
                            $grossProfit = $item->total - $item->cost_total;
                            $grossProfitPercent = $item->total > 0 ? ($grossProfit / $item->total * 100) : 0;
                            
                            $plPrice = 0;
                            if (isset($item->product)) {
                                $skuCode = trim($item->product->code ?? '');
                                $pName = trim($item->product->name ?? '');
                                
                                // 1. Try SKU exact or with wildcards
                                if ($skuCode) {
                                    $priceItem = \App\Models\SupplierPriceListItem::where('sku', $skuCode)
                                        ->whereHas('priceList', function($q) { 
                                            $q->where('is_active', true); 
                                        })
                                        ->join('supplier_price_lists', 'supplier_price_list_items.supplier_price_list_id', '=', 'supplier_price_lists.id')
                                        ->select('supplier_price_list_items.*')
                                        ->orderBy('supplier_price_lists.effective_date', 'desc')
                                        ->orderBy('supplier_price_list_items.id', 'desc')
                                        ->first();
                                    
                                    if (!$priceItem) {
                                        $priceItem = \App\Models\SupplierPriceListItem::where('sku', 'like', '%' . $skuCode . '%')
                                            ->whereHas('priceList', function($q) { 
                                                $q->where('is_active', true); 
                                            })
                                            ->join('supplier_price_lists', 'supplier_price_list_items.supplier_price_list_id', '=', 'supplier_price_lists.id')
                                            ->select('supplier_price_list_items.*')
                                            ->orderBy('supplier_price_lists.effective_date', 'desc')
                                            ->orderBy('supplier_price_list_items.id', 'desc')
                                            ->first();
                                    }
                                    
                                    if ($priceItem) {
                                        $rawPlPrice = $priceItem->priceList->getPrimaryPriceForItem($priceItem) ?: 0;
                                        $plCurrency = $priceItem->priceList->currency ?? 'USD';
                                        $currentRate = $sale->exchange_rate ?: 24750;
 
                                        // Nếu bảng giá là VND, quy đổi về USD để nạp vào cột PriceList USD
                                        if (strtoupper($plCurrency) === 'VND' && $rawPlPrice > 0) {
                                            $plPrice = $rawPlPrice / $currentRate;
                                        } else {
                                            $plPrice = $rawPlPrice;
                                        }
                                    }
                                }
                                
                                // 2. If still 0, try name match as fallback
                                if ($plPrice == 0 && $pName) {
                                    $priceItem = \App\Models\SupplierPriceListItem::where('product_name', 'like', '%' . $pName . '%')
                                        ->whereHas('priceList', function($q) { 
                                            $q->where('is_active', true); 
                                        })
                                        ->join('supplier_price_lists', 'supplier_price_list_items.supplier_price_list_id', '=', 'supplier_price_lists.id')
                                        ->select('supplier_price_list_items.*')
                                        ->orderBy('supplier_price_lists.effective_date', 'desc')
                                        ->orderBy('supplier_price_list_items.id', 'desc')
                                        ->first();
                                    if ($priceItem) {
                                        $rawPlPrice = $priceItem->priceList->getPrimaryPriceForItem($priceItem) ?: 0;
                                        $plCurrency = $priceItem->priceList->currency ?? 'USD';
                                        $currentRate = $sale->exchange_rate ?: 24750;

                                        // Nếu bảng giá là VND, quy đổi về USD để nạp vào cột PriceList USD
                                        if (strtoupper($plCurrency) === 'VND' && $rawPlPrice > 0) {
                                            $plPrice = $rawPlPrice / $currentRate;
                                        } else {
                                            $plPrice = $rawPlPrice;
                                        }
                                    }
                                }
                            }
                        @endphp
                        @php
                            // Kiểm tra xem các loại chi phí có trong danh sách expenses không
                            $hasFinanceInExpenses = (bool) $findExpenseByTypes(['Chi phí Tài chính']);
                            $hasOverdueInExpenses = (bool) $findExpenseByTypes(['Lãi vay phát sinh do nợ quá hạn']);
                            $hasMgmtInExpenses = (bool) $findExpenseByTypes(['Chi phí Quản lí, Back Office & kỹ thuật']);
                            $hasSupport247InExpenses = (bool) $findExpenseByTypes(['24x7 Support cost']);
                            $hasOtherInExpenses = (bool) $findExpenseByTypes(['Other Support']);
                            $overdueExpenseRow = $findExpenseByTypes(['Lãi vay phát sinh do nợ quá hạn']);
                            $overdueMode = $overdueExpenseRow->input_mode ?? 'percent';
                            $overdueAllocated = 0;
                            if ($overdueExpenseRow && $overdueExpenseRow->input_mode === 'fixed') {
                                $totalCostBaseRow = $sale->items->sum('cost_total') ?: 1;
                                $share = $item->cost_total / $totalCostBaseRow;
                                $overdueAllocated = round($overdueExpenseRow->amount * $share);
                            }
                            $financeExpenseRow = $findExpenseByTypes(['Chi phí Tài chính']);
                            $financeMode = $financeExpenseRow->input_mode ?? 'percent';
                            $financeAllocated = 0;
                            if ($financeExpenseRow && $financeExpenseRow->input_mode === 'fixed') {
                                $totalCostBaseRow = $sale->items->sum('cost_total') ?: 1;
                                $share = $item->cost_total / $totalCostBaseRow;
                                $financeAllocated = round($financeExpenseRow->amount * $share);
                            }
                            $managementExpenseRow = $findExpenseByTypes(['Chi phí Quản lí, Back Office & kỹ thuật']);
                            $managementMode = $managementExpenseRow->input_mode ?? 'percent';
                            $managementAllocated = 0;
                            if ($managementExpenseRow && $managementExpenseRow->input_mode === 'fixed') {
                                $totalCostBaseRow = $sale->items->sum('cost_total') ?: 1;
                                $share = $item->cost_total / $totalCostBaseRow;
                                $managementAllocated = round($managementExpenseRow->amount * $share);
                            }
                            $supportExpenseRow = $findExpenseByTypes(['24x7 Support cost']);
                            $supportMode = $supportExpenseRow->input_mode ?? 'percent';
                            $supportAllocated = 0;
                            if ($supportExpenseRow && $supportExpenseRow->input_mode === 'fixed') {
                                $totalCostBaseRow = $sale->items->sum('cost_total') ?: 1;
                                $share = $item->cost_total / $totalCostBaseRow;
                                $supportAllocated = round($supportExpenseRow->amount * $share);
                            }
                            $otherSupportExpenseRow = $findExpenseByTypes(['Other Support']);
                            $otherSupportMode = $otherSupportExpenseRow->input_mode ?? 'percent';
                            $otherSupportAllocated = 0;
                            if ($otherSupportExpenseRow && $otherSupportExpenseRow->input_mode === 'fixed') {
                                $totalCostBaseRow = $sale->items->sum('cost_total') ?: 1;
                                $share = $item->cost_total / $totalCostBaseRow;
                                $otherSupportAllocated = round($otherSupportExpenseRow->amount * $share);
                            }

                            // Khôi phục trạng thái "n/a" từ dữ liệu đã lưu: dòng hàng lưu % = 0 trong khi
                            // chi phí chung của đơn đang tính theo % > 0 nghĩa là người dùng đã bấm n/a cho dòng này.
                            // (Trước đây luôn khởi tạo false -> tải lại trang dòng n/a hiện lại % chung và
                            // lần lưu sau ghi đè giá trị 0 đã lưu.)
                            $isNaRow = function ($expenseRow, $itemPercent) {
                                return $expenseRow
                                    && $expenseRow->input_mode === 'percent'
                                    && (float) ($expenseRow->percent_value ?? 0) > 0
                                    && ! is_null($itemPercent)
                                    && (float) $itemPercent == 0.0;
                            };
                            $financeNa = $isNaRow($financeExpenseRow, $item->finance_cost_percent);
                            $overdueNa = $isNaRow($overdueExpenseRow, $item->overdue_interest_percent);
                            $managementNa = $isNaRow($managementExpenseRow, $item->management_cost_percent);
                            $supportNa = $isNaRow($supportExpenseRow, $item->support_247_cost_percent);
                            $otherSupportNa = $isNaRow($otherSupportExpenseRow, $item->other_support_cost);
                            
                            // Tính giá trị phân bổ cho Thuế nhà thầu từ SaleExpense (nếu có)
                            $contractorTaxExpense = $findExpenseByTypes(['Thuế nhà thầu']);
                            $contractorTaxAllocated = 0;
                            if ($contractorTaxExpense && $contractorTaxExpense->input_mode === 'fixed') {
                                $totalCostBaseRow = $sale->items->sum('cost_total') ?: 1;
                                $share = $item->cost_total / $totalCostBaseRow;
                                $contractorTaxAllocated = round($contractorTaxExpense->amount * $share);
                            } elseif (! is_null($item->contractor_tax_percent)) {
                                $contractorTaxAllocated = round($item->cost_total * ((float) $item->contractor_tax_percent / 100));
                            }

                            // POC & Imp: Manual only per item
                            $pocAllocated = 0;
                            $implAllocated = 0;

                            $pocModeRow = ! is_null($item->technical_poc_percent) ? 'percent' : 'fixed';
                            $pocPercentRow = (float) ($item->technical_poc_percent ?? 0);
                            $implModeRow = ! is_null($item->implementation_cost_percent) ? 'percent' : 'fixed';
                            $implPercentRow = (float) ($item->implementation_cost_percent ?? 0);
                            $taxModeRow = ! is_null($item->contractor_tax_percent) ? 'percent' : 'fixed';
                            $taxPercentRow = (float) ($item->contractor_tax_percent ?? 0);

                            $allExpensesList = $sale->expenses->values();
                            $getExpIdx = fn($type) => $allExpensesList->search(fn($e) => $e->type === $type);
                            
                            $fIdx = $getExpIdx('Chi phí Tài chính');
                            $odIdx = $getExpIdx('Lãi vay phát sinh do nợ quá hạn');
                            $mIdx = $getExpIdx('Chi phí Quản lí, Back Office & kỹ thuật');
                            $sIdx = $getExpIdx('24x7 Support cost');
                            $oIdx = $getExpIdx('Other Support');
                        @endphp
                        <tr class="hover:bg-gray-50 transition-colors border border-gray-400" 
                            x-data="pnlRow({
                                id: {{ $item->id }},
                                row_index: {{ $index }},
                                product_name: @js((string) ($item->product_name ?: ($item->product->name ?? ''))),                                supplier_id: {{ $item->supplier_id ?: 'null' }},
                                ftn_ref_price: {{ isset($ftnPriceRefs[$item->id]) ? $ftnPriceRefs[$item->id]['price'] : 'null' }},
                                ftn_ref_sku: @js($ftnPriceRefs[$item->id]['sku'] ?? null),
                                deal_item_type: '{{ $item->deal_item_type ?? '' }}',
                                is_service: {{ $item->is_service ? 'true' : 'false' }},
                                qty: {{ $item->quantity }},
                                usd_price: {{ (float)$item->usd_price > 0 ? $item->usd_price : (($ftnPriceService->isFortinetSupplier($item->supplier_id) && isset($ftnPriceRefs[$item->id])) ? $ftnPriceRefs[$item->id]['price'] : $plPrice) }},
                                discount_rate: {{ $item->discount_rate ?? 0 }},
                                import_cost_rate: {{ $item->import_cost_rate ?? 0 }},
                                exchange_rate: {{ ($pnlEditable && $pnlConfigRate && $item->config_exchange_rate === null && $item->isRateUntouched()) ? $pnlConfigRate : ($item->exchange_rate ?: ($sale->exchange_rate ?: 1)) }},
                                ref_rate: {{ $item->referenceExchangeRate($pnlConfigRate) ?? 'null' }},
                                cost_price: {{ $item->cost_price ?: 0 }},
                                cost_total: {{ $item->cost_total ?: 0 }},
                                revenue_total: {{ $item->total }},
                                order_discount: {{ $sale->discount ?? 0 }},
                                finance_na: {{ $financeNa ? 'true' : 'false' }},
                                finance_mode: '{{ $financeMode }}',
                                finance_allocated: {{ $financeAllocated }},
                                overdue_na: {{ $overdueNa ? 'true' : 'false' }},
                                overdue_mode: '{{ $overdueMode }}',
                                overdue_allocated: {{ $overdueAllocated }},
                                mgmt_na: {{ $managementNa ? 'true' : 'false' }},
                                mgmt_mode: '{{ $managementMode }}',
                                mgmt_allocated: {{ $managementAllocated }},
                                support_na: {{ $supportNa ? 'true' : 'false' }},
                                support_mode: '{{ $supportMode }}',
                                support_allocated: {{ $supportAllocated }},
                                other_na: {{ $otherSupportNa ? 'true' : 'false' }},
                                other_mode: '{{ $otherSupportMode }}',
                                other_allocated: {{ $otherSupportAllocated }},
                                oic: {{ $item->overdue_interest_cost ?: 0 }},
                                poc: {{ $item->technical_poc_cost ?: 0 }},
                                poc_mode: '{{ $pocModeRow }}',
                                poc_p: {{ $pocPercentRow }},
                                poc_allocated: {{ $pocAllocated }},
                                imp: {{ $item->implementation_cost ?: 0 }},
                                imp_mode: '{{ $implModeRow }}',
                                imp_p: {{ $implPercentRow }},
                                imp_allocated: {{ $implAllocated }},
                                tax: {{ $item->contractor_tax ?: 0 }},
                                tax_mode: '{{ $taxModeRow }}',
                                tax_p: {{ $taxPercentRow }},
                                tax_allocated: {{ $contractorTaxAllocated }},
                                has_tax: {{ $hasContractorTax ? 'true' : 'false' }},
                                tax_enabled: {{ $item->contractor_tax_enabled ? 'true' : 'false' }},
                                has_cloud_tax: {{ $hasCloudTax ? 'true' : 'false' }},
                                cloud_tax_enabled: {{ $item->cloud_tax_enabled ? 'true' : 'false' }},
                                extra_costs: [
                                    @foreach($extraExpenses as $extra)
                                        {
                                            id: {{ $extra->id }},
                                            type: '{{ $extra->type }}',
                                            mode: '{{ $extra->input_mode }}',
                                            val: {{ $extra->input_mode === 'percent' ? (floatval($extra->percent_value) ?: 0) : 0 }}
                                        },
                                    @endforeach
                                ],
                                extra_fixed_vals: {
                                    @foreach($extraExpenses as $extra)
                                        @php
                                            $itemExtraData = $item->extra_expenses_data ?? [];
                                            $perItemVal = isset($itemExtraData[(string)$extra->id]) ? (float) $itemExtraData[(string)$extra->id] : 0;
                                        @endphp
                                        '{{ $extra->id }}': {{ $perItemVal ?: 0 }},
                                    @endforeach
                                }
                            })"
                            @pnl-recalc.window="calculate()"
                            @sync-rate.window="rate = $event.detail; calculate()">
                            <td class="px-2 py-2 text-center border border-gray-400 text-xs">
                                <div class="font-bold mb-1">{{ $item->product->code ?? '' }}</div>
                                <select x-model="vendor_value"
                                        required
                                        class="w-full text-[10px] p-0.5 border border-gray-300 rounded focus:ring-1 focus:ring-cyan-500 text-gray-700 {{ !$pnlEditable ? 'bg-gray-100' : 'bg-white' }}"
                                        {{ !$pnlEditable ? 'disabled' : '' }}>
                                    <option value="">-- Chọn Vendor --</option>
                                    <option value="service">Service (Dịch vụ)</option>
                                    @foreach($suppliers as $supplier)
                                        <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="px-2 py-2 text-center border border-gray-400 text-xs">
                                <select name="items[{{ $index }}][deal_item_type]"
                                        x-model="deal_item_type"
                                        :required="!is_service"
                                        @change="syncDealTypeDiscount($event.target.value)"
                                        class="deal-item-type-select w-full text-[10px] p-1 border border-gray-300 rounded focus:ring-1 focus:ring-indigo-500 text-gray-700 {{ !$pnlEditable ? 'bg-gray-100' : 'bg-white' }}"
                                        {{ !$pnlEditable ? 'disabled' : '' }}>
                                    <option value="">-- Chọn Phân loại SP --</option>
                                    @foreach(\App\Models\SaleItem::DEAL_ITEM_TYPES as $typeKey => $typeInfo)
                                        <option value="{{ $typeKey }}" {{ ($item->deal_item_type === $typeKey) ? 'selected' : '' }}>{{ $typeInfo['name'] }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="px-2 py-2 border border-gray-400">
                                @php
                                    // Mô tả danh mục = Vendor Description của hãng (đồng bộ từ bảng giá).
                                    // Sản phẩm cũ có Mô tả là bản rút gọn (ngắn hơn Tên SP) → hiện Tên SP đầy đủ.
                                    $catalogName = trim((string) ($item->product->name ?? ''));
                                    $catalogDescription = trim((string) ($item->product->description ?? ''));
                                    $catalogText = mb_strlen($catalogDescription) >= mb_strlen($catalogName) ? $catalogDescription : $catalogName;
                                    $lineName = trim((string) $item->product_name);
                                    $lineNameDiffers = $item->product && $lineName !== '' && $lineName !== $catalogName && $lineName !== $catalogText;
                                @endphp
                                @if($pnlEditable)
                                    {{-- P&L nháp / bị trả lại: Sales được sửa tên hàng hóa của dòng --}}
                                    <textarea x-model="product_name" rows="2" maxlength="1000"
                                              class="w-full text-xs p-1 border border-gray-300 rounded focus:ring-1 focus:ring-primary bg-white resize-y"
                                              placeholder="Tên hàng hóa / dịch vụ"></textarea>
                                    @if($item->product && $catalogText !== '' && $catalogText !== $lineName)
                                        <div class="mt-0.5 text-[10px] text-gray-500 line-clamp-2" title="{{ $catalogText }}">
                                            <i class="fas fa-database text-[8px] text-blue-600"></i> Danh mục: {{ $catalogText }}
                                        </div>
                                    @endif
                                @elseif($item->product && $catalogText !== '')
                                    <div>{{ $catalogText }}</div>
                                    <span class="mt-0.5 inline-flex items-center gap-1 rounded bg-blue-50 border border-blue-100 px-1.5 py-0.5 text-[9px] font-semibold text-blue-700"
                                          title="Tên sản phẩm: {{ $catalogName }}">
                                        <i class="fas fa-database text-[8px]"></i> Lấy từ bảng giá / danh mục sản phẩm
                                    </span>
                                    @if($lineNameDiffers)
                                        <div class="mt-0.5 text-[10px] text-gray-700"><span class="font-semibold">Tên trên đơn:</span> {{ $lineName }}</div>
                                    @endif
                                @elseif($item->product)
                                    <div>{{ $item->product_name }}</div>
                                    <span class="mt-0.5 inline-flex items-center gap-1 rounded bg-amber-50 border border-amber-200 px-1.5 py-0.5 text-[9px] font-semibold text-amber-700">
                                        <i class="fas fa-database text-[8px]"></i> Danh mục chưa có Tên / Mô tả
                                    </span>
                                @else
                                    <div>{{ $item->product_name }}</div>
                                    <span class="mt-0.5 inline-flex items-center gap-1 rounded bg-gray-100 border border-gray-200 px-1.5 py-0.5 text-[9px] font-semibold text-gray-600">
                                        <i class="fas fa-keyboard text-[8px]"></i> Nhập tay – chưa có trong danh mục
                                    </span>
                                @endif
                                <!-- P&L Row Hidden Fields -->
                                <input type="hidden" name="items[{{ $index }}][id]" value="{{ $item->id }}">
                                <input type="hidden" name="items[{{ $index }}][product_id]" value="{{ $item->product_id }}">
                                <input type="hidden" name="items[{{ $index }}][supplier_id]" :value="supplier_id">
                                <input type="hidden" name="items[{{ $index }}][is_service]" :value="is_service ? 1 : 0">
                                <input type="hidden" name="items[{{ $index }}][finance_na]" :value="finance_na ? 1 : 0">
                                <input type="hidden" name="items[{{ $index }}][overdue_na]" :value="overdue_na ? 1 : 0">
                                <input type="hidden" name="items[{{ $index }}][management_na]" :value="mgmt_na ? 1 : 0">
                                <input type="hidden" name="items[{{ $index }}][support_na]" :value="support_na ? 1 : 0">
                                <input type="hidden" name="items[{{ $index }}][other_na]" :value="other_na ? 1 : 0">
                                
                                <input type="hidden" name="items[{{ $index }}][cost_price]" :value="cost_price">
                                <input type="hidden" name="items[{{ $index }}][cost_total]" :value="cost_total" class="row-cost-total-input">
                                <input type="hidden" name="items[{{ $index }}][total]" :value="revenue_total" class="row-revenue-total-input">
                                <input type="hidden" :value="net_profit" class="row-net-profit-input">
                                <input type="hidden" name="items[{{ $index }}][estimated_cost_usd]" :value="est_usd_total">
                                
                                {{-- Hidden inputs cho các trường chi phí không hiển thị --}}
                                @if(!$hasFinanceCost)
                                <input type="hidden" name="items[{{ $index }}][finance_cost_percent]" value="">
                                @endif
                                @if(!$hasOverdueInterest)
                                <input type="hidden" name="items[{{ $index }}][overdue_interest_cost]" value="0">
                                <input type="hidden" name="items[{{ $index }}][overdue_interest_percent]" value="">
                                @endif
                                @if(!$hasManagementCost)
                                <input type="hidden" name="items[{{ $index }}][management_cost_percent]" value="">
                                @endif
                                @if(!$hasSupport247)
                                <input type="hidden" name="items[{{ $index }}][support_247_cost_percent]" value="">
                                @endif
                                @if(!$hasOtherSupport)
                                <input type="hidden" name="items[{{ $index }}][other_support_cost]" value="0">
                                @endif
                                @if(!$hasTechnicalPoc)
                                <input type="hidden" name="items[{{ $index }}][technical_poc_cost]" value="0">
                                <input type="hidden" name="items[{{ $index }}][technical_poc_percent]" value="">
                                @endif
                                @if(!$hasImplementation)
                                <input type="hidden" name="items[{{ $index }}][implementation_cost]" value="0">
                                <input type="hidden" name="items[{{ $index }}][implementation_cost_percent]" value="">
                                @endif
                                @if(!$hasContractorTax)
                                <input type="hidden" name="items[{{ $index }}][contractor_tax]" value="0">
                                <input type="hidden" name="items[{{ $index }}][contractor_tax_percent]" value="">
                                <input type="hidden" name="items[{{ $index }}][contractor_tax_enabled]" value="0">
                                @endif
                                @if(!$hasCloudTax)
                                <input type="hidden" name="items[{{ $index }}][cloud_tax]" value="0">
                                <input type="hidden" name="items[{{ $index }}][cloud_tax_enabled]" value="0">
                                @endif
                            </td>
                            <td class="px-2 py-2 text-center border border-gray-400">{{ number_format($item->quantity) }}</td>
                            
                            <!-- PriceList USD (nhấp nháy cho BOD/Legal khi lệch bảng giá Fortinet) -->
                            <td class="px-1 py-1 border border-gray-400 bg-blue-50"
                                :class="PNL_SHOW_PRICELIST_ALERT && pricelistMismatch ? 'pricelist-mismatch' : ''"
                                :title="PNL_SHOW_PRICELIST_ALERT ? pricelistTooltip : ''">
                                <input type="number" step="any" name="items[{{ $index }}][usd_price]" 
                                    x-model="usd_p" @input="calculate()"
                                    class="w-full text-xs p-1 border-gray-300 rounded text-right {{ !$pnlEditable ? 'bg-gray-100' : '' }}"
                                    {{ !$pnlEditable ? 'disabled' : '' }}>
                            </td>
                            <!-- Tỷ lệ discount -->
                            <td class="px-1 py-1 border border-gray-400 bg-blue-50 text-center">
                                <input type="number" step="any" name="items[{{ $index }}][discount_rate]" 
                                    x-model="disc" @input="calculate()"
                                    class="w-full text-xs p-1 border-gray-300 rounded text-center {{ !$pnlEditable ? 'bg-gray-100' : '' }}"
                                    {{ !$pnlEditable ? 'disabled' : '' }}>
                                @if($isTradeUpDeal)
                                    <template x-if="disc !== '' && Math.abs(parseFloat(disc) - 50) > 0.001 && Math.abs(parseFloat(disc) - 55) > 0.001">
                                        <span class="inline-block mt-0.5 px-1 py-0.2 bg-amber-100 text-amber-800 border border-amber-300 rounded text-[9px] font-bold" title="Mức discount khác chuẩn 50% hoặc 55%">
                                            ⚠️ Khác 50%/55%
                                        </span>
                                    </template>
                                @endif
                            </td>
                            <!-- Tỷ lệ chi phí nhập hàng -->
                            <td class="px-1 py-1 border border-gray-400 bg-blue-50">
                                <input type="number" step="any" name="items[{{ $index }}][import_cost_rate]" 
                                    x-model="imp_r" @input="calculate()"
                                    class="w-full text-xs p-1 border-gray-300 rounded text-center {{ !$pnlEditable ? 'bg-gray-100' : '' }}"
                                    {{ !$pnlEditable ? 'disabled' : '' }}>
                            </td>
                            <!-- Giá kho tạm tính (USD) -->
                            <td class="px-2 py-2 text-right border border-gray-400 bg-gray-50" x-text="formatNumber(est_usd_total, 2)"></td>
                            <!-- Tỷ giá -->
                            <td class="px-1 py-1 border border-gray-400">
                                <input type="number" step="any" name="items[{{ $index }}][exchange_rate]" 
                                    x-model="rate" @input="calculate()"
                                    class="w-full text-xs p-1 border-gray-300 rounded text-right {{ !$pnlEditable ? 'bg-gray-100' : '' }}"
                                    {{ !$pnlEditable ? 'disabled' : '' }}>
                                <template x-if="rateMismatch">
                                    <span class="block mt-0.5 px-1 bg-amber-100 text-amber-800 border border-amber-300 rounded text-[9px] font-bold text-right"
                                        title="Vẫn lưu được, hệ thống sẽ báo Kế toán"
                                        x-text="'⚠️ Khác tỷ giá chuẩn ' + ref_rate.toLocaleString('en-US', { maximumFractionDigits: 2 })"></span>
                                </template>
                            </td>

                            <!-- Giá đầu vào: tính từ USD, hoặc nhập tay VND khi không có giá USD -->
                            <td class="px-1 py-1 text-right border border-gray-400 font-semibold">
                                <template x-if="isManualCost">
                                    <div>
                                        <input type="text" inputmode="numeric"
                                            :value="formatNumber(manual_cp)"
                                            @input="manual_cp = parseFloat(($event.target.value || '').replace(/[^0-9.]/g, '')) || 0; calculate()"
                                            @blur="$event.target.value = formatNumber(manual_cp)"
                                            class="w-full min-w-[90px] text-xs p-1 border-amber-300 bg-amber-50 rounded text-right {{ !$pnlEditable ? 'bg-gray-100' : '' }}"
                                            title="Không có giá USD: nhập giá vốn VND thủ công"
                                            {{ !$pnlEditable ? 'disabled' : '' }}>
                                        <span class="block text-[9px] text-amber-700 font-normal mt-0.5">Nhập tay (VND)</span>
                                    </div>
                                </template>
                                <template x-if="!isManualCost">
                                    <span class="px-1" x-text="formatNumber(cost_price)"></span>
                                </template>
                            </td>
                            <td class="px-2 py-2 text-right border border-gray-400 font-bold bg-yellow-50" x-text="formatNumber(cost_total)"></td>
                            
                            <!-- Giá bán -->
                            <td class="px-2 py-2 text-right border border-gray-400">
                                <div>{{ number_format($item->price) }}</div>
                                @if($item->deal_item_type === 'runrate_no_cq' && $item->product && ($item->product->min_price > 0))
                                    @php
                                        $itemMinVnd = ($item->product->min_price_currency === 'USD') ? ($item->product->min_price * ($sale->exchange_rate ?: 25400)) : $item->product->min_price;
                                    @endphp
                                    @if($item->price < $itemMinVnd)
                                        <span class="inline-block text-[9px] text-rose-700 bg-rose-100 px-1 py-0.5 rounded border border-rose-300 font-bold mt-0.5 whitespace-nowrap" title="Giá bán thấp hơn Giá Min ({{ number_format($item->product->min_price) }} {{ $item->product->min_price_currency }})">
                                            ⚠️ &lt; Min ({{ number_format($item->product->min_price) }} {{ $item->product->min_price_currency }})
                                        </span>
                                    @endif
                                @endif
                            </td>
                            <td class="px-2 py-2 text-right border border-gray-400 font-semibold bg-blue-50">{{ number_format($item->total) }}</td>
                            
                            <!-- Lãi/Lỗ VND -->
                            <td class="px-2 py-2 text-right border border-gray-400 font-bold" :class="gross_profit >= 0 ? 'text-green-700' : 'text-red-700'" x-text="formatNumber(gross_profit)"></td>
                            <!-- Lãi/Lỗ % -->
                            <td class="px-2 py-2 text-center border border-gray-400 font-bold" :class="gross_profit >= 0 ? 'text-green-700' : 'text-red-700'" x-text="gross_p + '%'"></td>
                            
                            <!-- Chi phí - chỉ hiển thị cột có dữ liệu -->
                            @if($hasFinanceCost)
                            <!-- Chi phí Tài chính -->
                            <td class="px-2 py-2 text-right border border-gray-400 text-xs">
                                <input type="hidden" name="items[{{ $index }}][finance_cost_percent]" :value="finance_na || finance_mode !== 'percent' ? '' : finance_p">
                                
                                <div class="flex flex-col items-end space-y-1">
                                    <div x-show="finance_mode === 'fixed' && row_index === 0" class="w-full">
                                        @if($fIdx !== false)
                                        <input type="text" inputmode="numeric" 
                                            class="w-full text-xs p-1 border-2 border-red-300 rounded text-right bg-red-50 focus:bg-white font-bold extra-expense-money"
                                            name="expenses[{{ $fIdx }}][amount]"
                                            x-model="finance_amt"
                                            @input="$dispatch('pnl-recalc')"
                                            {{ !$pnlEditable ? 'disabled' : '' }}>
                                        @endif
                                    </div>
                                    <span x-show="finance_mode !== 'fixed' || row_index !== 0"
                                        @click="if($sale_editable) { finance_na = !finance_na; calculate() }"
                                        class="cursor-pointer hover:bg-yellow-50 px-1 rounded block w-full"
                                        x-text="finance_na ? 'n/a' : formatNumber(finance_v)" 
                                        :class="finance_na ? 'text-gray-400' : ''"></span>
                                </div>
                            </td>
                            @endif
                            @if($hasOverdueInterest)
                            <!-- Lãi vay phát sinh -->
                            <td class="px-2 py-2 text-right border border-gray-400 text-xs bg-orange-50/10">
                                <input type="hidden" name="items[{{ $index }}][overdue_interest_percent]" :value="overdue_na || overdue_mode !== 'percent' ? '' : overdue_p">
                                <input type="hidden" name="items[{{ $index }}][overdue_interest_cost]" :value="overdue_na || overdue_mode !== 'fixed' ? 0 : overdue_v">
                                
                                <div class="flex flex-col items-end space-y-1">
                                    {{-- Percent mode: show calculated value --}}
                                    <span x-show="overdue_mode === 'percent'"
                                        @click="if($sale_editable) { overdue_na = !overdue_na; calculate() }"
                                        class="cursor-pointer hover:bg-yellow-50 px-1 rounded block w-full"
                                        x-text="overdue_na ? 'n/a' : formatNumber(overdue_v)" 
                                        :class="overdue_na ? 'text-gray-400' : ''"></span>
                                    
                                    {{-- Fixed mode: editable per-row input --}}
                                    <div x-show="overdue_mode === 'fixed'" class="w-full">
                                        <input type="text" inputmode="numeric" 
                                            class="w-full text-xs p-1 border border-gray-300 rounded text-right extra-expense-money {{ !$pnlEditable ? 'bg-gray-100' : '' }}"
                                            x-model="oic"
                                            @input="calculate(); $dispatch('pnl-recalc')"
                                            {{ !$pnlEditable ? 'disabled' : '' }}>
                                    </div>
                                </div>
                            </td>
                            @endif
                            @if($hasManagementCost)
                            <!-- Chi phí Quản lí -->
                            <td class="px-2 py-2 text-right border border-gray-400 text-xs">
                                <input type="hidden" name="items[{{ $index }}][management_cost_percent]" :value="mgmt_na || mgmt_mode !== 'percent' ? '' : mgmt_p">
                                
                                <div class="flex flex-col items-end space-y-1">
                                    <div x-show="mgmt_mode === 'fixed' && row_index === 0" class="w-full">
                                        @if($mIdx !== false)
                                        <input type="text" inputmode="numeric" 
                                            class="w-full text-xs p-1 border-2 border-red-300 rounded text-right bg-red-50 focus:bg-white font-bold extra-expense-money"
                                            name="expenses[{{ $mIdx }}][amount]"
                                            x-model="mgmt_amt"
                                            @input="$dispatch('pnl-recalc')"
                                            {{ !$pnlEditable ? 'disabled' : '' }}>
                                        @endif
                                    </div>
                                    <span x-show="mgmt_mode !== 'fixed' || row_index !== 0"
                                        @click="if($sale_editable) { mgmt_na = !mgmt_na; calculate() }"
                                        class="cursor-pointer hover:bg-yellow-50 px-1 rounded block w-full"
                                        x-text="mgmt_na ? 'n/a' : formatNumber(mgmt_v)" 
                                        :class="mgmt_na ? 'text-gray-400' : ''"></span>
                                </div>
                            </td>
                            @endif
                            @if($hasSupport247)
                            <!-- 24x7 Support -->
                            <td class="px-2 py-2 text-right border border-gray-400 text-xs">
                                <input type="hidden" name="items[{{ $index }}][support_247_cost_percent]" :value="support_na || support_mode !== 'percent' ? '' : support_p">
                                
                                <div class="flex flex-col items-end space-y-1">
                                    <div x-show="support_mode === 'fixed' && row_index === 0" class="w-full">
                                        @if($sIdx !== false)
                                        <input type="text" inputmode="numeric" 
                                            class="w-full text-xs p-1 border-2 border-red-300 rounded text-right bg-red-50 focus:bg-white font-bold extra-expense-money"
                                            name="expenses[{{ $sIdx }}][amount]"
                                            x-model="support_amt"
                                            @input="$dispatch('pnl-recalc')"
                                            {{ !$pnlEditable ? 'disabled' : '' }}>
                                        @endif
                                    </div>
                                    <span x-show="support_mode !== 'fixed' || row_index !== 0"
                                        @click="if($sale_editable) { support_na = !support_na; calculate() }"
                                        class="cursor-pointer hover:bg-yellow-50 px-1 rounded block w-full"
                                        x-text="support_na ? 'n/a' : formatNumber(support_v)" 
                                        :class="support_na ? 'text-gray-400' : ''"></span>
                                </div>
                            </td>
                            @endif
                            @if($hasOtherSupport)
                            <!-- Other Support -->
                            <td class="px-2 py-2 text-right border border-gray-400 text-xs">
                                <input type="hidden" name="items[{{ $index }}][other_support_cost]" :value="other_na || other_mode !== 'percent' ? '' : other_p">
                                
                                <div class="flex flex-col items-end space-y-1">
                                    <div x-show="other_mode === 'fixed' && row_index === 0" class="w-full">
                                        @if($oIdx !== false)
                                        <input type="text" inputmode="numeric" 
                                            class="w-full text-xs p-1 border-2 border-red-300 rounded text-right bg-red-50 focus:bg-white font-bold extra-expense-money"
                                            name="expenses[{{ $oIdx }}][amount]"
                                            x-model="other_amt"
                                            @input="$dispatch('pnl-recalc')"
                                            {{ !$pnlEditable ? 'disabled' : '' }}>
                                        @endif
                                    </div>
                                    <span x-show="other_mode !== 'fixed' || row_index !== 0"
                                        @click="if($sale_editable) { other_na = !other_na; calculate() }"
                                        class="cursor-pointer hover:bg-yellow-50 px-1 rounded block w-full"
                                        x-text="other_na ? 'n/a' : formatNumber(other_v)" 
                                        :class="other_na ? 'text-gray-400' : ''"></span>
                                </div>
                            </td>
                            @endif
                            @if($hasTechnicalPoc)
                            <!-- Technical POC (% đơn hàng → VND theo giá vốn dòng) -->
                            <td class="px-1 py-1 border border-gray-400 bg-orange-50 text-right text-xs">
                                <input type="hidden" name="items[{{ $index }}][technical_poc_percent]" :value="poc_mode === 'percent' ? poc_p : ''">
                                <input type="hidden" name="items[{{ $index }}][technical_poc_cost]" :value="poc_v">
                                <div class="flex flex-col items-end">
                                    <span x-show="poc_mode === 'percent'" class="block px-1 py-1 font-medium" x-text="formatNumber(poc_v)"></span>
                                    <input type="text" inputmode="numeric"
                                        x-show="poc_mode !== 'percent'"
                                        x-model="poc" @input="calculate()"
                                        class="w-full text-xs p-1 border-gray-300 rounded text-right extra-expense-money {{ !$pnlEditable ? 'bg-gray-100' : '' }}"
                                        {{ !$pnlEditable ? 'disabled' : '' }}>
                                </div>
                            </td>
                            @endif
                            @if($hasImplementation)
                            <td class="px-1 py-1 border border-gray-400 bg-orange-50 text-right text-xs">
                                <input type="hidden" name="items[{{ $index }}][implementation_cost_percent]" :value="imp_mode === 'percent' ? imp_p : ''">
                                <input type="hidden" name="items[{{ $index }}][implementation_cost]" :value="imp_v">
                                <div class="flex flex-col items-end">
                                    <span x-show="imp_mode === 'percent'" class="block px-1 py-1 font-medium" x-text="formatNumber(imp_v)"></span>
                                    <input type="text" inputmode="numeric"
                                        x-show="imp_mode !== 'percent'"
                                        x-model="imp" @input="calculate()"
                                        class="w-full text-xs p-1 border-gray-300 rounded text-right extra-expense-money {{ !$pnlEditable ? 'bg-gray-100' : '' }}"
                                        {{ !$pnlEditable ? 'disabled' : '' }}>
                                </div>
                            </td>
                            @endif
                            @if($hasContractorTax)
                            <td class="px-1 py-1 border border-gray-400 bg-orange-50 text-center text-xs">
                                <div class="flex flex-col items-center justify-center gap-1 min-w-[80px]">
                                    <input type="hidden" name="items[{{ $index }}][contractor_tax_enabled]" :value="tax_enabled ? '1' : '0'">
                                    <input type="checkbox" x-model="tax_enabled" @change="calculate()"
                                           class="w-4 h-4 rounded border-2 border-indigo-600 text-indigo-600 shadow-sm focus:border-indigo-700 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 cursor-pointer"
                                           style="border: 2px solid #4f46e5 !important; background-color: #ffffff !important; width: 16px; height: 16px; min-width: 16px; min-height: 16px; cursor: pointer; -webkit-appearance: checkbox; appearance: checkbox;"
                                           {{ !$pnlEditable ? 'disabled' : '' }}>
                                    <input type="hidden" name="items[{{ $index }}][contractor_tax]" :value="tax_v">
                                    <span class="block px-1 font-bold text-blue-700 text-right w-full" x-text="formatNumber(tax_v)"></span>
                                </div>
                            </td>
                            @endif
                            @if($hasCloudTax)
                            <td class="px-1 py-1 border border-gray-400 bg-orange-50 text-center text-xs">
                                <div class="flex flex-col items-center justify-center gap-1 min-w-[80px]">
                                    <input type="hidden" name="items[{{ $index }}][cloud_tax_enabled]" :value="cloud_tax_enabled ? '1' : '0'">
                                    <input type="checkbox" x-model="cloud_tax_enabled" @change="calculate()"
                                           class="w-4 h-4 rounded border-2 border-indigo-600 text-indigo-600 shadow-sm focus:border-indigo-700 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 cursor-pointer"
                                           style="border: 2px solid #4f46e5 !important; background-color: #ffffff !important; width: 16px; height: 16px; min-width: 16px; min-height: 16px; cursor: pointer; -webkit-appearance: checkbox; appearance: checkbox;"
                                           {{ !$pnlEditable ? 'disabled' : '' }}>
                                    <input type="hidden" name="items[{{ $index }}][cloud_tax]" :value="cloud_tax_v">
                                    <span class="block px-1 font-bold text-blue-700 text-right w-full" x-text="formatNumber(cloud_tax_v)"></span>
                                </div>
                            </td>
                            @endif
                            
                            {{-- Extra Expenses Cells --}}
                            @foreach($extraExpenses->values() as $eIdx => $extra)
                                <td class="px-1 py-1 text-right border border-gray-400 text-[10px] bg-orange-50/30">
                                    {{-- Percent mode: show calculated value --}}
                                    <span x-show="getExtraMode('{{ $extra->id }}') === 'percent'"
                                          class="cursor-pointer hover:bg-orange-100 px-1 rounded transition-colors block"
                                          x-text="isNaN(extra_vals[{{ $eIdx }}]) ? '0' : formatNumber(extra_vals[{{ $eIdx }}])"></span>
                                    {{-- Fixed mode: editable per-row input --}}
                                    <div x-show="getExtraMode('{{ $extra->id }}') === 'fixed'">
                                        <input type="text" inputmode="numeric"
                                            data-expense-id="{{ $extra->id }}"
                                            class="extra-item-input extra-expense-money w-full text-xs p-1 border-gray-300 rounded text-right {{ !$pnlEditable ? 'bg-gray-100' : '' }}"
                                            x-model="extra_fixed_vals['{{ $extra->id }}']"
                                            @input="calculate(); setTimeout(() => { syncExtraAmtsFromRows(); $dispatch('pnl-recalc'); }, 50)"
                                            @blur="extra_fixed_vals['{{ $extra->id }}'] = Math.round(parseFloat(($event.target.value || '0').toString().replace(/,/g, '')) || 0); calculate(); setTimeout(() => { syncExtraAmtsFromRows(); $dispatch('pnl-recalc'); }, 50)"
                                            {{ !$pnlEditable ? 'disabled' : '' }}>
                                    </div>
                                    {{-- Hidden input to submit per-item data --}}
                                    <input type="hidden" 
                                           :name="'items[{{ $index }}][extra_expenses_data][{{ $extra->id }}]'"
                                           :value="cleanMoneyString(extra_fixed_vals['{{ $extra->id }}'] || 0)">
                                </td>
                            @endforeach

                            {{-- Chi phí bổ sung P&L: chỉ tính 1 lần ở dòng tổng --}}
                            <td x-show="hasPnlExtraColumn" x-cloak class="px-2 py-2 text-center border border-gray-400 bg-rose-50 text-gray-400 text-xs">—</td>

                            <!-- Tổng chi phí VND -->
                            <td class="px-2 py-2 text-right border border-gray-400 font-bold bg-yellow-100" x-text="formatNumber(total_costs)"></td>

                            <!-- Lợi nhuận sau chi phí VND -->
                            <td class="px-2 py-2 text-right border border-gray-400 font-bold bg-gray-100" 
                                :class="net_profit < 0 ? 'text-red-700' : 'text-green-700'"
                                x-text="formatNumber(net_profit)"></td>
                            <!-- Lợi nhuận sau chi phí % -->
                            <td class="px-2 py-2 text-center border border-gray-400 font-bold bg-gray-100" 
                                :class="net_profit < 0 ? 'text-red-700' : 'text-green-700'"
                                x-text="margin_p + '%'"></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-800 text-white font-bold text-xs sticky bottom-0">
                    <tr>
                        <td colspan="10" class="px-2 py-3 text-right uppercase tracking-wider">Tổng cộng (Đơn hàng):</td>
                        <td class="px-2 py-3 text-right bg-amber-900 text-amber-200 font-bold" title="Tổng giá đầu vào (VND)" x-text="formatNumber(global_cost)"></td>
                        <td class="px-2 py-3 text-right"></td> {{-- Giá bán lẻ --}}
                        <td class="px-2 py-3 text-right bg-blue-900 font-bold" title="Tổng doanh số bán (VND)" x-text="formatNumber(global_revenue)"></td>
                        <td class="px-2 py-3 text-right" x-text="formatNumber(global_revenue * (1 - {{ $sale->discount ?? 0 }} / 100) - global_cost)"></td>
                        <td class="px-2 py-3 text-center" x-text="(global_revenue > 0 ? (((global_revenue * (1 - {{ $sale->discount ?? 0 }} / 100)) - global_cost) / (global_revenue * (1 - {{ $sale->discount ?? 0 }} / 100)) * 100).toFixed(1) : 0) + '%'"></td>
                        
                        {{-- Tổng từng cột chi phí (cùng điều kiện hiển thị với header) --}}
                        @if($hasFinanceCost)
                        <td class="px-2 py-3 text-right" title="Tổng Chi phí Tài chính" x-text="formatNumber(col_totals.finance_v)"></td>
                        @endif
                        @if($hasOverdueInterest)
                        <td class="px-2 py-3 text-right" title="Tổng Lãi vay phát sinh do nợ quá hạn" x-text="formatNumber(col_totals.overdue_v)"></td>
                        @endif
                        @if($hasManagementCost)
                        <td class="px-2 py-3 text-right" title="Tổng Chi phí Quản lí, Back Office & kỹ thuật" x-text="formatNumber(col_totals.mgmt_v)"></td>
                        @endif
                        @if($hasSupport247)
                        <td class="px-2 py-3 text-right" title="Tổng 24x7 Support cost" x-text="formatNumber(col_totals.support_v)"></td>
                        @endif
                        @if($hasOtherSupport)
                        <td class="px-2 py-3 text-right" title="Tổng Other Support" x-text="formatNumber(col_totals.other_v)"></td>
                        @endif
                        @if($hasTechnicalPoc)
                        <td class="px-2 py-3 text-right" title="Tổng Technical support/POC" x-text="formatNumber(col_totals.poc_v)"></td>
                        @endif
                        @if($hasImplementation)
                        <td class="px-2 py-3 text-right" title="Tổng Chi phí triển khai hợp đồng" x-text="formatNumber(col_totals.imp_v)"></td>
                        @endif
                        @if($hasContractorTax)
                        <td class="px-2 py-3 text-right" title="Tổng Thuế nhà thầu" x-text="formatNumber(col_totals.tax_v)"></td>
                        @endif
                        @if($hasCloudTax)
                        <td class="px-2 py-3 text-right" title="Tổng Thuế cloud" x-text="formatNumber(col_totals.cloud_tax_v)"></td>
                        @endif
                        @foreach($extraExpenses->values() as $eIdx => $extra)
                        <td class="px-2 py-3 text-right" title="Tổng {{ $extra->type }}" x-text="formatNumber(col_totals.extra_vals[{{ $eIdx }}] || 0)"></td>
                        @endforeach
                        <td x-show="hasPnlExtraColumn" x-cloak class="px-2 py-3 text-right bg-rose-600" :title="pnlExtraCostsTitle" x-text="formatNumber(totalPnlExtraCosts)"></td>

                        <td class="px-2 py-3 text-right bg-yellow-600" :title="hasPnlExtraColumn ? 'Tổng chi phí các dòng ' + formatNumber(col_totals.total_costs) + ' + Chi phí bổ sung P&L ' + formatNumber(totalPnlExtraCosts) : 'Tổng chi phí (VND)'" x-text="formatNumber(col_totals.total_costs + totalPnlExtraCosts)"></td>
                        
                        <td class="px-2 py-3 text-right bg-green-700" x-text="formatNumber(global_profit)">{{ number_format($sale->margin) }}</td>
                        <td class="px-2 py-3 text-center bg-green-700" x-text="global_margin_p + '%'">{{ number_format($sale->exactMarginPercent(), 1) }}%</td>
                    </tr>
                </tfoot>

            </table>
        </div>


        <!-- PNL Extra Costs Section -->
        <div class="mt-4 p-4 bg-rose-50/50 rounded-lg border border-rose-200">
            <div class="flex justify-between items-center mb-3">
                <h4 class="text-xs font-semibold text-rose-700 uppercase flex items-center gap-1.5">
                    <i class="fas fa-coins"></i> Chi phí bổ sung P&L
                </h4>
                @if($pnlEditable)
                <div class="flex items-center gap-2">
                    <span class="text-xs text-rose-600 font-medium mr-2">Nhấn lưu chi phí để cập nhật chi phí bảng P&L</span>
                    <button type="submit" form="pnlForm"
                            class="inline-flex items-center px-3 py-1.5 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors text-xs font-medium shadow-sm">
                        <i class="fas fa-save mr-1.5"></i> Lưu chi phí
                    </button>
                    <button type="button" @click="addPnlExpense()"
                            class="inline-flex items-center px-3 py-1.5 bg-rose-100 text-rose-700 rounded-lg hover:bg-rose-200 transition-colors text-xs font-medium">
                        <i class="fas fa-plus mr-1.5"></i> Thêm chi phí
                    </button>
                </div>
                @endif
            </div>

            {{-- Header --}}
            <div class="hidden md:grid grid-cols-12 gap-2 px-3 py-2 bg-rose-100 border border-rose-200 rounded-t-lg text-[10px] font-bold text-rose-800 uppercase">
                <div class="col-span-3">Tên chi phí</div>
                <div class="col-span-2 text-center">Kiểu nhập</div>
                <div class="col-span-2 text-center">Tỷ lệ / Giá trị</div>
                <div class="col-span-3 text-right">Thành tiền (VND)</div>
                <div class="col-span-1 text-center">Ghi chú</div>
                <div class="col-span-1 text-center"><i class="fas fa-cog"></i></div>
            </div>

            {{-- Expense rows --}}
            <div class="border-x border-b border-rose-200 rounded-b-lg divide-y divide-rose-100">
                <template x-for="(exp, idx) in pnl_extra_costs.filter(e => !e.is_standard && !standard_types.includes(e.type))" :key="exp.id || idx">
                    <div class="px-3 py-2 hover:bg-rose-50 transition-colors"
                         :class="idx % 2 === 0 ? 'bg-white' : 'bg-rose-50/30'">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                            {{-- Tên chi phí --}}
                            <div class="col-span-3">
                                <label class="block md:hidden text-xs font-medium text-gray-600 mb-1">Tên chi phí</label>
                                <template x-if="exp.is_new">
                                    <div>
                                        <div x-show="!exp.is_custom">
                                            <select x-model="exp.type"
                                                    class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-rose-400 bg-white"
                                                    @change="if(exp.type === '__custom__') { exp.is_custom = true; exp.type = ''; $nextTick(() => { $el.closest('.col-span-3').querySelector('input[type=text]')?.focus(); }) }">
                                                <option value="">-- Chọn loại chi phí --</option>
                                                <template x-for="stype in pnl_suggested_types" :key="stype">
                                                    <option :value="stype" x-text="stype"></option>
                                                </template>
                                                <option value="__custom__">✏️ Nhập tên khác...</option>
                                            </select>
                                        </div>
                                        <div x-show="exp.is_custom" class="relative">
                                            <input x-ref="customType"
                                                   type="text" x-model="exp.type" placeholder="Nhập tên chi phí..."
                                                   class="w-full border border-gray-300 rounded-lg pl-2 pr-8 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-rose-400 bg-white">
                                            <button type="button" @click="exp.is_custom = false; exp.type = '';"
                                                    class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-rose-500 transition-colors"
                                                    title="Chọn từ danh sách">
                                                <i class="fas fa-list text-xs"></i>
                                            </button>
                                        </div>
                                    </div>
                                </template>
                                <template x-if="!exp.is_new">
                                    <div class="flex items-center gap-2 py-1.5">
                                        <span class="text-xs font-medium text-gray-800" x-text="exp.type"></span>
                                        <span x-show="isColumnExpense(exp)" 
                                              class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-semibold bg-blue-50 text-blue-600 border border-blue-100 whitespace-nowrap"
                                              title="Chi phí này cũng hiển thị như cột trong bảng P&L phía trên">
                                            <i class="fas fa-link mr-0.5"></i> Liên kết P&L
                                        </span>
                                    </div>
                                </template>
                            </div>

                            {{-- Kiểu nhập --}}
                            <div class="col-span-2">
                                <label class="block md:hidden text-xs font-medium text-gray-600 mb-1">Kiểu nhập</label>
                                <select x-model="exp.input_mode" @change="recalcPnlExpense(exp)"
                                        {{ !$pnlEditable ? 'disabled' : '' }}
                                        class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-rose-400 bg-white cursor-pointer {{ !$pnlEditable ? 'bg-gray-50' : '' }}">
                                    <option value="percent">% (Phần trăm)</option>
                                    <option value="fixed">VND (Số tiền)</option>
                                </select>
                            </div>

                            {{-- Giá trị --}}
                            <div class="col-span-2">
                                <label class="block md:hidden text-xs font-medium text-gray-600 mb-1">Giá trị</label>
                                <div class="relative">
                                    <input type="text" inputmode="numeric"
                                           x-model="exp.input_value"
                                           @input="recalcPnlExpense(exp)"
                                           @blur="exp.input_value = parseFloat(((exp.input_value !== null && exp.input_value !== undefined) ? exp.input_value : '0').toString().replace(/,/g, '')) || 0; recalcPnlExpense(exp)"
                                           :placeholder="exp.input_mode === 'percent' ? '0.0' : '0'"
                                           {{ !$pnlEditable ? 'readonly' : '' }}
                                           class="w-full border border-gray-300 rounded-lg pl-3 pr-8 py-1.5 text-xs text-right focus:outline-none focus:ring-2 focus:ring-rose-400 {{ !$pnlEditable ? 'bg-gray-50' : '' }}">
                                    <span class="absolute right-2 top-1/2 -translate-y-1/2 text-[10px] text-gray-400"
                                          x-text="exp.input_mode === 'percent' ? '%' : '₫'"></span>
                                </div>
                            </div>

                            {{-- Thành tiền --}}
                            <div class="col-span-3">
                                <label class="block md:hidden text-xs font-medium text-gray-600 mb-1">Thành tiền</label>
                                <div class="text-right font-semibold text-xs px-2 py-1.5 bg-white rounded-lg border border-rose-100"
                                     :class="exp.calculated_amount > 0 ? 'text-rose-700' : 'text-gray-400'">
                                    <span x-text="formatNumber(exp.calculated_amount) + ' ₫'"></span>
                                </div>
                            </div>

                            {{-- Ghi chú --}}
                            <div class="col-span-1">
                                <input type="text" x-model="exp.description" placeholder="..."
                                       {{ !$pnlEditable ? 'readonly' : '' }}
                                       class="w-full border border-gray-200 rounded px-1 py-1 text-[10px] {{ !$pnlEditable ? 'bg-gray-50' : '' }}">
                            </div>

                            {{-- Xóa --}}
                            <div class="col-span-1 flex justify-center">
                                @if($pnlEditable)
                                <button type="button" @click="removePnlExpense(exp)"
                                        class="p-1.5 text-red-400 hover:text-red-600 hover:bg-red-100 rounded-lg transition-colors" title="Xóa chi phí">
                                    <i class="fas fa-trash-alt text-xs"></i>
                                </button>
                                @endif
                            </div>
                        </div>

                        {{-- Hidden inputs for form submission --}}
                        <div x-show="exp.is_new">
                            <input type="hidden" :name="'new_expenses['+idx+'][type]'" :value="exp.type" :disabled="!exp.is_new">
                            <input type="hidden" :name="'new_expenses['+idx+'][input_mode]'" :value="exp.input_mode" :disabled="!exp.is_new">
                            <input type="hidden" :name="'new_expenses['+idx+'][percent_value]'" :value="cleanMoneyString(exp.input_mode === 'percent' ? exp.input_value : 0)" :disabled="!exp.is_new">
                            <input type="hidden" :name="'new_expenses['+idx+'][amount]'" :value="cleanMoneyString(exp.input_mode === 'fixed' ? exp.input_value : exp.calculated_amount)" :disabled="!exp.is_new">
                            <input type="hidden" :name="'new_expenses['+idx+'][description]'" :value="exp.description || ''" :disabled="!exp.is_new">
                        </div>
                        <div x-show="!exp.is_new && exp.id">
                            <input type="hidden" :name="'pnl_extra_expenses['+idx+'][id]'" :value="exp.id" :disabled="exp.is_new || !exp.id">
                            <input type="hidden" :name="'pnl_extra_expenses['+idx+'][input_mode]'" :value="exp.input_mode" :disabled="exp.is_new || !exp.id">
                            <input type="hidden" :name="'pnl_extra_expenses['+idx+'][percent_value]'" :value="cleanMoneyString(exp.input_mode === 'percent' ? exp.input_value : 0)" :disabled="exp.is_new || !exp.id">
                            <input type="hidden" :name="'pnl_extra_expenses['+idx+'][amount]'" :value="cleanMoneyString(exp.input_mode === 'fixed' ? exp.input_value : exp.calculated_amount)" :disabled="exp.is_new || !exp.id">
                            <input type="hidden" :name="'pnl_extra_expenses['+idx+'][description]'" :value="exp.description || ''" :disabled="exp.is_new || !exp.id">
                        </div>
                    </div>
                </template>

                {{-- Empty state --}}
                <div x-show="pnl_extra_costs.filter(e => !e.is_standard && !standard_types.includes(e.type)).length === 0" class="px-3 py-6 text-center text-gray-400 text-xs">
                    <i class="fas fa-inbox text-xl mb-2"></i>
                    <p>Chưa có chi phí bổ sung. Nhấn "+ Thêm chi phí" để thêm.</p>
                </div>
            </div>

            {{-- Total --}}
            <div x-show="pnl_extra_costs.filter(e => !e.is_standard && !standard_types.includes(e.type)).length > 0" class="mt-3 flex justify-between items-center px-3 py-2.5 bg-rose-100 rounded-lg border border-rose-200">
                <span class="text-xs font-bold text-rose-800 uppercase">Tổng chi phí bổ sung:</span>
                <span class="text-sm font-bold text-rose-800" x-text="formatNumber(allPnlExtraCostsDisplayTotal) + ' ₫'"></span>
            </div>

            {{-- Net profit after extra costs --}}
            <div x-show="pnl_extra_costs.filter(e => !e.is_standard && !standard_types.includes(e.type)).length > 0" class="mt-2 flex justify-between items-center px-3 py-2 bg-gray-800 rounded-lg">
                <span class="text-xs font-bold text-white uppercase">Lợi nhuận ròng sau chi phí bổ sung:</span>
                <div class="flex items-center gap-3">
                    <span class="text-sm font-bold" :class="global_profit >= 0 ? 'text-green-400' : 'text-red-400'" x-text="formatNumber(global_profit) + ' ₫'"></span>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded" :class="global_profit >= 0 ? 'bg-green-900 text-green-300' : 'bg-red-900 text-red-300'" x-text="global_margin_p + '%'"></span>
                </div>
            </div>
        </div>

        <!-- PNL Approval Attachments Section -->
        <div class="mt-4 p-4 bg-white rounded-lg border border-gray-200">
            <h4 class="text-xs font-semibold text-gray-500 uppercase mb-3">
                <i class="fas fa-paperclip mr-1"></i> Hồ sơ đính kèm phê duyệt P&L
            </h4>

            <!-- Danh sách file đã upload (chỉ hiện file nháp chưa gửi duyệt) -->
            @php
                $currentPnlAttachments = $sale->pnlAttachments->where('approval_history_id', null);
            @endphp
            @if($currentPnlAttachments->isNotEmpty())
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 mb-4">
                    @foreach($currentPnlAttachments as $attachment)
                        <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg border border-gray-200 hover:bg-gray-100 transition duration-150">
                            <div class="flex items-center gap-3 overflow-hidden">
                                <span class="text-xl flex-shrink-0">
                                    <i class="{{ $attachment->file_icon }}"></i>
                                </span>
                                <div class="overflow-hidden">
                                    <a href="{{ route('sales.pnl-attachments.download', [$sale, $attachment]) }}" 
                                       class="text-xs font-semibold text-indigo-600 hover:text-indigo-900 truncate block" 
                                       title="Tải xuống: {{ $attachment->file_name }}">
                                        {{ $attachment->file_name }}
                                    </a>
                                    <span class="text-[10px] text-gray-400 block">{{ $attachment->file_size_human }} — bởi {{ $attachment->uploader->name ?? 'N/A' }}</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" 
                                        onclick="openFilePreviewModal('{{ route('sales.pnl-attachments.preview', [$sale, $attachment]) }}', '{{ $attachment->file_name }}')"
                                        class="text-gray-400 hover:text-indigo-600 p-1 rounded transition duration-150"
                                        title="Xem trước">
                                    <i class="fas fa-eye text-xs"></i>
                                </button>
                                @if($pnlEditable)
                                    <button type="button" 
                                            onclick="deletePnlAttachment('{{ route('sales.pnl-attachments.delete', [$sale, $attachment]) }}', this)"
                                            class="text-gray-400 hover:text-red-600 p-1 rounded transition duration-150"
                                            title="Xóa file">
                                        <i class="fas fa-trash-alt text-xs"></i>
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-xs text-gray-400 italic mb-3">Chưa có tài liệu đính kèm.</p>
            @endif

            <!-- Khu vực tải lên file mới (chỉ hiện khi chỉnh sửa được) -->
            @if($pnlEditable)
                <div class="pnl-upload-zone border-2 border-dashed border-gray-300 rounded-lg p-6 hover:bg-indigo-50/30 hover:border-indigo-400 transition cursor-pointer flex flex-col items-center justify-center gap-2"
                     onclick="document.getElementById('pnlAttachmentsInput').click()">
                    <i class="fas fa-cloud-upload-alt text-3xl text-gray-400 hover:text-indigo-500 transition"></i>
                    <p class="text-xs font-semibold text-gray-600">Kéo thả file hoặc <span class="text-indigo-600 hover:underline">chọn file từ máy tính</span> để đính kèm</p>
                    <p class="text-[10px] text-gray-400">Hỗ trợ file: PDF, Word, Excel, PowerPoint, Zip, Rar, Hình ảnh (Tối đa 20MB/file)</p>
                    <input type="file" name="pnl_attachments[]" multiple data-accumulate-files class="hidden" id="pnlAttachmentsInput">
                </div>
            @endif
        </div>

    </form>
    <div class="p-6 bg-gray-50 border-t border-gray-200" x-data="{ showRejectForm: false, showRevisionForm: false }">
            {{-- Lịch sử duyệt P&L --}}
            @php
                $pnlHistory = \App\Models\ApprovalHistory::where('document_type', 'sale_pnl')
                    ->where('document_id', $sale->id)
                    ->where(function ($q) {
                        $q->where('action', '!=', 'submitted')
                          ->orWhere(function ($sub) {
                              $sub->where('action', 'submitted')
                                  ->whereNotNull('comment')
                                  ->where('comment', '!=', '')
                                  ->where('comment', '!=', 'Gửi duyệt P&L');
                          });
                    })
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->get();
            @endphp

            @if($pnlHistory->isNotEmpty())
            <div class="mb-4 p-4 bg-white rounded-lg border border-gray-200">
                <h4 class="text-xs font-semibold text-gray-500 uppercase mb-2"><i class="fas fa-history mr-1"></i> Lịch sử duyệt P&L</h4>
                <div class="space-y-3">
                    @foreach($pnlHistory as $h)
                    <div class="flex items-start gap-3 text-xs border-b border-gray-100 pb-3 last:border-b-0 last:pb-0">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5
                            {{ $h->action === 'approved' ? 'bg-green-100 text-green-600' : ($h->action === 'rejected' ? 'bg-red-100 text-red-600' : ($h->action === 'need_revision' ? 'bg-amber-100 text-amber-600' : ($h->action === 'pending' ? 'bg-yellow-100 text-yellow-600' : ($h->action === 'submitted' ? 'bg-indigo-100 text-indigo-600' : 'bg-gray-100 text-gray-500')))) }}">
                            <i class="fas fa-{{ $h->action === 'approved' ? 'check' : ($h->action === 'rejected' ? 'times' : ($h->action === 'need_revision' ? 'pen' : ($h->action === 'pending' ? 'clock' : ($h->action === 'submitted' ? 'paper-plane' : 'forward')))) }} text-[10px]"></i>
                        </span>
                        <div class="flex-1">
                            <div class="flex items-center flex-wrap gap-1.5">
                                @if($h->action === 'submitted')
                                    <span class="font-semibold text-indigo-800">Phản hồi từ Sales</span>
                                    <span class="px-1.5 py-0.5 text-[9px] font-semibold bg-indigo-50 text-indigo-700 rounded border border-indigo-200">Gửi lại duyệt</span>
                                @else
                                    <span class="font-semibold text-gray-800">Cấp {{ $h->level }}: {{ $h->level_name }}</span>
                                @endif
                                @if($h->action === 'approved')
                                    <span class="px-1.5 py-0.5 text-[9px] font-semibold bg-green-50 text-green-700 rounded border border-green-200">Đã duyệt</span>
                                @elseif($h->action === 'rejected')
                                    <span class="px-1.5 py-0.5 text-[9px] font-semibold bg-red-50 text-red-700 rounded border border-red-200">Từ chối</span>
                                @elseif($h->action === 'need_revision')
                                    <span class="px-1.5 py-0.5 text-[9px] font-semibold bg-amber-50 text-amber-700 rounded border border-amber-200">Yêu cầu chỉnh sửa</span>
                                @elseif($h->action === 'pending')
                                    <span class="px-1.5 py-0.5 text-[9px] font-semibold bg-yellow-50 text-yellow-700 rounded border border-yellow-200">Chờ duyệt</span>
                                @elseif($h->action === 'adjusted')
                                    <span class="px-1.5 py-0.5 text-[9px] font-semibold bg-purple-50 text-purple-700 rounded border border-purple-200">Điều chỉnh sau duyệt</span>
                                @endif
                                <span class="text-gray-400">—</span>
                                <span class="text-gray-600 font-medium">{{ $h->approver_name }}</span>
                                @if($h->action_at)
                                    <span class="text-gray-400 text-[10px]">({{ $h->action_at->format('d/m/Y H:i') }})</span>
                                @endif
                            </div>
                            @if($h->comment)
                                <div class="italic text-gray-500 mt-1 bg-gray-50 p-2 rounded border border-gray-100">"{{ $h->comment }}"</div>
                            @endif

                            @if($h->pnlAttachments && $h->pnlAttachments->isNotEmpty())
                                <div class="mt-2 pl-2 border-l-2 border-indigo-200">
                                    <p class="text-[10px] text-gray-400 font-semibold uppercase tracking-wider mb-1">Tài liệu đã gửi kèm:</p>
                                    <div class="flex flex-wrap gap-2">
                                        @foreach($h->pnlAttachments as $att)
                                            <div class="inline-flex items-center gap-2 bg-indigo-50/50 hover:bg-indigo-50 border border-indigo-100 text-indigo-950 rounded px-2.5 py-1 text-[11px] transition">
                                                <i class="{{ $att->file_icon }}"></i>
                                                <span class="font-medium truncate max-w-[180px]" title="{{ $att->file_name }}">{{ $att->file_name }}</span>
                                                <span class="text-gray-400 text-[10px]">({{ $att->file_size_human }})</span>
                                                <div class="flex items-center gap-2 ml-1 border-l border-indigo-200 pl-2">
                                                    <!-- Preview -->
                                                    <a href="javascript:void(0)" 
                                                       onclick="openFilePreviewModal('{{ route('sales.pnl-attachments.preview', [$sale, $att]) }}', '{{ $att->file_name }}')"
                                                       class="text-indigo-600 hover:text-indigo-900 transition flex items-center" 
                                                       title="Xem trực tiếp">
                                                        <i class="fas fa-eye text-xs"></i>
                                                    </a>
                                                    <!-- Download -->
                                                    <a href="{{ route('sales.pnl-attachments.download', [$sale, $att]) }}" 
                                                       class="text-indigo-600 hover:text-indigo-900 transition flex items-center" 
                                                       title="Tải về máy">
                                                        <i class="fas fa-download text-xs"></i>
                                                    </a>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                    @endforeach

                    {{-- Các cấp sẽ phải duyệt tiếp theo (tính theo giá trị đơn & cấu hình quy trình hiện tại) --}}
                    @php
                        $upcomingPnlLevels = collect();
                        $pendingPnlHistory = $pnlHistory->where('action', 'pending')->sortBy('level')->first();
                        $pnlWorkflow = $pendingPnlHistory ? \App\Models\ApprovalWorkflow::getForDocumentType('sale_pnl') : null;
                        if ($pnlWorkflow) {
                            $approvalService = app(\App\Services\ApprovalService::class);
                            $cursorLevel = (int) $pendingPnlHistory->level;
                            while ($nextPnlLevel = $approvalService->findNextApplicableLevel($pnlWorkflow, $cursorLevel, (float) ($sale->total ?? 0), $sale)) {
                                $upcomingPnlLevels->push($nextPnlLevel);
                                $cursorLevel = $nextPnlLevel->level;
                            }
                        }
                    @endphp
                    @foreach($upcomingPnlLevels as $lv)
                    <div class="flex items-start gap-3 text-xs border-b border-gray-100 pb-3 last:border-b-0 last:pb-0 opacity-70">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5 bg-gray-100 text-gray-400">
                            <i class="fas fa-hourglass-start text-[10px]"></i>
                        </span>
                        <div class="flex-1">
                            <div class="flex items-center flex-wrap gap-1.5">
                                <span class="font-semibold text-gray-600">Cấp {{ $lv->level }}: {{ $lv->name }}</span>
                                <span class="px-1.5 py-0.5 text-[9px] font-semibold bg-gray-50 text-gray-500 rounded border border-gray-200">Chưa đến lượt</span>
                                <span class="text-gray-400">—</span>
                                <span class="text-gray-500">{{ $lv->approver_label }}</span>
                            </div>
                            @if(!$lv->is_required && $lv->min_amount)
                                <div class="text-[10px] text-gray-400 mt-0.5">Áp dụng do giá trị đơn ({{ number_format($sale->total ?? 0) }}) ≥ {{ number_format($lv->min_amount) }}</div>
                            @endif
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Bank Guarantee & Payment Term Card for Sales & Accountant --}}
            <div class="bg-gradient-to-r from-amber-50/80 via-white to-indigo-50/80 border border-amber-200/90 rounded-xl p-4 shadow-xs mb-2">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 pb-3 border-b border-amber-200/60">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-amber-500 text-white font-bold shadow-xs">
                            <i class="fas fa-shield-alt"></i>
                        </span>
                        <div>
                            <h4 class="text-sm font-bold text-gray-900">Bảo lãnh thanh toán (Bank Guarantee) & Điều khoản thanh toán</h4>
                            <p class="text-xs text-gray-600">Xác nhận thông tin bảo lãnh ngân hàng trước khi gửi duyệt P&L để Kế toán theo dõi</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold text-gray-700">Payment Term hiện tại:</span>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold bg-indigo-100 text-indigo-900 border border-indigo-300">
                            <i class="fas fa-file-invoice-dollar text-indigo-600"></i> {{ $sale->payment_term_summary }}
                        </span>
                    </div>
                </div>

                <div class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-4 items-center">
                    <label class="flex items-center gap-2.5 text-sm font-bold text-amber-950 cursor-pointer select-none">
                        <input type="hidden" name="has_bank_guarantee" value="0" form="pnlForm">
                        <input type="checkbox" name="has_bank_guarantee" id="pnl_has_bank_guarantee" form="pnlForm" value="1" 
                               {{ old('has_bank_guarantee', $sale->has_bank_guarantee) ? 'checked' : '' }}
                               {{ !$pnlEditable ? 'disabled' : '' }}
                               class="w-4 h-4 text-amber-600 border-amber-300 rounded focus:ring-amber-500">
                        <span>Deal có bảo lãnh thanh toán (Bank Guarantee)</span>
                    </label>
                    <div>
                        <input type="text" name="bank_guarantee_note" id="pnl_bank_guarantee_note" form="pnlForm"
                               value="{{ old('bank_guarantee_note', $sale->bank_guarantee_note) }}" maxlength="1000"
                               placeholder="Ghi chú / Số bảo lãnh ngân hàng (nếu có)..."
                               {{ !$pnlEditable ? 'disabled' : '' }}
                               class="w-full text-xs rounded-lg border border-amber-200 bg-white px-3 py-2 focus:ring-1 focus:ring-amber-500 focus:border-amber-500">
                    </div>
                </div>
            </div>

            {{-- Low Margin Warning right above Approval Action buttons --}}
            @if($hasLowMarginWarning && $isBodOrLegalOrAdmin)
                <div class="mb-3 p-3 rounded-lg border border-rose-300 bg-rose-50 text-rose-900 text-xs flex items-center justify-between gap-3 shadow-xs">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-exclamation-circle text-rose-600 text-base flex-shrink-0"></i>
                        <span>
                            <strong>Lưu ý khi duyệt P&L:</strong> Đơn hàng <strong>{{ $dealCategoryName }}</strong> có margin hiện tại là <strong class="text-rose-700 font-bold">{{ number_format($saleMarginPercent, 1) }}%</strong> (thấp hơn chuẩn tối thiểu {{ number_format($marginThreshold, 1) }}%). Quý vị vẫn có quyền phê duyệt nếu chấp thuận.
                        </span>
                    </div>
                    <span class="px-2.5 py-1 rounded bg-rose-200 text-rose-900 font-bold whitespace-nowrap text-[11px] border border-rose-300">
                        Margin: {{ number_format($saleMarginPercent, 1) }}% &lt; {{ number_format($marginThreshold, 1) }}%
                    </span>
                </div>
            @endif

            {{-- Action buttons --}}
            <div class="flex flex-wrap items-center gap-3">
                @if($canAdjustApprovedPnl)
                    <div class="w-full p-3 bg-purple-50 border border-purple-200 rounded-lg">
                        <p class="text-xs text-purple-900 mb-2">
                            <i class="fas fa-user-shield mr-1"></i>
                            <strong>Chế độ Quản trị viên:</strong> P&L đã duyệt vẫn giữ trạng thái <strong>Đã duyệt</strong> sau khi lưu.
                            Margin, chi phí đơn hàng, Hãng trên Yêu cầu đặt hàng (chưa đặt PO), giá trên PO chưa đặt và Theo dõi doanh số sẽ được cập nhật theo.
                        </p>
                        <label for="pnl_adjust_reason" class="block text-xs font-medium text-purple-800 mb-1">Lý do điều chỉnh (bắt buộc):</label>
                        <textarea name="pnl_adjust_reason" id="pnl_adjust_reason" form="pnlForm" rows="2" required maxlength="1000"
                                  placeholder="VD: Cập nhật lại discount theo xác nhận mới của hãng..."
                                  class="w-full border border-purple-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-400">{{ old('pnl_adjust_reason') }}</textarea>
                    </div>
                    <button type="submit" form="pnlForm"
                        class="inline-flex items-center px-4 py-2 bg-purple-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-purple-700 transition ease-in-out duration-150 cursor-pointer">
                        <i class="fas fa-save mr-2"></i> Lưu điều chỉnh P&L
                    </button>
                @elseif($sale->status !== 'cancelled' && $pnlEditable)
                    <button type="submit" form="pnlForm" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700 transition ease-in-out duration-150 cursor-pointer">
                        <i class="fas fa-save mr-2"></i> Lưu nháp P&L
                    </button>

                    @if($sale->pl_status !== null)
                        <button type="button" onclick="submitPnlFormAction('{{ route('sales.submitPnL', $sale) }}', 'Gửi duyệt P&L này?')"
                            class="inline-flex items-center px-4 py-2 bg-green-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-green-700 transition ease-in-out duration-150 cursor-pointer">
                            <i class="fas fa-paper-plane mr-2"></i> {{ in_array($sale->pl_status, ['rejected', 'need_revision']) ? 'Gửi duyệt lại P&L' : 'Gửi duyệt P&L' }}
                        </button>
                    @endif
                @endif

                @if($sale->pl_status === 'pending' && $sale->status !== 'cancelled')
                    @php
                        // Chỉ hiện nút duyệt nếu user này đúng là người được cấu hình duyệt
                        $pnlWorkflow  = \App\Models\ApprovalWorkflow::getForDocumentType('sale_pnl');
                        $pnlNextLevel = null;
                        $canApprovePnl = false;
                        if ($pnlWorkflow) {
                            $pendingHist = \App\Models\ApprovalHistory::where('document_type', 'sale_pnl')
                                ->where('document_id', $sale->id)
                                ->where('action', 'pending')
                                ->orderBy('level')
                                ->first();
                            if ($pendingHist) {
                                $pnlNextLevel = $pnlWorkflow->levels()->where('level', $pendingHist->level)->first();
                                if ($pnlNextLevel) {
                                    $canApprovePnl = $pnlNextLevel->canApprove(auth()->user(), $sale->total ?? 0);
                                }
                            }
                        }
                    @endphp

                    @if($canApprovePnl)
                    {{-- Approve (BOD-PNL2-004: cho phép nhập ghi chú duyệt không bắt buộc) --}}
                    <form action="{{ route('sales.approvePnL', $sale) }}" method="POST" class="inline-flex flex-wrap items-center gap-2" id="approveForm">
                        @csrf
                        <input type="text" name="comment" id="approveComment" maxlength="500"
                            placeholder="Ghi chú duyệt (không bắt buộc)..."
                            class="border border-blue-200 rounded-md px-3 py-1.5 text-xs w-64 focus:outline-none focus:ring-2 focus:ring-blue-400 bg-white">
                        <button type="submit"
                            class="inline-flex items-center px-4 py-2 bg-blue-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-700 transition ease-in-out duration-150">
                            <i class="fas fa-check mr-2"></i> Duyệt P&L
                        </button>
                    </form>

                    {{-- Reject --}}
                    <button type="button" @click="showRejectForm = !showRejectForm; showRevisionForm = false"
                        class="inline-flex items-center px-4 py-2 bg-red-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-red-700 transition ease-in-out duration-150">
                        <i class="fas fa-times mr-2"></i> Từ chối
                    </button>

                    {{-- Request Revision --}}
                    <button type="button" @click="showRevisionForm = !showRevisionForm; showRejectForm = false"
                        class="inline-flex items-center px-4 py-2 bg-amber-500 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-amber-600 transition ease-in-out duration-150">
                        <i class="fas fa-pen mr-2"></i> Yêu cầu chỉnh sửa
                    </button>

                    {{-- Reject Form --}}
                    <div x-show="showRejectForm" x-transition class="w-full mt-2 p-3 bg-red-50 border border-red-200 rounded-lg">
                        <form action="{{ route('sales.rejectPnL', $sale) }}" method="POST">
                            @csrf
                            <label class="block text-xs font-medium text-red-700 mb-1">Lý do từ chối (bắt buộc):</label>
                            <textarea name="comment" rows="2" required placeholder="Nhập lý do từ chối..."
                                class="w-full border border-red-300 rounded-lg px-3 py-2 text-sm mb-2 focus:outline-none focus:ring-2 focus:ring-red-400"></textarea>
                            <button type="submit" class="px-4 py-1.5 bg-red-600 text-white rounded-lg text-xs hover:bg-red-700">
                                Xác nhận từ chối
                            </button>
                        </form>
                    </div>

                    {{-- Revision Form --}}
                    <div x-show="showRevisionForm" x-transition class="w-full mt-2 p-3 bg-amber-50 border border-amber-200 rounded-lg">
                        <form action="{{ route('sales.requestRevisionPnL', $sale) }}" method="POST">
                            @csrf
                            <label class="block text-xs font-medium text-amber-700 mb-1">Nội dung cần chỉnh sửa (bắt buộc):</label>
                            <textarea name="comment" rows="2" required placeholder="Mô tả những điểm cần chỉnh sửa..."
                                class="w-full border border-amber-300 rounded-lg px-3 py-2 text-sm mb-2 focus:outline-none focus:ring-2 focus:ring-amber-400"></textarea>
                            <button type="submit" class="px-4 py-1.5 bg-amber-500 text-white rounded-lg text-xs hover:bg-amber-600">
                                Gửi yêu cầu chỉnh sửa
                            </button>
                        </form>
                    </div>
                    @else
                    {{-- Người dùng không có quyền → chỉ hiện thông tin --}}
                    <div class="text-xs text-amber-600 flex items-center gap-1.5 px-3 py-2 bg-amber-50 rounded-lg border border-amber-200">
                        <i class="fas fa-clock"></i>
                        Đang chờ duyệt bởi: <strong>{{ $pnlNextLevel?->approver_label ?? 'người được cấu hình' }}</strong>
                    </div>
                    @endif
                @endif
            </div>
        </div>
    </div>

<script>
    function handleSelectedPnlFiles(input) {
        const queue = document.getElementById('pnlFilesQueue');
        const list = document.getElementById('pnlFilesQueueList');
        if (!queue || !list) return;

        list.innerHTML = '';
        if (input.files && input.files.length > 0) {
            queue.classList.remove('hidden');
            Array.from(input.files).forEach((file, index) => {
                let size = file.size;
                let sizeStr = size >= 1048576 ? (size / 1048576).toFixed(1) + ' MB' : (size / 1024).toFixed(1) + ' KB';
                
                const item = document.createElement('div');
                item.className = 'flex items-center justify-between p-2 bg-indigo-50 rounded border border-indigo-100 text-xs';
                item.innerHTML = `
                    <div class="flex items-center gap-2 overflow-hidden">
                        <i class="fas fa-file text-indigo-500"></i>
                        <span class="font-medium text-indigo-900 truncate">${file.name}</span>
                        <span class="text-indigo-400 text-[10px]">(${sizeStr})</span>
                    </div>
                    <span class="text-[10px] text-indigo-500 font-semibold uppercase">Sẵn sàng</span>
                `;
                list.appendChild(item);
            });
        } else {
            queue.classList.add('hidden');
        }
    }

    function deletePnlAttachment(url, buttonEl) {
        if (confirm('Bạn chắc chắn muốn xóa tệp đính kèm này?')) {
            buttonEl.disabled = true;
            buttonEl.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i>';
            
            const formData = new FormData();
            formData.append('_method', 'DELETE');
            formData.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));

            fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    buttonEl.closest('.flex.items-center.justify-between').remove();
                } else {
                    alert(data.message || 'Lỗi khi xóa tệp đính kèm.');
                    buttonEl.disabled = false;
                    buttonEl.innerHTML = '<i class="fas fa-trash-alt text-xs"></i>';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Lỗi kết nối hoặc hệ thống.');
                buttonEl.disabled = false;
                buttonEl.innerHTML = '<i class="fas fa-trash-alt text-xs"></i>';
            });
        }
    }
</script>

<style>
    @keyframes pricelistBlink {
        0%, 100% { background-color: #fee2e2; box-shadow: inset 0 0 0 2px #ef4444; }
        50% { background-color: #fecaca; box-shadow: inset 0 0 0 2px transparent; }
    }
    .pricelist-mismatch { animation: pricelistBlink 1s ease-in-out infinite; }
    .pricelist-mismatch input { color: #b91c1c; font-weight: 700; }
    .table-pnl-editor th {
        font-size: 11px;
        padding: 4px 6px;
        white-space: normal;
        line-height: 1.1;
        background-color: #facc15; /* Vibrant yellow-400 */
        color: #000;
        vertical-align: middle;
        text-transform: none;
    }
    .table-pnl-editor td {
        font-size: 11px;
        padding: 2px 8px;
        border-color: #4b5563 !important; /* Darker borders like Excel */
    }
    .table-pnl-editor input {
        text-align: inherit;
        padding: 2px 4px;
        height: 24px;
        background-color: transparent;
        border: 1px solid transparent;
        transition: all 0.2s;
    }
    .table-pnl-editor input:hover {
        border-color: #94a3b8;
        background-color: rgba(255, 255, 255, 0.5);
    }
    .table-pnl-editor input:focus {
        border-color: #3b82f6;
        background-color: #fff;
        box-shadow: none;
        outline: none;
    }
    input::-webkit-outer-spin-button,
    input::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    input[type=number] {
        -moz-appearance: textfield;
    }
    .bg-orange-50 {
        background-color: #fffaf0;
    }
</style>
