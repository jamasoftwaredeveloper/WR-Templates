<?php

use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Domain\InvoiceCalculator;
use Wr\Core\Domain\InvoiceLine;
use Wr\Core\Domain\Money;
use Wr\Core\Domain\Quantity;
use Wr\Core\Domain\TaxDefinition;
use Wr\Core\Domain\TaxRate;
use Wr\Core\Enums\CostType;

beforeEach(function (): void {
    $this->calculator = new InvoiceCalculator;
    $this->tax = new TaxDefinition('Sales tax', TaxRate::fromPercent('8.875'));
});

it('matches the WR GENERAL sample invoice', function (): void {
    $totals = $this->calculator->totals([new InvoiceLine(4000)], taxes: [$this->tax]);

    expect($totals->subtotal)->toBe(4000)
        ->and($totals->taxTotal)->toBe(355)
        ->and($totals->total)->toBe(4355);
});

it('matches the Avalon totals', function (): void {
    $values = [...array_fill(0, 10, 5700), ...array_fill(0, 4, 2200), 8200, 8200, 55480];
    $lines = array_map(fn (int $value): InvoiceLine => new InvoiceLine($value), $values);

    $totals = $this->calculator->totals($lines, taxes: [$this->tax]);

    expect($totals->subtotal)->toBe(137680)
        ->and($totals->taxTotal)->toBe(12219)
        ->and($totals->total)->toBe(149899);
});

it('rounds each tax half up to the cent', function (int $base, int $rate, int $expected): void {
    expect(TaxRate::apply($base, $rate))->toBe($expected);
})->with([
    [5700, 8875, 506],
    [2200, 8875, 195],
    [1, 50000, 1],
    [1, 49999, 0],
    [0, 8875, 0],
    [Money::MAX, TaxRate::FULL, Money::MAX],
]);

it('applies several taxes on the discounted subtotal without compounding', function (): void {
    $totals = $this->calculator->totals(
        [new InvoiceLine(10000)],
        discount: 2000,
        taxes: [$this->tax, new TaxDefinition('Other', 5000)],
    );

    expect($totals->taxableBase())->toBe(8000)
        ->and(array_map(fn ($tax) => $tax->amount, $totals->taxes))->toBe([710, 400])
        ->and($totals->total)->toBe(9110);
});

it('equals the subtotal when no tax applies', function (): void {
    expect($this->calculator->totals([new InvoiceLine(5000)])->total)->toBe(5000);

    $exempt = $this->calculator->totals([new InvoiceLine(5000)], taxes: [$this->tax], applyTaxes: false);

    expect($exempt->taxTotal)->toBe(0)->and($exempt->total)->toBe(5000);
});

it('supports fractional quantities', function (): void {
    expect((new InvoiceLine(1000, Quantity::fromDecimal('2.5')))->subtotal())->toBe(2500)
        ->and((new InvoiceLine(333, Quantity::fromDecimal('1.5')))->subtotal())->toBe(500)
        ->and(fn () => (new InvoiceLine(Money::MAX, Quantity::MAX))->subtotal())->toThrow(DomainRuleException::class);
});

it('rejects invalid amounts', function (Closure $action, string $key): void {
    expect($action)->toThrow(DomainRuleException::class, $key);
})->with([
    'discount over subtotal' => [fn () => (new InvoiceCalculator)->totals([new InvoiceLine(100)], 101), 'discount_exceeds_subtotal'],
    'negative discount' => [fn () => (new InvoiceCalculator)->totals([new InvoiceLine(100)], -1), 'negative_amount'],
    'negative price' => [fn () => new InvoiceLine(-1), 'negative_amount'],
    'zero quantity' => [fn () => new InvoiceLine(100, 0), 'invalid_quantity'],
    'tax above 100%' => [fn () => TaxRate::fromPercent('100.001'), 'invalid_tax_rate'],
    'too many decimals' => [fn () => Money::fromDecimal('1.005'), 'too_many_decimals'],
    'garbage' => [fn () => Money::fromDecimal('abc'), 'invalid_decimal'],
]);

it('subtracts discount and costs from net profit', function (): void {
    $costs = [
        ['type' => CostType::Employee, 'amount' => 3000],
        ['type' => CostType::Operative, 'amount' => 1500],
        ['type' => CostType::Employee, 'amount' => 500],
    ];

    expect($this->calculator->netProfit(10000, 1000, $costs))->toBe(4000)
        ->and($this->calculator->netProfit(2000, 0, $costs))->toBe(-3000);
});

it('parses and formats decimals without floats', function (): void {
    expect(Money::fromDecimal('1,15'))->toBe(115)
        ->and(Money::fromDecimal('0.07'))->toBe(7)
        ->and(Money::toDecimal(-5))->toBe('-0.05')
        ->and(TaxRate::toPercent(8875))->toBe('8.875')
        ->and(TaxRate::toPercent(10000))->toBe('10')
        ->and(Quantity::toDecimal(1500))->toBe('1.5');
});
