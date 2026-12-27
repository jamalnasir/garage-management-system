<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Auth\SignInCodeController;
use App\Http\Controllers\Auth\TwoStepController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BayController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BookingRequestController;
use App\Http\Controllers\CashController;
use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\CheckInController;
use App\Http\Controllers\ClaimController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractPlanController;
use App\Http\Controllers\CreditNoteController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerEstimateController;
use App\Http\Controllers\CustomerInvoiceController;
use App\Http\Controllers\CustomerStatementController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\EquipmentCheckController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\EstimateEmailController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FleetController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\InsurerController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceEmailController;
use App\Http\Controllers\JobCardController;
use App\Http\Controllers\JobCardItemController;
use App\Http\Controllers\JobCardItemStockController;
use App\Http\Controllers\JobCardNoteController;
use App\Http\Controllers\JobCardPlanController;
use App\Http\Controllers\JobCardStatusController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PartController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentReminderController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PlannerController;
use App\Http\Controllers\Portal;
use App\Http\Controllers\PortalLinkController;
use App\Http\Controllers\ProformaController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseReturnController;
use App\Http\Controllers\QualityCheckController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\ServiceReminderController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StockCountController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TaxReportController;
use App\Http\Controllers\TechnicianController;
use App\Http\Controllers\TimeEntryController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\WarrantyController;
use Illuminate\Support\Facades\Route;

Route::get('logo', [SettingsController::class, 'logo'])->name('logo');

Route::post('webhooks/stripe', StripeWebhookController::class)->name('webhooks.stripe');

Route::get('book', [BookingController::class, 'create'])->name('booking.create');
Route::post('book', [BookingController::class, 'store'])->middleware('throttle:6,60')->name('booking.store');
Route::get('book/thanks', [BookingController::class, 'thanks'])->name('booking.thanks');
Route::get('book/models', [BookingController::class, 'models'])->middleware('throttle:60,1')->name('booking.models');

Route::prefix('my')->name('portal.')->group(function () {
    Route::get('sign-in', [Portal\SessionController::class, 'create'])->name('sign-in');
    Route::post('sign-in', [Portal\SessionController::class, 'store'])->middleware('throttle:5,10')->name('sign-in.store');
    Route::get('enter/{token}', [Portal\SessionController::class, 'enter'])->middleware('throttle:20,10')->name('enter');
    Route::post('sign-out', [Portal\SessionController::class, 'destroy'])->name('sign-out');

    Route::middleware('portal')->group(function () {
        Route::get('/', Portal\HomeController::class)->name('home');
        Route::get('vehicles/{vehicle}', [Portal\HomeController::class, 'vehicle'])->name('vehicles.show');
        Route::get('estimates/{job_card}', [Portal\HomeController::class, 'estimate'])->name('estimates.show');
        Route::get('invoices/{invoice}', [Portal\HomeController::class, 'invoice'])->name('invoices.show');
        Route::get('appointments/new', [Portal\AppointmentController::class, 'create'])->name('appointments.create');
        Route::post('appointments', [Portal\AppointmentController::class, 'store'])->middleware('throttle:6,60')->name('appointments.store');
        Route::post('appointments/{appointment}/cancel', [Portal\AppointmentController::class, 'cancel'])->name('appointments.cancel');
        Route::get('complaint', [Portal\ComplaintController::class, 'create'])->name('complaints.create');
        Route::post('complaint', [Portal\ComplaintController::class, 'store'])->middleware('throttle:5,60')->name('complaints.store');
    });
});

Route::middleware('guest')->group(function () {
    Route::get('login', [SessionController::class, 'create'])->name('login');
    Route::post('login', [SessionController::class, 'store'])->middleware('throttle:10,1');
    Route::get('login/code', [SignInCodeController::class, 'create'])->name('login.code');
    Route::post('login/code', [SignInCodeController::class, 'store'])->middleware('throttle:6,1')->name('login.code.store');
});

