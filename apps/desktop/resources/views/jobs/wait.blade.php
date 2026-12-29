<x-layouts.app :title="__('ui.transfer.working')">
    <div class="page">
        <div class="panel mx-auto max-w-lg space-y-3 p-6">
            <h1 class="text-lg font-semibold">{{ __('ui.transfer.job.'.$job->type) }}</h1>
            <p class="text-sm text-gray-600">{{ __('ui.transfer.working') }}</p>
            <a href="{{ url()->previous() }}" class="btn">{{ __('ui.close') }}</a>
        </div>
    </div>
</x-layouts.app>
