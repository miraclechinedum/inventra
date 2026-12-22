<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\PlatformAdmin;
use App\Models\PlatformAuditLog;
use App\Platform\TwoFactorAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\Feature\SuperAdmin\Concerns\BrowsesLikeABrowser;
use Tests\TestCase;

class PlatformRecoveryTest extends TestCase
{
    use BrowsesLikeABrowser;
    use RefreshDatabase;

    private const NEW_PASSWORD_PROMPT = 'New password (at least 12 characters, with upper and lower case, a number and a symbol)';

    private const REASON_PROMPT = 'Why is this recovery needed? (recorded in the platform audit trail)';

    private const CONFIRM_PROMPT = 'Type the account\'s email address to confirm';

    private string $secret;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->secret = (new Google2FA)->generateSecretKey(32);
        $this->admin = PlatformAdmin::factory()->withMfa($this->secret, ['ABCDE23456', 'FGHJK78923'])->create(['email' => 'owner@example.com']);
    }

    // ───────────────── recovery-code regeneration ─────────────────

    public function test_regeneration_needs_a_platform_session(): void
    {
        $this->browse('POST', '/super-admin/security/recovery-codes', ['current_password' => self::PLATFORM_PASSWORD, 'code' => '123456'])
            ->assertRedirect(route('super-admin.login'));
    }

    public function test_regeneration_needs_the_current_password_and_a_valid_code(): void
    {
        $this->signInToPlatform($this->admin, $this->secret);
        $before = $this->admin->fresh()->getRawOriginal('mfa_recovery_codes');

        $this->assertFlashedErrors($this->browse('POST', '/super-admin/security/recovery-codes', [
            'current_password' => 'Wrong-Pass-123', 'code' => $this->totp($this->secret, true),
        ]), ['code' => 'Your password or authenticator code was not accepted.']);
        $this->assertFlashedErrors($this->browse('POST', '/super-admin/security/recovery-codes', [
            'current_password' => self::PLATFORM_PASSWORD, 'code' => '000000',
        ]), ['code' => 'Your password or authenticator code was not accepted.']);

        $this->assertSame($before, $this->admin->fresh()->getRawOriginal('mfa_recovery_codes'));
        $this->assertSame(2, PlatformAuditLog::query()->where('action', 'auth.reauthentication_failed')->count());
        // A failed confirmation does not end the session.
        $this->browse('GET', '/super-admin/security')->assertOk();
    }

    public function test_regeneration_replaces_every_code_and_shows_the_new_ones_once(): void
    {
        $this->signInToPlatform($this->admin, $this->secret);

        $response = $this->browse('POST', '/super-admin/security/recovery-codes', [
            'current_password' => self::PLATFORM_PASSWORD, 'code' => $this->totp($this->secret, true),
        ])->assertOk()->assertSee('New recovery codes');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $codes = $response->viewData('codes');
        $this->assertCount(8, $codes);

        $admin = $this->admin->fresh();
        $this->assertSame(8, $admin->remainingRecoveryCodes());
        $stored = (string) $admin->getRawOriginal('mfa_recovery_codes');
        foreach ($codes as $code) {
            $this->assertStringNotContainsString(str_replace('-', '', $code), $stored);
            $this->assertStringNotContainsString($code, json_encode($this->storedSession($this->sessionIdFrom($this->platformCookie()))));
        }

        $twoFactor = app(TwoFactorAuthenticator::class);
        $this->assertFalse($twoFactor->consumeRecoveryCode($admin, 'ABCDE-23456'), 'an earlier code still works');
        $this->assertFalse($twoFactor->consumeRecoveryCode($admin, 'FGHJK-78923'), 'an earlier code still works');
        $this->assertTrue($twoFactor->consumeRecoveryCode($admin, $codes[0]));

        $entry = PlatformAuditLog::query()->where('action', 'auth.recovery_codes_regenerated')->sole();
        $this->assertSame(['count' => 8], $entry->metadata);
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, json_encode($entry->getAttributes()));
        }

        // The page is not reachable again: the codes are gone once it is left.
        $this->browse('GET', '/super-admin/security')->assertOk()->assertDontSee($codes[1]);
    }

    public function test_regeneration_attempts_are_throttled(): void
    {
        $this->signInToPlatform($this->admin, $this->secret);

        foreach (range(1, 5) as $attempt) {
            $this->browse('POST', '/super-admin/security/recovery-codes', ['current_password' => 'Wrong-'.$attempt, 'code' => '000000']);
        }

        $this->assertFlashedErrors($this->browse('POST', '/super-admin/security/recovery-codes', [
            'current_password' => self::PLATFORM_PASSWORD, 'code' => $this->totp($this->secret, true),
        ]), ['code' => 'Too many attempts. Wait a few minutes and try again.']);
        $this->assertSame(2, $this->admin->fresh()->remainingRecoveryCodes());
    }

    // ───────────────── owner recovery from the command line ─────────────────

    public function test_recovery_requires_a_terminal_and_an_explicit_choice(): void
    {
        $this->artisan('super-admin:recover-owner', ['email' => 'owner@example.com', '--password' => true, '--no-interaction' => true])->assertFailed();
        $this->artisan('super-admin:recover-owner', ['email' => 'owner@example.com'])
            ->expectsOutputToContain('Choose what to recover: --password, --mfa or both.')
            ->assertFailed();

        $this->assertDatabaseCount('platform_audit_logs', 0);
    }

    public function test_unknown_and_deactivated_accounts_are_refused(): void
    {
        $this->artisan('super-admin:recover-owner', ['email' => 'nobody@example.com', '--password' => true])->assertFailed();

        PlatformAdmin::factory()->inactive()->create(['email' => 'former@example.com']);
        $this->artisan('super-admin:recover-owner', ['email' => 'former@example.com', '--password' => true])
            ->expectsOutputToContain('Recovery does not reactivate accounts.')
            ->assertFailed();
    }

    public function test_a_mistyped_confirmation_changes_nothing_and_is_audited(): void
    {
        $hash = $this->admin->getAuthPassword();

        $this->artisan('super-admin:recover-owner', ['email' => 'owner@example.com', '--password' => true, '--mfa' => true])
            ->expectsQuestion(self::REASON_PROMPT, 'Lost laptop')
            ->expectsQuestion(self::CONFIRM_PROMPT, 'owner@example.co')
            ->expectsOutputToContain('Nothing was changed.')
            ->assertFailed();

        $admin = $this->admin->fresh();
        $this->assertSame($hash, $admin->getAuthPassword());
        $this->assertTrue($admin->hasConfirmedMfa());
        $this->assertDatabaseHas('platform_audit_logs', ['action' => 'owner.recovery_refused', 'target_id' => $admin->id]);
    }

    public function test_a_weak_or_unchanged_password_is_refused(): void
    {
        $this->artisan('super-admin:recover-owner', ['email' => 'owner@example.com', '--password' => true])
            ->expectsQuestion(self::REASON_PROMPT, 'Forgot password')
            ->expectsQuestion(self::CONFIRM_PROMPT, 'owner@example.com')
            ->expectsQuestion(self::NEW_PASSWORD_PROMPT, 'password')
            ->expectsQuestion('Confirm new password', 'password')
            ->assertFailed();

        $this->artisan('super-admin:recover-owner', ['email' => 'owner@example.com', '--password' => true])
            ->expectsQuestion(self::REASON_PROMPT, 'Forgot password')
            ->expectsQuestion(self::CONFIRM_PROMPT, 'owner@example.com')
            ->expectsQuestion(self::NEW_PASSWORD_PROMPT, self::PLATFORM_PASSWORD.'!')
            ->expectsQuestion('Confirm new password', self::PLATFORM_PASSWORD.'!')
            ->assertSuccessful();

        $this->artisan('super-admin:recover-owner', ['email' => 'owner@example.com', '--password' => true])
            ->expectsQuestion(self::REASON_PROMPT, 'Again')
            ->expectsQuestion(self::CONFIRM_PROMPT, 'owner@example.com')
            ->expectsQuestion(self::NEW_PASSWORD_PROMPT, self::PLATFORM_PASSWORD.'!')
            ->expectsQuestion('Confirm new password', self::PLATFORM_PASSWORD.'!')
            ->expectsOutputToContain('The new password must be different from the current one.')
            ->assertFailed();
    }

    public function test_a_password_recovery_ends_open_sessions_and_unlocks_the_account(): void
    {
        $this->signInToPlatform($this->admin, $this->secret);
        $this->browse('GET', '/super-admin/dashboard')->assertOk();
        $this->admin->forceFill(['failed_login_attempts' => 5, 'locked_until' => now()->addMinutes(10)])->save();

        $this->artisan('super-admin:recover-owner', ['email' => 'OWNER@example.com', '--password' => true])
            ->expectsQuestion(self::REASON_PROMPT, 'Owner forgot their password')
            ->expectsQuestion(self::CONFIRM_PROMPT, 'owner@example.com')
            ->expectsQuestion(self::NEW_PASSWORD_PROMPT, 'Brand-New-Pass-456')
            ->expectsQuestion('Confirm new password', 'Brand-New-Pass-456')
            ->expectsOutputToContain('Access restored for owner@example.com.')
            ->assertSuccessful();

        $admin = $this->admin->fresh();
        $this->assertTrue(Hash::check('Brand-New-Pass-456', $admin->getAuthPassword()));
        $this->assertFalse($admin->isLocked());
        $this->assertSame(0, $admin->failed_login_attempts);
        $this->assertTrue($admin->hasConfirmedMfa(), 'a password recovery keeps the second factor');

        // The session opened with the old password has ended.
        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
        $this->assertDatabaseHas('platform_audit_logs', ['action' => 'auth.session_revoked', 'platform_admin_id' => $admin->id]);

        $entry = PlatformAuditLog::query()->where('action', 'owner.recovered')->sole();
        $this->assertNull($entry->platform_admin_id);
        $this->assertSame($admin->id, $entry->target_id);
        $this->assertSame('password', $entry->metadata['recovered']);
        $this->assertSame('Owner forgot their password', $entry->metadata['note']);
        $this->assertSame('console', $entry->metadata['via']);
        $this->assertNotEmpty($entry->metadata['operator']);
        $this->assertStringNotContainsString('Brand-New-Pass-456', json_encode($entry->getAttributes()));
    }

    public function test_an_mfa_recovery_forces_enrolment_at_the_next_sign_in(): void
    {
        $this->signInToPlatform($this->admin, $this->secret);

        $this->artisan('super-admin:recover-owner', ['email' => 'owner@example.com', '--mfa' => true])
            ->expectsQuestion(self::REASON_PROMPT, 'Phone lost, recovery codes not available')
            ->expectsQuestion(self::CONFIRM_PROMPT, 'owner@example.com')
            ->assertSuccessful();

        $admin = $this->admin->fresh();
        $this->assertFalse($admin->hasConfirmedMfa());
        $this->assertNull($admin->mfa_secret);
        $this->assertSame(0, $admin->remainingRecoveryCodes());
        $this->assertSame('mfa', PlatformAuditLog::query()->where('action', 'owner.recovered')->sole()->metadata['recovered']);

        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
        $this->browse('POST', '/super-admin/login', ['email' => 'owner@example.com', 'password' => self::PLATFORM_PASSWORD])
            ->assertRedirect(route('super-admin.two-factor.setup'));
    }
}