Route::middleware('signed')->group(function () {
    Route::get('estimates/{job_card}', [CustomerEstimateController::class, 'show'])->name('estimates.show');
    Route::post('estimates/{job_card}', [CustomerEstimateController::class, 'update'])->name('estimates.update');
    Route::get('estimates/{job_card}/proforma', ProformaController::class)->name('estimates.proforma');
    Route::get('shared/photos/{photo}', [PhotoController::class, 'show'])->name('photos.customer');
    Route::get('your-invoice/{invoice}', [CustomerInvoiceController::class, 'show'])->name('customer.invoices.show');
    Route::get('your-invoice/{invoice}/pdf', [CustomerInvoiceController::class, 'pdf'])->name('customer.invoices.pdf');
    Route::post('your-invoice/{invoice}/pay', [CustomerInvoiceController::class, 'pay'])->name('customer.invoices.pay');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [SessionController::class, 'destroy'])->name('logout');

    Route::get('/', HomeController::class)->name('home');
    Route::get('board', BoardController::class)->name('board');

    Route::get('account/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('account/password', [PasswordController::class, 'update'])->name('password.update');
    Route::get('account/two-step', [TwoStepController::class, 'edit'])->name('two-step.edit');
    Route::post('account/two-step', [TwoStepController::class, 'store'])->middleware('throttle:10,1')->name('two-step.store');
    Route::put('account/two-step', [TwoStepController::class, 'update'])->name('two-step.update');
    Route::delete('account/two-step', [TwoStepController::class, 'destroy'])->name('two-step.destroy');

    Route::middleware('can:manage-records')->group(function () {
        Route::controller(CatalogueController::class)->prefix('vehicle-list')->name('catalogue.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('starter-list', 'loadStarterList')->name('starter-list');
            Route::get('models', 'models')->name('models');
            Route::get('vin/{vin}', 'vin')->middleware('throttle:30,1')->name('vin');
            Route::post('makes', 'storeMake')->name('makes.store');
            Route::get('makes/{vehicle_make}', 'show')->name('show');
            Route::delete('makes/{vehicle_make}', 'destroyMake')->name('makes.destroy');
            Route::post('makes/{vehicle_make}/models', 'storeModel')->name('models.store');
            Route::put('models/{vehicle_model}', 'updateModel')->name('models.update');
            Route::delete('models/{vehicle_model}', 'destroyModel')->name('models.destroy');
            Route::post('models/{vehicle_model}/versions', 'storeVersion')->name('versions.store');
            Route::delete('versions/{vehicle_version}', 'destroyVersion')->name('versions.destroy');
        });

        Route::get('warranty', [WarrantyController::class, 'index'])->name('warranty.index');
        Route::put('job-cards/{job_card}/warranty', [WarrantyController::class, 'update'])->name('job-cards.warranty.update');
        Route::put('job-cards/{job_card}/claim', [ClaimController::class, 'update'])->name('job-cards.claim.update');
        Route::get('fleets', [FleetController::class, 'index'])->name('fleets.index');
        Route::get('fleets/{customer}', [FleetController::class, 'show'])->name('fleets.show');
        Route::get('fleets/{customer}/export', [FleetController::class, 'export'])->name('fleets.export');
        Route::resource('insurers', InsurerController::class)->except('destroy');
        Route::resource('customers', CustomerController::class);
        Route::post('customers/{customer}/portal-link', PortalLinkController::class)->name('customers.portal-link');
        Route::post('customers/{customer}/complaints', [ComplaintController::class, 'store'])->name('customers.complaints.store');
        Route::resource('complaints', ComplaintController::class)->only(['index', 'show', 'update']);
        Route::resource('customers.vehicles', VehicleController::class)
            ->shallow()
            ->except(['index', 'destroy']);

        Route::resource('job-cards', JobCardController::class)
            ->only(['create', 'store', 'edit', 'update']);

        Route::get('job-cards/{job_card}/check-in', [CheckInController::class, 'edit'])->name('job-cards.check-in.edit');
        Route::put('job-cards/{job_card}/check-in', [CheckInController::class, 'update'])->name('job-cards.check-in.update');
        Route::post('job-cards/{job_card}/items', [JobCardItemController::class, 'store'])->name('job-cards.items.store');
        Route::get('items/{item}/edit', [JobCardItemController::class, 'edit'])->name('items.edit');
        Route::put('items/{item}', [JobCardItemController::class, 'update'])->name('items.update');
        Route::delete('items/{item}', [JobCardItemController::class, 'destroy'])->name('items.destroy');
        Route::patch('items/{item}/approval', [JobCardItemController::class, 'decide'])->name('items.decide');
        Route::get('job-cards/{job_card}/proforma', ProformaController::class)->name('job-cards.proforma');
        Route::post('job-cards/{job_card}/estimate/email', EstimateEmailController::class)->name('job-cards.estimate.email');
        Route::put('job-cards/{job_card}/estimate/summary', [AssistantController::class, 'saveSummary'])->name('job-cards.summary.update');

        Route::middleware('throttle:20,1')->group(function () {
            Route::post('job-cards/{job_card}/suggested-work', [AssistantController::class, 'suggestWork'])->name('job-cards.suggested-work.store');
            Route::post('job-cards/{job_card}/estimate/summary/draft', [AssistantController::class, 'draftSummary'])->name('job-cards.summary.draft');
            Route::post('complaints/{complaint}/reply-draft', [AssistantController::class, 'draftComplaintReply'])->name('complaints.reply-draft');
        });
        Route::delete('job-cards/{job_card}/suggested-work', [AssistantController::class, 'dismissWork'])->name('job-cards.suggested-work.destroy');

        Route::get('job-cards/{job_card}/invoice/create', [InvoiceController::class, 'create'])->name('job-cards.invoice.create');
        Route::post('job-cards/{job_card}/invoice', [InvoiceController::class, 'store'])->name('job-cards.invoice.store');
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::post('invoices/{invoice}/email', InvoiceEmailController::class)->name('invoices.email');
        Route::post('invoices/{invoice}/reminder', PaymentReminderController::class)->name('invoices.reminder');
        Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('invoices.payments.store');
        Route::post('job-cards/{job_card}/deposits', [DepositController::class, 'store'])->name('job-cards.deposits.store');
        Route::get('credit-notes/{credit_note}/pdf', [CreditNoteController::class, 'pdf'])->name('credit-notes.pdf');
        Route::get('customers/{customer}/statement', [CustomerStatementController::class, 'show'])->name('customers.statement');
        Route::post('customers/{customer}/statement', [CustomerStatementController::class, 'email'])->name('customers.statement.email');

        Route::get('technicians', [TechnicianController::class, 'index'])->name('technicians.index');
        Route::get('technicians/{user}', [TechnicianController::class, 'show'])->name('technicians.show');
        Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::put('attendance/{user}', [AttendanceController::class, 'update'])->name('attendance.update');

        Route::get('planner', PlannerController::class)->name('planner');
        Route::patch('job-cards/{job_card}/plan', JobCardPlanController::class)->name('job-cards.plan');
        Route::resource('bays', BayController::class)->only(['index', 'store', 'edit', 'update']);
        Route::resource('equipment', EquipmentController::class)->except('destroy');
        Route::post('equipment/{equipment}/checks', [EquipmentCheckController::class, 'store'])->name('equipment.checks.store');

        Route::resource('appointments', AppointmentController::class)->except(['show', 'destroy']);
        Route::patch('appointments/{appointment}/status', [AppointmentController::class, 'status'])->name('appointments.status');

        Route::get('booking-requests', [BookingRequestController::class, 'index'])->name('booking-requests.index');
        Route::post('booking-requests/{booking_request}/accept', [BookingRequestController::class, 'accept'])->name('booking-requests.accept');
        Route::post('booking-requests/{booking_request}/decline', [BookingRequestController::class, 'decline'])->name('booking-requests.decline');
        Route::get('service-due', [ServiceReminderController::class, 'index'])->name('service-due.index');
        Route::post('vehicles/{vehicle}/service-reminder', [ServiceReminderController::class, 'store'])->name('vehicles.service-reminder.store');
        Route::patch('vehicles/{vehicle}/service-reminder', [ServiceReminderController::class, 'update'])->name('vehicles.service-reminder.update');
        Route::put('vehicles/{vehicle}/next-service', [ServiceReminderController::class, 'reschedule'])->name('vehicles.next-service');

        Route::post('services/starter-list', [ServiceController::class, 'loadStarterList'])->name('services.starter-list');
        Route::resource('services', ServiceController::class)->except(['show', 'destroy']);
        Route::post('job-cards/{job_card}/services', [ServiceController::class, 'addToJobCard'])->name('job-cards.services.store');
        Route::delete('time-entries/{time_entry}', [TimeEntryController::class, 'destroy'])->name('time-entries.destroy');

        Route::resource('packages', PackageController::class)->except(['show', 'destroy']);
        Route::post('job-cards/{job_card}/packages', [PackageController::class, 'addToJobCard'])->name('job-cards.packages.store');
        Route::resource('contract-plans', ContractPlanController::class)->except(['show', 'destroy']);
        Route::resource('contracts', ContractController::class)->only(['index', 'create', 'store', 'show']);
        Route::post('contracts/{contract}/payments', [ContractController::class, 'pay'])->name('contracts.payments.store');
        Route::post('contracts/{contract}/cancel', [ContractController::class, 'cancel'])->name('contracts.cancel');
        Route::post('job-cards/{job_card}/contract-services', [ContractController::class, 'cover'])->name('job-cards.contract-services.store');

        Route::get('petty-cash', [CashController::class, 'index'])->name('cash.index');
        Route::post('petty-cash', [CashController::class, 'store'])->name('cash.store');
        Route::resource('expenses', ExpenseController::class)->except('show');
        Route::get('expenses/{expense}/receipt', [ExpenseController::class, 'receipt'])->name('expenses.receipt');
    });

    // Parts and suppliers are also open to someone who only runs the stores.
    Route::middleware('can:manage-stock')->group(function () {
        Route::get('parts/labels', [PartController::class, 'labels'])->name('parts.labels');
        Route::get('stock-count', [StockCountController::class, 'edit'])->name('stock-count.edit');
        Route::post('stock-count', [StockCountController::class, 'update'])->name('stock-count.update');
        Route::resource('parts', PartController::class)->except('destroy');
        Route::post('parts/{part}/count', [PartController::class, 'count'])->name('parts.count');
        Route::resource('suppliers', SupplierController::class)->except('destroy');
        Route::resource('purchases', PurchaseController::class)->only(['index', 'create', 'store', 'show']);
        Route::post('purchases/{purchase}/returns', [PurchaseReturnController::class, 'store'])->name('purchases.returns.store');
        Route::patch('purchases/{purchase}/pay', [PurchaseController::class, 'pay'])->name('purchases.pay');
        Route::delete('purchases/{purchase}/payments/{payment}', [PurchaseController::class, 'unpay'])->middleware('can:manage-staff')->name('purchases.payments.destroy');

        Route::resource('purchase-orders', PurchaseOrderController::class)->only(['index', 'create', 'store', 'show']);
        Route::get('purchase-orders/{purchase_order}/pdf', [PurchaseOrderController::class, 'pdf'])->name('purchase-orders.pdf');
        Route::post('purchase-orders/{purchase_order}/send', [PurchaseOrderController::class, 'send'])->name('purchase-orders.send');
        Route::post('purchase-orders/{purchase_order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
    });

    Route::post('attendance/clock-in', [AttendanceController::class, 'clockIn'])->name('attendance.clock-in');
    Route::post('attendance/clock-out', [AttendanceController::class, 'clockOut'])->name('attendance.clock-out');

    Route::resource('job-cards', JobCardController::class)->only(['index', 'show']);
    Route::patch('job-cards/{job_card}/status', JobCardStatusController::class)->name('job-cards.status');
    Route::post('job-cards/{job_card}/notes', JobCardNoteController::class)->name('job-cards.notes.store');
    Route::get('photos/{photo}', [PhotoController::class, 'show'])->name('photos.show');
    Route::delete('photos/{photo}', [PhotoController::class, 'destroy'])->name('photos.destroy');
    Route::post('job-cards/{job_card}/inspection', [InspectionController::class, 'store'])->name('job-cards.inspection.store');
    Route::get('job-cards/{job_card}/inspection', [InspectionController::class, 'edit'])->name('job-cards.inspection.edit');
    Route::put('job-cards/{job_card}/inspection', [InspectionController::class, 'update'])->name('job-cards.inspection.update');
    Route::get('job-cards/{job_card}/quality-check', [QualityCheckController::class, 'edit'])->name('job-cards.quality.edit');
    Route::put('job-cards/{job_card}/quality-check', [QualityCheckController::class, 'update'])->name('job-cards.quality.update');
    Route::post('job-cards/{job_card}/time-entries', [TimeEntryController::class, 'store'])->name('job-cards.time-entries.store');
    Route::patch('time-entries/{time_entry}', [TimeEntryController::class, 'update'])->name('time-entries.stop');
    Route::post('items/{item}/issue', [JobCardItemStockController::class, 'store'])->name('items.issue');
    Route::delete('items/{item}/issue', [JobCardItemStockController::class, 'destroy'])->name('items.return');

    Route::middleware('can:view-reports')->group(function () {
        Route::get('reports', ReportController::class)->name('reports');
        Route::get('reports/tax', TaxReportController::class)->name('reports.tax');
        Route::get('reports/export/{dataset}', ExportController::class)->name('reports.export');
    });

    Route::middleware('can:manage-staff')->group(function () {
        Route::delete('petty-cash/{cash_entry}', [CashController::class, 'destroy'])->name('cash.destroy');
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::post('invoices/{invoice}/credit-notes', [CreditNoteController::class, 'store'])->name('invoices.credit-notes.store');
        Route::delete('payments/{payment}', [PaymentController::class, 'destroy'])->name('payments.destroy');

        Route::get('audit-log', AuditLogController::class)->name('audit.index');
        Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('backups', [BackupController::class, 'store'])->middleware('throttle:6,10')->name('backups.store');
        Route::get('backups/{backup}', [BackupController::class, 'show'])->name('backups.show');
        Route::post('staff/{user}/two-step/reset', [TwoStepController::class, 'reset'])->name('staff.two-step.reset');

        Route::resource('staff', StaffController::class)
            ->parameters(['staff' => 'user'])
            ->except(['show', 'destroy']);
    });
});
