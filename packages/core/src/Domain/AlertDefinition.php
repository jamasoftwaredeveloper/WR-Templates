<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use Wr\Core\Enums\AlertKind;
use Wr\Core\Enums\AlertSeverity;

final readonly class AlertDefinition
{
    public function __construct(
        public string $name,
        public AlertKind $kind,
        public AlertSeverity $severity,
        public string $color,
        public ?int $thresholdDays = null,
        public ?string $id = null,
    ) {
        if ($kind->usesThreshold() && $thresholdDays === null) {
            throw new DomainRuleException('alert_requires_threshold');
        }
    }
}
