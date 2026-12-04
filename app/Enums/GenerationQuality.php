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

    /**
     * Get every option as a value and label, for select inputs.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $option) => ['value' => $option->value, 'label' => $option->label()],
            self::cases(),
        );
    }
}
