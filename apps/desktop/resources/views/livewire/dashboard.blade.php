@use('App\Support\Format')
@php
    $cards = [
        [__('ui.dashboard.billed'), $data['billed'], __('ui.dashboard.tax_hint', ['amount' => Format::money($data['tax'])])],
        [__('ui.dashboard.collected'), $data['collected'], __('ui.dashboard.collected_hint')],
        [__('ui.dashboard.pending'), $data['pending'], trans_choice('ui.dashboard.pending_count', $data['pendingCount'])],
        [__('ui.profit'), $data['profit'], __('ui.dashboard.costs_hint', ['amount' => Format::money($data['costs'])])],
    ];
@endphp
<div>
    <x-header :title="\App\Support\Navigation::label('dashboard')" :subtitle="__('ui.dashboard.subtitle', ['year' => $data['year']])">
        <select wire:model.live="year" class="input w-full sm:w-auto sm:max-w-52" aria-label="{{ __('ui.templates.year') }}">
            @foreach (($data['years'] ?: [(string) $data['year'] => (string) $data['year']]) as $value => $text)
                <option value="{{ $value }}">{{ $text }}</option>
            @endforeach
        </select>
        @if ($canExport)
            <button type="button" class="btn" wire:click="downloadExcel"><x-icon name="download" />{{ __('ui.dashboard.report_excel') }}</button>
            <button type="button" class="btn" wire:click="downloadPdf"><x-icon name="download" />{{ __('ui.dashboard.report_pdf') }}</button>
        @endif
    </x-header>
    <div class="space-y-5 p-4 sm:p-6">
        <div class="panel space-y-3 p-3">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="panel-title">{{ __('ui.list.filters') }}</h2>
                @if ($filtersActive)
                    <button type="button" class="btn btn-ghost" wire:click="clearFilters">{{ __('ui.clear') }}</button>
                @endif
            </div>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-5">
                <x-filter model="sheet" :label="__('ui.dashboard.sheet')" :options="$sheetOptions" :active="$sheet !== ''" class="sm:w-full sm:max-w-none" />
                <x-filter model="building" :label="__('ui.fields.building_id')" :options="$buildingOptions" :active="$building !== ''" class="sm:w-full sm:max-w-none" />
                <x-filter model="status" :label="__('ui.fields.payment_status_id')" :options="$statusOptions" :active="$status !== ''" class="sm:w-full sm:max-w-none" />
                <x-filter model="month" :label="__('ui.dashboard.month')" :options="$monthOptions" :active="$month !== ''" class="sm:w-full sm:max-w-none" />
                <x-filter model="collection" :label="__('ui.dashboard.collection')" :options="$collectionOptions" :active="$collection !== ''" class="sm:w-full sm:max-w-none" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($cards as [$label, $amount, $hint])
                <div class="panel p-4">
                    <div class="text-xs font-medium text-slate-500">{{ $label }}</div>
                    <div @class(['mt-1 text-2xl font-semibold tabular-nums', 'text-red-700' => $amount < 0])>{{ Format::money($amount) }}</div>
                    <div class="mt-0.5 text-xs text-slate-500">{{ $hint }}</div>
                </div>
            @endforeach
        </div>

        <section class="panel p-4">
            <div class="mb-3 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 class="panel-title">{{ __('ui.dashboard.monthly') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('ui.dashboard.monthly_hint') }}</p>
                </div>
            </div>
            @if ($data['peak'] <= 1 && $data['billed'] === 0 && $data['profit'] === 0)
                <p class="mb-2 text-xs text-slate-500">{{ __('ui.dashboard.chart_empty') }}</p>
            @endif
            <x-chart-monthly :months="$data['monthly']" :peak="$data['peak']" :selected="$month" />
        </section>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            @foreach ($data['sheets'] as $item)
                <section class="panel p-4">
                    <h2 class="panel-title">{{ $item['label'] }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ trans_choice('ui.dashboard.records', $item['count']) }}</p>
                    <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                        <div><dt class="text-xs text-slate-500">{{ __('ui.dashboard.billed') }}</dt><dd class="font-medium tabular-nums">{{ Format::money($item['billed']) }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('ui.dashboard.collected') }}</dt><dd class="font-medium tabular-nums">{{ Format::money($item['collected']) }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('ui.dashboard.pending') }}</dt><dd class="font-medium tabular-nums">{{ Format::money($item['pending']) }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('ui.profit') }}</dt><dd @class(['font-medium tabular-nums', 'text-red-700' => $item['profit'] < 0])>{{ Format::money($item['profit']) }}</dd></div>
                    </dl>
                </section>
            @endforeach
        </div>

        <div class="grid grid-cols-1 gap-5 xl:grid-cols-5">
            <section class="panel overflow-x-auto xl:col-span-3">
                <h2 class="panel-title px-4 py-3">{{ __('ui.dashboard.receivables') }} <span class="font-normal text-slate-400">({{ $data['pendingCount'] }})</span></h2>
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('ui.dashboard.record') }}</th>
                            <th>{{ __('ui.dashboard.sheet') }}</th>
                            <th class="text-right!">{{ __('ui.fields.total') }}</th>
                            <th class="text-right!">{{ __('ui.delay') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data['receivables'] as $row)
                            <tr wire:key="r-{{ $row['id'] }}">
                                <td><a class="link" wire:navigate href="{{ $row['url'] }}">{{ $row['label'] }}</a></td>
                                <td>{{ \App\Support\Navigation::label($row['sheet']) }}</td>
                                <td class="num">{{ Format::money($row['total']) }}</td>
                                <td class="num">{{ $row['delay'] > 0 ? __('ui.days', ['count' => $row['delay']]) : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-8 text-center text-slate-500">{{ __('ui.dashboard.no_receivables') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>

            <section class="panel p-4 xl:col-span-2">
                <h2 class="panel-title mb-3">{{ __('ui.dashboard.aging') }}</h2>
                <div class="space-y-3">
                    @foreach (['current' => ['aging_current', 'bg-accent'], 'late15' => ['aging_15', 'bg-amber-500'], 'late25' => ['aging_25', 'bg-red-600']] as $key => [$label, $color])
                        <div>
                            <div class="flex items-center justify-between text-sm">
                                <span>{{ __('ui.dashboard.'.$label) }}</span>
                                <span class="tabular-nums">{{ Format::money($data['aging'][$key]['amount']) }}</span>
                            </div>
                            <div class="mt-1 h-2.5 overflow-hidden rounded bg-slate-100">
                                <div class="h-full rounded {{ $color }}" style="width: {{ $data['aging'][$key]['amount'] > 0 ? max(6, round($data['aging'][$key]['amount'] / $data['agingPeak'] * 100, 1)) : 0 }}%"></div>
                            </div>
                            <div class="mt-1 text-xs text-slate-500">{{ trans_choice('ui.dashboard.pending_count', $data['aging'][$key]['count']) }}</div>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="panel p-4 xl:col-span-3">
                <h2 class="panel-title mb-3">{{ __('ui.dashboard.by_sheet') }}</h2>
                <div class="space-y-3">
                    @foreach ($data['sheets'] as $item)
                        @php $sheetPeak = max(1, $item['billed'], $item['collected'], $item['pending']); @endphp
                        <div>
                            <div class="mb-1 flex items-center justify-between text-sm">
                                <span>{{ $item['label'] }}</span>
                                <span class="tabular-nums">{{ Format::money($item['billed']) }}</span>
                            </div>
                            <div class="space-y-1">
                                <div class="h-2 overflow-hidden rounded bg-slate-100"><div class="h-full rounded bg-accent/40" style="width: {{ $item['billed'] > 0 ? max(6, round($item['billed'] / $sheetPeak * 100, 1)) : 0 }}%"></div></div>
                                <div class="h-2 overflow-hidden rounded bg-slate-100"><div class="h-full rounded bg-emerald-600" style="width: {{ $item['collected'] > 0 ? max(6, round($item['collected'] / $sheetPeak * 100, 1)) : 0 }}%"></div></div>
                                <div class="h-2 overflow-hidden rounded bg-slate-100"><div class="h-full rounded bg-amber-500" style="width: {{ $item['pending'] > 0 ? max(6, round($item['pending'] / $sheetPeak * 100, 1)) : 0 }}%"></div></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="panel p-4 xl:col-span-2">
                <h2 class="panel-title mb-3">{{ __('ui.alerts') }}</h2>
                <ul class="space-y-2">
                    @forelse ($data['alerts'] as $alert)
                        <li class="flex items-start justify-between gap-2">
                            <span class="text-xs text-slate-600">{{ $alert['label'] }}</span>
                            <a class="link truncate text-xs" wire:navigate href="{{ $alert['row']['url'] }}">{{ $alert['row']['label'] }}</a>
                        </li>
                    @empty
                        <li class="text-slate-500">{{ __('ui.dashboard.no_alerts') }}</li>
                    @endforelse
                </ul>
                <h2 class="panel-title mt-5 mb-3">{{ __('ui.dashboard.upcoming') }}</h2>
                <ul class="space-y-2.5">
                    @forelse ($data['followUps'] as $follow)
                        <li>
                            <div class="text-xs">
                                <span @class(['font-medium', 'text-red-700' => $follow['follow_up'] <= Format::todayString()])>{{ Format::date(\Carbon\CarbonImmutable::parse($follow['follow_up'])) }}</span>
                                · {{ \App\Support\Navigation::label($follow['sheet']) }}
                            </div>
                            <a class="link truncate" wire:navigate href="{{ $follow['url'] }}">{{ $follow['label'] }}</a>
                        </li>
                    @empty
                        <li class="text-slate-500">{{ __('ui.dashboard.no_follow_ups') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</div>
