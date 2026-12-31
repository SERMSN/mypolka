<?php

use App\Http\Controllers\Admin\AdministratorController as AdminAdministratorController;
use App\Http\Controllers\Admin\AuditController as AdminAuditController;
use App\Http\Controllers\Admin\Auth\AuthenticatedSessionController as AdminAuthenticatedSessionController;
use App\Http\Controllers\Admin\CacheController as AdminCacheController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ImpersonationController as AdminImpersonationController;
use App\Http\Controllers\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\StoreController as AdminStoreController;
use App\Http\Controllers\Admin\SubscriptionController as AdminSubscriptionController;
use App\Http\Controllers\Admin\SyncController as AdminSyncController;
use App\Http\Controllers\Admin\SystemController as AdminSystemController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\AdvertisingController;
use App\Http\Controllers\AlertsController;
use App\Http\Controllers\Api\Cabinet\AdvertisingController as CabinetAdvertisingController;
use App\Http\Controllers\Api\Cabinet\AlertController as CabinetAlertController;
use App\Http\Controllers\Api\Cabinet\CounterController as CabinetCounterController;
use App\Http\Controllers\Api\Cabinet\FinanceController as CabinetFinanceController;
use App\Http\Controllers\Api\Cabinet\OverviewController as CabinetOverviewController;
use App\Http\Controllers\Api\Cabinet\PriceController as CabinetPriceController;
use App\Http\Controllers\Api\Cabinet\ProductCardController as CabinetProductCardController;
use App\Http\Controllers\Api\Cabinet\ProductController as CabinetProductController;
use App\Http\Controllers\Api\Cabinet\ProductCostController as CabinetProductCostController;
use App\Http\Controllers\Api\Cabinet\ReportController as CabinetReportController;
use App\Http\Controllers\Api\Cabinet\ReviewController as CabinetReviewController;
use App\Http\Controllers\Api\Cabinet\StockController as CabinetStockController;
use App\Http\Controllers\Api\Cabinet\UnitEconomicsController as CabinetUnitEconomicsController;
use App\Http\Controllers\Api\OrderController as OrderApiController;
use App\Http\Controllers\Api\StoreOperationsController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\OrdersController;
use App\Http\Controllers\PricesController;
use App\Http\Controllers\ProductCardsController;
use App\Http\Controllers\ProductCostController;
use App\Http\Controllers\ProductsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\ReviewsController;
use App\Http\Controllers\StocksController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\UnitEconomicsController;
use App\Http\Middleware\AdminAuthenticate;
use App\Http\Middleware\AdminLocale;
use App\Http\Middleware\EnsureStoreExists;
use App\Http\Middleware\EnsureUserNotBlocked;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public pages
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('pages.landing', ['title' => __('mypolka.meta.home.title')]);
})->name('home');

// Legacy TailAdmin auth URLs.
Route::redirect('/signin', '/login');
Route::redirect('/signup', '/register');

// Locale switcher (available to guests and authenticated sellers).
Route::get('/locale/{locale}', LocaleController::class)->name('locale.switch');

