<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

/** Cleans catalog names and builds keys used to detect duplicates. */
final class NameNormalizer
{
    private const ACCENTS = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n', 'ç' => 'c',
    ];

    public static function clean(string $value): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $value));
    }

    public static function key(string $value): string
    {
        $key = strtr(mb_strtolower(self::clean($value)), self::ACCENTS);
        $key = (string) preg_replace('/\s*([\/\-])\s*/u', '$1', $key);

        return $key;
    }
}
