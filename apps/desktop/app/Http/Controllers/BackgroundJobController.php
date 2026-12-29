<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\BackgroundJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackgroundJobController extends Controller
{
    public function show(Request $request, BackgroundJob $job): JsonResponse
    {
        $this->authorizeJob($request, $job);

        return response()->json([
            'id' => $job->id,
            'type' => $job->type,
            'status' => $job->status,
            'error' => $job->error,
            'result' => $job->result,
            'download' => $job->status === BackgroundJob::COMPLETED && $job->isDownload()
                ? route('jobs.download', $job)
                : null,
        ]);
    }

    public function download(Request $request, BackgroundJob $job): BinaryFileResponse
    {
        $this->authorizeJob($request, $job);
        abort_unless($job->status === BackgroundJob::COMPLETED && $job->isDownload(), 404);
        abort_unless(is_string($job->file_path) && is_file($job->file_path), 404);

        $job->update(['downloaded_at' => now()]);

        return response()->download($job->file_path, $job->download_name ?: basename($job->file_path));
    }

    private function authorizeJob(Request $request, BackgroundJob $job): void
    {
        abort_unless($request->user()?->id === $job->user_id, 403);
    }
}
