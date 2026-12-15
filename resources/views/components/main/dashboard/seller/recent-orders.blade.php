@use('App\Support\Ui\BadgeVariants')
@props(['orders'])
@php
    $headers = [
        __('mypolka.dashboard.orders.columns.order'),
        __('mypolka.dashboard.orders.columns.date'),
        __('mypolka.dashboard.orders.columns.marketplace'),
        __('mypolka.dashboard.orders.columns.product'),
        __('mypolka.dashboard.orders.columns.items'),
        __('mypolka.dashboard.orders.columns.total'),
        __('mypolka.dashboard.orders.columns.status'),
    ];

    $headClass = 'px-4 py-3 text-start text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400';
@endphp

<div class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
    <div class="flex flex-col gap-4 px-5 pt-5 pb-4 sm:flex-row sm:items-start sm:justify-between sm:px-6">
        <div>
            <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.dashboard.orders.title') }}
            </h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.orders.subtitle') }}
            </p>
        </div>

        <x-ui.button as="a" href="{{ route('orders.index') }}" variant="outline" size="sm">
            {{ __('mypolka.dashboard.orders.view_all') }}
            <x-svg.arrow-right class="size-4 rtl:rotate-180" />
        </x-ui.button>
    </div>

    <div class="max-w-full overflow-x-auto">
        <table class="min-w-full">
            <thead class="border-y border-gray-100 bg-gray-50/60 dark:border-gray-800 dark:bg-white/[0.02]">
                <tr>
                    @foreach ($headers as $header)
                        <th scope="col" class="{{ $headClass }} whitespace-nowrap">{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($orders as $order)
                    @php
                        $firstItem = $order->items->first();
                        $extraItems = max(0, $order->items->count() - 1);
                    @endphp

                    <tr class="transition-colors hover:bg-gray-50/70 dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-4 text-start">
                            <p class="text-sm font-medium whitespace-nowrap text-gray-800 dark:text-white/90">
                                {{ $order->order_number }}
                            </p>
                            <p class="mt-0.5 text-xs whitespace-nowrap text-gray-500 dark:text-gray-400">
                                {{ $order->customer_name }}
                            </p>
                        </td>
                        <td class="px-4 py-4 text-start text-sm whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ \App\Support\Format::date($order->ordered_at) }}
                        </td>
                        <td class="px-4 py-4 text-start text-sm whitespace-nowrap text-gray-500 dark:text-gray-400">
                            <span class="inline-flex items-center gap-2">
                                <span class="size-2 shrink-0 rounded-full {{ config('marketplaces.'.$order->marketplace.'.dot_class') }}"></span>
                                <span>{{ $order->marketplaceLabel() }}</span>
                            </span>
                        </td>
                        <td class="px-4 py-4 text-start">
                            @if ($firstItem)
                                <p class="text-sm text-gray-800 dark:text-white/90">{{ $firstItem->product_name }}</p>
                                @if ($extraItems > 0)
                                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                        {{ __('mypolka.dashboard.orders.more', ['count' => \App\Support\Format::number($extraItems)]) }}
                                    </p>
                                @endif
                            @else
                                <span class="text-sm text-gray-400">&mdash;</span>
                            @endif
                        </td>
                        <td class="px-4 py-4 text-start text-sm text-gray-500 dark:text-gray-400">
                            {{ \App\Support\Format::number((int) $order->items_count) }}
                        </td>
                        <td class="px-4 py-4 text-start text-sm font-medium whitespace-nowrap text-gray-800 dark:text-white/90">
                            {{ \App\Support\Format::currency((float) $order->total) }}
                        </td>
                        <td class="px-4 py-4 text-start">
                            <span data-slot="badge"
                                class="{{ BadgeVariants::classes('light', $order->statusBadgeColor(), 'sm') }}">
                                {{ $order->statusLabel() }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-6 py-14 text-center">
                            <div class="flex flex-col items-center justify-center">
                                <div class="flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                                    <x-svg.box class="size-6" />
                                </div>
                                <p class="mt-4 text-sm font-medium text-gray-800 dark:text-white/90">
                                    {{ __('mypolka.dashboard.orders.emptyTitle') }}
                                </p>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ __('mypolka.dashboard.orders.emptyText') }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
