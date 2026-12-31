<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Stores\StoreLimit;
use App\Services\Subscriptions\ProductAccessService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'plan' => ['nullable', 'string', Rule::exists('subscription_plans', 'code')],
            'status' => ['nullable', Rule::in(['active', 'trial', 'expired', 'none'])],
            'marketplace' => ['nullable', Rule::in(array_keys(config('marketplaces', [])))],
            'blocked' => ['nullable', Rule::in(['yes', 'no'])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $now = now();

        $users = User::query()
            ->with(['subscription.plan'])
            ->withCount('stores')
            ->when($search !== '', function ($query) use ($search): void {
                $needle = '%'.$search.'%';

                $query->where(function ($query) use ($needle): void {
                    $query->where('name', 'like', $needle)
                        ->orWhere('email', 'like', $needle)
                        ->orWhere('phone', 'like', $needle)
                        ->orWhere('inn', 'like', $needle);
                });
            })
            ->when($filters['plan'] ?? null, fn ($query, $plan) => $query
                ->whereHas('subscription.plan', fn ($planQuery) => $planQuery->where('code', $plan)))
            ->when($filters['status'] ?? null, function ($query, $status) use ($now): void {
                match ($status) {
                    'active' => $query->whereHas('subscription', fn ($subscription) => $subscription
                        ->where('ends_at', '>', $now)
                        ->where('period', '!=', SubscriptionService::PERIOD_TRIAL)),
                    'trial' => $query->whereHas('subscription', fn ($subscription) => $subscription
                        ->where('ends_at', '>', $now)
                        ->where('period', SubscriptionService::PERIOD_TRIAL)),
                    'expired' => $query->whereHas('subscription', fn ($subscription) => $subscription
                        ->where('ends_at', '<=', $now)),
                    'none' => $query->whereDoesntHave('subscription'),
                    default => null,
                };
            })
            ->when($filters['marketplace'] ?? null, fn ($query, $marketplace) => $query
                ->whereHas('stores', fn ($stores) => $stores->where('marketplace', $marketplace)))
            ->when($filters['blocked'] ?? null, function ($query, $blocked): void {
                $blocked === 'yes'
                    ? $query->whereNotNull('blocked_at')
                    : $query->whereNull('blocked_at');
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('pages.admin.users.index', [
            'title' => __('mypolka.admin.users.title'),
            'users' => $users,
            'filters' => $filters,
            'plans' => SubscriptionPlan::query()->orderBy('sort_order')->get(),
            'marketplaces' => config('marketplaces', []),
        ]);
    }

    public function show(
        User $user,
        SubscriptionService $subscriptions,
        ProductAccessService $products,
        StoreLimit $limits,
    ): View {
        $user->load(['subscription.plan']);
        $stores = $user->stores()
            ->with('latestSyncRun.latestError')
            ->withCount(['orders', 'products'])
            ->orderBy('id')
            ->get();

        return view('pages.admin.users.show', [
            'title' => __('mypolka.admin.users.showTitle'),
            'user' => $user,
            'stores' => $stores,
            'subscription' => $subscriptions->current($user),
            'subscriptionStatus' => $subscriptions->status($user),
            'subscriptionDaysRemaining' => $subscriptions->daysRemaining($user),
            'productAccess' => $products->forUser($user),
            'storeLimit' => $limits->limitFor($user),
            'marketplaceLimit' => $limits->marketplaceLimitFor($user),
            'storeCount' => $stores->count(),
            'marketplaceCount' => $limits->marketplaceCount($user),
        ]);
    }

    public function block(Request $request, User $user, AdminAuditLogger $audit): RedirectResponse
    {
        if ($user->blocked_at !== null) {
            return back()->with('error', __('mypolka.admin.users.alreadyBlocked'));
        }

        $user->forceFill([
            'blocked_at' => now(),
            'remember_token' => null,
        ])->save();
        $audit->log($request->user('admin'), 'admin.users.block', $user, [
            'blocked_at' => $user->blocked_at?->toIso8601String(),
        ], null, $request);

        return back()->with('status', __('mypolka.admin.users.blocked'));
    }

    public function unblock(Request $request, User $user, AdminAuditLogger $audit): RedirectResponse
    {
        if ($user->blocked_at === null) {
            return back()->with('error', __('mypolka.admin.users.notBlocked'));
        }

        $user->forceFill(['blocked_at' => null])->save();
        $audit->log($request->user('admin'), 'admin.users.unblock', $user, [
            'blocked_at' => null,
        ], null, $request);

        return back()->with('status', __('mypolka.admin.users.unblocked'));
    }

    public function updateStoreLimit(Request $request, User $user, AdminAuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'store_limit' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $old = $user->store_limit;
        $new = $data['store_limit'] !== null ? (int) $data['store_limit'] : null;

        $user->forceFill(['store_limit' => $new])->save();
        $audit->log($request->user('admin'), 'admin.users.store_limit', $user, [
            'old' => $old,
            'new' => $new,
        ], null, $request);

        return back()->with('status', __('mypolka.admin.users.limitSaved'));
    }
}
