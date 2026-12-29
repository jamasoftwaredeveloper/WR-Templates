<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Wr\Core\Models\Status;

final class DashboardReport
{
    public function __construct(private SheetDashboard $dashboard) {}

    /**
     * @return array{
     *     data: array<string, mixed>,
     *     query: array{year: ?int, sheet: string, filters: array{building: string, status: string, month: string, collection: string}},
     *     filters: list<array{label: string, value: string}>,
     *     generated: string,
     *     title: string,
     *     charts: array<string, ?string>
     * }
     */
    public function payload(Request $request): array
    {
        $query = DashboardQuery::fromRequest($request);
        $data = $this->dashboard->build($query['year'], $query['sheet'], $query['filters'], true);

        return [
            'data' => $data,
            'query' => $query,
            'filters' => $this->filterLabels($data, $query),
            'generated' => Format::date(Format::today()),
            'title' => __('ui.dashboard.report_title', ['year' => $data['year']]),
            'charts' => [
                'monthly' => ReportChart::monthly($data['monthly']),
                'sheets' => ReportChart::sheets($data['sheets']),
                'aging' => ReportChart::aging($data['aging']),
                'collection' => ReportChart::collection($data),
            ],
        ];
    }

    /** @param  array{data: array<string, mixed>, filters: list<array{label: string, value: string}>, generated: string, title: string}  $payload */
    public function excelPath(array $payload): string
    {
        $path = $this->tempPath('xlsx');
        Xlsx::write($path, $this->sheets($payload));

        return $path;
    }

    /** @param  array{data: array<string, mixed>, filters: list<array{label: string, value: string}>, generated: string, title: string, charts: array<string, ?string>}  $payload */
    public function pdf(array $payload): string
    {
        $options = new Options([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'defaultFont' => 'DejaVu Sans',
            'chroot' => public_path(),
        ]);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('reports.dashboard', $payload + ['logo' => $this->logo()])->render());
        $dompdf->setPaper('letter', 'landscape');
        $dompdf->render();

