<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/** Calendar-day arithmetic that ignores clock time and daylight saving shifts. */
final class Days
{
    public static function date(DateTimeInterface|string $value): DateTimeImmutable
    {
        $text = $value instanceof DateTimeInterface ? $value->format('Y-m-d') : substr($value, 0, 10);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text, new DateTimeZone('UTC'));

        if ($date === false || $date->format('Y-m-d') !== $text) {
            throw new DomainRuleException('invalid_date');
        }

        return $date;
    }

    public static function between(DateTimeInterface|string $from, DateTimeInterface|string $to): int
    {
        return intdiv(self::date($to)->getTimestamp() - self::date($from)->getTimestamp(), 86400);
    }

    /** @param iterable<DateTimeInterface|string|null> $values */
    public static function latest(iterable $values): ?DateTimeImmutable
    {
        return self::pick($values, fn (DateTimeImmutable $a, DateTimeImmutable $b): bool => $a > $b);
    }

    /** @param iterable<DateTimeInterface|string|null> $values */
    public static function earliest(iterable $values): ?DateTimeImmutable
    {
        return self::pick($values, fn (DateTimeImmutable $a, DateTimeImmutable $b): bool => $a < $b);
    }

    private static function pick(iterable $values, callable $preferred): ?DateTimeImmutable
    {
        $chosen = null;

        foreach ($values as $value) {
            if ($value === null) {
                continue;
            }

            $date = self::date($value);

            if ($chosen === null || $preferred($date, $chosen)) {
                $chosen = $date;
            }
        }

        return $chosen;
    }
}
