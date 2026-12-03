<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Reports\BuildUsageReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UsageReportRequest;
use Inertia\Inertia;
use Inertia\Response;

class UsageReportController extends Controller
{
    /**
     * Show credit spend, provider cost and profit per UTC day and per user,
     * checked against Pixelforge's own usage. Admins only (the request
     * authorizes).
     */
    public function __invoke(UsageReportRequest $request, BuildUsageReport $buildUsageReport): Response
    {
        return Inertia::render('admin/UsageReport', [
            'report' => $buildUsageReport->handle($request->startDate(), $request->endDate()),
            'maxRangeDays' => UsageReportRequest::MAX_RANGE_DAYS,
        ]);
    }
}
