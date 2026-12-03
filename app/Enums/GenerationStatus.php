<?php

namespace App\Enums;

enum GenerationStatus: string
{
    /** Saved by us, not yet accepted by Pixelforge. */
    case Pending = 'pending';

    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    /**
     * How far along the lifecycle this status is.
     *
     * A generation only ever moves to a higher rank, which is how late or
     * out-of-order updates from Pixelforge are ignored. Succeeded and failed
     * share the top rank, so once a generation is final it never changes.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Pending => 0,
            self::Queued => 1,
            self::Processing => 2,
            self::Succeeded, self::Failed => 3,
        };
    }

    /**
     * Whether the generation has finished, successfully or not.
     */
    public function isFinal(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }

    /**
     * Get the display label for the status.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Sending to Pixelforge',
            self::Queued => 'Queued',
            self::Processing => 'Generating',
            self::Succeeded => 'Succeeded',
            self::Failed => 'Failed',
        };
    }
}
