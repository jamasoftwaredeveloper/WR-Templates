<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use DateTimeInterface;

final class PaymentRules
{
    public function assertCanPay(?DateTimeInterface $billingDate, int $total, int $alreadyPaid, int $amount): void
    {
        if ($billingDate === null) {
            throw new DomainRuleException('payment_requires_billing_date');
        }

        if (Money::assertValid($amount) === 0) {
            throw new DomainRuleException('payment_must_be_positive');
        }

        if ($amount > $total - $alreadyPaid) {
            throw new DomainRuleException('payment_exceeds_balance');
        }
    }

    public function balance(int $total, int $paid): int
    {
        return max(0, $total - $paid);
    }

    /** An invoice is paid once its payments cover the total. */
    public function isSettled(int $total, int $paid): bool
    {
        return $paid > 0 && $paid >= $total;
    }
}
