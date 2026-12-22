<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Actions\Platform\ActivateBusiness;
use App\Actions\Platform\SuspendBusiness;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\ActivateBusinessRequest;
use App\Http\Requests\SuperAdmin\SuspendBusinessRequest;
use App\Models\Business;
use Illuminate\Http\RedirectResponse;

class BusinessStatusController extends Controller
{
    public function suspend(SuspendBusinessRequest $request, Business $business, SuspendBusiness $suspend): RedirectResponse
    {
        $suspend->execute($request->admin(), $business, $request->reason());

        return redirect()->route('super-admin.businesses.show', $business)
            ->with('status', 'The business is suspended and every account in it has been signed out.');
    }

    public function activate(ActivateBusinessRequest $request, Business $business, ActivateBusiness $activate): RedirectResponse
    {
        $activate->execute($request->admin(), $business, $request->reason());

        return redirect()->route('super-admin.businesses.show', $business)
            ->with('status', 'The business is active again. Its accounts can sign in.');
    }
}
