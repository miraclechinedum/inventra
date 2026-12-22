<?php

namespace App\Http\Middleware;

use App\Platform\PlatformSignIn;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** The platform sign-in screens are for administrators who are not yet signed in to the platform. */
class RedirectIfPlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard(PlatformSignIn::GUARD)->check()) {
            return redirect()->route('super-admin.dashboard');
        }

        return NoStore::apply($next($request));
    }
}
