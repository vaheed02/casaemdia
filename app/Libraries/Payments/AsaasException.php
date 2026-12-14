<?php

namespace App\Libraries\Payments;

use RuntimeException;

class AsaasException extends RuntimeException
{
    public function __construct(string $message, int $httpCode = 0, public readonly string $codigoAsaas = '')
    {
        parent::__construct($message, $httpCode);
    }
}
