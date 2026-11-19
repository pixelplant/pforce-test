<?php

namespace App\Domain\Billing;

use InvalidArgumentException;

/**
 * Turns token counts into money. The single place prices are computed, used for both the
 * upfront estimate and the final charge.
 */
class CostCalculator
{
    /** Token types Pixelforge bills, matching the keys of `rates` and `usage`. */
    public const TOKEN_TYPES = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    public function __construct(private Pricing $pricing) {}

    public function markupPercent(): int
    {
        return (int) config('billing.markup_percent');
    }

    /**
     * Estimate the cost range before submitting. Output and image tokens are exact; text tokens
     * vary ±variance around ceil(chars / chars_per_token); reasoning varies by quality.
     */
    public function estimate(int $promptCharacters, string $size, string $quality, int $referenceImages): Estimate
    {
        $pricing = $this->pricing->current();
        $tokens = $pricing['tokens'];

        if (! isset($tokens['output'][$quality][$size], $tokens['reasoning'][$quality])) {
            throw new InvalidArgumentException("Unknown size/quality [{$size}/{$quality}].");
        }

        $textEstimate = (int) ceil($promptCharacters / $tokens['characters_per_text_token']);
        $variance = Money::decimal((string) $tokens['text_token_variance']);

        $min = [
            'input_text_tokens' => (int) bcmul((string) $textEstimate, bcsub('1', $variance, 6), 0), // truncates = floor
            'input_image_tokens' => $referenceImages * $tokens['per_reference_image'],
            'output_tokens' => $tokens['output'][$quality][$size],
            'reasoning_tokens' => $tokens['reasoning'][$quality]['min'],
        ];

        $max = [
            ...$min,
            'input_text_tokens' => self::ceilDecimal(bcmul((string) $textEstimate, bcadd('1', $variance, 6), 6)),
            'reasoning_tokens' => $tokens['reasoning'][$quality]['max'],
        ];

        $minCost = $this->cost($min, $pricing['rates']);
        $maxCost = $this->cost($max, $pricing['rates']);

        return new Estimate(
            minTokens: $min,
            maxTokens: $max,
            minCostNano: $minCost,
            maxCostNano: $maxCost,
            minChargeNano: $this->charge($minCost),
            maxChargeNano: $this->charge($maxCost),
            rates: $pricing['rates'],
            markupPercent: $this->markupPercent(),
        );
    }

    /**
     * Exact provider cost in nano-USD: Σ tokens × rate / 1M, per token type.
     *
     * @param  array<string, int>  $usage
     * @param  array<string, string>  $rates  USD per 1M tokens, as decimal strings
     */
    public function cost(array $usage, array $rates): int
    {
        $total = 0;

        foreach (self::TOKEN_TYPES as $type) {
            $tokens = (int) ($usage[$type] ?? 0);

            if ($tokens > 0 && ! isset($rates[$type])) {
                throw new InvalidArgumentException("Missing rate for [{$type}].");
            }

            $total += $tokens > 0 ? Money::tokenCost($tokens, (string) $rates[$type]) : 0;
        }

        return $total;
    }

    /** What the user pays for a given provider cost. */
    public function charge(int $providerCostNano): int
    {
        return Money::withMarkup($providerCostNano, $this->markupPercent());
    }

    /** @param  numeric-string  $value */
    private static function ceilDecimal(string $value): int
    {
        $floor = (int) bcadd($value, '0', 0);

        return bccomp($value, (string) $floor, 6) === 1 ? $floor + 1 : $floor;
    }
}
