<?php

namespace App\Data\Reports;

/**
 * Credit spend, provider cost and profit per UTC day and per user, checked
 * against Pixelforge's GET /v1/usage for the same days.
 */
readonly class UsageReport
{
    /**
     * @param  string  $startDate  YYYY-MM-DD, inclusive.
     * @param  string  $endDate  YYYY-MM-DD, inclusive.
     * @param  list<UsageReportDay>  $days  Newest first. Days with no usage on either side are left out.
     * @param  PixelforgeComparison|null  $pixelforgeTotal  Null when Pixelforge's usage could not be loaded.
     */
    public function __construct(
        public string $startDate,
        public string $endDate,
        public array $days,
        public UsageAmounts $totals,
        public ?PixelforgeComparison $pixelforgeTotal,
        public bool $pixelforgeAvailable,
    ) {
        //
    }
}
