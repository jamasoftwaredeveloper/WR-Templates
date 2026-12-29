<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use DateTimeImmutable;
use Wr\Core\Enums\StatusEffect;

final readonly class ProjectFacts
{
    public function __construct(
        public StatusEffect $effect = StatusEffect::None,
        public ?DateTimeImmutable $startDate = null,
        public ?DateTimeImmutable $endDate = null,
        public ?string $id = null,
    ) {}

    public function completionDays(): ?int
    {
        return $this->startDate && $this->endDate ? Days::between($this->startDate, $this->endDate) : null;
    }
}
