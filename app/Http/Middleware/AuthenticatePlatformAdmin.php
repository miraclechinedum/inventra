<?php

namespace App\Http\Middleware;

use App\Models\PlatformAdmin;
use App\Platform\PlatformSignIn;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admits only a signed-in platform administrator, checked afresh on every request.
 *
 * Fails closed: no `super_admin` session, a deactivated account, an account whose MFA is not
 * confirmed, or a session opened before the password or second factor was last reset all end at the
 * platform sign-in page. A business account's session counts for
 * nothing here. Idle sessions are ended after the configured timeout, and no portal page may be
 * cached.
 */
class AuthenticatePlatformAdmin
{
    public function __construct(private readonly PlatformSignIn $signIn) {}

    public function handle(Request $request, Closure $next): Response
    {
        $admin = Auth::guard(PlatformSignIn::GUARD)->user();

        if (! $admin instanceof PlatformAdmin) {
            return $this->toSignIn();
        }

        // A login lock is not checked here: it stops new sign-ins, and letting it end a live session
        // would let anyone sign the owner out by failing passwords against their address.
        if (! $admin->is_active || ! $admin->hasConfirmedMfa() || ! $this->signIn->sessionMatches($request, $admin)) {
            $this->signIn->end($request, 'auth.session_revoked', $admin);

            return $this->toSignIn('Your platform session has ended. Sign in again.');
        }

        $lastActivity = $request->session()->get(PlatformSignIn::LAST_ACTIVITY);
        $timeout = (int) config('super_admin.idle_timeout_minutes') * 60;

        if (! is_int($lastActivity) || now()->getTimestamp() - $lastActivity > $timeout) {
            $this->signIn->end($request, 'auth.session_expired', $admin);

            return $this->toSignIn('You were signed out after a period of inactivity.');
        }

        $request->session()->put(PlatformSignIn::LAST_ACTIVITY, now()->getTimestamp());

        return NoStore::apply($next($request));
    }

    private function toSignIn(?string $status = null): Response
    {
        $redirect = redirect()->route('super-admin.login');

        return NoStore::apply($status === null ? $redirect : $redirect->with('status', $status));
    }
}
