<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Actions\Platform\RenameBusiness;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\BusinessIndexRequest;
use App\Http\Requests\SuperAdmin\UpdateBusinessRequest;
use App\Models\Business;
use App\Platform\BusinessDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Listing, viewing and renaming Businesses. There is no create or delete route. */
class BusinessController extends Controller
{
    public function index(BusinessIndexRequest $request, BusinessDirectory $directory): View
    {
        return view('super-admin.businesses.index', [
            'businesses' => $directory->paginate($request),
            'total' => Business::query()->count(),
        ]);
    }

    public function show(Business $business, BusinessDirectory $directory): View
    {
        return view('super-admin.businesses.show', ['business' => $business, ...$directory->details($business)]);
    }

    public function update(UpdateBusinessRequest $request, Business $business, RenameBusiness $rename): RedirectResponse
    {
        $changed = $rename->execute($request->admin(), $business, $request->name());

        return redirect()
            ->route('super-admin.businesses.show', $business)
            ->with('status', $changed ? 'The business name was updated.' : 'The business name is unchanged.');
    }
}
