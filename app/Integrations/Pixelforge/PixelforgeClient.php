<?php

namespace App\Integrations\Pixelforge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin HTTP wrapper around the Pixelforge API. Returns decoded JSON and throws
 * PixelforgeException for every non-2xx response or network failure; retry policy
 * lives with the callers (jobs), not here.
 */
class PixelforgeClient
{
    public function __construct(
        private string $baseUrl,
        private ?string $apiKey,
        private int $timeout = 15,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createGeneration(array $params, string $idempotencyKey): array
    {
        return $this->send(fn () => $this->request()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('generations', $params));
    }

    /** @return array<string, mixed> */
    public function getGeneration(string $id): array
    {
        return $this->send(fn () => $this->request()->get('generations/'.rawurlencode($id)));
    }

    /** @return array<string, mixed> */
    public function usage(string $startDate, string $endDate): array
    {
        return $this->send(fn () => $this->request()->get('usage', [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]));
    }

    /** @return array<string, mixed> */
    public function pricing(): array
    {
        return $this->send(fn () => Http::baseUrl($this->baseUrl)->acceptJson()->timeout($this->timeout)->get('pricing'));
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken((string) $this->apiKey)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout($this->timeout);
    }

    /**
     * @param  callable(): Response  $call
     * @return array<string, mixed>
     */
    private function send(callable $call): array
    {
        try {
            $response = $call();
        } catch (ConnectionException $e) {
            throw PixelforgeException::connection($e->getMessage());
        }

        if (! $response->successful()) {
            throw PixelforgeException::fromResponse($response);
        }

        return $response->json();
    }
}
