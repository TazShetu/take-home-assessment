<?php

namespace Database\Factories;

use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Ledger rows on their own. They do not change the user's balance: use the
 * actions for that.
 *
 * @extends Factory<CreditTransaction>
 */
class CreditTransactionFactory extends Factory
{
    /**
     * Define the model's default state: a $10 purchase.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => CreditTransactionType::Purchase,
            'amount_nanos' => 10_000_000_000,
            'balance_after_nanos' => 10_000_000_000,
            'purchase_key' => (string) Str::uuid(),
        ];
    }
}