        return $dompdf->output();
    }

    /** @param  array{data: array<string, mixed>}  $payload */
    public function downloadName(array $payload, string $extension): string
    {
        return 'indicadores-'.$payload['data']['year'].'.'.$extension;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{year: ?int, sheet: string, filters: array{building: string, status: string, month: string, collection: string}}  $query
     * @return list<array{label: string, value: string}>
     */
    private function filterLabels(array $data, array $query): array
    {
        $filters = $query['filters'];
        $month = $filters['month'];
        $status = $filters['status'] === '' ? '' : (string) (Status::query()->find($filters['status'])?->name ?? $filters['status']);

        return [
            ['label' => __('ui.templates.year'), 'value' => (string) $data['year']],
            ['label' => __('ui.dashboard.sheet'), 'value' => $query['sheet'] === '' ? __('ui.all') : Navigation::label($query['sheet'])],
            ['label' => __('ui.fields.building_id'), 'value' => $filters['building'] === '' ? __('ui.all') : (string) ($data['buildings'][$filters['building']] ?? $filters['building'])],
            ['label' => __('ui.fields.payment_status_id'), 'value' => $filters['status'] === '' ? __('ui.all') : $status],
            ['label' => __('ui.dashboard.month'), 'value' => $month === '' ? __('ui.all') : CarbonImmutable::create((int) $data['year'], (int) $month, 1)->locale(app()->getLocale())->isoFormat('MMMM')],
            ['label' => __('ui.dashboard.collection'), 'value' => match ($filters['collection']) {
                'paid' => __('ui.dashboard.collected'),
                'pending' => __('ui.dashboard.pending'),
                'overdue' => __('ui.dashboard.overdue'),
                default => __('ui.all'),
            }],
        ];
    }

    /**
     * @param  array{data: array<string, mixed>, filters: list<array{label: string, value: string}>, generated: string, title: string}  $payload
     * @return array<string, array<string, mixed>>
     */
    private function sheets(array $payload): array
    {
        $data = $payload['data'];
        $subtitle = __('ui.dashboard.report_generated', ['date' => $payload['generated']]);
        $summaryName = __('ui.dashboard.report_sheet_summary');
        $monthlyName = __('ui.dashboard.report_sheet_monthly');
        $sheetsName = __('ui.dashboard.report_sheet_sheets');
        $agingName = __('ui.dashboard.report_sheet_aging');

        $summary = [
            ['type' => 'title', 'cells' => [$payload['title']]],
            ['type' => 'meta', 'cells' => [$subtitle]],
            ['type' => 'blank', 'cells' => []],
            ['type' => 'section', 'cells' => [__('ui.dashboard.report_filters')]],
        ];

        foreach ($payload['filters'] as $filter) {
            $summary[] = ['type' => 'filter', 'cells' => [$filter['label'], $filter['value']]];
        }

        $summary[] = ['type' => 'blank', 'cells' => []];
        $summary[] = ['type' => 'kpi-label', 'cells' => [
            __('ui.dashboard.billed'),
            '',
            __('ui.dashboard.collected'),
            '',
            __('ui.dashboard.pending'),
            '',
            __('ui.profit'),
        ]];
        $summary[] = ['type' => 'kpi', 'cells' => [
            $this->dollars((int) $data['billed']),
            '',
            $this->dollars((int) $data['collected']),
            '',
            $this->dollars((int) $data['pending']),
            '',
            $this->dollars((int) $data['profit']),
        ]];
        $summary[] = ['type' => 'meta', 'cells' => [
            __('ui.dashboard.tax_hint', ['amount' => Format::money((int) $data['tax'])]),
            '',
            __('ui.dashboard.collected_hint'),
            '',
            trans_choice('ui.dashboard.pending_count', (int) $data['pendingCount']),
            '',
            __('ui.dashboard.costs_hint', ['amount' => Format::money((int) $data['costs'])]),
        ]];
        $summary[] = ['type' => 'blank', 'cells' => []];
        $summary[] = ['type' => 'section', 'cells' => [__('ui.dashboard.report_sheet_summary')]];
        $conceptHeader = count($summary) + 1;
        $summary[] = ['type' => 'header', 'cells' => [__('ui.dashboard.report_concept'), __('ui.dashboard.report_value')]];
        $conceptFirst = count($summary) + 1;
        $summary[] = ['type' => 'data', 'cells' => [__('ui.dashboard.billed'), $this->dollars((int) $data['billed'])], 'money' => [2]];
        $summary[] = ['type' => 'data', 'cells' => [__('ui.tax'), $this->dollars((int) $data['tax'])], 'money' => [2]];
        $summary[] = ['type' => 'data', 'cells' => [__('ui.dashboard.collected'), $this->dollars((int) $data['collected'])], 'money' => [2]];
        $summary[] = ['type' => 'data', 'cells' => [__('ui.dashboard.pending'), $this->dollars((int) $data['pending'])], 'money' => [2]];
        $summary[] = ['type' => 'data', 'cells' => [__('ui.costs'), $this->dollars((int) $data['costs'])], 'money' => [2]];
        $summary[] = ['type' => 'data', 'cells' => [__('ui.profit'), $this->dollars((int) $data['profit'])], 'money' => [2]];
        $conceptLast = count($summary);
        $summary[] = ['type' => 'data', 'cells' => [__('ui.dashboard.report_pending_count'), (int) $data['pendingCount']], 'ints' => [2]];
        $summary[] = ['type' => 'data', 'cells' => [__('ui.dashboard.report_overdue_count'), (int) $data['overdueCount']], 'ints' => [2]];
        $summary[] = ['type' => 'blank', 'cells' => []];
        $summary[] = ['type' => 'section', 'cells' => [__('ui.dashboard.report_chart_collection')]];
        $collectionHeader = count($summary) + 1;
        $summary[] = ['type' => 'header', 'cells' => [__('ui.dashboard.report_concept'), __('ui.dashboard.report_value')]];
        $summary[] = ['type' => 'data', 'cells' => [__('ui.dashboard.collected'), $this->dollars((int) $data['collected'])], 'money' => [2]];
        $summary[] = ['type' => 'data', 'cells' => [__('ui.dashboard.pending'), $this->dollars((int) $data['pending'])], 'money' => [2]];

        $monthlyRows = [];

        foreach ($data['monthly'] as $key => $month) {
            $monthlyRows[] = [
                CarbonImmutable::createFromFormat('!Y-m', (string) $key)->locale(app()->getLocale())->isoFormat('MMMM'),
                $this->dollars((int) $month['billed']),
                $this->dollars((int) $month['collected']),
                $this->dollars((int) $month['profit']),
            ];
        }

        $sheetRows = [];

        foreach ($data['sheets'] as $item) {
            $sheetRows[] = [
                $item['label'],
                (int) $item['count'],
                $this->dollars((int) $item['billed']),
                $this->dollars((int) $item['collected']),
                $this->dollars((int) $item['pending']),
                $this->dollars((int) $item['profit']),
            ];
        }

        $agingRows = [];

        foreach (['current' => 'aging_current', 'late15' => 'aging_15', 'late25' => 'aging_25'] as $key => $label) {
            $agingRows[] = [
                __('ui.dashboard.'.$label),
                (int) $data['aging'][$key]['count'],
                $this->dollars((int) $data['aging'][$key]['amount']),
            ];
        }

        $receivables = [];

        foreach ($data['receivables'] as $row) {
            $receivables[] = [
                $row['label'],
                Navigation::label($row['sheet']),
                $row['invoice'] ?? '',
                $row['building'] ?? '',
                $row['status'] ?? '',
                $this->dollars((int) $row['total']),
                (int) $row['delay'],
            ];
        }

        $alerts = [];

        foreach ($data['alerts'] as $alert) {
            $alerts[] = [
                $alert['label'],
                $alert['row']['label'],
                Navigation::label($alert['row']['sheet']),
                $this->dollars((int) $alert['row']['total']),
            ];
        }

        $followUps = [];

        foreach ($data['followUps'] as $row) {
            $followUps[] = [
                $row['follow_up'] ? Format::date(CarbonImmutable::parse((string) $row['follow_up'])) : '',
                $row['label'],
                Navigation::label($row['sheet']),
                $row['status'] ?? '',
                $this->dollars((int) $row['total']),
            ];
        }

        $monthlyStart = 5;
        $monthlyEnd = 4 + count($monthlyRows);
        $sheetStart = 5;
        $sheetEnd = 4 + count($sheetRows);
        $agingStart = 5;
        $agingEnd = 4 + count($agingRows);

        return [
            $summaryName => [
                'rows' => $summary,
                'widths' => [28, 18, 20, 16, 22, 16, 20, 14],
                'charts' => [
                    [
                        'type' => 'col',
                        'title' => __('ui.dashboard.report_sheet_summary'),
                        'cats' => '$A$'.$conceptFirst.':$A$'.$conceptLast,
                        'series' => [[
                            'name' => '$B$'.$conceptHeader,
                            'values' => '$B$'.$conceptFirst.':$B$'.$conceptLast,
                            'color' => '1F4B99',
                        ]],
                        'fromCol' => 8,
                        'fromRow' => 3,
                        'toCol' => 16,
                        'toRow' => 17,
                    ],
                    [
                        'type' => 'pie',
                        'title' => __('ui.dashboard.report_chart_collection'),
                        'cats' => '$A$'.($collectionHeader + 1).':$A$'.($collectionHeader + 2),
                        'series' => [[
                            'name' => '$B$'.$collectionHeader,
                            'values' => '$B$'.($collectionHeader + 1).':$B$'.($collectionHeader + 2),
                            'color' => '059669',
                        ]],
                        'fromCol' => 8,
                        'fromRow' => 17,
                        'toCol' => 16,
                        'toRow' => 31,
                    ],
                ],
            ],
            $monthlyName => $this->tableSheet(
                $payload['title'].' · '.__('ui.dashboard.monthly'),
                $subtitle,
                [__('ui.dashboard.month'), __('ui.dashboard.billed'), __('ui.dashboard.collected'), __('ui.profit')],
                $monthlyRows,
                [22, 16, 16, 16],
                [2, 3, 4],
                [],
                [[
                    'type' => 'col',
                    'title' => __('ui.dashboard.monthly'),
                    'cats' => '$A$'.$monthlyStart.':$A$'.$monthlyEnd,
                    'series' => [
                        ['name' => '$B$4', 'values' => '$B$'.$monthlyStart.':$B$'.$monthlyEnd, 'color' => '1F4B99'],
                        ['name' => '$C$4', 'values' => '$C$'.$monthlyStart.':$C$'.$monthlyEnd, 'color' => '059669'],
                        ['name' => '$D$4', 'values' => '$D$'.$monthlyStart.':$D$'.$monthlyEnd, 'color' => 'F59E0B'],
                    ],
                    'fromCol' => 5,
                    'fromRow' => 3,
                    'toCol' => 16,
                    'toRow' => 20,
                ]],
            ),
            $sheetsName => $this->tableSheet(
                $payload['title'].' · '.__('ui.dashboard.by_sheet'),
                $subtitle,
                [__('ui.dashboard.sheet'), __('ui.dashboard.report_records'), __('ui.dashboard.billed'), __('ui.dashboard.collected'), __('ui.dashboard.pending'), __('ui.profit')],
                $sheetRows,
                [26, 14, 16, 16, 16, 16],
                [3, 4, 5, 6],
                [2],
                $sheetRows === [] ? [] : [[
                    'type' => 'bar',
                    'title' => __('ui.dashboard.by_sheet'),
                    'cats' => '$A$'.$sheetStart.':$A$'.$sheetEnd,
                    'series' => [
                        ['name' => '$C$4', 'values' => '$C$'.$sheetStart.':$C$'.$sheetEnd, 'color' => '1F4B99'],
                        ['name' => '$D$4', 'values' => '$D$'.$sheetStart.':$D$'.$sheetEnd, 'color' => '059669'],
                        ['name' => '$E$4', 'values' => '$E$'.$sheetStart.':$E$'.$sheetEnd, 'color' => 'D97706'],
                    ],
                    'fromCol' => 7,
                    'fromRow' => 3,
                    'toCol' => 16,
                    'toRow' => 18,
                ]],
            ),
            $agingName => $this->tableSheet(
                $payload['title'].' · '.__('ui.dashboard.aging'),
                $subtitle,
                [__('ui.dashboard.aging'), __('ui.dashboard.report_records'), __('ui.fields.total')],
                $agingRows,
                [24, 14, 16],
                [3],
                [2],
                [[
                    'type' => 'bar',
                    'title' => __('ui.dashboard.aging'),
                    'cats' => '$A$'.$agingStart.':$A$'.$agingEnd,
                    'series' => [[
                        'name' => '$C$4',
                        'values' => '$C$'.$agingStart.':$C$'.$agingEnd,
                        'color' => '1F4B99',
                    ]],
                    'fromCol' => 4,
                    'fromRow' => 3,
                    'toCol' => 12,
                    'toRow' => 18,
                ]],
            ),
            __('ui.dashboard.report_sheet_receivables') => $this->tableSheet(
                $payload['title'].' · '.__('ui.dashboard.receivables'),
                $subtitle,
                [__('ui.dashboard.record'), __('ui.dashboard.sheet'), __('ui.fields.invoice_number'), __('ui.fields.building_id'), __('ui.fields.payment_status_id'), __('ui.fields.total'), __('ui.delay')],
                $receivables,
                [32, 22, 16, 24, 20, 14, 12],
                [6],
                [7],
            ),
            __('ui.dashboard.report_sheet_alerts') => $this->tableSheet(
                $payload['title'].' · '.__('ui.alerts'),
                $subtitle,
                [__('ui.alerts'), __('ui.dashboard.record'), __('ui.dashboard.sheet'), __('ui.fields.total')],
                $alerts,
                [36, 32, 22, 14],
                [4],
                [],
            ),
            __('ui.dashboard.report_sheet_follow_ups') => $this->tableSheet(
                $payload['title'].' · '.__('ui.dashboard.upcoming'),
                $subtitle,
                [__('ui.fields.follow_up_date'), __('ui.dashboard.record'), __('ui.dashboard.sheet'), __('ui.fields.payment_status_id'), __('ui.fields.total')],
                $followUps,
                [18, 32, 22, 20, 14],
                [5],
                [],
            ),
        ];
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $records
     * @param  list<float|int>  $widths
     * @param  list<int>  $money
     * @param  list<int>  $ints
     * @param  list<array<string, mixed>>  $charts
     * @return array<string, mixed>
     */
    private function tableSheet(string $title, string $subtitle, array $headers, array $records, array $widths, array $money, array $ints, array $charts = []): array
    {
        $rows = [
            ['type' => 'title', 'cells' => [$title]],
            ['type' => 'meta', 'cells' => [$subtitle]],
            ['type' => 'blank', 'cells' => []],
            ['type' => 'header', 'cells' => $headers],
        ];

        foreach ($records as $record) {
            $rows[] = ['type' => 'data', 'cells' => $record];
        }

        $last = 4 + count($records);
        $filter = $records === [] ? '' : 'A4:'.$this->columnLetter(count($headers)).$last;

        return [
            'rows' => $rows,
            'widths' => $widths,
            'money' => $money,
            'ints' => $ints,
            'freeze' => 4,
            'filter' => $filter,
            'charts' => $charts,
        ];
    }

    private function columnLetter(int $index): string
    {
        $letter = '';

        while ($index > 0) {
            $index--;
            $letter = chr(65 + ($index % 26)).$letter;
            $index = intdiv($index, 26);
        }

        return $letter;
    }

    private function dollars(int $cents): float
    {
        return round($cents / 100, 2);
    }

    private function logo(): ?string
    {
        $path = public_path('img/logo.png');

        if (! is_file($path)) {
            return null;
        }

        $binary = $this->logoForPdf($path) ?? (string) file_get_contents($path);

        return 'data:image/png;base64,'.base64_encode($binary);
    }

    /** Dompdf rescales the full 5071px logo on every page; a print-sized copy keeps the report fast. */
    private function logoForPdf(string $path): ?string
    {
        if (! function_exists('imagecreatefrompng')) {
            return null;
        }

        $source = @imagecreatefrompng($path);

        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $targetWidth = min(280, max(1, $width));
        $targetHeight = max(1, (int) round($height * ($targetWidth / max(1, $width))));
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($canvas === false) {
            imagedestroy($source);

            return null;
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        ob_start();
        imagepng($canvas, null, 6);
        $binary = (string) ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($source);

        return $binary !== '' ? $binary : null;
    }

    private function tempPath(string $extension): string
    {
        return sys_get_temp_dir().DIRECTORY_SEPARATOR.'wr-dashboard-'.bin2hex(random_bytes(8)).'.'.$extension;
    }
}
