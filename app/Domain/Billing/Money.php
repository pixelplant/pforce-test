<?php

namespace App\Domain\Billing;

use InvalidArgumentException;

/**
 * All money in the app is an integer number of nano-USD (1 USD = 1_000_000_000).
 *
 * Nine decimal places is the precision Pixelforge reports in GET /v1/usage, and every
 * rate it publishes (USD per 1M tokens, at most 3 decimals) times a whole number of
 * tokens is an exact number of nano-USD, so provider costs never need rounding.
 * Arithmetic on decimal strings goes through bcmath, never floats.
 */
final class Money
{
    public const NANO_PER_USD = 1_000_000_000;

    public static function fromUsd(string $usd): int
    {
        return (int) bcmul(self::decimal($usd), (string) self::NANO_PER_USD, 0);
    }

    /**
     * Guard for values (rates, amounts) that arrive as strings from config or the API.
     *
     * @return numeric-string
     */
    public static function decimal(string $value): string
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException("Invalid decimal [{$value}].");
        }

        return $value;
    }

    /** Exact decimal string, e.g. "0.065390625". */
    public static function toUsd(int $nano, int $decimals = 9): string
    {
        return bcdiv((string) $nano, (string) self::NANO_PER_USD, $decimals);
    }

    /**
     * Cost of $tokens at $ratePerMillion USD per 1M tokens, in nano-USD.
     * tokens × rate / 1_000_000 USD  ==  tokens × rate × 1_000 nano-USD.
     */
    public static function tokenCost(int $tokens, string $ratePerMillion): int
    {
        return (int) bcmul(bcmul((string) $tokens, self::decimal($ratePerMillion), 12), '1000', 0);
    }

    /**
     * Apply a percentage markup, rounding up to the next whole nano-USD.
     * The rounding adds less than $0.000000001 per generation and guarantees we never
     * charge below cost + markup.
     */
    public static function withMarkup(int $nano, int $percent): int
    {
        $numerator = $nano * (100 + $percent);

        return intdiv($numerator + 99, 100);
    }

    /**
     * Human display, e.g. "$0.0654". Costs are typically fractions of a cent, so 4 decimals
     * is the default. $round is 'up', 'down' or 'half'; estimates use up/down so the shown
     * range always contains the true amount.
     */
    public static function format(int $nano, int $decimals = 4, string $round = 'half'): string
    {
        $sign = $nano < 0 ? '-' : '';
        $abs = abs($nano);
        $unit = 10 ** (9 - $decimals);

        $units = match ($round) {
            'up' => intdiv($abs + $unit - 1, $unit),
            'down' => intdiv($abs, $unit),
            default => intdiv($abs + intdiv($unit, 2), $unit),
        };

        $whole = intdiv($units, 10 ** $decimals);
        $fraction = str_pad((string) ($units % 10 ** $decimals), $decimals, '0', STR_PAD_LEFT);

        return $sign.'$'.number_format($whole).($decimals > 0 ? '.'.$fraction : '');
    }

    /**
     * Shape sent to the frontend: the exact value plus display strings, so the browser
     * never does money arithmetic with floats.
     *
     * @return array{nano: int, usd: string, display: string}
     */
    public static function present(int $nano, string $round = 'half'): array
    {
        return [
            'nano' => $nano,
            'usd' => self::toUsd($nano),
            'display' => self::format($nano, 4, $round),
        ];
    }
}
