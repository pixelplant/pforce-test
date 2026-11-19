<?php

namespace App\Jobs;

use App\Domain\Generations\ApplyProviderUpdate;
use App\Domain\Generations\GenerationStatus;
use App\Integrations\Pixelforge\PixelforgeClient;
use App\Integrations\Pixelforge\PixelforgeException;
use App\Models\Generation;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends a locally created generation to Pixelforge.
 *
 * Rate limits, concurrency limits and overloads create nothing on Pixelforge's side, so the
 * job is released and tried again (honouring Retry-After, otherwise capped exponential
 * backoff). Every attempt uses the generation's UUID as the Idempotency-Key, so even when
 * a request times out after Pixelforge accepted it, the retry returns the same generation
 * instead of creating (and billing) a second one.
 */
class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    /** Errors where Pixelforge may have accepted the request even though we saw a failure. */
    private const AMBIGUOUS_CODES = ['connection_error', 'server_error'];

    public function __construct(public int $generationId) {}

    /** Keep retrying (via release) until this deadline, then give up in failed(). */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(15);
    }

    /** @return list<int> Backoff for unexpected exceptions (not Pixelforge errors). */
    public function backoff(): array
    {
        return [5, 15, 30, 60];
    }

    public function handle(PixelforgeClient $client, ApplyProviderUpdate $apply): void
    {
        $generation = Generation::find($this->generationId);

        if ($generation === null || $generation->status !== GenerationStatus::Pending) {
            return; // Already accepted (e.g. a webhook beat the create response) or cancelled.
        }

        $generation->increment('submit_attempts');

        try {
            $remote = $client->createGeneration($this->payload($generation), $generation->uuid);
        } catch (PixelforgeException $e) {
            $this->handleError($generation, $e, $apply);

            return;
        }

        Generation::whereKey($generation->id)->whereNull('submitted_at')->update(['submitted_at' => now()]);

        $apply->handle($generation, $remote);
    }

    public function failed(?Throwable $exception): void
    {
        $generation = Generation::find($this->generationId);

        if ($generation === null || $generation->status !== GenerationStatus::Pending) {
            return;
        }

        $ambiguous = in_array($generation->error_code, self::AMBIGUOUS_CODES, true);

        app(ApplyProviderUpdate::class)->failLocally(
            $generation,
            $ambiguous ? ApplyProviderUpdate::SUBMISSION_UNCONFIRMED : 'submission_failed',
            'Pixelforge was unavailable and we stopped retrying. You have not been charged.',
        );
    }

    private function handleError(Generation $generation, PixelforgeException $e, ApplyProviderUpdate $apply): void
    {
        if ($e->isRetryable()) {
            // Remember the last error so the UI can explain the wait, and so failed() knows
            // whether Pixelforge might have accepted the request.
            $generation->forceFill(['error_code' => $e->errorCode, 'error_message' => $e->getMessage()])->save();
            $this->release($this->retryDelay($e, $generation->submit_attempts));

            return;
        }

        if (in_array($e->errorCode, ['invalid_api_key', 'idempotency_key_reused', 'validation_failed'], true)) {
            report($e); // Our bug or misconfiguration, not the user's.
        }

        $apply->failLocally($generation, $e->errorCode, $this->userMessage($e));
    }

    private function retryDelay(PixelforgeException $e, int $attempt): int
    {
        $backoff = min(60, 2 ** min($attempt, 6));

        // Retry-After is the minimum; jitter spreads out queued submissions retrying together.
        return max($e->retryAfter ?? 0, $backoff) + random_int(0, 2);
    }

    private function userMessage(PixelforgeException $e): string
    {
        return match ($e->errorCode) {
            'content_policy_violation' => 'Pixelforge rejected this prompt under its content policy. You have not been charged.',
            'daily_limit_exceeded' => 'The daily generation limit has been reached. Try again after midnight UTC. You have not been charged.',
            'invalid_api_key' => 'The image service is misconfigured. You have not been charged.',
            default => $e->getMessage().' You have not been charged.',
        };
    }

    /** @return array<string, mixed> */
    private function payload(Generation $generation): array
    {
        return array_filter([
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_images' => $generation->reference_images ?: null,
            'metadata' => [
                // Lets a webhook that arrives before the create response find this row.
                'generation_uuid' => $generation->uuid,
                'user_id' => (string) $generation->user_id,
            ],
        ], fn ($value) => $value !== null);
    }
}
