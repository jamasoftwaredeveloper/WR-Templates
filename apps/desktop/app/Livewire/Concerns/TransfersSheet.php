<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Models\BackgroundJob;
use App\Services\BackgroundJobs;
use App\Support\Templates;
use Livewire\Attributes\On;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Wr\Core\Enums\Permission;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Operation;

trait TransfersSheet
{
    use WithFileUploads;

    public bool $importOpen = false;

    public bool $replaceYear = false;

    public mixed $importFile = null;

    public ?string $importJobId = null;

    /** @var array{created: int, skipped: int, errors: list<array{row: int, message: string}>}|null */
    public ?array $importResult = null;

    public function openImport(): void
    {
        abort_unless($this->canImportSheet(), 403);
        $this->reset('importFile', 'replaceYear', 'importResult', 'importJobId');
        $this->resetErrorBag();
        $this->importOpen = true;
    }

    public function closeImport(): void
    {
        $this->importOpen = false;
        $this->reset('importFile', 'replaceYear');
    }

    public function downloadTemplate(): void
    {
        abort_unless($this->canExportSheet(), 403);
        $template = Templates::current($this->templateSheet());
        $this->queueDownload('template', $this->templateSheet(), $template?->id);
    }

    public function exportYear(): void
    {
        abort_unless($this->canExportSheet() && Templates::current($this->templateSheet()), 403);
        $this->queueDownload('export', $this->templateSheet(), Templates::current($this->templateSheet())?->id);
    }

    public function importYear(): void
    {
        abort_unless($this->canImportSheet() && Templates::current($this->templateSheet()), 403);

        $this->validate([
            'importFile' => ['required', 'file', 'max:20480'],
        ]);

        $file = $this->importFile;

        if (! $file instanceof TemporaryUploadedFile || strtolower($file->getClientOriginalExtension()) !== 'xlsx') {
            $this->addError('importFile', __('ui.transfer.xlsx_only'));

            return;
        }

        $user = $this->user();
        abort_unless($user, 403);
        $job = app(BackgroundJobs::class)->queueImport(
            $user,
            $this->templateSheet(),
            (string) Templates::current($this->templateSheet())?->id,
            $file,
            $this->replaceYear,
        );

        $this->importJobId = $job->id;
        $this->reset('importFile');
        $this->syncImportJob();

        if ($this->importJobId !== null) {
            $this->notify(__('ui.transfer.queued'));
        }
    }

    public function syncImportJob(): void
    {
        if ($this->importJobId === null) {
            return;
        }

        $job = BackgroundJob::query()
            ->where('user_id', $this->user()?->id)
            ->find($this->importJobId);

        if ($job === null) {
            $this->importJobId = null;

            return;
        }

        if ($job->status === BackgroundJob::FAILED) {
            $this->addError('importFile', $job->error ?: __('ui.transfer.failed'));
            $this->importJobId = null;

            return;
        }

        if ($job->status !== BackgroundJob::COMPLETED) {
            return;
        }

        $this->importResult = is_array($job->result) ? $job->result : ['created' => 0, 'skipped' => 0, 'errors' => []];
        $this->importJobId = null;
        $this->notify(__('ui.transfer.imported', ['count' => $this->importResult['created']]));
    }

    #[On('background-import-finished')]
    public function refreshAfterImport(): void
    {
        $this->syncImportJob();
    }

    public function canExportSheet(): bool
    {
        return $this->can(Permission::ExportsRun);
    }

    public function canImportSheet(): bool
    {
        $entity = $this->templateSheet() === 'projects' ? Entity::Projects : Entity::SheetRows;

        return $this->canWrite($entity, Operation::Create);
    }

    private function queueDownload(string $type, string $sheet, ?string $templateId): void
    {
        $user = $this->user();
        abort_unless($user, 403);
        $job = app(BackgroundJobs::class)->queue($user, $type, [
            'sheet' => $sheet,
            'template_id' => $templateId,
        ]);

        if ($job->status === BackgroundJob::COMPLETED && $job->isDownload()) {
            $this->js('window.location.href = '.json_encode(route('jobs.download', $job)));

            return;
        }

        $this->notify(__('ui.transfer.queued'));
    }
}
