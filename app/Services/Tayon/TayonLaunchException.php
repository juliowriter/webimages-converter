<?php

namespace App\Services\Tayon;

use RuntimeException;

/** kind: unauthorized (wrong secret, a config bug), expired (unknown/used/expired code), rate_limit, unavailable */
class TayonLaunchException extends RuntimeException
{
    public function __construct(string $message, public readonly string $kind = 'unavailable')
    {
        parent::__construct($message);
    }
}
