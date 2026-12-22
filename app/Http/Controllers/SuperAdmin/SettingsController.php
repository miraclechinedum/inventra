<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Actions\Platform\UpdatePlatformSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\UpdatePlatformSettingsRequest;
use App\Platform\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function show(PlatformSettings $settings): View
    {
        $last = $settings->lastChange();

        return view('super-admin.settings', [
            'values' => $settings->all(),
            'lastChange' => $last?->load('updatedBy:id,name'),
        ]);
    }

    public function update(UpdatePlatformSettingsRequest $request, UpdatePlatformSettings $update): RedirectResponse
    {
        $changed = $update->execute($request->admin(), $request->settings(), $request->reason());

        return redirect()->route('super-admin.settings')
            ->with('status', $changed === [] ? 'No settings changed.' : 'Platform settings saved.');
    }
}
