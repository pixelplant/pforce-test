<?php

use App\Domain\Billing\Money;

it('computes token cost exactly in nano-USD', function () {
    // 731 reasoning tokens at $12.50 / 1M = $0.0091375
    expect(Money::tokenCost(731, '12.50'))->toBe(9_137_500);
    expect(Money::tokenCost(1, '5.00'))->toBe(5_000);
    expect(Money::tokenCost(0, '40.00'))->toBe(0);
});

it('applies markup rounding up to the next nano-USD', function () {
    expect(Money::withMarkup(53_167_500, 25))->toBe(66_459_375);
    expect(Money::withMarkup(1, 25))->toBe(2); // 1.25 → 2, never below cost + markup
    expect(Money::withMarkup(0, 25))->toBe(0);
});

it('formats with explicit rounding', function () {
    expect(Money::format(66_459_375))->toBe('$0.0665');
    expect(Money::format(66_459_375, 4, 'down'))->toBe('$0.0664');
    expect(Money::format(66_400_000, 4, 'up'))->toBe('$0.0664');
    expect(Money::format(-2_000_000_000, 2))->toBe('-$2.00');
    expect(Money::toUsd(53_167_500))->toBe('0.053167500');
});

it('converts USD strings without floats', function () {
    expect(Money::fromUsd('0.373875'))->toBe(373_875_000);
    expect(Money::fromUsd('2.00'))->toBe(2_000_000_000);
});
