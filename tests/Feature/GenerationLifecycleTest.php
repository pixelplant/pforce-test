<?php

use App\Domain\Billing\Money;
use App\Domain\Generations\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function postWebhook($test, string $eventId, string $type, array $generation)
{
    $body = webhookEvent($eventId, $type, $generation);

    return $test->call('POST', '/webhooks/pixelforge', [], [], [], collect(webhookHeaders($body, $eventId, $type))
        ->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])
        ->put('CONTENT_TYPE', 'application/json')
        ->all(), $body);
}

describe('submitting', function () {
    it('holds the maximum estimate and queues submission', function () {
        Queue::fake();
        $user = User::factory()->create(['balance_nano' => Money::fromUsd('1.00')]);

        $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => 'A lighthouse at dusk',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => ['', 'https://example.com/a.png'],
        ])->assertRedirect();

        $generation = Generation::sole();
        expect($generation->status)->toBe(GenerationStatus::Pending)
            ->and($generation->reference_images)->toBe(['https://example.com/a.png'])
            ->and($generation->hold_nano)->toBe($generation->estimated_max_charge_nano)
            ->and($generation->hold_nano)->toBeGreaterThan(0);

        Queue::assertPushed(SubmitGeneration::class);
    });

    it('blocks generation when available credit does not cover the maximum estimate', function () {
        Queue::fake();
        $user = User::factory()->create(['balance_nano' => Money::fromUsd('0.01')]);

        $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => 'A lighthouse at dusk', 'size' => '1024x1024', 'quality' => 'high',
        ])->assertSessionHasErrors('credits');

        expect(Generation::count())->toBe(0);
        Queue::assertNothingPushed();
    });

    it('counts credits held by in-flight generations as spent', function () {
        Queue::fake();
        $user = User::factory()->create(['balance_nano' => 100_000_000]);
        Generation::factory()->for($user)->create(['hold_nano' => 90_000_000]);

        $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => 'x', 'size' => '1024x1024', 'quality' => 'low',
        ])->assertSessionHasErrors('credits');
    });

    it('sends the uuid as the idempotency key and records the provider id', function () {
        $generation = Generation::factory()->create();
        Http::fake(['*/v1/generations' => Http::response(remoteGeneration(['id' => 'gen_abc']), 202)]);

        SubmitGeneration::dispatchSync($generation->id);

        Http::assertSent(fn ($request) => $request->hasHeader('Idempotency-Key', $generation->uuid)
            && $request['metadata']['generation_uuid'] === $generation->uuid
            && ! array_key_exists('reference_images', $request->data()));

        expect($generation->fresh())
            ->provider_id->toBe('gen_abc')
            ->status->toBe(GenerationStatus::Queued);
    });

    it('releases the hold for free when Pixelforge rejects the prompt', function () {
        $generation = Generation::factory()->create();
        Http::fake(['*/v1/generations' => Http::response(['error' => [
            'type' => 'invalid_request_error', 'code' => 'content_policy_violation', 'message' => 'Rejected.',
        ]], 400)]);

        SubmitGeneration::dispatchSync($generation->id);

        expect($generation->fresh())
            ->status->toBe(GenerationStatus::Failed)
            ->error_code->toBe('content_policy_violation')
            ->hold_nano->toBe(0)
            ->charge_nano->toBe(0);
    });

    it('stays pending and retries on overload', function () {
        $generation = Generation::factory()->create();
        Http::fake(['*/v1/generations' => Http::response(['error' => [
            'type' => 'api_error', 'code' => 'overloaded', 'message' => 'Busy.',
        ]], 503, ['Retry-After' => '2'])]);

        SubmitGeneration::dispatchSync($generation->id);

        expect($generation->fresh())
            ->status->toBe(GenerationStatus::Pending)
            ->error_code->toBe('overloaded')
            ->hold_nano->toBeGreaterThan(0);
    });
});

