<?php

use Wr\Core\Domain\AccessPolicy;
use Wr\Core\Domain\AlertDefinition;
use Wr\Core\Domain\AlertEvaluator;
use Wr\Core\Domain\Days;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Domain\InvoiceEvaluator;
use Wr\Core\Domain\InvoiceFacts;
use Wr\Core\Domain\NameNormalizer;
use Wr\Core\Domain\PaymentRules;
use Wr\Core\Domain\ProjectFacts;
use Wr\Core\Enums\AlertKind;
use Wr\Core\Enums\AlertSeverity;
use Wr\Core\Enums\CostType;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\Permission;
use Wr\Core\Enums\ProfitSign;
use Wr\Core\Enums\StatusEffect;

function d(string $date): DateTimeImmutable
{
    return Days::date($date);
}

beforeEach(function (): void {
    $this->evaluator = new InvoiceEvaluator;
    $this->today = d('2026-12-28');
});

it('counts delay from the billing date', function (): void {
    $metrics = $this->evaluator->evaluate(new InvoiceFacts(billingDate: d('2026-12-11')), $this->today);

    expect($metrics->delayDays)->toBe(17);
});

it('counts delay from the latest project end date when in progress', function (): void {
    $facts = new InvoiceFacts(
        paymentEffect: StatusEffect::InProgress,
        billingDate: d('2026-12-20'),
        projects: [
            new ProjectFacts(endDate: d('2026-12-01')),
            new ProjectFacts(endDate: d('2026-12-18')),
            new ProjectFacts,
        ],
    );

    expect($this->evaluator->evaluate($facts, $this->today)->delayDays)->toBe(10);
});

it('has no delay for paid, canceled or not applicable invoices', function (StatusEffect $effect): void {
    $facts = new InvoiceFacts(paymentEffect: $effect, billingDate: d('2026-12-01'), paymentDates: [d('2026-12-05')]);

    expect($this->evaluator->evaluate($facts, $this->today)->delayDays)->toBeNull();
})->with([StatusEffect::Paid, StatusEffect::Canceled, StatusEffect::NotApplicable]);

it('leaves delay and billing month empty without dates', function (): void {
    $metrics = $this->evaluator->evaluate(new InvoiceFacts, $this->today);

    expect($metrics->delayDays)->toBeNull()
        ->and($metrics->billingMonth)->toBeNull()
        ->and($this->evaluator->evaluate(new InvoiceFacts(paymentEffect: StatusEffect::InProgress, billingDate: d('2026-12-01')), $this->today)->delayDays)->toBeNull();
});

it('derives the billing month', function (): void {
    $project = new ProjectFacts(startDate: d('2026-11-30'));

    expect($this->evaluator->evaluate(new InvoiceFacts(billingDate: d('2026-12-02'), projects: [$project]), $this->today)->billingMonth)->toBe('2026-12')
        ->and($this->evaluator->evaluate(new InvoiceFacts(projects: [$project]), $this->today)->billingMonth)->toBe('2026-11')
        ->and($this->evaluator->evaluate(new InvoiceFacts(paymentEffect: StatusEffect::NotApplicable, billingDate: d('2026-12-02')), $this->today)->billingMonth)->toBeNull();
});

it('measures payment and completion times', function (): void {
    $facts = new InvoiceFacts(
        paymentEffect: StatusEffect::Paid,
        billingDate: d('2026-12-01'),
        total: 1000,
        paidAmount: 1000,
        paymentDates: [d('2026-12-03'), d('2026-12-11')],
    );
    $metrics = $this->evaluator->evaluate($facts, $this->today);

    expect($metrics->isPaid)->toBeTrue()
        ->and($metrics->daysToPay)->toBe(10)
        ->and($metrics->balance)->toBe(0)
        ->and((new ProjectFacts(startDate: d('2026-03-07'), endDate: d('2026-03-09')))->completionDays())->toBe(2);
});

it('counts calendar days across daylight saving changes', function (): void {
    $zone = new DateTimeZone('America/New_York');

    expect(Days::between(new DateTimeImmutable('2026-03-07 23:00', $zone), new DateTimeImmutable('2026-03-09 00:30', $zone)))->toBe(2);
});

it('tracks pending exemption certificates', function (): void {
    $pending = new InvoiceFacts(billingDate: d('2026-12-20'), isTaxExempt: true);
    $received = new InvoiceFacts(billingDate: d('2026-12-20'), isTaxExempt: true, certificateEffect: StatusEffect::Finished);

    expect($this->evaluator->evaluate($pending, $this->today)->certificatePendingDays)->toBe(8)
        ->and($this->evaluator->evaluate($received, $this->today)->certificatePendingDays)->toBeNull()
        ->and($this->evaluator->evaluate(new InvoiceFacts(isTaxExempt: true), $this->today)->certificatePendingDays)->toBeNull()
        ->and($this->evaluator->evaluate(new InvoiceFacts(billingDate: d('2026-12-20')), $this->today)->certificatePendingDays)->toBeNull();
});

it('flags finished projects without an invoice number', function (): void {
    $finished = [new ProjectFacts(StatusEffect::Finished)];

    expect($this->evaluator->evaluate(new InvoiceFacts(projects: $finished), $this->today)->missingInvoiceNumber)->toBeTrue()
        ->and($this->evaluator->evaluate(new InvoiceFacts(number: '23051', projects: $finished), $this->today)->missingInvoiceNumber)->toBeFalse();
});

