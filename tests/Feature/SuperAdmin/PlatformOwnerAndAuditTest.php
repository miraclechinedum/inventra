<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\PlatformAdmin;
use App\Models\PlatformAuditLog;
use App\Platform\PlatformAuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class PlatformOwnerAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD_PROMPT = 'Password (at least 12 characters, with upper and lower case, a number and a symbol)';

    public function test_the_owner_is_created_interactively(): void
    {
        $this->artisan('super-admin:create-owner')
            ->expectsQuestion('Full name', 'Platform Owner')
            ->expectsQuestion('Email address', '  OWNER@Example.com ')
            ->expectsQuestion(self::PASSWORD_PROMPT, 'Str0ng-Platform-Pass')
            ->expectsQuestion('Confirm password', 'Str0ng-Platform-Pass')
            ->expectsOutputToContain('Platform owner created for owner@example.com.')
            ->assertSuccessful();

        $owner = PlatformAdmin::query()->sole();
        $this->assertSame('owner@example.com', $owner->email);
        $this->assertTrue($owner->is_active);
        $this->assertTrue(Hash::check('Str0ng-Platform-Pass', $owner->password));
        $this->assertFalse($owner->hasConfirmedMfa());

        $entry = PlatformAuditLog::query()->where('action', 'owner.created')->sole();
        $this->assertSame($owner->id, $entry->target_id);
        $this->assertStringNotContainsString('Str0ng-Platform-Pass', json_encode($entry->getAttributes()));
    }

    public function test_a_second_active_owner_is_refused_without_prompting(): void
    {
        PlatformAdmin::factory()->create();

        $this->artisan('super-admin:create-owner')
            ->expectsOutputToContain('A platform owner already exists. Nothing was changed.')
            ->assertFailed();

        $this->assertDatabaseCount('platform_admins', 1);
    }

    public function test_weak_and_mismatched_passwords_are_refused(): void
    {
        $this->artisan('super-admin:create-owner')
            ->expectsQuestion('Full name', 'Platform Owner')
            ->expectsQuestion('Email address', 'owner@example.com')
            ->expectsQuestion(self::PASSWORD_PROMPT, 'password')
            ->expectsQuestion('Confirm password', 'password')
            ->assertFailed();

        $this->artisan('super-admin:create-owner')
            ->expectsQuestion('Full name', 'Platform Owner')
            ->expectsQuestion('Email address', 'owner@example.com')
            ->expectsQuestion(self::PASSWORD_PROMPT, 'Str0ng-Platform-Pass')
            ->expectsQuestion('Confirm password', 'Str0ng-Platform-Pasx')
            ->assertFailed();

        $this->assertDatabaseCount('platform_admins', 0);
    }

    public function test_an_email_already_used_by_a_platform_admin_is_refused(): void
    {
        PlatformAdmin::factory()->inactive()->create(['email' => 'owner@example.com']);

        $this->artisan('super-admin:create-owner')
            ->expectsQuestion('Full name', 'Platform Owner')
            ->expectsQuestion('Email address', 'owner@example.com')
            ->expectsQuestion(self::PASSWORD_PROMPT, 'Str0ng-Platform-Pass')
            ->expectsQuestion('Confirm password', 'Str0ng-Platform-Pass')
            ->assertFailed();

        $this->assertDatabaseCount('platform_admins', 1);
    }

    public function test_the_command_refuses_to_run_without_a_terminal(): void
    {
        $this->artisan('super-admin:create-owner', ['--no-interaction' => true])->assertFailed();

        $this->assertDatabaseCount('platform_admins', 0);
    }

    public function test_audit_entries_redact_sensitive_fields(): void
    {
        $admin = PlatformAdmin::factory()->create(['name' => 'Platform Owner']);

        $entry = app(PlatformAuditLogger::class)->record(
            'owner.updated',
            $admin,
            $admin,
            before: ['name' => 'Old Name', 'password' => 'Old-Secret-1', 'mfa_secret' => 'JBSWY3DPEHPK3PXP'],
            after: ['name' => 'Platform Owner', 'recovery_codes' => 'ABCDE-23456', 'nested' => ['token' => 'x']],
            metadata: ['reason' => 'test', 'api_key' => 'k-123', 'session_id' => 'abc'],
        );

        $entry->refresh();
        $this->assertSame('Platform Owner', $entry->actor_name);
        $this->assertSame('PlatformAdmin', $entry->target_type);
        $this->assertSame($admin->id, $entry->target_id);
        $this->assertSame('Old Name', $entry->changes['before']['name']);
        $this->assertSame('[redacted]', $entry->changes['before']['password']);
        $this->assertSame('[redacted]', $entry->changes['before']['mfa_secret']);
        $this->assertSame('[redacted]', $entry->changes['after']['recovery_codes']);
        $this->assertSame(['token' => '[redacted]'], $entry->changes['after']['nested']);
        // Metadata is an allowlist: unlisted keys are dropped, not merely redacted.
        $this->assertSame(['reason' => 'test'], $entry->metadata);
        $this->assertNotNull($entry->created_at);

        $stored = json_encode($entry->getAttributes());
        foreach (['Old-Secret-1', 'JBSWY3DPEHPK3PXP', 'ABCDE-23456', 'k-123'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
    }

    public function test_audit_entries_record_ip_and_user_agent_from_the_request(): void
    {
        $admin = PlatformAdmin::factory()->withMfa()->create();

        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
            ->withHeader('User-Agent', 'AuditBrowser/1.0')
            ->post('/super-admin/login', ['email' => $admin->email, 'password' => 'wrong']);

        $entry = PlatformAuditLog::query()->where('action', 'auth.login_failed')->sole();
        $this->assertSame('10.1.2.3', $entry->ip_address);
        $this->assertSame('AuditBrowser/1.0', $entry->user_agent);
        $this->assertSame('wrong_password', $entry->metadata['reason']);
    }

    public function test_audit_entries_are_append_only(): void
    {
        $entry = app(PlatformAuditLogger::class)->record('auth.logout', PlatformAdmin::factory()->create());

        try {
            $entry->forceFill(['action' => 'auth.login_succeeded'])->save();
            $this->fail('An audit entry was updated.');
        } catch (LogicException) {
        }

        try {
            $entry->delete();
            $this->fail('An audit entry was deleted.');
        } catch (LogicException) {
        }

        $this->assertSame('auth.logout', PlatformAuditLog::query()->sole()->action);
    }
}
