<?php

namespace App\Services\Brokers;

use RuntimeException;

/** A broker call failed. $needsLogin = the user must reconnect / refresh credentials. */
class BrokerException extends RuntimeException
{
    public function __construct(string $message, public bool $needsLogin = false)
    {
        parent::__construct($message);
    }
}
