<?php

declare(strict_types=1);

namespace Wr\Core\Enums;

enum StatusScope: string
{
    use HasLabel;

    case Project = 'project';
    case Payment = 'payment';
    case PurchaseOrder = 'po';
    case Certificate = 'certificate';

    /** @return list<StatusEffect> */
    public function allowedEffects(): array
    {
        return match ($this) {
            self::Project => [StatusEffect::Finished, StatusEffect::InProgress, StatusEffect::Canceled, StatusEffect::None],
            self::Payment => [StatusEffect::Paid, StatusEffect::InProgress, StatusEffect::NotApplicable, StatusEffect::Canceled, StatusEffect::None],
            self::PurchaseOrder => [StatusEffect::Finished, StatusEffect::NotApplicable, StatusEffect::None],
            self::Certificate => [StatusEffect::Finished, StatusEffect::None],
        };
    }
}
