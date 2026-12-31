<form method="POST"
    action="{{ $admin->exists ? route('admin.admins.update', $admin) : route('admin.admins.store') }}"
    class="space-y-6">
    @csrf
    @if ($admin->exists)
        @method('PATCH')
    @endif

    <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
        <div>
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.admin.admins.sections.account') }}
            </h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.admin.admins.sections.accountHint') }}
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="admin-name">
                    {{ __('mypolka.admin.admins.fields.name') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-form.icon-input icon="user" id="admin-name" name="name" value="{{ old('name', $admin->name) }}" required maxlength="255"
                    aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}" />
                @error('name')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="admin-email">
                    {{ __('mypolka.admin.admins.fields.email') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-form.icon-input icon="envelope" id="admin-email" name="email" type="email"
                    value="{{ old('email', $admin->email) }}" required maxlength="255"
                    autocomplete="off" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" />
                @error('email')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="admin-role">
                    {{ __('mypolka.admin.admins.fields.role') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <select id="admin-role" name="role_id"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" @selected((string) old('role_id', $admin->role_id ?? $roles->first()?->id) === (string) $role->id)>
                            {{ $role->localizedName() }}
                        </option>
                    @endforeach
                </select>
                @error('role_id')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <div class="flex items-end">
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $admin->is_active))
                        class="mt-0.5 size-4 rounded border-gray-300 accent-brand-500 dark:border-gray-700 dark:bg-gray-900">
                    <span>
                        <span class="block text-sm font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.admins.fields.isActive') }}</span>
                        <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.admins.helpers.isActive') }}</span>
                    </span>
                </label>
            </div>
        </div>
        @error('is_active')
            <x-ui.field.error>{{ $message }}</x-ui.field.error>
        @enderror
    </x-ui.card>

    <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
        <div>
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.admin.admins.sections.password') }}
            </h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ $admin->exists ? __('mypolka.admin.admins.sections.passwordEditHint') : __('mypolka.admin.admins.sections.passwordCreateHint') }}
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="admin-password">
                    {{ __('mypolka.admin.admins.fields.password') }}
                    @if (! $admin->exists)
                        <span class="text-error-500">*</span>
                    @endif
                </x-ui.field.label>
                <x-form.icon-input icon="lock" id="admin-password" name="password" type="password"
                    :required="! $admin->exists" autocomplete="new-password"
                    aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" />
                @error('password')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="admin-password-confirmation">
                    {{ __('mypolka.admin.admins.fields.passwordConfirmation') }}
                    @if (! $admin->exists)
                        <span class="text-error-500">*</span>
                    @endif
                </x-ui.field.label>
                <x-form.icon-input icon="lock" id="admin-password-confirmation" name="password_confirmation" type="password"
                    :required="! $admin->exists" autocomplete="new-password" />
            </x-ui.field>
        </div>
        @if ($admin->exists)
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.admins.helpers.passwordOptional') }}</p>
        @endif
    </x-ui.card>

    <div class="flex flex-wrap items-center gap-3">
        <x-ui.button type="submit">
            {{ $admin->exists ? __('mypolka.admin.admins.save') : __('mypolka.admin.admins.create') }}
        </x-ui.button>
        <a href="{{ route('admin.admins.index') }}"
            class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
            {{ __('mypolka.admin.admins.cancel') }}
        </a>
    </div>
</form>
