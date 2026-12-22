<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\SubscriptionIndexRequest;
use App\Platform\SubscriptionDirectory;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __invoke(SubscriptionIndexRequest $request, SubscriptionDirectory $directory): View
    {
        return view('super-admin.subscriptions.index', [
            'subscriptions' => $directory->paginate($request),
            'plans' => $directory->plans(),
            'statusCounts' => $directory->statusCounts(),
            'statuses' => SubscriptionStatus::cases(),
        ]);
    }
}
