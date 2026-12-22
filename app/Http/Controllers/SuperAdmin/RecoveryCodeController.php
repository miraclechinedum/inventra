<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\NoStore;
use App\Http\Requests\SuperAdmin\RegenerateRecoveryCodesRequest;
use App\Models\PlatformAdmin;
use App\Platform\PlatformAuditLogger;
use App\Platform\TwoFactorAuthenticator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces the signed-in administrator's recovery codes.
 *
 * A live session is not enough: the current password and a fresh authenticator code are both
 * required, so a session left open on a shared screen cannot mint codes for someone else. Every
 * earlier code stops working at once, and the new ones are rendered straight into this response,
 * once, never through the session.
 */
class RecoveryCodeController extends Controller
{
    private const REFUSAL = 'Your password or authenticator code was not accepted.';

    public function __construct(
        private readonly TwoFactorAuthenticator $twoFactor,
        private readonly PlatformAuditLogger $audit,
    ) {}

    public function store(RegenerateRecoveryCodesRequest $request): Response
    {
        /** @var PlatformAdmin $admin */
        $admin = $request->user('super_admin');
        $key = 'super-admin-reauthenticate:'.$admin->getKey();

        if (RateLimiter::tooManyAttempts($key, (int) config('super_admin.login.max_attempts'))) {
            $this->audit->record('auth.reauthentication_failed', $admin, metadata: ['reason' => 'throttled']);

            return back()->withErrors(['code' => 'Too many attempts. Wait a few minutes and try again.']);
        }

        // Both checks always run, so the response does not show which of the two was wrong.
        $passwordMatches = Hash::check($request->string('current_password')->toString(), $admin->getAuthPassword());
        $codeMatches = $this->twoFactor->verify($admin, $request->string('code')->toString());

        if (! $passwordMatches || ! $codeMatches) {
            RateLimiter::hit($key, (int) config('super_admin.login.decay_seconds'));
            $this->audit->record('auth.reauthentication_failed', $admin, metadata: [
                'reason' => ! $passwordMatches ? 'wrong_password' : 'wrong_code',
            ]);

            return back()->withErrors(['code' => self::REFUSAL]);
        }

        RateLimiter::clear($key);
        $codes = $this->twoFactor->regenerateRecoveryCodes($admin);
        $this->audit->record('auth.recovery_codes_regenerated', $admin, $admin, metadata: ['count' => count($codes)]);

        return NoStore::apply(response()->view('super-admin.recovery-codes', [
            'codes' => array_map(TwoFactorAuthenticator::format(...), $codes),
        ]));
    }
}
