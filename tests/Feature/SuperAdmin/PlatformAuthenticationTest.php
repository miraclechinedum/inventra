<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\PlatformAdmin;
use App\Models\PlatformAuditLog;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\Feature\SuperAdmin\Concerns\BrowsesLikeABrowser;
use Tests\TestCase;

class PlatformAuthenticationTest extends TestCase
{
    use BrowsesLikeABrowser;
    use RefreshDatabase;

    private const FAILURE = 'These credentials do not match our records.';

    public function test_the_login_page_is_public_and_never_cached(): void
    {
        $response = $this->browse('GET', '/super-admin/login')->assertOk()->assertSee('Platform sign in');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_a_correct_password_alone_does_not_sign_in(): void
    {
        $admin = PlatformAdmin::factory()->withMfa()->create();

        $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => self::PLATFORM_PASSWORD])
            ->assertRedirect(route('super-admin.two-factor.challenge'));

        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
    }

    public function test_full_sign_in_with_a_totp_code_regenerates_the_session(): void
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $admin = PlatformAdmin::factory()->withMfa($secret)->create(['email' => 'owner@example.com']);

        $this->browse('GET', '/super-admin/login');
        $initial = $this->sessionIdFrom($this->platformCookie());

        $this->browse('POST', '/super-admin/login', ['email' => ' OWNER@Example.com ', 'password' => self::PLATFORM_PASSWORD])
            ->assertRedirect(route('super-admin.two-factor.challenge'));
        $afterPassword = $this->sessionIdFrom($this->platformCookie());
        $this->assertNotSame($initial, $afterPassword);

        $this->browse('POST', '/super-admin/two-factor/challenge', ['code' => $this->totp($secret)])
            ->assertRedirect(route('super-admin.dashboard'));

        $this->assertNotSame($afterPassword, $this->sessionIdFrom($this->platformCookie()));
        $this->assertNotNull($admin->fresh()->last_login_at);
        $this->assertSame('127.0.0.1', $admin->fresh()->last_login_ip);
        $this->assertDatabaseHas('platform_audit_logs', ['platform_admin_id' => $admin->id, 'action' => 'auth.login_succeeded']);
        $this->browse('GET', '/super-admin/dashboard')->assertOk()->assertSee('Overview');
    }

    public function test_a_totp_code_cannot_be_replayed(): void
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $admin = PlatformAdmin::factory()->withMfa($secret)->create();
        $code = $this->totp($secret);

        $this->signInToPlatform($admin, $secret);
        $this->browse('POST', '/super-admin/logout');

        $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => self::PLATFORM_PASSWORD]);
        $this->assertFlashedErrors($this->browse('POST', '/super-admin/two-factor/challenge', ['code' => $code]), 'code');

        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
    }

    public function test_a_wrong_code_is_refused_and_counted(): void
    {
        $admin = PlatformAdmin::factory()->withMfa()->create();

        $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => self::PLATFORM_PASSWORD]);
        $this->assertFlashedErrors($this->browse('POST', '/super-admin/two-factor/challenge', ['code' => '000000']), 'code');

        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
        $this->assertSame(1, $admin->fresh()->failed_login_attempts);
        $this->assertDatabaseHas('platform_audit_logs', ['platform_admin_id' => $admin->id, 'action' => 'auth.mfa_failed']);
    }

    public function test_invalid_and_unknown_credentials_read_the_same(): void
    {
        $admin = PlatformAdmin::factory()->withMfa()->create();

        $this->assertFlashedErrors(
            $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => 'wrong-password']),
            ['email' => self::FAILURE],
        );
        $this->assertFlashedErrors(
            $this->browse('POST', '/super-admin/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password']),
            ['email' => self::FAILURE],
        );

        $this->assertSame(1, $admin->fresh()->failed_login_attempts);
        $this->assertDatabaseHas('platform_audit_logs', ['platform_admin_id' => $admin->id, 'action' => 'auth.login_failed']);
        $this->assertDatabaseHas('platform_audit_logs', ['platform_admin_id' => null, 'action' => 'auth.login_failed']);
    }

    /**
     * Response time must not tell an active administrator's address from any other, so every
     * outcome pays for exactly one hash and one check.
     */
    #[DataProvider('passwordAttempts')]
    public function test_every_password_attempt_costs_the_same_hashing_work(string $state, string $email, string $password): void
    {
        $admin = PlatformAdmin::factory()->withMfa();
        $admin = match ($state) {
            'inactive' => $admin->inactive(),
            'locked' => $admin->locked(),
            default => $admin,
        };
        $admin->create(['email' => 'owner@example.com']);

        $hasher = $this->countingHasher();
        $this->browse('POST', '/super-admin/login', ['email' => $email, 'password' => $password]);

        $this->assertSame(['make' => 1, 'check' => 1], $hasher->calls, $state);
    }

    public static function passwordAttempts(): array
    {
        return [
            'unknown address' => ['active', 'nobody@example.com', self::PLATFORM_PASSWORD],
            'wrong password' => ['active', 'owner@example.com', 'Wrong-password-123'],
            'inactive owner' => ['inactive', 'owner@example.com', self::PLATFORM_PASSWORD],
            'locked owner' => ['locked', 'owner@example.com', self::PLATFORM_PASSWORD],
            'correct password' => ['active', 'owner@example.com', self::PLATFORM_PASSWORD],
        ];
    }

    public function test_an_inactive_owner_is_refused_even_with_the_right_password(): void
    {
        $admin = PlatformAdmin::factory()->withMfa()->inactive()->create();

        $this->assertFlashedErrors(
            $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => self::PLATFORM_PASSWORD]),
            ['email' => self::FAILURE],
        );

        $this->browse('GET', '/super-admin/two-factor/challenge')->assertRedirect(route('super-admin.login'));
    }

    public function test_an_owner_deactivated_mid_session_is_signed_out(): void
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $admin = PlatformAdmin::factory()->withMfa($secret)->create();
        $this->signInToPlatform($admin, $secret);

        $admin->forceFill(['is_active' => false])->save();

        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
        $this->assertDatabaseHas('platform_audit_logs', ['platform_admin_id' => $admin->id, 'action' => 'auth.session_revoked']);
    }

    public function test_repeated_wrong_passwords_lock_the_account(): void
    {
        $admin = PlatformAdmin::factory()->withMfa()->create();

        foreach (range(1, 5) as $attempt) {
            $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => 'wrong-'.$attempt]);
        }

        $this->assertTrue($admin->fresh()->isLocked());
        $this->assertDatabaseHas('platform_audit_logs', ['platform_admin_id' => $admin->id, 'action' => 'auth.account_locked']);

        // Even the right password is refused while locked, from a different address.
        $this->assertFlashedErrors(
            $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => self::PLATFORM_PASSWORD], ['REMOTE_ADDR' => '10.0.0.9']),
            ['email' => self::FAILURE],
        );
    }

    public function test_login_attempts_are_throttled_per_address_and_email(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->browse('POST', '/super-admin/login', ['email' => 'nobody@example.com', 'password' => 'wrong-'.$attempt]);
        }

        $this->assertFlashedErrors(
            $this->browse('POST', '/super-admin/login', ['email' => 'nobody@example.com', 'password' => 'wrong']),
            ['email' => self::FAILURE],
        );

        $this->assertSame(1, PlatformAuditLog::query()->where('action', 'auth.login_failed')->get()->where('metadata.reason', 'throttled')->count());
    }

    public function test_an_owner_without_mfa_must_enrol_before_reaching_the_portal(): void
    {
        $admin = PlatformAdmin::factory()->create();

        $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => self::PLATFORM_PASSWORD])
            ->assertRedirect(route('super-admin.two-factor.setup'));

        // The challenge cannot be used to skip enrolment.
        $this->browse('GET', '/super-admin/two-factor/challenge')->assertRedirect(route('super-admin.two-factor.setup'));
        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));

        $response = $this->browse('GET', '/super-admin/two-factor/setup')->assertOk()->assertSee('<svg', false);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $admin->refresh();
        $this->assertNotNull($admin->mfa_secret);
        $this->assertNull($admin->mfa_confirmed_at);
        $this->assertStringNotContainsString($admin->mfa_secret, (string) $admin->getRawOriginal('mfa_secret'));
        $this->assertStringNotContainsString($admin->mfa_secret, json_encode($this->storedSession($this->sessionIdFrom($this->platformCookie()))));

        $this->assertFlashedErrors($this->browse('POST', '/super-admin/two-factor/setup', ['code' => '000000']), 'code');

        $response = $this->browse('POST', '/super-admin/two-factor/setup', ['code' => $this->totp($admin->mfa_secret)])
            ->assertOk()
            ->assertSee('Save your recovery codes');

        $codes = $response->viewData('codes');
        $this->assertCount(8, $codes);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{5}-[A-Z2-9]{5}$/', $codes[0]);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $admin->refresh();
        $this->assertTrue($admin->hasConfirmedMfa());
        $this->assertSame(8, $admin->remainingRecoveryCodes());
        $this->assertStringNotContainsString(str_replace('-', '', $codes[0]), (string) $admin->getRawOriginal('mfa_recovery_codes'));
        $this->assertStringNotContainsString(str_replace('-', '', $codes[0]), json_encode($this->storedSession($this->sessionIdFrom($this->platformCookie()))));
        $this->assertDatabaseHas('platform_audit_logs', ['platform_admin_id' => $admin->id, 'action' => 'auth.mfa_enrolled']);
        $this->browse('GET', '/super-admin/dashboard')->assertOk();
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $admin = PlatformAdmin::factory()->withMfa(recoveryCodes: ['ABCDE23456', 'FGHJK78923'])->create();

        $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => self::PLATFORM_PASSWORD]);
        $this->browse('POST', '/super-admin/two-factor/recovery', ['recovery_code' => 'abcde-23456'])
            ->assertRedirect(route('super-admin.dashboard'));

        $this->browse('GET', '/super-admin/dashboard')->assertOk();
        $this->assertSame(1, $admin->fresh()->remainingRecoveryCodes());
        $this->assertDatabaseHas('platform_audit_logs', ['platform_admin_id' => $admin->id, 'action' => 'auth.recovery_code_used']);

        $this->browse('POST', '/super-admin/logout');
        $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => self::PLATFORM_PASSWORD]);
        $this->assertFlashedErrors($this->browse('POST', '/super-admin/two-factor/recovery', ['recovery_code' => 'ABCDE-23456']), 'recovery_code');
        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
    }

    public function test_the_second_factor_step_expires(): void
    {
        $admin = PlatformAdmin::factory()->withMfa()->create();

        $this->browse('POST', '/super-admin/login', ['email' => $admin->email, 'password' => self::PLATFORM_PASSWORD]);
        $this->travel(6)->minutes();

        $this->browse('GET', '/super-admin/two-factor/challenge')->assertRedirect(route('super-admin.login'));
    }

    public function test_logout_invalidates_the_platform_session(): void
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $admin = PlatformAdmin::factory()->withMfa($secret)->create();
        $this->signInToPlatform($admin, $secret);
        $before = $this->sessionIdFrom($this->platformCookie());

        $this->browse('POST', '/super-admin/logout')->assertRedirect(route('super-admin.login'));

        $this->assertDatabaseMissing('sessions', ['id' => $before]);
        $this->assertDatabaseHas('platform_audit_logs', ['platform_admin_id' => $admin->id, 'action' => 'auth.logout']);
        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
    }

    public function test_an_idle_session_is_ended(): void
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $admin = PlatformAdmin::factory()->withMfa($secret)->create();
        $this->signInToPlatform($admin, $secret);

        $this->travel(16)->minutes();

        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
        $this->assertDatabaseHas('platform_audit_logs', ['platform_admin_id' => $admin->id, 'action' => 'auth.session_expired']);
    }

    public function test_activity_keeps_the_session_alive(): void
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $this->signInToPlatform(PlatformAdmin::factory()->withMfa($secret)->create(), $secret);

        foreach (range(1, 3) as $step) {
            $this->travel(10)->minutes();
            $this->browse('GET', '/super-admin/dashboard')->assertOk();
        }
    }

    public function test_a_signed_in_admin_skips_the_login_page(): void
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $this->signInToPlatform(PlatformAdmin::factory()->withMfa($secret)->create(), $secret);

        $this->browse('GET', '/super-admin/login')->assertRedirect(route('super-admin.dashboard'));
    }

    private function countingHasher(): object
    {
        $hasher = new class(Hash::getFacadeRoot()) implements Hasher
        {
            public array $calls = ['make' => 0, 'check' => 0];

            public function __construct(private readonly Hasher $inner) {}

            public function info($hashedValue): array
            {
                return $this->inner->info($hashedValue);
            }

            public function make($value, array $options = []): string
            {
                $this->calls['make']++;

                return $this->inner->make($value, $options);
            }

            public function check($value, $hashedValue, array $options = []): bool
            {
                $this->calls['check']++;

                return $this->inner->check($value, $hashedValue, $options);
            }

            public function needsRehash($hashedValue, array $options = []): bool
            {
                return $this->inner->needsRehash($hashedValue, $options);
            }
        };

        Hash::swap($hasher);

        return $hasher;
    }
}
