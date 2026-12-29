<?php

declare(strict_types=1);

namespace Wr\Core\Enums;

enum AlertSeverity: string
{
    use HasLabel;

    case Warning = 'warning';
    case Critical = 'critical';

    public function rank(): int
    {
        return match ($this) {
            self::Warning => 1,
            self::Critical => 2,
        };
    }
}
