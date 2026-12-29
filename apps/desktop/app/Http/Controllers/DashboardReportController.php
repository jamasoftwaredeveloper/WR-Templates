<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\BackgroundJob;
use App\Models\User;
use App\Services\BackgroundJobs;
use App\Support\DashboardQuery;
use App\Support\DashboardReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Wr\Core\Enums\Permission;

class DashboardReportController extends Controller
{
    public function excel(Request $request, DashboardReport $report, BackgroundJobs $jobs): BinaryFileResponse|RedirectResponse|View
    {
        $this->authorizeReport($request);

        if (app()->environment('testing')) {
            $payload = $report->payload($request);
            $path = $report->excelPath($payload);

            return response()->download($path, $report->downloadName($payload, 'xlsx'))->deleteFileAfterSend(true);
        }

        return $this->queue($request, $jobs, 'report_excel');
    }

    public function pdf(Request $request, DashboardReport $report, BackgroundJobs $jobs): BinaryFileResponse|RedirectResponse|View
    {
        $this->authorizeReport($request);

        if (app()->environment('testing')) {
            $payload = $report->payload($request);
            $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wr-dashboard-'.bin2hex(random_bytes(8)).'.pdf';
            file_put_contents($path, $report->pdf($payload));

            return response()->download($path, $report->downloadName($payload, 'pdf'))->deleteFileAfterSend(true);
        }

        return $this->queue($request, $jobs, 'report_pdf');
    }

    private function authorizeReport(Request $request): void
    {
        abort_unless($request->user()?->hasPermission(Permission::DashboardView), 403);
        abort_unless($request->user()?->hasPermission(Permission::ExportsRun), 403);
    }

    private function queue(Request $request, BackgroundJobs $jobs, string $type): RedirectResponse|View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $query = DashboardQuery::fromRequest($request);
        $job = $jobs->queue($user, $type, ['query' => array_filter([
            'year' => $query['year'] !== null ? (string) $query['year'] : '',
            'sheet' => $query['sheet'],
            'building' => $query['filters']['building'],
            'status' => $query['filters']['status'],
            'month' => $query['filters']['month'],
            'collection' => $query['filters']['collection'],
        ], fn (string $value): bool => $value !== '')]);

        if ($job->status === BackgroundJob::COMPLETED) {
            return redirect()->route('jobs.download', $job);
        }

        return view('jobs.wait', ['job' => $job]);
    }
}
