<?php

namespace App\Http\Controllers;

use App\Services\BODDashboardService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private BODDashboardService $bodService
    ) {}

    /**
     * Display the BOD Executive Dashboard.
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        // Kỹ sư kỹ thuật không xem Dashboard điều hành của BOD/Manager; chuyển về Dashboard/Ticket kỹ thuật
        if ($user && $user->hasRole('technical_engineer') && !$user->hasAnyRole(['super_admin', 'director', 'sales_manager', 'technical_lead'])) {
            if ($user->can('view_technical_dashboard')) {
                return redirect()->route('technical.dashboard');
            }
            if ($user->can('view_technical_tickets')) {
                return redirect()->route('technical-tickets.index');
            }
        }
        if ($user && !$user->can('view_dashboard')) {
            if ($user->can('view_technical_dashboard')) {
                return redirect()->route('technical.dashboard');
            }
            if ($user->can('view_technical_tickets')) {
                return redirect()->route('technical-tickets.index');
            }
            if ($user->can('view_sales')) {
                return redirect()->route('sales.index');
            }
            if ($user->can('view_customer_debts')) {
                return redirect()->route('customer-debts.index');
            }
        }
        $filters = $request->only([
            'period_type',
            'date_from',
            'date_to',
            'team',
            'sales_id',
            'customer_id',
            'vendor_id',
            'model_code',
            'deal_type',
            'license_vnet',
            'trade_up',
        ]);

        $bodData = $this->bodService->getDashboardData($filters, auth()->user());

        return view('dashboard.bod-overview', $bodData);
    }
}
