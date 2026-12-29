<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Template;
use Carbon\CarbonImmutable;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Models\Project;
use Wr\Core\Models\SheetRow;
use Wr\Core\Models\Status;

final class SheetDashboard
{
    /**
     * @param  array{building?: string, status?: string, month?: string, collection?: string}  $filters
     * @return array{
     *     year: int,
     *     years: array<string, string>,
     *     billed: int,
     *     collected: int,
     *     pending: int,
     *     tax: int,
     *     costs: int,
     *     profit: int,
     *     pendingCount: int,
     *     overdueCount: int,
     *     sheets: list<array<string, mixed>>,
     *     monthly: array<string, array{billed: int, collected: int, profit: int, label: string}>,
     *     aging: array<string, array{count: int, amount: int}>,
     *     receivables: list<array<string, mixed>>,
     *     followUps: list<array<string, mixed>>,
     *     alerts: list<array<string, mixed>>,
     *     buildings: array<string, string>,
     *     peak: int,
     *     agingPeak: int
     * }
     */
    public function build(?int $year, string $sheet = '', array $filters = [], bool $complete = false): array
    {
        $years = Template::query()->orderByDesc('year')->pluck('year')->unique()->values();
        $year ??= (int) ($years->first() ?: now()->year);
        $today = Format::today()->toImmutable()->startOfDay();
        $paid = $this->statusIds(StatusEffect::Paid);
        $ignored = [...$paid, ...$this->statusIds(StatusEffect::NotApplicable), ...$this->statusIds(StatusEffect::Canceled)];
        $finished = $this->statusIds(StatusEffect::Finished, 'project');

        $templates = Template::query()
            ->where('year', $year)
            ->when($sheet !== '', fn ($query) => $query->where('sheet', $sheet))
            ->get();

        $rows = [];

        foreach ($templates as $template) {
            if ($template->sheet === 'projects') {
                foreach ($this->projects($template, $paid, $ignored, $finished, $today) as $row) {
                    $rows[] = $row;
                }
            } else {
                foreach ($this->sheetRows($template, $paid, $ignored, $today) as $row) {
                    $rows[] = $row;
                }
            }
        }

        $buildings = [];

        foreach ($rows as $row) {
            if (filled($row['building_id'] ?? null) && filled($row['building'] ?? null)) {
                $buildings[(string) $row['building_id']] = (string) $row['building'];
            }
        }

        asort($buildings, SORT_NATURAL | SORT_FLAG_CASE);

        $chartRows = array_values(array_filter($rows, fn (array $row): bool => $this->matches($row, $filters, false)));
        $rows = array_values(array_filter($rows, fn (array $row): bool => $this->matches($row, $filters, true)));

        $billed = $collected = $pending = $tax = $costs = $profit = 0;
        $pendingCount = $overdueCount = 0;
        $monthly = [];
        $aging = [
            'current' => ['count' => 0, 'amount' => 0],
            'late15' => ['count' => 0, 'amount' => 0],
            'late25' => ['count' => 0, 'amount' => 0],
        ];
        $receivables = [];
        $followUps = [];
        $alerts = [];
        $bySheet = [];

        for ($month = 1; $month <= 12; $month++) {
            $key = sprintf('%04d-%02d', $year, $month);
            $monthly[$key] = [
                'billed' => 0,
                'collected' => 0,
                'profit' => 0,
                'label' => CarbonImmutable::create($year, $month, 1)->locale(app()->getLocale())->isoFormat('MMM'),
            ];
        }

        foreach ($chartRows as $row) {
            if ($row['month'] === null || ! isset($monthly[$row['month']])) {
                continue;
            }

            $monthly[$row['month']]['billed'] += $row['total'];
            $monthly[$row['month']]['profit'] += $row['profit'];

            if ($row['paid']) {
                $monthly[$row['month']]['collected'] += $row['total'];
            }
        }

        foreach (Templates::SHEETS as $name) {
            $bySheet[$name] = [
                'sheet' => $name,
                'label' => Navigation::label($name),
                'billed' => 0,
                'collected' => 0,
                'pending' => 0,
                'profit' => 0,
                'count' => 0,
            ];
        }

        foreach ($rows as $row) {
            $billed += $row['total'];
            $tax += $row['tax'];
            $costs += $row['costs'];
            $profit += $row['profit'];
            $bySheet[$row['sheet']]['billed'] += $row['total'];
            $bySheet[$row['sheet']]['profit'] += $row['profit'];
            $bySheet[$row['sheet']]['count']++;

            if ($row['paid']) {
                $collected += $row['total'];
                $bySheet[$row['sheet']]['collected'] += $row['total'];
            } elseif ($row['receivable']) {
                $pending += $row['total'];
                $pendingCount++;
                $bySheet[$row['sheet']]['pending'] += $row['total'];
                $receivables[] = $row;

                if ($row['delay'] > 0) {
                    $overdueCount++;
                }

                $bucket = $row['delay'] > 25 ? 'late25' : ($row['delay'] > 15 ? 'late15' : 'current');
                $aging[$bucket]['count']++;
                $aging[$bucket]['amount'] += $row['total'];
            }

            if ($row['follow_up'] !== null && $row['follow_up'] <= $today->addDays(14)->format('Y-m-d')) {
                $followUps[] = $row;
            }

            foreach ($row['alerts'] as $alert) {
                $alerts[] = $alert + ['row' => $row];
            }
        }

        usort($receivables, fn (array $a, array $b): int => $b['delay'] <=> $a['delay'] ?: $b['total'] <=> $a['total']);
        usort($followUps, fn (array $a, array $b): int => strcmp((string) $a['follow_up'], (string) $b['follow_up']));

        $peak = 1;
        $agingPeak = 1;

        foreach ($monthly as $values) {
            $peak = max($peak, $values['billed'], $values['collected'], abs($values['profit']));
        }

        foreach ($aging as $bucket) {
            $agingPeak = max($agingPeak, $bucket['amount']);
        }

        return [
            'year' => $year,
            'years' => $years->mapWithKeys(fn ($item): array => [(string) $item => (string) $item])->all(),
            'billed' => $billed,
            'collected' => $collected,
            'pending' => $pending,
            'tax' => $tax,
            'costs' => $costs,
            'profit' => $profit,
            'pendingCount' => $pendingCount,
            'overdueCount' => $overdueCount,
            'sheets' => array_values(array_filter($bySheet, fn (array $item): bool => $sheet === '' || $item['sheet'] === $sheet)),
            'monthly' => $monthly,
            'aging' => $aging,
            'receivables' => $complete ? $receivables : array_slice($receivables, 0, 12),
            'followUps' => $complete ? $followUps : array_slice($followUps, 0, 8),
            'alerts' => $complete ? $alerts : array_slice($alerts, 0, 12),
            'buildings' => $buildings,
            'peak' => $peak,
            'agingPeak' => $agingPeak,
        ];
    }

