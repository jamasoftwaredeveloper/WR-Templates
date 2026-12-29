<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

/** Converts between decimal strings and scaled integers without floats. */
final class Decimal
{
    public static function parse(string $value, int $scale): int
    {
        $value = trim($value);

        if (! preg_match('/^(-?)(\d+)(?:[.,](\d+))?$/', $value, $match)) {
            throw new DomainRuleException('invalid_decimal');
        }

        $fraction = $match[3] ?? '';

        if (strlen($fraction) > $scale) {
            throw new DomainRuleException('too_many_decimals', ['scale' => $scale]);
        }

        $digits = ltrim($match[2].str_pad($fraction, $scale, '0'), '0');

        if (strlen($digits) > 15) {
            throw new DomainRuleException('amount_out_of_range');
        }

        $result = (int) $digits;

        return $match[1] === '-' ? -$result : $result;
    }

    public static function format(int $value, int $scale): string
    {
        $sign = $value < 0 ? '-' : '';
        $digits = str_pad((string) abs($value), $scale + 1, '0', STR_PAD_LEFT);

        return $sign.substr($digits, 0, -$scale).'.'.substr($digits, -$scale);
    }

    /** Multiplies by a scaled factor, rounding half up for non-negative values. */
    public static function multiply(int $value, int $factor, int $divisor): int
    {
        if ($value < 0 || $factor < 0) {
            throw new DomainRuleException('negative_amount');
        }

        $product = intdiv($value, $divisor) * $factor;
        $rest = ($value % $divisor) * $factor;

        if (! is_int($product) || ! is_int($rest)) {
            throw new DomainRuleException('amount_out_of_range');
        }

        $result = $product + intdiv($rest + intdiv($divisor, 2), $divisor);

        if (! is_int($result)) {
            throw new DomainRuleException('amount_out_of_range');
        }

        return $result;
    }
}
