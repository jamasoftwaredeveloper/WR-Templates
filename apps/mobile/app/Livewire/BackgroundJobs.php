<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\BackgroundJob;
use Livewire\Component;

class BackgroundJobs extends Component
{
    /** @var list<string> */
    public array $seen = [];

    public function mount(): void
    {
        $this->seen = BackgroundJob::query()
            ->where('user_id', auth()->id())
            ->whereNotNull('downloaded_at')
            ->pluck('id')
            ->all();
    }

    public function poll(): void
    {
        $ready = BackgroundJob::query()
            ->where('user_id', auth()->id())
            ->where('status', BackgroundJob::COMPLETED)
            ->whereNull('downloaded_at')
            ->whereIn('type', ['template', 'export', 'report_excel', 'report_pdf'])
            ->latest()
            ->first();

        if ($ready && ! in_array($ready->id, $this->seen, true)) {
            $this->seen[] = $ready->id;
            $this->js('window.location.href = '.json_encode(route('jobs.download', $ready)));
        }

        $imports = BackgroundJob::query()
            ->where('user_id', auth()->id())
            ->where('type', 'import')
            ->whereIn('status', [BackgroundJob::COMPLETED, BackgroundJob::FAILED])
            ->where('finished_at', '>=', now()->subMinutes(2))
            ->latest()
            ->get();

        foreach ($imports as $job) {
            if (in_array($job->id, $this->seen, true)) {
                continue;
            }

            $this->seen[] = $job->id;

            if ($job->status === BackgroundJob::COMPLETED) {
                $count = (int) ($job->result['created'] ?? 0);
                $this->dispatch('notify', message: __('ui.transfer.imported', ['count' => $count]));
                $this->dispatch('background-import-finished');
            } else {
                $this->dispatch('notify', message: $job->error ?: __('ui.transfer.failed'));
            }
        }
    }

    public function render()
    {
        $jobs = BackgroundJob::query()
            ->where('user_id', auth()->id())
            ->where(function ($query): void {
                $query->whereIn('status', [BackgroundJob::QUEUED, BackgroundJob::RUNNING])
                    ->orWhere(function ($inner): void {
                        $inner->where('status', BackgroundJob::FAILED)
                            ->where('finished_at', '>=', now()->subMinutes(5));
                    })
                    ->orWhere(function ($inner): void {
                        $inner->where('status', BackgroundJob::COMPLETED)
                            ->whereNull('downloaded_at')
                            ->whereIn('type', ['template', 'export', 'report_excel', 'report_pdf']);
                    });
            })
            ->latest()
            ->limit(5)
            ->get();

        return view('livewire.background-jobs', ['jobs' => $jobs]);
    }
}
