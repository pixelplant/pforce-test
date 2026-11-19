<?php

namespace App\Domain\Generations;

use App\Models\Generation;

class FindGenerationForSnapshot
{
    /**
     * Match by Pixelforge id, falling back to the UUID we put in metadata. The fallback matters
     * because a webhook can arrive before our create request has returned the id.
     *
     * @param  array<string, mixed>  $remote
     */
    public function __invoke(array $remote): ?Generation
    {
        if (isset($remote['id']) && $generation = Generation::where('provider_id', $remote['id'])->first()) {
            return $generation;
        }

        $uuid = $remote['metadata']['generation_uuid'] ?? null;

        return is_string($uuid) ? Generation::where('uuid', $uuid)->first() : null;
    }
}
