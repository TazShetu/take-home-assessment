<?php

namespace Tests\Feature\Credits;

use App\Actions\Generations\ApplyGenerationSnapshot;
use App\Data\Pixelforge\GenerationSnapshot;
use App\Enums\CreditTransactionType;
use App\Jobs\SubmitGenerationToPixelforge;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

/**
 * A medium 1024x1024 image with a 100-character prompt can cost at most
 * $0.08643125 at the published rates. The usage below (25 text, 1,100
 * output and 1,100 reasoning tokens) costs the user $0.07234375.
 */
class BalanceChargingTest extends TestCase
{
    use RefreshDatabase;

    private const MAX_PRICE_NANOS = 86_431_250;

    private const PRICE_NANOS = 72_343_750;

    private const RATES = [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ];

    public function test_generation_is_blocked_when_maximum_exceeds_available_credit()
    {
        Queue::fake([SubmitGenerationToPixelforge::class]);
        $user = User::factory()->withCredit(50_000_000)->create();

        $this->actingAs($user)
            ->from(route('generations.create'))
            ->post(route('generations.store'), $this->validInput())
            ->assertRedirect(route('generations.create'))
            ->assertSessionHasErrors(['credits' => 'This could cost up to $0.0864 and you have $0.0500 available.']);

        $this->assertDatabaseCount('generations', 0);
        Queue::assertNotPushed(SubmitGenerationToPixelforge::class);
    }

    public function test_exactly_enough_credit_is_enough()
    {
        Queue::fake([SubmitGenerationToPixelforge::class]);
        $user = User::factory()->withCredit(self::MAX_PRICE_NANOS)->create();

        $this->actingAs($user)
            ->post(route('generations.store'), $this->validInput())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('generations', 1);
    }

