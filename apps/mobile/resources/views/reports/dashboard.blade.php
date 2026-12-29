@use('App\Support\Format')
@use('App\Support\Navigation')
@use('Carbon\CarbonImmutable')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #111827; font-size: 11px; background: #fff; }
        h1 { margin: 0; font-size: 20px; color: #1f4b99; }
        h2 { margin: 16px 0 6px; font-size: 13px; color: #1f4b99; page-break-after: avoid; }
        .meta { color: #6b7280; margin-top: 4px; }
        .logo { height: 40px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #e5e7eb; padding: 5px 6px; text-align: left; vertical-align: top; }
        th { background: #1f4b99; color: #fff; font-size: 10px; }
        tbody tr:nth-child(even) td { background: #f8fafc; }
        .num { text-align: right; white-space: nowrap; }
        .cards td { width: 25%; background: #f8fafc; border-top: 3px solid #1f4b99; }
        .cards td.collected { border-top-color: #059669; }
        .cards td.pending { border-top-color: #d97706; }
        .cards td.profit { border-top-color: #1f4b99; }
        .label { color: #6b7280; font-size: 10px; }
        .amount { font-size: 15px; font-weight: 700; margin-top: 3px; color: #111827; }
        .hint { color: #6b7280; font-size: 10px; margin-top: 2px; }
        .empty { color: #6b7280; padding: 8px 0; }
        .head { width: 100%; }
        .head td { border: 0; padding: 0; }
        .banner { background: #fff; color: #111827; padding: 0 0 10px; border-bottom: 3px solid #1f4b99; }
        .banner h1 { color: #1f4b99; }
        .banner .meta { color: #6b7280; }
        .filters td { background: #f8fafc; }
        .chart { width: 100%; margin: 8px 0 4px; }
        .split td { border: 0; padding: 0 6px 0 0; background: transparent !important; vertical-align: top; }
        .block { page-break-inside: avoid; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td class="banner">
                @if ($logo)
                    <img class="logo" src="{{ $logo }}" alt="">
                @endif
                <h1>{{ $title }}</h1>
                <div class="meta">{{ __('ui.dashboard.subtitle', ['year' => $data['year']]) }} · {{ __('ui.dashboard.report_generated', ['date' => $generated]) }}</div>
            </td>
        </tr>
    </table>

    <h2>{{ __('ui.dashboard.report_filters') }}</h2>
    <table class="filters">
        <thead>
            <tr>
                @foreach ($filters as $filter)
                    <th>{{ $filter['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            <tr>
                @foreach ($filters as $filter)
                    <td>{{ $filter['value'] }}</td>
                @endforeach
            </tr>
        </tbody>
    </table>

    <h2>{{ __('ui.dashboard.report_sheet_summary') }}</h2>
    <table class="cards">
        <tr>
            <td>
                <div class="label">{{ __('ui.dashboard.billed') }}</div>
                <div class="amount">{{ Format::money($data['billed']) }}</div>
                <div class="hint">{{ __('ui.dashboard.tax_hint', ['amount' => Format::money($data['tax'])]) }}</div>
            </td>
            <td class="collected">
                <div class="label">{{ __('ui.dashboard.collected') }}</div>
                <div class="amount">{{ Format::money($data['collected']) }}</div>
                <div class="hint">{{ __('ui.dashboard.collected_hint') }}</div>
            </td>
            <td class="pending">
                <div class="label">{{ __('ui.dashboard.pending') }}</div>
                <div class="amount">{{ Format::money($data['pending']) }}</div>
                <div class="hint">{{ trans_choice('ui.dashboard.pending_count', $data['pendingCount']) }}</div>
            </td>
            <td class="profit">
                <div class="label">{{ __('ui.profit') }}</div>
                <div class="amount">{{ Format::money($data['profit']) }}</div>
                <div class="hint">{{ __('ui.dashboard.costs_hint', ['amount' => Format::money($data['costs'])]) }}</div>
            </td>
        </tr>
    </table>

    <div>
        <h2>{{ __('ui.dashboard.monthly') }}</h2>
        @if ($charts['monthly'])
            <img class="chart" src="{{ $charts['monthly'] }}" alt="{{ __('ui.dashboard.monthly') }}">
        @endif
        <table>
            <thead>
                <tr>
                    <th>{{ __('ui.dashboard.month') }}</th>
                    <th class="num">{{ __('ui.dashboard.billed') }}</th>
                    <th class="num">{{ __('ui.dashboard.collected') }}</th>
                    <th class="num">{{ __('ui.profit') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['monthly'] as $key => $month)
                    <tr>
                        <td>{{ CarbonImmutable::createFromFormat('!Y-m', $key)->locale(app()->getLocale())->isoFormat('MMMM') }}</td>
                        <td class="num">{{ Format::money($month['billed']) }}</td>
                        <td class="num">{{ Format::money($month['collected']) }}</td>
                        <td class="num">{{ Format::money($month['profit']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="block">
        <h2>{{ __('ui.dashboard.by_sheet') }}</h2>
        <table class="split">
            <tr>
                <td style="width: 52%;">
                    @if ($charts['sheets'])
                        <img class="chart" src="{{ $charts['sheets'] }}" alt="{{ __('ui.dashboard.by_sheet') }}">
                    @endif
                </td>
                <td>
                    @if ($charts['collection'])
                        <img class="chart" src="{{ $charts['collection'] }}" alt="{{ __('ui.dashboard.report_chart_collection') }}">
                    @endif
                </td>
            </tr>
        </table>
        <table>
            <thead>
                <tr>
                    <th>{{ __('ui.dashboard.sheet') }}</th>
                    <th class="num">{{ __('ui.dashboard.report_records') }}</th>
                    <th class="num">{{ __('ui.dashboard.billed') }}</th>
                    <th class="num">{{ __('ui.dashboard.collected') }}</th>
                    <th class="num">{{ __('ui.dashboard.pending') }}</th>
                    <th class="num">{{ __('ui.profit') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['sheets'] as $item)
                    <tr>
                        <td>{{ $item['label'] }}</td>
                        <td class="num">{{ $item['count'] }}</td>
                        <td class="num">{{ Format::money($item['billed']) }}</td>
                        <td class="num">{{ Format::money($item['collected']) }}</td>
                        <td class="num">{{ Format::money($item['pending']) }}</td>
                        <td class="num">{{ Format::money($item['profit']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="block">
        <h2>{{ __('ui.dashboard.aging') }}</h2>
        <table class="split">
            <tr>
                <td style="width: 58%;">
                    @if ($charts['aging'])
                        <img class="chart" src="{{ $charts['aging'] }}" alt="{{ __('ui.dashboard.aging') }}">
                    @endif
                </td>
                <td>
                    <table>
                        <thead>
                            <tr>
                                <th>{{ __('ui.dashboard.aging') }}</th>
                                <th class="num">{{ __('ui.dashboard.report_records') }}</th>
                                <th class="num">{{ __('ui.fields.total') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (['current' => 'aging_current', 'late15' => 'aging_15', 'late25' => 'aging_25'] as $key => $label)
                                <tr>
                                    <td>{{ __('ui.dashboard.'.$label) }}</td>
                                    <td class="num">{{ $data['aging'][$key]['count'] }}</td>
                                    <td class="num">{{ Format::money($data['aging'][$key]['amount']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <h2>{{ __('ui.dashboard.receivables') }} ({{ $data['pendingCount'] }})</h2>
    @if ($data['receivables'] === [])
        <p class="empty">{{ __('ui.dashboard.no_receivables') }}</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>{{ __('ui.dashboard.record') }}</th>
                    <th>{{ __('ui.dashboard.sheet') }}</th>
                    <th>{{ __('ui.fields.invoice_number') }}</th>
                    <th>{{ __('ui.fields.building_id') }}</th>
                    <th>{{ __('ui.fields.payment_status_id') }}</th>
                    <th class="num">{{ __('ui.fields.total') }}</th>
                    <th class="num">{{ __('ui.delay') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['receivables'] as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td>{{ Navigation::label($row['sheet']) }}</td>
                        <td>{{ $row['invoice'] ?: '—' }}</td>
                        <td>{{ $row['building'] ?: '—' }}</td>
                        <td>{{ $row['status'] ?: '—' }}</td>
                        <td class="num">{{ Format::money($row['total']) }}</td>
                        <td class="num">{{ $row['delay'] > 0 ? __('ui.days', ['count' => $row['delay']]) : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>{{ __('ui.alerts') }}</h2>
    @if ($data['alerts'] === [])
        <p class="empty">{{ __('ui.dashboard.no_alerts') }}</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>{{ __('ui.alerts') }}</th>
                    <th>{{ __('ui.dashboard.record') }}</th>
                    <th>{{ __('ui.dashboard.sheet') }}</th>
                    <th class="num">{{ __('ui.fields.total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['alerts'] as $alert)
                    <tr>
                        <td>{{ $alert['label'] }}</td>
                        <td>{{ $alert['row']['label'] }}</td>
                        <td>{{ Navigation::label($alert['row']['sheet']) }}</td>
                        <td class="num">{{ Format::money($alert['row']['total']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>{{ __('ui.dashboard.upcoming') }}</h2>
    @if ($data['followUps'] === [])
        <p class="empty">{{ __('ui.dashboard.no_follow_ups') }}</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>{{ __('ui.fields.follow_up_date') }}</th>
                    <th>{{ __('ui.dashboard.record') }}</th>
                    <th>{{ __('ui.dashboard.sheet') }}</th>
                    <th>{{ __('ui.fields.payment_status_id') }}</th>
                    <th class="num">{{ __('ui.fields.total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['followUps'] as $row)
                    <tr>
                        <td>{{ $row['follow_up'] ? Format::date(CarbonImmutable::parse($row['follow_up'])) : '—' }}</td>
                        <td>{{ $row['label'] }}</td>
                        <td>{{ Navigation::label($row['sheet']) }}</td>
                        <td>{{ $row['status'] ?: '—' }}</td>
                        <td class="num">{{ Format::money($row['total']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
