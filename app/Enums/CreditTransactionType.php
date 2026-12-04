<?php

namespace App\Enums;

/**
 * Why a user's credit balance changed.
 */
enum CreditTransactionType: string
{
    /** The starting credit every user gets once. */
    case SignupCredit = 'signup_credit';

    /** A fake "Buy credits" purchase of one of the configured packs. */
    case Purchase = 'purchase';

    /** The actual price of a succeeded generation, taken once. */
    case GenerationCharge = 'generation_charge';

    /**
     * Get the display label for the type.
     */
    public function label(): string
    {
        return match ($this) {
            self::SignupCredit => 'Signup credit',
            self::Purchase => 'Credit purchase',
            self::GenerationCharge => 'Generation',
        };
    }
}
