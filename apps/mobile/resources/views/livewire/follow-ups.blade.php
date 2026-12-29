@use('App\Support\Format')
@use('App\Support\Options')
<div>
    <x-header :title="\App\Support\Navigation::label('follow-ups')" />
    <div class="page">
        <div class="flex flex-wrap gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" class="input w-full sm:max-w-64" placeholder="{{ __('ui.search') }}" aria-label="{{ __('ui.search') }}">
            <select wire:model.live="view" class="input w-full sm:w-auto" aria-label="{{ \App\Support\Navigation::label('follow-ups') }}">
                <option value="due">{{ __('ui.follow_ups.due') }}</option>
                <option value="history">{{ __('ui.follow_ups.history') }}</option>
            </select>
        </div>
        <div class="panel overflow-x-auto">
            <table class="table">
                <thead><tr>
                    <th>{{ __('ui.fields.next_follow_up_on') }}</th><th>{{ __('ui.fields.followed_up_on') }}</th><th>{{ __('ui.follow_ups.target') }}</th>
                    <th>{{ __('ui.fields.note') }}</th><th>{{ __('ui.by') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($records as $row)
                        <tr wire:key="{{ $row->id }}">
                            <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $row->next_follow_up_on && $row->next_follow_up_on->format('Y-m-d') <= $today])>{{ Format::date($row->next_follow_up_on) }}</td>
                            <td class="whitespace-nowrap">{{ Format::date($row->followed_up_on) }}</td>
                            <td>
                                @if ($row->invoice)
                                    <a class="link" wire:navigate href="{{ route('invoices.edit', $row->invoice_id) }}">{{ __('ui.fields.invoice_id') }} {{ $row->invoice->number ?? __('ui.invoices.without_number') }}</a>
                                    <div class="text-xs text-slate-500">{{ $row->invoice->company?->name }}</div>
                                @elseif ($row->project)
                                    <a class="link" wire:navigate href="{{ route('projects', ['open' => $row->project_id]) }}">{{ Options::projectLabel($row->project) }}</a>
                                    <div class="text-xs text-slate-500">{{ $row->project->company?->name }}</div>
                                @endif
                            </td>
                            <td class="max-w-md whitespace-pre-line">{{ $row->note }}</td>
                            <td class="whitespace-nowrap">{{ $row->user?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-slate-500">{{ __('ui.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pager :records="$records" />
    </div>
</div>
