<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives the platform portal its own session, separate from any business account's.
 *
 * Portal requests read and write a different cookie, scoped to /super-admin, strict same-site and
 * ending with the browser. A browser holding both a business session and a platform session
 * therefore holds two unrelated sessions. Signing in, signing out or revoking sessions on one side
 * never touches the other, and a business account's session is never even loaded on a portal page.
 *
 * Runs before StartSession. The session and auth services are rebuilt around the portal's session
 * for this request, then rebuilt again afterwards, so a long-lived worker or a test process never
 * carries the portal session into the next request.
 */
class UsePlatformSession
{
    private const OVERRIDES = ['cookie', 'path', 'same_site', 'expire_on_close'];

    public function __construct(private readonly Application $app) {}

    public function handle(Request $request, Closure $next): Response
    {
        $config = $this->app['config'];
        $platformCookie = (string) $config->get('super_admin.session.cookie');

        // A shared name would hand the portal the business session and undo the separation, so the
        // portal refuses to run rather than fall back to it. Business pages are unaffected.
        if (self::cookieNamesCollide((string) $config->get('session.cookie'), $platformCookie)) {
            throw new RuntimeException('SUPER_ADMIN_SESSION_COOKIE must be set and must differ from SESSION_COOKIE.');
        }

        $previous = [];

        foreach (self::OVERRIDES as $key) {
            $previous["session.$key"] = $config->get("session.$key");
        }

        $config->set([
            'session.cookie' => $platformCookie,
            'session.path' => '/super-admin',
            'session.same_site' => 'strict',
            'session.expire_on_close' => true,
        ]);
        $this->rebuildSessionServices();

        try {
            return $next($request);
        } finally {
            $config->set($previous);
            $this->rebuildSessionServices();
        }
    }

    /**
     * Whether the two cookie names would reach the application as the same cookie. PHP stores a
     * cookie named with a dot, a space or an opening bracket under an underscore, so names that
     * differ only by those characters still collide. An empty platform name is treated as a
     * collision because it can never hold a separate session.
     */
    public static function cookieNamesCollide(string $businessCookie, string $platformCookie): bool
    {
        $normalise = static fn (string $name): string => strtr(trim($name), ['.' => '_', ' ' => '_', '[' => '_']);

        return $normalise($platformCookie) === '' || $normalise($businessCookie) === $normalise($platformCookie);
    }

    /**
     * The session store, the guards built on it and the redirector that flashes into it are all
     * resolved once and cached. Drop or re-point each, so nothing writes to the other session.
     */
    private function rebuildSessionServices(): void
    {
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app['auth']->forgetGuards();
        // The default guard is also cached as `auth.driver`; the database session handler asks it
        // whose session it is saving, so a stale business guard would label the platform session
        // with a business user's id, and revoking that user's sessions would end it.
        $this->app->forgetInstance('auth.driver');

        if ($this->app->resolved('redirect')) {
            $this->app['redirect']->setSession($this->app['session.store']);
        }
    }
}
