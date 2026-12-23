<?php

namespace App\Services\Tayon;

use RuntimeException;

class TayonException extends RuntimeException
{
    public function __construct(string $message, public readonly string $kind = 'error', public readonly int $retryAfter = 0)
    {
        parent::__construct($message);
    }

    public function isAuth(): bool
    {
        return $this->kind === 'auth';
    }

    /** The key works but its team member may not do this (e.g. view-only on the Media library). */
    public function isPermission(): bool
    {
        return $this->kind === 'permission';
    }

    public function isRateLimited(): bool
    {
        return $this->kind === 'rate_limit';
    }
}
