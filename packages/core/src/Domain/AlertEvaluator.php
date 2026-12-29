<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use Wr\Core\Enums\AlertKind;
use Wr\Core\Enums\StatusEffect;

/** Returns at most the most severe triggered alert of each kind. */
final class AlertEvaluator
{
    /** @param iterable<AlertDefinition> $rules */
    public function __construct(private readonly iterable $rules) {}

    /** @return list<AlertDefinition> */
    public function forInvoice(InvoiceMetrics $metrics): array
    {
        if ($metrics->isCanceled) {
            return [];
        }

        return $this->collect(fn (AlertDefinition $rule): bool => match ($rule->kind) {
            AlertKind::PaymentDelay => $metrics->delayDays !== null && $metrics->delayDays > $rule->thresholdDays,
            AlertKind::CertificatePending => $metrics->certificatePendingDays !== null && $metrics->certificatePendingDays > $rule->thresholdDays,
            AlertKind::FinishedWithoutInvoice => $metrics->missingInvoiceNumber,
            AlertKind::NegativeProfit => $metrics->netProfit < 0,
        });
    }

    /**
     * Alerts for a project that is not attached to any invoice.
     *
     * @return list<AlertDefinition>
     */
    public function forUnbilledProject(ProjectFacts $project): array
    {
        return $this->collect(fn (AlertDefinition $rule): bool => $rule->kind === AlertKind::FinishedWithoutInvoice
            && $project->effect === StatusEffect::Finished);
    }

    /** @return list<AlertDefinition> */
    private function collect(callable $triggers): array
    {
        /** @var array<string, AlertDefinition> $chosen */
        $chosen = [];

        foreach ($this->rules as $rule) {
            if (! $triggers($rule)) {
                continue;
            }

            $current = $chosen[$rule->kind->value] ?? null;

            if ($current === null || $this->outranks($rule, $current)) {
                $chosen[$rule->kind->value] = $rule;
            }
        }

        return array_values($chosen);
    }

    private function outranks(AlertDefinition $candidate, AlertDefinition $current): bool
    {
        return [$candidate->severity->rank(), $candidate->thresholdDays ?? 0]
            > [$current->severity->rank(), $current->thresholdDays ?? 0];
    }
}
