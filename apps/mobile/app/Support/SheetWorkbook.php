<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Template;
use Wr\Core\Domain\Money;
use Wr\Core\Models\Project;
use Wr\Core\Models\SheetRow;

/** Column maps that follow the original Excel sheets. */
final class SheetWorkbook
{
    public const CALCULATED = ['tax', 'total', 'net', 'apply_tax'];

    /** @return list<array{key: string, header: string, aliases: list<string>}> */
    public static function columns(string $sheet): array
    {
        return $sheet === 'projects' ? self::projectColumns() : self::rowColumns();
    }

    public static function excelName(string $sheet): string
    {
        return match ($sheet) {
            'avalon' => 'Avalon',
            'brookfield' => 'Brookfield Properties',
            default => 'WR GENERAL',
        };
    }

    public static function templatePath(string $sheet, Template $template): string
    {
        $path = self::tempPath();
        $headers = array_map(fn (array $column): string => $column['header'], self::columns($sheet));
        $notes = [
            [__('ui.transfer.notes_title')],
            [__('ui.transfer.notes_fill')],
            [__('ui.transfer.notes_calc')],
            [__('ui.transfer.notes_lists')],
            [__('ui.transfer.notes_original')],
            [__('ui.transfer.notes_year', ['year' => $template->year, 'label' => $template->label])],
        ];

        Xlsx::write($path, [
            self::excelName($sheet) => [$headers],
            __('ui.transfer.notes_sheet') => $notes,
        ]);

        return $path;
    }

    public static function exportPath(string $sheet, Template $template): string
    {
        $path = self::tempPath();
        $columns = self::columns($sheet);
        $rows = [array_map(fn (array $column): string => $column['header'], $columns)];

        if ($sheet === 'projects') {
            Project::query()
                ->with(['company', 'building', 'projectType', 'serviceType', 'status', 'paymentStatus', 'paymentMethod', 'certificateStatus'])
                ->orderBy('item_number')
                ->orderBy('id')
                ->lazy(200)
                ->each(function (Project $project) use (&$rows, $columns): void {
                    $rows[] = self::exportProject($project, $columns);
                });
        } else {
            SheetRow::query()
                ->with(['status', 'building', 'serviceType', 'poStatus'])
                ->orderBy('id')
                ->lazy(200)
                ->each(function (SheetRow $row) use (&$rows, $columns): void {
                    $rows[] = self::exportRow($row, $columns);
                });
        }

        Xlsx::write($path, [self::excelName($sheet) => $rows]);

        return $path;
    }

    public static function downloadName(string $sheet, Template $template, bool $blank = false): string
    {
        $base = preg_replace('/[^\pL\pN]+/u', '-', $template->label) ?: self::excelName($sheet);
        $suffix = $blank ? '-plantilla' : '';

        return trim($base.$suffix, '-').'.xlsx';
    }

    /** @param  list<array{key: string, header: string, aliases: list<string>}>  $columns
     * @return list<mixed>
     */
    private static function exportProject(Project $project, array $columns): array
    {
        $values = [
            'item' => $project->item_number,
            'payment' => $project->paymentStatus?->name,
            'status' => $project->status?->name,
            'building' => $project->building?->name,
            'project' => $project->projectType?->name,
            'service' => $project->serviceType?->name,
            'description' => $project->description,
            'estimate' => $project->estimate_number,
            'start' => $project->start_date?->format('Y-m-d'),
            'end' => $project->end_date?->format('Y-m-d'),
            'invoice' => $project->invoice_number,
            'billing' => $project->billing_date?->format('Y-m-d'),
            'subtotal' => self::money($project->subtotal),
            'tax' => self::money($project->tax_value),
            'total' => self::money($project->total),
            'employer' => self::money($project->employer_payment),
            'operative' => self::money($project->operative_cost),
            'apply_tax' => null,
            'net' => self::money($project->net_income),
            'paid_on' => $project->payment_date?->format('Y-m-d'),
            'method' => $project->paymentMethod?->name,
            'receipt' => $project->receipt_number,
            'exempt' => $project->is_tax_exempt ? 'Apply' : 'No Apply',
            'certificate' => $project->certificateStatus?->name,
        ];

        return array_map(fn (array $column): mixed => $values[$column['key']] ?? null, $columns);
    }

    /** @param  list<array{key: string, header: string, aliases: list<string>}>  $columns
     * @return list<mixed>
     */
    private static function exportRow(SheetRow $row, array $columns): array
    {
        $values = [
            'status' => $row->status?->name,
            'building' => $row->building?->name,
            'service' => $row->serviceType?->name,
            'description' => $row->description,
            'invoice' => $row->invoice_number,
            'po_status' => $row->poStatus?->name,
            'po' => $row->po_number,
            'submission' => $row->submission_date?->format('Y-m-d'),
            'subtotal' => self::money($row->subtotal),
            'tax' => self::money($row->tax_value),
            'total' => self::money($row->total),
            'follow_up' => $row->follow_up_date?->format('Y-m-d'),
            'estimate' => $row->estimate_number,
            'comment' => $row->comment,
        ];

        return array_map(fn (array $column): mixed => $values[$column['key']] ?? null, $columns);
    }

