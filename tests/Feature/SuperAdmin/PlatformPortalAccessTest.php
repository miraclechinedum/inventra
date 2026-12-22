<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\Feature\SuperAdmin\Concerns\BrowsesLikeABrowser;
use Tests\TestCase;

class PlatformPortalAccessTest extends TestCase
{
    use BrowsesLikeABrowser;
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_platform_login(): void
    {
        foreach (['/super-admin', '/super-admin/dashboard', '/super-admin/security'] as $path) {
            $this->get($path)->assertRedirect(route('super-admin.login'));
        }

        $this->post('/super-admin/logout')->assertRedirect(route('super-admin.login'));
    }

    public function test_there_is_no_registration_reset_or_impersonation_route(): void
    {
        foreach (['/super-admin/register', '/super-admin/forgot-password', '/super-admin/reset-password', '/super-admin/impersonate/1'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_a_signed_in_business_user_is_not_a_platform_admin(): void
    {
        User::factory()->create(['role' => UserRole::SalesRep, 'email' => 'rep@shop.test']);
        $this->signInToBusiness('rep@shop.test');

        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
        $this->browse('GET', '/dashboard')->assertOk();
    }

    public function test_a_signed_in_business_administrator_is_not_a_platform_admin(): void
    {
        User::factory()->create(['role' => UserRole::Admin, 'email' => 'admin@shop.test']);
        $this->signInToBusiness('admin@shop.test');

        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
        $this->browse('GET', '/super-admin/security')->assertRedirect(route('super-admin.login'));
        $this->browse('GET', '/dashboard')->assertOk();
    }

    public function test_business_credentials_do_not_work_on_the_platform_login(): void
    {
        User::factory()->create(['role' => UserRole::Admin, 'email' => 'owner@shop.test', 'password' => Hash::make('Business-Pass-123')]);

        $this->assertFlashedErrors(
            $this->browse('POST', '/super-admin/login', ['email' => 'owner@shop.test', 'password' => 'Business-Pass-123']),
            ['email' => 'These credentials do not match our records.'],
        );

        $this->browse('GET', '/super-admin/two-factor/challenge')->assertRedirect(route('super-admin.login'));
        $this->browse('GET', '/dashboard')->assertRedirect(route('login'));
    }

    public function test_a_platform_admin_with_the_same_email_as_a_business_user_stays_separate(): void
    {
        User::factory()->create(['role' => UserRole::Admin, 'email' => 'shared@example.com']);
        $secret = (new Google2FA)->generateSecretKey(32);
        $platformAdmin = PlatformAdmin::factory()->withMfa($secret)->create(['email' => 'shared@example.com']);

        $this->signInToPlatform($platformAdmin, $secret);

        // The platform session grants nothing in the tenant application.
        $this->browse('GET', '/dashboard')->assertRedirect(route('login'));
        $this->browse('GET', '/settings/business')->assertRedirect(route('login'));
        $this->browse('GET', '/super-admin/dashboard')->assertOk();
    }

    public function test_the_overview_counts_every_business_without_reading_tenant_records(): void
    {
        $other = Business::factory()->create(['name' => 'Second Trader Ltd']);
        Business::factory()->suspended()->create(['name' => 'Paused Trader Ltd']);
        User::factory()->count(2)->create();
        User::factory()->forBusiness($other)->create();

        $secret = (new Google2FA)->generateSecretKey(32);
        $this->signInToPlatform(PlatformAdmin::factory()->withMfa($secret)->create(), $secret);

        // The Overview shows totals and platform activity; business names live on the Businesses page.
        $response = $this->browse('GET', '/super-admin/dashboard')->assertOk()
            ->assertDontSee('Recent business registrations')
            ->assertDontSee('Second Trader Ltd');

        $metrics = $response->viewData('metrics');
        $this->assertSame(Business::query()->count(), $metrics['businesses']);
        $this->assertSame(Business::query()->where('status', 'active')->count(), $metrics['active']);
        $this->assertSame(1, $metrics['suspended']);
        $this->assertSame(User::query()->count(), $metrics['users']);
        $this->assertSame(1, $metrics['platformAdmins']);

        // Reading the platform overview writes nothing to the tenant audit or security records.
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('security_events', 0);
    }

    public function test_the_security_page_lists_the_audit_trail(): void
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $admin = PlatformAdmin::factory()->withMfa($secret)->create(['name' => 'Platform Owner']);
        $this->signInToPlatform($admin, $secret);

        $response = $this->browse('GET', '/super-admin/security')->assertOk()
            ->assertSee('Platform audit trail')
            ->assertSee('Signed in')
            ->assertSee('Platform Owner');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
