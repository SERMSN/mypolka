@extends('layouts.app')

@use('App\Support\Format')

@section('content')
    @php
        $currentPlan = $subscription?->plan;
        $statusColor = match ($status) {
            'active' => 'success',
            'trial' => 'info',
            'expired' => 'error',
            default => 'gray',
        };
    @endphp

    <x-common.page-breadcrumb page-title="mypolka.subscription.plansTitle" />

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
                {{ __('mypolka.subscription.plansTitle') }}
            </h1>
            <p class="mt-1 max-w-2xl text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.subscription.plansSubtitle') }}
            </p>
        </div>
        <x-ui.button as="a" :href="route('profile.edit')" variant="outline" size="sm">
            {{ __('mypolka.subscription.backToProfile') }}
        </x-ui.button>
    </div>

    <div class="space-y-6">
        <x-ui.alert variant="info" class="p-4">
            <x-svg.info class="size-5" />
            <x-ui.alert.description>
                {{ __('mypolka.subscription.trialNote', ['days' => $trialDays]) }}
            </x-ui.alert.description>
        </x-ui.alert>

        <x-ui.card class="gap-4 rounded-2xl p-5 lg:p-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400 dark:text-gray-500">
                        {{ __('mypolka.subscription.card.title') }}
                    </p>
                    <h2 class="mt-1 text-title-lg font-semibold text-gray-900 dark:text-white">
                        {{ $currentPlan?->localizedName() ?? __('mypolka.subscription.card.noPlan') }}
                    </h2>
                    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                        <x-ui.badge variant="light" :color="$statusColor" size="sm">
                            {{ __('mypolka.subscription.statuses.'.$status) }}
                        </x-ui.badge>
                        @if ($subscription !== null)
                            <span>{{ __('mypolka.subscription.card.until') }}: {{ Format::date($subscription->ends_at) }}</span>
                            <span>{{ __('mypolka.subscription.card.daysLeft', ['days' => Format::number($daysRemaining)]) }}</span>
                        @endif
                    </div>
                    @if ($currentPlan !== null)
                        <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.subscription.card.limits', [
                                'stores' => Format::number($currentPlan->max_stores),
                                'marketplaces' => Format::number($currentPlan->max_marketplaces),
                                'products' => $currentPlan->max_products !== null
                                    ? Format::number($currentPlan->max_products)
                                    : __('mypolka.subscription.card.unlimited'),
                            ]) }}
                        </p>
                    @endif
                </div>
            </div>
        </x-ui.card>

        <div x-data="{ annual: @js($initialAnnual) }" class="space-y-6">
            <div class="flex justify-center">
                <div class="inline-flex items-center rounded-full border border-gray-200 bg-white p-1 shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
                    <button type="button" x-on:click="annual = false"
                        x-bind:class="!annual
                            ? 'bg-brand-500 text-white shadow-theme-xs'
                            : 'text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-white'"
                        class="h-9 rounded-full px-4 text-sm font-medium transition">
                        {{ __('mypolka.subscription.billing.monthly') }}
                    </button>
                    <button type="button" x-on:click="annual = true"
                        x-bind:class="annual
                            ? 'bg-brand-500 text-white shadow-theme-xs'
                            : 'text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-white'"
                        class="inline-flex h-9 items-center gap-2 rounded-full px-4 text-sm font-medium transition">
                        {{ __('mypolka.subscription.billing.annual') }}
                        @if ($annualDiscount > 0)
                            <span class="rounded-full bg-success-50 px-2 py-0.5 text-[11px] font-semibold text-success-700 dark:bg-success-500/15 dark:text-success-400">
                                −{{ $annualDiscount }}%
                            </span>
                        @endif
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                @foreach ($plans as $plan)
                    @php
                        $isCurrent = $currentPlan !== null && $currentPlan->id === $plan->id;
                        $annualPrice = $plan->annualPrice($annualDiscount);
                        $originalAnnualPrice = round((float) $plan->price_monthly * 12, 2);
                        $monthlyEquivalent = round($annualPrice / 12, 2);
                        $limits = __('mypolka.subscription.card.limits', [
                            'stores' => Format::number($plan->max_stores),
                            'marketplaces' => Format::number($plan->max_marketplaces),
                            'products' => $plan->max_products !== null
                                ? Format::number($plan->max_products)
                                : __('mypolka.subscription.card.unlimited'),
                        ]);
                    @endphp

                    <x-ui.card class="flex h-full flex-col gap-5 rounded-2xl p-6 {{ $isCurrent ? 'border-brand-300 ring-2 ring-brand-500/10 dark:border-brand-500/50' : '' }}">
                        <div>
                            <div class="flex items-start justify-between gap-3">
                                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
                                    {{ $plan->localizedName() }}
                                </h2>
                                @if ($isCurrent)
                                    <x-ui.badge variant="light" color="primary" size="sm">
                                        {{ __('mypolka.subscription.card.title') }}
                                    </x-ui.badge>
                                @elseif ($plan->code === 'standard')
                                    <x-ui.badge variant="light" color="warning" size="sm">
                                        {{ __('mypolka.subscription.popular') }}
                                    </x-ui.badge>
                                @endif
                            </div>
                            @if ($plan->localizedDescription())
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $plan->localizedDescription() }}
                                </p>
                            @endif
                            <p class="mt-4 text-sm text-gray-600 dark:text-gray-300">{{ $limits }}</p>
                        </div>

                        <form method="POST"
                            action="{{ $isCurrent ? route('subscription.extend') : route('subscription.activate') }}"
                            class="relative mt-auto space-y-4">
                            @csrf
                            <input type="hidden" name="plan" value="{{ $plan->code }}">
                            <input type="hidden" name="period" value="monthly" x-bind:value="annual ? 'annual' : 'monthly'">

                            <div class="min-h-[6.5rem] rounded-2xl border border-gray-200 bg-gray-50/60 p-4 dark:border-gray-800 dark:bg-white/[0.03]">
                                <div x-show="!annual">
                                    <div class="flex flex-wrap items-baseline gap-2">
                                        <span class="text-3xl font-bold tracking-tight text-gray-900 dark:text-white">
                                            {{ Format::currency($plan->price_monthly) }}
                                        </span>
                                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.subscription.perMonth') }}</span>
                                    </div>
                                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                        {{ __('mypolka.subscription.billing.monthlyHint') }}
                                    </p>
                                </div>

                                <div x-show="annual" x-cloak>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="price-old-slash text-sm text-gray-400">
                                            {{ Format::currency($originalAnnualPrice) }}
                                        </span>
                                        @if ($annualDiscount > 0)
                                            <x-ui.badge variant="light" color="success" size="sm">
                                                {{ __('mypolka.subscription.yearDiscount', ['discount' => $annualDiscount]) }}
                                            </x-ui.badge>
                                        @endif
                                    </div>
                                    <div class="mt-1 flex flex-wrap items-baseline gap-2">
                                        <span class="text-3xl font-bold tracking-tight text-gray-900 dark:text-white">
                                            {{ Format::currency($annualPrice) }}
                                        </span>
                                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.subscription.perYear') }}</span>
                                    </div>
                                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                        ≈ {{ Format::currency($monthlyEquivalent) }} {{ __('mypolka.subscription.perMonth') }}
                                    </p>
                                </div>
                            </div>

                            <x-ui.button type="submit" class="w-full">
                                {{ $isCurrent
                                    ? __('mypolka.subscription.extendAction')
                                    : __('mypolka.subscription.choose') }}
                            </x-ui.button>
                        </form>
                    </x-ui.card>
                @endforeach
            </div>
        </div>
    </div>
@endsection
