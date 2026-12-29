<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Navigation;
use App\Support\RecordWriter;
use App\Support\SheetWorkbook;
use App\Support\Templates;
use App\Support\Xlsx;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Wr\Core\Actions\SaveCatalog;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Domain\Money;
use Wr\Core\Domain\NameNormalizer;
use Wr\Core\Domain\SheetTotals;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Building;
use Wr\Core\Models\BuildingAlias;
use Wr\Core\Models\Company;
use Wr\Core\Models\PaymentMethod;
use Wr\Core\Models\Project;
use Wr\Core\Models\ProjectType;
use Wr\Core\Models\ServiceType;
use Wr\Core\Models\SheetRow;
use Wr\Core\Models\Status;
use Wr\Core\Models\Tax;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Operation;
use Wr\Core\Validation\CatalogScope;
use Wr\Core\Validation\Validate;

final class SheetImporter
{
    private const ALIASES = [
        'extwindowclenaing' => 'extwindowcleaning',
        'ext. window clenaing' => 'ext. window cleaning',
        'glass/mirrorreplacement' => 'glass/mirrorreplacement',
        'followup' => 'follow-up',
        'follow-up' => 'follow-up',
        'notsystem' => 'notinsystem',
        'pendingpo' => 'pendingpo#',
        'pendingpo#' => 'pendingpo#',
        'banktransfer' => 'banktransfer',
        'noapply' => 'noapply',
        'inprocess' => 'inprocess',
    ];

    /** @var array<string, array<string, string>> */
    private array $catalogs = [];

    /** @var array<string, array<string, true>> */
    private array $active = [];

    /** @var array<string, array{id: string, company_id: ?string}> */
    private array $buildings = [];

    /** @var array<string, ?string> */
    private array $buildingCompanies = [];

    private ?string $defaultCompanyId = null;

    private ?string $sheetCompanyId = null;

    public function __construct(
        private RecordWriter $writer,
        private SaveCatalog $saveCatalog,
    ) {}

    /**
     * @return array{created: int, skipped: int, errors: list<array{row: int, message: string}>}
     */
    public function import(string $sheet, string $path, bool $replace): array
    {
        Templates::bind($sheet);
        $template = Templates::current($sheet);

        if ($template === null) {
            throw ValidationException::withMessages(['importFile' => __('ui.transfer.need_template')]);
        }

        $this->writer->authorize(
            $sheet === 'projects' ? Entity::Projects : Entity::SheetRows,
            Operation::Create,
        );
        $this->warm();

        $rows = $this->sheetRows($sheet, $path);
        $header = $this->header($sheet, $rows);

        if ($header === null) {
            throw ValidationException::withMessages(['importFile' => __('ui.transfer.bad_headers')]);
        }

        [$headerRow, $map] = $header;
        $parsed = [];
        $errors = [];
        $skipped = 0;

        foreach ($rows as $row) {
            if ($row['row'] <= $headerRow) {
                continue;
            }

            $values = $this->values($map, $row['cells']);

            if ($this->blank($sheet, $values)) {
                $skipped++;

                continue;
            }

            try {
                $parsed[] = [
                    'row' => $row['row'],
                    'data' => $this->validated($sheet, $this->payload($sheet, $values)),
                    'item' => $values['item'] ?? null,
                ];
            } catch (ValidationException $exception) {
                $errors[] = ['row' => $row['row'], 'message' => collect($exception->errors())->flatten()->first() ?? __('ui.transfer.invalid_row')];
            } catch (DomainRuleException $exception) {
                $errors[] = ['row' => $row['row'], 'message' => $exception->translated()];
            }
        }

        if ($parsed === [] && $errors !== []) {
            return ['created' => 0, 'skipped' => $skipped, 'errors' => $errors];
        }

        $created = DB::transaction(function () use ($sheet, $replace, $parsed): int {
            if ($replace) {
                $this->clear($sheet);
            }

            return $this->insert($sheet, $parsed);
        });

        return ['created' => $created, 'skipped' => $skipped, 'errors' => $errors];
    }

