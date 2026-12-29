<?php

declare(strict_types=1);

namespace Wr\Core\Validation;

use Illuminate\Validation\Rule;
use Wr\Core\Models\User;

/** Public user fields. The server adds credential rules on top. */
final class UserRules
{
    public static function rules(?User $current = null): array
    {
        return [
            'name' => Fields::text(255, true),
            'email' => [
                'bail', 'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($current?->getKey())->whereNull('deleted_at'),
            ],
            'locale' => ['sometimes', Rule::in(['es', 'en'])],
            'is_active' => ['sometimes', 'boolean'],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['required', 'uuid', 'distinct', Fields::exists('roles')->where(
                fn ($query) => $query->where(fn ($query) => $query->where('is_active', true)
                    ->orWhereIn('id', $current?->roleAssignments()->pluck('role_id')->all() ?? [])),
            )],
        ];
    }
}
