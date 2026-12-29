<?php

declare(strict_types=1);

namespace Wr\Core\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Wr\Core\Domain\NameNormalizer;

/** Rejects names that collide once case, accents and spacing are normalized. */
final readonly class UniqueName implements ValidationRule
{
    public function __construct(private Builder $query, private string $column = 'normalized_name') {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || NameNormalizer::clean($value) === '') {
            $fail(__('wr::errors.required_name'));

            return;
        }

        if ((clone $this->query)->where($this->column, NameNormalizer::key($value))->exists()) {
            $fail(__('wr::errors.duplicate_name'));
        }
    }
}
