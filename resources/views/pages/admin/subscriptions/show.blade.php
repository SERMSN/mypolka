@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.subscriptions'))

@section('content')
    <nav class="mb-5 flex flex-wrap items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <a href="{{ route('admin.subscriptions.index') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.nav.subscriptions') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ $user->name }}</span>
    </nav>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
                {{ __('mypolka.admin.subscriptions.userTitle', ['name' => $user->name]) }}
            </h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $user->email }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.users.show', $user) }}"
                class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                {{ __('mypolka.admin.subscriptions.openUser') }}
            </a>
            <a href="{{ route('admin.subscriptions.index') }}"
                class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                {{ __('mypolka.admin.subscriptions.backToList') }}
            </a>
        </div>
    </div>

    @php
        $statusColor = match ($status) {
            'active' => 'success',
            'trial' => 'info',
            'expired' => 'warning',
            default => 'gray',
        };
        $currentPeriod = in_array($subscription?->period, ['monthly', 'annual'], true)
            ? $subscription->period
            : 'monthly';
    @endphp

    <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.admin.subscriptions.currentTitle') }}
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ $subscription?->plan?->localizedName() ?? __('mypolka.admin.subscriptions.noSubscriptionTitle') }}
                </p>
            </div>
            <x-ui.badge variant="light" :color="$statusColor" size="sm">
                {{ __('mypolka.subscription.statuses.'.$status) }}
            </x-ui.badge>
        </div>

        @if ($subscription)
            <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.subscriptions.current.period') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        {{ __('mypolka.admin.subscriptions.periods.'.$subscription->period) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.subscriptions.current.source') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        {{ __('mypolka.admin.subscriptions.sources.'.$subscription->source) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.subscriptions.current.startsAt') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ Format::dateTime($subscription->starts_at) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.subscriptions.current.endsAt') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ Format::dateTime($subscription->ends_at) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.subscriptions.current.days') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $daysRemaining }}</dd>
                </div>
            </dl>

            @if ($status === 'trial')
                <p class="rounded-xl border border-info-200 bg-info-50 p-3 text-sm text-info-700 dark:border-info-500/30 dark:bg-info-500/10 dark:text-info-300">
                    {{ __('mypolka.admin.subscriptions.trialNote') }}
                </p>
            @endif
        @else
            <p class="rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-300">
                {{ __('mypolka.admin.subscriptions.noSubscription') }}
            </p>
        @endif
    </x-ui.card>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.admin.subscriptions.actions.activateTitle') }}
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.admin.subscriptions.actions.activateHint') }}
                </p>
            </div>

            @if ($plans->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.subscriptions.noPlans') }}</p>
            @else
                <form method="POST" action="{{ route('admin.subscriptions.activate', $user) }}" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-ui.field class="gap-1.5">
                            <x-ui.field.label for="activate-plan">
                                {{ __('mypolka.admin.subscriptions.fields.plan') }} <span class="text-error-500">*</span>
                            </x-ui.field.label>
                            <select id="activate-plan" name="plan"
                                class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                @foreach ($plans as $plan)
                                    <option value="{{ $plan->code }}" @selected(old('plan', $subscription?->plan?->code) === $plan->code)>
                                        {{ $plan->localizedName() }} — {{ Format::currency($plan->price_monthly) }}
                                    </option>
                                @endforeach
                            </select>
                            @error('plan')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>
                        <x-ui.field class="gap-1.5">
                            <x-ui.field.label for="activate-period">
                                {{ __('mypolka.admin.subscriptions.fields.period') }} <span class="text-error-500">*</span>
                            </x-ui.field.label>
                            <select id="activate-period" name="period"
                                class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                <option value="monthly" @selected(old('period', $currentPeriod) === 'monthly')>{{ __('mypolka.admin.subscriptions.periods.monthly') }}</option>
                                <option value="annual" @selected(old('period', $currentPeriod) === 'annual')>{{ __('mypolka.admin.subscriptions.periods.annual') }}</option>
                            </select>
                            @error('period')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>
                    </div>
                    <x-ui.field class="gap-1.5">
                        <x-ui.field.label for="activate-reason">
                            {{ __('mypolka.admin.subscriptions.fields.reason') }} <span class="text-error-500">*</span>
                        </x-ui.field.label>
                        <x-ui.textarea id="activate-reason" name="reason" rows="2" required
                            placeholder="{{ __('mypolka.admin.subscriptions.fields.reasonPlaceholder') }}"
                            aria-invalid="{{ $errors->has('reason') ? 'true' : 'false' }}">{{ old('reason') }}</x-ui.textarea>
                        @error('reason')
                            <x-ui.field.error>{{ $message }}</x-ui.field.error>
                        @enderror
                    </x-ui.field>
                    <x-ui.button type="submit">{{ __('mypolka.admin.subscriptions.actions.activate') }}</x-ui.button>
                </form>
            @endif

            @if ($subscription && $subscription->plan?->code !== 'trial')
                <div class="border-t border-gray-100 pt-5 dark:border-gray-800">
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.admin.subscriptions.actions.extendTitle') }}
                    </h3>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.admin.subscriptions.actions.extendHint') }}
                    </p>
                    <form method="POST" action="{{ route('admin.subscriptions.extend', $user) }}" class="mt-3 space-y-3">
                        @csrf
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-ui.field class="gap-1.5">
                                <x-ui.field.label for="extend-period">{{ __('mypolka.admin.subscriptions.fields.period') }}</x-ui.field.label>
                                <select id="extend-period" name="period"
                                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                    <option value="monthly">{{ __('mypolka.admin.subscriptions.periods.monthly') }}</option>
                                    <option value="annual" @selected($currentPeriod === 'annual')>{{ __('mypolka.admin.subscriptions.periods.annual') }}</option>
                                </select>
                            </x-ui.field>
                            <x-ui.field class="gap-1.5">
                                <x-ui.field.label for="extend-reason">
                                    {{ __('mypolka.admin.subscriptions.fields.reason') }} <span class="text-error-500">*</span>
                                </x-ui.field.label>
                                <x-ui.input id="extend-reason" name="reason" value="{{ old('reason') }}" required
                                    maxlength="500" placeholder="{{ __('mypolka.admin.subscriptions.fields.reasonPlaceholder') }}" />
                            </x-ui.field>
                        </div>
                        <x-ui.button type="submit" variant="outline">{{ __('mypolka.admin.subscriptions.actions.extend') }}</x-ui.button>
                    </form>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.admin.subscriptions.actions.manualTitle') }}
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.admin.subscriptions.actions.manualHint') }}
                </p>
            </div>

            @if (! $subscription)
                <p class="rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-300">
                    {{ __('mypolka.admin.subscriptions.noSubscriptionActions') }}
                </p>
            @else
                <form method="POST" action="{{ route('admin.subscriptions.ends-at', $user) }}" class="space-y-4">
                    @csrf
                    @method('PATCH')
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-ui.field class="gap-1.5">
                            <x-ui.field.label for="subscription-ends-at">
                                {{ __('mypolka.admin.subscriptions.fields.endsAt') }} <span class="text-error-500">*</span>
                            </x-ui.field.label>
                            <x-ui.input id="subscription-ends-at" name="ends_at" type="datetime-local" required
                                value="{{ old('ends_at', $subscription->ends_at->format('Y-m-d\TH:i')) }}"
                                aria-invalid="{{ $errors->has('ends_at') ? 'true' : 'false' }}" />
                            @error('ends_at')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>
                        <x-ui.field class="gap-1.5">
                            <x-ui.field.label for="ends-at-reason">
                                {{ __('mypolka.admin.subscriptions.fields.reason') }} <span class="text-error-500">*</span>
                            </x-ui.field.label>
                            <x-ui.input id="ends-at-reason" name="reason" value="{{ old('reason') }}" required
                                maxlength="500" placeholder="{{ __('mypolka.admin.subscriptions.fields.reasonPlaceholder') }}" />
                        </x-ui.field>
                    </div>
                    <x-ui.button type="submit" variant="outline">{{ __('mypolka.admin.subscriptions.actions.saveEndsAt') }}</x-ui.button>
                </form>

                <div class="border-t border-gray-100 pt-5 dark:border-gray-800">
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.admin.subscriptions.actions.revokeTitle') }}
                    </h3>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.admin.subscriptions.actions.revokeHint') }}
                    </p>
                    <form method="POST" action="{{ route('admin.subscriptions.revoke', $user) }}" class="mt-3 space-y-3"
                        onsubmit="return confirm('{{ addslashes(__('mypolka.admin.subscriptions.actions.revokeConfirm')) }}')">
                        @csrf
                        <x-ui.field class="gap-1.5">
                            <x-ui.field.label for="revoke-reason">
                                {{ __('mypolka.admin.subscriptions.fields.reason') }} <span class="text-error-500">*</span>
                            </x-ui.field.label>
                            <x-ui.input id="revoke-reason" name="reason" value="{{ old('reason') }}" required
                                maxlength="500" placeholder="{{ __('mypolka.admin.subscriptions.fields.reasonPlaceholder') }}" />
                            @error('reason')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>
                        <x-ui.button type="submit" variant="destructive">{{ __('mypolka.admin.subscriptions.actions.revoke') }}</x-ui.button>
                    </form>
                </div>
            @endif
        </x-ui.card>
    </div>
@endsection
