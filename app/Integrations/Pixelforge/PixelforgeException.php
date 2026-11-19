<?php

namespace App\Integrations\Pixelforge;

use Illuminate\Http\Client\Response;
use RuntimeException;

class PixelforgeException extends RuntimeException
{
    /** Codes where the request created nothing and trying again later can succeed. */
    private const RETRYABLE_CODES = [
        'rate_limit_exceeded',
        'concurrency_limit_exceeded',
        'overloaded',
        'connection_error',
        'server_error',
    ];

    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?int $status = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public static function fromResponse(Response $response): self
    {
        $error = $response->json('error') ?? [];
        $code = $error['code'] ?? ($response->serverError() ? 'server_error' : 'unknown_error');
        $retryAfter = $response->header('Retry-After');

        return new self(
            errorCode: $code,
            message: $error['message'] ?? "Pixelforge returned HTTP {$response->status()}.",
            status: $response->status(),
            retryAfter: is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }

    public static function connection(string $message): self
    {
        return new self('connection_error', $message);
    }

    public function isRetryable(): bool
    {
        return in_array($this->errorCode, self::RETRYABLE_CODES, true);
    }
}
