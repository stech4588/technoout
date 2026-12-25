<?php
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\CompanyTeamController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Http\Middleware\SelectPublicCompany;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\LedgerController;
use App\Http\Controllers\Admin\ProcurementController;
use App\Http\Controllers\Admin\PurchaseRequestController;
use App\Http\Controllers\Admin\QuotationBillingController;
use App\Http\Controllers\Admin\ResourceController;
use App\Http\Controllers\PublicSiteController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AccessController;

Route::middleware(SelectPublicCompany::class)->group(function () {
    Route::get('/', [PublicSiteController::class,'home'])->name('home');
Route::get('/catalog', [PublicSiteController::class,'catalog'])->name('catalog');
Route::get('/products/{product:slug}', [PublicSiteController::class,'product'])->name('products.show');
Route::get('/contact', [PublicSiteController::class,'contact'])->name('contact');
Route::get('/quote', [PublicSiteController::class,'quote'])->name('quote');
Route::post('/contact', [PublicSiteController::class,'submitContact'])->middleware('throttle:5,1')->name('contact.submit');
});
Route::get('/documents/quotation/{token}', [PublicSiteController::class,'quotation'])->middleware(SelectPublicCompany::class.':quotation')->name('public.quotation');
Route::post('/documents/quotation/{token}/respond', [PublicSiteController::class,'respondQuotation'])->middleware([SelectPublicCompany::class.':quotation','throttle:10,1'])->name('public.quotation.respond');
Route::get('/documents/invoice/{token}', [PublicSiteController::class,'invoice'])->middleware(SelectPublicCompany::class.':invoice')->name('public.invoice');

Route::get('/dashboard', fn () => redirect()->route('admin.dashboard'))
    ->middleware('auth')
    ->name('dashboard');

