<?php

namespace App\Models;

use App\Enums\CreditTransactionType;
use Carbon\CarbonImmutable;
use Database\Factories\CreditTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to a user's credit balance. Rows are only ever added: the
 * balance always equals the sum of the user's amounts.
 *
 * Money columns are whole nanodollars (see App\Support\Nanodollars).
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $generation_id
 * @property CreditTransactionType $type
 * @property int $amount_nanos
 * @property int $balance_after_nanos
 * @property string|null $purchase_key
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 * @property-read Generation|null $generation
 */
#[Fillable([
    'user_id',
    'generation_id',
    'type',
    'amount_nanos',
    'balance_after_nanos',
    'purchase_key',
])]
class CreditTransaction extends Model
{
    /** @use HasFactory<CreditTransactionFactory> */
    use HasFactory;

    /** The ledger is append-only, so a row has no updated_at. */
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CreditTransactionType::class,
            'amount_nanos' => 'integer',
            'balance_after_nanos' => 'integer',
        ];
    }

    /**
     * Get the user whose balance changed.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the generation that was charged, for generation charges.
     *
     * @return BelongsTo<Generation, $this>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
