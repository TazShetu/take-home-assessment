<?php

namespace App\Models;

use App\Enums\PixelforgeEventOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A webhook event Pixelforge sent us, kept to ignore repeated deliveries and
 * as a record of what each event did.
 *
 * @property int $id
 * @property string $event_id
 * @property string $type
 * @property string|null $pixelforge_generation_id
 * @property int|null $generation_id
 * @property int|null $delivery_attempt
 * @property PixelforgeEventOutcome|null $outcome
 * @property array<array-key, mixed> $payload
 * @property CarbonImmutable|null $created_at
 * @property-read Generation|null $generation
 */
#[Fillable([
    'event_id',
    'type',
    'pixelforge_generation_id',
    'generation_id',
    'delivery_attempt',
    'outcome',
    'payload',
])]
class PixelforgeWebhookEvent extends Model
{
    /** Events are never edited after they are recorded. */
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'outcome' => PixelforgeEventOutcome::class,
            'payload' => 'array',
            'delivery_attempt' => 'integer',
        ];
    }

    /**
     * Get the generation the event was about, if it matched one of ours.
     *
     * @return BelongsTo<Generation, $this>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
