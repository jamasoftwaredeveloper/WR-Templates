<?php

declare(strict_types=1);

namespace Wr\Core\Validation;

/** Yearly template currently open. Null keeps catalogs and records unscoped. */
final class CatalogScope
{
    public static ?string $catalogs = null;

    public static ?string $records = null;

    public static function catalogs(): ?string
    {
        return self::$catalogs;
    }

    public static function records(): ?string
    {
        return self::$records;
    }

    public static function bind(?string $catalogs, ?string $records = null): void
    {
        self::$catalogs = $catalogs;
        self::$records = $records;
    }

    public static function clear(): void
    {
        self::bind(null, null);
    }
}
