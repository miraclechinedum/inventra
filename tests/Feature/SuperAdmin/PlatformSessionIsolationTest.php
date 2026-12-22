<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Http\Middleware\UsePlatformSession;
use App\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Feature\SuperAdmin\Concerns\BrowsesLikeABrowser;
use Tests\TestCase;

/**
 * A browser signed in to both a business account and the platform portal holds two unrelated
 * sessions. Neither side's sign-in, sign-out or session revocation may reach the other.
 */
class PlatformSessionIsolationTest extends TestCase
{
    use BrowsesLikeABrowser;
    use RefreshDatabase;

    private string $secret;

    private PlatformAdmin $platformAdmin;

    private User $businessAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->secret = (new Google2FA)->generateSecretKey(32);
        $this->platformAdmin = PlatformAdmin::factory()->withMfa($this->secret)->create(['email' => 'owner@example.com']);
        $this->businessAdmin = User::factory()->create(['role' => UserRole::Admin, 'email' => 'shop@example.com']);
    }

    public function test_platform_sign_in_and_sign_out_leave_the_business_session_alone(): void
    {
        $this->signInToBusiness('shop@example.com');
        $this->browse('GET', '/dashboard')->assertOk();
        $businessSession = $this->sessionIdFrom($this->businessCookie());

        $this->signInToPlatform($this->platformAdmin, $this->secret);
        $this->browse('GET', '/super-admin/dashboard')->assertOk();

        // Signing in to the platform neither replaced nor rewrote the business session.
        $this->assertSame($businessSession, $this->sessionIdFrom($this->businessCookie()));
        $this->browse('GET', '/dashboard')->assertOk();

        $this->browse('POST', '/super-admin/logout')->assertRedirect(route('super-admin.login'));

        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
        $this->assertDatabaseHas('sessions', ['id' => $businessSession, 'user_id' => $this->businessAdmin->id]);
        $this->browse('GET', '/dashboard')->assertOk();
    }

    public function test_business_sign_in_and_sign_out_leave_the_platform_session_alone(): void
    {
        $this->signInToPlatform($this->platformAdmin, $this->secret);
        $platformSession = $this->sessionIdFrom($this->platformCookie());

        $this->signInToBusiness('shop@example.com');
        $this->assertSame($platformSession, $this->sessionIdFrom($this->platformCookie()));
        $this->browse('GET', '/super-admin/dashboard')->assertOk();

        $this->browse('POST', '/logout')->assertRedirect(route('login'));

        $this->browse('GET', '/dashboard')->assertRedirect(route('login'));
        $this->browse('GET', '/super-admin/dashboard')->assertOk();
    }

    public function test_revoking_a_business_users_sessions_does_not_end_the_platform_session(): void
    {
        $this->signInToBusiness('shop@example.com');
        $this->signInToPlatform($this->platformAdmin, $this->secret);

        // The platform session row is never attributed to a business user.
        $this->assertDatabaseHas('sessions', ['id' => $this->sessionIdFrom($this->platformCookie()), 'user_id' => null]);

        // What staff management's "revoke sessions" does for an account.
        DB::table('sessions')->where('user_id', $this->businessAdmin->id)->delete();

        $this->browse('GET', '/dashboard')->assertRedirect(route('login'));
        $this->browse('GET', '/super-admin/dashboard')->assertOk();
    }

    public function test_one_side_never_authenticates_the_other(): void
    {
        $this->signInToBusiness('shop@example.com');
        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));

        $this->browse('POST', '/logout');
        $this->signInToPlatform($this->platformAdmin, $this->secret);
        $this->browse('GET', '/dashboard')->assertRedirect(route('login'));

        $businessKeys = array_keys($this->storedSession($this->sessionIdFrom($this->businessCookie())));
        $platformKeys = array_keys($this->storedSession($this->sessionIdFrom($this->platformCookie())));
        $this->assertEmpty(preg_grep('/^login_super_admin_/', $businessKeys));
        $this->assertEmpty(preg_grep('/^login_web_/', $platformKeys));
        $this->assertNotEmpty(preg_grep('/^login_super_admin_/', $platformKeys));
    }

    public function test_the_platform_cookie_is_separate_path_scoped_strict_and_ends_with_the_browser(): void
    {
        $response = $this->browse('GET', '/super-admin/login');
        $cookie = collect($response->headers->getCookies())->first(fn (Cookie $cookie): bool => $cookie->getName() === config('super_admin.session.cookie'));

        $this->assertNotNull($cookie);
        $this->assertNotSame(config('session.cookie'), $cookie->getName());
        $this->assertSame('/super-admin', $cookie->getPath());
        $this->assertSame(Cookie::SAMESITE_STRICT, $cookie->getSameSite());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame(0, $cookie->getExpiresTime());

        // A portal request sets no business session cookie, and a business request no platform one.
        $this->assertNull(collect($response->headers->getCookies())->first(fn (Cookie $c): bool => $c->getName() === config('session.cookie')));
        $business = $this->browse('GET', '/login');
        $this->assertNull(collect($business->headers->getCookies())->first(fn (Cookie $c): bool => $c->getName() === config('super_admin.session.cookie')));
        $this->assertSame('/', collect($business->headers->getCookies())->first(fn (Cookie $c): bool => $c->getName() === config('session.cookie'))?->getPath());
    }

    public function test_business_session_settings_are_restored_after_a_portal_request(): void
    {
        $this->browse('GET', '/super-admin/login');

        $this->assertSame('/', config('session.path'));
        $this->assertNotSame(config('super_admin.session.cookie'), config('session.cookie'));
        $this->assertNotSame('strict', config('session.same_site'));
    }

    #[DataProvider('collidingCookieNames')]
    public function test_the_portal_refuses_a_cookie_name_the_business_session_would_share(string $business, string $platform): void
    {
        config(['session.cookie' => $business, 'super_admin.session.cookie' => $platform]);

        $portal = $this->browse('GET', '/super-admin/login')->assertStatus(500);

        $this->assertSame([], $portal->headers->getCookies());
        $this->assertSame($business, config('session.cookie'));
        $this->assertSame('/', config('session.path'));
        // Business pages keep working on their own session.
        $this->browse('GET', '/login')->assertOk();
        $this->assertNotNull($this->businessCookie());
    }

    public static function collidingCookieNames(): array
    {
        return [
            'identical' => ['inventra_session', 'inventra_session'],
            'dot read as underscore' => ['inventra.session', 'inventra_session'],
            'space read as underscore' => ['inventra session', 'inventra_session'],
            'bracket read as underscore' => ['inventra[session', 'inventra_session'],
            'empty platform name' => ['inventra-session', ''],
            'blank platform name' => ['inventra-session', '   '],
        ];
    }

    public function test_the_default_cookie_names_are_distinct(): void
    {
        $this->assertFalse(UsePlatformSession::cookieNamesCollide('inventra-session', 'inventra_platform_session'));
        $this->assertFalse(UsePlatformSession::cookieNamesCollide((string) config('session.cookie'), (string) config('super_admin.session.cookie')));
        // A hyphen is kept as sent, so these are two different cookies.
        $this->assertFalse(UsePlatformSession::cookieNamesCollide('inventra-session', 'inventra_session'));
    }
}
