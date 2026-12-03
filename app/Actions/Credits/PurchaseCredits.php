<?php

namespace App\Actions\Credits;

use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Models\User;
use App\Support\Nanodollars;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * "Buy credits": a fake purchase that adds one of the configured packs.
 */
class PurchaseCredits
{
    public function __construct(private RecordCreditTransaction $recordCreditTransaction)
    {
        //
    }

    /**
     * Add the pack to the user's balance, once per purchase key.
     *
     * The browser makes the key when the dialog opens. A double click or a
     * retried request sends the same key again and gets the first purchase
     * back instead of a second one.
     *
     * @throws InvalidArgumentException when the pack is not one we sell
     * @throws ValidationException when another user's purchase used the key
     */
    public function handle(User $user, int $packUsd, string $purchaseKey): CreditTransaction
    {
        if (! in_array($packUsd, config()->array('pixelforge.credit_packs_usd'), true)) {
            throw new InvalidArgumentException("There is no \${$packUsd} credit pack.");
        }

        return DB::transaction(function () use ($user, $packUsd, $purchaseKey): CreditTransaction {
            // One purchase at a time per user, so two requests with the same
            // key cannot both miss the earlier one.
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);

            $earlierPurchase = CreditTransaction::query()->where('purchase_key', $purchaseKey)->first();

            if ($earlierPurchase !== null) {
                if ($earlierPurchase->user_id !== $lockedUser->id) {
                    throw ValidationException::withMessages([
                        'purchase_key' => __('This purchase could not be completed. Please try again.'),
                    ]);
                }

                return $earlierPurchase;
            }

            return $this->recordCreditTransaction->handle(
                user: $lockedUser,
                type: CreditTransactionType::Purchase,
                amountNanos: $packUsd * Nanodollars::PER_USD,
                purchaseKey: $purchaseKey,
            );
        });
    }
}
