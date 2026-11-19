<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Generations\ApplyProviderUpdate;
use App\Domain\Generations\FindGenerationForSnapshot;
use App\Http\Controllers\Controller;
use App\Integrations\Pixelforge\WebhookSignature;
use App\Models\WebhookEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        WebhookSignature $signature,
        ApplyProviderUpdate $apply,
        FindGenerationForSnapshot $find,
    ): JsonResponse {
        // Verify against the raw bytes, before any JSON parsing.
        $payload = $request->getContent();

        if (! $signature->isValid($payload, $request->header('Pixelforge-Signature'))) {
            return response()->json(['error' => 'invalid_signature'], 400);
        }

        $event = json_decode($payload, true);

        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            return response()->json(['error' => 'invalid_payload'], 400);
        }

        $remote = $event['data']['object'] ?? null;

        // Recording the event and applying it share one transaction: if applying fails we return
        // 500, nothing is recorded, and Pixelforge's retry gets a clean second chance. If it
        // succeeds, the unique event_id makes every later delivery of the same event a no-op.
        $duplicate = DB::transaction(function () use ($event, $remote, $request, $apply, $find) {
            $inserted = WebhookEvent::query()->insertOrIgnore([
                'event_id' => $event['id'],
                'type' => $event['type'],
                'provider_generation_id' => is_array($remote) ? ($remote['id'] ?? null) : null,
                'delivery_attempt' => (int) $request->header('Pixelforge-Delivery-Attempt') ?: null,
                'payload' => json_encode($event),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return true;
            }

            if (str_starts_with($event['type'], 'generation.') && is_array($remote)) {
                $generation = $find($remote);

                if ($generation === null) {
                    // Not ours (e.g. created with this key from elsewhere). Acknowledge so it isn't retried.
                    Log::warning('Pixelforge webhook for unknown generation', ['event' => $event['id'], 'generation' => $remote['id'] ?? null]);

                    return false;
                }

                $apply->handle($generation, $remote);
            }

            return false;
        });

        return response()->json(['received' => true, 'duplicate' => $duplicate]);
    }
}
