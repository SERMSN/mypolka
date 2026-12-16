<?php

use App\Http\Controllers\Api\Cabinet\FinanceController as CabinetFinanceController;
use App\Http\Controllers\Api\Cabinet\OverviewController as CabinetOverviewController;
use App\Http\Controllers\Api\Cabinet\ProductController as CabinetProductController;
use App\Http\Controllers\Api\Cabinet\StockController as CabinetStockController;
use App\Http\Controllers\Api\OrderController as OrderApiController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\OrdersController;
use App\Http\Controllers\ProductsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StocksController;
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
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/orders', [OrdersController::class, 'index'])->name('orders.index');
    Route::get('/products', [ProductsController::class, 'index'])->name('products.index');
    Route::get('/stocks', [StocksController::class, 'index'])->name('stocks.index');
    Route::get('/finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::get('/api/orders', [OrderApiController::class, 'index'])->name('api.orders');
    Route::get('/api/cabinet/overview', CabinetOverviewController::class)->name('api.cabinet.overview');
    Route::get('/api/cabinet/products/insights', [CabinetProductController::class, 'insights'])->name('api.cabinet.products.insights');
    Route::get('/api/cabinet/products', [CabinetProductController::class, 'index'])->name('api.cabinet.products');
    Route::get('/api/cabinet/stocks/insights', [CabinetStockController::class, 'insights'])->name('api.cabinet.stocks.insights');
    Route::get('/api/cabinet/stocks', [CabinetStockController::class, 'index'])->name('api.cabinet.stocks');
    Route::get('/api/cabinet/finance/insights', [CabinetFinanceController::class, 'insights'])->name('api.cabinet.finance.insights');
    Route::get('/api/cabinet/finance', [CabinetFinanceController::class, 'index'])->name('api.cabinet.finance');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
