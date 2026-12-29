<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use DomainException;

/** A broken business rule identified by a translation key. */
final class DomainRuleException extends DomainException
{
    /** @param array<string, string|int> $replace */
    public function __construct(public readonly string $key, public readonly array $replace = [])
    {
        parent::__construct($key);
    }

    public function translated(?string $locale = null): string
    {
        return __("wr::errors.{$this->key}", $this->replace, $locale);
    }
}
