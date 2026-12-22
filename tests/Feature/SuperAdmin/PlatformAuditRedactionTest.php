<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\PlatformAdmin;
use App\Platform\PlatformAuditLogger;
use App\Platform\TwoFactorAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class PlatformAuditRedactionTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function sensitiveNames(): array
    {
        return collect([
            'password', 'new_password', 'userPassword', 'PASSWORD_CONFIRMATION', 'passwd', 'pwd', 'mfa_secret',
            'mfaSecret', 'totp', 'otp_code', 'recovery_codes', 'recoveryCode', 'X-Api-Key', 'apiKey', 'api-key',
            'access_token', 'refreshToken', 'Authorization', 'bearer', 'client_secret', 'private_key',
            'remember_token', 'session_id', 'cookie', 'pin', 'quick_pin', 'password_hash', 'salt', 'signature',
            'db_credentials', 'webhookSecret',
        ])->mapWithKeys(fn (string $name): array => [$name => [$name]])->all();
    }

    #[DataProvider('sensitiveNames')]
    public function test_sensitive_field_names_are_redacted_in_any_style(string $name): void
    {
        $this->assertSame([$name => PlatformAuditLogger::REDACTED], app(PlatformAuditLogger::class)->sanitize([$name => 'ordinary value']));
    }

    /** @return array<string, array{string}> */
    public static function secretValues(): array
    {
        return [
            'bcrypt hash' => ['$2y$12$abcdefghijklmnopqrstuuKj8JxH0hFv0s9y5Y8bJjv1ZbKq3VW2m'],
            'argon hash' => ['$argon2id$v=19$m=65536,t=4,p=1$c2FsdHNhbHQ$aGFzaGhhc2hoYXNoaGFzaA'],
            'jwt' => ['eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.dozjgNryP4J3jVmNHl0w5N_XgL0n3I9PlFUP0THsR8U'],
            'base32 totp secret' => ['JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'],
            'otpauth link' => ['otpauth://totp/Inventra:owner?secret=JBSWY3DPEHPK3PXP'],
            'recovery code' => ['ABCDE-23456'],
            'recovery code without dash' => ['ABCDE23456'],
            'recovery code inside text' => ['my codes are ABCDE-23456 and others'],
            'one-time code' => ['123456'],
            'bearer header' => ['Bearer abcdef123456789'],
            'password in free text' => ['reset done, password=Hunter2!'],
            'opaque api token' => ['fixture-opaque-token-not-a-credential-0000000000'],
            'token inside a sentence' => ['use 9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08 for it'],
        ];
    }

    #[DataProvider('secretValues')]
    public function test_secret_shaped_values_are_redacted_under_innocent_names(string $value): void
    {
        $this->assertSame(['note' => PlatformAuditLogger::REDACTED], app(PlatformAuditLogger::class)->sanitize(['note' => $value]));
    }

    public function test_ordinary_values_are_kept(): void
    {
        $values = [
            'name' => 'Platform Owner',
            'email' => 'owner@getinventra.app',
            'status' => 'suspended',
            'reason' => 'wrong_password',
            'note' => 'Owner lost their phone on 21 December',
            'count' => 8,
            'is_active' => false,
            'website' => 'https://getinventra.app/terms',
            'phone' => '+2348131695846',
        ];

        $this->assertSame($values, app(PlatformAuditLogger::class)->sanitize($values));
    }

    public function test_nested_payloads_are_redacted_at_every_level_and_bounded(): void
    {
        $clean = app(PlatformAuditLogger::class)->sanitize([
            'profile' => [
                'name' => 'Owner',
                'security' => ['mfaSecret' => 'JBSWY3DPEHPK3PXP', 'note' => 'ABCDE-23456', 'deeper' => ['password' => 'x']],
                'apiKey' => 'k-1',
            ],
            'list' => ['first', 'ABCDE-23456'],
            'model' => PlatformAdmin::factory()->make(['password' => 'Hunter2-Hunter2']),
            'many' => range(1, 80),
        ]);

        $this->assertSame('Owner', $clean['profile']['name']);
        $this->assertSame('[redacted]', $clean['profile']['apiKey']);
        $this->assertSame('[redacted]', $clean['profile']['security']['mfaSecret']);
        $this->assertSame('[redacted]', $clean['profile']['security']['note']);
        $this->assertSame('[truncated]', $clean['profile']['security']['deeper']);
        $this->assertSame(['first', '[redacted]'], $clean['list']);
        $this->assertArrayNotHasKey('model', $clean);
        $this->assertCount(51, $clean['many']);
        $this->assertTrue($clean['many']['[truncated]']);
    }

    public function test_a_recorded_entry_never_contains_any_planted_secret(): void
    {
        $admin = PlatformAdmin::factory()->withMfa('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP')->create();
        $codes = ['ABCDE-23456', 'FGHJK-78923'];
        $hash = $admin->getAuthPassword();

        app(PlatformAuditLogger::class)->record(
            'owner.updated',
            $admin,
            $admin,
            before: $admin->getAttributes(),
            after: ['settings' => ['codes' => $codes, 'link' => 'otpauth://totp/x?secret=JBSWY3DPEHPK3PXP'], 'misc' => $hash],
            metadata: ['note' => 'codes '.implode(' ', $codes), 'reason' => (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'secret' => 'x', 'payload' => ['password' => 'p']],
        );

        $row = json_encode(DB::table('platform_audit_logs')->sole());
        foreach (['JBSWY3DPEHPK3PXP', 'ABCDE-23456', 'FGHJK-78923', 'ABCDE23456', $hash, 'otpauth:'] as $secret) {
            $this->assertStringNotContainsString(str_replace('/', '\\/', $secret), $row);
        }
        $this->assertStringNotContainsString((string) $admin->getRawOriginal('mfa_secret'), $row);
        $this->assertStringNotContainsString('"payload"', $row);
        $this->assertStringNotContainsString('"secret"', $row);
    }

    public function test_regenerated_recovery_codes_never_reach_the_audit_trail(): void
    {
        $admin = PlatformAdmin::factory()->withMfa()->create();
        $codes = app(TwoFactorAuthenticator::class)->regenerateRecoveryCodes($admin);
        app(PlatformAuditLogger::class)->record('auth.recovery_codes_regenerated', $admin, $admin, metadata: ['count' => count($codes), 'codes' => $codes]);

        $row = json_encode(DB::table('platform_audit_logs')->sole());
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, $row);
        }
    }
}
