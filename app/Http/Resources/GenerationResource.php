<?php

namespace App\Http\Resources;

use App\Domain\Billing\CostCalculator;
use App\Domain\Billing\Money;
use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Generation */
class GenerationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'provider_id' => $this->provider_id,
            'status' => $this->status->value,
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'reference_images' => $this->reference_images,
            'estimate' => [
                'min' => Money::present($this->estimated_min_charge_nano, 'down'),
                'max' => Money::present($this->estimated_max_charge_nano, 'up'),
            ],
            // Null until the generation is final. Failed generations are always 0.
            'charge' => $this->charge_nano === null ? null : Money::present($this->charge_nano),
            'image_url' => $this->imageExpired() ? null : $this->image_url,
            'image_expired' => $this->image_url !== null && $this->imageExpired(),
            'image_url_expires_at' => $this->image_url_expires_at?->toIso8601String(),
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'submit_attempts' => $this->submit_attempts,
            'created_at' => $this->created_at->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }

    /**
     * The line-by-line maths behind the charge, so users (and reviewers) can check it.
     *
     * @return array<string, mixed>|null
     */
    public function breakdown(): ?array
    {
        if ($this->usage === null || $this->rates === null || $this->provider_cost_nano === null) {
            return null;
        }

        $lines = array_map(fn (string $type) => [
            'type' => $type,
            'tokens' => (int) ($this->usage[$type] ?? 0),
            'rate' => (string) $this->rates[$type],
            'cost' => Money::toUsd(Money::tokenCost((int) ($this->usage[$type] ?? 0), (string) $this->rates[$type])),
        ], CostCalculator::TOKEN_TYPES);

        return [
            'lines' => $lines,
            'provider_cost' => Money::toUsd($this->provider_cost_nano),
            'markup_percent' => (int) config('billing.markup_percent'),
            'charge' => Money::toUsd((int) $this->charge_nano),
        ];
    }
}
