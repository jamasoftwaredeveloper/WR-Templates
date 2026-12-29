<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\BackgroundJob;
use App\Services\BackgroundJobs;
use App\Support\DashboardQuery;
use App\Support\Navigation;
use App\Support\Options;
use App\Support\SheetDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Livewire\Attributes\Url;
use Wr\Core\Enums\Permission;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Validation\CatalogScope;

class Dashboard extends Page
{
    #[Url]
    public string $year = '';

    #[Url]
    public string $sheet = '';

    #[Url]
    public string $building = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $month = '';

    #[Url]
    public string $collection = '';

    protected function permitted(): ?Permission
    {
        return Permission::DashboardView;
    }

    public function clearFilters(): void
    {
        $this->reset('year', 'sheet', 'building', 'status', 'month', 'collection');
    }

    public function selectMonth(string $month): void
    {
        $this->month = $this->month === $month ? '' : $month;
    }

    public function downloadExcel(): void
    {
        $this->queueReport('report_excel');
    }

    public function downloadPdf(): void
    {
        $this->queueReport('report_pdf');
    }

    private function queueReport(string $type): void
    {
        $user = $this->user();
        abort_unless($this->can(Permission::ExportsRun) && $user, 403);
        $query = DashboardQuery::fromRequest(Request::create('/dashboard', 'GET', array_filter([
            'year' => $this->year,
            'sheet' => $this->sheet,
            'building' => $this->building,
            'status' => $this->status,
            'month' => $this->month,
            'collection' => $this->collection,
        ], fn (string $value): bool => $value !== '')));

        $job = app(BackgroundJobs::class)->queue($user, $type, ['query' => array_filter([
            'year' => $query['year'] !== null ? (string) $query['year'] : '',
            'sheet' => $query['sheet'],
            'building' => $query['filters']['building'],
            'status' => $query['filters']['status'],
            'month' => $query['filters']['month'],
            'collection' => $query['filters']['collection'],
        ], fn (string $value): bool => $value !== '')]);

        if ($job->status === BackgroundJob::COMPLETED && $job->isDownload()) {
            $this->js('window.location.href = '.json_encode(route('jobs.download', $job)));

            return;
        }

        $this->notify(__('ui.transfer.queued'));
    }

    public function render()
    {
        CatalogScope::clear();
        $sheet = in_array($this->sheet, ['projects', 'avalon', 'brookfield'], true) ? $this->sheet : '';
        $year = ctype_digit($this->year) ? (int) $this->year : null;
        $month = preg_match('/^(0?[1-9]|1[0-2])$/', $this->month) === 1 ? str_pad($this->month, 2, '0', STR_PAD_LEFT) : '';
        $collection = in_array($this->collection, ['paid', 'pending', 'overdue'], true) ? $this->collection : '';
        $data = app(SheetDashboard::class)->build($year, $sheet, [
            'building' => $this->building,
            'status' => $this->status,
            'month' => $month,
            'collection' => $collection,
        ]);

        if ($this->year === '') {
            $this->year = (string) $data['year'];
        }

        $this->month = $month;
        $this->collection = $collection;
        $buildingOptions = $data['buildings'];

        if ($this->building !== '' && ! isset($buildingOptions[$this->building])) {
            $buildingOptions += Options::buildings(null, $this->building);
        }

        $months = [];

        for ($item = 1; $item <= 12; $item++) {
            $key = str_pad((string) $item, 2, '0', STR_PAD_LEFT);
            $months[$key] = CarbonImmutable::create((int) $data['year'], $item, 1)
                ->locale(app()->getLocale())
                ->isoFormat('MMMM');
        }

        return view('livewire.dashboard', [
            'data' => $data,
            'sheetOptions' => [
                'projects' => Navigation::label('projects'),
                'avalon' => Navigation::label('avalon'),
                'brookfield' => Navigation::label('brookfield'),
            ],
            'buildingOptions' => $buildingOptions,
            'statusOptions' => Options::statuses(StatusScope::Payment, $this->status ?: null),
            'monthOptions' => $months,
            'collectionOptions' => [
                'paid' => __('ui.dashboard.collected'),
                'pending' => __('ui.dashboard.pending'),
                'overdue' => __('ui.dashboard.overdue'),
            ],
            'filtersActive' => $sheet !== '' || $this->building !== '' || $this->status !== '' || $month !== '' || $collection !== '',
            'canExport' => $this->can(Permission::ExportsRun),
        ])->title(Navigation::label('dashboard'));
    }
}