    private static function money(?int $cents): ?float
    {
        return $cents === null ? null : (float) Money::toDecimal($cents);
    }

    private static function tempPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'wrx');

        if ($path === false) {
            throw new \RuntimeException('unwritable');
        }

        $xlsx = $path.'.xlsx';
        @unlink($path);

        return $xlsx;
    }

    /** @return list<array{key: string, header: string, aliases: list<string>}> */
    private static function projectColumns(): array
    {
        return [
            ['key' => 'item', 'header' => '# ITEM', 'aliases' => ['item', '#item', 'itemnumber']],
            ['key' => 'payment', 'header' => 'Payment Status', 'aliases' => ['paymentstatus']],
            ['key' => 'status', 'header' => 'Project Status', 'aliases' => ['projectstatus', 'status']],
            ['key' => 'building', 'header' => 'Building', 'aliases' => ['building', 'edificio']],
            ['key' => 'project', 'header' => 'Project', 'aliases' => ['project', 'typeofproject']],
            ['key' => 'service', 'header' => 'Type of service', 'aliases' => ['typeofservice', 'service']],
            ['key' => 'description', 'header' => 'DESCRIPTION', 'aliases' => ['description', 'descripcion']],
            ['key' => 'estimate', 'header' => '# Estimate', 'aliases' => ['estimate', '#estimate']],
            ['key' => 'start', 'header' => 'Start Date', 'aliases' => ['startdate']],
            ['key' => 'end', 'header' => 'Final Date', 'aliases' => ['finaldate', 'enddate']],
            ['key' => 'invoice', 'header' => '# Invoice', 'aliases' => ['invoice', '#invoice']],
            ['key' => 'billing', 'header' => 'Billing date', 'aliases' => ['billingdate']],
            ['key' => 'subtotal', 'header' => 'Sub Total Invoice Value', 'aliases' => ['subtotalinvoicevalue', 'subtotal']],
            ['key' => 'tax', 'header' => 'Tax Value', 'aliases' => ['taxvalue']],
            ['key' => 'total', 'header' => 'Total Invoice Value', 'aliases' => ['totalinvoicevalue', 'total']],
            ['key' => 'employer', 'header' => 'Employer payment', 'aliases' => ['employerpayment']],
            ['key' => 'operative', 'header' => 'Operative cost', 'aliases' => ['operativecost']],
            ['key' => 'apply_tax', 'header' => 'Apply Tax value', 'aliases' => ['applytaxvalue']],
            ['key' => 'net', 'header' => 'Net Income', 'aliases' => ['netincome']],
            ['key' => 'paid_on', 'header' => 'Payment Date', 'aliases' => ['paymentdate']],
            ['key' => 'method', 'header' => 'Type of Payment', 'aliases' => ['typeofpayment']],
            ['key' => 'receipt', 'header' => 'Payment receipt #', 'aliases' => ['paymentreceipt', 'paymentreceipt#']],
            ['key' => 'exempt', 'header' => 'Tax exception', 'aliases' => ['taxexception']],
            ['key' => 'certificate', 'header' => 'Tax Exception Certificate Status', 'aliases' => ['taxexceptioncertificatestatus']],
        ];
    }

    /** @return list<array{key: string, header: string, aliases: list<string>}> */
    private static function rowColumns(): array
    {
        return [
            ['key' => 'status', 'header' => 'Status', 'aliases' => ['status']],
            ['key' => 'building', 'header' => 'Building', 'aliases' => ['building', 'edificio']],
            ['key' => 'service', 'header' => 'Type of service', 'aliases' => ['typeofservice', 'service']],
            ['key' => 'description', 'header' => 'Description', 'aliases' => ['description', 'descripcion']],
            ['key' => 'invoice', 'header' => '#invoice', 'aliases' => ['invoice', '#invoice']],
            ['key' => 'po_status', 'header' => 'PO Status', 'aliases' => ['postatus']],
            ['key' => 'po', 'header' => 'PO#', 'aliases' => ['po', 'po#']],
            ['key' => 'submission', 'header' => 'Submission Date', 'aliases' => ['submissiondate']],
            ['key' => 'subtotal', 'header' => 'Subtotal', 'aliases' => ['subtotal']],
            ['key' => 'tax', 'header' => 'Tax Value', 'aliases' => ['taxvalue']],
            ['key' => 'total', 'header' => 'Total Invoice Value', 'aliases' => ['totalinvoicevalue', 'total']],
            ['key' => 'follow_up', 'header' => 'Follow up Date', 'aliases' => ['followupdate']],
            ['key' => 'estimate', 'header' => 'Estimate', 'aliases' => ['estimate']],
            ['key' => 'comment', 'header' => 'Comment', 'aliases' => ['comment']],
        ];
    }
}