/*
|--------------------------------------------------------------------------
| Authentication (guests only)
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');
});

/*
|--------------------------------------------------------------------------
| Seller workspace (authenticated)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', EnsureUserNotBlocked::class])->group(function () {
    Route::get('/stores', [StoreController::class, 'index'])->name('stores.index');
    Route::get('/plans', [SubscriptionController::class, 'index'])->name('plans.index');
    Route::post('/subscription/activate', [SubscriptionController::class, 'activate'])->name('subscription.activate');
    Route::post('/subscription/extend', [SubscriptionController::class, 'extend'])->name('subscription.extend');
    Route::get('/stores/create', [StoreController::class, 'create'])->name('stores.create');
    Route::post('/stores', [StoreController::class, 'store'])->name('stores.store');
    Route::get('/stores/{store}/edit', [StoreController::class, 'edit'])->name('stores.edit');
    Route::patch('/stores/{store}', [StoreController::class, 'update'])->name('stores.update');
    Route::delete('/stores/{store}', [StoreController::class, 'destroy'])->name('stores.destroy');
    Route::post('/stores/{store}/check', [StoreController::class, 'checkConnection'])->name('stores.check');
    Route::post('/stores/{store}/sync-catalog', [StoreController::class, 'syncCatalog'])->name('stores.sync-catalog');
    Route::get('/sync', [StoreController::class, 'operationsAll'])->name('stores.operations.all');
    Route::get('/stores/{store}/operations', [StoreController::class, 'operations'])->name('stores.operations');
    Route::post('/stores/{store}/sync-runs/{run}/retry', [StoreController::class, 'retrySync'])->name('stores.sync-runs.retry');
    Route::post('/stores/{store}/reconcile', [StoreController::class, 'reconcile'])->name('stores.reconcile');
    Route::get('/api/stores/{store}/operations/runs', [StoreOperationsController::class, 'runs'])->name('api.stores.operations.runs');
    Route::get('/api/stores/{store}/operations/errors', [StoreOperationsController::class, 'errors'])->name('api.stores.operations.errors');
    Route::post('/stores/activate-all', [StoreController::class, 'activateAll'])->name('stores.activate-all');
    Route::post('/stores/{store}/activate', [StoreController::class, 'activate'])->name('stores.activate');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

Route::prefix('admin')->name('admin.')->middleware(AdminLocale::class)->group(function () {
    Route::get('/login', [AdminAuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AdminAuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::post('/logout', [AdminAuthenticatedSessionController::class, 'destroy'])
        ->middleware(AdminAuthenticate::class)
        ->name('logout');
    Route::get('/', [AdminDashboardController::class, 'index'])
        ->middleware(AdminAuthenticate::class.':admin.dashboard')
        ->name('dashboard');

    Route::middleware(AdminAuthenticate::class.':admin.users.view')->group(function () {
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
    });
    Route::middleware(AdminAuthenticate::class.':admin.users.manage')->group(function () {
        Route::post('/users/{user}/block', [AdminUserController::class, 'block'])->name('users.block');
        Route::post('/users/{user}/unblock', [AdminUserController::class, 'unblock'])->name('users.unblock');
        Route::patch('/users/{user}/store-limit', [AdminUserController::class, 'updateStoreLimit'])->name('users.store-limit');
    });

    Route::middleware(AdminAuthenticate::class.':admin.stores.view')->group(function () {
        Route::get('/stores', [AdminStoreController::class, 'index'])->name('stores.index');
        Route::get('/stores/{store}', [AdminStoreController::class, 'show'])->name('stores.show');
    });
    Route::middleware(AdminAuthenticate::class.':admin.stores.manage')->group(function () {
        Route::post('/stores/{store}/check', [AdminStoreController::class, 'checkConnection'])->name('stores.check');
        Route::post('/stores/{store}/sync-catalog', [AdminStoreController::class, 'syncCatalog'])->name('stores.sync-catalog');
        Route::post('/stores/{store}/sync-runs/{run}/retry', [AdminStoreController::class, 'retrySync'])->name('stores.sync-runs.retry');
        Route::post('/stores/{store}/reconcile', [AdminStoreController::class, 'reconcile'])->name('stores.reconcile');
    });

    Route::middleware(AdminAuthenticate::class.':admin.plans.view')->group(function () {
        Route::get('/plans', [AdminPlanController::class, 'index'])->name('plans.index');
        Route::get('/plans/create', [AdminPlanController::class, 'create'])->name('plans.create');
        Route::get('/plans/{plan}/edit', [AdminPlanController::class, 'edit'])->name('plans.edit');
    });
    Route::middleware(AdminAuthenticate::class.':admin.plans.manage')->group(function () {
        Route::post('/plans', [AdminPlanController::class, 'store'])->name('plans.store');
        Route::patch('/plans/{plan}', [AdminPlanController::class, 'update'])->name('plans.update');
        Route::delete('/plans/{plan}', [AdminPlanController::class, 'destroy'])->name('plans.destroy');
    });

    Route::middleware(AdminAuthenticate::class.':admin.subscriptions.view')->group(function () {
        Route::get('/subscriptions', [AdminSubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::get('/subscriptions/{user}', [AdminSubscriptionController::class, 'show'])->name('subscriptions.show');
    });
    Route::middleware(AdminAuthenticate::class.':admin.subscriptions.manage')->group(function () {
        Route::post('/subscriptions/{user}/activate', [AdminSubscriptionController::class, 'activate'])->name('subscriptions.activate');
        Route::post('/subscriptions/{user}/extend', [AdminSubscriptionController::class, 'extend'])->name('subscriptions.extend');
        Route::post('/subscriptions/{user}/revoke', [AdminSubscriptionController::class, 'revoke'])->name('subscriptions.revoke');
        Route::patch('/subscriptions/{user}/ends-at', [AdminSubscriptionController::class, 'updateEndsAt'])->name('subscriptions.ends-at');
    });

    Route::middleware(AdminAuthenticate::class.':admin.settings.view')->group(function () {
        Route::get('/settings', [AdminSettingsController::class, 'index'])->name('settings.index');
        Route::get('/settings/{group}', [AdminSettingsController::class, 'show'])->name('settings.show');
    });
    Route::middleware(AdminAuthenticate::class.':admin.settings.manage')->group(function () {
        Route::patch('/settings/{group}', [AdminSettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/{setting}/reset', [AdminSettingsController::class, 'reset'])->name('settings.reset');
    });

    Route::middleware(AdminAuthenticate::class.':admin.sync.view')->group(function () {
        Route::get('/sync', [AdminSyncController::class, 'index'])->name('sync.index');
    });
    Route::middleware(AdminAuthenticate::class.':admin.system.view')->group(function () {
        Route::get('/system', [AdminSystemController::class, 'index'])->name('system.index');
    });
    Route::middleware(AdminAuthenticate::class.':admin.cache.view')->group(function () {
        Route::get('/cache', [AdminCacheController::class, 'index'])->name('cache.index');
    });
    Route::middleware(AdminAuthenticate::class.':admin.cache.manage')->group(function () {
        Route::patch('/cache/settings', [AdminCacheController::class, 'update'])->name('cache.update');
        Route::post('/cache/clear', [AdminCacheController::class, 'clear'])->name('cache.clear');
        Route::post('/cache/stores/{store}/clear', [AdminCacheController::class, 'clearStore'])->name('cache.stores.clear');
    });

    Route::middleware(AdminAuthenticate::class.':admin.admins.view')->group(function () {
        Route::get('/admins', [AdminAdministratorController::class, 'index'])->name('admins.index');
        Route::get('/admins/create', [AdminAdministratorController::class, 'create'])->name('admins.create');
        Route::get('/admins/{admin}/edit', [AdminAdministratorController::class, 'edit'])->name('admins.edit');
    });
    Route::middleware(AdminAuthenticate::class.':admin.admins.manage')->group(function () {
        Route::post('/admins', [AdminAdministratorController::class, 'store'])->name('admins.store');
        Route::patch('/admins/{admin}', [AdminAdministratorController::class, 'update'])->name('admins.update');
        Route::delete('/admins/{admin}', [AdminAdministratorController::class, 'destroy'])->name('admins.destroy');
    });

    Route::middleware(AdminAuthenticate::class.':admin.audit.view')->group(function () {
        Route::get('/audit', [AdminAuditController::class, 'index'])->name('audit.index');
        Route::get('/audit/{log}', [AdminAuditController::class, 'show'])->name('audit.show');
    });

    Route::middleware(AdminAuthenticate::class.':admin.users.impersonate')->group(function () {
        Route::post('/users/{user}/impersonate', [AdminImpersonationController::class, 'start'])
            ->name('users.impersonate');
        Route::post('/impersonation/stop', [AdminImpersonationController::class, 'stop'])
            ->name('impersonation.stop');
    });
});

Route::middleware(['auth', EnsureUserNotBlocked::class, EnsureStoreExists::class])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/orders', [OrdersController::class, 'index'])->name('orders.index');
    Route::get('/products', [ProductsController::class, 'index'])->name('products.index');
    Route::get('/products/costs/history', [ProductCostController::class, 'history'])->name('products.costs.history');
    Route::get('/products/costs/template', [ProductCostController::class, 'template'])->name('products.costs.template');
    Route::post('/products/costs/import', [ProductCostController::class, 'import'])->name('products.costs.import');
    Route::post('/products/costs/import/confirm', [ProductCostController::class, 'confirm'])->name('products.costs.confirm');
    Route::post('/products/costs/import/cancel', [ProductCostController::class, 'cancel'])->name('products.costs.cancel');
    Route::get('/advertising', [AdvertisingController::class, 'index'])->name('advertising.index');
    Route::get('/stocks', [StocksController::class, 'index'])->name('stocks.index');
    Route::get('/prices', [PricesController::class, 'index'])->name('prices.index');
    Route::get('/reviews', [ReviewsController::class, 'index'])->name('reviews.index');
    Route::get('/alerts', [AlertsController::class, 'index'])->name('alerts.index');
    Route::get('/finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::get('/unit-economics', [UnitEconomicsController::class, 'index'])->name('unit-economics.index');
    Route::get('/product-cards', [ProductCardsController::class, 'index'])->name('product-cards.index');
    Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportExportController::class, 'export'])->name('reports.export');
    Route::get('/api/orders/insights', [OrderApiController::class, 'insights'])->name('api.orders.insights');
    Route::get('/api/orders', [OrderApiController::class, 'index'])->name('api.orders');
    Route::get('/api/cabinet/overview', CabinetOverviewController::class)->name('api.cabinet.overview');
    Route::get('/api/cabinet/products/insights', [CabinetProductController::class, 'insights'])->name('api.cabinet.products.insights');
    Route::get('/api/cabinet/products', [CabinetProductController::class, 'index'])->name('api.cabinet.products');
    Route::patch('/api/cabinet/products/cost', [CabinetProductCostController::class, 'update'])->name('api.cabinet.products.cost');
    Route::get('/api/cabinet/advertising/insights', [CabinetAdvertisingController::class, 'insights'])->name('api.cabinet.advertising.insights');
    Route::get('/api/cabinet/advertising', [CabinetAdvertisingController::class, 'index'])->name('api.cabinet.advertising');
    Route::get('/api/cabinet/advertising/{campaign}', [CabinetAdvertisingController::class, 'show'])->name('api.cabinet.advertising.show');
    Route::get('/api/cabinet/stocks/insights', [CabinetStockController::class, 'insights'])->name('api.cabinet.stocks.insights');
    Route::get('/api/cabinet/stocks', [CabinetStockController::class, 'index'])->name('api.cabinet.stocks');
    Route::get('/api/cabinet/stocks/{listing}/history', [CabinetStockController::class, 'history'])->name('api.cabinet.stocks.history');
    Route::get('/api/cabinet/prices/insights', [CabinetPriceController::class, 'insights'])->name('api.cabinet.prices.insights');
    Route::get('/api/cabinet/prices', [CabinetPriceController::class, 'index'])->name('api.cabinet.prices');
    Route::get('/api/cabinet/prices/{listing}/history', [CabinetPriceController::class, 'history'])->name('api.cabinet.prices.history');
    Route::get('/api/cabinet/reviews/insights', [CabinetReviewController::class, 'insights'])->name('api.cabinet.reviews.insights');
    Route::get('/api/cabinet/reviews', [CabinetReviewController::class, 'index'])->name('api.cabinet.reviews');
    Route::post('/api/cabinet/reviews/{review}/reply', [CabinetReviewController::class, 'reply'])->name('api.cabinet.reviews.reply');
    Route::get('/api/cabinet/alerts/insights', [CabinetAlertController::class, 'insights'])->name('api.cabinet.alerts.insights');
    Route::get('/api/cabinet/alerts', [CabinetAlertController::class, 'index'])->name('api.cabinet.alerts');
    Route::post('/api/cabinet/alerts/{alert}/resolve', [CabinetAlertController::class, 'resolve'])->name('api.cabinet.alerts.resolve');
    Route::get('/api/cabinet/counters', CabinetCounterController::class)->name('api.cabinet.counters');
    Route::get('/api/cabinet/finance/insights', [CabinetFinanceController::class, 'insights'])->name('api.cabinet.finance.insights');
    Route::get('/api/cabinet/finance', [CabinetFinanceController::class, 'index'])->name('api.cabinet.finance');
    Route::get('/api/cabinet/unit-economics/insights', [CabinetUnitEconomicsController::class, 'insights'])->name('api.cabinet.unit-economics.insights');
    Route::get('/api/cabinet/unit-economics', [CabinetUnitEconomicsController::class, 'index'])->name('api.cabinet.unit-economics.index');
    Route::get('/api/cabinet/unit-economics/{listing}', [CabinetUnitEconomicsController::class, 'show'])->name('api.cabinet.unit-economics.show');
    Route::get('/api/cabinet/product-cards/insights', [CabinetProductCardController::class, 'insights'])->name('api.cabinet.product-cards.insights');
    Route::get('/api/cabinet/product-cards', [CabinetProductCardController::class, 'index'])->name('api.cabinet.product-cards.index');
    Route::get('/api/cabinet/product-cards/{listing}', [CabinetProductCardController::class, 'show'])->name('api.cabinet.product-cards.show');
    Route::get('/api/cabinet/reports/insights', [CabinetReportController::class, 'insights'])->name('api.cabinet.reports.insights');
});
