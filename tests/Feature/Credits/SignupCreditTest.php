<?php

namespace Tests\Feature\Credits;

use App\Actions\Credits\RecordCreditTransaction;
use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SignupCreditTest extends TestCase
{
    use RefreshDatabase;

    private const SIGNUP_CREDIT_NANOS = 1_000_000_000;

    public function test_new_users_get_the_signup_credit()
    {
        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::where('email', 'test@example.com')->sole();
        $this->assertSame(self::SIGNUP_CREDIT_NANOS, $user->credit_balance_nanos);

        $credit = $user->creditTransactions()->sole();
        $this->assertSame(CreditTransactionType::SignupCredit, $credit->type);
        $this->assertSame(self::SIGNUP_CREDIT_NANOS, $credit->amount_nanos);
        $this->assertSame(self::SIGNUP_CREDIT_NANOS, $credit->balance_after_nanos);
    }

    public function test_existing_users_get_the_signup_credit_once_when_balances_ship()
    {
        // A user from before balances has no ledger rows. A user who registered
        // after balances shipped already has the signup credit.
        $userFromBeforeBalances = User::factory()->create();
        $newerUser = User::factory()->create();
        app(RecordCreditTransaction::class)->handle($newerUser, CreditTransactionType::SignupCredit, self::SIGNUP_CREDIT_NANOS);

        $this->runSignupCreditMigration();
        $this->runSignupCreditMigration();

        // Each user has exactly one signup credit, even after a second run.
        $this->assertSame(self::SIGNUP_CREDIT_NANOS, $userFromBeforeBalances->fresh()->credit_balance_nanos);
        $this->assertSame(self::SIGNUP_CREDIT_NANOS, $userFromBeforeBalances->creditTransactions()->sole()->balance_after_nanos);
        $this->assertSame(self::SIGNUP_CREDIT_NANOS, $newerUser->fresh()->credit_balance_nanos);
        $this->assertSame(1, $newerUser->creditTransactions()->count());
        $this->assertSame(2, CreditTransaction::where('type', CreditTransactionType::SignupCredit)->count());
    }

    private function runSignupCreditMigration(): void
    {
        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_03_093029_grant_signup_credit_to_existing_users.php');

        $migration->up();
    }
}
