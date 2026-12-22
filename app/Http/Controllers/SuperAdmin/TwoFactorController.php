<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\NoStore;
use App\Http\Requests\SuperAdmin\RecoveryCodeRequest;
use App\Http\Requests\SuperAdmin\TwoFactorCodeRequest;
use App\Models\PlatformAdmin;
use App\Platform\PlatformAuditLogger;
use App\Platform\PlatformSignIn;
use App\Platform\TwoFactorAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The second factor: first-time enrolment, the code challenge and the recovery-code fallback.
 *
 * Every action needs a fresh, correct password step for an administrator who may still sign in;
 * otherwise it starts again at the sign-in page. A wrong code counts towards the same account lock as
 * a wrong password.
 */
class TwoFactorController extends Controller
{
    public function __construct(
        private readonly PlatformSignIn $signIn,
        private readonly TwoFactorAuthenticator $twoFactor,
        private readonly PlatformAuditLogger $audit,
    ) {}

    public function setup(Request $request): View|RedirectResponse
    {
        $admin = $this->signIn->pendingAdmin($request);

        if ($admin === null) {
            return $this->restart();
        }

        if ($admin->hasConfirmedMfa()) {
            return redirect()->route('super-admin.two-factor.challenge');
        }

        $secret = $this->twoFactor->pendingSecret($admin);

        return view('super-admin.auth.two-factor-setup', [
            'qrCode' => $this->twoFactor->qrCodeSvg($this->twoFactor->otpauthUrl($admin, $secret)),
            'setupKey' => trim(chunk_split($secret, 4, ' ')),
            'email' => $admin->email,
        ]);
    }

    /**
     * Confirms enrolment with a first code. The recovery codes are rendered straight into this
     * response, never redirected through the session, so they exist only on this one page.
     */
    public function confirm(TwoFactorCodeRequest $request): Response
    {
        $admin = $this->signIn->pendingAdmin($request);

        if ($admin === null) {
            return $this->restart();
        }

        if ($admin->hasConfirmedMfa()) {
            return redirect()->route('super-admin.two-factor.challenge');
        }

        if (($refusal = $this->checkCode($admin, fn (): bool => $this->twoFactor->verify($admin, $request->string('code')->toString()), 'enrolment_code', 'code')) !== null) {
            return $refusal;
        }

        $codes = $this->twoFactor->confirm($admin);
        $this->audit->record('auth.mfa_enrolled', $admin, $admin);
        $this->signIn->complete($request, $admin, 'totp_enrolment');

        return NoStore::apply(response()->view('super-admin.auth.recovery-codes', [
            'codes' => array_map(TwoFactorAuthenticator::format(...), $codes),
        ]));
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        $admin = $this->signIn->pendingAdmin($request);

        if ($admin === null) {
            return $this->restart();
        }

        return $admin->hasConfirmedMfa() ? view('super-admin.auth.two-factor-challenge') : redirect()->route('super-admin.two-factor.setup');
    }

    public function verify(TwoFactorCodeRequest $request): RedirectResponse
    {
        $admin = $this->signIn->pendingAdmin($request);

        if ($admin === null || ! $admin->hasConfirmedMfa()) {
            return $this->restart();
        }

        if (($refusal = $this->checkCode($admin, fn (): bool => $this->twoFactor->verify($admin, $request->string('code')->toString()), 'code', 'code')) !== null) {
            return $refusal;
        }

        $this->signIn->complete($request, $admin, 'totp');

        return redirect()->route('super-admin.dashboard');
    }

    public function recover(RecoveryCodeRequest $request): RedirectResponse
    {
        $admin = $this->signIn->pendingAdmin($request);

        if ($admin === null || ! $admin->hasConfirmedMfa()) {
            return $this->restart();
        }

        if (($refusal = $this->checkCode($admin, fn (): bool => $this->twoFactor->consumeRecoveryCode($admin, $request->string('recovery_code')->toString()), 'recovery_code', 'recovery_code')) !== null) {
            return $refusal;
        }

        $remaining = $admin->remainingRecoveryCodes();
        $this->audit->record('auth.recovery_code_used', $admin, metadata: ['remaining' => $remaining]);
        $this->signIn->complete($request, $admin, 'recovery_code');

        return redirect()->route('super-admin.dashboard')->with('status', $remaining === 0
            ? 'You used your last recovery code. Keep your authenticator app safe: no recovery codes remain.'
            : "Signed in with a recovery code. {$remaining} remaining.");
    }

    /** Rate-limits and checks one code; returns the refusal to send, or null when it was accepted. */
    private function checkCode(PlatformAdmin $admin, \Closure $check, string $stage, string $field): ?RedirectResponse
    {
        $key = 'super-admin-mfa:'.$admin->getKey();

        if (RateLimiter::tooManyAttempts($key, (int) config('super_admin.login.max_attempts'))) {
            $this->audit->record('auth.mfa_failed', $admin, metadata: ['reason' => 'throttled']);

            return back()->withErrors([$field => 'Too many attempts. Wait a few minutes and sign in again.']);
        }

        if ($check()) {
            RateLimiter::clear($key);

            return null;
        }

        RateLimiter::hit($key, (int) config('super_admin.login.decay_seconds'));
        $this->signIn->recordFailure($admin, $stage);

        return back()->withErrors([$field => $field === 'code' ? 'That code is not valid. Check your authenticator app and try again.' : 'That recovery code is not valid.']);
    }

    private function restart(): RedirectResponse
    {
        return redirect()->route('super-admin.login')->with('status', 'Sign in again to continue.');
    }
}
