<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $generation_id
 * @property string $type
 * @property int $amount_nano
 * @property string $description
 * @property CarbonImmutable $created_at
 */
class LedgerEntry extends Model
{
    public const SIGNUP_BONUS = 'signup_bonus';

    public const TOP_UP = 'top_up';

    public const GENERATION_CHARGE = 'generation_charge';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_nano' => 'integer'];
    }

    /** @return BelongsTo<Generation, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
