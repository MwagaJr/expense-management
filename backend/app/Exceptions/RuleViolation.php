<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A business rule refused the action. The message is shown to the user. */
class RuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'rule', public readonly array $details = [])
    {
        parent::__construct($message);
    }

    public function report(): bool
    {
        return true; // Expected: nothing to log.
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => $this->errorCode, 'details' => $this->details], 409);
    }
}
