<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\AnalyticsRequest;
use App\Platform\PlatformAnalytics;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function __invoke(AnalyticsRequest $request, PlatformAnalytics $analytics): View
    {
        return view('super-admin.analytics', [
            'from' => $request->fromDate(),
            'to' => $request->toDate(),
            'report' => $analytics->report($request->fromDate(), $request->toDate()),
        ]);
    }
}