it('classifies profit sign', function (): void {
    expect($this->evaluator->evaluate(new InvoiceFacts(subtotal: 100), $this->today)->profitSign)->toBe(ProfitSign::Positive)
        ->and($this->evaluator->evaluate(new InvoiceFacts, $this->today)->profitSign)->toBe(ProfitSign::Negative);
});

it('validates payments', function (): void {
    $rules = new PaymentRules;

    expect(fn () => $rules->assertCanPay(null, 1000, 0, 100))->toThrow(DomainRuleException::class, 'payment_requires_billing_date')
        ->and(fn () => $rules->assertCanPay(d('2026-12-01'), 1000, 900, 101))->toThrow(DomainRuleException::class, 'payment_exceeds_balance')
        ->and(fn () => $rules->assertCanPay(d('2026-12-01'), 1000, 0, 0))->toThrow(DomainRuleException::class, 'payment_must_be_positive')
        ->and($rules->isSettled(1000, 999))->toBeFalse()
        ->and($rules->isSettled(1000, 1000))->toBeTrue()
        ->and($rules->isSettled(0, 0))->toBeFalse();

    $rules->assertCanPay(d('2026-12-01'), 1000, 900, 100);
});

describe('alerts', function (): void {
    beforeEach(function (): void {
        $this->alerts = new AlertEvaluator([
            new AlertDefinition('15', AlertKind::PaymentDelay, AlertSeverity::Warning, '#FACC15', 15),
            new AlertDefinition('25', AlertKind::PaymentDelay, AlertSeverity::Critical, '#EF4444', 25),
            new AlertDefinition('5', AlertKind::CertificatePending, AlertSeverity::Warning, '#FACC15', 5),
            new AlertDefinition('8', AlertKind::CertificatePending, AlertSeverity::Critical, '#EF4444', 8),
            new AlertDefinition('number', AlertKind::FinishedWithoutInvoice, AlertSeverity::Critical, '#EF4444'),
            new AlertDefinition('loss', AlertKind::NegativeProfit, AlertSeverity::Warning, '#F472B6'),
        ]);
        $this->names = fn (array $alerts): array => array_map(fn (AlertDefinition $a) => $a->name, $alerts);
    });

    it('picks the most severe delay alert above the threshold', function (int $days, array $expected): void {
        $facts = new InvoiceFacts(billingDate: $this->today->modify("-{$days} days"), subtotal: 100);

        expect(($this->names)($this->alerts->forInvoice($this->evaluator->evaluate($facts, $this->today))))->toBe($expected);
    })->with([[15, []], [16, ['15']], [25, ['15']], [26, ['25']]]);

    it('evaluates certificate alerts', function (int $days, array $expected): void {
        $facts = new InvoiceFacts(
            paymentEffect: StatusEffect::Paid,
            billingDate: $this->today->modify("-{$days} days"),
            subtotal: 100,
            paymentDates: [$this->today],
            isTaxExempt: true,
        );

        expect(($this->names)($this->alerts->forInvoice($this->evaluator->evaluate($facts, $this->today))))->toBe($expected);
    })->with([[5, []], [6, ['5']], [9, ['8']]]);

    it('flags losses and missing invoice numbers', function (): void {
        $facts = new InvoiceFacts(
            subtotal: 100,
            costs: [['type' => CostType::Employee, 'amount' => 200]],
            projects: [new ProjectFacts(StatusEffect::Finished)],
        );

        expect(($this->names)($this->alerts->forInvoice($this->evaluator->evaluate($facts, $this->today))))->toBe(['number', 'loss'])
            ->and($this->alerts->forInvoice($this->evaluator->evaluate(new InvoiceFacts, $this->today)))->toBeEmpty()
            ->and(($this->names)($this->alerts->forUnbilledProject(new ProjectFacts(StatusEffect::Finished))))->toBe(['number']);
    });

    it('skips canceled invoices', function (): void {
        $facts = new InvoiceFacts(paymentEffect: StatusEffect::Canceled, costs: [['type' => CostType::Operative, 'amount' => 10]]);

        expect($this->alerts->forInvoice($this->evaluator->evaluate($facts, $this->today)))->toBeEmpty();
    });
});

it('normalizes catalog names', function (): void {
    expect(NameNormalizer::clean("  Paid \t"))->toBe('Paid')
        ->and(NameNormalizer::key('THE  ASHLAND'))->toBe(NameNormalizer::key('The Ashland'))
        ->and(NameNormalizer::key('Inspección'))->toBe('inspeccion')
        ->and(NameNormalizer::key('Glass/ Mirror Replacement'))->toBe(NameNormalizer::key('glass/mirror replacement'));
});

it('applies the default role hierarchy', function (): void {
    $super = AccessPolicy::for(DefaultRole::SuperAdmin);
    $admin = AccessPolicy::for(DefaultRole::Admin);
    $standard = AccessPolicy::for(DefaultRole::Standard);

    expect($super->canManageUser(DefaultRole::SuperAdmin->rank()))->toBeTrue()
        ->and($admin->canManageUser(DefaultRole::Standard->rank()))->toBeTrue()
        ->and($admin->canManageUser(DefaultRole::Admin->rank()))->toBeFalse()
        ->and($admin->canManageUser(DefaultRole::SuperAdmin->rank()))->toBeFalse()
        ->and($standard->canManageUser(1))->toBeFalse()
        ->and($standard->allows(Permission::OperationsEdit))->toBeTrue()
        ->and($standard->allows(Permission::OperationsDelete))->toBeFalse()
        ->and($standard->allows(Permission::CatalogsManage))->toBeFalse();
});
