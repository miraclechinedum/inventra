<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\PlatformAdminIndexRequest;
use App\Http\Requests\SuperAdmin\UserIndexRequest;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Platform\UserDirectory;
use Illuminate\View\View;

/**
 * Business user accounts and platform administrators: two identities, two views. Read-only; there
 * is no route here that creates, deletes, impersonates or changes the privileges of either.
 */
class UserController extends Controller
{
    public function index(UserIndexRequest $request, UserDirectory $directory): View
    {
        return view('super-admin.users.index', [
            'users' => $directory->businessUsers($request),
            'businessOptions' => $directory->businessOptions(),
            'roles' => UserRole::cases(),
            'statuses' => UserStatus::cases(),
            'counts' => ['business' => User::query()->count(), 'platform' => PlatformAdmin::query()->count()],
        ]);
    }

    /** `{account}` is a plain id: User's own route binding is confined to a tenant's CurrentBusiness. */
    public function show(int $account, UserDirectory $directory): View
    {
        return view('super-admin.users.show', ['account' => $directory->businessUser($account)]);
    }

    public function platform(PlatformAdminIndexRequest $request, UserDirectory $directory): View
    {
        return view('super-admin.users.platform', [
            'admins' => $directory->platformAdmins($request),
            'counts' => ['business' => User::query()->count(), 'platform' => PlatformAdmin::query()->count()],
        ]);
    }

    public function platformShow(int $admin, UserDirectory $directory): View
    {
        $record = $directory->platformAdmin($admin);

        return view('super-admin.users.platform-show', [
            'record' => $record,
            'activity' => $directory->platformAdminActivity($record),
        ]);
    }
}