    /**
     * @param  array{building?: string, status?: string, month?: string, collection?: string}  $filters
     */
    private function matches(array $row, array $filters, bool $includeMonth): bool
    {
        $building = (string) ($filters['building'] ?? '');
        $status = (string) ($filters['status'] ?? '');
        $month = (string) ($filters['month'] ?? '');
        $collection = (string) ($filters['collection'] ?? '');

        if ($building !== '' && (string) ($row['building_id'] ?? '') !== $building) {
            return false;
        }

        if ($status !== '' && (string) ($row['status_id'] ?? '') !== $status) {
            return false;
        }

        if ($includeMonth && $month !== '') {
            $rowMonth = is_string($row['month'] ?? null) ? substr($row['month'], 5, 2) : '';

            if ($rowMonth !== str_pad($month, 2, '0', STR_PAD_LEFT)) {
                return false;
            }
        }

        return match ($collection) {
            'paid' => (bool) $row['paid'],
            'pending' => (bool) $row['receivable'],
            'overdue' => (bool) $row['receivable'] && (int) $row['delay'] > 0,
            default => true,
        };
    }

    /**
     * @param  list<string>  $paid
     * @param  list<string>  $ignored
     * @param  list<string>  $finished
     * @return list<array<string, mixed>>
     */
    private function projects(Template $template, array $paid, array $ignored, array $finished, CarbonImmutable $today): array
    {
        $rows = [];

        Project::withoutGlobalScope('template')
            ->with(['building', 'status', 'paymentStatus', 'certificateStatus'])
            ->where('template_id', $template->id)
            ->orderBy('item_number')
            ->lazy(200)
            ->each(function (Project $project) use (&$rows, $template, $paid, $ignored, $finished, $today): void {
                $total = (int) ($project->total ?? 0);
                $isPaid = in_array((string) $project->payment_status_id, $paid, true) || $project->payment_date !== null;
                $skip = in_array((string) $project->payment_status_id, $ignored, true) && ! $isPaid;
                $delay = $isPaid || $skip ? 0 : $this->delay($today, $project->billing_date?->format('Y-m-d'), $project->end_date?->format('Y-m-d'));
                $alerts = [];

                if (in_array((string) $project->status_id, $finished, true) && blank($project->invoice_number)) {
                    $alerts[] = ['kind' => 'invoice', 'label' => __('ui.dashboard.alert_invoice')];
                }

                if (($project->net_income ?? 0) < 0) {
                    $alerts[] = ['kind' => 'profit', 'label' => __('ui.dashboard.alert_profit')];
                }

                if ($project->is_tax_exempt && ! str_contains(mb_strtolower((string) $project->certificateStatus?->name), 'received')) {
                    $certDelay = $this->delay($today, $project->billing_date?->format('Y-m-d'), null);

                    if ($certDelay >= 5) {
                        $alerts[] = ['kind' => 'certificate', 'label' => __('ui.dashboard.alert_certificate', ['days' => $certDelay])];
                    }
                }

                if ($delay > 15) {
                    $alerts[] = ['kind' => 'delay', 'label' => __('ui.dashboard.alert_delay', ['days' => $delay])];
                }

                $rows[] = [
                    'sheet' => 'projects',
                    'id' => $project->id,
                    'template' => $template->id,
                    'label' => '#'.($project->item_number ?? '—').' · '.($project->building?->name ?? $project->invoice_number ?? '—'),
                    'invoice' => $project->invoice_number,
                    'building_id' => $project->building_id,
                    'building' => $project->building?->name,
                    'status_id' => $project->payment_status_id,
                    'status' => $project->paymentStatus?->name ?? $project->status?->name,
                    'total' => $total,
                    'tax' => (int) ($project->tax_value ?? 0),
                    'costs' => (int) ($project->employer_payment ?? 0) + (int) ($project->operative_cost ?? 0),
                    'profit' => (int) ($project->net_income ?? 0),
                    'paid' => $isPaid,
                    'receivable' => ! $isPaid && ! $skip && $total > 0,
                    'delay' => $delay,
                    'month' => $project->billing_date?->format('Y-m') ?? $project->start_date?->format('Y-m'),
                    'follow_up' => null,
                    'due' => $project->billing_date?->format('Y-m-d'),
                    'alerts' => $alerts,
                    'url' => route('projects', ['template' => $template->id, 'open' => $project->id]),
                ];
            });

        return $rows;
    }

