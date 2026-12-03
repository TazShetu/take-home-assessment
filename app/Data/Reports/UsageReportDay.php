<?php

namespace App\Data\Reports;

/**
 * One UTC day of the report: the day's totals, the same numbers per user,
 * and Pixelforge's bill for the day when it could be loaded.
 */
readonly class UsageReportDay
{
    /**
     * @param  string  $date  YYYY-MM-DD, in UTC.
     * @param  list<UsageReportUser>  $users
     */
    public function __construct(
        public string $date,
        public UsageAmounts $totals,
        public array $users,
        public ?PixelforgeComparison $pixelforge,
    ) {
        //
    }
}
