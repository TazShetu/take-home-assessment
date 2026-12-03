<?php

namespace App\Actions\Credits;

use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;

/**
 * The one place a balance changes: it moves the balance and writes the
 * ledger row together, so the balance always equals the sum of the ledger.
 *
 * Call it inside a database transaction, with the user's row locked
 * (lockForUpdate) or just created, so no other change can interleave.
 */
class RecordCreditTransaction
{
    /**
     * @param  int  $amountNanos  Positive adds credit, negative takes it away.
     */
    public function handle(
        User $user,
        CreditTransactionType $type,
        int $amountNanos,
        ?Generation $generation = null,
        ?string $purchaseKey = null,
    ): CreditTransaction {
        $user->credit_balance_nanos += $amountNanos;
        $user->save();

        return $user->creditTransactions()->create([
            'generation_id' => $generation?->id,
            'type' => $type,
            'amount_nanos' => $amountNanos,
            'balance_after_nanos' => $user->credit_balance_nanos,
            'purchase_key' => $purchaseKey,
        ]);
    }
}
