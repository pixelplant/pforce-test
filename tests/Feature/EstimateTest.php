<?php

use App\Domain\Billing\CostCalculator;
use App\Domain\Billing\Money;
use App\Models\User;

it('matches the worked maximum from the Pixelforge docs', function () {
    // high, 1536x1024, 400 chars (100 tokens, 115 at +15%), 2 reference images → $0.373875
    $estimate = app(CostCalculator::class)->estimate(400, '1536x1024', 'high', 2);

    expect($estimate->maxTokens['input_text_tokens'])->toBe(115)
        ->and($estimate->minTokens['input_text_tokens'])->toBe(85)
        ->and(Money::toUsd($estimate->maxCostNano))->toBe('0.373875000')
        ->and($estimate->maxChargeNano)->toBe(Money::withMarkup(373_875_000, 25));
});

it('returns a live estimate for the form', function () {
    $user = User::factory()->create(['balance_nano' => Money::fromUsd('1.00')]);

    $this->actingAs($user)
        ->getJson(route('generations.estimate', ['characters' => 20, 'size' => '1024x1024', 'quality' => 'low', 'reference_images' => 0]))
        ->assertOk()
        ->assertJsonPath('affordable', true)
        ->assertJsonPath('markup_percent', 25)
        ->assertJsonStructure(['lines', 'min_charge' => ['nano', 'display'], 'max_charge' => ['nano', 'display']]);
});
