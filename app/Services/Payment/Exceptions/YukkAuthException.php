<?php

namespace App\Services\Payment\Exceptions;

use Exception;

class YukkAuthException extends Exception
{
    public function __construct(string $message = 'Failed to authenticate with YUKK Payment Gateway', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
