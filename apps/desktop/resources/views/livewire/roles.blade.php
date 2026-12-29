@use('Wr\Core\Enums\Permission')
@php
    $metricCards = [
        ['total', $metrics['total'], 'shield', 'border-l-accent', __('ui.list.metrics.total')],
        ['active', $metrics['active'], 'chart', 'border-l-emerald-600', __('ui.list.metrics.active')],
        ['inactive', $metrics['inactive'], 'receipt', 'border-l-gray-400', __('ui.list.metrics.inactive')],
        ['system', $metrics['system'], 'list', 'border-l-sky-600', __('ui.list.metrics.system')],
    ];
@endphp
<div>
    <x-header :title="\App\Support\Navigation::label('roles')">
        <button type="button" class="btn btn-primary" wire:click="create"><x-icon name="plus" />{{ __('ui.roles.new') }}</button>
    </x-header>
    <div class="page">
        <x-list-metrics :cards="$metricCards" :selected="$metric" :idle="$metric === '' && $tab === 'all'" />
        <x-list-tabs :tabs="\App\Livewire\Roles::TABS" :counts="$tabCounts" :selected="$tab" :idle="$metric === ''" />

        <x-list-toolbar :placeholder="__('ui.roles.search')" :filters-open="$filtersOpen" :columns-open="$columnsOpen" :filters-active="$filtersActive" :filter-count="$state !== '' ? 1 : 0">
            <x-filter model="state" :label="__('ui.fields.status_id')" :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" :active="$state !== ''" class="sm:w-full sm:max-w-none" />
            <x-slot:columns>
                @if ($columnsOpen)
                    <x-list-columns :labels="$columnLabels" :columns="$columns" :locked="\App\Livewire\Roles::LOCKED_COLUMNS" />
                @endif
            </x-slot:columns>
        </x-list-toolbar>

        @unless ($open) <x-errors /> @endunless

        <div class="relative">
            <div wire:loading class="absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/70 text-sm font-medium text-gray-600" role="status">{{ __('ui.list.loading') }}</div>

            <div class="panel hidden md:block">
                <table class="table table-fit">
                    <thead>
                        <tr>
                            <th class="w-10"><span class="sr-only">{{ __('ui.list.details') }}</span></th>
                            @foreach ($columns as $column)
                                <th @class(['col-'.$column, 'col-secondary' => in_array($column, \App\Livewire\Roles::SECONDARY_COLUMNS, true)]) aria-sort="{{ $sort === $column ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                    <x-list-sort :column="$column" :label="$columnLabels[$column]" :sort="$sort" :dir="$dir" />
                                </th>
                            @endforeach
                            <th class="actions">{{ __('ui.actions') }}</th>
                        </tr>
                    </thead>
                    @forelse ($roles as $role)
                        <tbody wire:key="row-{{ $role['id'] }}" x-data="{ open: false }">
                            <tr @class(['text-gray-400' => ! $role['is_active']])>
                                <td>
                                    <button type="button" class="btn btn-ghost btn-sm px-2" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-label="{{ __('ui.list.expand') }}">
                                        <x-icon name="chevron" class="size-4" x-bind:class="open ? 'rotate-90' : ''" />
                                    </button>
                                </td>
                                @foreach ($columns as $column)
                                    <td @class(['col-'.$column, 'col-secondary' => in_array($column, \App\Livewire\Roles::SECONDARY_COLUMNS, true)])>
                                        @switch($column)
                                            @case('name')
                                                <button type="button" class="font-medium text-accent" wire:click="view('{{ $role['id'] }}')">{{ $role['name'] }}</button>
                                                @break
                                            @case('key')
                                                {{ $role['key'] }}
                                                @break
                                            @case('rank')
                                                <span class="tabular-nums">{{ $role['rank'] }}</span>
                                                @break
                                            @case('kind')
                                                {{ $role['is_system'] ? __('ui.roles.system') : __('ui.roles.custom') }}
                                                @break
                                            @case('permissions')
                                                {{ __('ui.roles.permissions_count', ['count' => count($role['permissions'])]) }}
                                                @break
                                            @case('is_active')
                                                {{ $role['is_active'] ? __('ui.is_active') : __('ui.is_inactive') }}
                                                @break
                                        @endswitch
                                    </td>
                                @endforeach
                                <td class="actions">
                                    <x-row-actions :id="$role['id']" :editable="$role['key'] !== $superAdmin" :removable="! $role['is_system']" :confirm="__('ui.confirm_retire')" />
                                </td>
                            </tr>
                            <tr x-show="open" x-cloak>
                                <td colspan="{{ count($columns) + 2 }}" class="bg-gray-50 px-4 py-4">
                                    <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                                        <div><div class="text-xs font-medium text-gray-500">{{ __('ui.fields.key') }}</div><div class="mt-1">{{ $role['key'] }}</div></div>
                                        <div><div class="text-xs font-medium text-gray-500">{{ __('ui.fields.rank') }}</div><div class="mt-1">{{ $role['rank'] }}</div></div>
                                        <div class="sm:col-span-2">
                                            <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.permissions') }}</div>
                                            <ul class="mt-1 list-inside list-disc text-xs text-gray-600">
                                                @forelse ($role['permissions'] as $permission)
                                                    <li>{{ Permission::tryFrom($permission)?->label() ?? $permission }}</li>
                                                @empty
                                                    <li>{{ __('ui.none') }}</li>
                                                @endforelse
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    @empty
                        <tbody>
                            <tr><td colspan="{{ count($columns) + 2 }}" class="py-10 text-center text-slate-500">{{ __('ui.empty') }}</td></tr>
                        </tbody>
                    @endforelse
                </table>
            </div>

            <div class="space-y-3 md:hidden">
                @forelse ($roles as $role)
                    <article wire:key="card-{{ $role['id'] }}" class="panel p-3" x-data="{ open: false }">
                        <div class="flex items-start justify-between gap-2">
                            <button type="button" class="min-w-0 text-left" wire:click="view('{{ $role['id'] }}')">
                                <div class="truncate font-medium text-accent">{{ $role['name'] }}</div>
                                <div class="text-xs text-gray-500">{{ __('ui.fields.rank') }} {{ $role['rank'] }} · {{ $role['is_active'] ? __('ui.is_active') : __('ui.is_inactive') }}</div>
                            </button>
                            @if ($role['is_system']) <span class="chip">{{ __('ui.roles.system') }}</span> @endif
                        </div>
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                            <button type="button" class="btn btn-sm" x-on:click="open = ! open" x-bind:aria-expanded="open">{{ __('ui.list.details') }}</button>
                            <x-row-actions :id="$role['id']" :editable="$role['key'] !== $superAdmin" :removable="! $role['is_system']" :confirm="__('ui.confirm_retire')" />
                        </div>
                        <ul class="mt-3 list-inside list-disc border-t border-line pt-3 text-xs text-gray-600" x-show="open" x-cloak>
                            @foreach ($role['permissions'] as $permission)
                                <li>{{ Permission::tryFrom($permission)?->label() ?? $permission }}</li>
                            @endforeach
                        </ul>
                    </article>
                @empty
                    <div class="panel py-10 text-center text-slate-500">{{ __('ui.empty') }}</div>
                @endforelse
            </div>
        </div>

        @if ($open)
            <x-modal :title="$editing ? ($viewing ? __('ui.roles.view') : __('ui.roles.edit')) : __('ui.roles.new')" width="max-w-lg">
                <form id="role-form" wire:submit="save" class="space-y-3">
                    <x-errors :except="['form.name', 'form.key', 'form.rank', 'form.is_active', 'form.permissions']" />
                    <fieldset class="space-y-3" @disabled($viewing || $system)>
                    <x-field name="name" required />
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <x-field name="key" :disabled="$system || $viewing" />
                        <x-field name="rank" type="number" min="1" max="99" required :disabled="$system || $viewing" />
                    </div>
                    <fieldset>
                        <legend class="label">{{ __('ui.fields.permissions') }}</legend>
                        <div class="grid grid-cols-1 gap-2 rounded-lg border border-line p-3 sm:grid-cols-2">
                            @foreach ($permissions as $permission)
                                <label class="inline-flex items-center gap-2"><input type="checkbox" value="{{ $permission->value }}" wire:model="form.permissions" class="size-4 accent-accent">{{ $permission->label() }}</label>
                            @endforeach
                        </div>
                        @error('form.permissions') <p class="error">{{ $message }}</p> @enderror
                    </fieldset>
                    <x-field name="is_active" type="checkbox" />
                    </fieldset>
                </form>
                <x-slot:footer>
                    <x-form-actions form-id="role-form" :editing="$editing" :editable="! $system" :removable="! $system" :viewing="$viewing" :confirm="__('ui.confirm_retire')" />
                </x-slot:footer>
            </x-modal>
        @endif
    </div>
</div>
