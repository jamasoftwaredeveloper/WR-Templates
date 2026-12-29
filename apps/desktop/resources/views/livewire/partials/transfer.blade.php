@php
    $sheet = $sheet ?? $this->templateSheet();
    $openTemplate = \App\Support\Templates::current($sheet);
@endphp
@if ($this->canExportSheet())
    <button type="button" class="btn" wire:click="downloadTemplate"><x-icon name="download" />{{ __('ui.transfer.template') }}</button>
    @if ($openTemplate)
        <button type="button" class="btn" wire:click="exportYear"><x-icon name="download" />{{ __('ui.transfer.export') }}</button>
    @endif
@endif
@if ($openTemplate && $this->canImportSheet())
    <button type="button" class="btn" wire:click="openImport"><x-icon name="upload" />{{ __('ui.transfer.import') }}</button>
@endif

@if ($importOpen)
    <x-modal :title="__('ui.transfer.import_title', ['sheet' => \App\Support\Navigation::label($sheet)])" width="max-w-lg">
        <form wire:submit="importYear" class="space-y-4" @if ($importJobId) wire:poll.1s="syncImportJob" @endif>
            <p class="text-sm text-gray-600">{{ __('ui.transfer.import_hint') }}</p>
            <label class="block">
                <span class="label">{{ __('ui.transfer.file') }}</span>
                <input type="file" wire:model="importFile" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="input" @disabled($importJobId)>
                @error('importFile') <p class="error">{{ $message }}</p> @enderror
            </label>
            <div wire:loading wire:target="importFile" class="text-xs text-gray-500">{{ __('ui.transfer.uploading') }}</div>
            @if ($importJobId)
                <p class="text-sm text-gray-600">{{ __('ui.transfer.working') }}</p>
            @endif
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" wire:model="replaceYear" class="mt-1" @disabled($importJobId)>
                <span>{{ __('ui.transfer.replace') }}</span>
            </label>
            @if ($importResult)
                <div class="rounded-lg border border-line bg-gray-50 p-3 text-sm">
                    <p>{{ __('ui.transfer.result', ['created' => $importResult['created'], 'skipped' => $importResult['skipped']]) }}</p>
                    @if ($importResult['errors'])
                        <ul class="mt-2 max-h-40 space-y-1 overflow-y-auto text-xs text-red-700">
                            @foreach ($importResult['errors'] as $error)
                                <li>{{ __('ui.transfer.row_error', ['row' => $error['row'], 'message' => $error['message']]) }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" class="btn" wire:click="closeImport">{{ __('ui.close') }}</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="importYear,importFile" @disabled($importJobId)>{{ __('ui.transfer.import') }}</button>
            </div>
        </form>
    </x-modal>
@endif
