<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BackgroundJob;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

final class BackgroundJobs
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function queue(User $user, string $type, array $payload = []): BackgroundJob
    {
        $job = BackgroundJob::query()->create([
            'user_id' => $user->id,
            'type' => $type,
            'status' => BackgroundJob::QUEUED,
            'payload' => $payload + ['locale' => app()->getLocale()],
        ]);

        File::ensureDirectoryExists($job->directory());
        $this->launch($job);

        return $job->refresh();
    }

    public function queueImport(User $user, string $sheet, string $templateId, UploadedFile $file, bool $replace): BackgroundJob
    {
        $job = BackgroundJob::query()->create([
            'user_id' => $user->id,
            'type' => 'import',
            'status' => BackgroundJob::QUEUED,
            'payload' => [
                'sheet' => $sheet,
                'template_id' => $templateId,
                'replace' => $replace,
                'locale' => app()->getLocale(),
            ],
        ]);

        File::ensureDirectoryExists($job->directory());
        $source = $file->getRealPath();

        if (! is_string($source) || ! is_file($source) || ! copy($source, $job->directory().DIRECTORY_SEPARATOR.'source.xlsx')) {
            $job->update([
                'status' => BackgroundJob::FAILED,
                'error' => __('ui.transfer.unreadable'),
                'finished_at' => now(),
            ]);

            return $job->refresh();
        }

        $this->launch($job);

        return $job->refresh();
    }

    public function launch(BackgroundJob $job): void
    {
        if (app()->runningUnitTests() || app()->environment('testing')) {
            app(BackgroundRunner::class)->run($job->id);

            return;
        }

        $php = (new PhpExecutableFinder)->find(false) ?: PHP_BINARY;
        $artisan = base_path('artisan');

        if (PHP_OS_FAMILY === 'Windows') {
            $command = 'cmd /C start /B "" '.escapeshellarg($php).' '.escapeshellarg($artisan).' background:run '.escapeshellarg($job->id);
            $handle = popen($command, 'r');

            if ($handle !== false) {
                pclose($handle);

                return;
            }
        }

        $process = new Process([$php, $artisan, 'background:run', $job->id], base_path());
        $process->setTimeout(null);
        $process->disableOutput();
        $process->start();
    }
}
