<?php

declare(strict_types=1);

namespace Wr\Core\Sync;

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;
use Wr\Core\Models\Company;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\InvoiceItem;
use Wr\Core\Models\InvoiceTax;

/** Wire representation of synchronizable rows. */
final class RecordSerializer
{
    private const TIMESTAMPS = ['created_at', 'updated_at', 'deleted_at'];

    /** Every stored column of the row. */
    public static function row(Model $model): array
    {
        $row = [];

        foreach (array_keys($model->getAttributes()) as $column) {
            $row[$column] = self::value($model->getAttribute($column), in_array($column, self::TIMESTAMPS, true));
        }

        return $row;
    }

    /** Writable fields plus the children that belong to the same mutation. */
    public static function aggregate(Entity $entity, Model $model): array
    {
        $data = [];

        foreach ($entity->writableFields() as $field) {
            $data[$field] = match ($field) {
                'tax_ids' => $model instanceof Company ? $model->companyTaxes()->pluck('tax_id')->sort()->values()->all() : [],
                'items' => $model instanceof Invoice ? $model->items()->get()->map(fn (InvoiceItem $item): array => [
                    'id' => $item->id,
                    'project_id' => $item->project_id,
                    'building_id' => $item->building_id,
                    'service_type_id' => $item->service_type_id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                ])->all() : [],
                'taxes' => $model instanceof Invoice ? $model->taxes()->get()->map(fn (InvoiceTax $tax): array => [
                    'id' => $tax->id,
                    'tax_id' => $tax->tax_id,
                    'name' => $tax->name,
                    'rate' => $tax->rate,
                ])->all() : [],
                default => self::value($model->getAttribute($field)),
            };
        }

        return $data;
    }

    public static function value(mixed $value, bool $timestamp = false): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface && $timestamp => DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            default => $value,
        };
    }
}
