<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use RuntimeException;

final class ApiException extends RuntimeException
{
    /** @param array<string, list<string>> $errors */
    public function __construct(string $message, public readonly int $status = 0, public readonly array $errors = [])
    {
        parent::__construct($message, $status);
    }

    public function offline(): bool
    {
        return $this->status === 0;
    }

    public function unauthenticated(): bool
    {
        return $this->status === 401;
    }
}
