<?php

namespace Database\Factories;

use App\Domain\Generations\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Generation> */
class GenerationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid7(),
            'user_id' => User::factory(),
            'status' => GenerationStatus::Pending,
            'prompt' => 'A lighthouse at dusk',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'estimated_min_cost_nano' => 46_500_000,
            'estimated_max_cost_nano' => 69_025_000,
            'estimated_min_charge_nano' => 58_125_000,
            'estimated_max_charge_nano' => 86_281_250,
            'hold_nano' => 86_281_250,
        ];
    }

    public function submitted(string $status = 'queued'): static
    {
        return $this->state(fn () => [
            'provider_id' => 'gen_'.Str::random(12),
            'status' => GenerationStatus::from($status),
            'submitted_at' => now(),
        ]);
    }
}