describe('webhooks', function () {
    beforeEach(function () {
        $this->user = User::factory()->create(['balance_nano' => Money::fromUsd('1.00')]);
        $this->generation = Generation::factory()->for($this->user)->submitted()->create(['provider_id' => 'gen_test123']);
    });

    it('rejects an invalid signature', function () {
        $body = webhookEvent('evt_1', 'generation.succeeded', remoteGeneration(['status' => 'succeeded']));

        $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => 't='.time().',v1=deadbeef',
        ], $body)->assertStatus(400);

        expect($this->generation->fresh()->status)->toBe(GenerationStatus::Queued);
    });

    it('bills a succeeded generation exactly once at the actual cost plus markup', function () {
        $remote = remoteGeneration(['status' => 'succeeded']);

        postWebhook($this, 'evt_1', 'generation.succeeded', $remote)->assertOk()->assertJsonPath('duplicate', false);
        postWebhook($this, 'evt_1', 'generation.succeeded', $remote)->assertOk()->assertJsonPath('duplicate', true);
        // A different event carrying the same final state must not bill again either.
        postWebhook($this, 'evt_2', 'generation.succeeded', $remote)->assertOk();

        $generation = $this->generation->fresh();

        // 6×$5 + 1100×$40 + 731×$12.50 per 1M = $0.0531675 → +25% = $0.066459375
        expect($generation)
            ->status->toBe(GenerationStatus::Succeeded)
            ->provider_cost_nano->toBe(53_167_500)
            ->charge_nano->toBe(66_459_375)
            ->hold_nano->toBe(0);

        expect(LedgerEntry::where('type', LedgerEntry::GENERATION_CHARGE)->count())->toBe(1)
            ->and($this->user->fresh()->balance_nano)->toBe(1_000_000_000 - 66_459_375)
            ->and(WebhookEvent::count())->toBe(2);
    });

    it('never regresses a final status when events arrive out of order', function () {
        postWebhook($this, 'evt_done', 'generation.succeeded', remoteGeneration(['status' => 'succeeded']));
        postWebhook($this, 'evt_proc', 'generation.processing', remoteGeneration(['status' => 'processing']))->assertOk();

        expect($this->generation->fresh()->status)->toBe(GenerationStatus::Succeeded);
    });

    it('does not charge failed generations', function () {
        postWebhook($this, 'evt_f', 'generation.failed', remoteGeneration(['status' => 'failed']))->assertOk();
        postWebhook($this, 'evt_s', 'generation.succeeded', remoteGeneration(['status' => 'succeeded']))->assertOk();

        expect($this->generation->fresh())
            ->status->toBe(GenerationStatus::Failed)
            ->charge_nano->toBe(0)
            ->hold_nano->toBe(0);
        expect(LedgerEntry::where('type', LedgerEntry::GENERATION_CHARGE)->count())->toBe(0)
            ->and($this->user->fresh()->balance_nano)->toBe(1_000_000_000);
    });

    it('matches a webhook that arrives before the create response via metadata', function () {
        $pending = Generation::factory()->for($this->user)->create();

        postWebhook($this, 'evt_early', 'generation.processing', remoteGeneration([
            'id' => 'gen_early', 'status' => 'processing', 'metadata' => ['generation_uuid' => $pending->uuid],
        ]))->assertOk();

        expect($pending->fresh())->provider_id->toBe('gen_early')->status->toBe(GenerationStatus::Processing);

        // The (late) create response says "queued", which must not move it backwards.
        Http::fake(['*/v1/generations' => Http::response(remoteGeneration(['id' => 'gen_early']), 202)]);
        SubmitGeneration::dispatchSync($pending->id);

        expect($pending->fresh()->status)->toBe(GenerationStatus::Processing);
    });

    it('acknowledges ping events', function () {
        postWebhook($this, 'evt_ping', 'ping', [])->assertOk();
    });
});

describe('polling fallback', function () {
    it('settles stale in-flight generations from the API', function () {
        $user = User::factory()->create(['balance_nano' => Money::fromUsd('1.00')]);
        $generation = Generation::factory()->for($user)->submitted('processing')->create(['provider_id' => 'gen_test123']);
        Generation::whereKey($generation->id)->update(['updated_at' => now()->subMinutes(2)]);

        Http::fake(['*/v1/generations/gen_test123' => Http::response(remoteGeneration(['status' => 'succeeded']))]);

        $this->artisan('generations:sync')->assertSuccessful();

        expect($generation->fresh())->status->toBe(GenerationStatus::Succeeded)->charge_nano->toBe(66_459_375);
    });
});
