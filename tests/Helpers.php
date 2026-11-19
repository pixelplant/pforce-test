<?php

use App\Integrations\Pixelforge\WebhookSignature;

const TEST_WEBHOOK_SECRET = 'whsec_test_secret';

/** @return array<string, mixed> Mirrors GET /v1/pricing. */
function pixelforgePricing(): array
{
    return [
        'object' => 'pricing',
        'currency' => 'usd',
        'unit' => 'per_1m_tokens',
        'rates' => ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'],
        'tokens' => [
            'characters_per_text_token' => 4,
            'text_token_variance' => 0.15,
            'per_reference_image' => 765,
            'output' => [
                'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ];
}

/**
 * A Pixelforge generation object.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function remoteGeneration(array $overrides = []): array
{
    $status = $overrides['status'] ?? 'queued';
    $final = in_array($status, ['succeeded', 'failed'], true);

    return array_replace([
        'id' => 'gen_test123',
        'object' => 'generation',
        'status' => $status,
        'prompt' => 'A lighthouse at dusk',
        'size' => '1024x1024',
        'quality' => 'medium',
        'reference_images' => [],
        'metadata' => [],
        'image_url' => $status === 'succeeded' ? 'https://pixelforge.test/img.png' : null,
        'image_url_expires_at' => $status === 'succeeded' ? now()->addDay()->toIso8601String() : null,
        'usage' => $status === 'succeeded' ? [
            'input_text_tokens' => 6,
            'input_image_tokens' => 0,
            'output_tokens' => 1100,
            'reasoning_tokens' => 731,
            'total_tokens' => 1837,
        ] : null,
        'rates' => pixelforgePricing()['rates'],
        'error' => $status === 'failed' ? ['code' => 'generation_failed', 'message' => 'No image could be produced.'] : null,
        'created_at' => now()->toIso8601String(),
        'started_at' => $status !== 'queued' ? now()->toIso8601String() : null,
        'completed_at' => $final ? now()->toIso8601String() : null,
    ], $overrides);
}

/**
 * Signed webhook headers for a raw body.
 *
 * @return array<string, string>
 */
function webhookHeaders(string $body, string $eventId, string $type, ?int $timestamp = null, string $secret = TEST_WEBHOOK_SECRET): array
{
    $timestamp ??= time();

    return [
        'Pixelforge-Event-Id' => $eventId,
        'Pixelforge-Event-Type' => $type,
        'Pixelforge-Delivery-Attempt' => '1',
        'Pixelforge-Signature' => 't='.$timestamp.',v1='.WebhookSignature::sign($body, $timestamp, $secret),
    ];
}

/** @param  array<string, mixed>  $generation */
function webhookEvent(string $eventId, string $type, array $generation): string
{
    return json_encode([
        'id' => $eventId,
        'object' => 'event',
        'type' => $type,
        'created_at' => now()->toIso8601String(),
        'data' => ['object' => $generation],
    ]);
}
