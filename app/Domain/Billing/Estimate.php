<?php

namespace App\Domain\Billing;

final readonly class Estimate
{
    /**
     * @param  array<string, int>  $minTokens
     * @param  array<string, int>  $maxTokens
     * @param  array<string, string>  $rates
     */
    public function __construct(
        public array $minTokens,
        public array $maxTokens,
        public int $minCostNano,
        public int $maxCostNano,
        public int $minChargeNano,
        public int $maxChargeNano,
        public array $rates,
        public int $markupPercent,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $lines = [];

        foreach (CostCalculator::TOKEN_TYPES as $type) {
            $lines[] = [
                'type' => $type,
                'min_tokens' => $this->minTokens[$type],
                'max_tokens' => $this->maxTokens[$type],
                'rate' => $this->rates[$type],
            ];
        }

        return [
            'lines' => $lines,
            'min_charge' => Money::present($this->minChargeNano, 'down'),
            'max_charge' => Money::present($this->maxChargeNano, 'up'),
            'min_cost' => Money::present($this->minCostNano, 'down'),
            'max_cost' => Money::present($this->maxCostNano, 'up'),
            'markup_percent' => $this->markupPercent,
        ];
    }
}
