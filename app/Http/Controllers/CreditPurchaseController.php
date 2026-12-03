<?php

namespace App\Http\Controllers;

use App\Actions\Credits\PurchaseCredits;
use App\Http\Requests\Credits\PurchaseCreditsRequest;
use App\Support\Nanodollars;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class CreditPurchaseController extends Controller
{
    /**
     * Add a credit pack to the user's balance. Nothing is paid: purchases
     * are fake.
     */
    public function __invoke(PurchaseCreditsRequest $request, PurchaseCredits $purchaseCredits): RedirectResponse
    {
        $purchase = $purchaseCredits->handle($request->user(), $request->packUsd(), $request->purchaseKey());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Added :amount in credits.', ['amount' => Nanodollars::display($purchase->amount_nanos, decimals: 2)]),
        ]);

        return back();
    }
}
