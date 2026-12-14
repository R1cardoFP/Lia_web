<?php

namespace App\Exceptions;

use RuntimeException;

class NodeApiException extends RuntimeException
{
    protected $errors;
    protected $payload;

    public function __construct($message, $code = 0, array $errors = [], array $payload = [])
    {
        parent::__construct($message, (int) $code);
        $this->errors = $errors;
        $this->payload = $payload;
    }

    public function getErrors()
    {
        return $this->errors;
    }

    public function getPayload()
    {
        return $this->payload;
    }
}
