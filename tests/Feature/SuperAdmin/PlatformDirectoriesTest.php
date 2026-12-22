<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\SaleStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Business;
use App\Models\BusinessSubscription;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\SuperAdmin\Concerns\UsesThePortal;
use Tests\TestCase;

/** Users, Subscriptions and Analytics: read-only platform views over real records. */
class PlatformDirectoriesTest extends TestCase
{
    use RefreshDatabase;
    use UsesThePortal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsOwner();
    }

    public function test_business_users_and_platform_administrators_are_separate_views(): void
    {
        $business = Business::factory()->create(['name' => 'Onitsha Electronics']);
        $user = User::factory()->forBusiness($business)->create(['name' => 'Emeka Staff', 'email' => 'emeka@onitsha.test', 'phone' => '+2348031234567', 'role' => UserRole::Manager]);

        // The signed-in administrator's email is in the navigation on every page, so the check is on
        // each directory's own table.
        $users = $this->table($this->browse('GET', '/super-admin/users')->assertOk()->getContent());
        $this->assertStringContainsString('Emeka Staff', $users);
        $this->assertStringContainsString('Onitsha Electronics', $users);
        $this->assertStringContainsString('Manager', $users);
        $this->assertStringNotContainsString($this->owner->email, $users);

        $admins = $this->table($this->browse('GET', '/super-admin/users/platform-administrators')->assertOk()->getContent());
        $this->assertStringContainsString($this->owner->email, $admins);
        $this->assertStringContainsString('Enrolled', $admins);
        $this->assertStringNotContainsString('emeka@onitsha.test', $admins);

        $this->browse('GET', route('super-admin.users.show', $user->id))->assertOk()->assertSee('Emeka Staff')->assertSee('Onitsha Electronics');
        $this->browse('GET', route('super-admin.users.platform.show', $this->owner->id))->assertOk()->assertSee('Signed in');
        $this->browse('GET', '/super-admin/users/999999')->assertNotFound();
    }

    public function test_business_user_search_and_filters_combine(): void
    {
        $a = Business::factory()->create(['name' => 'Alpha Mart']);
        $b = Business::factory()->create(['name' => 'Beta Mart']);
        User::factory()->forBusiness($a)->create(['name' => 'Funke Admin', 'role' => UserRole::Admin, 'phone' => '+2348091112222']);
        User::factory()->forBusiness($a)->create(['name' => 'Funke Rep', 'role' => UserRole::SalesRep, 'status' => UserStatus::Locked]);
        User::factory()->forBusiness($b)->create(['name' => 'Funke Other', 'role' => UserRole::Admin]);

        $this->browse('GET', '/super-admin/users?search=Funke&business='.$a->id.'&role=admin')
            ->assertSee('Funke Admin')->assertDontSee('Funke Rep')->assertDontSee('Funke Other')->assertSee('Showing 1–1 of 1 user');
        $this->browse('GET', '/super-admin/users?status=locked')->assertSee('Funke Rep')->assertDontSee('Funke Admin');
        // A local Nigerian number finds the stored E.164 phone.
        $this->browse('GET', '/super-admin/users?search=08091112222')->assertSee('Funke Admin')->assertDontSee('Funke Other');
        $this->browse('GET', '/super-admin/users?role=owner')->assertRedirect(route('super-admin.users.index'));
    }

    public function test_no_authentication_secret_is_ever_rendered(): void
    {
        $user = User::factory()->create(['email' => 'secretive@shop.test']);
        DB::table('users')->where('id', $user->id)->update(['quick_pin_hash' => Hash::make('1234'), 'remember_token' => 'remember-me-token-value']);
        $stored = DB::table('users')->where('id', $user->id)->first();
        $admin = DB::table('platform_admins')->where('id', $this->owner->id)->first();

        $pages = [
            $this->browse('GET', '/super-admin/users')->getContent(),
            $this->browse('GET', route('super-admin.users.show', $user->id))->getContent(),
            $this->browse('GET', '/super-admin/users/platform-administrators')->getContent(),
            $this->browse('GET', route('super-admin.users.platform.show', $this->owner->id))->getContent(),
        ];

        foreach ($pages as $html) {
            foreach ([$stored->password, $stored->quick_pin_hash, 'remember-me-token-value', $admin->password, $admin->mfa_secret, $admin->mfa_recovery_codes] as $secret) {
                $this->assertStringNotContainsString((string) $secret, $html);
            }
        }
    }

    public function test_subscriptions_reflect_the_stored_records_and_invent_nothing(): void
    {
        $trial = Business::factory()->create(['name' => 'Trial Kitchen']);
        BusinessSubscription::forBusiness($trial)->forceFill([
            'status' => SubscriptionStatus::Trialing,
            'trial_starts_at' => now()->subDays(3),
            'trial_ends_at' => CarbonImmutable::parse('2027-01-15 12:00:00'),
        ])->save();

        $page = $this->browse('GET', '/super-admin/subscriptions')->assertOk();
        $page->assertSee('Trial Kitchen')->assertSee('Free trial')->assertSee('15 Jan 2027')->assertSee('Not priced')->assertSee('No billing is connected');
        foreach (['Revenue', 'MRR', 'ARR', 'Invoice', '₦'] as $invented) {
            $page->assertDontSee($invented);
        }

        $this->browse('GET', '/super-admin/subscriptions?status=trialing')->assertSee('Trial Kitchen')->assertSee('Showing 1–1 of 1 subscription');
        $this->browse('GET', '/super-admin/subscriptions?status=active&search=Trial')->assertSee('No subscriptions match these filters.');
        $this->browse('GET', '/super-admin/subscriptions?status=paid')->assertRedirect(route('super-admin.subscriptions.index'));
    }

    public function test_analytics_counts_match_the_records_for_the_chosen_dates(): void
    {
        Carbon::setTestNow('2026-12-15 12:00:00');
        $baseBusinesses = Business::query()->count();
        $baseUsers = User::query()->count();

        Carbon::setTestNow('2026-12-02 09:00:00');
        $early = Business::factory()->create();
        User::factory()->count(2)->forBusiness($early)->create();
        Carbon::setTestNow('2026-12-10 09:00:00');
        $late = Business::factory()->suspended()->create();
        User::factory()->forBusiness($late)->create();
        Carbon::setTestNow('2026-12-15 12:00:00');

        Sale::factory()->count(2)->create(['business_id' => $early->id, 'sale_date' => '2026-12-03', 'status' => SaleStatus::Completed]);
        Sale::factory()->create(['business_id' => $late->id, 'sale_date' => '2026-12-10', 'status' => SaleStatus::Completed]);
        Sale::factory()->create(['business_id' => $late->id, 'sale_date' => '2026-12-10', 'status' => SaleStatus::Voided]);

        $all = $this->browse('GET', '/super-admin/analytics?from=2026-12-01&to=2026-12-15')->assertOk();
        $this->assertSame([
            'Businesses now' => (string) ($baseBusinesses + 2),
            'Business users now' => (string) User::query()->count(),
            'New businesses' => '2',
            'New users' => (string) (User::query()->count() - $baseUsers),
            'Completed sales' => '3',
            'Trading businesses' => '2',
        ], $this->stats($all->getContent()));
        $all->assertSee('1 suspended');

        $narrow = $this->browse('GET', '/super-admin/analytics?from=2026-12-01&to=2026-12-05')->assertOk();
        $stats = $this->stats($narrow->getContent());
        $this->assertSame(['1', '2', '1'], [$stats['New businesses'], $stats['Completed sales'], $stats['Trading businesses']]);

        // A window with no records shows empty states, not zero-height charts.
        $this->browse('GET', '/super-admin/analytics?from=2026-06-01&to=2026-06-30')
            ->assertSee('No registrations in this period.')->assertSee('No sales in this period.');

        $this->browse('GET', '/super-admin/analytics?from=2025-01-01&to=2026-12-15')->assertRedirect(route('super-admin.analytics'));
        $this->browse('GET', '/super-admin/analytics?from=2026-12-10&to=2026-12-01')->assertRedirect(route('super-admin.analytics'));
        Carbon::setTestNow();
    }

    public function test_every_module_is_reachable_from_the_navigation(): void
    {
        $html = $this->browse('GET', '/super-admin/dashboard')->getContent();

        foreach (['businesses.index', 'users.index', 'subscriptions.index', 'analytics', 'security', 'settings'] as $route) {
            $this->assertStringContainsString('href="'.route('super-admin.'.$route).'"', $html);
            $this->browse('GET', route('super-admin.'.$route))->assertOk()->assertSee('aria-current="page"', false);
        }
    }

    public function test_every_module_requires_a_platform_session(): void
    {
        $this->jar = [];

        foreach (['/super-admin/businesses', '/super-admin/users', '/super-admin/users/platform-administrators', '/super-admin/subscriptions', '/super-admin/analytics', '/super-admin/settings'] as $uri) {
            $this->browse('GET', $uri)->assertRedirect(route('super-admin.login'));
        }
    }

    private function table(string $html): string
    {
        preg_match('#<table class="sa-table sa-table-stack">.*?</table>#s', $html, $match);

        return $match[0] ?? '';
    }

    /** @return array<string, string> */
    private function stats(string $html): array
    {
        preg_match_all('#<li class="sa-card"><span>([^<]+)</span><strong>([^<]+)</strong>#', $html, $matches, PREG_SET_ORDER);

        return collect($matches)->mapWithKeys(fn ($m) => [html_entity_decode($m[1]) => str_replace(',', '', $m[2])])->all();
    }
}
