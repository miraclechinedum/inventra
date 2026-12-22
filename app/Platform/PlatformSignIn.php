<?php

namespace App\Platform;

use App\Models\PlatformAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The platform sign-in sequence: password, then a second factor, then a session.
 *
 * A correct password alone signs nobody in. It records only which administrator is part-way
 * through, for a few minutes; the `super_admin` guard is logged in once MFA has been passed, so an
 * authenticated platform session always means both factors were proven. Nothing secret is placed in
 * the session at any step.
 */
class PlatformSignIn
{
    public const GUARD = 'super_admin';

    public const LAST_ACTIVITY = 'super_admin.last_activity';

    public const FINGERPRINT = 'super_admin.credential_fingerprint';

    private const PENDING_ID = 'super_admin.pending.id';

    private const PENDING_UNTIL = 'super_admin.pending.until';

    public function __construct(private readonly PlatformAuditLogger $audit) {}

    public function beginSecondFactor(Request $request, PlatformAdmin $admin): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::PENDING_ID, $admin->getKey());
        $request->session()->put(self::PENDING_UNTIL, now()->addMinutes((int) config('super_admin.mfa.pending_minutes'))->getTimestamp());
    }

    /** The administrator part-way through signing in, while their password step is still fresh and they may still sign in. */
    public function pendingAdmin(Request $request): ?PlatformAdmin
    {
        $id = $request->session()->get(self::PENDING_ID);
        $until = $request->session()->get(self::PENDING_UNTIL);

        if (! is_int($id) || ! is_int($until) || $until < now()->getTimestamp()) {
            $this->forgetPending($request);

            return null;
        }

        $admin = PlatformAdmin::query()->find($id);

        if ($admin === null || ! $this->mayAttempt($admin)) {
            $this->forgetPending($request);

            return null;
        }

        return $admin;
    }

    /**
     * Binds a platform session to the credentials it was opened with. Changing the password or
     * resetting the second factor changes the fingerprint, which ends every session opened before.
     * An HMAC of the stored hash, so the session never holds the hash itself.
     */
    public function fingerprint(PlatformAdmin $admin): string
    {
        return hash_hmac('sha256', $admin->getAuthPassword().'|'.$admin->mfa_confirmed_at?->getTimestamp(), (string) config('app.key'));
    }

    public function sessionMatches(Request $request, PlatformAdmin $admin): bool
    {
        $stored = $request->session()->get(self::FINGERPRINT);

        return is_string($stored) && hash_equals($this->fingerprint($admin), $stored);
    }

    public function forgetPending(Request $request): void
    {
        $request->session()->forget([self::PENDING_ID, self::PENDING_UNTIL]);
    }

    public function mayAttempt(PlatformAdmin $admin): bool
    {
        return $admin->is_active && ! $admin->isLocked();
    }

    /** Both factors are proven: open the platform session. */
    public function complete(Request $request, PlatformAdmin $admin, string $method): void
    {
        $this->forgetPending($request);
        Auth::guard(self::GUARD)->login($admin);
        $request->session()->regenerate();
        $request->session()->put(self::LAST_ACTIVITY, now()->getTimestamp());
        $request->session()->put(self::FINGERPRINT, $this->fingerprint($admin));

        $admin->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->audit->record('auth.login_succeeded', $admin, metadata: ['method' => $method]);
    }

    /**
     * Counts a wrong password or second factor against the account, locking it at the limit. The
     * account row is locked while it is counted so concurrent attempts cannot slip past the limit.
     */
    public function recordFailure(PlatformAdmin $admin, string $stage): void
    {
        DB::transaction(function () use ($admin, $stage): void {
            $locked = PlatformAdmin::query()->lockForUpdate()->findOrFail($admin->getKey());
            $attempts = $locked->failed_login_attempts + 1;
            $attributes = ['failed_login_attempts' => $attempts];

            if ($attempts >= (int) config('super_admin.login.max_attempts')) {
                $attributes['locked_until'] = now()->addMinutes((int) config('super_admin.login.lock_minutes'));
            }

            $locked->forceFill($attributes)->save();
            $admin->setRawAttributes($locked->getAttributes(), true);

            $this->audit->record($stage === 'password' ? 'auth.login_failed' : 'auth.mfa_failed', $locked, metadata: ['reason' => $stage === 'password' ? 'wrong_password' : 'wrong_'.$stage]);

            if (isset($attributes['locked_until'])) {
                $this->audit->record('auth.account_locked', $locked, metadata: ['attempts' => $attempts]);
            }
        });
    }

    /** Ends the platform session entirely: the guard, the session and its CSRF token. */
    public function end(Request $request, string $action, ?PlatformAdmin $admin = null): void
    {
        $admin ??= Auth::guard(self::GUARD)->user();

        if ($admin instanceof PlatformAdmin) {
            $this->audit->record($action, $admin);
        }

        Auth::guard(self::GUARD)->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
