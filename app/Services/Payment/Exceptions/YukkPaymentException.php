<?php

namespace App\Services\Payment\Exceptions;

use Exception;

class YukkPaymentException extends Exception
{
    public function __construct(
        string $message = 'YUKK payment request failed',
        private readonly string $errorCode = 'UNKNOWN',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
