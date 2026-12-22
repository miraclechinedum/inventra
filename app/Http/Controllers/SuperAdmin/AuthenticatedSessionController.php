<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\PlatformLoginRequest;
use App\Models\PlatformAdmin;
use App\Platform\PlatformAuditLogger;
use App\Platform\PlatformSignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The first factor of a platform sign-in, and signing out.
 *
 * Every refusal — unknown address, wrong password, deactivated or locked account, too many
 * attempts — reads the same and costs the same password check, so the page says nothing about which
 * addresses belong to an administrator. The reason is kept in the platform audit trail instead.
 */
class AuthenticatedSessionController extends Controller
{
    private const FAILURE = 'These credentials do not match our records.';

    public function __construct(
        private readonly PlatformSignIn $signIn,
        private readonly PlatformAuditLogger $audit,
    ) {}

    public function create(): View
    {
        return view('super-admin.auth.login');
    }

    public function store(PlatformLoginRequest $request): RedirectResponse
    {
        $email = $request->email();
        $identifierKey = 'super-admin-login:'.hash('sha256', $email.'|'.$request->ip());
        $ipKey = 'super-admin-login-ip:'.$request->ip();
        $decay = (int) config('super_admin.login.decay_seconds');

        if (RateLimiter::tooManyAttempts($identifierKey, (int) config('super_admin.login.identifier_max_attempts'))
            || RateLimiter::tooManyAttempts($ipKey, (int) config('super_admin.login.ip_max_attempts'))) {
            $this->audit->record('auth.login_failed', metadata: ['reason' => 'throttled']);

            return $this->failed();
        }

        $admin = PlatformAdmin::query()->where('email', $email)->first();
        $eligible = $admin !== null && $this->signIn->mayAttempt($admin);

        // Every attempt pays for one hash and one check, eligible or not, so response time does not
        // reveal whether the address belongs to an active administrator.
        $decoy = Hash::make(Str::random(40));
        $matches = Hash::check($request->string('password')->toString(), $eligible ? $admin->password : $decoy);

        if (! $eligible || ! $matches) {
            RateLimiter::hit($identifierKey, $decay);
            RateLimiter::hit($ipKey, $decay);

            match (true) {
                $admin === null => $this->audit->record('auth.login_failed', metadata: ['reason' => 'unknown_account']),
                ! $admin->is_active => $this->audit->record('auth.login_failed', $admin, metadata: ['reason' => 'inactive']),
                $admin->isLocked() => $this->audit->record('auth.login_failed', $admin, metadata: ['reason' => 'locked']),
                default => $this->signIn->recordFailure($admin, 'password'),
            };

            return $this->failed();
        }

        RateLimiter::clear($identifierKey);
        $this->signIn->beginSecondFactor($request, $admin);
        $this->audit->record('auth.password_verified', $admin);

        return redirect()->route($admin->hasConfirmedMfa() ? 'super-admin.two-factor.challenge' : 'super-admin.two-factor.setup');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->signIn->end($request, 'auth.logout');

        return redirect()->route('super-admin.login')->with('status', 'You have signed out.');
    }

    private function failed(): RedirectResponse
    {
        return back()->withErrors(['email' => self::FAILURE])->onlyInput('email');
    }
}
