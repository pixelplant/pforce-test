<?php

namespace App\Domain\Billing;

use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Every change to a user's balance goes through here and leaves a ledger entry,
 * so `users.balance_nano` always equals the sum of that user's entries.
 */
class Ledger
{
    public function credit(User $user, string $type, int $amountNano, string $description): LedgerEntry
    {
        return DB::transaction(function () use ($user, $type, $amountNano, $description) {
            $entry = $user->ledgerEntries()->create([
                'type' => $type,
                'amount_nano' => $amountNano,
                'description' => $description,
            ]);

            User::whereKey($user->id)->increment('balance_nano', $amountNano);

            return $entry;
        });
    }

    /**
     * Charge a succeeded generation. Must run inside the transaction that marks it billed;
     * the unique (generation_id, type) index makes a second charge impossible even if
     * that guard were bypassed.
     */
    public function chargeGeneration(Generation $generation): void
    {
        $generation->user->ledgerEntries()->create([
            'generation_id' => $generation->id,
            'type' => LedgerEntry::GENERATION_CHARGE,
            'amount_nano' => -$generation->charge_nano,
            'description' => 'Image generation '.$generation->provider_id,
        ]);

        User::whereKey($generation->user_id)->decrement('balance_nano', $generation->charge_nano);
    }

    /** Credits reserved by generations that are still in flight. */
    public function heldNano(User $user): int
    {
        return (int) $user->generations()->sum('hold_nano');
    }

    /** What the user can spend right now: settled balance minus in-flight holds. */
    public function availableNano(User $user): int
    {
        return (int) User::whereKey($user->id)->value('balance_nano') - $this->heldNano($user);
    }
}
