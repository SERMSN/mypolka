@extends('layouts.app')

@use('App\Support\Format')
@use('Carbon\CarbonImmutable')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.costs.history.title" />

    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
                {{ __('mypolka.costs.history.title') }}
            </h1>
            <p class="mt-1 max-w-2xl text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.costs.history.subtitle', ['store' => $store->store_name]) }}
            </p>
        </div>

        <x-ui.button as="a" href="{{ route('products.index') }}" variant="outline" size="sm">
            <x-svg.arrow-left class="size-4 rtl:rotate-180" />
            {{ __('mypolka.costs.history.back') }}
        </x-ui.button>
    </div>

    @if ($rows === [])
        <div class="rounded-2xl border border-gray-200 bg-white p-10 text-center dark:border-gray-800 dark:bg-white/[0.03]">
            <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                <x-svg.time class="size-6" />
            </div>
            <p class="mt-4 text-sm font-medium text-gray-800 dark:text-white/90">
                {{ __('mypolka.costs.history.empty') }}
            </p>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.costs.history.empty_text') }}
            </p>
        </div>
    @else
        <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-800">
                    <thead class="bg-gray-50 dark:bg-white/[0.03]">
                        <tr>
                            <th scope="col" class="px-5 py-3 text-start text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400">
                                {{ __('mypolka.costs.history.columns.effective_from') }}
                            </th>
                            <th scope="col" class="px-5 py-3 text-start text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400">
                                {{ __('mypolka.costs.history.columns.product') }}
                            </th>
                            <th scope="col" class="px-5 py-3 text-start text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400">
                                {{ __('mypolka.costs.history.columns.sku') }}
                            </th>
                            <th scope="col" class="px-5 py-3 text-start text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400">
                                {{ __('mypolka.costs.history.columns.change') }}
                            </th>
                            <th scope="col" class="px-5 py-3 text-start text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400">
                                {{ __('mypolka.costs.history.columns.updated') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                        @foreach ($rows as $row)
                            <tr class="transition-colors hover:bg-gray-50/70 dark:hover:bg-white/[0.02]">
                                <td class="px-5 py-4 text-sm whitespace-nowrap text-gray-700 dark:text-gray-300">
                                    {{ Format::date(CarbonImmutable::parse($row['effective_from'])) }}
                                </td>
                                <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-300">
                                    {{ $row['name'] }}
                                </td>
                                <td class="px-5 py-4 font-mono text-xs whitespace-nowrap text-gray-500 dark:text-gray-400">
                                    {{ $row['sku'] }}
                                </td>
                                <td class="px-5 py-4 text-sm tabular-nums whitespace-nowrap">
                                    @if ($row['previous_cost'] !== null)
                                        <span class="text-gray-400 dark:text-gray-500">{{ Format::currency($row['previous_cost'], 2) }}</span>
                                        <span class="mx-1.5 text-gray-300 dark:text-gray-600">→</span>
                                    @endif
                                    <span class="font-medium text-gray-800 dark:text-white/90">{{ Format::currency($row['cost'], 2) }}</span>
                                    @if ($row['is_current'])
                                        <span class="ms-2 inline-flex items-center rounded-full bg-success-50 px-2 py-0.5 text-[11px] font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">
                                            {{ __('mypolka.costs.history.current') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-sm whitespace-nowrap text-gray-500 dark:text-gray-400">
                                    {{ $row['created_at'] !== null ? Format::dateTime(CarbonImmutable::parse($row['created_at'])) : '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
