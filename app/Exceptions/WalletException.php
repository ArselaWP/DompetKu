<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class WalletException extends Exception
{
    public function __construct(string $message, private readonly int $status = 422)
    {
        parent::__construct($message);
    }

    // Penolakan aturan bisnis bukan error aplikasi, jadi tidak perlu masuk log.
    public function report(): bool
    {
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->status);
    }
}
