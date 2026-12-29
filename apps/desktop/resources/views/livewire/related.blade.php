@use('App\Support\Format')
@use('App\Support\Options')
@use('Wr\Core\Sync\Entity')
@use('Wr\Core\Sync\Operation')
@php
    $editable = ! $readonly && $this->canWrite($entity);
    $removable = ! $readonly && $this->canWrite($entity, Operation::Delete);
    $writable = $editable && ! $viewing;
    $formId = 'related-'.$entity->value;
@endphp
<section class="space-y-3">
    <div class="flex items-center justify-between">
        <h3 class="panel-title">{{ __('ui.entities.'.$entity->value) }} <span class="font-normal text-slate-400">({{ $records->count() }})</span></h3>
        @if ($editable && $canAdd && ! $open)
            <button type="button" class="btn btn-sm" wire:click="create"><x-icon name="plus" class="size-3.5!" />{{ __('ui.add') }}</button>
        @endif
    </div>

    @if ($open)
        <form id="{{ $formId }}" wire:submit="save" class="space-y-3 rounded-md border border-line bg-slate-50 p-3">
            <x-fields :schema="$schema" :values="$form" :original="$original" :editing="(bool) $editing" :disabled="! $writable" />
            <div class="flex items-center justify-between">
                <x-form-actions :form-id="$formId" :editing="$editing" :editable="$editable" :removable="$removable" :viewing="$viewing" />
            </div>
        </form>
    @else
        <x-errors />
    @endif

    @if ($records->isEmpty())
        <p class="text-slate-400">{{ __('ui.empty') }}</p>
    @else
        <ul class="divide-y divide-line rounded-md border border-line">
            @foreach ($records as $record)
                <li wire:key="{{ $record->id }}" class="flex items-start justify-between gap-3 px-3 py-2">
                    <div class="min-w-0">
                        @switch($entity)
                            @case(Entity::Payments)
                                <div class="font-medium tabular-nums">{{ Format::money($record->amount) }}</div>
                                <div class="text-xs text-slate-500">{{ collect([Format::date($record->paid_at), $record->paymentMethod?->name, $record->receipt_number ? '#'.$record->receipt_number : null])->filter()->implode(' · ') }}</div>
                                @break
                            @case(Entity::Costs)
                                <div class="font-medium tabular-nums">{{ Format::money($record->amount) }} <span class="font-normal text-slate-500">{{ $record->type->label() }}</span></div>
                                <div class="text-xs text-slate-500">{{ collect([$record->incurred_on ? Format::date($record->incurred_on) : null, $record->description, $record->project ? Options::projectLabel($record->project) : null])->filter()->implode(' · ') }}</div>
                                @break
                            @case(Entity::ExemptionCertificates)
                                <x-status :status="$record->status" /> <span class="ml-1">{{ $record->reference }}</span>
                                <div class="mt-1 text-xs text-slate-500">{{ __('ui.fields.requested_on') }}: {{ Format::date($record->requested_on) }} · {{ __('ui.fields.received_on') }}: {{ Format::date($record->received_on) }}</div>
                                @break
                            @case(Entity::FollowUps)
                                <div class="whitespace-pre-line">{{ $record->note }}</div>
                                <div class="mt-0.5 text-xs text-slate-500">
                                    {{ Format::date($record->followed_up_on) }}@if($record->user) · {{ $record->user->name }}@endif
                                    @if ($record->next_follow_up_on) · {{ __('ui.fields.next_follow_up_on') }}: <strong class="font-medium">{{ Format::date($record->next_follow_up_on) }}</strong>@endif
                                </div>
                                @break
                            @default
                                {{ $record->alias }}
                        @endswitch
                    </div>
                    <x-row-actions :id="$record->id" :editable="$editable" :removable="$removable" />
                </li>
            @endforeach
        </ul>
    @endif
</section>
