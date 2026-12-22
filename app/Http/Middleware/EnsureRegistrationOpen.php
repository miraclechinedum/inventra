<?php

namespace App\Http\Middleware;

use App\Platform\PlatformSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses public signup while a platform administrator has closed registration.
 *
 * Runs before the signup Form Request, so a closed registration validates nothing and creates
 * nothing. Existing businesses, sign-in and every other page are unaffected.
 */
class EnsureRegistrationOpen
{
    public function __construct(private readonly PlatformSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->settings->registrationOpen()) {
            return $next($request);
        }

        return response()->view('auth.registration-closed', [
            'supportEmail' => $this->settings->supportEmail(),
            'supportPhone' => $this->settings->supportPhone(),
        ], Response::HTTP_FORBIDDEN);
    }
}
