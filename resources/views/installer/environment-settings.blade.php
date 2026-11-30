{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
<div class="w-full">
    @isset($errorMessage)
        <p class="text-red-500 mb-4">{{ $errorMessage }}</p>
    @endisset


    {{-- APP --}}
    <div class="grid grid-cols-2 gap-4">
        <div>
            <x-installer.field-label for="app-name" :tooltip="__('installer.fields.app_name.tooltip')">
                {{ __('installer.fields.app_name.label') }}
            </x-installer.field-label>
            <input type="text" name="app-name" id="app-name" placeholder="KondoManager" wire:model.live.blur="appName" wire:key="field-appName">
            @error('appName')
                <span class="error">{{ $message }}</span>
            @enderror
        </div>

        <div>
            <x-installer.field-label for="app-url" :tooltip="__('installer.fields.app_url.tooltip')">
                {{ __('installer.fields.app_url.label') }}
            </x-installer.field-label>
            <input type="text" name="app-url" id="app-url" placeholder="https://dominio.com" wire:model.live.blur="appUrl" wire:key="field-appUrl">
            @error('appUrl')
                <span class="error">{{ $message }}</span>
            @enderror
        </div>

        {{-- Dove installi KondoManager? Sotto l'indirizzo, perché la risposta proposta si legge da lì; decide chi installa. --}}
        <fieldset class="col-span-full" data-domanda="dove-installi">
            <legend class="text-sm font-medium text-gray-600 mb-1">{{ __('installer.fields.dove_installi.label') }}</legend>
            <p class="text-xs text-gray-500 mb-2">{{ __('installer.fields.dove_installi.nota') }}</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                @foreach (['questo_computer', 'server'] as $scelta)
                    <label wire:key="dove-{{ $scelta }}" data-scelta="{{ $scelta }}"
                        class="flex items-start gap-2.5 rounded-lg border p-3 cursor-pointer transition-colors {{ $doveInstalli === $scelta ? 'border-gray-900 bg-gray-50' : 'border-gray-200 hover:bg-gray-50' }}">
                        <input type="radio" name="dove-installi" value="{{ $scelta }}" wire:model.live="doveInstalli" class="mt-0.5 shrink-0">
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-gray-900">{{ __('installer.fields.dove_installi.'.$scelta.'_titolo') }}</span>
                            <span class="block text-xs text-gray-600 leading-snug mt-0.5">{{ __('installer.fields.dove_installi.'.$scelta.'_desc') }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @if ($ragione = $this->ragioneDiDoveInstalli())
                <p class="text-xs text-gray-500 mt-2" data-ragione>{{ $ragione }}</p>
            @endif
            @error('doveInstalli')
                <span class="error">{{ $message }}</span>
            @enderror
        </fieldset>

        <div>
            <x-installer.field-label for="app-locale" :tooltip="__('installer.fields.app_locale.tooltip')">
                {{ __('installer.fields.app_locale.label') }}
            </x-installer.field-label>
            <select name="app-locale" id="app-locale" wire:model.live.blur="appLocale" wire:key="field-appLocale">
                @foreach (config('installer.available_locales', []) as $locale => $label)
                    <option value="{{ $locale }}">{{ $label }}</option>
                @endforeach
            </select>
            @error('appLocale')
                <span class="error">{{ $message }}</span>
            @enderror
        </div>
    </div>

    {{-- DATABASE --}}
    @if ($isDatabaseRequired)
        <h2 class="border-b w-full pb-1 mt-8 text-gray-400">{{ __('installer.sections.database') }}</h2>
        <div class="grid grid-cols-2 gap-4 mt-4">
            <div>
                <x-installer.field-label for="db-host" :tooltip="__('installer.fields.db_host.tooltip')">
                    {{ __('installer.fields.db_host.label') }}
                </x-installer.field-label>
                <input type="text" name="db-host" id="db-host" placeholder="127.0.0.1" wire:model.live.blur="dbHost" wire:key="field-dbHost">
                @error('dbHost')
                    <span class="error">{{ $message }}</span>
                @enderror
            </div>

            <div>
                <x-installer.field-label for="db-port" :tooltip="__('installer.fields.db_port.tooltip')">
                    {{ __('installer.fields.db_port.label') }}
                </x-installer.field-label>
                <input type="text" name="db-port" id="db-port" placeholder="3306" wire:model.live.blur="dbPort" wire:key="field-dbPort">
                @error('dbPort')
                    <span class="error">{{ $message }}</span>
                @enderror
            </div>

            <div class="col-span-full">
                <x-installer.field-label for="db-database" :tooltip="__('installer.fields.db_database.tooltip')">
                    {{ __('installer.fields.db_database.label') }}
                </x-installer.field-label>
                <input type="text" name="db-database" id="db-database" placeholder="kondomanager" wire:model.live.blur="dbDatabase" wire:key="field-dbDatabase">
                @error('dbDatabase')
                    <span class="error">{{ $message }}</span>
                @enderror
            </div>

            <div>
                <x-installer.field-label for="db-username" :tooltip="__('installer.fields.db_username.tooltip')">
                    {{ __('installer.fields.db_username.label') }}
                </x-installer.field-label>
                <input type="text" name="db-username" id="db-username" placeholder="root" wire:model.live.blur="dbUsername" wire:key="field-dbUsername">
                @error('dbUsername')
                    <span class="error">{{ $message }}</span>
                @enderror
            </div>

            <div>
                <x-installer.field-label for="db-password" :tooltip="__('installer.fields.db_password.tooltip')">
                    {{ __('installer.fields.db_password.label') }}
                </x-installer.field-label>
                <x-installer.password-input id="db-password" name="db-password" wire:model.live.blur="dbPassword" wire:key="field-dbPassword" />
                @error('dbPassword')
                    <span class="error">{{ $message }}</span>
                @enderror
            </div>

            <div class="col-span-full flex items-center gap-3 mt-2">
                <button type="button" class="btn-secondary shrink-0 flex items-center justify-center gap-2" wire:click="testDatabaseConnection" wire:loading.attr="disabled" wire:target="testDatabaseConnection">
                    <svg wire:loading wire:target="testDatabaseConnection" class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <span wire:loading.remove wire:target="testDatabaseConnection">{{ __('installer.database.test_button') }}</span>
                    <span wire:loading wire:target="testDatabaseConnection">{{ __('installer.actions.loading') }}</span>
                </button>

                @if ($dbTestStatus === 'success')
                    <span class="text-sm text-green-600 min-w-0">{{ $dbTestMessage }}</span>
                @elseif ($dbTestStatus === 'error')
                    <span class="text-sm text-red-500 min-w-0">{{ $dbTestMessage }}</span>
                @endif
            </div>
        </div>
    @endif

</div>
