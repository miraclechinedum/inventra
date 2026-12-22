<?php

namespace Tests\Feature\SuperAdmin;

use App\Actions\Platform\SuspendBusiness;
use App\Enums\BusinessStatus;
use App\Enums\UserRole;
use App\Models\Business;
use App\Models\PlatformAuditLog;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Platform\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\SuperAdmin\Concerns\UsesThePortal;
use Tests\TestCase;

class PlatformBusinessManagementTest extends TestCase
{
    use RefreshDatabase;
    use UsesThePortal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsOwner();
    }

    public function test_the_listing_searches_filters_sorts_and_pages(): void
    {
        foreach (range(1, 12) as $i) {
            Business::factory()->create(['name' => sprintf('Kano Traders %02d', $i)]);
        }
        $suspended = Business::factory()->suspended()->create(['name' => 'Lagos Closed Shop']);
        User::factory()->count(3)->forBusiness($suspended)->create();

        $page = $this->browse('GET', '/super-admin/businesses?search=Kano&sort=name&direction=asc')->assertOk();
        $page->assertSee('Showing 1–10 of 12 businesses')->assertSeeInOrder(['Kano Traders 01', 'Kano Traders 02', 'Kano Traders 10']);
        $page->assertDontSee('Kano Traders 11');
        $this->browse('GET', '/super-admin/businesses?search=Kano&sort=name&direction=asc&page=2')->assertSee('Kano Traders 12')->assertSee('Showing 11–12 of 12 businesses');

        $this->browse('GET', '/super-admin/businesses?search=%23'.$suspended->id)->assertSee('Lagos Closed Shop')->assertSee('Showing 1–1 of 1 business');
        $this->browse('GET', '/super-admin/businesses?status=suspended')->assertSee('Lagos Closed Shop')->assertDontSee('Kano Traders 01');
        $this->browse('GET', '/super-admin/businesses?status=suspended&sort=users&direction=desc')->assertSeeInOrder(['Lagos Closed Shop', '3']);
        $this->browse('GET', '/super-admin/businesses?status=archived')->assertRedirect(route('super-admin.businesses.index'));
    }

    public function test_the_details_page_shows_the_profile_users_and_subscription(): void
    {
        $business = Business::factory()->create(['name' => 'Ikeja Hardware']);
        $admin = User::factory()->forBusiness($business)->create(['role' => UserRole::Admin, 'name' => 'Chidi Admin']);
        User::factory()->forBusiness($business)->create(['role' => UserRole::Manager, 'name' => 'Ngozi Manager']);

        $page = $this->browse('GET', route('super-admin.businesses.show', $business))->assertOk();
        $page->assertSee('Ikeja Hardware')->assertSee('Chidi Admin')->assertSee('Ngozi Manager')->assertSee('Legacy')->assertSee('Suspend this business');
        $page->assertDontSee($admin->getAttributes()['password']);

        $this->browse('GET', '/super-admin/businesses/999999')->assertNotFound();
    }

    public function test_the_account_name_can_be_changed_and_is_audited(): void
    {
        $business = Business::factory()->create(['name' => 'Old Name Ltd']);

        $this->browse('PATCH', route('super-admin.businesses.update', $business), ['name' => '  New   Name Ltd '])
            ->assertRedirect(route('super-admin.businesses.show', $business));

        $this->assertSame('New Name Ltd', $business->fresh()->name);
        $entry = PlatformAuditLog::query()->where('action', 'business.renamed')->sole();
        $this->assertSame($this->owner->id, $entry->platform_admin_id);
        $this->assertEquals(['before' => ['name' => 'Old Name Ltd'], 'after' => ['name' => 'New Name Ltd']], $entry->changes);

        // Only the name is accepted: status, ownership and other fields cannot ride along.
        $this->browse('PATCH', route('super-admin.businesses.update', $business), ['name' => 'New Name Ltd', 'status' => 'suspended', 'id' => 99]);
        $this->assertSame(BusinessStatus::Active, $business->fresh()->status);
        $this->assertSame(1, PlatformAuditLog::query()->where('action', 'business.renamed')->count());

        $this->assertFlashedErrors($this->browse('PATCH', route('super-admin.businesses.update', $business), ['name' => '   ']), 'name');
        $this->assertFlashedErrors($this->browse('PATCH', route('super-admin.businesses.update', $business), ['name' => ['x']]), 'name');
    }

    public function test_suspension_needs_a_reason_and_confirmation(): void
    {
        $business = Business::factory()->create();

        $this->assertFlashedErrors($this->browse('POST', route('super-admin.businesses.suspend', $business), ['confirm' => '1']), 'reason');
        $this->assertFlashedErrors($this->browse('POST', route('super-admin.businesses.suspend', $business), ['reason' => 'Unpaid account']), 'confirm');

        $this->assertSame(BusinessStatus::Active, $business->fresh()->status);
        $this->assertSame(0, PlatformAuditLog::query()->where('action', 'business.suspended')->count());
    }

    public function test_suspending_signs_out_the_business_and_refuses_it_until_reactivated(): void
    {
        $business = Business::factory()->create(['name' => 'Aba Textiles']);
        $user = User::factory()->forBusiness($business)->create(['role' => UserRole::Admin, 'email' => 'owner@aba.test']);
        $bystander = User::factory()->create(['role' => UserRole::Admin, 'email' => 'other@shop.test']);
        (new PlatformSetting)->forceFill(['key' => PlatformSettings::SUPPORT_EMAIL, 'value' => 'help@getinventra.app'])->save();

        $this->signInToBusiness('owner@aba.test');
        $this->browse('GET', '/dashboard')->assertOk();
        $platformSession = $this->sessionIdFrom($this->platformCookie());
        DB::table('sessions')->insert(['id' => 'bystander-session', 'user_id' => $bystander->id, 'payload' => base64_encode('{}'), 'last_activity' => time()]);
        $this->assertSame(1, DB::table('sessions')->where('user_id', $user->id)->count());

        $this->browse('POST', route('super-admin.businesses.suspend', $business), ['reason' => 'Chargeback investigation', 'confirm' => '1'])
            ->assertRedirect(route('super-admin.businesses.show', $business));

        $this->assertSame(BusinessStatus::Suspended, $business->fresh()->status);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertTrue(DB::table('sessions')->where('id', 'bystander-session')->exists(), 'Another business was signed out.');
        $this->assertTrue(DB::table('sessions')->where('id', $platformSession)->exists(), 'The platform session was ended.');

        $entry = PlatformAuditLog::query()->where('action', 'business.suspended')->sole();
        $this->assertSame([$this->owner->id, 'Business', $business->id, 'Aba Textiles'], [$entry->platform_admin_id, $entry->target_type, $entry->target_id, $entry->target_label]);
        $this->assertEquals(['before' => ['status' => 'active'], 'after' => ['status' => 'suspended']], $entry->changes);
        $this->assertEquals(['reason' => 'Chargeback investigation', 'count' => 1], $entry->metadata);

        // The business can no longer get in, and is told whom to contact.
        $this->browse('GET', '/dashboard')->assertRedirect(route('login'));
        $this->browse('POST', '/login', ['identifier' => 'owner@aba.test', 'password' => 'password']);
        $refused = $this->browse('GET', '/dashboard')->assertRedirect(route('login'));
        $this->assertStringContainsString('help@getinventra.app', $refused->baseRequest->session()->get('status'));

        // Suspending twice is refused; the portal page shows the recorded reason.
        $this->assertFlashedErrors($this->browse('POST', route('super-admin.businesses.suspend', $business), ['reason' => 'Again please', 'confirm' => '1']), 'status');
        $this->browse('GET', route('super-admin.businesses.show', $business))->assertSee('Chargeback investigation')->assertSee('Reactivate this business');

        $this->assertFlashedErrors($this->browse('POST', route('super-admin.businesses.activate', $business), []), 'confirm');
        $this->browse('POST', route('super-admin.businesses.activate', $business), ['confirm' => '1', 'reason' => 'Resolved'])
            ->assertRedirect(route('super-admin.businesses.show', $business));
        $this->assertSame(BusinessStatus::Active, $business->fresh()->status);
        $this->assertEquals(['before' => ['status' => 'suspended'], 'after' => ['status' => 'active']], PlatformAuditLog::query()->where('action', 'business.activated')->sole()->changes);

        $this->signInToBusiness('owner@aba.test');
        $this->browse('GET', '/dashboard')->assertOk();
    }

    public function test_suspension_fails_closed_without_database_sessions(): void
    {
        $business = Business::factory()->create();
        config(['session.driver' => 'file']);

        $this->withoutExceptionHandling();
        $this->expectException(\LogicException::class);

        try {
            app(SuspendBusiness::class)->execute($this->owner, $business, 'Test reason');
        } finally {
            $this->assertSame(BusinessStatus::Active, $business->fresh()->status);
            $this->assertSame(0, PlatformAuditLog::query()->where('action', 'business.suspended')->count());
        }
    }

    public function test_businesses_cannot_be_deleted_or_created_from_the_portal(): void
    {
        $business = Business::factory()->create();

        $this->browse('DELETE', route('super-admin.businesses.show', $business))->assertStatus(405);
        $this->browse('POST', '/super-admin/businesses', ['name' => 'New'])->assertStatus(405);
        $this->assertNotNull($business->fresh());
    }

    public function test_a_business_account_cannot_use_the_portal(): void
    {
        $business = Business::factory()->create();
        $this->jar = [];
        User::factory()->forBusiness($business)->create(['role' => UserRole::Admin, 'email' => 'admin@biz.test']);
        $this->signInToBusiness('admin@biz.test');

        $this->browse('GET', '/super-admin/businesses')->assertRedirect(route('super-admin.login'));
        $this->browse('POST', route('super-admin.businesses.suspend', $business), ['reason' => 'Trying it', 'confirm' => '1'])->assertRedirect(route('super-admin.login'));
        $this->assertSame(BusinessStatus::Active, $business->fresh()->status);
    }
}
