<?php

namespace App\Platform;

use App\Http\Requests\SuperAdmin\PlatformAdminIndexRequest;
use App\Http\Requests\SuperAdmin\UserIndexRequest;
use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Read-only directories of the two identities the platform knows about, kept apart: business user
 * accounts (`users`, each belonging to a Business) and platform administrators (`platform_admins`).
 *
 * Columns are named explicitly, so a password hash, PIN hash, remember token, MFA secret or recovery
 * code is never loaded, let alone rendered.
 */
class UserDirectory
{
    public const BUSINESS_USER_COLUMNS = [
        'id', 'business_id', 'name', 'email', 'phone', 'role', 'status', 'email_verified_at', 'email_verification_required',
        'force_password_change', 'quick_pin_setup_completed', 'failed_login_attempts', 'locked_until', 'last_login_at',
        'last_login_ip', 'created_at', 'updated_at',
    ];

    public const PLATFORM_ADMIN_COLUMNS = [
        'id', 'name', 'email', 'is_active', 'email_verified_at', 'mfa_confirmed_at', 'last_login_at', 'last_login_ip',
        'locked_until', 'created_at', 'updated_at',
    ];

    public function businessUsers(UserIndexRequest $request): LengthAwarePaginator
    {
        return User::query()
            ->leftJoin('businesses', 'businesses.id', '=', 'users.business_id')
            ->select(['users.id', 'users.business_id', 'users.name', 'users.email', 'users.phone', 'users.role', 'users.status', 'users.created_at', 'businesses.name as business_name'])
            ->when($request->businessId(), fn (Builder $query, int $business) => $query->where('users.business_id', $business))
            ->when($request->role(), fn (Builder $query, $role) => $query->where('users.role', $role->value))
            ->when($request->status(), fn (Builder $query, $status) => $query->where('users.status', $status->value))
            ->when($request->search() !== '', fn (Builder $query) => $this->searchUsers($query, $request))
            ->orderBy($request->sortColumn(), $request->direction())
            ->orderByDesc('users.id')
            ->paginate(UserIndexRequest::PER_PAGE)
            ->withQueryString();
    }

    public function businessUser(int $id): User
    {
        return User::query()->with('business:id,name,status')->findOrFail($id, self::BUSINESS_USER_COLUMNS);
    }

    public function platformAdmins(PlatformAdminIndexRequest $request): LengthAwarePaginator
    {
        return PlatformAdmin::query()
            ->select(self::PLATFORM_ADMIN_COLUMNS)
            ->when($request->status() !== '', fn (Builder $query) => $query->where('is_active', $request->status() === 'active'))
            ->when($request->search() !== '', fn (Builder $query) => $query->where(fn (Builder $scope) => $scope
                ->where('name', 'like', $request->likePattern())
                ->orWhere('email', 'like', $request->likePattern())))
            ->orderBy($request->sortColumn(), $request->direction())
            ->orderByDesc('id')
            ->paginate(PlatformAdminIndexRequest::PER_PAGE)
            ->withQueryString();
    }

    public function platformAdmin(int $id): PlatformAdmin
    {
        return PlatformAdmin::query()->findOrFail($id, self::PLATFORM_ADMIN_COLUMNS);
    }

    public function platformAdminActivity(PlatformAdmin $admin): LengthAwarePaginator
    {
        return PlatformAuditLog::query()
            ->select(['id', 'platform_admin_id', 'actor_name', 'action', 'target_label', 'ip_address', 'created_at'])
            ->where('platform_admin_id', $admin->getKey())
            ->latest('created_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();
    }

    /** @return Collection<int, Business> */
    public function businessOptions(): Collection
    {
        return Business::query()->orderBy('name')->orderBy('id')->limit(1000)->get(['id', 'name']);
    }

    private function searchUsers(Builder $query, UserIndexRequest $request): void
    {
        $digits = preg_replace('/\D+/', '', $request->search());
        // Phones are stored in E.164; a local Nigerian "0803…" search should still find "+234803…".
        $international = str_starts_with((string) $digits, '0') ? '234'.substr((string) $digits, 1) : null;

        $query->where(function (Builder $scope) use ($request, $digits, $international): void {
            $scope->where('users.name', 'like', $request->likePattern())
                ->orWhere('users.email', 'like', $request->likePattern())
                ->when(strlen((string) $digits) >= 4, fn (Builder $inner) => $inner->orWhere('users.phone', 'like', '%'.$digits.'%'))
                ->when($international !== null && strlen($international) >= 6, fn (Builder $inner) => $inner->orWhere('users.phone', 'like', '%'.$international.'%'));
        });
    }
}
