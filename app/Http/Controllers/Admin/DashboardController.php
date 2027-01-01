<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Subscription;
use App\Models\SyncError;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Format;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $now = now();
        $cards = [
            [
                'key' => 'users',
                'label' => __('mypolka.admin.dashboard.cards.users'),
                'value' => Format::number(User::query()->count()),
                'hint' => __('mypolka.admin.dashboard.cards.users_hint'),
                'icon' => 'users',
                'tone' => null,
            ],
            [
                'key' => 'stores',
                'label' => __('mypolka.admin.dashboard.cards.stores'),
                'value' => Format::number(Seller::query()->count()),
                'hint' => __('mypolka.admin.dashboard.cards.stores_hint'),
                'icon' => 'layers',
                'tone' => null,
            ],
            [
                'key' => 'ozon_stores',
                'label' => __('mypolka.admin.dashboard.cards.ozon_stores'),
                'value' => Format::number(Seller::query()
                    ->whereIn('marketplace', ['ozon', 'wildberries'])
                    ->whereIn('data_source', ['ozon', 'wb'])
                    ->count()),
                'hint' => __('mypolka.admin.dashboard.cards.ozon_stores_hint'),
                'icon' => 'box',
                'tone' => null,
            ],
            [
                'key' => 'products',
                'label' => __('mypolka.admin.dashboard.cards.products'),
                'value' => Format::number(Product::query()
                    ->where('is_present', true)
                    ->where('archived', false)
                    ->count()),
                'hint' => __('mypolka.admin.dashboard.cards.products_hint'),
                'icon' => 'product-cards',
                'tone' => null,
            ],
            [
                'key' => 'active_subscriptions',
                'label' => __('mypolka.admin.dashboard.cards.active_subscriptions'),
                'value' => Format::number(Subscription::query()
                    ->where('ends_at', '>', $now)
                    ->where('period', '!=', SubscriptionService::PERIOD_TRIAL)
                    ->count()),
                'hint' => __('mypolka.admin.dashboard.cards.active_subscriptions_hint'),
                'icon' => 'wallet',
                'tone' => 'green',
            ],
            [
                'key' => 'trial',
                'label' => __('mypolka.admin.dashboard.cards.trial'),
                'value' => Format::number(Subscription::query()
                    ->where('ends_at', '>', $now)
                    ->where('period', SubscriptionService::PERIOD_TRIAL)
                    ->count()),
                'hint' => __('mypolka.admin.dashboard.cards.trial_hint'),
                'icon' => 'target',
                'tone' => null,
            ],
            [
                'key' => 'expired',
                'label' => __('mypolka.admin.dashboard.cards.expired'),
                'value' => Format::number(Subscription::query()
                    ->where('ends_at', '<=', $now)
                    ->count()),
                'hint' => __('mypolka.admin.dashboard.cards.expired_hint'),
                'icon' => 'alert-triangle',
                'tone' => 'amber',
            ],
            [
                'key' => 'sync_errors',
                'label' => __('mypolka.admin.dashboard.cards.sync_errors'),
                'value' => Format::number(SyncError::query()
                    ->where('occurred_at', '>=', $now->copy()->subDay())
                    ->count()),
                'hint' => __('mypolka.admin.dashboard.cards.sync_errors_hint'),
                'icon' => 'bell',
                'tone' => 'red',
            ],
        ];

        return view('pages.admin.dashboard', [
            'title' => __('mypolka.admin.dashboard.title'),
            'cards' => $cards,
            'recentUsers' => User::query()
                ->withCount('stores')
                ->latest()
                ->limit(5)
                ->get(),
            'recentActions' => AdminAuditLog::query()
                ->with('admin')
                ->latest()
                ->limit(5)
                ->get(),
        ]);
    }
}
