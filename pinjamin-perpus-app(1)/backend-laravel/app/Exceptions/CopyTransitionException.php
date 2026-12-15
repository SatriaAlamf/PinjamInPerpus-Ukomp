<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Pelanggaran aturan domain eksemplar (T-01..T-17).
 *
 * $errorCode dipakai API sebagai kode error stabil (mis. INVALID_TRANSITION).
 */
class CopyTransitionException extends RuntimeException
{
    /** @param array<string,mixed> $context */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly array $context = [],
        public readonly int $status = 409,
    ) {
        parent::__construct($message);
    }

    /** @param array<string,mixed> $context */
    public static function invalidTransition(string $from, string $to, array $context = []): self
    {
        return new self(
            'INVALID_TRANSITION',
            "Transisi {$from} → {$to} tidak diizinkan.",
            $context + ['from' => $from, 'to' => $to]
        );
    }

    /** @param array<string,mixed> $context */
    public static function reasonRequired(string $action, int $minLength, array $context = []): self
    {
        return new self(
            'REASON_REQUIRED',
            "Aksi {$action} membutuhkan alasan minimal {$minLength} karakter.",
            $context + ['action' => $action, 'min_length' => $minLength],
            422
        );
    }

    public function render(Request $request): ?JsonResponse
    {
        if (! $request->expectsJson() && ! $request->is('api/*')) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'errors' => [
                'code' => $this->errorCode,
                'context' => $this->context,
            ],
        ], $this->status);
    }

    /** @param array<string,mixed> $context */
    public static function terminal(string $status, array $context = []): self
    {
        return new self(
            'COPY_RETIRED',
            "Eksemplar berstatus {$status} tidak dapat diubah lagi.",
            $context,
            409
        );
    }
}