    /**
     * @param  list<string>  $paid
     * @param  list<string>  $ignored
     * @return list<array<string, mixed>>
     */
    private function sheetRows(Template $template, array $paid, array $ignored, CarbonImmutable $today): array
    {
        $rows = [];

        SheetRow::withoutGlobalScope('template')
            ->with(['building', 'status'])
            ->where('template_id', $template->id)
            ->orderBy('id')
            ->lazy(200)
            ->each(function (SheetRow $record) use (&$rows, $template, $paid, $ignored, $today): void {
                $total = (int) ($record->total ?? 0);
                $isPaid = in_array((string) $record->status_id, $paid, true);
                $skip = in_array((string) $record->status_id, $ignored, true);
                $delay = $isPaid || $skip ? 0 : $this->delay($today, $record->submission_date?->format('Y-m-d'), null);
                $follow = $record->follow_up_date?->format('Y-m-d');
                $alerts = [];

                if ($delay > 15) {
                    $alerts[] = ['kind' => 'delay', 'label' => __('ui.dashboard.alert_delay', ['days' => $delay])];
                }

                if ($follow !== null && $follow <= $today->format('Y-m-d') && ! $isPaid) {
                    $alerts[] = ['kind' => 'follow', 'label' => __('ui.dashboard.alert_follow')];
                }

                $rows[] = [
                    'sheet' => $template->sheet,
                    'id' => $record->id,
                    'template' => $template->id,
                    'label' => ($record->invoice_number ? '#'.$record->invoice_number.' · ' : '').($record->building?->name ?? $record->description ?? '—'),
                    'invoice' => $record->invoice_number,
                    'building_id' => $record->building_id,
                    'building' => $record->building?->name,
                    'status_id' => $record->status_id,
                    'status' => $record->status?->name,
                    'total' => $total,
                    'tax' => (int) ($record->tax_value ?? 0),
                    'costs' => 0,
                    'profit' => (int) ($record->subtotal ?? 0),
                    'paid' => $isPaid,
                    'receivable' => ! $isPaid && ! $skip && $total > 0,
                    'delay' => $delay,
                    'month' => $record->submission_date?->format('Y-m') ?? ($follow !== null ? substr($follow, 0, 7) : null),
                    'follow_up' => $follow,
                    'due' => $record->submission_date?->format('Y-m-d') ?? $follow,
                    'alerts' => $alerts,
                    'url' => route($template->sheet, ['template' => $template->id]),
                ];
            });

        return $rows;
    }

    private function delay(CarbonImmutable $today, ?string $from, ?string $fallback): int
    {
        $date = $from ?: $fallback;

        if ($date === null) {
            return 0;
        }

        return max(0, (int) CarbonImmutable::parse($date)->startOfDay()->diffInDays($today, false));
    }

    /** @return list<string> */
    private function statusIds(StatusEffect $effect, string $scope = 'payment'): array
    {
        return Status::query()
            ->where('scope', $scope === 'project' ? 'project' : 'payment')
            ->where('effect', $effect->value)
            ->pluck('id')
            ->all();
    }
}
