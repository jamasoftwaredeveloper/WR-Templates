<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\BackgroundJob;
use App\Models\Template;
use App\Models\User;
use App\Services\BackgroundJobs;
use App\Support\Navigation;
use App\Support\SheetWorkbook;
use App\Support\Templates;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Wr\Core\Enums\Permission;

class SheetTransferController extends Controller
{
    public function template(Request $request, string $sheet, BackgroundJobs $jobs): BinaryFileResponse|RedirectResponse|View
    {
        $this->authorizeSheet($request, $sheet, Permission::ExportsRun);
        $template = Templates::current($sheet);

        if (app()->environment('testing')) {
            $blank = $template ?? new Template([
                'sheet' => $sheet,
                'year' => (int) now()->year,
                'label' => Navigation::label($sheet).' '.now()->year,
            ]);
            $path = SheetWorkbook::templatePath($sheet, $blank);

            return response()->download($path, SheetWorkbook::downloadName($sheet, $blank, true))->deleteFileAfterSend(true);
        }

        return $this->queue($request, $jobs, 'template', [
            'sheet' => $sheet,
            'template_id' => $template?->id,
        ]);
    }

    public function export(Request $request, string $sheet, BackgroundJobs $jobs): BinaryFileResponse|RedirectResponse|View
    {
        $this->authorizeSheet($request, $sheet, Permission::ExportsRun);
        $template = Templates::current($sheet);
        abort_if($template === null, 404);

        if (app()->environment('testing')) {
            Templates::bind($sheet);
            $path = SheetWorkbook::exportPath($sheet, $template);

            return response()->download($path, SheetWorkbook::downloadName($sheet, $template))->deleteFileAfterSend(true);
        }

        return $this->queue($request, $jobs, 'export', [
            'sheet' => $sheet,
            'template_id' => $template->id,
        ]);
    }

    private function authorizeSheet(Request $request, string $sheet, Permission $permission): void
    {
        abort_unless(in_array($sheet, Templates::SHEETS, true), 404);
        abort_unless($request->user()?->hasPermission($permission), 403);
        Templates::bind($sheet);
    }

    /** @param  array<string, mixed>  $payload */
    private function queue(Request $request, BackgroundJobs $jobs, string $type, array $payload): RedirectResponse|View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $job = $jobs->queue($user, $type, $payload);

        if ($job->status === BackgroundJob::COMPLETED) {
            return redirect()->route('jobs.download', $job);
        }

        return view('jobs.wait', ['job' => $job]);
    }
}
