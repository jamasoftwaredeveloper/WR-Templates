<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

final class DashboardQuery
{
    /**
     * @return array{
     *     year: ?int,
     *     sheet: string,
     *     filters: array{building: string, status: string, month: string, collection: string}
     * }
     */
    public static function fromRequest(Request $request): array
    {
        $year = $request->query('year');
        $sheet = (string) $request->query('sheet', '');
        $month = (string) $request->query('month', '');
        $collection = (string) $request->query('collection', '');

        return [
            'year' => is_string($year) && ctype_digit($year) ? (int) $year : null,
            'sheet' => in_array($sheet, Templates::SHEETS, true) ? $sheet : '',
            'filters' => [
                'building' => (string) $request->query('building', ''),
                'status' => (string) $request->query('status', ''),
                'month' => preg_match('/^(0?[1-9]|1[0-2])$/', $month) === 1 ? str_pad($month, 2, '0', STR_PAD_LEFT) : '',
                'collection' => in_array($collection, ['paid', 'pending', 'overdue'], true) ? $collection : '',
            ],
        ];
    }
}
