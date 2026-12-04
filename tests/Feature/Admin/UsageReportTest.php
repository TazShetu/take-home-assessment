<?php

namespace Tests\Feature\Admin;

use App\Models\Generation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Factory prices: a succeeded generation costs Pixelforge $0.057875 and the
 * user $0.07234375. The docs' usage sample costs $0.30551 and $0.3818875.
 */
class UsageReportTest extends TestCase
{
    use RefreshDatabase;

    private const BASE_URL = 'https://pixelforge.test/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pixelforge.base_url' => self::BASE_URL,
            'pixelforge.api_key' => 'pf_test_key',
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-03 12:00:00'));
    }

    public function test_guests_are_redirected_to_login()
    {
        $this->get(route('admin.usage'))->assertRedirect(route('login'));
    }

    public function test_non_admins_are_forbidden()
    {
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->get(route('admin.usage'))
            ->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->get(route('admin.usage', ['start' => '2020-01-01', 'end' => '2026-12-03']))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_only_admins_have_the_report_ability()
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->assertTrue(Gate::forUser($admin)->allows('viewAdminReport'));
        $this->assertFalse(Gate::forUser($user)->allows('viewAdminReport'));

        // The sidebar shows the report link from this shared prop.
        $this->actingAs($admin)->get(route('generations.create'))
            ->assertInertia(fn (Assert $page) => $page->where('can.viewAdminReport', true));
        $this->actingAs($user)->get(route('generations.create'))
            ->assertInertia(fn (Assert $page) => $page->where('can.viewAdminReport', false));
    }

    public function test_report_sums_spend_cost_and_profit_per_day_and_user()
    {
        $alice = User::factory()->create(['name' => 'Alice', 'email' => 'alice@example.com']);
        $bob = User::factory()->create(['name' => 'Bob', 'email' => 'bob@example.com']);

        $this->succeeded($alice, '2026-12-03 09:00:00', count: 2);
        $this->succeeded($bob, '2026-12-03 10:00:00', priceNanos: 381_887_500, providerCostNanos: 305_510_000);
        $this->succeeded($alice, '2026-12-02 15:00:00');
        Generation::factory()->processing()->for($bob)->create();

        $this->fakeUsage([
            '2026-12-03' => ['generations' => 3, 'cost_usd' => '0.421260000'],
            '2026-12-02' => ['generations' => 1, 'cost_usd' => '0.057875000'],
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usage'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/UsageReport')
                ->where('report.startDate', '2026-11-04')
                ->where('report.endDate', '2026-12-03')
                ->where('maxRangeDays', 92)
                ->has('report.days', 2)
                // Newest day first. Bob spent the most that day, so he is listed first.
                ->where('report.days.0.date', '2026-12-03')
                ->where('report.days.0.totals.generations', 3)
                ->where('report.days.0.totals.spend.usd', '0.526575000')
                ->where('report.days.0.totals.providerCost.usd', '0.421260000')
                ->where('report.days.0.totals.profit.usd', '0.105315000')
                ->has('report.days.0.users', 2)
                ->where('report.days.0.users.0.name', 'Bob')
                ->where('report.days.0.users.0.email', 'bob@example.com')
                ->where('report.days.0.users.0.amounts.generations', 1)
                ->where('report.days.0.users.0.amounts.spend.usd', '0.381887500')
                ->where('report.days.0.users.0.amounts.providerCost.usd', '0.305510000')
                ->where('report.days.0.users.0.amounts.profit.usd', '0.076377500')
                ->where('report.days.0.users.1.name', 'Alice')
                ->where('report.days.0.users.1.amounts.generations', 2)
                ->where('report.days.0.users.1.amounts.spend.usd', '0.144687500')
                ->where('report.days.0.users.1.amounts.providerCost.usd', '0.115750000')
                ->where('report.days.0.users.1.amounts.profit.usd', '0.028937500')
                ->where('report.days.1.date', '2026-12-02')
                ->where('report.days.1.totals.spend.usd', '0.072343750')
                ->where('report.totals.generations', 4)
                ->where('report.totals.spend.usd', '0.598918750')
                ->where('report.totals.providerCost.usd', '0.479135000')
                ->where('report.totals.profit.usd', '0.119783750'),
            );
    }

    public function test_generation_is_reported_on_its_completion_day()
    {
        $user = User::factory()->create();
        $this->succeeded($user, '2026-12-03 00:00:10', overrides: ['created_at' => '2026-12-02 23:59:50']);
        $this->fakeUsage(['2026-12-03' => ['generations' => 1, 'cost_usd' => '0.057875000']]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usage'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('report.days', 1)
                ->where('report.days.0.date', '2026-12-03')
                ->where('report.days.0.pixelforge.matches', true),
            );
    }

    /**
     * @return array<string, array{array<string, string>, string, string}>
     */
    public static function invalidRanges(): array
    {
        return [
            '93 days' => [['start' => '2026-09-02', 'end' => '2026-12-03'], 'end', 'Choose a range of at most 92 days. This one has 93.'],
            'end before start' => [['start' => '2026-12-03', 'end' => '2026-12-01'], 'end', 'The end date must be on or after the start date.'],
            'future end' => [['start' => '2026-12-01', 'end' => '2026-12-04'], 'end', 'The end date cannot be in the future.'],
            'start too long before the default end' => [['start' => '2026-01-01'], 'end', 'Choose a range of at most 92 days. This one has 337.'],
            'not a date' => [['start' => '03/12/2026'], 'start', 'Enter the start date as YYYY-MM-DD.'],
        ];
    }

    /**
     * @param  array<string, string>  $range
     */
    #[DataProvider('invalidRanges')]
    public function test_invalid_ranges_are_rejected(array $range, string $field, string $message)
    {
        Http::fake();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usage', $range))
            ->assertRedirect(route('admin.usage'))
            ->assertSessionHasErrors([$field => $message]);

        // Rejected before Pixelforge is asked.
        Http::assertNothingSent();
    }

    public function test_a_92_day_range_is_accepted()
    {
        $this->fakeUsage([]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usage', ['start' => '2026-09-03', 'end' => '2026-12-03']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.startDate', '2026-09-03')
                ->where('report.endDate', '2026-12-03'),
            );

        Http::assertSent(fn (Request $request) => $request->url() === self::BASE_URL.'/usage?start_date=2026-09-03&end_date=2026-12-03');
    }

    public function test_deleted_users_still_count()
    {
        $user = User::factory()->create();
        $this->succeeded($user, '2026-12-03 09:00:00');
        $user->delete();

        $this->fakeUsage(['2026-12-03' => ['generations' => 1, 'cost_usd' => '0.057875000']]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usage'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.days.0.users.0.userId', null)
                ->where('report.days.0.users.0.name', 'Deleted user')
                ->where('report.days.0.users.0.email', null)
                ->where('report.days.0.users.0.amounts.spend.usd', '0.072343750')
                ->where('report.days.0.pixelforge.matches', true),
            );
    }

    public function test_failed_generations_add_no_cost()
    {
        $user = User::factory()->create();
        $this->succeeded($user, '2026-12-03 09:00:00');
        Generation::factory()->failed()->for($user)->create(['completed_at' => '2026-12-03 10:00:00']);
        Generation::factory()->failed()->for($user)->create(['completed_at' => '2026-12-01 10:00:00']);

        $this->fakeUsage(['2026-12-03' => ['generations' => 1, 'cost_usd' => '0.057875000']]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usage'))
            ->assertInertia(fn (Assert $page) => $page
                // A day with only failures has nothing to report.
                ->has('report.days', 1)
                ->where('report.days.0.totals.generations', 1)
                ->where('report.days.0.totals.providerCost.usd', '0.057875000')
                ->where('report.days.0.totals.profit.usd', '0.014468750'),
            );
    }

    public function test_days_match_pixelforge_usage()
    {
        $user = User::factory()->create();
        $this->succeeded($user, '2026-12-03 09:00:00', count: 2);
        $this->succeeded($user, '2026-12-01 09:00:00');

        $this->fakeUsage([
            '2026-12-03' => ['generations' => 2, 'cost_usd' => '0.115750000'],
            '2026-12-02' => ['generations' => 0, 'cost_usd' => '0.000000000'],
            '2026-12-01' => ['generations' => 1, 'cost_usd' => '0.057875000'],
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usage'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.pixelforgeAvailable', true)
                // An idle day on both sides is left out.
                ->has('report.days', 2)
                ->where('report.days.0.pixelforge', [
                    'generations' => 2,
                    'cost' => ['usd' => '0.115750000', 'display' => '$0.1158'],
                    'matches' => true,
                    'difference' => ['usd' => '0.000000000', 'display' => '$0.0000'],
                ])
                ->where('report.days.1.pixelforge.matches', true)
                ->where('report.pixelforgeTotal.matches', true)
                ->where('report.pixelforgeTotal.cost.usd', '0.173625000'),
            );
    }

    public function test_mismatch_is_flagged_with_difference()
    {
        $user = User::factory()->create();
        $this->succeeded($user, '2026-12-03 09:00:00');

        $this->fakeUsage([
            // One nanodollar more than we recorded.
            '2026-12-03' => ['generations' => 1, 'cost_usd' => '0.057875001'],
            // A generation made with the same key outside the app.
            '2026-12-02' => ['generations' => 1, 'cost_usd' => '0.020000000'],
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usage'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('report.days', 2)
                ->where('report.days.0.date', '2026-12-03')
                ->where('report.days.0.pixelforge.matches', false)
                ->where('report.days.0.pixelforge.difference.usd', '0.000000001')
                ->where('report.days.1.date', '2026-12-02')
                ->where('report.days.1.totals.generations', 0)
                ->where('report.days.1.pixelforge.matches', false)
                ->where('report.days.1.pixelforge.difference.usd', '0.020000000')
                ->where('report.pixelforgeTotal.matches', false)
                ->where('report.pixelforgeTotal.difference.usd', '0.020000001'),
            );
    }

    public function test_report_works_when_usage_is_unavailable()
    {
        $user = User::factory()->create();
        $this->succeeded($user, '2026-12-03 09:00:00');

        Http::fake([self::BASE_URL.'/usage*' => Http::response([
            'error' => ['type' => 'api_error', 'code' => 'provider_unavailable', 'message' => 'Overloaded.'],
        ], 503)]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usage'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.pixelforgeAvailable', false)
                ->where('report.pixelforgeTotal', null)
                ->where('report.days.0.pixelforge', null)
                ->where('report.days.0.totals.providerCost.usd', '0.057875000'),
            );
    }

    public function test_pixelforge_usage_is_reused_for_five_minutes()
    {
        $this->fakeUsage([]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.usage'))->assertOk();
        $this->actingAs($admin)->get(route('admin.usage'))->assertOk();
        Http::assertSentCount(1);

        $this->travel(301)->seconds();

        $this->actingAs($admin)->get(route('admin.usage'))->assertOk();
        Http::assertSentCount(2);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function succeeded(
        User $user,
        string $completedAt,
        int $count = 1,
        ?int $priceNanos = null,
        ?int $providerCostNanos = null,
        array $overrides = [],
    ): void {
        Generation::factory()->count($count)->succeeded()->for($user)->create(array_filter([
            'completed_at' => $completedAt,
            'price_nanos' => $priceNanos,
            'provider_cost_nanos' => $providerCostNanos,
            ...$overrides,
        ], fn (mixed $value) => $value !== null));
    }

    /**
     * Pixelforge's GET /v1/usage, with the given days.
     *
     * @param  array<string, array{generations: int, cost_usd: string}>  $days
     */
    private function fakeUsage(array $days): void
    {
        $data = [];

        foreach ($days as $date => $day) {
            $data[] = [
                'date' => $date,
                'generations' => $day['generations'],
                'input_text_tokens' => 0,
                'input_image_tokens' => 0,
                'output_tokens' => 0,
                'reasoning_tokens' => 0,
                'cost_usd' => $day['cost_usd'],
            ];
        }

        Http::fake([self::BASE_URL.'/usage*' => Http::response([
            'object' => 'usage',
            'data' => $data,
        ])]);
    }
}
