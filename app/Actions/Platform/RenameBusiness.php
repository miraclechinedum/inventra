<?php

namespace App\Actions\Platform;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Platform\PlatformAuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Changes a Business's account name: the platform's name for the tenant.
 *
 * The profile customers see on receipts (business name, contact details, logo) belongs to the
 * Business's own Administrator in Business Settings and is not changed here. Business names are
 * display identity only; nothing is routed or matched by them.
 */
class RenameBusiness
{
    public function __construct(private readonly PlatformAuditLogger $audit) {}

    /** @return bool whether the name changed */
    public function execute(PlatformAdmin $actor, Business $business, string $name): bool
    {
        return DB::transaction(function () use ($actor, $business, $name): bool {
            $locked = Business::query()->lockForUpdate()->findOrFail($business->getKey());
            $previous = $locked->name;

            if ($previous === $name) {
                return false;
            }

            $locked->forceFill(['name' => $name])->save();
            $this->audit->record('business.renamed', $actor, $locked, before: ['name' => $previous], after: ['name' => $name]);

            return true;
        });
    }
}
