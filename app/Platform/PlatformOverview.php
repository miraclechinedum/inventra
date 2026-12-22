<?php

namespace App\Platform;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Models\User;

/**
 * The platform overview: counts across every Business, computed in the database at read time.
 *
 * Read-only and deliberately narrow: identity and status only, never a tenant's sales, customers or
 * stock. No CurrentBusiness is set and none is needed, because businesses and users carry no
 * automatic tenant scope; nothing here reads a tenant-owned table.
 */
class PlatformOverview
{
    /** @return array{businesses: int, active: int, suspended: int, users: int, newThisMonth: int, platformAdmins: int} */
    public function metrics(): array
    {
        $byStatus = Business::query()->toBase()->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        return [
            'businesses' => (int) $byStatus->sum(),
            'active' => (int) ($byStatus[BusinessStatus::Active->value] ?? 0),
            'suspended' => (int) ($byStatus[BusinessStatus::Suspended->value] ?? 0),
            'users' => User::query()->count(),
            'newThisMonth' => Business::query()->where('created_at', '>=', now()->subDays(30))->count(),
            'platformAdmins' => PlatformAdmin::query()->where('is_active', true)->count(),
        ];
    }
}
