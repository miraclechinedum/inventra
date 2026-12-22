<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\ActivityIndexRequest;
use App\Platform\PlatformActivity;
use App\Platform\PlatformOverview;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(ActivityIndexRequest $request, PlatformOverview $overview, PlatformActivity $activity): View
    {
        return view('super-admin.dashboard', [
            'metrics' => $overview->metrics(),
            'entries' => $activity->paginate($request),
            'typeOptions' => $activity->typeOptions(),
            'adminOptions' => $activity->adminOptions(),
        ]);
    }
}
