<?php

namespace App\Actions\Reports;

use App\Data\Pixelforge\DailyUsage;
use App\Data\Reports\PixelforgeComparison;
use App\Data\Reports\UsageAmounts;
use App\Data\Reports\UsageReport;
use App\Data\Reports\UsageReportDay;
use App\Data\Reports\UsageReportUser;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

/**
 * The admin usage report: per UTC day and per user, what users were charged,
 * what Pixelforge charged us, and the profit.
 *
 * Generations count on the UTC day they completed, because that is the day
 * Pixelforge bills them. Pixelforge's GET /v1/usage is the source of truth
 * for provider cost, so every day is checked against it.
 *
 * @phpstan-type ReportRow array{day: string, user_id: int|null, generations: int, spend_nanos: int, provider_cost_nanos: int}
 */
class BuildUsageReport
{
    /**
     * Pixelforge's numbers are reused for 5 minutes. Its rate limit is shared
     * with sending generations, and admins may reload the report often.
     */
    public const PIXELFORGE_CACHE_SECONDS = 300;

    public function __construct(private PixelforgeClient $pixelforge)
    {
        //
    }

    public function handle(CarbonImmutable $startDate, CarbonImmutable $endDate): UsageReport
    {
        $rows = $this->succeededGenerationsPerDayAndUser($startDate, $endDate);
        $usersById = $this->usersById($rows);
        $pixelforgeUsage = $this->pixelforgeUsage($startDate, $endDate);

        $days = [];

        foreach ($this->datesWithUsage($rows, $pixelforgeUsage) as $date) {
            $days[] = $this->day($date, $rows->where('day', $date), $usersById, $pixelforgeUsage);
        }

        return new UsageReport(
            startDate: $startDate->toDateString(),
            endDate: $endDate->toDateString(),
            days: $days,
            totals: $this->amounts($rows),
            pixelforgeTotal: $pixelforgeUsage === null ? null : PixelforgeComparison::between(
                ourProviderCostNanos: (int) $rows->sum('provider_cost_nanos'),
                pixelforgeGenerations: (int) collect($pixelforgeUsage)->sum('generations'),
                pixelforgeCostNanos: (int) collect($pixelforgeUsage)->sum('costNanos'),
            ),
            pixelforgeAvailable: $pixelforgeUsage !== null,
        );
    }

    /**
     * One row per day and user, summed by the database.
     *
     * Failed generations are left out: they cost the user and us nothing.
     *
     * @return Collection<int, ReportRow>
     */
    private function succeededGenerationsPerDayAndUser(CarbonImmutable $startDate, CarbonImmutable $endDate): Collection
    {
        return Generation::query()
            ->toBase()
            ->selectRaw('DATE(completed_at) as day, user_id')
            ->selectRaw('COUNT(*) as generations')
            ->selectRaw('SUM(price_nanos) as spend_nanos')
            ->selectRaw('SUM(provider_cost_nanos) as provider_cost_nanos')
            ->where('status', GenerationStatus::Succeeded->value)
            ->where('completed_at', '>=', $startDate->startOfDay())
            ->where('completed_at', '<', $endDate->addDay()->startOfDay())
            ->groupBy('day', 'user_id')
            ->get()
            ->map(fn (object $row): array => [
                'day' => (string) $row->day,
                'user_id' => $row->user_id === null ? null : (int) $row->user_id,
                'generations' => (int) $row->generations,
                // MySQL returns SUM() as a decimal string.
                'spend_nanos' => (int) $row->spend_nanos,
                'provider_cost_nanos' => (int) $row->provider_cost_nanos,
            ])
            ->values();
    }

    /**
     * @param  Collection<int, ReportRow>  $rows
     * @return Collection<int, User>
     */
    private function usersById(Collection $rows): Collection
    {
        $userIds = $rows->pluck('user_id')->filter()->unique()->values();

        return User::query()
            ->whereIn('id', $userIds)
            ->get(['id', 'name', 'email'])
            ->keyBy('id');
    }

    /**
     * Pixelforge's bill for each day, or null when it cannot be loaded. The
     * report then still shows our own numbers.
     *
     * @return array<string, DailyUsage>|null
     */
    private function pixelforgeUsage(CarbonImmutable $startDate, CarbonImmutable $endDate): ?array
    {
        try {
            // The raw response is cached, because the cache store only keeps
            // plain values. It is read into DailyUsage objects every time.
            $response = Cache::remember(
                "pixelforge-usage:{$startDate->toDateString()}:{$endDate->toDateString()}",
                self::PIXELFORGE_CACHE_SECONDS,
                fn (): array => $this->pixelforge->usage($startDate, $endDate),
            );

            return DailyUsage::listFromResponse($response);
        } catch (PixelforgeException|UnexpectedValueException $exception) {
            Log::warning('Could not load Pixelforge usage for the admin report.', [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Every day with usage on our side or Pixelforge's, newest first.
     *
     * A day only Pixelforge has is kept: those are generations we never
     * recorded, and the report has to show them.
     *
     * @param  Collection<int, ReportRow>  $rows
     * @param  array<string, DailyUsage>|null  $pixelforgeUsage
     * @return list<string>
     */
    private function datesWithUsage(Collection $rows, ?array $pixelforgeUsage): array
    {
        $ourDates = $rows->map(fn (array $row): string => $row['day'])->all();

        $pixelforgeDates = array_keys(array_filter(
            $pixelforgeUsage ?? [],
            fn (DailyUsage $day): bool => $day->generations > 0 || $day->costNanos !== 0,
        ));

        $dates = array_unique([...$ourDates, ...$pixelforgeDates]);
        rsort($dates);

        return $dates;
    }

    /**
     * @param  Collection<int, ReportRow>  $dayRows
     * @param  Collection<int, User>  $usersById
     * @param  array<string, DailyUsage>|null  $pixelforgeUsage
     */
    private function day(string $date, Collection $dayRows, Collection $usersById, ?array $pixelforgeUsage): UsageReportDay
    {
        $users = $dayRows
            ->sortByDesc('spend_nanos')
            ->map(function (array $row) use ($usersById): UsageReportUser {
                $user = $row['user_id'] === null ? null : $usersById->get($row['user_id']);

                return new UsageReportUser(
                    userId: $user?->id,
                    name: $user === null ? UsageReportUser::DELETED_USER_NAME : $user->name,
                    email: $user?->email,
                    amounts: $this->amounts(collect([$row])),
                );
            })
            ->all();

        $pixelforgeComparison = null;

        if ($pixelforgeUsage !== null) {
            // Pixelforge lists every day in the range, with zeros when idle.
            $pixelforgeDay = $pixelforgeUsage[$date] ?? new DailyUsage($date, generations: 0, costNanos: 0);

            $pixelforgeComparison = PixelforgeComparison::between(
                ourProviderCostNanos: (int) $dayRows->sum('provider_cost_nanos'),
                pixelforgeGenerations: $pixelforgeDay->generations,
                pixelforgeCostNanos: $pixelforgeDay->costNanos,
            );
        }

        return new UsageReportDay(
            date: $date,
            totals: $this->amounts($dayRows),
            users: array_values($users),
            pixelforge: $pixelforgeComparison,
        );
    }

    /**
     * @param  Collection<int, ReportRow>  $rows
     */
    private function amounts(Collection $rows): UsageAmounts
    {
        return UsageAmounts::fromNanos(
            generations: (int) $rows->sum('generations'),
            spendNanos: (int) $rows->sum('spend_nanos'),
            providerCostNanos: (int) $rows->sum('provider_cost_nanos'),
        );
    }
}
