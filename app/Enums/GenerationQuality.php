<?php

namespace App\Enums;

enum GenerationQuality: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    /**
     * Get the display label for the quality.
     */
    public function label(): string
    {
        return ucfirst($this->value);
    }
}
