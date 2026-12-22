<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordOnboardingController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\QuickPinOnboardingController;
use App\Http\Controllers\Auth\RegisteredBusinessController;
use App\Http\Controllers\BusinessSettingController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\Inventory\CategoryController;
use App\Http\Controllers\Inventory\ProductController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OperationalDashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleCorrectionController;
use App\Http\Controllers\SaleDiscountRequestController;
use App\Http\Controllers\SalePaymentController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\WhatsAppAutomationController;
use App\Http\Controllers\WhatsAppLogController;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Http\Middleware\EnsureRegistrationOpen;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('home'))->name('home');

// Public company and legal pages. Static views that read only config('company'), deliberately
// outside the guest group so signed-in users can open them as well.
Route::view('/about', 'site.about')->name('about');
Route::view('/privacy', 'site.privacy')->name('privacy');
Route::view('/terms', 'site.terms')->name('terms');
Route::permanentRedirect('/about-us', '/about');
Route::permanentRedirect('/privacy-policy', '/privacy');
Route::permanentRedirect('/terms-of-service', '/terms');

Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'handle'])
    ->middleware(['whatsapp.webhook.size', 'throttle:whatsapp-webhook'])
    ->name('webhooks.whatsapp.handle');

Route::middleware('guest')->group(function () {
    // Public signup: provisions a new Business and signs its owner in.
    Route::get('/register', [RegisteredBusinessController::class, 'create'])
        ->middleware(EnsureRegistrationOpen::class)
        ->name('register');
    Route::post('/register', [RegisteredBusinessController::class, 'store'])
        ->middleware(['throttle:signup', EnsureRegistrationOpen::class])
        ->name('register.store');

    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.email');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Every signed-in screen, onboarding included, runs for the user's own active Business. Logout
    // stays outside so a refused session can always be ended.
    Route::middleware(['active', 'business', 'verified.owner', 'subscription'])->group(function () {
        // Email verification for public signup owners. Reachable before verification, by design.
        Route::get('/email/verify', [EmailVerificationController::class, 'notice'])
            // Not cached: the back button must ask the server again, which moves a finished stage on.
            ->middleware('cache.headers:no_store;private')->name('verification.notice');
        Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
        Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
            ->middleware('throttle:verification-resend')->name('verification.send');
        Route::put('/email/verify/address', [EmailVerificationController::class, 'correct'])
            ->middleware('throttle:verification-email')->name('verification.email.update');

        Route::get('/onboarding/password', [PasswordOnboardingController::class, 'edit'])
            ->middleware('cache.headers:no_store;private')->name('onboarding.password.edit');
        Route::post('/onboarding/password', [PasswordOnboardingController::class, 'update'])
            ->name('onboarding.password.update');

        Route::middleware('password.changed')->group(function () {
            Route::get('/onboarding/pin', [QuickPinOnboardingController::class, 'edit'])
                ->middleware('cache.headers:no_store;private')->name('onboarding.pin.edit');
            Route::post('/onboarding/pin', [QuickPinOnboardingController::class, 'store'])
                ->middleware('throttle:pin-setup')
                ->name('onboarding.pin.store');
            Route::post('/onboarding/pin/skip', [QuickPinOnboardingController::class, 'skip'])
                ->name('onboarding.pin.skip');

            // The headline dashboard: KPIs, revenue trend, low stock and recent sales.
            Route::get('/dashboard', DashboardController::class)
                ->middleware('pin.completed')
                ->name('dashboard');

            // The detailed operational breakdown that /dashboard used to render. Kept as its own
            // page rather than deleted: it carries period filters, ledger-integrity detection and
            // the full alert/recent breakdown, none of which the headline dashboard replaces.
            Route::get('/operations', OperationalDashboardController::class)
                ->middleware('pin.completed')
                ->name('operations');

            // Self-service profile. Open to every signed-in staff member, which is how Managers
            // and Sales Reps manage their own photograph without Admin involvement.
            Route::middleware('pin.completed')->group(function () {
                // Navbar type-ahead. Each half is gated by its own policy inside the controller,
                // so it discloses nothing the corresponding list page would not.
                Route::get('/search', GlobalSearchController::class)
                    ->middleware('throttle:60,1')
                    ->name('search');

                Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
                // Self-service personal details. Deliberately takes no {user}: the subject is the
                // authenticated account, so no request can aim this at another record.
                Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
                Route::post('/profile/photo', [ProfileController::class, 'storePhoto'])->name('profile.photo.store');
                Route::delete('/profile/photo', [ProfileController::class, 'destroyPhoto'])->name('profile.photo.destroy');
                Route::get('/business/logo', [BusinessSettingController::class, 'logo'])->name('settings.business.logo');
                // Serving is authorized per subject by UserPolicy::viewPhoto, so it lives outside
                // the Admin-only staff group: a staff member must be able to load their own avatar.
                Route::get('/users/{user}/photo', [ProfileController::class, 'photo'])->name('users.photo');
            });

            Route::middleware('pin.completed')->prefix('inventory')->name('inventory.')->group(function () {
                Route::get('/', [ProductController::class, 'index'])->name('index');
                Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
                // Live duplicate feedback for the product form. Restricted to users who may create
                // or update a product, so it adds no way for anyone else to enumerate the catalogue.
                Route::get('/products/check-duplicate', [ProductController::class, 'checkDuplicate'])->name('products.check-duplicate');
                Route::post('/products', [ProductController::class, 'store'])->name('products.store');
                Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
                Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
                Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
                Route::post('/products/{product}/adjust-stock', [ProductController::class, 'adjust'])->name('products.adjust');
                Route::post('/products/{product}/activate', [ProductController::class, 'activate'])->name('products.activate');
                Route::post('/products/{product}/deactivate', [ProductController::class, 'deactivate'])->name('products.deactivate');
                Route::post('/products/{product}/reactivate', [ProductController::class, 'reactivate'])->name('products.reactivate');
                // Archiving is the ordinary retirement path; force-destroy is the Admin-only
                // exception and is refused server-side for any product that has history.
                Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
                Route::delete('/products/{product}/force', [ProductController::class, 'forceDestroy'])->name('products.force-destroy');
                Route::get('/products/{product}/movements', [ProductController::class, 'movements'])->name('products.movements');
                // The image routes sit inside this authenticated, PIN-gated group on purpose: the
                // photograph is only ever shown on pages that already require the same access.
                Route::get('/products/{product}/image', [ProductController::class, 'image'])->name('products.image');
                Route::post('/products/{product}/image', [ProductController::class, 'storeImage'])->name('products.image.store');
                Route::delete('/products/{product}/image', [ProductController::class, 'destroyImage'])->name('products.image.destroy');

                Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
                Route::get('/categories/create', [CategoryController::class, 'create'])->name('categories.create');
                Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
                Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
                // Inline creation from the product form's category combobox. Returns the created
                // category as JSON so the page can select it without a reload; the policy and the
                // shared StoreCategoryRequest still gate and validate it exactly as the page does.
                Route::post('/categories/quick', [CategoryController::class, 'storeQuick'])->name('categories.quick-store');
                Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
                Route::post('/categories/{category}/activate', [CategoryController::class, 'activate'])->name('categories.activate');
                Route::post('/categories/{category}/deactivate', [CategoryController::class, 'deactivate'])->name('categories.deactivate');
            });

            Route::middleware('pin.completed')->prefix('customers')->name('customers.')->group(function () {
                Route::get('/', [CustomerController::class, 'index'])->name('index');
                Route::get('/create', [CustomerController::class, 'create'])->name('create');
                // The current filtered list as a CSV, behind the same viewAny policy as the list.
                Route::get('/export', [CustomerController::class, 'export'])->name('export');
                Route::post('/', [CustomerController::class, 'store'])->name('store');
                Route::get('/{customer}', [CustomerController::class, 'show'])->name('show');
                Route::get('/{customer}/edit', [CustomerController::class, 'edit'])->name('edit');
                Route::put('/{customer}', [CustomerController::class, 'update'])->name('update');
                Route::post('/{customer}/activate', [CustomerController::class, 'activate'])->name('activate');
                Route::post('/{customer}/deactivate', [CustomerController::class, 'deactivate'])->name('deactivate');
                Route::post('/{customer}/whatsapp-consent', [CustomerController::class, 'consent'])->name('consent');
                Route::get('/{customer}/activity', [CustomerController::class, 'activity'])->name('activity');
                // Photographs stream from the private disk through a policy check, exactly as
                // product images do. No storage:link, so the file is never web-reachable directly.
                Route::get('/{customer}/photo', [CustomerController::class, 'photo'])->name('photo');
                Route::post('/{customer}/photo', [CustomerController::class, 'storePhoto'])->name('photo.store');
                Route::delete('/{customer}/photo', [CustomerController::class, 'destroyPhoto'])->name('photo.destroy');
            });

            Route::middleware('pin.completed')->prefix('sales')->name('sales.')->group(function () {
                Route::get('/', [SaleController::class, 'index'])->name('index');
                Route::get('/create', [SaleController::class, 'create'])->name('create');
                // Type-ahead for the Record Sale customer field. Returns only what the combobox
                // renders, for active customers only; whoever may record a sale may search it.
                Route::get('/customer-search', [SaleController::class, 'customerSearch'])->name('customers.search');
                // The current filtered list as a CSV, behind the same viewAny policy as the list.
                Route::get('/export', [SaleController::class, 'export'])->name('export');
                // The same filtered list as a printable PDF report. A list export, not a receipt:
                // `/{sale}/receipt.pdf` below is one Sale for a customer, this is the register for
                // the business, and both sit behind the policy that matches what they disclose.
                Route::get('/export.pdf', [SaleController::class, 'exportPdf'])->name('export.pdf');
                Route::post('/', [SaleController::class, 'store'])->name('store');
                // Lets a sale left waiting for approval be picked up again: the draft and its
                // request already persist, so this only lists the caller's own unspent ones.
                //
                // Every literal path must be declared before `/{sale}`, or the wildcard swallows
                // it as a sale id and the route 404s on a lookup that was never meant to happen.
                Route::get('/resumable-drafts', [SaleDiscountRequestController::class, 'resumableDrafts'])
                    ->name('discounts.draft.resumable');
                Route::get('/{sale}', [SaleController::class, 'show'])->name('show');
                Route::get('/{sale}/lines', [SaleController::class, 'lines'])->name('lines');
                Route::get('/{sale}/receipt', [SaleController::class, 'receipt'])->name('receipt');
                // Same information as the printable receipt, so it sits behind the same policy.
                Route::get('/{sale}/receipt.pdf', [SaleController::class, 'receiptPdf'])->name('receipt.pdf');
                Route::post('/{sale}/payments', [SalePaymentController::class, 'store'])->name('payments.store');
                Route::get('/{sale}/payments/{payment}', [SalePaymentController::class, 'show'])->name('payments.show');
                Route::get('/{sale}/payments/{payment}/receipt', [SalePaymentController::class, 'receipt'])->name('payments.receipt');
                Route::post('/{sale}/void', [SaleController::class, 'void'])->name('void');
                Route::post('/{sale}/discount-requests', [SaleDiscountRequestController::class, 'store'])
                    ->name('discounts.store');
                // Pre-sale discount: asked about a cart, before any Sale exists. Deliberately not
                // nested under /{sale} — there is no Sale to nest it under yet. Authorization is
                // SaleDiscountRequestPolicy@createForDraft, and deciding remains an Admin act on
                // the existing approve/decline routes.
                Route::post('/draft-discount-requests', [SaleDiscountRequestController::class, 'storeDraft'])
                    ->name('discounts.draft.store');
                Route::get('/draft-discount-requests/{discountRequest}', [SaleDiscountRequestController::class, 'draftStatus'])
                    ->name('discounts.draft.status');
                // Correcting a recording mistake. Who may do it is decided by SalePolicy@correct
                // (Admin any; Manager own only; Sales Rep never), not by route middleware, so the
                // rule lives with the Sale rather than with the URL.
                Route::get('/{sale}/correct', [SaleCorrectionController::class, 'create'])->name('corrections.create');
                // The same form as a fragment, for the Sales list side panel. Same policy, same
                // eligibility check, same Blade partial.
                Route::get('/{sale}/correct-panel', [SaleCorrectionController::class, 'panel'])->name('corrections.panel');
                Route::post('/{sale}/correct', [SaleCorrectionController::class, 'store'])->name('corrections.store');
                Route::get('/{sale}/corrections', [SaleCorrectionController::class, 'show'])->name('corrections.index');
                Route::get('/{sale}/activity', [SaleController::class, 'activity'])->name('activity');
            });

            Route::middleware('pin.completed')->get('/sale-payments', [SalePaymentController::class, 'index'])
                ->name('sale-payments.index');

            // One decision, read by whoever SaleDiscountRequestPolicy@view allows: management, or the
            // Sales Representative who raised the request, so they can see the outcome and the reason.
            // Deciding stays in the management group below and Admin-only in the policy.
            Route::middleware('pin.completed')->get('/sale-discounts/{discountRequest}', [SaleDiscountRequestController::class, 'show'])
                ->name('discounts.show');
            // Withdrawing a pending request: the requester or an Administrator, by policy.
            Route::middleware('pin.completed')->post('/sale-discounts/{discountRequest}/cancel', [SaleDiscountRequestController::class, 'cancel'])
                ->name('discounts.cancel');

            Route::middleware(['pin.completed', 'role:admin,manager'])->group(function () {
                // Reviewing the queue is management; approving or declining is Admin-only and
                // enforced by SaleDiscountRequestPolicy rather than by route middleware, so the
                // rule lives with the decision instead of with the URL.
                Route::get('/sale-discounts', [SaleDiscountRequestController::class, 'index'])
                    ->name('discounts.index');
                Route::post('/sale-discounts/{discountRequest}/approve', [SaleDiscountRequestController::class, 'approve'])
                    ->name('discounts.approve');
                Route::post('/sale-discounts/{discountRequest}/decline', [SaleDiscountRequestController::class, 'decline'])
                    ->name('discounts.decline');

                Route::get('/returns', [SaleReturnController::class, 'index'])->name('returns.index');
                Route::get('/returns/{return}', [SaleReturnController::class, 'show'])->name('returns.show');
                Route::get('/returns/{return}/receipt', [SaleReturnController::class, 'receipt'])->name('returns.receipt');
                Route::get('/refunds', [SaleReturnController::class, 'refundIndex'])->name('refunds.index');
                Route::get('/refunds/{refund}', [SaleReturnController::class, 'refundShow'])->name('refunds.show');
                Route::get('/refunds/{refund}/receipt', [SaleReturnController::class, 'refundReceipt'])->name('refunds.receipt');
                Route::get('/sales/{sale}/returns/create', [SaleReturnController::class, 'create'])->name('sales.returns.create');
                // The same Return form as a fragment, for the Sales list side panel. Same
                // authorization, same token issuer and same `store` endpoint as the page above.
                Route::get('/sales/{sale}/returns/panel', [SaleReturnController::class, 'panel'])->name('sales.returns.panel');
                // What the pending selection would settle to, for the panel's summary line. Reads
                // only; the figures come from the same preview the recorded return agrees with.
                Route::get('/sales/{sale}/returns/preview', [SaleReturnController::class, 'preview'])->name('sales.returns.preview');
                Route::post('/sales/{sale}/returns', [SaleReturnController::class, 'store'])->name('sales.returns.store');
                Route::get('/sales/{sale}/refunds/create', [SaleReturnController::class, 'refundCreate'])->name('sales.refunds.create');
                Route::post('/sales/{sale}/refunds', [SaleReturnController::class, 'refundStore'])->name('sales.refunds.store');
                Route::prefix('reports')->name('reports.')->group(function () {
                    Route::get('/', [ReportController::class, 'index'])->name('index');
                    Route::get('/sales', [ReportController::class, 'sales'])->name('sales');
                    Route::get('/collections', [ReportController::class, 'collections'])->name('collections');
                    Route::get('/receivables', [ReportController::class, 'receivables'])->name('receivables');
                    Route::get('/expenses', [ReportController::class, 'expenses'])->name('expenses');
                    Route::get('/purchases', [ReportController::class, 'purchases'])->name('purchases');
                    Route::get('/inventory', [ReportController::class, 'inventory'])->name('inventory');
                    Route::get('/products', [ReportController::class, 'products'])->name('products');
                    Route::get('/customers', [ReportController::class, 'customers'])->name('customers');
                    Route::get('/staff', [ReportController::class, 'staff'])->name('staff');
                    Route::get('/business-summary', [ReportController::class, 'summary'])->name('summary');
                });
                Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
                Route::get('/expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
                Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
                Route::get('/expenses/{expense}', [ExpenseController::class, 'show'])->name('expenses.show');
                Route::get('/expenses/{expense}/receipt', [ExpenseController::class, 'receipt'])->name('expenses.receipt');
                Route::get('/expense-categories', [ExpenseCategoryController::class, 'index'])->name('expense-categories.index');
                Route::get('/expense-categories/create', [ExpenseCategoryController::class, 'create'])->name('expense-categories.create');
                Route::post('/expense-categories', [ExpenseCategoryController::class, 'store'])->name('expense-categories.store');
                Route::get('/expense-categories/{expense_category}', [ExpenseCategoryController::class, 'show'])->name('expense-categories.show');
                Route::get('/expense-categories/{expense_category}/edit', [ExpenseCategoryController::class, 'edit'])->name('expense-categories.edit');
                Route::put('/expense-categories/{expense_category}', [ExpenseCategoryController::class, 'update'])->name('expense-categories.update');
                Route::post('/expense-categories/{expense_category}/activate', [ExpenseCategoryController::class, 'activate'])->name('expense-categories.activate');
                Route::post('/expense-categories/{expense_category}/deactivate', [ExpenseCategoryController::class, 'deactivate'])->name('expense-categories.deactivate');
                Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
                Route::get('/suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
                Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
                Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
                Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
                Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
                Route::post('/suppliers/{supplier}/activate', [SupplierController::class, 'activate'])->name('suppliers.activate');
                Route::post('/suppliers/{supplier}/deactivate', [SupplierController::class, 'deactivate'])->name('suppliers.deactivate');
                Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index');
                Route::get('/purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
                Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
                Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])->name('purchases.show');
                Route::get('/purchases/{purchase}/receipt', [PurchaseController::class, 'receipt'])->name('purchases.receipt');
            });

            // Every route is scoped to the signed-in operator's own delivered alerts. There is no
            // create or delete route: operational alerts are system-generated evidence.
            Route::middleware('pin.completed')->prefix('notifications')->name('notifications.')->group(function () {
                Route::get('/', [NotificationController::class, 'index'])->name('index');
                Route::post('/read-all', [NotificationController::class, 'readAll'])->name('read-all');
                Route::get('/{notification}', [NotificationController::class, 'show'])->name('show');
                Route::post('/{notification}/read', [NotificationController::class, 'markRead'])->name('read');
                Route::post('/{notification}/acknowledge', [NotificationController::class, 'acknowledge'])->name('acknowledge');
            });

            // The WhatsApp message log, read-only. Deliberately outside the Administrator-only group
            // below: Managers read it, and WhatsAppAutomationPolicy::viewLogs is the gate. There is
            // no write route here, so a Manager's inability to retry is structural.
            Route::middleware('pin.completed')->prefix('whatsapp')->name('whatsapp.')->group(function () {
                Route::get('/logs', [WhatsAppLogController::class, 'index'])->name('logs.index');
            });

            // WhatsApp Automation. Administrator-only, enforced by WhatsAppAutomationPolicy on
            // every action rather than by this middleware alone.
            Route::middleware(['pin.completed', 'role:admin'])->prefix('whatsapp')->name('whatsapp.')->group(function () {
                Route::get('/automation', [WhatsAppAutomationController::class, 'index'])->name('automation.index');
                // Embedded Signup: the browser asks for its client-side configuration and a
                // server-issued state, runs Meta's own flow, then hands the short-lived code back
                // with that state for server-side exchange and verification.
                Route::get('/automation/connection/config', [WhatsAppAutomationController::class, 'connectionConfig'])
                    ->name('automation.connection.config');
                Route::post('/automation/connection/start', [WhatsAppAutomationController::class, 'startConnection'])
                    ->middleware('throttle:whatsapp-connect')->name('automation.connection.start');
                Route::post('/automation/connection/complete', [WhatsAppAutomationController::class, 'completeConnection'])
                    ->middleware('throttle:whatsapp-connect')->name('automation.connection.complete');
                Route::post('/automation/connection/disconnect', [WhatsAppAutomationController::class, 'disconnect'])
                    ->middleware('throttle:whatsapp-connect')->name('automation.connection.disconnect');
                Route::post('/automation/templates/sync', [WhatsAppAutomationController::class, 'syncTemplates'])
                    ->middleware('throttle:whatsapp-connect')->name('automation.templates.sync');
                Route::post('/automation/{automation}/toggle', [WhatsAppAutomationController::class, 'toggle'])
                    ->name('automation.toggle');
                Route::put('/automation/{automation}', [WhatsAppAutomationController::class, 'update'])
                    ->name('automation.update');
                Route::post('/automation/{automation}/test', [WhatsAppAutomationController::class, 'sendTest'])
                    ->middleware('throttle:whatsapp-test')->name('automation.test');
                Route::post('/messages/{message}/retry', [WhatsAppAutomationController::class, 'retry'])
                    ->middleware('throttle:whatsapp-retry')->name('messages.retry');
            });

            Route::middleware(['pin.completed', 'role:admin'])->group(function () {
                Route::get('/settings/subscription', SubscriptionController::class)->name('subscription.show');
                Route::get('/settings/business', [BusinessSettingController::class, 'edit'])->name('settings.business.edit');
                Route::put('/settings/business', [BusinessSettingController::class, 'update'])->name('settings.business.update');
                // The logo is written by its own action from a validated upload, never by a posted
                // path — so it gets its own endpoints rather than a field on the settings form.
                Route::post('/settings/business/logo', [BusinessSettingController::class, 'storeLogo'])->name('settings.business.logo.store');
                Route::delete('/settings/business/logo', [BusinessSettingController::class, 'destroyLogo'])->name('settings.business.logo.destroy');
                Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
                Route::get('/audit/{audit}', [AuditController::class, 'show'])->name('audit.show');
                Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
                Route::get('/staff/create', [StaffController::class, 'create'])->name('staff.create');
                Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
                Route::get('/staff/{user}', [StaffController::class, 'show'])->name('staff.show');
                Route::get('/staff/{user}/edit', [StaffController::class, 'edit'])->name('staff.edit');
                Route::put('/staff/{user}', [StaffController::class, 'update'])->name('staff.update');
                Route::post('/staff/{user}/role', [StaffController::class, 'changeRole'])->name('staff.role');
                Route::post('/staff/{user}/activate', [StaffController::class, 'activate'])->name('staff.activate');
                Route::post('/staff/{user}/deactivate', [StaffController::class, 'deactivate'])->name('staff.deactivate');
                Route::post('/staff/{user}/lock', [StaffController::class, 'lock'])->name('staff.lock');
                Route::post('/staff/{user}/unlock', [StaffController::class, 'unlock'])->name('staff.unlock');
                Route::post('/staff/{user}/require-password-change', [StaffController::class, 'requirePasswordChange'])
                    ->name('staff.require-password-change');
                Route::post('/staff/{user}/revoke-sessions', [StaffController::class, 'revokeSessions'])
                    ->name('staff.revoke-sessions');
                Route::get('/staff/{user}/activity', [StaffController::class, 'activity'])->name('staff.activity');
                // Moderation only: an Admin may remove an inappropriate photo but never choose one
                // for someone else — that stays with the account holder on /profile.
                Route::delete('/staff/{user}/photo', [StaffController::class, 'destroyPhoto'])->name('staff.photo.destroy');
            });
        });
    });
});
