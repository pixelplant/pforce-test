<?php

namespace App\Console\Commands;

use App\Domain\Generations\ApplyProviderUpdate;
use App\Domain\Generations\GenerationStatus;
use App\Integrations\Pixelforge\PixelforgeClient;
use App\Integrations\Pixelforge\PixelforgeException;
use App\Models\Generation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Webhook delivery isn't guaranteed, so in-flight generations that haven't heard from
 * Pixelforge recently are fetched and brought up to date.
 */
#[Signature('generations:sync {--stale=45 : Seconds without an update before a generation is polled}')]
#[Description('Poll Pixelforge for in-flight generations that have not received a webhook recently')]
class SyncActiveGenerations extends Command
{
    public function handle(PixelforgeClient $client, ApplyProviderUpdate $apply): int
    {
        $cutoff = now()->subSeconds((int) $this->option('stale'));

        $generations = Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('provider_id')
            // Every webhook or poll touches the row, so updated_at is "last heard from Pixelforge".
            ->where('updated_at', '<', $cutoff)
            ->oldest('updated_at')
            ->limit(30)
            ->get();

        foreach ($generations as $generation) {
            try {
                $apply->handle($generation, $client->getGeneration($generation->provider_id));
                $this->line("Synced {$generation->provider_id}");
            } catch (PixelforgeException $e) {
                if ($e->isRetryable()) {
                    $this->warn("Pixelforge busy ({$e->errorCode}); stopping until next run.");

                    break;
                }

                report($e);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return self::SUCCESS;
    }
}
