<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\Business;
use App\Models\PlatformAuditLog;
use App\Models\PlatformSetting;
use App\Platform\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\SuperAdmin\Concerns\UsesThePortal;
use Tests\TestCase;

class PlatformSettingsTest extends TestCase
{
    use RefreshDatabase;
    use UsesThePortal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsOwner();
    }

    public function test_defaults_keep_registration_open_with_no_support_contact(): void
    {
        $settings = app(PlatformSettings::class);

        $this->assertTrue($settings->registrationOpen());
        $this->assertNull($settings->supportEmail());
        $this->browse('GET', '/super-admin/settings')->assertOk()->assertSee('Open')->assertSee('DANCHO RESOURCE LTD');
        $this->browse('GET', '/register')->assertOk();
    }

    public function test_support_contact_persists_normalised_and_is_audited(): void
    {
        $this->browse('PUT', '/super-admin/settings', ['registration' => 'open', 'support_email' => ' Help@GetInventra.app ', 'support_phone' => '0813 169 5846'])
            ->assertRedirect(route('super-admin.settings'));

        $settings = app(PlatformSettings::class);
        $this->assertSame('help@getinventra.app', $settings->supportEmail());
        $this->assertSame('+2348131695846', $settings->supportPhone());

        $entry = PlatformAuditLog::query()->where('action', 'settings.updated')->sole();
        $this->assertSame($this->owner->id, $entry->platform_admin_id);
        $this->assertEquals(['support_email' => null, 'support_phone' => null], $entry->changes['before']);
        $this->assertEquals(['support_email' => 'help@getinventra.app', 'support_phone' => '+2348131695846'], $entry->changes['after']);
        $this->assertSame($this->owner->id, PlatformSetting::query()->where('key', 'support_email')->value('updated_by'));

        // Saving the same values changes and records nothing.
        $this->browse('PUT', '/super-admin/settings', ['registration' => 'open', 'support_email' => 'help@getinventra.app', 'support_phone' => '+2348131695846']);
        $this->assertSame(1, PlatformAuditLog::query()->where('action', 'settings.updated')->count());
    }

    public function test_invalid_input_is_rejected_and_nothing_is_stored(): void
    {
        foreach ([
            [['registration' => 'maybe'], 'registration'],
            [['registration' => 'open', 'support_email' => 'not-an-email'], 'support_email'],
            [['registration' => 'open', 'support_phone' => '12'], 'support_phone'],
            [['registration' => 'open', 'support_email' => ['a@b.co']], 'support_email'],
            [['registration' => ['open']], 'registration'],
        ] as [$input, $field]) {
            $this->assertFlashedErrors($this->browse('PUT', '/super-admin/settings', $input), $field);
        }

        $this->assertSame(0, PlatformSetting::query()->count());
        $this->assertSame(0, PlatformAuditLog::query()->where('action', 'settings.updated')->count());
    }

    public function test_closing_registration_needs_a_reason_and_confirmation_and_blocks_signup(): void
    {
        $this->assertFlashedErrors($this->browse('PUT', '/super-admin/settings', ['registration' => 'closed']), ['reason', 'confirm']);
        $this->assertTrue(app(PlatformSettings::class)->registrationOpen());

        $this->browse('PUT', '/super-admin/settings', ['registration' => 'closed', 'reason' => 'Pausing new signups', 'confirm' => '1', 'support_email' => 'help@getinventra.app'])
            ->assertRedirect(route('super-admin.settings'));
        $this->assertFalse(app(PlatformSettings::class)->registrationOpen());
        $entry = PlatformAuditLog::query()->where('action', 'settings.updated')->sole();
        $this->assertEquals(['reason' => 'Pausing new signups'], $entry->metadata);
        $this->assertFalse($entry->changes['after']['registration_open']);

        $businesses = Business::query()->count();
        $this->browse('GET', '/register')->assertForbidden()->assertSee('Registration is closed')->assertSee('help@getinventra.app');
        $this->browse('POST', '/register', [
            'owner_name' => 'Ada Obi', 'email' => 'ada@obi-auto.test', 'phone' => '0803 555 0101',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'business_name' => 'Obi Auto Parts',
        ])->assertForbidden();
        $this->assertSame($businesses, Business::query()->count());

        // Reopening also needs confirmation.
        $this->assertFlashedErrors($this->browse('PUT', '/super-admin/settings', ['registration' => 'open', 'support_email' => 'help@getinventra.app']), ['reason', 'confirm']);
        $this->browse('PUT', '/super-admin/settings', ['registration' => 'open', 'reason' => 'Signups resume', 'confirm' => '1', 'support_email' => 'help@getinventra.app']);
        $this->browse('GET', '/register')->assertOk();
    }

    public function test_the_page_never_shows_environment_secrets(): void
    {
        $html = $this->browse('GET', '/super-admin/settings')->getContent();

        foreach (array_filter([config('app.key'), config('database.connections.mysql.password'), config('mail.mailers.smtp.password'), config('services.whatsapp.app_secret')]) as $secret) {
            $this->assertStringNotContainsString((string) $secret, $html);
        }
        foreach (['APP_KEY', 'DB_PASSWORD', 'MAIL_PASSWORD'] as $name) {
            $this->assertStringNotContainsString($name, $html);
        }
    }
}
