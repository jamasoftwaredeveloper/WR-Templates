<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Wr\Core\Domain\AlertDefinition;
use Wr\Core\Domain\AlertEvaluator;
use Wr\Core\Enums\AlertKind;
use Wr\Core\Enums\AlertSeverity;

class AlertRule extends CatalogModel
{
    protected $fillable = ['name', 'kind', 'threshold_days', 'color', 'severity', 'is_active'];

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'kind' => AlertKind::class,
            'severity' => AlertSeverity::class,
            'threshold_days' => 'integer',
        ];
    }

    public static function evaluator(): AlertEvaluator
    {
        return new AlertEvaluator(self::query()->active()->get()->map(fn (self $rule): AlertDefinition => new AlertDefinition(
            name: $rule->name,
            kind: $rule->kind,
            severity: $rule->severity,
            color: $rule->color,
            thresholdDays: $rule->threshold_days,
            id: $rule->getKey(),
        ))->all());
    }

    public function usageReferences(): array
    {
        return [];
    }
}
