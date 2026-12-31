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

            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($plans as $plan)
                    @php
                        $isCurrent = $currentPlan !== null && $currentPlan->id === $plan->id;
                        $badge = $isCurrent
                            ? __('mypolka.subscription.card.title')
                            : ($plan->code === 'standard' ? __('mypolka.subscription.popular') : null);
                        $highlighted = $isCurrent || ($currentPlan === null && $plan->code === 'standard');
                    @endphp

                    <x-pricing.plan-card :plan="$plan" :annual-discount="$annualDiscount"
                        :highlighted="$highlighted" :badge="$badge" :badge-color="$isCurrent ? 'primary' : 'warning'">
                        <x-slot:cta>
                            <form method="POST"
                                action="{{ $isCurrent ? route('subscription.extend') : route('subscription.activate') }}"
                                class="space-y-4">
                                @csrf
                                <input type="hidden" name="plan" value="{{ $plan->code }}">
                                <input type="hidden" name="period" value="monthly" x-bind:value="annual ? 'annual' : 'monthly'">

                                <x-ui.button type="submit"
                                    class="w-full bg-gray-800 text-white hover:bg-brand-500 dark:bg-white/10 dark:hover:bg-brand-600">
                                    {{ $isCurrent
                                        ? __('mypolka.subscription.extendAction')
                                        : __('mypolka.subscription.choose') }}
                                </x-ui.button>
                            </form>
                        </x-slot:cta>
                    </x-pricing.plan-card>
                @endforeach
            </div>
        </div>
    </div>
@endsection
