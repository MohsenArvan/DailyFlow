<?php

namespace App\Integrations\Mizito;

use RuntimeException;

class MizitoConnectionException extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus = 502)
    {
        parent::__construct($message);
    }
}
