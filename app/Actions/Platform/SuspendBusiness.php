<?php

namespace App\Actions\Platform;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Platform\PlatformAuditLogger;
use App\Services\UserSessionManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Suspends a Business from the platform portal.
 *
 * Every account of the Business is signed out at once, and ResolveCurrentBusiness refuses each of
 * their requests until the Business is reactivated. Nothing is deleted: the Business, its staff and
 * all of its records stay exactly as they are. Session revocation fails closed, so a suspension
 * that could not end the sessions is not recorded either.
 */
class SuspendBusiness
{
    public function __construct(
        private readonly UserSessionManager $sessions,
        private readonly PlatformAuditLogger $audit,
    ) {}

    public function execute(PlatformAdmin $actor, Business $business, string $reason): Business
    {
        return DB::transaction(function () use ($actor, $business, $reason): Business {
            $locked = Business::query()->lockForUpdate()->findOrFail($business->getKey());

            if ($locked->status === BusinessStatus::Suspended) {
                throw ValidationException::withMessages(['status' => 'This business is already suspended.']);
            }

            $locked->forceFill(['status' => BusinessStatus::Suspended])->save();
            $ended = $this->sessions->invalidateBusinessSessions($locked);

            $this->audit->record('business.suspended', $actor, $locked,
                before: ['status' => BusinessStatus::Active->value],
                after: ['status' => BusinessStatus::Suspended->value],
                metadata: ['reason' => $reason, 'count' => $ended],
            );

            return $locked;
        });
    }
}