    public function test_in_flight_reservations_reduce_available_credit()
    {
        Queue::fake([SubmitGenerationToPixelforge::class]);
        $user = User::factory()->withCredit(100_000_000)->create();

        // The first one reserves its $0.0864 maximum, leaving $0.0136.
        $this->actingAs($user)->post(route('generations.store'), $this->validInput())->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->post(route('generations.store'), $this->validInput())
            ->assertSessionHasErrors(['credits' => 'This could cost up to $0.0864 and you have $0.0136 available.']);

        $this->assertDatabaseCount('generations', 1);
        Queue::assertPushed(SubmitGenerationToPixelforge::class, 1);

        // Nothing has been taken yet: only reserved.
        $this->assertSame(100_000_000, $user->fresh()->credit_balance_nanos);
        $this->actingAs($user)->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('credits.balance.usd', '0.100000000')
                ->where('credits.available.usd', '0.013568750'),
            );
    }

    public function test_success_debits_exact_price_and_releases_reservation()
    {
        $user = User::factory()->withCredit(1_000_000_000)->create();
        $generation = Generation::factory()->processing()->for($user)->create();
        $this->assertSame(1_000_000_000 - self::MAX_PRICE_NANOS, $user->availableCreditNanos());

        $this->apply($generation, $this->succeededSnapshot($generation));

        $user->refresh();
        $this->assertSame(927_656_250, $user->credit_balance_nanos);
        $this->assertSame(927_656_250, $user->availableCreditNanos());

        $charge = CreditTransaction::sole();
        $this->assertSame($user->id, $charge->user_id);
        $this->assertSame($generation->id, $charge->generation_id);
        $this->assertSame(CreditTransactionType::GenerationCharge, $charge->type);
        $this->assertSame(-self::PRICE_NANOS, $charge->amount_nanos);
        $this->assertSame(927_656_250, $charge->balance_after_nanos);
    }

    public function test_duplicate_success_debits_once()
    {
        $user = User::factory()->withCredit(1_000_000_000)->create();
        $generation = Generation::factory()->processing()->for($user)->create();

        $this->apply($generation, $this->succeededSnapshot($generation));
        $this->apply($generation, $this->succeededSnapshot($generation));

        $this->assertSame(1, CreditTransaction::count());
        $this->assertSame(1_000_000_000 - self::PRICE_NANOS, $user->fresh()->credit_balance_nanos);
    }

    public function test_failure_costs_nothing_and_releases_reservation()
    {
        $user = User::factory()->withCredit(1_000_000_000)->create();
        $generation = Generation::factory()->processing()->for($user)->create();

        $this->apply($generation, $this->snapshot($generation, 'failed', [
            'error' => ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'],
            'completed_at' => '2026-12-03T10:00:21Z',
        ]));

        $user->refresh();
        $this->assertSame(1_000_000_000, $user->credit_balance_nanos);
        $this->assertSame(1_000_000_000, $user->availableCreditNanos());
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_charge_above_maximum_is_taken_and_logged()
    {
        Queue::fake([SubmitGenerationToPixelforge::class]);
        Log::spy();

        // Pixelforge's rates for this generation were higher than our
        // estimate, so the actual price ends up above the reserved maximum.
        $user = User::factory()->withCredit(50_000_000)->create();
        $generation = Generation::factory()->processing()->for($user)->create(['max_price_nanos' => 40_000_000]);

        $this->apply($generation, $this->succeededSnapshot($generation));

        $this->assertSame(-22_343_750, $user->fresh()->credit_balance_nanos);
        Log::shouldHaveReceived('warning')->with(
            'A generation cost more than the maximum it reserved.',
            Mockery::on(fn (array $context) => $context['generation_id'] === $generation->id
                && $context['price_nanos'] === self::PRICE_NANOS
                && $context['max_price_nanos'] === 40_000_000),
        )->once();

        // A negative balance blocks the next generation until the user buys credits.
        $this->actingAs($user)
            ->post(route('generations.store'), $this->validInput())
            ->assertSessionHasErrors(['credits' => 'This could cost up to $0.0864 and you have -$0.0223 available.']);
    }

    public function test_success_for_a_deleted_user_charges_no_one()
    {
        $user = User::factory()->withCredit(1_000_000_000)->create();
        $generation = Generation::factory()->processing()->for($user)->create();
        $user->delete();

        $this->assertTrue($this->apply($generation->fresh(), $this->succeededSnapshot($generation)));

        $this->assertSame(self::PRICE_NANOS, $generation->fresh()->price_nanos);
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    private function apply(Generation $generation, GenerationSnapshot $snapshot): bool
    {
        return app(ApplyGenerationSnapshot::class)->handle($generation, $snapshot, source: 'webhook');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function snapshot(Generation $generation, string $status, array $overrides = []): GenerationSnapshot
    {
        return GenerationSnapshot::fromArray(array_merge([
            'id' => $generation->pixelforge_id,
            'status' => $status,
            'metadata' => [],
            'usage' => null,
            'rates' => self::RATES,
            'error' => null,
            'created_at' => '2026-12-03T10:00:00Z',
            'started_at' => '2026-12-03T10:00:05Z',
            'completed_at' => null,
        ], $overrides));
    }

    private function succeededSnapshot(Generation $generation): GenerationSnapshot
    {
        return $this->snapshot($generation, 'succeeded', [
            'usage' => [
                'input_text_tokens' => 25,
                'input_image_tokens' => 0,
                'output_tokens' => 1100,
                'reasoning_tokens' => 1100,
                'total_tokens' => 2225,
            ],
            'image_url' => 'https://pixelforge.promptedit.dev/images/'.$generation->pixelforge_id.'.png',
            'image_url_expires_at' => '2026-12-04T10:00:21Z',
            'completed_at' => '2026-12-03T10:00:21Z',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validInput(): array
    {
        return [
            'prompt' => str_repeat('a', 100),
            'size' => '1024x1024',
            'quality' => 'medium',
        ];
    }
}
