<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\ExcelImportController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\DamagedGoodController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\CostFormulaController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\CustomerDebtController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ApprovalWorkflowController;
use App\Http\Controllers\PriceListController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\SupplierQuotationController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\WarrantyController;
use App\Http\Controllers\ShippingAllocationController;
use App\Http\Controllers\PurchaseReportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\FinancialTransactionController;
use App\Http\Controllers\BusinessReportController;
use App\Http\Controllers\BusinessDashboardController;
use App\Http\Controllers\WorkLocationController;
use App\Http\Controllers\SalaryComponentController;
use App\Http\Controllers\EmployeeSalaryComponentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\PayrollController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Redirect root to dashboard
Route::get('/', function () {
    return redirect()->route('dashboard');
});

// All routes require authentication
Route::middleware(['auth'])->group(function () {
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/bod-filter', [\App\Http\Controllers\Api\BODDashboardApiController::class, 'filter'])->name('dashboard.bod-filter');
    Route::get('/dashboard/bod-drill-down', [\App\Http\Controllers\Api\BODDashboardApiController::class, 'drillDown'])->name('dashboard.bod-drill-down');
    Route::get('/dashboard/bod-entity-detail', [\App\Http\Controllers\Api\BODDashboardApiController::class, 'entityDetail'])->name('dashboard.bod-entity-detail');

    // Business Activity Dashboard
    Route::get('/dashboard/business-activity', [BusinessDashboardController::class, 'index'])->name('dashboard.business-activity');
    Route::post('/dashboard/business-activity/export', [BusinessDashboardController::class, 'export'])->name('dashboard.business-activity.export');
    Route::post('/dashboard/business-activity/refresh', [BusinessDashboardController::class, 'refresh'])->name('dashboard.business-activity.refresh');

    // Excel Table Column Filter Distinct Values API
    Route::get('/api/table-column-filter/values', [\App\Http\Controllers\Api\TableColumnFilterApiController::class, 'distinctValues'])->name('api.table-column-filter.values');

    // Sidebar Badges API: xem routes/polling.php

    // Resource routes for CRUD operations
    Route::resource('customers', CustomerController::class);
    Route::get('/ajax/customers/search', [CustomerController::class, 'ajaxSearch'])->name('customers.ajax-search');
    Route::get('/ajax/customers/{customer}/contacts', [CustomerController::class, 'getContacts'])->name('customers.contacts');
    Route::post('/ajax/customers/{customer}/contacts', [CustomerController::class, 'storeContact'])->name('customers.store-contact');
    Route::post('/ajax/customers', [CustomerController::class, 'storeAjax'])->name('customers.store-ajax');
    Route::resource('suppliers', SupplierController::class);
    Route::get('/suppliers/{supplier}/po-config', [SupplierController::class, 'poConfig'])->name('suppliers.po-config');
    Route::put('/suppliers/{supplier}/po-config', [SupplierController::class, 'updatePoConfig'])->name('suppliers.po-config.update');
    Route::resource('employees', EmployeeController::class);
    Route::resource('products', ProductController::class);
    Route::get('/products/{product}/items', [ProductController::class, 'items'])->name('products.items');
    Route::get('/ajax/products/search', [ProductController::class, 'ajaxSearch'])->name('products.ajax-search');
    Route::post('/ajax/products/quick-store', [ProductController::class, 'quickStore'])->name('products.quick-store');
    Route::get('/api/products/search', [ProductController::class, 'apiSearch'])->name('api.products.search');
    Route::get('/api/products/available-stock', [ProductController::class, 'apiSearchAvailableStock'])->name('api.products.available-stock');

    // Export routes
    Route::get('/customers/export/excel', [CustomerController::class, 'export'])->name('customers.export');
    Route::get('/customers/import/template', [CustomerController::class, 'importTemplate'])->name('customers.import.template');
    Route::post('/customers/import', [CustomerController::class, 'import'])->name('customers.import');
    Route::get('/suppliers/export/excel', [SupplierController::class, 'export'])->name('suppliers.export');
    Route::get('/suppliers/import/template', [SupplierController::class, 'importTemplate'])->name('suppliers.import.template');
    Route::post('/suppliers/import', [SupplierController::class, 'import'])->name('suppliers.import');
    Route::get('/employees/export/excel', [EmployeeController::class, 'export'])->name('employees.export');
    Route::get('/employees/import/template', [EmployeeController::class, 'importTemplate'])->name('employees.import.template');
    Route::post('/employees/import', [EmployeeController::class, 'import'])->name('employees.import');
    Route::post('/employees/bulk-assign-roles', [EmployeeController::class, 'bulkAssignRoles'])->name('employees.bulk-assign-roles');
    Route::post('/employees/{employee}/toggle-lock', [EmployeeController::class, 'toggleLock'])->name('employees.toggle-lock');
    Route::get('/products/export/excel', [ProductController::class, 'export'])->name('products.export');
    Route::get('/products/import/template', [ProductController::class, 'importTemplate'])->name('products.import.template');
    Route::post('/products/import', [ProductController::class, 'import'])->name('products.import');
    Route::post('/products/bulk-delete', [ProductController::class, 'bulkDelete'])->name('products.bulk-delete');
    Route::post('/products/delete-import-batch', [ProductController::class, 'deleteImportBatch'])->name('products.delete-import-batch');

    // Excel Import routes
    Route::get('/excel-import/template/{type}', [ExcelImportController::class, 'template'])->name('excel-import.template');
    Route::post('/excel-import', [ExcelImportController::class, 'store'])->name('excel-import.store');
    Route::post('/excel-import/preview', [ExcelImportController::class, 'preview'])->name('excel-import.preview');

    // Import Module Routes (Nhập kho)
    Route::get('/imports/export-misa', [ImportController::class, 'exportMisa'])->name('imports.export-misa');
    Route::get('/imports/export', [ImportController::class, 'export'])->name('imports.export');
    Route::resource('imports', ImportController::class);
    Route::post('/imports/{import}/approve', [ImportController::class, 'approve'])->name('imports.approve');
    Route::post('/imports/{import}/reject', [ImportController::class, 'reject'])->name('imports.reject');
    Route::post('/imports/{import}/po-code', [ImportController::class, 'updatePoCode'])->name('imports.update-po-code');
    Route::get('/imports/{import}/export-misa', [ImportController::class, 'exportMisaSingle'])->name('imports.export-misa-single');
    Route::get('/imports/{import}/print', [ImportController::class, 'print'])->name('imports.print');

    // Export Module Routes (Xuất kho)
    Route::get('/exports/available-items', [ExportController::class, 'getAvailableItems'])->name('exports.available-items');
    Route::get('/exports/export-misa', [ExportController::class, 'exportMisa'])->name('exports.export-misa');
    Route::get('/exports/export', [ExportController::class, 'exportToExcel'])->name('exports.export');
    Route::get('/exports/sale/{sale}', [ExportController::class, 'saleSummary'])->name('exports.sale-summary');
    Route::resource('exports', ExportController::class);
    Route::post('/exports/{export}/approve', [ExportController::class, 'approve'])->name('exports.approve');
    Route::post('/exports/{export}/reject', [ExportController::class, 'reject'])->name('exports.reject');
    Route::post('/exports/{export}/request-export', [ExportController::class, 'requestExport'])->name('exports.request-export');
    Route::post('/exports/{export}/admin-approve', [ExportController::class, 'approveExportByAdmin'])->name('exports.admin-approve');
    Route::post('/exports/{export}/admin-reject', [ExportController::class, 'rejectExportByAdmin'])->name('exports.admin-reject');
    Route::get('/exports/{export}/export-misa-single', [ExportController::class, 'exportMisaSingle'])->name('exports.export-misa-single');
    Route::get('/exports/{export}/print', [ExportController::class, 'print'])->name('exports.print');
    Route::get('/exports/{export}/delivery-note', [ExportController::class, 'deliveryNote'])->name('exports.delivery-note');
    Route::get('/exports/{export}/export-excel', [ExportController::class, 'exportVoucherToExcel'])->name('exports.export-excel');
    Route::post('/exports/{export}/update-delivery-date', [ExportController::class, 'updateDeliveryDate'])->name('exports.updateDeliveryDate');
    Route::post('/exports/{export}/update-warehouse', [ExportController::class, 'updateWarehouse'])->name('exports.update-warehouse');

    // Transfer Module Routes (Chuyển kho)
    Route::get('/transfers/available-items', [TransferController::class, 'getAvailableItems'])->name('transfers.available-items');
    Route::resource('transfers', TransferController::class);
    Route::post('/transfers/{transfer}/approve', [TransferController::class, 'approve'])->name('transfers.approve');
    Route::post('/transfers/{transfer}/reject', [TransferController::class, 'reject'])->name('transfers.reject');
    Route::get('/transfers-export', [TransferController::class, 'exportToExcel'])->name('transfers.export');

    // Warehouse Module Routes
    Route::resource('warehouses', WarehouseController::class);
    Route::get('/warehouses-export', [WarehouseController::class, 'export'])->name('warehouses.export');

    // Inventory Routes
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('/inventory/low-stock', [InventoryController::class, 'lowStock'])->name('inventory.low-stock');
    Route::get('/inventory/expiring', [InventoryController::class, 'expiringSoon'])->name('inventory.expiring');
    Route::get('/inventory-export', [InventoryController::class, 'export'])->name('inventory.export');
    Route::get('/inventory/{inventory}', [InventoryController::class, 'show'])->name('inventory.show');
    Route::post('/inventory/custom-columns', [InventoryController::class, 'storeCustomColumn'])->name('inventory.custom-columns.store');
    Route::delete('/inventory/custom-columns/{id}', [InventoryController::class, 'deleteCustomColumn'])->name('inventory.custom-columns.destroy');
    Route::patch('/inventory/items/{id}', [InventoryController::class, 'updateItem'])->name('inventory.items.update');
    Route::post('/inventory/items/po-code', [InventoryController::class, 'updateItemsPoCode'])->name('inventory.items.po-code');

    // Ticket Routes (Yêu cầu đặt hàng/mượn hàng)
    Route::get('/tickets/holders', [App\Http\Controllers\TicketController::class, 'getHolders'])->name('tickets.holders');
    Route::get('/tickets/search-products', [App\Http\Controllers\TicketController::class, 'searchProducts'])->name('tickets.search-products');
    Route::get('/tickets/all', [App\Http\Controllers\TicketController::class, 'all'])->name('tickets.all');
    Route::get('/tickets/hold-logs', [App\Http\Controllers\TicketController::class, 'holdLogs'])->name('tickets.hold-logs');
    Route::resource('tickets', App\Http\Controllers\TicketController::class);
    Route::post('/tickets/{ticket}/approve', [App\Http\Controllers\TicketController::class, 'approve'])->name('tickets.approve');
    Route::post('/tickets/{ticket}/reject', [App\Http\Controllers\TicketController::class, 'reject'])->name('tickets.reject');

    // Damaged Goods Routes
    Route::get('/ajax/damaged-goods/items', [DamagedGoodController::class, 'getProductItems'])->name('damaged-goods.items');
    Route::resource('damaged-goods', DamagedGoodController::class);
    Route::patch('/damaged-goods/{damaged_good}/status', [DamagedGoodController::class, 'updateStatus'])->name('damaged-goods.update-status');
    Route::get('/damaged-goods-export', [DamagedGoodController::class, 'export'])->name('damaged-goods.export');

    // Report Routes
    Route::get('/reports/inventory-summary', [ReportController::class, 'inventorySummary'])->name('reports.inventory-summary');
    Route::get('/reports/inventory-summary/export', [ReportController::class, 'exportInventorySummary'])->name('reports.inventory-summary.export');
    Route::get('/reports/transaction-report', [ReportController::class, 'transactionReport'])->name('reports.transaction-report');
    Route::get('/reports/transaction-report/export', [ReportController::class, 'exportTransactionReport'])->name('reports.transaction-report.export');
    Route::get('/reports/damaged-goods-report', [ReportController::class, 'damagedGoodsReport'])->name('reports.damaged-goods-report');
    Route::get('/reports/damaged-goods-report/export', [ReportController::class, 'exportDamagedGoodsReport'])->name('reports.damaged-goods-report.export');

    // Warranty Tracking Routes (Theo dõi bảo hành)
    Route::get('/warranties', [WarrantyController::class, 'index'])->name('warranties.index');
    Route::get('/warranties/expiring', [WarrantyController::class, 'expiring'])->name('warranties.expiring');
    Route::get('/warranties/report', [WarrantyController::class, 'report'])->name('warranties.report');
    Route::get('/warranties/export', [WarrantyController::class, 'export'])->name('warranties.export');
    Route::get('/warranties/{saleItem}', [WarrantyController::class, 'show'])->name('warranties.show');

    // Sales routes
    Route::get('/sales/export/excel', [SaleController::class, 'export'])->name('sales.export');
    Route::get('/sales/bom-template', [SaleController::class, 'downloadBomTemplate'])->name('sales.bom-template');
    Route::get('/sales/order-tracking', [SaleController::class, 'orderTracking'])->name('sales.order-tracking');
    Route::post('/sales/parse-bom', [SaleController::class, 'parseBom'])->name('sales.parse-bom');
    Route::post('/sales/fast-vendor-so', [SaleController::class, 'storeFastVendorSo'])->name('sales.storeFastVendorSo');
    Route::post('/sales/zyxel-fast-so', [SaleController::class, 'storeFastVendorSo'])->name('sales.storeZyxelFastSo');
    Route::resource('sales', SaleController::class);
    Route::get('/sales/{sale}/pdf', [SaleController::class, 'generatePdf'])->name('sales.pdf');
    Route::post('/sales/{sale}/email', [SaleController::class, 'sendEmail'])->name('sales.email');
    Route::post('/sales/bulk-email', [SaleController::class, 'sendBulkEmail'])->name('sales.bulkEmail');
    Route::post('/sales/{sale}/payment', [SaleController::class, 'recordPayment'])->name('sales.payment');
    Route::patch('/sales/{sale}/status', [SaleController::class, 'updateStatus'])->name('sales.updateStatus');
    Route::post('/sales/{sale}/attachments', [SaleController::class, 'uploadAttachment'])->name('sales.attachments.upload');
    Route::delete('/sales/{sale}/attachments/{attachment}', [SaleController::class, 'deleteAttachment'])->name('sales.attachments.delete');
    Route::get('/sales/{sale}/attachments/{attachment}/download', [SaleController::class, 'downloadAttachment'])->name('sales.attachments.download');
    Route::post('/sales/{sale}/bank-guarantee-letters', [SaleController::class, 'uploadBankGuaranteeLetter'])->name('sales.bank-guarantee-letters.upload');
    Route::delete('/sales/{sale}/bank-guarantee-letters/{attachment}', [SaleController::class, 'deleteBankGuaranteeLetter'])->name('sales.bank-guarantee-letters.delete');
    Route::post('/sales/{sale}/update-pnl', [SaleController::class, 'updatePnL'])->name('sales.updatePnL');
    Route::post('/sales/{sale}/submit-pnl', [SaleController::class, 'submitPnL'])->name('sales.submitPnL');
    Route::post('/sales/{sale}/secondary-pic', [SaleController::class, 'updateSecondaryPic'])->name('sales.secondary-pic');
    Route::post('/sales/{sale}/approve-pnl', [SaleController::class, 'approvePnL'])->name('sales.approvePnL');
    Route::post('/sales/{sale}/reject-pnl', [SaleController::class, 'rejectPnL'])->name('sales.rejectPnL');
    Route::post('/sales/{sale}/undo-return', [SaleController::class, 'undoReturn'])->name('sales.undo-return');
    Route::post('/sales/{sale}/request-revision-pnl', [SaleController::class, 'requestRevisionPnL'])->name('sales.requestRevisionPnL');
    // Sales yêu cầu BOD mở lại P&L đã duyệt
    Route::post('/sales/{sale}/pnl-reopen-requests', [\App\Http\Controllers\PnlReopenRequestController::class, 'store'])->name('sales.pnl-reopen.store');
    Route::post('/pnl-reopen-requests/{reopenRequest}/approve', [\App\Http\Controllers\PnlReopenRequestController::class, 'approve'])->name('sales.pnl-reopen.approve');
    Route::post('/pnl-reopen-requests/{reopenRequest}/reject', [\App\Http\Controllers\PnlReopenRequestController::class, 'reject'])->name('sales.pnl-reopen.reject');
    // Sales yêu cầu BOD duyệt hủy đơn hàng bán
    Route::post('/sales/{sale}/cancel-requests', [\App\Http\Controllers\SaleCancelRequestController::class, 'store'])->name('sales.cancel-request.store');
    Route::post('/sale-cancel-requests/{cancelRequest}/approve', [\App\Http\Controllers\SaleCancelRequestController::class, 'approve'])->name('sales.cancel-request.approve');
    Route::post('/sale-cancel-requests/{cancelRequest}/reject', [\App\Http\Controllers\SaleCancelRequestController::class, 'reject'])->name('sales.cancel-request.reject');
    Route::post('/sales/{sale}/order-request', [SaleController::class, 'storeOrderRequest'])->name('sales.order-request.store');
    Route::get('/sales/{sale}/order-request/create', [SaleController::class, 'createOrderRequest'])->name('sales.order-request.create');
    Route::get('/sales/{sale}/order-request/{orderRequest}/edit', [SaleController::class, 'editOrderRequest'])->name('sales.order-request.edit');
    Route::get('/sales/{sale}/order-request-attachments/{attachment}/download', [SaleController::class, 'downloadOrderRequestAttachment'])->name('sales.order-request.attachment.download');
    Route::get('/sales/{sale}/order-request-attachments/{attachment}/preview', [SaleController::class, 'previewOrderRequestAttachment'])->name('sales.order-request.attachment.preview');
    Route::get('/sales/order-request/import-serials-template', [SaleController::class, 'downloadOrderRequestSerialsTemplate'])->name('sales.order-request.import-serials-template');
    Route::post('/sales/order-request/parse-serials', [SaleController::class, 'parseOrderRequestSerials'])->name('sales.order-request.parse-serials');
    Route::put('/sales/{sale}/order-request/{orderRequest}/update', [SaleController::class, 'updateOrderRequest'])->name('sales.order-request.update');
    Route::post('/sales/{sale}/order-request/{orderRequest}/admin-approve', [SaleController::class, 'approveOrderRequestByAdmin'])->name('sales.order-request.admin-approve');
    Route::post('/sales/{sale}/order-request/{orderRequest}/admin-reject', [SaleController::class, 'rejectOrderRequestByAdmin'])->name('sales.order-request.admin-reject');
    Route::post('/sales/{sale}/order-request/{orderRequest}/resubmit', [SaleController::class, 'resubmitOrderRequest'])->name('sales.order-request.resubmit');
    Route::post('/sales/{sale}/approve-payment-exception', [SaleController::class, 'approvePaymentException'])->name('sales.approvePaymentException');
    Route::post('/sales/{sale}/milestones/{index}/submit-proof', [SaleController::class, 'submitMilestoneProof'])->name('sales.milestones.submitProof');
    Route::post('/sales/{sale}/milestones/{index}/confirm-payment', [SaleController::class, 'confirmMilestonePayment'])->name('sales.milestones.confirmPayment');
    Route::post('/sales/{sale}/accountant-payment', [SaleController::class, 'recordAccountantPayment'])->name('sales.accountantPayment');
    Route::post('/sales/{sale}/milestones/{index}/reject-payment', [SaleController::class, 'rejectMilestonePayment'])->name('sales.milestones.rejectPayment');
    Route::delete('/sales/{sale}/milestones/{index}', [SaleController::class, 'deleteMilestone'])->name('sales.milestones.delete');
    Route::post('/sales/{sale}/milestones/{index}/approve-exception', [SaleController::class, 'approveMilestoneException'])->name('sales.milestones.approveException');
    Route::post('/sales/{sale}/delegate-payment-exception', [SaleController::class, 'delegateSaleException'])->name('sales.delegatePaymentException');
    Route::post('/sales/{sale}/milestones/{index}/delegate-exception', [SaleController::class, 'delegateMilestoneException'])->name('sales.milestones.delegateException');
    Route::post('/sales/{sale}/update-delivery-date', [SaleController::class, 'updateDeliveryDate'])->name('sales.updateDeliveryDate');
    Route::post('/sales/{sale}/exports/create', [SaleController::class, 'createPartialExport'])->name('sales.exports.create');

    // PNL Approval Attachment routes (File đính kèm duyệt P&L)
    Route::post('/sales/{sale}/pnl-attachments', [SaleController::class, 'uploadPnlAttachment'])->name('sales.pnl-attachments.upload');
    Route::delete('/sales/{sale}/pnl-attachments/{attachment}', [SaleController::class, 'deletePnlAttachment'])->name('sales.pnl-attachments.delete');
    Route::get('/sales/{sale}/pnl-attachments/{attachment}/download', [SaleController::class, 'downloadPnlAttachment'])->name('sales.pnl-attachments.download');
    Route::get('/sales/{sale}/pnl-attachments/{attachment}/preview', [SaleController::class, 'previewPnlAttachment'])->name('sales.pnl-attachments.preview');
    Route::post('/sales/{sale}/update-bom', [SaleController::class, 'updateBom'])->name('sales.updateBom');
    Route::post('/sales/{sale}/milestones/add', [SaleController::class, 'addMilestone'])->name('sales.milestones.add');
    Route::post('/sales/{sale}/milestones/apply-template', [SaleController::class, 'applyPaymentTemplate'])->name('sales.milestones.applyTemplate');
    Route::post('/sales/{sale}/milestones/sync', [SaleController::class, 'syncMilestones'])->name('sales.milestones.sync');
    Route::post('/sales/{sale}/expenses/add', [SaleController::class, 'addExpense'])->name('sales.expenses.add');
    Route::post('/sales/{sale}/expenses/add-default', [SaleController::class, 'addDefaultExpenses'])->name('sales.expenses.addDefault');
    Route::post('/sales/{sale}/expenses/sync', [SaleController::class, 'syncExpenses'])->name('sales.expenses.sync');
    Route::delete('/sales/{sale}/expenses/{expense}', [SaleController::class, 'deleteExpense'])->name('sales.expenses.delete');
    Route::delete('/sales/{sale}/pnl-expenses/{expense}', [SaleController::class, 'deletePnlExpense'])->name('sales.pnl-expenses.delete');

    // Invoice Request routes
    Route::post('/sales/{sale}/invoice-requests', [\App\Http\Controllers\InvoiceRequestController::class, 'store'])->name('invoice-requests.store');
    Route::get('/invoice-requests/{invoiceRequest}', [\App\Http\Controllers\InvoiceRequestController::class, 'show'])->name('invoice-requests.show');
    Route::post('/invoice-requests/{invoiceRequest}/issue-draft', [\App\Http\Controllers\InvoiceRequestController::class, 'issueDraft'])->name('invoice-requests.issue-draft');
    Route::post('/invoice-requests/{invoiceRequest}/issue-official', [\App\Http\Controllers\InvoiceRequestController::class, 'issueOfficial'])->name('invoice-requests.issue-official');
    Route::post('/invoice-requests/{invoiceRequest}/confirm', [\App\Http\Controllers\InvoiceRequestController::class, 'confirm'])->name('invoice-requests.confirm');
    Route::post('/invoice-requests/{invoiceRequest}/reject', [\App\Http\Controllers\InvoiceRequestController::class, 'reject'])->name('invoice-requests.reject');
    Route::put('/invoice-requests/{invoiceRequest}/update-content', [\App\Http\Controllers\InvoiceRequestController::class, 'updateContent'])->name('invoice-requests.update-content');
    Route::post('/invoice-requests/{invoiceRequest}/notify-accountant', [\App\Http\Controllers\InvoiceRequestController::class, 'notifyAccountant'])->name('invoice-requests.notify-accountant');
    Route::post('/invoice-requests/{invoiceRequest}/notify-warehouse', [\App\Http\Controllers\InvoiceRequestController::class, 'notifyWarehouse'])->name('invoice-requests.notify-warehouse');
    Route::post('/invoice-requests/{invoiceRequest}/mark-invoiced', [\App\Http\Controllers\InvoiceRequestController::class, 'markInvoiced'])->name('invoice-requests.mark-invoiced');
    Route::delete('/invoice-requests/{invoiceRequest}', [\App\Http\Controllers\InvoiceRequestController::class, 'cancel'])->name('invoice-requests.cancel');

    // Cost Formula routes
    Route::resource('cost-formulas', CostFormulaController::class);
    Route::post('/ajax/cost-formulas/calculate', [CostFormulaController::class, 'calculateForSale'])->name('cost-formulas.calculate');

    // Settings routes
    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::post('/settings/email', [SettingController::class, 'updateEmail'])->name('settings.email.update');
    Route::post('/settings/email/test', [SettingController::class, 'testEmail'])->name('settings.email.test');
    Route::post('/settings/company', [SettingController::class, 'updateCompany'])->name('settings.company.update');
    Route::post('/settings/technical-sla', [SettingController::class, 'updateTechnicalSla'])->name('settings.technical-sla.update');
    Route::get('/settings/po-company', [SupplierController::class, 'companyConfig'])->name('settings.po-company');
    Route::put('/settings/po-company', [SupplierController::class, 'updateCompanyConfig'])->name('settings.po-company.update');

    // Database Backup, Restore & Archiving routes
    Route::get('/settings/database', [\App\Http\Controllers\DatabaseBackupController::class, 'index'])->name('settings.database.index');
    Route::post('/settings/database/export', [\App\Http\Controllers\DatabaseBackupController::class, 'export'])->middleware('large.upload')->name('settings.database.export');
    Route::post('/settings/database/import', [\App\Http\Controllers\DatabaseBackupController::class, 'import'])->middleware('large.upload')->name('settings.database.import');
    Route::post('/settings/database/archive', [\App\Http\Controllers\DatabaseBackupController::class, 'archiveYear'])->name('settings.database.archive');
    Route::post('/settings/database/restore', [\App\Http\Controllers\DatabaseBackupController::class, 'restoreYear'])->name('settings.database.restore');
    Route::post('/settings/database/show-password/{id}', [\App\Http\Controllers\DatabaseBackupController::class, 'showPassword'])->name('settings.database.show-password');
    Route::delete('/settings/database/{id}', [\App\Http\Controllers\DatabaseBackupController::class, 'destroy'])->name('settings.database.destroy');


    // Payment Template routes
    Route::post('/settings/payment-templates/{id}/toggle', [\App\Http\Controllers\PaymentTemplateController::class, 'toggle'])->name('settings.payment-templates.toggle');
    Route::post('/settings/payment-templates/threshold', [\App\Http\Controllers\PaymentTemplateController::class, 'updateThreshold'])->name('settings.payment-templates.update-threshold');
    Route::resource('settings/payment-templates', \App\Http\Controllers\PaymentTemplateController::class, ['names' => 'settings.payment-templates']);

    // Customer Debt Management routes
    Route::get('/customer-debts', [CustomerDebtController::class, 'index'])->name('customer-debts.index');
    Route::get('/customer-debts/export', [CustomerDebtController::class, 'export'])->name('customer-debts.export');
    Route::get('/customer-debts/aging-report', [CustomerDebtController::class, 'agingReport'])->name('customer-debts.aging-report');
    Route::get('/customer-debts/aging-report/export', [CustomerDebtController::class, 'exportAgingReport'])->name('customer-debts.aging-report.export');
    Route::get('/customer-debts/{customer}', [CustomerDebtController::class, 'show'])->name('customer-debts.show');
    Route::post('/customer-debts/payment/{sale}', [CustomerDebtController::class, 'recordPayment'])->name('customer-debts.record-payment');
    Route::delete('/customer-debts/payment/{payment}', [CustomerDebtController::class, 'deletePayment'])->name('customer-debts.delete-payment');
    Route::get('/customer-debts/{customer}/statement', [CustomerDebtController::class, 'statement'])->name('customer-debts.statement');
    Route::get('/customer-debts/{customer}/statement/export', [CustomerDebtController::class, 'exportStatement'])->name('customer-debts.export-statement');

    // Supplier Debt Management routes (Công nợ NCC)
    Route::get('/supplier-debts', [\App\Http\Controllers\SupplierDebtController::class, 'index'])->name('supplier-debts.index');
    Route::get('/supplier-debts/aging', [\App\Http\Controllers\SupplierDebtController::class, 'agingReport'])->name('supplier-debts.aging');
    Route::get('/supplier-debts/export', [\App\Http\Controllers\SupplierDebtController::class, 'export'])->name('supplier-debts.export');
    Route::get('/supplier-debts/{supplier}', [\App\Http\Controllers\SupplierDebtController::class, 'show'])->name('supplier-debts.show');
    Route::get('/supplier-debts/{supplier}/statement', [\App\Http\Controllers\SupplierDebtController::class, 'statement'])->name('supplier-debts.statement');
    Route::get('/supplier-debts/{supplier}/statement/export', [\App\Http\Controllers\SupplierDebtController::class, 'exportStatement'])->name('supplier-debts.export-statement');
    Route::post('/supplier-debts/{purchaseOrder}/payment', [\App\Http\Controllers\SupplierDebtController::class, 'recordPayment'])->name('supplier-debts.record-payment');
    Route::delete('/supplier-debts/payment/{payment}', [\App\Http\Controllers\SupplierDebtController::class, 'deletePayment'])->name('supplier-debts.delete-payment');

    // Sale-to-Export sync route
    Route::get('/sales/{sale}/export', [SaleController::class, 'getExport'])->name('sales.export.link');

    // Quotation routes (Báo giá)
    Route::get('/quotations/search-catalog', [\App\Http\Controllers\QuotationController::class, 'searchCatalog'])->name('quotations.search-catalog');
    Route::get('/quotations/export/excel', [QuotationController::class, 'export'])->name('quotations.export');
    Route::resource('quotations', QuotationController::class);
    Route::post('/quotations/{quotation}/convert', [QuotationController::class, 'convertToSale'])->name('quotations.convert');
    Route::post('/quotations/{quotation}/duplicate', [QuotationController::class, 'duplicate'])->name('quotations.duplicate');
    Route::post('/quotations/{quotation}/send-email', [QuotationController::class, 'sendEmail'])->name('quotations.send-email');
    Route::get('/quotations/{quotation}/print', [QuotationController::class, 'print'])->name('quotations.print');
    Route::get('/quotations/{quotation}/export-excel', [QuotationController::class, 'exportSingle'])->name('quotations.export-single');

    // Approval Workflow routes
    Route::resource('approval-workflows', ApprovalWorkflowController::class);
    Route::post('/approval-workflows/{approvalWorkflow}/toggle', [ApprovalWorkflowController::class, 'toggle'])->name('approval-workflows.toggle');
    Route::redirect('/approval-workflow', '/approval-workflows');
    Route::redirect('/quy-trinh-duyet', '/approval-workflows');
    Route::redirect('/cai-dat/quy-trinh-duyet', '/approval-workflows');
    Route::redirect('/settings/approval-workflows', '/approval-workflows');

    // Price List routes
    Route::get('/price-lists/export/excel', [PriceListController::class, 'export'])->name('price-lists.export');
    Route::resource('price-lists', PriceListController::class);
    Route::post('/price-lists/{priceList}/toggle', [PriceListController::class, 'toggle'])->name('price-lists.toggle');
    Route::get('/api/price-lists/for-customer/{customer}', [PriceListController::class, 'getForCustomer'])->name('price-lists.for-customer');

    // Project routes
    Route::get('/projects/report', [ProjectController::class, 'report'])->name('projects.report');
    Route::get('/projects/export/excel', [ProjectController::class, 'export'])->name('projects.export');
    Route::get('/ajax/projects', [ProjectController::class, 'getList'])->name('projects.list');
    Route::get('/ajax/projects/{project}/bom', [ProjectController::class, 'getBomDetails'])->name('projects.bom-details');
    Route::get('/ajax/projects/check-tax-code', [ProjectController::class, 'checkTaxCode'])->name('projects.check-tax-code');
    Route::get('/ajax/projects/check-duplicate', [ProjectController::class, 'checkDuplicate'])->name('projects.check-duplicate');
    Route::post('/projects/{project}/process-intake', [ProjectController::class, 'processIntake'])->name('projects.process-intake');
    Route::post('/projects/{project}/reopen-intake', [ProjectController::class, 'reopenIntake'])->name('projects.reopen-intake');
    Route::post('/projects/{project}/undo-return', [ProjectController::class, 'undoReturn'])->name('projects.undo-return');
    Route::post('/projects/{project}/duplicate-response', [ProjectController::class, 'respondDuplicate'])->name('projects.duplicate-response');
    Route::post('/projects/{project}/add-note', [ProjectController::class, 'addNote'])->name('projects.add-note');
    Route::post('/projects/{project}/remind-vendor', [ProjectController::class, 'remindVendor'])->name('projects.remind-vendor');
    Route::post('/projects/{project}/submit-vendor-quote', [ProjectController::class, 'submitVendorQuote'])->name('projects.submit-vendor-quote');
    Route::delete('/projects/{project}/vendor-quotes/{quote}/file', [ProjectController::class, 'deleteVendorQuoteFile'])->name('projects.delete-vendor-quote-file');
    Route::delete('/projects/{project}/vendor-quotes/{quote}', [ProjectController::class, 'deleteVendorQuoteVersion'])->name('projects.delete-vendor-quote-version');
    Route::post('/projects/{project}/complete-registration', [ProjectController::class, 'completeRegistration'])->name('projects.complete-registration');
    Route::post('/projects/{project}/update-status-monthly', [ProjectController::class, 'updateProjectStatus'])->name('projects.update-status-monthly');
    Route::post('/projects/{project}/close', [ProjectController::class, 'closeProject'])->name('projects.close');
    Route::post('/projects/{project}/vendor-outcome', [ProjectController::class, 'markVendorOutcome'])->name('projects.vendor-outcome');
    Route::post('/projects/{project}/restore', [ProjectController::class, 'restoreProject'])->name('projects.restore');
    Route::get('/projects/{project}/export-vendor-excel', [ProjectController::class, 'exportVendorExcel'])->name('projects.export-vendor-excel');
    Route::patch('/projects/{project}/status', [ProjectController::class, 'updateStatus'])->name('projects.update-status');
    Route::post('/projects/{project}/secondary-pic', [ProjectController::class, 'updateSecondaryPic'])->name('projects.secondary-pic');
    Route::post('/projects/{project}/followers', [ProjectController::class, 'updateFollowers'])->name('projects.followers');
    Route::match(['get', 'post'], '/projects/{project}/duplicate', [ProjectController::class, 'duplicate'])->name('projects.duplicate');
    Route::post('/projects/ftn-import/preview', [ProjectController::class, 'previewFtnImport'])->name('projects.ftn-import.preview');
    Route::post('/projects/ftn-import/confirm', [ProjectController::class, 'confirmFtnImport'])->name('projects.ftn-import.confirm');
    Route::get('/projects/ftn-import/history', [ProjectController::class, 'ftnImportHistory'])->name('projects.ftn-import.history');
    Route::get('/projects/ftn-import/history/{id}/download', [ProjectController::class, 'downloadFtnImportHistory'])->whereNumber('id')->name('projects.ftn-import.history.download');
    Route::get('/projects/ftn-import/report/{token}', [ProjectController::class, 'downloadFtnImportReport'])->name('projects.ftn-import.report');
    Route::post('/projects/bulk-forecast-update', [ProjectController::class, 'bulkForecastUpdate'])->name('projects.bulk-forecast-update');
    Route::resource('projects', ProjectController::class);


    // Purchase Request routes (Yêu cầu báo giá NCC) — HIDDEN/DISABLED
    // Route::resource('purchase-requests', PurchaseRequestController::class);
    // Route::post('/purchase-requests/{purchaseRequest}/send', [PurchaseRequestController::class, 'send'])->name('purchase-requests.send');
    // Route::post('/purchase-requests/{purchaseRequest}/cancel', [PurchaseRequestController::class, 'cancel'])->name('purchase-requests.cancel');

    // Supplier Quotation routes (Báo giá từ NCC)
    Route::get('/supplier-quotations/import', [SupplierQuotationController::class, 'showImportForm'])->name('supplier-quotations.import');
    Route::post('/supplier-quotations/analyze', [SupplierQuotationController::class, 'analyzeFile'])->name('supplier-quotations.analyze');
    Route::post('/supplier-quotations/sheet-data', [SupplierQuotationController::class, 'getSheetData'])->name('supplier-quotations.sheet-data');
    Route::post('/supplier-quotations/auto-detect', [SupplierQuotationController::class, 'autoDetectMapping'])->name('supplier-quotations.auto-detect');
    Route::post('/supplier-quotations/do-import', [SupplierQuotationController::class, 'import'])->name('supplier-quotations.do-import');
    Route::resource('supplier-quotations', SupplierQuotationController::class);
    Route::post('/supplier-quotations/{supplierQuotation}/select', [SupplierQuotationController::class, 'select'])->name('supplier-quotations.select');
    Route::post('/supplier-quotations/{supplierQuotation}/reject', [SupplierQuotationController::class, 'reject'])->name('supplier-quotations.reject');
    Route::get('/supplier-quotations-compare', [SupplierQuotationController::class, 'compare'])->name('supplier-quotations.compare');

    // Purchase Order routes (Đơn mua hàng)
    Route::get('/purchase-orders/export/excel', [PurchaseOrderController::class, 'export'])->name('purchase-orders.export');
    Route::get('/purchase-orders/pr-items', [PurchaseOrderController::class, 'getPrItems'])->name('purchase-orders.pr-items');
    Route::get('/api/purchase-orders/generate-code', [PurchaseOrderController::class, 'generateCodeApi'])->name('purchase-orders.generate-code-api');
    Route::get('/api/purchase-orders/check-code', [PurchaseOrderController::class, 'checkCodeApi'])->name('purchase-orders.check-code-api');
    Route::get('/purchase-orders/import-serials-template', [PurchaseOrderController::class, 'downloadImportSerialsTemplate'])->name('purchase-orders.import-serials-template');
    Route::resource('purchase-orders', PurchaseOrderController::class);
    Route::post('/purchase-orders/{purchaseOrder}/submit-approval', [PurchaseOrderController::class, 'submitApproval'])->name('purchase-orders.submit-approval');
    Route::post('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->name('purchase-orders.approve');
    Route::post('/purchase-orders/{purchaseOrder}/reject', [PurchaseOrderController::class, 'reject'])->name('purchase-orders.reject');
    Route::post('/purchase-orders/{purchaseOrder}/send', [PurchaseOrderController::class, 'send'])->name('purchase-orders.send');
    Route::post('/purchase-orders/{purchaseOrder}/confirm', [PurchaseOrderController::class, 'confirmBySupplier'])->name('purchase-orders.confirm');
    Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');
    Route::post('/purchase-orders/{purchaseOrder}/receive-all', [PurchaseOrderController::class, 'receiveAll'])->name('purchase-orders.receive-all');
    Route::post('/purchase-orders/{purchaseOrder}/ship', [PurchaseOrderController::class, 'ship'])->name('purchase-orders.ship');
    Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
    Route::post('/purchase-orders/{purchaseOrder}/return-to-needs-ordering', [PurchaseOrderController::class, 'returnToNeedsOrdering'])->name('purchase-orders.return-to-needs-ordering');
    Route::post('/purchase-orders/{purchaseOrder}/link-sale', [PurchaseOrderController::class, 'linkSale'])->name('purchase-orders.link-sale');
    Route::get('/purchase-orders/{purchaseOrder}/print', [PurchaseOrderController::class, 'print'])->name('purchase-orders.print');
    Route::get('/purchase-orders/{purchaseOrder}/import', [PurchaseOrderController::class, 'getImport'])->name('purchase-orders.import.link');
    Route::post('/purchase-orders/{purchaseOrder}/toggle-hold', [PurchaseOrderController::class, 'toggleHold'])->name('purchase-orders.toggle-hold');
    Route::post('/purchase-orders/{purchaseOrder}/update-tracking', [PurchaseOrderController::class, 'updateTracking'])->name('purchase-orders.update-tracking');
    Route::post('/purchase-orders/{purchaseOrder}/import-serials', [PurchaseOrderController::class, 'importSerials'])->name('purchase-orders.import-serials');
    Route::post('/purchase-orders/import-serials-bulk', [PurchaseOrderController::class, 'importSerialsBulk'])->name('purchase-orders.import-serials-bulk');
    Route::post('/purchase-orders/items/{item}/update-serials-manual', [PurchaseOrderController::class, 'updateItemSerialsManual'])->name('purchase-orders.items.update-serials-manual');
    Route::post('/purchase-orders/{purchaseOrder}/update-expected-delivery', [PurchaseOrderController::class, 'updateExpectedDelivery'])->name('purchase-orders.update-expected-delivery');
    Route::post('/purchase-orders/{purchaseOrder}/update-manufacturer-release-date', [PurchaseOrderController::class, 'updateManufacturerReleaseDate'])->name('purchase-orders.update-manufacturer-release-date');
    Route::post('/purchase-orders/items/{item}/update-status', [PurchaseOrderController::class, 'updateItemStatus'])->name('purchase-orders.items.update-status');
    Route::post('/purchase-orders/items/{item}/update-price', [PurchaseOrderController::class, 'updateItemPrice'])->name('purchase-orders.items.update-price');
    Route::post('/purchase-orders/items/{item}/upload-license', [PurchaseOrderController::class, 'uploadItemLicense'])->name('purchase-orders.items.upload-license');
    Route::post('/purchase-orders/items/{item}/link-request-item', [PurchaseOrderController::class, 'linkRequestItem'])->name('purchase-orders.items.link-request-item');
    Route::post('/purchase-orders/items/{item}/unlink-request-item', [PurchaseOrderController::class, 'unlinkRequestItem'])->name('purchase-orders.items.unlink-request-item');
    Route::post('/purchase-orders/items/{item}/delete-license', [PurchaseOrderController::class, 'deleteItemLicense'])->name('purchase-orders.items.delete-license');
    Route::get('/purchase-orders/items/{item}/preview-license/{index}', [PurchaseOrderController::class, 'previewItemLicense'])->name('purchase-orders.items.preview-license');
    Route::get('/purchase-orders/items/{item}/download-license/{index}', [PurchaseOrderController::class, 'downloadItemLicense'])->name('purchase-orders.items.download-license');
    Route::post('/purchase-orders/{purchaseOrder}/confirm-received', [PurchaseOrderController::class, 'confirmReceived'])->name('purchase-orders.confirm-received');
    Route::get('/purchase-orders/{purchaseOrder}/export-excel', [PurchaseOrderController::class, 'exportSingle'])->name('purchase-orders.export-single');
    Route::get('/purchase-orders/{purchaseOrder}/preview-html', [PurchaseOrderController::class, 'previewHtml'])->name('purchase-orders.preview-html');


    // Purchasing Management (Flow sau khi gửi PR)
    Route::get('/purchase-requests', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'index'])->name('purchase-requests.index');
    Route::get('/purchase-requests/deleted', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'deletedList'])->name('purchase-requests.deleted');
    Route::delete('/purchase-requests/{id}', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'destroy'])->name('purchase-requests.destroy');
    Route::post('/purchase-requests/{id}/restore', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'restore'])->name('purchase-requests.restore');
    Route::post('/purchase-requests/{id}/verify', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'verify'])->name('purchase-requests.verify');
    Route::patch('/purchase-requests/{id}/update-note', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'updateNote'])->name('purchase-requests.update-note');
    Route::post('/purchase-requests/{id}/update-eu', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'updateEu'])->name('purchase-requests.update-eu');
    Route::get('/purchase-requests/needs-ordering', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'needsOrdering'])->name('purchase-requests.needs-ordering');
    Route::get('/purchasing/needs-ordering', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'needsOrdering'])->name('purchasing.needs-ordering');
    Route::post('/purchase-orders/store-from-pr', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'storeFromPr'])->name('purchase-orders.store-from-pr');
    Route::post('/purchase-orders/store-draft-from-pr', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'storeDraftFromPr'])->name('purchase-orders.store-draft-from-pr');
    Route::post('/purchase-orders/draft/{id}/confirm', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'confirmDraftPo'])->name('purchase-orders.draft.confirm');
    Route::post('/purchase-orders/draft/merge', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'mergeDraftPos'])->name('purchase-orders.draft.merge');
    Route::delete('/purchase-orders/draft/{id}', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'destroyDraftPo'])->name('purchase-orders.draft.destroy');
    Route::delete('/purchase-orders/draft-items/{id}', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'destroyDraftPoItem'])->name('purchase-orders.draft-items.destroy');
    Route::post('/purchase-requests/items/{itemId}/cancel', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'cancelItem'])->name('purchase-requests.items.cancel');
    Route::post('/purchase-requests/items/{itemId}/restore', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'restoreItem'])->name('purchase-requests.items.restore');
    Route::post('/purchase-requests/items/{itemId}/notify-sales', [\App\Http\Controllers\PurchaseOrderRequestController::class, 'notifySalesItemIssue'])->name('purchase-requests.items.notify-sales');

    // Shipping Allocation routes (Phân bổ chi phí vận chuyển)
    Route::resource('shipping-allocations', ShippingAllocationController::class);
    Route::post('/shipping-allocations/{shippingAllocation}/approve', [ShippingAllocationController::class, 'approve'])->name('shipping-allocations.approve');
    Route::post('/shipping-allocations/{shippingAllocation}/complete', [ShippingAllocationController::class, 'complete'])->name('shipping-allocations.complete');

    // Business Overview Report (Báo cáo tổng hợp kinh doanh)
    Route::get('/reports/business-overview', [\App\Http\Controllers\BusinessReportController::class, 'index'])->name('reports.business-overview');

    // Purchase Reports routes (Báo cáo mua hàng nâng cao)
    Route::get('/purchase-reports', [PurchaseReportController::class, 'index'])->name('purchase-reports.index');
    Route::get('/purchase-reports/export', [PurchaseReportController::class, 'export'])->name('purchase-reports.export');

    // Sales Reports routes (Báo cáo bán hàng)
    Route::get('/sale-reports', [\App\Http\Controllers\SaleReportController::class, 'index'])->name('sale-reports.index');
    Route::get('/sale-reports/export', [\App\Http\Controllers\SaleReportController::class, 'export'])->name('sale-reports.export');
    Route::get('/sale-reports/export-margin', [\App\Http\Controllers\SaleReportController::class, 'exportMargin'])->name('sale-reports.export-margin');

    // Supplier Price List routes (Bảng giá nhà cung cấp - Import Excel)
    Route::get('/supplier-price-lists', [\App\Http\Controllers\SupplierPriceListController::class, 'index'])->name('supplier-price-lists.index');
    Route::get('/supplier-price-lists/import', [\App\Http\Controllers\SupplierPriceListController::class, 'showImportForm'])->name('supplier-price-lists.import');
    Route::post('/supplier-price-lists/analyze', [\App\Http\Controllers\SupplierPriceListController::class, 'analyzeFile'])->name('supplier-price-lists.analyze');
    Route::post('/supplier-price-lists/sheet-data', [\App\Http\Controllers\SupplierPriceListController::class, 'getSheetData'])->name('supplier-price-lists.sheet-data');
    Route::post('/supplier-price-lists/auto-detect', [\App\Http\Controllers\SupplierPriceListController::class, 'autoDetectMapping'])->name('supplier-price-lists.auto-detect');
    Route::post('/supplier-price-lists/do-import', [\App\Http\Controllers\SupplierPriceListController::class, 'import'])->name('supplier-price-lists.do-import');
    Route::get('/supplier-price-lists/{supplierPriceList}/edit', [\App\Http\Controllers\SupplierPriceListController::class, 'edit'])->name('supplier-price-lists.edit');
    Route::put('/supplier-price-lists/{supplierPriceList}', [\App\Http\Controllers\SupplierPriceListController::class, 'update'])->name('supplier-price-lists.update');
    Route::get('/supplier-price-lists/{supplierPriceList}', [\App\Http\Controllers\SupplierPriceListController::class, 'show'])->name('supplier-price-lists.show');
    Route::post('/supplier-price-lists/{supplierPriceList}/toggle', [\App\Http\Controllers\SupplierPriceListController::class, 'toggle'])->name('supplier-price-lists.toggle');
    Route::delete('/supplier-price-lists/{supplierPriceList}', [\App\Http\Controllers\SupplierPriceListController::class, 'destroy'])->name('supplier-price-lists.destroy');
    // Quotation enhanced methods
    Route::get('/api/supplier-price-lists/search', [\App\Http\Controllers\SupplierPriceListController::class, 'searchItems'])->name('supplier-price-lists.search');
    Route::post('/supplier-price-lists/{supplierPriceList}/apply-prices', [\App\Http\Controllers\SupplierPriceListController::class, 'applyPrices'])->name('supplier-price-lists.apply-prices');
    Route::get('/supplier-price-lists/{supplierPriceList}/preview-apply', [\App\Http\Controllers\SupplierPriceListController::class, 'previewApplyPrices'])->name('supplier-price-lists.preview-apply');
    Route::post('/supplier-price-lists/{supplierPriceList}/update-pricing-config', [\App\Http\Controllers\SupplierPriceListController::class, 'updatePricingConfig'])->name('supplier-price-lists.update-pricing-config');
    Route::post('/supplier-price-lists/sync-to-products', [\App\Http\Controllers\SupplierPriceListController::class, 'syncToProducts'])->name('supplier-price-lists.sync-to-products');
    Route::post('/supplier-price-lists/{supplierPriceList}/update-primary-column', [\App\Http\Controllers\SupplierPriceListController::class, 'updatePrimaryColumn'])->name('supplier-price-lists.update-primary-column');

    // Quotation enhanced methods

    // Notification routes (Thông báo)
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    // unread-count / recent: xem routes/polling.php
    Route::post('/notifications/{id}/mark-as-read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-as-read');
    Route::post('/notifications/mark-all-as-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-as-read');


    Route::get('/opportunities/report', [\App\Http\Controllers\OpportunityReportController::class, 'index'])->name('opportunities.report');
    Route::post('/opportunities/report/kpi-target', [\App\Http\Controllers\OpportunityReportController::class, 'updateKpiTarget'])->name('opportunities.report.kpi-target');
    Route::get('/opportunities/calendar-events', [\App\Http\Controllers\OpportunityController::class, 'calendarEvents'])->name('opportunities.calendar-events');
    Route::post('/opportunities/{opportunity}/convert-to-project', [\App\Http\Controllers\OpportunityController::class, 'convertToProject'])->name('opportunities.convert-project');
    Route::post('/opportunities/{opportunity}/attachments', [\App\Http\Controllers\OpportunityController::class, 'uploadAttachment'])->name('opportunities.upload-attachment');
    Route::delete('/opportunity-attachments/{attachment}', [\App\Http\Controllers\OpportunityController::class, 'deleteAttachment'])->name('opportunities.delete-attachment');
    Route::post('/opportunities/{opportunity}/update-status', [\App\Http\Controllers\OpportunityController::class, 'updateStatus'])->name('opportunities.update-status');
    Route::post('/opportunities/{opportunity}/approve-presentation', [\App\Http\Controllers\OpportunityController::class, 'approvePresentation'])->name('opportunities.approve-presentation');
    Route::post('/opportunities/{opportunity}/approve-giveaway', [\App\Http\Controllers\OpportunityController::class, 'approveGiveaway'])->name('opportunities.approve-giveaway');
    Route::post('/opportunities/{opportunity}/reject-giveaway', [\App\Http\Controllers\OpportunityController::class, 'rejectGiveaway'])->name('opportunities.reject-giveaway');
    Route::get('/opportunities/{opportunity}/invitation', [\App\Http\Controllers\OpportunityController::class, 'invitation'])->name('opportunities.invitation');
    Route::post('/opportunities/{opportunity}/attendee-respond', [\App\Http\Controllers\OpportunityController::class, 'respondAttendance'])->name('opportunities.attendee-respond');
    Route::resource('opportunities', \App\Http\Controllers\OpportunityController::class);

    // Marketing Items & Inventory
    Route::get('/marketing-items', [\App\Http\Controllers\MarketingItemController::class, 'index'])->name('marketing-items.index');
    Route::post('/marketing-items', [\App\Http\Controllers\MarketingItemController::class, 'store'])->name('marketing-items.store');
    Route::put('/marketing-items/{marketingItem}', [\App\Http\Controllers\MarketingItemController::class, 'update'])->name('marketing-items.update');
    Route::delete('/marketing-items/{marketingItem}', [\App\Http\Controllers\MarketingItemController::class, 'destroy'])->name('marketing-items.destroy');
    Route::post('/marketing-items/import', [\App\Http\Controllers\MarketingItemController::class, 'importStock'])->name('marketing-items.import');
    Route::post('/marketing-items/import-file', [\App\Http\Controllers\MarketingItemController::class, 'importFile'])->name('marketing-items.import-file');
    Route::get('/marketing-items/template/download', [\App\Http\Controllers\MarketingItemController::class, 'downloadTemplate'])->name('marketing-items.download-template');
    Route::get('/marketing-items/download-template', [\App\Http\Controllers\MarketingItemController::class, 'downloadTemplate'])->name('marketing-items.template.download');
    Route::post('/marketing-items/{marketingItem}/approve', [\App\Http\Controllers\MarketingItemController::class, 'approve'])->name('marketing-items.approve');
    Route::post('/marketing-items/{marketingItem}/reject', [\App\Http\Controllers\MarketingItemController::class, 'reject'])->name('marketing-items.reject');
    Route::post('/marketing-items/export', [\App\Http\Controllers\MarketingItemController::class, 'exportStock'])->name('marketing-items.export');
    Route::get('/marketing-items/{marketingItem}/transactions', [\App\Http\Controllers\MarketingItemController::class, 'transactions'])->name('marketing-items.transactions');

    // Activities (Tasks/CRM)
    Route::resource('activities', \App\Http\Controllers\ActivityController::class);

    // Financial Transactions (Thu Chi)
    Route::get('/financial-transactions/categories', [FinancialTransactionController::class, 'categories'])->name('financial-transactions.categories');
    Route::post('/financial-transactions/categories', [FinancialTransactionController::class, 'storeCategory'])->name('financial-transactions.categories.store');
    Route::put('/financial-transactions/categories/{category}', [FinancialTransactionController::class, 'updateCategory'])->name('financial-transactions.categories.update');
    Route::delete('/financial-transactions/categories/{category}', [FinancialTransactionController::class, 'destroyCategory'])->name('financial-transactions.categories.destroy');
    Route::get('/financial-transactions/{transaction}/print', [FinancialTransactionController::class, 'print'])->name('financial-transactions.print');
    Route::get('/financial-transactions/export-misa', [FinancialTransactionController::class, 'exportMisa'])->name('financial-transactions.export-misa');
    Route::resource('financial-transactions', FinancialTransactionController::class);

    // Cash Flow Report (Báo cáo Dòng tiền)
    Route::get('/cash-flow-report', [\App\Http\Controllers\CashFlowReportController::class, 'index'])->name('cash-flow-report.index');
    Route::get('/cash-flow-report/export', [\App\Http\Controllers\CashFlowReportController::class, 'export'])->name('cash-flow-report.export');
    Route::get('/cash-flow-report/config', [\App\Http\Controllers\CashFlowReportController::class, 'config'])->name('cash-flow-report.config');
    Route::post('/cash-flow-report/config', [\App\Http\Controllers\CashFlowReportController::class, 'storeConfig'])->name('cash-flow-report.config.store');
    Route::delete('/cash-flow-report/config/{configItem}', [\App\Http\Controllers\CashFlowReportController::class, 'destroyConfig'])->name('cash-flow-report.config.destroy');

    // Warehouse Accounting Journal (Nhật ký kế toán kho)
    Route::get('/accounting/journal', [\App\Http\Controllers\AccountingJournalController::class, 'index'])->name('accounting.journal.index');

    // Work Schedule routes
    Route::get('/work-schedules/get-events', [\App\Http\Controllers\WorkScheduleController::class, 'getEvents'])->name('work-schedules.events');
    Route::resource('work-schedules', \App\Http\Controllers\WorkScheduleController::class);

    // Activity Log routes (Nhật ký hoạt động)
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    Route::get('/users/{user}/activity-logs', [ActivityLogController::class, 'userLogs'])->name('users.activity-logs');

    // User Group Management routes (Quản lý phân nhóm người dùng)
    Route::get('/api/user-groups/members-by-lead', [\App\Http\Controllers\UserGroupController::class, 'getMembersByLead'])->name('api.user-groups.members-by-lead');
    Route::resource('user-groups', \App\Http\Controllers\UserGroupController::class);

    // Role Management routes (Quản lý vai trò)
    Route::resource('roles', RoleController::class);

    // Permission Management routes (Quản lý quyền)
    Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');
    Route::get('/permissions/matrix', [PermissionController::class, 'matrix'])->name('permissions.matrix');
    Route::post('/permissions/matrix', [PermissionController::class, 'updateMatrix'])->name('permissions.matrix.update');
    Route::post('/permissions/technical-tickets', [PermissionController::class, 'updateTechnicalTicketPermissions'])->name('permissions.technical-tickets.update');

    // User Management routes (Quản lý người dùng)
    Route::get('/users', [\App\Http\Controllers\UserController::class, 'index'])->name('users.index');

    // User Role Assignment routes (Gán vai trò cho người dùng)
    Route::get('/users/{user}/roles', [\App\Http\Controllers\UserRoleController::class, 'show'])->name('users.roles.show');
    Route::post('/users/{user}/roles', [\App\Http\Controllers\UserRoleController::class, 'assign'])->name('users.roles.assign');
    Route::delete('/users/{user}/roles/{role}', [\App\Http\Controllers\UserRoleController::class, 'revoke'])->name('users.roles.revoke');
    Route::put('/users/{user}/roles', [\App\Http\Controllers\UserRoleController::class, 'sync'])->name('users.roles.sync');

    // User Permission Assignment routes (Gán quyền trực tiếp cho người dùng)
    Route::get('/users/{user}/permissions', [\App\Http\Controllers\UserPermissionController::class, 'show'])->name('users.permissions.show');
    Route::post('/users/{user}/permissions', [\App\Http\Controllers\UserPermissionController::class, 'assign'])->name('users.permissions.assign');
    Route::delete('/users/{user}/permissions/{permission}', [\App\Http\Controllers\UserPermissionController::class, 'revoke'])->name('users.permissions.revoke');

    // Audit Log routes (Nhật ký kiểm toán)
    Route::get('/audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index'])->name('audit-logs.index');

    // Customer Care Stages routes (Theo dõi tiến độ chăm sóc khách hàng)
    Route::get('/customer-care-stages/dashboard', [\App\Http\Controllers\CustomerCareStageController::class, 'dashboard'])->name('customer-care-stages.dashboard');
    Route::resource('customer-care-stages', \App\Http\Controllers\CustomerCareStageController::class);
    Route::post('/customer-care-stages/{customerCareStage}/update-progress', [\App\Http\Controllers\CustomerCareStageController::class, 'updateProgress'])->name('customer-care-stages.update-progress');
    Route::post('/customer-care-stages/{customerCareStage}/assign', [\App\Http\Controllers\CustomerCareStageController::class, 'assignUser'])->name('customer-care-stages.assign');
    Route::post('/customer-care-stages/{customerCareStage}/complete-action', [\App\Http\Controllers\CustomerCareStageController::class, 'completeAction'])->name('customer-care-stages.complete-action');
    Route::post('/customer-care-stages/{customerCareStage}/snooze-action', [\App\Http\Controllers\CustomerCareStageController::class, 'snoozeAction'])->name('customer-care-stages.snooze-action');
    
    // Care Milestones routes
    Route::post('/customer-care-stages/{customerCareStage}/milestones', [\App\Http\Controllers\CareMilestoneController::class, 'store'])->name('care-milestones.store');
    Route::put('/care-milestones/{careMilestone}', [\App\Http\Controllers\CareMilestoneController::class, 'update'])->name('care-milestones.update');
    Route::delete('/care-milestones/{careMilestone}', [\App\Http\Controllers\CareMilestoneController::class, 'destroy'])->name('care-milestones.destroy');
    Route::post('/care-milestones/{careMilestone}/toggle-complete', [\App\Http\Controllers\CareMilestoneController::class, 'toggleComplete'])->name('care-milestones.toggle-complete');

    // Communication Logs
    Route::post('/customer-care-stages/{stage}/communications', [\App\Http\Controllers\CommunicationLogController::class, 'store'])->name('communications.store');
    Route::put('/communications/{log}', [\App\Http\Controllers\CommunicationLogController::class, 'update'])->name('communications.update');
    Route::delete('/communications/{log}', [\App\Http\Controllers\CommunicationLogController::class, 'destroy'])->name('communications.destroy');

    // Milestone Templates
    Route::resource('milestone-templates', \App\Http\Controllers\MilestoneTemplateController::class);
    Route::post('/milestone-templates/{template}/apply/{stage}', [\App\Http\Controllers\MilestoneTemplateController::class, 'apply'])->name('milestone-templates.apply');

    // Reminders
    Route::get('reminders', [\App\Http\Controllers\ReminderController::class, 'index'])->name('reminders.index');
    Route::post('reminders', [\App\Http\Controllers\ReminderController::class, 'store'])->name('reminders.store');
    Route::put('reminders/{reminder}', [\App\Http\Controllers\ReminderController::class, 'update'])->name('reminders.update');
    Route::delete('reminders/{reminder}', [\App\Http\Controllers\ReminderController::class, 'destroy'])->name('reminders.destroy');
    Route::post('/reminders/{reminder}/snooze', [\App\Http\Controllers\ReminderController::class, 'snooze'])->name('reminders.snooze');

    // Customer AJAX API
    Route::get('/api/customers/{customer}/details', [\App\Http\Controllers\CustomerCareStageController::class, 'getCustomerDetails'])->name('customers.details');

    // Business Reports
    Route::get('/reports/business-overview', [BusinessReportController::class, 'index'])->name('reports.business-overview');
    Route::get('/reports/balance-sheet', [BusinessReportController::class, 'balanceSheet'])->name('reports.balance-sheet');
    Route::get('/reports/balance-sheet/export', [BusinessReportController::class, 'exportBalanceSheet'])->name('reports.balance-sheet.export');

    // Reconciliation (Đối soát giữa các Module)
    Route::get('/reconciliation', [\App\Http\Controllers\ReconciliationController::class, 'index'])->name('reconciliation.index');
    Route::get('/reconciliation/sale-export', [\App\Http\Controllers\ReconciliationController::class, 'saleExport'])->name('reconciliation.sale-export');
    Route::get('/reconciliation/purchase-import', [\App\Http\Controllers\ReconciliationController::class, 'purchaseImport'])->name('reconciliation.purchase-import');
    Route::get('/reconciliation/inventory', [\App\Http\Controllers\ReconciliationController::class, 'inventory'])->name('reconciliation.inventory');
    Route::get('/reconciliation/debt-payment', [\App\Http\Controllers\ReconciliationController::class, 'debtPayment'])->name('reconciliation.debt-payment');

    // =========================================================================
    // Employee Asset Management — Quản lý Tài sản / Công cụ Dụng cụ Nội bộ
    // =========================================================================
    Route::get('/employee-assets-export', [\App\Http\Controllers\EmployeeAssetController::class, 'export'])->name('employee-assets.export');
    Route::resource('employee-assets', \App\Http\Controllers\EmployeeAssetController::class);

    Route::resource('employee-asset-assignments', \App\Http\Controllers\EmployeeAssetAssignmentController::class)
        ->only(['index', 'create', 'store', 'show']);
    Route::post('/employee-asset-assignments/{employeeAssetAssignment}/return', [\App\Http\Controllers\EmployeeAssetAssignmentController::class, 'returnAsset'])
        ->name('employee-asset-assignments.return');

    Route::get('/employee-asset-reports', [\App\Http\Controllers\EmployeeAssetReportController::class, 'index'])->name('employee-asset-reports.index');
    Route::get('/employee-asset-reports/export', [\App\Http\Controllers\EmployeeAssetReportController::class, 'export'])->name('employee-asset-reports.export');

    // =========================================================================
    // Skill Management — Quản lý Kỹ năng / Skillset
    // =========================================================================
    Route::resource('skills', \App\Http\Controllers\SkillController::class);
    Route::get('/skills/{skill}/employees', [\App\Http\Controllers\SkillController::class, 'employees'])->name('skills.employees');
    Route::put('/skills/{skill}/employees', [\App\Http\Controllers\SkillController::class, 'updateEmployees'])->name('skills.employees.update');
    Route::delete('/skill-categories/{category}', [\App\Http\Controllers\SkillController::class, 'destroyCategory'])->name('skill-categories.destroy');

    // Employee Skillset (Đánh giá năng lực nhân viên)
    Route::get('/employees/{employee}/skills', [\App\Http\Controllers\EmployeeSkillController::class, 'show'])->name('employee-skills.show');
    Route::get('/employees/{employee}/skills/edit', [\App\Http\Controllers\EmployeeSkillController::class, 'edit'])->name('employee-skills.edit');
    Route::put('/employees/{employee}/skills', [\App\Http\Controllers\EmployeeSkillController::class, 'update'])->name('employee-skills.update');

    // =========================================================================
    // Department KPI - Ghi nhận KPI Bộ phận
    // =========================================================================
    Route::get('/api/department-kpi-criteria', [\App\Http\Controllers\DepartmentKpiCriterionController::class, 'getByDepartment'])->name('api.department-kpi-criteria');
    Route::resource('department-kpi-criteria', \App\Http\Controllers\DepartmentKpiCriterionController::class);
    Route::resource('department-kpis', \App\Http\Controllers\DepartmentKpiController::class);
    // =========================================================================
    // Employee Sale Revenue - Ghi nhận doanh số nhân viên kinh doanh
    // =========================================================================
    Route::get('/employee-sales-revenues/get-suggested', [\App\Http\Controllers\EmployeeSaleRevenueController::class, 'getSuggestedRevenue'])->name('employee-sales-revenues.suggested');
    Route::resource('employee-sales-revenues', \App\Http\Controllers\EmployeeSaleRevenueController::class);

    // =========================================================================
    // Payroll & Attendance - Lương và chấm công
    // =========================================================================
    Route::resource('work-locations', WorkLocationController::class);
    Route::resource('salary-components', SalaryComponentController::class);
    Route::get('employees/{employee}/salary-setup', [EmployeeSalaryComponentController::class, 'edit'])->name('employees.salary-setup');
    Route::put('employees/{employee}/salary-setup', [EmployeeSalaryComponentController::class, 'update'])->name('employees.salary-setup.update');
    
    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('attendance/check-in', [AttendanceController::class, 'checkIn'])->name('attendance.check-in');
    Route::post('attendance/check-out', [AttendanceController::class, 'checkOut'])->name('attendance.check-out');
    Route::post('/attendance/resolve-location', [AttendanceController::class, 'resolveLocation'])->name('attendance.resolve-location');
    Route::get('attendances/manage', [AttendanceController::class, 'manage'])->name('attendance.manage');
    
    Route::resource('payrolls', PayrollController::class);
    Route::patch('payrolls/{payroll}/status', [PayrollController::class, 'updateStatus'])->name('payrolls.updateStatus');

    // =========================================================================
    // Multi-Currency Management — Quản lý Đa tiền tệ
    // =========================================================================
    Route::get('/currencies', [\App\Http\Controllers\CurrencyController::class, 'index'])->name('currencies.index');
    Route::put('/currencies/{currency}', [\App\Http\Controllers\CurrencyController::class, 'update'])->name('currencies.update');
    Route::post('/currencies/{currency}/toggle', [\App\Http\Controllers\CurrencyController::class, 'toggle'])->name('currencies.toggle');

    // Exchange Rates (Tỷ giá hối đoái)
    Route::get('/exchange-rates', [\App\Http\Controllers\ExchangeRateController::class, 'index'])->name('exchange-rates.index');
    Route::post('/exchange-rates', [\App\Http\Controllers\ExchangeRateController::class, 'store'])->name('exchange-rates.store');
    Route::put('/exchange-rates/{exchangeRate}', [\App\Http\Controllers\ExchangeRateController::class, 'update'])->name('exchange-rates.update');
    Route::post('/exchange-rates/fetch-today', [\App\Http\Controllers\ExchangeRateController::class, 'fetchToday'])->name('exchange-rates.fetch-today');

    // API: Lấy tỷ giá cho AJAX (dùng trong form tạo đơn hàng)
    Route::get('/api/exchange-rate', [\App\Http\Controllers\ExchangeRateController::class, 'getRate'])->name('api.exchange-rate');

    // =========================================================================
    // Marketing Events — Quản lý sự kiện Marketing
    // =========================================================================
    Route::resource('marketing-events', \App\Http\Controllers\MarketingEventController::class);
    Route::post('/marketing-events/{marketingEvent}/submit-approval', [\App\Http\Controllers\MarketingEventController::class, 'submitApproval'])->name('marketing-events.submit-approval');
    Route::post('/marketing-events/{marketingEvent}/approve', [\App\Http\Controllers\MarketingEventController::class, 'approve'])->name('marketing-events.approve');
    Route::post('/marketing-events/{marketingEvent}/reject', [\App\Http\Controllers\MarketingEventController::class, 'reject'])->name('marketing-events.reject');
    Route::post('/marketing-events/{marketingEvent}/complete', [\App\Http\Controllers\MarketingEventController::class, 'complete'])->name('marketing-events.complete');
    Route::post('/marketing-events/{marketingEvent}/customers', [\App\Http\Controllers\MarketingEventController::class, 'addCustomers'])->name('marketing-events.customers.add');
    Route::delete('/marketing-events/{marketingEvent}/customers/{customer}', [\App\Http\Controllers\MarketingEventController::class, 'removeCustomer'])->name('marketing-events.customers.remove');
    Route::patch('/marketing-events/{marketingEvent}/customers/{customer}/status', [\App\Http\Controllers\MarketingEventController::class, 'updateCustomerStatus'])->name('marketing-events.customers.status');
    Route::patch('/marketing-events/{marketingEvent}/customers/status/bulk', [\App\Http\Controllers\MarketingEventController::class, 'bulkUpdateCustomerStatus'])->name('marketing-events.customers.status.bulk');

    // --- Marketing Ticket/Request Routes ---
    Route::post('/marketing-events/{marketingEvent}/tickets', [\App\Http\Controllers\MarketingRequestController::class, 'storeTicket'])->name('marketing-events.tickets.store');
    Route::post('/marketing-requests/{marketingRequest}/assign', [\App\Http\Controllers\MarketingRequestController::class, 'assignPic'])->name('marketing-requests.assign');
    Route::post('/marketing-requests/{marketingRequest}/pickup', [\App\Http\Controllers\MarketingRequestController::class, 'pickup'])->name('marketing-requests.pickup');
    Route::post('/marketing-requests/{marketingRequest}/accept', [\App\Http\Controllers\MarketingRequestController::class, 'acceptRequest'])->name('marketing-requests.accept');
    Route::post('/marketing-requests/{marketingRequest}/status', [\App\Http\Controllers\MarketingRequestController::class, 'updateStatus'])->name('marketing-requests.status.update');
    Route::post('/marketing-requests/' . '{marketingRequest}/comments', [\App\Http\Controllers\MarketingRequestController::class, 'addComment'])->name('marketing-requests.comments.store');
    Route::post('/marketing-requests/{marketingRequest}/allocate-items', [\App\Http\Controllers\MarketingRequestController::class, 'allocateItems'])->name('marketing-requests.allocate-items');
    Route::delete('/marketing-requests/{marketingRequest}/items/{transaction}', [\App\Http\Controllers\MarketingRequestController::class, 'removeItemTransaction'])->name('marketing-requests.remove-item');

    // --- Marketing Supplier Funds & Receivables ---
    Route::get('/marketing-events/funds/template', [\App\Http\Controllers\MarketingEventController::class, 'downloadFundTemplate'])->name('marketing-events.funds.template');
    Route::post('/marketing-events/funds/import', [\App\Http\Controllers\MarketingEventController::class, 'importFunds'])->name('marketing-events.funds.import');
    Route::post('/marketing-events/funds', [\App\Http\Controllers\MarketingEventController::class, 'storeFund'])->name('marketing-events.funds.store');
    Route::put('/marketing-events/funds/{fund}', [\App\Http\Controllers\MarketingEventController::class, 'updateFund'])->name('marketing-events.funds.update');
    Route::delete('/marketing-events/funds/{fund}', [\App\Http\Controllers\MarketingEventController::class, 'destroyFund'])->name('marketing-events.funds.destroy');
    Route::get('/marketing-events/funds/{fund}/transactions', [\App\Http\Controllers\MarketingEventController::class, 'fundTransactions'])->name('marketing-events.funds.transactions');
    Route::post('/marketing-events/receivables', [\App\Http\Controllers\MarketingEventController::class, 'storeReceivable'])->name('marketing-events.receivables.store');
    Route::put('/marketing-events/receivables/{transaction}', [\App\Http\Controllers\MarketingEventController::class, 'updateReceivable'])->name('marketing-events.receivables.update');
    Route::delete('/marketing-events/receivables/{transaction}', [\App\Http\Controllers\MarketingEventController::class, 'destroyReceivable'])->name('marketing-events.receivables.destroy');
    Route::post('/marketing-events/transactions/{transaction}/collect', [\App\Http\Controllers\MarketingEventController::class, 'collectDebt'])->name('marketing-events.transactions.collect');

    // =========================================================================
    // Quản lý giao việc
    // =========================================================================
    Route::prefix('tasks')->name('tasks.')->controller(\App\Http\Controllers\TaskSettingsController::class)->group(function () {
        Route::get('/settings', 'index')->name('settings');
        Route::post('/settings/rules', 'saveRules')->name('settings.rules');
        Route::post('/settings/departments', 'storeDepartment')->name('settings.departments.store');
        Route::put('/settings/departments/{department}', 'updateDepartment')->name('settings.departments.update');
        Route::delete('/settings/departments/{department}', 'destroyDepartment')->name('settings.departments.destroy');
        Route::post('/settings/staff', 'saveStaff')->name('settings.staff');
        Route::post('/settings/import', 'importOrg')->name('settings.import');
    });
    Route::prefix('tasks')->name('tasks.')->controller(\App\Http\Controllers\TaskController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{task}', 'show')->name('show');
        Route::get('/{task}/edit', 'edit')->name('edit');
        Route::put('/{task}', 'update')->name('update');
        Route::post('/{task}/assign', 'assign')->name('assign');
        Route::post('/{task}/start', 'start')->name('start');
        Route::post('/{task}/progress', 'progress')->name('progress');
        Route::post('/{task}/submit', 'submit')->name('submit');
        Route::post('/{task}/review', 'review')->name('review');
        Route::post('/{task}/cancel', 'cancel')->name('cancel');
        Route::post('/{task}/comment', 'comment')->name('comment');
        Route::post('/{task}/extensions', 'requestExtension')->name('extensions.store');
        Route::post('/{task}/extensions/{extension}', 'reviewExtension')->name('extensions.review');
        Route::post('/{task}/checklist', 'storeChecklist')->name('checklist.store');
        Route::post('/{task}/checklist/{item}/toggle', 'toggleChecklist')->name('checklist.toggle');
        Route::delete('/{task}/checklist/{item}', 'destroyChecklist')->name('checklist.destroy');
        Route::post('/{task}/collaborators', 'storeCollaborators')->name('collaborators.store');
        Route::delete('/{task}/collaborators/{collaborator}', 'destroyCollaborator')->name('collaborators.destroy');
        Route::post('/{task}/attachments', 'storeAttachments')->name('attachments.store');
        Route::get('/{task}/attachments/{attachment}', 'downloadAttachment')->name('attachments.download');
        Route::delete('/{task}/attachments/{attachment}', 'destroyAttachment')->name('attachments.destroy');
    });

    // =========================================================================
    // Meeting Room Booking (ME 1)
    // =========================================================================
    Route::post('/meeting-rooms/manage/rooms', [\App\Http\Controllers\MeetingRoomBookingController::class, 'storeRoom'])->name('meeting-rooms.rooms.store');
    Route::put('/meeting-rooms/manage/rooms/{room}', [\App\Http\Controllers\MeetingRoomBookingController::class, 'updateRoom'])->name('meeting-rooms.rooms.update');
    Route::delete('/meeting-rooms/manage/rooms/{room}', [\App\Http\Controllers\MeetingRoomBookingController::class, 'destroyRoom'])->name('meeting-rooms.rooms.destroy');
    Route::resource('meeting-rooms', \App\Http\Controllers\MeetingRoomBookingController::class);
    Route::post('/meeting-rooms/{booking}/respond', [\App\Http\Controllers\MeetingRoomBookingController::class, 'respond'])->name('meeting-rooms.respond');

    // =========================================================================
    // Sales Revenue Tracking — Tổng Doanh Số (Theo dõi & Thanh toán)
    // =========================================================================
    Route::get('/sales-revenues', [\App\Http\Controllers\SalesRevenueController::class, 'index'])->name('sales-revenues.index');
    Route::post('/sales-revenues/sync', [\App\Http\Controllers\SalesRevenueController::class, 'syncFromPO'])->name('sales-revenues.sync');
    Route::patch('/sales-revenues/{salesRevenue}/cell', [\App\Http\Controllers\SalesRevenueController::class, 'updateCell'])->name('sales-revenues.update-cell');
    Route::delete('/sales-revenues/{salesRevenue}', [\App\Http\Controllers\SalesRevenueController::class, 'destroy'])->name('sales-revenues.destroy');
    Route::get('/sales-revenues/export/excel', [\App\Http\Controllers\SalesRevenueController::class, 'export'])->name('sales-revenues.export');

    // =========================================================================
    // Technical Module Routes
    // =========================================================================
    Route::get('/technical/dashboard', [\App\Http\Controllers\TechnicalDashboardController::class, 'index'])->name('technical.dashboard');
    Route::get('/technical/export', [\App\Http\Controllers\TechnicalDashboardController::class, 'export'])->name('technical.export');
    
    Route::get('/technical/serial-lookup', [\App\Http\Controllers\TechnicalSerialLookupController::class, 'index'])->name('technical.serial-lookup');
    Route::get('/technical/support-logs', [\App\Http\Controllers\TechnicalSupportLogController::class, 'index'])->name('technical.support-logs.index');
    Route::get('/technical/support-logs/export', [\App\Http\Controllers\TechnicalSupportLogController::class, 'export'])->name('technical.support-logs.export');
    Route::post('/technical/support-logs', [\App\Http\Controllers\TechnicalSupportLogController::class, 'storeCentralized'])->name('technical.support-logs.store-centralized');
    Route::put('/technical/support-logs/{id}', [\App\Http\Controllers\TechnicalSupportLogController::class, 'updateCentralized'])->name('technical.support-logs.update-centralized');
    Route::delete('/technical/support-logs/{id}', [\App\Http\Controllers\TechnicalSupportLogController::class, 'destroyCentralized'])->name('technical.support-logs.destroy-centralized');
    
    Route::get('/technical-tickets/check-duplicate', [\App\Http\Controllers\TechnicalTicketController::class, 'checkDuplicate'])->name('technical-tickets.check-duplicate');
    Route::post('/technical-tickets/{ticket}/pickup', [\App\Http\Controllers\TechnicalTicketController::class, 'pickup'])->name('technical-tickets.pickup');
    Route::put('/technical-tickets/{ticket}/progress', [\App\Http\Controllers\TechnicalTicketController::class, 'updateProgress'])->name('technical-tickets.update-progress');
    Route::post('/technical-tickets/{ticket}/handover', [\App\Http\Controllers\TechnicalTicketController::class, 'handover'])->name('technical-tickets.handover');
    Route::resource('technical-tickets', \App\Http\Controllers\TechnicalTicketController::class);
    
    Route::post('/technical-tickets/{ticket}/comments', [\App\Http\Controllers\TechnicalTicketController::class, 'storeComment'])->name('technical-tickets.comments.store');
    Route::post('/technical-tickets/{ticket}/attachments', [\App\Http\Controllers\TechnicalTicketController::class, 'uploadAttachment'])->name('technical-tickets.attachments.upload');
    Route::get('/technical-tickets/{ticket}/attachments/{attachment}', [\App\Http\Controllers\TechnicalTicketController::class, 'downloadAttachment'])->name('technical-tickets.attachments.download');
    Route::delete('/technical-tickets/{ticket}/attachments/{attachment}', [\App\Http\Controllers\TechnicalTicketController::class, 'deleteAttachment'])->name('technical-tickets.attachments.delete');
    
    Route::post('/technical-tickets/{ticket}/support-logs', [\App\Http\Controllers\TechnicalSupportLogController::class, 'store'])->name('technical-tickets.support-logs.store');
    Route::put('/technical-tickets/{ticket}/support-logs/{id}', [\App\Http\Controllers\TechnicalSupportLogController::class, 'update'])->name('technical-tickets.support-logs.update');
    Route::delete('/technical-tickets/{ticket}/support-logs/{id}', [\App\Http\Controllers\TechnicalSupportLogController::class, 'destroy'])->name('technical-tickets.support-logs.destroy');

    // =========================================================================
    // User Guide / Help Center Routes
    // =========================================================================
    Route::get('/user-guide', [\App\Http\Controllers\UserGuideController::class, 'index'])->name('user-guide.index');
    Route::get('/user-guide/download', [\App\Http\Controllers\UserGuideController::class, 'download'])->name('user-guide.download');
    Route::post('/user-guide/upload', [\App\Http\Controllers\UserGuideController::class, 'upload'])->name('user-guide.upload');
});

// Auth routes (login, logout, etc.)
require __DIR__ . '/auth.php';

// URL không tồn tại vẫn đi qua middleware 'web' (có session) để trang 404 hiển thị đúng
// người dùng đang đăng nhập và nút Đăng xuất, thay vì hiện 'Guest'.
Route::fallback(function () {
    abort(404);
});