Route::prefix('admin')->name('admin.')->middleware(['auth','active','verified','role:Super Admin|Sales|Accounts|Catalog Manager|Content Editor|Support|Company Admin|Company Staff',EnsureCompanyAccess::class])->group(function(){
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/ledger', LedgerController::class)->middleware('permission:ledger.view')->name('ledger');
    Route::post('/branches', [ProcurementController::class, 'addBranch'])->middleware('role:Super Admin|Company Admin')->name('branches.store');

    Route::prefix('procurement')->name('procurement.')->middleware('permission:purchase.manage|purchase.approve')->group(function () {
        Route::get('/', [ProcurementController::class, 'index'])->name('index');
        Route::get('/orders/{order}', [ProcurementController::class, 'show'])->name('show');
        Route::get('/requests', [PurchaseRequestController::class, 'index'])->name('requests.index');
        Route::get('/requests/{rfq}', [PurchaseRequestController::class, 'show'])->name('requests.show');
        Route::post('/requests/{rfq}/approve', [PurchaseRequestController::class, 'approve'])->middleware('permission:purchase.approve')->name('requests.approve');
        Route::post('/requests/{rfq}/award', [PurchaseRequestController::class, 'award'])->middleware('permission:purchase.approve')->name('requests.award');
        Route::post('/orders/{order}/approve', [ProcurementController::class, 'approve'])->middleware('permission:purchase.approve')->name('approve');

        Route::middleware('permission:purchase.manage')->group(function () {
            Route::post('/warehouses', [ProcurementController::class, 'addWarehouse'])->name('warehouses.store');
            Route::post('/requests', [PurchaseRequestController::class, 'store'])->name('requests.store');
            Route::post('/requests/{rfq}/bids', [PurchaseRequestController::class, 'bid'])->name('requests.bid');
            Route::post('/orders', [ProcurementController::class, 'createOrder'])->name('orders.store');
            Route::post('/orders/{order}/receive', [ProcurementController::class, 'receive'])->name('receive');
            Route::post('/receipts/{receipt}/bill', [ProcurementController::class, 'bill'])->name('bill');
            Route::post('/bills/{bill}/payments', [ProcurementController::class, 'pay'])->middleware('permission:payments.manage')->name('pay');
        });
    });

    Route::middleware('role:Super Admin|Company Admin')->prefix('access')->name('access.')->group(function () {
        Route::get('roles',[AccessController::class,'roles'])->name('roles');
        Route::post('roles',[AccessController::class,'saveRole'])->name('store');
        Route::put('roles/{id}',[AccessController::class,'saveRole'])->whereNumber('id')->name('update');
        Route::delete('roles/{id}',[AccessController::class,'deleteRole'])->whereNumber('id')->name('remove');
        Route::post('reset/{id}',[AccessController::class,'reset'])->whereNumber('id')->name('reset');
        Route::get('activity',[AccessController::class,'activity'])->name('activity');
    });
    Route::middleware('role:Super Admin')->group(function () {
        Route::get('/users',[AccessController::class,'users'])->name('users.index');
        Route::get('/users/create',[AccessController::class,'users'])->name('users.create');
        Route::get('/users/{id}/edit',[AccessController::class,'users'])->whereNumber('id')->name('users.edit');
        Route::post('/users',[AccessController::class,'saveUser'])->name('users.store');
        Route::put('/users/{id}',[AccessController::class,'saveUser'])->whereNumber('id')->name('users.update');
        Route::delete('/users/{id}', [AccessController::class, 'deleteUser'])->whereNumber('id')->name('users.destroy');
        Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
        Route::patch('/companies/{company}/status', [CompanyController::class, 'status'])->name('companies.status');
        Route::post('/companies/{company}/users/{user}/invite', [CompanyController::class, 'resend'])->name('companies.invite');
    });

    Route::middleware('role:Company Admin')->group(function () {
        Route::get('/company/team', [CompanyTeamController::class, 'index'])->name('company.team.index');
        Route::post('/company/team', [CompanyTeamController::class, 'store'])->name('company.team.store');
        Route::patch('/company/team/{user}', [CompanyTeamController::class, 'update'])->name('company.team.update');
        Route::post('/company/team/{user}/invite', [CompanyTeamController::class, 'resend'])->name('company.team.invite');
    });
    Route::post('/inquiries/{inquiry}/quotation',[DocumentController::class,'quote'])->middleware('permission:quotations.manage')->name('inquiries.quote');
    Route::get('/inquiries/{inquiry}/attachments/{index}',[ResourceController::class,'inquiryAttachment'])->whereNumber('index')->middleware('permission:inquiries.manage')->name('inquiries.attachments');
    Route::put('/quotations/{quotation}/details',[DocumentController::class,'updateQuotation'])->middleware('permission:quotations.manage')->name('quotations.details');
    Route::post('/quotations/{quotation}/approve', [DocumentController::class, 'approveQuotation'])->middleware('permission:quotations.approve')->name('quotations.approve');
    Route::post('/quotations/{quotation}/reopen', [DocumentController::class, 'reopenQuotation'])->middleware('permission:quotations.manage')->name('quotations.reopen');
    Route::get('/invoices/billable', [QuotationBillingController::class, 'index'])->middleware('permission:invoices.manage')->name('quotations.billing.index');
    Route::get('/quotations/{quotation}/billing', [QuotationBillingController::class, 'show'])->middleware('permission:invoices.manage')->name('quotations.billing');
    Route::post('/quotations/{quotation}/fulfilments', [QuotationBillingController::class, 'fulfil'])->middleware('permission:invoices.manage')->name('quotations.fulfil');
    Route::post('/quotations/{quotation}/invoice', [QuotationBillingController::class, 'invoice'])->middleware('permission:invoices.manage')->name('quotations.invoice');
    Route::post('/invoices/{invoice}/approve', [QuotationBillingController::class, 'approve'])->middleware('permission:invoices.approve')->name('invoices.approve');
    Route::post('/invoices/{invoice}/issue', [QuotationBillingController::class, 'issue'])->middleware('permission:invoices.manage')->name('invoices.issue');
    Route::post('/invoices/{invoice}/payments',[DocumentController::class,'payment'])->middleware('permission:payments.manage')->name('invoices.payment');
    Route::post('/payments/{payment}/reverse',[DocumentController::class,'reversePayment'])->middleware('permission:payments.manage')->name('payments.reverse');
    Route::post('/invoices/{invoice}/void',[DocumentController::class,'voidInvoice'])->middleware('permission:invoices.manage')->name('invoices.void');
    Route::get('/documents/{type}/{id}/pdf',[DocumentController::class,'pdf'])->middleware('permission:quotations.manage|invoices.manage')->name('documents.pdf');
    Route::post('/documents/{type}/{id}/send',[DocumentController::class,'send'])->middleware('permission:emails.manage')->name('documents.send');
    Route::get('/{resource}/export',[ResourceController::class,'output'])->name('resources.export');
    Route::get('/{resource}/print',[ResourceController::class,'output'])->name('resources.print');
    Route::get('/{resource}',[ResourceController::class,'index'])->name('resources.index');
    Route::get('/{resource}/create',[ResourceController::class,'create'])->name('resources.create');
    Route::post('/{resource}',[ResourceController::class,'store'])->name('resources.store');
    Route::get('/{resource}/{id}/edit',[ResourceController::class,'edit'])->name('resources.edit');
    Route::put('/{resource}/{id}',[ResourceController::class,'update'])->name('resources.update');
    Route::delete('/{resource}/{id}',[ResourceController::class,'destroy'])->name('resources.destroy');
});

Route::redirect('/visitor-identification-and-management-solution','/visitor-management-solution',301);
Route::get('/{slug}',[PublicSiteController::class,'page'])->where('slug','about-us|company-history|core-values|our-team|brand-partners|our-brands|certifications|careers|latest-news|solutions|loading-bay-solution|parking-management-guidance-solution|perimeter-security-solutions|personnel-access-control-solution|rfid-etag-vehicle-access-control-solution|road-safety-solutions|visitor-management-solution|our-projects|support|technical-support|warranty|product-demonstration')->middleware(SelectPublicCompany::class)->name('content.show');
require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
