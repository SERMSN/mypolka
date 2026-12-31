@use('App\Support\Format')

@props([
    'plan',
    'annualDiscount' => 0,
    'highlighted' => false,
    'badge' => null,
    'badgeColor' => 'primary',
])

@php
    $annualPrice = $plan->annualPrice($annualDiscount);
    $originalAnnualPrice = round((float) $plan->price_monthly * 12, 2);
    $monthlyEquivalent = round($annualPrice / 12, 2);
    $icon = match ($plan->code) {
        'start' => 'bar-chart',
        'standard' => 'layers',
        'pro' => 'coins',
        default => 'box',
    };
    $features = [
        __('mypolka.subscription.features.stores', ['count' => Format::number($plan->max_stores)]),
        __('mypolka.subscription.features.marketplaces', ['count' => Format::number($plan->max_marketplaces)]),
        $plan->max_products !== null
            ? __('mypolka.subscription.features.products', ['count' => Format::number($plan->max_products)])
            : __('mypolka.subscription.features.productsUnlimited'),
    ];
@endphp

<x-ui.card
    class="h-full gap-6 rounded-2xl p-6 transition-all sm:p-8 {{ $highlighted ? 'border-2 border-brand-500 dark:border-brand-500' : 'border border-gray-200 dark:border-gray-800' }}">
    <div class="flex items-start justify-between gap-4">
        <div class="flex min-w-0 flex-col gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                    {{ $plan->localizedName() }}
                </h2>
                @if ($badge)
                    <x-ui.badge variant="light" :color="$badgeColor" size="sm">{{ $badge }}</x-ui.badge>
                @endif
            </div>

            <div class="flex flex-col gap-1">
                <div x-show="! annual">
                    <div class="flex flex-wrap items-end gap-1">
                        <span class="text-3xl font-bold leading-none text-gray-800 dark:text-white/90">
                            {{ Format::currency($plan->price_monthly) }}
                        </span>
                        <span class="pb-1 text-sm font-normal leading-5 text-gray-500 dark:text-gray-400">
                            / {{ __('mypolka.subscription.perMonth') }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm font-normal leading-5 text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.subscription.billing.monthlyHint') }}
                    </p>
                </div>

                <div x-show="annual" x-cloak>
                    <div class="flex flex-wrap items-end gap-1">
                        <span class="text-3xl font-bold leading-none text-gray-800 dark:text-white/90">
                            {{ Format::currency($annualPrice) }}
                        </span>
                        <span class="pb-1 text-sm font-normal leading-5 text-gray-500 dark:text-gray-400">
                            / {{ __('mypolka.subscription.perYear') }}
                        </span>
                        <span class="price-old-slash ms-auto pb-1 text-sm font-semibold leading-5 text-gray-400 dark:text-gray-500">
                            {{ Format::currency($originalAnnualPrice) }}
                        </span>
                    </div>
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        @if ($annualDiscount > 0)
                            <x-ui.badge variant="light" color="success" size="sm">
                                {{ __('mypolka.subscription.yearDiscount', ['discount' => $annualDiscount]) }}
                            </x-ui.badge>
                        @endif
                        <span class="text-sm font-normal leading-5 text-gray-500 dark:text-gray-400">
                            ≈ {{ Format::currency($monthlyEquivalent) }} {{ __('mypolka.subscription.perMonth') }}
                        </span>
                    </div>
                </div>

                @if ($plan->localizedDescription())
                    <p class="text-sm font-normal leading-5 text-gray-500 dark:text-gray-400">
                        {{ $plan->localizedDescription() }}
                    </p>
                @endif
            </div>
        </div>

        <div class="flex size-14 shrink-0 items-center justify-center rounded-[10.5px] bg-brand-50 text-brand-500 dark:bg-brand-500/10 dark:text-brand-400">
            <x-dynamic-component :component="'svg.'.$icon" class="size-7" />
        </div>
    </div>

    <div class="h-px w-full bg-gray-200 dark:bg-gray-800"></div>

    <ul class="space-y-3">
        @foreach ($features as $feature)
            <li class="flex items-center gap-3 text-sm font-normal leading-5 text-gray-700 dark:text-gray-300">
                <x-svg.check class="size-4 shrink-0 text-success-500" />
                <span>{{ $feature }}</span>
            </li>
        @endforeach
    </ul>

    <div class="mt-auto pt-2">
        {{ $cta }}
    </div>
</x-ui.card>
