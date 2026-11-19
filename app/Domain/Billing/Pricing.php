<?php

namespace App\Domain\Billing;

use App\Integrations\Pixelforge\PixelforgeClient;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Pixelforge's current rates and token-estimation constants (GET /v1/pricing).
 *
 * Used for estimates only; actual cost is always computed from the rates snapshotted
 * on the generation itself when it was created.
 */
class Pricing
{
    private const CACHE_KEY = 'pixelforge.pricing';

    private const LAST_KNOWN_KEY = 'pixelforge.pricing.last-known';

    public function __construct(private PixelforgeClient $client) {}

    /**
     * @return array{
     *     rates: array<string, string>,
     *     tokens: array{
     *         characters_per_text_token: int,
     *         text_token_variance: float|int|string,
     *         per_reference_image: int,
     *         output: array<string, array<string, int>>,
     *         reasoning: array<string, array{min: int, max: int}>,
     *     },
     * }
     */
    public function current(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHour(), function () {
            try {
                $pricing = $this->client->pricing();
                Cache::forever(self::LAST_KNOWN_KEY, $pricing);

                return $pricing;
            } catch (Throwable $e) {
                // If Pixelforge is briefly unavailable, keep estimating with the last rates we saw.
                $lastKnown = Cache::get(self::LAST_KNOWN_KEY);

                if ($lastKnown === null) {
                    throw $e;
                }

                report($e);

                return $lastKnown;
            }
        });
    }

    /** @return list<string> */
    public function sizes(): array
    {
        return array_keys($this->current()['tokens']['output']['medium']);
    }

    /** @return list<string> */
    public function qualities(): array
    {
        return array_keys($this->current()['tokens']['output']);
    }
}
