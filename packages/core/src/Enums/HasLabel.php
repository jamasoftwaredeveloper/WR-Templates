<?php

declare(strict_types=1);

namespace Wr\Core\Enums;

use Illuminate\Support\Str;

trait HasLabel
{
    public function label(?string $locale = null): string
    {
        $group = Str::snake(class_basename(static::class));

        $key = str_replace('.', '_', $this->value);

        return __("wr::enums.{$group}.{$key}", [], $locale);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(static::cases(), 'value');
    }
}
