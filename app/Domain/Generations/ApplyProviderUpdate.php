<?php

namespace App\Domain\Generations;

use App\Domain\Billing\CostCalculator;
use App\Domain\Billing\Ledger;
use App\Models\Generation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * Applies a Pixelforge generation snapshot (from a webhook, a create response or a poll) to
 * our local record. Every source goes through here, so the rules live in one place:
 *
 *  - Rows are locked, so concurrent webhooks/polls for one generation are serialised.
 *  - Status only moves forward (pending → queued → processing → final). Stale or
 *    out-of-order snapshots are ignored, and succeeded/failed are never undone.
 *  - Billing happens exactly once, in the same transaction as the move to `succeeded`.
 *    Failed generations release their hold and cost nothing.
 */
class ApplyProviderUpdate
{
    /** Local error code for submissions we gave up on without a confirmed response. */
    public const SUBMISSION_UNCONFIRMED = 'submission_unconfirmed';

    public function __construct(
        private CostCalculator $calculator,
        private Ledger $ledger,
    ) {}

    /** @param  array<string, mixed>  $remote  Pixelforge generation object */
    public function handle(Generation $generation, array $remote): Generation
    {
        return DB::transaction(function () use ($generation, $remote) {
            /** @var Generation $local */
            $local = Generation::query()->whereKey($generation->id)->lockForUpdate()->firstOrFail();

            $incoming = GenerationStatus::tryFrom((string) ($remote['status'] ?? ''))
                ?? throw new UnexpectedValueException('Unknown Pixelforge status ['.($remote['status'] ?? 'null').'].');

            $local->provider_id ??= $remote['id'] ?? null;
            $local->last_synced_at = now();

            if ($this->shouldTransition($local, $incoming)) {
                $this->transition($local, $incoming, $remote);
            } elseif ($local->status === GenerationStatus::Succeeded && $incoming === GenerationStatus::Succeeded) {
                // Re-fetching a finished generation hands out a fresh signed URL.
                $this->fillImage($local, $remote);
            }

            $local->save();

            return $local;
        });
    }

    /**
     * Mark a generation that Pixelforge never accepted (rejected at submission, or we gave up
     * retrying) as failed and release its hold. No-op if it already progressed.
     */
    public function failLocally(Generation $generation, string $code, string $message): Generation
    {
        return DB::transaction(function () use ($generation, $code, $message) {
            /** @var Generation $local */
            $local = Generation::query()->whereKey($generation->id)->lockForUpdate()->firstOrFail();

            if ($local->status->isFinal()) {
                return $local;
            }

            $local->fill([
                'status' => GenerationStatus::Failed,
                'error_code' => $code,
                'error_message' => $message,
                'hold_nano' => 0,
                'charge_nano' => 0,
                'completed_at' => now(),
            ])->save();

            return $local;
        });
    }

    private function shouldTransition(Generation $local, GenerationStatus $incoming): bool
    {
        if ($local->status->canTransitionTo($incoming)) {
            return true;
        }

        // If a create request timed out and we gave up, Pixelforge may still have accepted it.
        // When it later reports in, trust it: the user got the work and we were billed for it.
        return $local->status === GenerationStatus::Failed
            && $local->error_code === self::SUBMISSION_UNCONFIRMED
            && $local->billed_at === null
            && $incoming !== GenerationStatus::Failed;
    }

    /** @param  array<string, mixed>  $remote */
    private function transition(Generation $local, GenerationStatus $incoming, array $remote): void
    {
        if ($local->status === GenerationStatus::Failed) {
            // Reviving an unconfirmed submission: reserve credits again until it settles.
            $local->hold_nano = $local->estimated_max_charge_nano;
            $local->charge_nano = null;
            $local->completed_at = null;
        }

        $local->status = $incoming;
        $local->error_code = null;
        $local->error_message = null;
        $local->rates = $remote['rates'] ?? $local->rates;
        $local->started_at = self::time($remote['started_at'] ?? null) ?? $local->started_at;
        $local->completed_at = self::time($remote['completed_at'] ?? null) ?? $local->completed_at;

        match ($incoming) {
            GenerationStatus::Succeeded => $this->settle($local, $remote),
            GenerationStatus::Failed => $this->fail($local, $remote),
            default => null,
        };
    }

    /** @param  array<string, mixed>  $remote */
    private function settle(Generation $local, array $remote): void
    {
        $usage = $remote['usage'] ?? null;
        $rates = $remote['rates'] ?? null;

        if (! is_array($usage) || ! is_array($rates)) {
            // Throwing rolls back the transaction, so the webhook is retried / poll tries again.
            throw new UnexpectedValueException("Succeeded generation {$local->provider_id} is missing usage or rates.");
        }

        $local->usage = $usage;
        $local->rates = $rates;
        $local->provider_cost_nano = $this->calculator->cost($usage, $rates);
        $local->charge_nano = $this->calculator->charge($local->provider_cost_nano);
        $local->hold_nano = 0;
        $local->billed_at = now();
        $this->fillImage($local, $remote);
        $local->save();

        $this->ledger->chargeGeneration($local);
    }

    /** @param  array<string, mixed>  $remote */
    private function fail(Generation $local, array $remote): void
    {
        $local->error_code = $remote['error']['code'] ?? 'generation_failed';
        $local->error_message = $remote['error']['message'] ?? null;
        $local->hold_nano = 0;
        $local->charge_nano = 0;
    }

    /** @param  array<string, mixed>  $remote */
    private function fillImage(Generation $local, array $remote): void
    {
        if (! empty($remote['image_url'])) {
            $local->image_url = $remote['image_url'];
            $local->image_url_expires_at = self::time($remote['image_url_expires_at'] ?? null);
        }
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }
}
