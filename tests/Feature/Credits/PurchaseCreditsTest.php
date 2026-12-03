<?php

namespace Tests\Feature\Credits;

use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PurchaseCreditsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login()
    {
        $this->post(route('credits.purchases.store'), ['pack' => 10, 'purchase_key' => (string) Str::uuid()])
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_purchase_adds_to_balance()
    {
        $user = User::factory()->withCredit(250_000_000)->create();
        $purchaseKey = (string) Str::uuid();

        $this->actingAs($user)
            ->from(route('generations.create'))
            ->post(route('credits.purchases.store'), ['pack' => 10, 'purchase_key' => $purchaseKey])
            ->assertRedirect(route('generations.create'))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Added $10.00 in credits.']);

        $this->assertSame(10_250_000_000, $user->fresh()->credit_balance_nanos);

        $purchase = $user->creditTransactions()->sole();
        $this->assertSame(CreditTransactionType::Purchase, $purchase->type);
        $this->assertSame(10_000_000_000, $purchase->amount_nanos);
        $this->assertSame(10_250_000_000, $purchase->balance_after_nanos);
        $this->assertSame($purchaseKey, $purchase->purchase_key);
    }

    public function test_repeated_purchase_key_credits_once()
    {
        $user = User::factory()->create();
        $purchase = ['pack' => 10, 'purchase_key' => (string) Str::uuid()];

        // A double click sends the same key twice. Both requests succeed.
        $this->actingAs($user)->post(route('credits.purchases.store'), $purchase)->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('credits.purchases.store'), $purchase)->assertSessionHasNoErrors();

        $this->assertSame(10_000_000_000, $user->fresh()->credit_balance_nanos);
        $this->assertSame(1, $user->creditTransactions()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidPurchases(): array
    {
        $key = '5f0c6f2e-8b1e-4a51-9d55-0d9c1b1e2a7f';

        return [
            'no pack' => [['purchase_key' => $key], 'pack', 'Choose a credit pack.'],
            'a pack we do not sell' => [['pack' => 7, 'purchase_key' => $key], 'pack', 'Choose one of the credit packs.'],
            'a fraction' => [['pack' => '10.5', 'purchase_key' => $key], 'pack', 'Choose one of the credit packs.'],
            'a negative amount' => [['pack' => -10, 'purchase_key' => $key], 'pack', 'Choose one of the credit packs.'],
            'not a number' => [['pack' => 'ten', 'purchase_key' => $key], 'pack', 'Choose one of the credit packs.'],
            'no purchase key' => [['pack' => 10], 'purchase_key', 'This purchase could not be completed. Please try again.'],
            'a purchase key that is not a UUID' => [['pack' => 10, 'purchase_key' => 'abc'], 'purchase_key', 'This purchase could not be completed. Please try again.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidPurchases')]
    public function test_unknown_pack_is_rejected(array $input, string $field, string $message)
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('credits.purchases.store'), $input)
            ->assertSessionHasErrors([$field => $message]);

        $this->assertSame(0, $user->fresh()->credit_balance_nanos);
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_an_amount_sent_with_the_pack_is_ignored()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('credits.purchases.store'), [
            'pack' => 5,
            'purchase_key' => (string) Str::uuid(),
            'amount' => 1000,
            'amount_nanos' => 1_000_000_000_000,
        ]);

        $this->assertSame(5_000_000_000, $user->fresh()->credit_balance_nanos);
    }

    public function test_another_users_purchase_key_is_refused()
    {
        $purchaseKey = (string) Str::uuid();
        $owner = User::factory()->create();
        $this->actingAs($owner)->post(route('credits.purchases.store'), ['pack' => 5, 'purchase_key' => $purchaseKey]);

        $other = User::factory()->create();
        $this->actingAs($other)
            ->post(route('credits.purchases.store'), ['pack' => 25, 'purchase_key' => $purchaseKey])
            ->assertSessionHasErrors(['purchase_key' => 'This purchase could not be completed. Please try again.']);

        $this->assertSame(0, $other->fresh()->credit_balance_nanos);
        $this->assertSame(5_000_000_000, $owner->fresh()->credit_balance_nanos);
        $this->assertSame(1, CreditTransaction::count());
    }

    public function test_pages_share_the_balance_and_packs()
    {
        $user = User::factory()->withCredit(1_250_000_000)->create();

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('credits.balance', ['usd' => '1.250000000', 'display' => '$1.2500'])
                ->where('credits.available', ['usd' => '1.250000000', 'display' => '$1.2500'])
                ->where('credits.packs', [
                    ['usd' => 5, 'label' => '$5.00'],
                    ['usd' => 10, 'label' => '$10.00'],
                    ['usd' => 25, 'label' => '$25.00'],
                ])
                // The raw columns stay out of the user object.
                ->missing('auth.user.credit_balance_nanos')
                ->missing('auth.user.is_admin'),
            );
    }
}
