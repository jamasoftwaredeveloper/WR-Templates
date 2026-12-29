<div wire:poll.1s="poll">
    @if ($jobs->isNotEmpty())
        <div class="fixed right-4 bottom-20 z-40 w-[min(22rem,calc(100vw-2rem))] space-y-2">
            @foreach ($jobs as $job)
                <div class="rounded-xl border border-line bg-white p-3 shadow-lg">
                    <p class="text-sm font-medium">{{ __('ui.transfer.job.'.$job->type) }}</p>
                    <p class="mt-1 text-xs text-gray-500">
                        @if ($job->status === 'failed')
                            {{ $job->error ?: __('ui.transfer.failed') }}
                        @elseif ($job->status === 'completed' && $job->isDownload())
                            <a href="{{ route('jobs.download', $job) }}" class="text-accent underline">{{ __('ui.transfer.download_ready') }}</a>
                        @else
                            {{ __('ui.transfer.working') }}
                        @endif
                    </p>
                </div>
            @endforeach
        </div>
    @endif
</div>
