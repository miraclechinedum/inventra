<?php

namespace Tests\Feature\SuperAdmin\Concerns;

use App\Models\PlatformAdmin;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/**
 * Sends requests with a real cookie jar, honouring each cookie's path, so the business session and
 * the platform session behave exactly as they do in a browser. The test client's in-memory session
 * shortcuts (actingAs, withSession) are not used for the platform: they would bypass the very
 * isolation under test.
 */
trait BrowsesLikeABrowser
{
    public const PLATFORM_PASSWORD = 'Platform-Pass-123';

    /** @var array<string, array{value: string, path: string}> */
    private array $jar = [];

    /** @param  array<string, mixed>  $data */
    protected function browse(string $method, string $uri, array $data = [], array $server = []): TestResponse
    {
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        $cookies = [];

        foreach ($this->jar as $name => $cookie) {
            if ($path === $cookie['path'] || str_starts_with($path, rtrim($cookie['path'], '/').'/') || $cookie['path'] === '/') {
                $cookies[$name] = $cookie['value'];
            }
        }

        $response = $this->call($method, $uri, $data, $cookies, [], $server);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->jar[$cookie->getName()]);
            } else {
                $this->jar[$cookie->getName()] = ['value' => (string) $cookie->getValue(), 'path' => $cookie->getPath()];
            }
        }

        return $response;
    }

    /**
     * Asserts the errors flashed to the session the request actually used. The test client's own
     * session helpers look at the default (business) session, which a portal request never touches.
     *
     * @param  string|array<string, string>  $expected
     */
    protected function assertFlashedErrors(TestResponse $response, string|array $expected): void
    {
        // Saving a session stores the error bag in its serialised form.
        $messages = $response->baseRequest->session()->get('errors')['default']['messages'] ?? [];
        $this->assertNotEmpty($messages, 'No validation errors were flashed.');

        foreach ((array) $expected as $key => $message) {
            $field = is_int($key) ? $message : $key;
            $this->assertArrayHasKey($field, $messages, "No error was flashed for [{$field}].");

            if (! is_int($key)) {
                $this->assertContains($message, $messages[$field]);
            }
        }
    }

    protected function signInToPlatform(PlatformAdmin $admin, string $secret, bool $nextCode = false): TestResponse
    {
        $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => self::PLATFORM_PASSWORD])
            ->assertRedirect(route('super-admin.two-factor.challenge'));

        return $this->browse('POST', '/super-admin/two-factor/challenge', ['code' => $this->totp($secret, $nextCode)])
            ->assertRedirect(route('super-admin.dashboard'));
    }

    /** The current code, or the next step's, which the one-step window also accepts. */
    protected function totp(string $secret, bool $next = false): string
    {
        $google2fa = new Google2FA;

        return $google2fa->oathTotp($secret, $google2fa->getTimestamp() + ($next ? 1 : 0));
    }

    protected function signInToBusiness(string $identifier, string $password = 'password'): void
    {
        $this->browse('POST', '/login', ['identifier' => $identifier, 'password' => $password])
            ->assertRedirect(route('dashboard'));
    }

    protected function platformCookie(): ?array
    {
        return $this->jar[config('super_admin.session.cookie')] ?? null;
    }

    protected function businessCookie(): ?array
    {
        return $this->jar[config('session.cookie')] ?? null;
    }

    /** The session id a cookie in the jar carries. */
    protected function sessionIdFrom(?array $cookie): ?string
    {
        if ($cookie === null) {
            return null;
        }

        return CookieValuePrefix::remove(Crypt::decrypt($cookie['value'], false));
    }

    /** @return array<string, mixed> */
    protected function storedSession(?string $id): array
    {
        $payload = $id === null ? null : DB::table('sessions')->where('id', $id)->value('payload');

        if (! is_string($payload)) {
            return [];
        }

        $serialized = base64_decode($payload);
        $serialized = config('session.encrypt') ? Crypt::decrypt($serialized, false) : $serialized;

        return (array) (config('session.serialization') === 'json'
            ? json_decode($serialized, true, flags: JSON_THROW_ON_ERROR)
            : unserialize($serialized, ['allowed_classes' => false]));
    }
}
