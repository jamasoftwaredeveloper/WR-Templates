<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BackgroundJob;
use App\Models\Template;
use App\Models\User;
use App\Support\DashboardReport;
use App\Support\Navigation;
use App\Support\SheetWorkbook;
use App\Support\Templates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Throwable;
use Wr\Core\Validation\CatalogScope;

final class BackgroundRunner
{
    public function __construct(
        private SheetImporter $importer,
        private DashboardReport $report,
    ) {}

    public function run(string $id): void
    {
        $claimed = BackgroundJob::query()
            ->whereKey($id)
            ->where('status', BackgroundJob::QUEUED)
            ->update([
                'status' => BackgroundJob::RUNNING,
                'started_at' => now(),
                'updated_at' => now(),
            ]);

        if ($claimed !== 1) {
            return;
        }

        $job = BackgroundJob::query()->findOrFail($id);
        $alreadyAuthenticated = Auth::check();

        try {
            $user = User::query()->find($job->user_id);
            abort_unless($user instanceof User && $user->is_active, 403);

            if (! $alreadyAuthenticated) {
                Auth::onceUsingId($user->id);
            }

            app()->setLocale((string) ($job->payload['locale'] ?? $user->locale ?? 'es'));

            match ($job->type) {
                'template' => $this->template($job),
                'export' => $this->export($job),
                'import' => $this->import($job),
                'report_excel' => $this->report($job, 'xlsx'),
                'report_pdf' => $this->report($job, 'pdf'),
                default => throw new \RuntimeException(__('ui.transfer.failed')),
            };

            $job->refresh();
            $job->update([
                'status' => BackgroundJob::COMPLETED,
                'finished_at' => now(),
                'error' => null,
            ]);
        } catch (ValidationException $exception) {
            $this->fail($job, collect($exception->errors())->flatten()->first() ?: __('ui.transfer.failed'));
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($job, __('ui.transfer.failed'));
        } finally {
            CatalogScope::clear();

            if (! $alreadyAuthenticated) {
                Auth::forgetGuards();
            }
        }
    }

    private function template(BackgroundJob $job): void
    {
        $sheet = (string) ($job->payload['sheet'] ?? '');
        abort_unless(in_array($sheet, Templates::SHEETS, true), 404);
        $template = $this->templateFor($job, $sheet);
        $source = SheetWorkbook::templatePath($sheet, $template);
        $this->storeFile($job, $source, SheetWorkbook::downloadName($sheet, $template, true));
    }

    private function export(BackgroundJob $job): void
    {
        $sheet = (string) ($job->payload['sheet'] ?? '');
        abort_unless(in_array($sheet, Templates::SHEETS, true), 404);
        $template = $this->templateFor($job, $sheet);
        $source = SheetWorkbook::exportPath($sheet, $template);
        $this->storeFile($job, $source, SheetWorkbook::downloadName($sheet, $template));
    }

    private function import(BackgroundJob $job): void
    {
        $sheet = (string) ($job->payload['sheet'] ?? '');
        $path = $job->directory().DIRECTORY_SEPARATOR.'source.xlsx';
        abort_unless(is_file($path), 404);
        $this->templateFor($job, $sheet);
        $result = $this->importer->import($sheet, $path, (bool) ($job->payload['replace'] ?? false));
        $job->update(['result' => $result]);
        @unlink($path);
    }

    private function report(BackgroundJob $job, string $extension): void
    {
        $query = is_array($job->payload['query'] ?? null) ? $job->payload['query'] : [];
        $payload = $this->report->payload(Request::create('/dashboard', 'GET', $query));

        if ($extension === 'pdf') {
            $path = $job->directory().DIRECTORY_SEPARATOR.'report.pdf';
            file_put_contents($path, $this->report->pdf($payload));
        } else {
            $path = $this->report->excelPath($payload);
        }

        $this->storeFile($job, $path, $this->report->downloadName($payload, $extension));
    }

    private function templateFor(BackgroundJob $job, string $sheet): Template
    {
        $template = Template::query()->where('sheet', $sheet)->find($job->payload['template_id'] ?? null);

        if ($template === null && $job->type === 'template') {
            $template = new Template([
                'sheet' => $sheet,
                'year' => (int) now()->year,
                'label' => Navigation::label($sheet).' '.now()->year,
            ]);
            Templates::bind($sheet);

            return $template;
        }

        abort_if($template === null, 404);
        Templates::activate($template);

        return $template;
    }

    private function storeFile(BackgroundJob $job, string $source, string $name): void
    {
        File::ensureDirectoryExists($job->directory());
        $target = $job->directory().DIRECTORY_SEPARATOR.$name;

        if ($source !== $target) {
            File::copy($source, $target);
            @unlink($source);
        }

        $job->update([
            'file_path' => $target,
            'download_name' => $name,
        ]);
    }

    private function fail(BackgroundJob $job, string $message): void
    {
        $job->update([
            'status' => BackgroundJob::FAILED,
            'error' => $message,
            'finished_at' => now(),
        ]);
    }
}
