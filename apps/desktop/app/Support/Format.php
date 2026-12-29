<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Domain\InvoiceLine;
use Wr\Core\Domain\Money;
use Wr\Core\Domain\Quantity;

final class Format
{
    public static function money(?int $cents): string
    {
        $cents ??= 0;
        [$whole, $fraction] = explode('.', Money::toDecimal(abs($cents)));

        return ($cents < 0 ? '-' : '').'$'.preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole).'.'.$fraction;
    }

    public static function lineTotal(array $item): string
    {
        try {
            $price = Money::assertValid(Money::fromDecimal((string) ($item['unit_price'] ?? '')));
            $quantity = filled($item['quantity'] ?? null) ? Quantity::fromDecimal((string) $item['quantity']) : Quantity::ONE;

            return self::money((new InvoiceLine($price, $quantity))->subtotal());
        } catch (DomainRuleException) {
            return '—';
        }
    }

    public static function date(?DateTimeInterface $date): string
    {
        return $date?->format(app()->getLocale() === 'es' ? 'd/m/Y' : 'm/d/Y') ?? '—';
    }

    public static function today(): CarbonInterface
    {
        return now(config('wr.timezone'));
    }

    public static function todayString(): string
    {
        return self::today()->format('Y-m-d');
    }

    /** Only well-formed hex colors reach the page styles. */
    public static function color(?string $color): string
    {
        return $color !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#9CA3AF';
    }
}