    /**
     * @return list<array{row: int, cells: array<int, string>}>
     */
    private function sheetRows(string $sheet, string $path): array
    {
        try {
            $book = Xlsx::read($path, SheetWorkbook::excelName($sheet));
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['importFile' => __('ui.transfer.unreadable')]);
        }

        $wanted = NameNormalizer::key(SheetWorkbook::excelName($sheet));

        foreach ($book as $name => $rows) {
            if (NameNormalizer::key($name) === $wanted) {
                return $rows;
            }
        }

        if (count($book) === 1) {
            return array_values($book)[0];
        }

        throw ValidationException::withMessages(['importFile' => __('ui.transfer.missing_sheet', ['sheet' => SheetWorkbook::excelName($sheet)])]);
    }

    /**
     * @param  list<array{row: int, cells: array<int, string>}>  $rows
     * @return array{0: int, 1: array<int, string>}|null
     */
    private function header(string $sheet, array $rows): ?array
    {
        $columns = SheetWorkbook::columns($sheet);

        foreach ($rows as $row) {
            if ($row['row'] > 20) {
                break;
            }

            $map = [];

            foreach ($row['cells'] as $index => $label) {
                $key = $this->columnKey($columns, $label);

                if ($key !== null) {
                    $map[$index] = $key;
                }
            }

            $needed = $sheet === 'projects' ? ['status', 'building', 'invoice'] : ['status', 'invoice', 'subtotal'];
            $hits = count(array_intersect($needed, $map));

            if ($hits >= 2 && count($map) >= 4) {
                return [$row['row'], $map];
            }
        }

        return null;
    }

    /** @param  list<array{key: string, header: string, aliases: list<string>}>  $columns */
    private function columnKey(array $columns, string $label): ?string
    {
        $normalized = $this->token($label);

        foreach ($columns as $column) {
            if ($normalized === $this->token($column['header']) || in_array($normalized, $column['aliases'], true)) {
                return $column['key'];
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $map
     * @param  array<int, string>  $cells
     * @return array<string, string>
     */
    private function values(array $map, array $cells): array
    {
        $values = [];

        foreach ($map as $index => $key) {
            if (isset($cells[$index])) {
                $values[$key] = $cells[$index];
            }
        }

        return $values;
    }

    /** @param  array<string, string>  $values */
    private function blank(string $sheet, array $values): bool
    {
        $ignore = $sheet === 'projects' ? ['item'] : [];

        foreach ($values as $key => $value) {
            if (! in_array($key, [...$ignore, ...SheetWorkbook::CALCULATED], true) && trim($value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, mixed>
     */
    private function payload(string $sheet, array $values): array
    {
        return $sheet === 'projects' ? $this->projectPayload($values) : $this->rowPayload($sheet, $values);
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, mixed>
     */
    private function projectPayload(array $values): array
    {
        $buildingId = $this->building($values['building'] ?? null, null);
        $companyId = $this->companyFor($buildingId);
        $paidOn = $this->date($values['paid_on'] ?? null, 'payment_date');
        $payment = $this->status(StatusScope::Payment, $values['payment'] ?? null, false);

        if ($paidOn !== null) {
            $payment = $this->status(StatusScope::Payment, 'Paid', true);
        }

        $status = $this->status(StatusScope::Project, $values['status'] ?? null, true)
            ?? $this->status(StatusScope::Project, 'Estimate', true);

        return [
            'company_id' => $companyId,
            'building_id' => $buildingId,
            'project_type_id' => $this->named(ProjectType::class, $values['project'] ?? null),
            'service_type_id' => $this->named(ServiceType::class, $values['service'] ?? null),
            'status_id' => $status,
            'payment_status_id' => $payment,
            'description' => $this->text($values['description'] ?? null),
            'estimate_number' => $this->text($values['estimate'] ?? null),
            'start_date' => $this->date($values['start'] ?? null, 'start_date'),
            'end_date' => $this->date($values['end'] ?? null, 'end_date'),
            'invoice_number' => $this->text($values['invoice'] ?? null),
            'billing_date' => $this->date($values['billing'] ?? null, 'billing_date'),
            'subtotal' => $this->money($values['subtotal'] ?? null, 'subtotal'),
            'employer_payment' => $this->money($values['employer'] ?? null, 'employer_payment'),
            'operative_cost' => $this->money($values['operative'] ?? null, 'operative_cost'),
            'payment_date' => $paidOn,
            'payment_method_id' => $this->named(PaymentMethod::class, $values['method'] ?? null),
            'receipt_number' => $this->text($values['receipt'] ?? null),
            'is_tax_exempt' => $this->exempt($values['exempt'] ?? null),
            'certificate_status_id' => $this->status(StatusScope::Certificate, $values['certificate'] ?? null, false),
        ];
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, mixed>
     */
    private function rowPayload(string $sheet, array $values): array
    {
        $companyId = $this->sheetCompanyId ??= Navigation::companyId($sheet === 'avalon' ? 'Avalon' : 'Brookfield Properties');

        return [
            'status_id' => $this->status(StatusScope::Payment, $values['status'] ?? null, false),
            'building_id' => $this->building($values['building'] ?? null, $companyId),
            'service_type_id' => $this->named(ServiceType::class, $values['service'] ?? null),
            'description' => $this->text($values['description'] ?? null),
            'invoice_number' => $this->text($values['invoice'] ?? null),
            'po_status_id' => $this->status(StatusScope::PurchaseOrder, $values['po_status'] ?? null, false),
            'po_number' => $this->text($values['po'] ?? null),
            'submission_date' => $this->date($values['submission'] ?? null, 'submission_date'),
            'subtotal' => $this->money($values['subtotal'] ?? null, 'subtotal'),
            'follow_up_date' => $this->date($values['follow_up'] ?? null, 'follow_up_date'),
            'estimate_number' => $this->text($values['estimate'] ?? null),
            'comment' => $this->text($values['comment'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(string $sheet, array $data): array
    {
        $data = Validate::normalize($data);

        if ($sheet === 'projects') {
            $this->requireId($data['company_id'] ?? null, 'companies', 'company_id');
            $this->optionalId($data['building_id'] ?? null, 'buildings', 'building_id');
            $this->optionalId($data['project_type_id'] ?? null, 'project_types', 'project_type_id');
            $this->optionalId($data['service_type_id'] ?? null, 'service_types', 'service_type_id');
            $this->requireId($data['status_id'] ?? null, 'status:'.StatusScope::Project->value, 'status_id');
            $this->optionalId($data['payment_status_id'] ?? null, 'status:'.StatusScope::Payment->value, 'payment_status_id');
            $this->optionalId($data['payment_method_id'] ?? null, 'payment_methods', 'payment_method_id');
            $this->optionalId($data['certificate_status_id'] ?? null, 'status:'.StatusScope::Certificate->value, 'certificate_status_id');
            $this->textLimit($data['description'] ?? null, 5000, 'description');
            $this->textLimit($data['estimate_number'] ?? null, 50, 'estimate_number');
            $this->textLimit($data['invoice_number'] ?? null, 50, 'invoice_number');
            $this->textLimit($data['receipt_number'] ?? null, 50, 'receipt_number');
            $this->validDate($data['start_date'] ?? null, 'start_date');
            $this->validDate($data['end_date'] ?? null, 'end_date');
            $this->validDate($data['billing_date'] ?? null, 'billing_date');
            $this->validDate($data['payment_date'] ?? null, 'payment_date');
            $this->amount($data['subtotal'] ?? null, 'subtotal');
            $this->amount($data['employer_payment'] ?? null, 'employer_payment');
            $this->amount($data['operative_cost'] ?? null, 'operative_cost');

            if (is_string($data['start_date'] ?? null) && is_string($data['end_date'] ?? null) && $data['end_date'] < $data['start_date']) {
                throw ValidationException::withMessages(['end_date' => __('wr::errors.end_before_start')]);
            }

            $data['is_tax_exempt'] = (bool) ($data['is_tax_exempt'] ?? false);

            return $data;
        }

        $this->optionalId($data['status_id'] ?? null, 'status:'.StatusScope::Payment->value, 'status_id');
        $this->optionalId($data['building_id'] ?? null, 'buildings', 'building_id');
        $this->optionalId($data['service_type_id'] ?? null, 'service_types', 'service_type_id');
        $this->optionalId($data['po_status_id'] ?? null, 'status:'.StatusScope::PurchaseOrder->value, 'po_status_id');
        $this->textLimit($data['description'] ?? null, 5000, 'description');
        $this->textLimit($data['invoice_number'] ?? null, 50, 'invoice_number');
        $this->textLimit($data['po_number'] ?? null, 50, 'po_number');
        $this->textLimit($data['estimate_number'] ?? null, 50, 'estimate_number');
        $this->textLimit($data['comment'] ?? null, 5000, 'comment');
        $this->validDate($data['submission_date'] ?? null, 'submission_date');
        $this->validDate($data['follow_up_date'] ?? null, 'follow_up_date');
        $this->amount($data['subtotal'] ?? null, 'subtotal');

        return $data;
    }

    /** @param  list<mixed>  $ids
     * @return array<string, true>
     */
    private function idMap(array $ids): array
    {
        $map = [];

        foreach ($ids as $id) {
            $map[(string) $id] = true;
        }

        return $map;
    }

    private function requireId(mixed $id, string $bucket, string $field): void
    {
        if (! is_string($id) || $id === '') {
            throw ValidationException::withMessages([$field => __('ui.transfer.invalid_row')]);
        }

        $this->optionalId($id, $bucket, $field);
    }

    private function optionalId(mixed $id, string $bucket, string $field): void
    {
        if ($id === null || $id === '') {
            return;
        }

        if (! is_string($id) || ! Str::isUuid($id) || ! isset($this->active[$bucket][$id])) {
            throw ValidationException::withMessages([$field => __('ui.transfer.invalid_row')]);
        }
    }

    private function textLimit(mixed $value, int $max, string $field): void
    {
        if ($value === null) {
            return;
        }

        if (! is_string($value) || mb_strlen($value) > $max) {
            throw ValidationException::withMessages([$field => __('ui.transfer.invalid_row')]);
        }
    }

    private function validDate(mixed $value, string $field): void
    {
        if ($value === null) {
            return;
        }

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([$field => __('ui.transfer.invalid_date')]);
        }
    }

    private function amount(mixed $value, string $field): void
    {
        if ($value === null) {
            return;
        }

        if (! is_int($value) || $value < 0 || $value > Money::MAX) {
            throw ValidationException::withMessages([$field => __('ui.transfer.invalid_amount')]);
        }
    }

    /** @param  list<array{row: int, data: array<string, mixed>, item: ?string}>  $parsed */
    private function insert(string $sheet, array $parsed): int
    {
        if ($parsed === []) {
            return 0;
        }

        $now = now();
        $templateId = CatalogScope::records();
        $chunk = [];
        $count = 0;
        $nextItem = $sheet === 'projects'
            ? ((int) Project::withoutGlobalScopes()->withTrashed()->where('template_id', $templateId)->max('item_number'))
            : 0;

        foreach ($parsed as $item) {
            $row = $item['data'];
            $row['id'] = (string) Str::uuid7();
            $row['template_id'] = $templateId;
            $row['version'] = 0;
            $row['created_at'] = $now;
            $row['updated_at'] = $now;

            if ($sheet === 'projects') {
                $row += SheetTotals::forProject(
                    isset($row['subtotal']) ? (int) $row['subtotal'] : null,
                    (bool) ($row['is_tax_exempt'] ?? false),
                    (int) ($row['employer_payment'] ?? 0),
                    (int) ($row['operative_cost'] ?? 0),
                );
                $row['is_tax_exempt'] = (int) (bool) ($row['is_tax_exempt'] ?? false);
                $itemNumber = $this->itemNumber($item['item']);
                $row['item_number'] = $itemNumber ?? ++$nextItem;
                $nextItem = max($nextItem, (int) $row['item_number']);
            } else {
                $row += SheetTotals::forRow(isset($row['subtotal']) ? (int) $row['subtotal'] : null);
            }

            $chunk[] = $row;
            $count++;

            if (count($chunk) === 250) {
                DB::table($sheet === 'projects' ? 'projects' : 'sheet_rows')->insert($chunk);
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            DB::table($sheet === 'projects' ? 'projects' : 'sheet_rows')->insert($chunk);
        }

        return $count;
    }

    private function itemNumber(?string $item): ?int
    {
        if ($item === null) {
            return null;
        }

        $digits = preg_replace('/\.0+$/', '', $item) ?? '';

        return ctype_digit($digits) ? (int) $digits : null;
    }

    private function clear(string $sheet): void
    {
        $query = $sheet === 'projects' ? Project::query() : SheetRow::query();
        $query->update(['deleted_at' => now(), 'updated_at' => now()]);
    }

    private function warm(): void
    {
        $this->catalogs = [];
        $this->sheetCompanyId = null;
        $this->active = [
            'companies' => $this->idMap(Company::query()->where('is_active', true)->pluck('id')->all()),
            'buildings' => $this->idMap(Building::query()->where('is_active', true)->pluck('id')->all()),
            'project_types' => $this->idMap(ProjectType::query()->where('is_active', true)->pluck('id')->all()),
            'service_types' => $this->idMap(ServiceType::query()->where('is_active', true)->pluck('id')->all()),
            'payment_methods' => $this->idMap(PaymentMethod::query()->where('is_active', true)->pluck('id')->all()),
        ];

        foreach (StatusScope::cases() as $scope) {
            $this->active['status:'.$scope->value] = $this->idMap(
                Status::query()->where('scope', $scope->value)->where('is_active', true)->pluck('id')->all(),
            );
        }

        $this->buildings = [];
        $this->buildingCompanies = [];
        $byId = [];

        foreach (Building::query()->get(['id', 'normalized_name', 'company_id']) as $building) {
            $entry = [
                'id' => (string) $building->id,
                'company_id' => $building->company_id !== null ? (string) $building->company_id : null,
            ];
            $this->buildings[(string) $building->normalized_name] = $entry;
            $this->buildingCompanies[$entry['id']] = $entry['company_id'];
            $byId[$entry['id']] = $entry;
        }

        foreach (BuildingAlias::query()->get(['building_id', 'normalized_alias']) as $alias) {
            $entry = $byId[(string) $alias->building_id] ?? null;

            if ($entry !== null) {
                $this->buildings[(string) $alias->normalized_alias] = $entry;
            }
        }

        $this->defaultCompanyId = Company::query()
            ->where('normalized_name', NameNormalizer::key('WR General Contractor'))
            ->value('id');
        $this->defaultCompanyId = is_string($this->defaultCompanyId) ? $this->defaultCompanyId : null;
    }

    private function companyFor(?string $buildingId): string
    {
        $companyId = $buildingId !== null ? ($this->buildingCompanies[$buildingId] ?? null) : null;

        if (is_string($companyId) && $companyId !== '') {
            return $companyId;
        }

        if (is_string($this->defaultCompanyId) && $this->defaultCompanyId !== '') {
            return $this->defaultCompanyId;
        }

        $created = $this->saveCatalog->handle(Company::class, [
            'name' => 'WR General Contractor',
            'charges_tax' => true,
            'tax_ids' => Tax::query()->pluck('id')->all(),
        ]);
        $this->defaultCompanyId = $created->id;
        $this->active['companies'][$created->id] = true;

        return $created->id;
    }

    private function building(?string $name, ?string $companyId): ?string
    {
        $name = $this->text($name);

        if ($name === null || strcasecmp($name, 'LIMIT') === 0) {
            return null;
        }

        $key = NameNormalizer::key($name);

        if (isset($this->buildings[$key])) {
            return $this->buildings[$key]['id'];
        }

        $created = $this->saveCatalog->handle(Building::class, [
            'name' => $name,
            'company_id' => $companyId,
        ]);
        $this->buildings[$key] = [
            'id' => (string) $created->id,
            'company_id' => $created->company_id !== null ? (string) $created->company_id : $companyId,
        ];
        $this->buildingCompanies[(string) $created->id] = $this->buildings[$key]['company_id'];
        $this->active['buildings'][(string) $created->id] = true;

        return (string) $created->id;
    }

    /** @param  class-string<ProjectType|ServiceType|PaymentMethod>  $class */
    private function named(string $class, ?string $name): ?string
    {
        $name = $this->text($name);

        if ($name === null || strcasecmp($name, 'LIMIT') === 0) {
            return null;
        }

        $id = $this->lookup($class, $name);

        if ($id !== null) {
            return $id;
        }

        $created = $this->saveCatalog->handle($class, ['name' => $name]);
        $this->catalogs[$class.'|'][$this->token($name)] = (string) $created->id;
        $bucket = match ($class) {
            ProjectType::class => 'project_types',
            ServiceType::class => 'service_types',
            default => 'payment_methods',
        };
        $this->active[$bucket][(string) $created->id] = true;

        return (string) $created->id;
    }

    private function status(StatusScope $scope, ?string $name, bool $required): ?string
    {
        $name = $this->text($name);

        if ($name === null) {
            if ($required) {
                throw ValidationException::withMessages(['status_id' => __('ui.transfer.missing_status')]);
            }

            return null;
        }

        $id = $this->lookup(Status::class, $name, $scope->value);

        if ($id === null) {
            throw ValidationException::withMessages(['status_id' => __('ui.transfer.unknown_status', ['name' => $name])]);
        }

        return $id;
    }

    private function lookup(string $class, string $name, ?string $scope = null): ?string
    {
        $cacheKey = $class.'|'.($scope ?? '');

        if (! isset($this->catalogs[$cacheKey])) {
            $query = $class::query();

            if ($scope !== null) {
                $query->where('scope', $scope);
            }

            $this->catalogs[$cacheKey] = $query->get(['id', 'name'])
                ->mapWithKeys(fn ($row): array => [$this->token($row->name) => $row->id])
                ->all();
        }

        $token = $this->token($name);
        $alias = self::ALIASES[$token] ?? $token;

        return $this->catalogs[$cacheKey][$this->token($alias)] ?? null;
    }

    private function money(?string $value, string $field): ?int
    {
        $value = $this->text($value);

        if ($value === null) {
            return null;
        }

        $value = str_replace(['$', ',', ' '], '', $value);

        if (! is_numeric($value)) {
            throw ValidationException::withMessages([$field => __('ui.transfer.invalid_amount')]);
        }

        return Money::assertValid(Money::fromDecimal(number_format(round((float) $value, 2), 2, '.', '')));
    }

    private function date(?string $value, string $field): ?string
    {
        $value = $this->text($value);

        if ($value === null) {
            return null;
        }

        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            return (new \DateTimeImmutable('1899-12-30'))->modify('+'.(int) $value.' days')->format('Y-m-d');
        }

        foreach (['Y-m-d', 'm/d/Y', 'n/j/Y', 'd/m/Y', 'm-d-Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);

            if ($date instanceof \DateTimeImmutable) {
                return $date->format('Y-m-d');
            }
        }

        throw ValidationException::withMessages([$field => __('ui.transfer.invalid_date')]);
    }

    private function exempt(?string $value): bool
    {
        $token = $this->token((string) $value);

        return in_array($token, ['apply', 'yes', 'si', 'true', '1'], true);
    }

    private function text(?string $value): ?string
    {
        $value = $value === null ? null : NameNormalizer::clean($value);

        return $value === null || $value === '' ? null : $value;
    }

    private function token(string $value): string
    {
        $key = NameNormalizer::key($value);
        $key = str_replace(['.', ',', '#'], ['', '', '#'], $key);

        return preg_replace('/[^a-z0-9#\/]+/', '', $key) ?? $key;
    }
}
