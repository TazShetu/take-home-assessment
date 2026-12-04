<?php

namespace App\Enums;

enum GenerationSize: string
{
    case Square = '1024x1024';
    case Landscape = '1536x1024';
    case Portrait = '1024x1536';

    /**
     * Get the display label for the size.
     */
    public function label(): string
    {
        return match ($this) {
            self::Square => 'Square (1024 × 1024)',
            self::Landscape => 'Landscape (1536 × 1024)',
            self::Portrait => 'Portrait (1024 × 1536)',
        };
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
