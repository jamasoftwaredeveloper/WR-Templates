<?php

declare(strict_types=1);

namespace Wr\Core\Enums;

enum AlertKind: string
{
    use HasLabel;

    case PaymentDelay = 'payment_delay';
    case CertificatePending = 'certificate_pending';
    case FinishedWithoutInvoice = 'finished_without_invoice';
    case NegativeProfit = 'negative_profit';

    public function usesThreshold(): bool
    {
        return $this === self::PaymentDelay || $this === self::CertificatePending;
    }
}
