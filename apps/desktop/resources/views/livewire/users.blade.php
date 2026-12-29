@php
    $metricCards = [
        ['total', $metrics['total'], 'users', 'border-l-accent', __('ui.list.metrics.total')],
        ['active', $metrics['active'], 'chart', 'border-l-emerald-600', __('ui.list.metrics.active')],
        ['inactive', $metrics['inactive'], 'receipt', 'border-l-gray-400', __('ui.list.metrics.inactive')],
    ];
    $filterCount = collect([$state, $role])->filter()->count();
@endphp
<div>
    <x-header :title="\App\Support\Navigation::label('users')">
        <button type="button" class="btn btn-primary" wire:click="create"><x-icon name="plus" />{{ __('ui.users.new') }}</button>
    </x-header>
    <div class="page">
        <x-list-metrics :cards="$metricCards" :selected="$metric" :idle="$metric === '' && $tab === 'all'" />
        <x-list-tabs :tabs="\App\Livewire\Users::TABS" :counts="$tabCounts" :selected="$tab" :idle="$metric === ''" />

        <x-list-toolbar :placeholder="__('ui.users.search')" :filters-open="$filtersOpen" :columns-open="$columnsOpen" :filters-active="$filtersActive" :filter-count="$filterCount">
            <x-filter model="state" :label="__('ui.fields.status_id')" :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" :active="$state !== ''" class="sm:w-full sm:max-w-none" />
            <x-filter model="role" :label="__('ui.fields.role_ids')" :options="$roleOptions" :active="$role !== ''" class="sm:w-full sm:max-w-none" />
            <x-slot:columns>
                @if ($columnsOpen)
                    <x-list-columns :labels="$columnLabels" :columns="$columns" :locked="\App\Livewire\Users::LOCKED_COLUMNS" />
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
                                <th @class(['col-'.$column, 'col-secondary' => in_array($column, \App\Livewire\Users::SECONDARY_COLUMNS, true)]) aria-sort="{{ $sort === $column ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                    <x-list-sort :column="$column" :label="$columnLabels[$column]" :sort="$sort" :dir="$dir" />
                                </th>
                            @endforeach
                            <th class="actions">{{ __('ui.actions') }}</th>
                        </tr>
                    </thead>
                    @forelse ($users as $user)
                        @php $roleIds = $user->roleAssignments->pluck('role_id')->all(); @endphp
                        <tbody wire:key="row-{{ $user->id }}" x-data="{ open: false }">
                            <tr @class(['text-gray-400' => ! $user->is_active])>
                                <td>
                                    <button type="button" class="btn btn-ghost btn-sm px-2" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-label="{{ __('ui.list.expand') }}">
                                        <x-icon name="chevron" class="size-4" x-bind:class="open ? 'rotate-90' : ''" />
                                    </button>
                                </td>
                                @foreach ($columns as $column)
                                    <td @class(['col-'.$column, 'col-secondary' => in_array($column, \App\Livewire\Users::SECONDARY_COLUMNS, true)])>
                                        @switch($column)
                                            @case('name')
                                                <button type="button" class="font-medium text-accent" wire:click="view('{{ $user->id }}')">{{ $user->name }}</button>
                                                @break
                                            @case('email')
                                                {{ $user->email }}
                                                @break
                                            @case('roles')
                                                {{ collect($roleIds)->map(fn ($id) => $roles[$id]->name ?? '—')->implode(', ') ?: '—' }}
                                                @break
                                            @case('locale')
                                                <span class="uppercase">{{ $user->locale }}</span>
                                                @break
                                            @case('is_active')
                                                {{ $user->is_active ? __('ui.is_active') : __('ui.is_inactive') }}
                                                @break
                                        @endswitch
                                    </td>
                                @endforeach
                                <td class="actions">
                                    <x-row-actions :id="$user->id" :editable="$manageable($roleIds)" :removable="$manageable($roleIds) && $user->id !== $self" :confirm="__('ui.confirm_retire')" />
                                </td>
                            </tr>
                            <tr x-show="open" x-cloak>
                                <td colspan="{{ count($columns) + 2 }}" class="bg-gray-50 px-4 py-4">
                                    <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 xl:grid-cols-3">
                                        <div><div class="text-xs font-medium text-gray-500">{{ __('ui.fields.email') }}</div><div class="mt-1">{{ $user->email }}</div></div>
                                        <div><div class="text-xs font-medium text-gray-500">{{ __('ui.fields.role_ids') }}</div><div class="mt-1">{{ collect($roleIds)->map(fn ($id) => $roles[$id]->name ?? '—')->implode(', ') ?: '—' }}</div></div>
                                        <div><div class="text-xs font-medium text-gray-500">{{ __('ui.fields.locale') }}</div><div class="mt-1 uppercase">{{ $user->locale }}</div></div>
                                        <div><div class="text-xs font-medium text-gray-500">{{ __('ui.fields.status_id') }}</div><div class="mt-1">{{ $user->is_active ? __('ui.is_active') : __('ui.is_inactive') }}</div></div>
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
                @forelse ($users as $user)
                    @php $roleIds = $user->roleAssignments->pluck('role_id')->all(); @endphp
                    <article wire:key="card-{{ $user->id }}" class="panel p-3" x-data="{ open: false }">
                        <button type="button" class="min-w-0 text-left" wire:click="view('{{ $user->id }}')">
                            <div class="truncate font-medium text-accent">{{ $user->name }}</div>
                            <div class="text-xs text-gray-500">{{ $user->email }}</div>
                        </button>
                        <div class="mt-2 text-xs text-gray-500">{{ $user->is_active ? __('ui.is_active') : __('ui.is_inactive') }}</div>
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                            <button type="button" class="btn btn-sm" x-on:click="open = ! open" x-bind:aria-expanded="open">{{ __('ui.list.details') }}</button>
                            <x-row-actions :id="$user->id" :editable="$manageable($roleIds)" :removable="$manageable($roleIds) && $user->id !== $self" :confirm="__('ui.confirm_retire')" />
                        </div>
                        <div class="mt-3 grid grid-cols-1 gap-2 border-t border-line pt-3 text-sm" x-show="open" x-cloak>
                            <div>{{ __('ui.fields.role_ids') }}: {{ collect($roleIds)->map(fn ($id) => $roles[$id]->name ?? '—')->implode(', ') ?: '—' }}</div>
                            <div class="uppercase">{{ __('ui.fields.locale') }}: {{ $user->locale }}</div>
                        </div>
                    </article>
                @empty
                    <div class="panel py-10 text-center text-slate-500">{{ __('ui.empty') }}</div>
                @endforelse
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 px-1 py-2 text-xs text-gray-500">
            <span>{{ trans_choice('ui.results', $users->total()) }}</span>
            @if ($users->lastPage() > 1)
                <div class="flex items-center gap-2">
                    <button type="button" class="btn btn-sm" wire:click="goTo({{ $page - 1 }})" @disabled($page <= 1)>{{ __('ui.previous') }}</button>
                    {{ __('ui.page_of', ['page' => $page, 'last' => $users->lastPage()]) }}
                    <button type="button" class="btn btn-sm" wire:click="goTo({{ $page + 1 }})" @disabled($page >= $users->lastPage())>{{ __('ui.next') }}</button>
                </div>
            @endif
        </div>

        @if ($open)
            <x-modal :title="$editing ? ($viewing ? __('ui.users.view') : __('ui.users.edit')) : __('ui.users.new')" width="max-w-lg">
                <form id="user-form" wire:submit="save" class="space-y-3">
                    <x-errors :except="['form.name', 'form.email', 'form.locale', 'form.is_active', 'form.role_ids', 'form.password']" />
                    <fieldset class="space-y-3" @disabled($viewing)>
                    <x-field name="name" required />
                    <x-field name="email" type="email" required />
                    <x-field name="locale" :options="['es' => 'Español', 'en' => 'English']" :empty="false" />
                    <fieldset>
                        <legend class="label">{{ __('ui.fields.role_ids') }} *</legend>
                        <div class="flex flex-wrap gap-3 rounded-md border border-line p-2.5">
                            @foreach ($roles as $role)
                                @continue(! $manageable([$role->id]) || (! $role->is_active && ! in_array($role->id, $form['role_ids'], true)))
                                <label class="inline-flex items-center gap-1.5"><input type="checkbox" value="{{ $role->id }}" wire:model="form.role_ids" class="size-4 accent-accent">{{ $role->name }}</label>
                            @endforeach
                        </div>
                        @error('form.role_ids') <p class="error">{{ $message }}</p> @enderror
                        @error('form.role_ids.*') <p class="error">{{ $message }}</p> @enderror
                    </fieldset>
                    @unless ($viewing)
                    <div>
                        <x-field name="password" type="password" :required="! $editing" autocomplete="new-password" />
                        <p class="mt-1 text-xs text-slate-500">{{ $editing ? __('ui.account.keep_password') : __('ui.account.password_hint') }}</p>
                    </div>
                    @endunless
                    <x-field name="is_active" type="checkbox" />
                    </fieldset>
                </form>
                <x-slot:footer>
                    <x-form-actions form-id="user-form" :editing="$editing" :editable="$editing === null || $manageable($form['role_ids'] ?? [])" :removable="$editing !== $self" :viewing="$viewing" :confirm="__('ui.confirm_retire')" />
                </x-slot:footer>
            </x-modal>
        @endif
    </div>
</div>
