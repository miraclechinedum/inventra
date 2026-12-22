<?php

namespace App\Actions\Platform;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Platform\PlatformAuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reactivates a suspended Business. Its accounts sign in again as normal; sessions ended by the
 * suspension stay ended. Commercial access is still decided separately by SubscriptionAccess.
 */
class ActivateBusiness
{
    public function __construct(private readonly PlatformAuditLogger $audit) {}

    public function execute(PlatformAdmin $actor, Business $business, ?string $reason): Business
    {
        return DB::transaction(function () use ($actor, $business, $reason): Business {
            $locked = Business::query()->lockForUpdate()->findOrFail($business->getKey());

            if ($locked->status === BusinessStatus::Active) {
                throw ValidationException::withMessages(['status' => 'This business is already active.']);
            }

            $locked->forceFill(['status' => BusinessStatus::Active])->save();

            $this->audit->record('business.activated', $actor, $locked,
                before: ['status' => BusinessStatus::Suspended->value],
                after: ['status' => BusinessStatus::Active->value],
                metadata: array_filter(['reason' => $reason]),
            );

            return $locked;
        });
    }
}
