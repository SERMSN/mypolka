<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(Request $request, SubscriptionService $subscriptions): View
    {
        $user = $request->user();

        return view('pages.subscription.plans', [
            'title' => __('mypolka.meta.plans.title'),
            'plans' => SubscriptionPlan::query()
                ->where('is_public', true)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(),
            'subscription' => $subscriptions->current($user),
            'status' => $subscriptions->status($user),
            'daysRemaining' => $subscriptions->daysRemaining($user),
            'annualDiscount' => max(0, (int) config('subscription.annual_discount_percent', 10)),
            'trialDays' => max(1, (int) config('subscription.trial_days', 14)),
            'initialAnnual' => $request->query('period') === 'annual',
        ]);
    }

    public function activate(Request $request, SubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('subscription_plans', 'code')],
            'period' => ['required', Rule::in([
                SubscriptionService::PERIOD_MONTHLY,
                SubscriptionService::PERIOD_ANNUAL,
            ])],
        ]);
        $plan = $this->publicPlan($data['plan']);

        $subscriptions->activate($request->user(), $plan, $data['period']);

        return back()->with('status', __('mypolka.subscription.changed'));
    }

    public function extend(Request $request, SubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('subscription_plans', 'code')],
            'period' => ['required', Rule::in([
                SubscriptionService::PERIOD_MONTHLY,
                SubscriptionService::PERIOD_ANNUAL,
            ])],
        ]);
        $plan = $this->publicPlan($data['plan']);

        $subscriptions->extend($request->user(), $plan, $data['period']);

        return back()->with('status', __('mypolka.subscription.extended'));
    }

    private function publicPlan(string $code): SubscriptionPlan
    {
        return SubscriptionPlan::query()
            ->where('code', $code)
            ->where('is_active', true)
            ->where('is_public', true)
            ->firstOrFail();
    }
}
