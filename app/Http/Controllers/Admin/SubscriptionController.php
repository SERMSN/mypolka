<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'plan' => ['nullable', 'string', Rule::exists('subscription_plans', 'code')],
            'status' => ['nullable', Rule::in(['active', 'trial', 'expiring', 'expired'])],
            'source' => ['nullable', Rule::in(['manual', 'registration', 'existing_account'])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $now = now();

        $subscriptions = Subscription::query()
            ->with(['user', 'plan'])
            ->when($search !== '', function ($query) use ($search): void {
                $needle = '%'.$search.'%';

                $query->whereHas('user', function ($user) use ($needle): void {
                    $user->where('name', 'like', $needle)
                        ->orWhere('email', 'like', $needle)
                        ->orWhere('phone', 'like', $needle)
                        ->orWhere('inn', 'like', $needle);
                });
            })
            ->when($filters['plan'] ?? null, fn ($query, $plan) => $query
                ->whereHas('plan', fn ($planQuery) => $planQuery->where('code', $plan)))
            ->when($filters['status'] ?? null, function ($query, $status) use ($now): void {
                match ($status) {
                    'active' => $query
                        ->where('ends_at', '>', $now)
                        ->where('period', '!=', SubscriptionService::PERIOD_TRIAL),
                    'trial' => $query
                        ->where('ends_at', '>', $now)
                        ->where('period', SubscriptionService::PERIOD_TRIAL),
                    'expiring' => $query
                        ->where('ends_at', '>', $now)
                        ->where('ends_at', '<=', $now->copy()->addDays(7)),
                    'expired' => $query->where('ends_at', '<=', $now),
                    default => null,
                };
            })
            ->when($filters['source'] ?? null, fn ($query, $source) => $query
                ->where('source', $source))
            ->orderBy('ends_at')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('pages.admin.subscriptions.index', [
            'title' => __('mypolka.admin.subscriptions.title'),
            'subscriptions' => $subscriptions,
            'filters' => $filters,
            'plans' => SubscriptionPlan::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function show(User $user, SubscriptionService $subscriptions): View
    {
        $user->load(['subscription.plan']);

        return view('pages.admin.subscriptions.show', [
            'title' => __('mypolka.admin.subscriptions.showTitle'),
            'user' => $user,
            'subscription' => $user->subscription,
            'status' => $subscriptions->status($user),
            'daysRemaining' => $subscriptions->daysRemaining($user),
            'plans' => SubscriptionPlan::query()
                ->where('is_active', true)
                ->where('code', '!=', 'trial')
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    public function activate(
        Request $request,
        User $user,
        SubscriptionService $subscriptions,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        $data = $request->validate([
            'plan' => [
                'required',
                'string',
                Rule::exists('subscription_plans', 'code')
                    ->where(fn ($query) => $query->where('is_active', true)->where('code', '!=', 'trial')),
            ],
            'period' => ['required', Rule::in([SubscriptionService::PERIOD_MONTHLY, SubscriptionService::PERIOD_ANNUAL])],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $plan = SubscriptionPlan::query()->where('code', $data['plan'])->firstOrFail();
        $old = $this->snapshot($subscriptions->current($user));

        $new = $subscriptions->activate($user, $plan, $data['period']);
        $audit->log($request->user('admin'), 'admin.subscriptions.activate', $user, [
            'old' => $old,
            'new' => $this->snapshot($new),
        ], $data['reason'], $request);

        return redirect()
            ->route('admin.subscriptions.show', $user)
            ->with('status', __('mypolka.admin.subscriptions.activated'));
    }

    public function extend(
        Request $request,
        User $user,
        SubscriptionService $subscriptions,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        $data = $request->validate([
            'period' => ['required', Rule::in([SubscriptionService::PERIOD_MONTHLY, SubscriptionService::PERIOD_ANNUAL])],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $current = $subscriptions->current($user);

        if ($current === null) {
            return redirect()
                ->route('admin.subscriptions.show', $user)
                ->with('error', __('mypolka.admin.subscriptions.noSubscription'));
        }

        if ($current->plan?->code === 'trial') {
            return redirect()
                ->route('admin.subscriptions.show', $user)
                ->with('error', __('mypolka.admin.subscriptions.trialNotExtendable'));
        }

        $old = $this->snapshot($current);
        $new = $subscriptions->extend($user, $current->plan, $data['period']);
        $audit->log($request->user('admin'), 'admin.subscriptions.extend', $user, [
            'old' => $old,
            'new' => $this->snapshot($new),
        ], $data['reason'], $request);

        return redirect()
            ->route('admin.subscriptions.show', $user)
            ->with('status', __('mypolka.admin.subscriptions.extended'));
    }

    public function revoke(
        Request $request,
        User $user,
        SubscriptionService $subscriptions,
        AdminAuditLogger $audit,
        CabinetReadCache $cache,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $current = $subscriptions->current($user);

        if ($current === null) {
            return redirect()
                ->route('admin.subscriptions.show', $user)
                ->with('error', __('mypolka.admin.subscriptions.noSubscription'));
        }

        $old = $this->snapshot($current);
        $current->forceFill(['ends_at' => now()->subSecond()])->save();
        $cache->invalidateUser($user);
        $audit->log($request->user('admin'), 'admin.subscriptions.revoke', $user, [
            'old' => $old,
            'new' => $this->snapshot($current->fresh('plan')),
        ], $data['reason'], $request);

        return redirect()
            ->route('admin.subscriptions.show', $user)
            ->with('status', __('mypolka.admin.subscriptions.revoked'));
    }

    public function updateEndsAt(
        Request $request,
        User $user,
        SubscriptionService $subscriptions,
        AdminAuditLogger $audit,
        CabinetReadCache $cache,
    ): RedirectResponse {
        $data = $request->validate([
            'ends_at' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $current = $subscriptions->current($user);

        if ($current === null) {
            return redirect()
                ->route('admin.subscriptions.show', $user)
                ->with('error', __('mypolka.admin.subscriptions.noSubscription'));
        }

        $endsAt = Carbon::parse($data['ends_at']);

        if ($endsAt->lte($current->starts_at)) {
            throw ValidationException::withMessages([
                'ends_at' => __('mypolka.admin.subscriptions.endsAtAfterStart'),
            ]);
        }

        $old = $this->snapshot($current);
        $current->forceFill(['ends_at' => $endsAt])->save();
        $cache->invalidateUser($user);
        $audit->log($request->user('admin'), 'admin.subscriptions.ends_at', $user, [
            'old' => $old,
            'new' => $this->snapshot($current->fresh('plan')),
        ], $data['reason'], $request);

        return redirect()
            ->route('admin.subscriptions.show', $user)
            ->with('status', __('mypolka.admin.subscriptions.endsAtSaved'));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function snapshot(?Subscription $subscription): ?array
    {
        if ($subscription === null) {
            return null;
        }

        return [
            'plan' => $subscription->plan?->code,
            'period' => $subscription->period,
            'source' => $subscription->source,
            'starts_at' => $subscription->starts_at?->toIso8601String(),
            'ends_at' => $subscription->ends_at?->toIso8601String(),
        ];
    }
}
