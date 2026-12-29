<?php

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
use App\Http\Middleware\EnsureStoreExists;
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

Route::middleware('auth')->group(function () {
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

Route::middleware(['auth', EnsureStoreExists::class])->group(function () {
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
