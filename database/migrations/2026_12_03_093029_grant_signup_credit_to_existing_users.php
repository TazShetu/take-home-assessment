<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Balances arrive after users have registered (D29). Each existing user
     * gets the same signup credit a new user gets, with its ledger row.
     * Generations made before balances existed are not charged afterwards.
     *
     * Users who already have a signup credit are skipped, so running this
     * twice changes nothing.
     */
    public function up(): void
    {
        $signupCreditNanos = config()->integer('pixelforge.signup_credit_nanos');

        DB::table('users')
            ->whereNotExists(fn ($query) => $query
                ->from('credit_transactions')
                ->whereColumn('credit_transactions.user_id', 'users.id')
                ->where('credit_transactions.type', 'signup_credit'))
            ->chunkById(500, function ($users) use ($signupCreditNanos) {
                foreach ($users as $user) {
                    DB::transaction(function () use ($user, $signupCreditNanos) {
                        $balanceAfter = (int) $user->credit_balance_nanos + $signupCreditNanos;

                        DB::table('users')->where('id', $user->id)->update(['credit_balance_nanos' => $balanceAfter]);

                        DB::table('credit_transactions')->insert([
                            'user_id' => $user->id,
                            'type' => 'signup_credit',
                            'amount_nanos' => $signupCreditNanos,
                            'balance_after_nanos' => $balanceAfter,
                            'created_at' => now(),
                        ]);
                    });
                }
            });
    }

    /**
     * Reverse the migrations.
     *
     * Not reversed: by now the credit may have been spent, and taking it back
     * would rewrite the ledger. Rolling back the earlier migrations drops the
     * balance and the ledger anyway.
     */
    public function down(): void
    {
        //
    }
};
