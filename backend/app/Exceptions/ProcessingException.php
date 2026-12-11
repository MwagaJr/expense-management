<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A pipeline failure. The message is shown to users and written to logs, so it must never
 * contain document content.
 */
class ProcessingException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly bool $retryable = false,
    ) {
        parent::__construct($message);
    }
}
