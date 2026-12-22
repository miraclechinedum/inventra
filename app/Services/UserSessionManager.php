<?php

namespace App\Services;

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

class UserSessionManager
{
    public function invalidateOtherSessions(User $user, ?string $currentSessionId = null): void
    {
        $this->ensureDatabaseSessions();

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->when($currentSessionId, fn ($query) => $query->where('id', '!=', $currentSessionId))
            ->delete();
    }

    public function invalidateAllSessions(User $user): void
    {
        $this->ensureDatabaseSessions();

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->delete();
    }

    /**
     * Ends the session of every account in the Business. Platform portal sessions carry no user id
     * in this table, so they are never matched here.
     *
     * @return int the number of sessions ended
     */
    public function invalidateBusinessSessions(Business $business): int
    {
        $this->ensureDatabaseSessions();

        return DB::table(config('session.table', 'sessions'))
            ->whereIn('user_id', User::query()->where('business_id', $business->getKey())->select('id'))
            ->delete();
    }

    private function ensureDatabaseSessions(): void
    {
        if (config('session.driver') !== 'database') {
            throw new LogicException('Security-sensitive session revocation requires the database session driver.');
        }
    }
}
