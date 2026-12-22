<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Platform\PlatformAuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\SuperAdmin\Concerns\UsesThePortal;
use Tests\TestCase;

class PlatformOverviewTest extends TestCase
{
    use RefreshDatabase;
    use UsesThePortal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsOwner();
    }

    public function test_the_cards_show_live_counts_and_link_to_their_pages(): void
    {
        $baseBusinesses = Business::query()->count();
        $baseActive = Business::query()->where('status', 'active')->count();
        $baseUsers = User::query()->count();
        Business::factory()->count(3)->create();
        Business::factory()->suspended()->count(2)->create();
        User::factory()->count(4)->create();
        PlatformAdmin::factory()->inactive()->create();

        $html = $this->browse('GET', '/super-admin/dashboard')->assertOk()->getContent();
        $cards = $this->cards($html);

        $this->assertSame([
            'Total businesses' => [(string) ($baseBusinesses + 5), route('super-admin.businesses.index')],
            'Active businesses' => [(string) ($baseActive + 3), route('super-admin.businesses.index', ['status' => 'active'])],
            'Suspended businesses' => ['2', route('super-admin.businesses.index', ['status' => 'suspended'])],
            'Total users' => [(string) ($baseUsers + 4), route('super-admin.users.index')],
            'Platform administrators' => ['1', route('super-admin.users.platform', ['status' => 'active'])],
        ], $cards);

        $this->assertStringNotContainsString('Recent business registrations', $html);
        $this->assertStringNotContainsString('Coming soon', $html);
        $this->assertStringNotContainsString('>Soon<', $html);
    }

    public function test_each_card_destination_applies_its_filter(): void
    {
        $active = Business::factory()->create(['name' => 'Alpha Active Stores']);
        $suspended = Business::factory()->suspended()->create(['name' => 'Zeta Suspended Traders']);
        $inactiveAdmin = PlatformAdmin::factory()->inactive()->create(['name' => 'Retired Operator']);

        $this->browse('GET', route('super-admin.businesses.index', ['status' => 'active']))
            ->assertOk()->assertSee($active->name)->assertDontSee($suspended->name);
        $this->browse('GET', route('super-admin.businesses.index', ['status' => 'suspended']))
            ->assertOk()->assertSee($suspended->name)->assertDontSee($active->name);
        $this->browse('GET', route('super-admin.users.platform', ['status' => 'active']))
            ->assertOk()->assertSee($this->owner->email)->assertDontSee($inactiveAdmin->name)->assertSee('Platform administrators');
    }

    public function test_the_activity_table_pages_ten_at_a_time_newest_first_with_sequential_numbers(): void
    {
        $this->seedActivity(23);
        $total = PlatformAuditLog::query()->count();

        $first = $this->browse('GET', '/super-admin/dashboard')->assertOk();
        $rows = $this->rows($first->getContent());
        $this->assertCount(10, $rows);
        $this->assertSame(range(1, 10), array_map(fn ($row) => (int) $row[0], $rows));
        $first->assertSee("Showing 1–10 of {$total} activities");

        // Newest first: the entries just created by signing in come before the seeded history.
        $dates = array_column($rows, 1);
        $sorted = $dates;
        usort($sorted, fn ($a, $b) => strtotime($b) <=> strtotime($a));
        $this->assertSame($sorted, $dates);

        $third = $this->browse('GET', '/super-admin/dashboard?page=3')->assertOk();
        $rows = $this->rows($third->getContent());
        $this->assertSame((int) $rows[0][0], 21);
        $third->assertSee('Showing 21–'.min(30, $total)." of {$total} activities");
        $third->assertSee('aria-current="page">3<', false);
    }

    public function test_filters_search_and_sorting_work_together_with_pagination(): void
    {
        $other = PlatformAdmin::factory()->create(['name' => 'Bola Second', 'email' => 'bola@getinventra.app']);
        Carbon::setTestNow('2026-11-10 10:00:00');
        foreach (range(1, 12) as $i) {
            $this->entry('business.suspended', $other, "Target {$i}", '10.0.0.'.$i);
        }
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->entry('settings.updated', $this->owner, null, '10.9.9.9');
        Carbon::setTestNow();

        // Type + administrator + date range: 12 matches, paged 10 + 2, and the page link keeps the filters.
        $query = '/super-admin/dashboard?type=business.suspended&admin='.$other->id.'&from=2026-11-01&to=2026-11-30';
        $page = $this->browse('GET', $query)->assertOk();
        $page->assertSee('Showing 1–10 of 12 activities');
        $this->assertStringContainsString('type=business.suspended', $this->nextLink($page->getContent()));
        $this->assertStringContainsString('admin='.$other->id, $this->nextLink($page->getContent()));
        $this->browse('GET', $query.'&page=2')->assertSee('Showing 11–12 of 12 activities');

        // Dates exclude the December entry; search matches labels, targets and IP addresses.
        $this->browse('GET', '/super-admin/dashboard?from=2026-12-01&to=2026-12-01')->assertSee('Showing 1–1 of 1 activity')->assertSee('Platform settings changed');
        $this->browse('GET', '/super-admin/dashboard?search=Target+7')->assertSee('Showing 1–1 of 1 activity');
        $this->browse('GET', '/super-admin/dashboard?search=10.9.9.9')->assertSee('Platform settings changed');
        $this->browse('GET', '/super-admin/dashboard?search=suspended')->assertSee('of 12 activities');

        // Sorting by administrator ascending puts "Ada Owner" before "Bola Second".
        $rows = $this->rows($this->browse('GET', '/super-admin/dashboard?sort=administrator&direction=asc')->getContent());
        $this->assertStringStartsWith('Ada Owner', $rows[0][2]);
        // Activity sorts by the label shown, alphabetically.
        $rows = $this->rows($this->browse('GET', '/super-admin/dashboard?sort=activity&direction=asc')->getContent());
        $this->assertSame('Business suspended', $rows[0][3]);
        $rows = $this->rows($this->browse('GET', '/super-admin/dashboard?sort=activity&direction=desc')->getContent());
        $this->assertSame('Signed in', $rows[0][3]);
    }

    public function test_an_empty_result_says_so(): void
    {
        $this->browse('GET', '/super-admin/dashboard?search=nothing-matches-this')
            ->assertOk()->assertSee('No activity matches these filters.')->assertSee('No activities');
    }

    public function test_invalid_filters_are_rejected_not_coerced(): void
    {
        foreach ([
            '?sort=password', '?direction=sideways', '?type=not.an.action', '?from=2026-13-40',
            '?from=2026-12-10&to=2026-12-01', '?search[]=x', '?admin=abc',
        ] as $query) {
            $response = $this->browse('GET', '/super-admin/dashboard'.$query);
            $response->assertRedirect(route('super-admin.dashboard'));
        }
    }

    public function test_the_table_shows_no_metadata_or_redacted_values(): void
    {
        app(PlatformAuditLogger::class)->record('business.suspended', $this->owner, metadata: [
            'reason' => 'card 4111111111111111 password=hunter2',
            'token' => 'fixture-opaque-token-not-a-credential-0000000000',
        ], before: ['password' => 'Secret-Value-1'], after: ['mfa_secret' => 'JBSWY3DPEHPK3PXP']);

        $html = $this->browse('GET', '/super-admin/dashboard')->assertOk()->getContent();

        foreach (['hunter2', '4111111111111111', 'fixture-opaque-token', 'Secret-Value-1', 'JBSWY3DPEHPK3PXP', '[redacted]'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    public function test_the_overview_requires_a_platform_session(): void
    {
        $this->jarReset();
        $this->browse('GET', '/super-admin/dashboard')->assertRedirect(route('super-admin.login'));
    }

    private function seedActivity(int $count): void
    {
        foreach (range(1, $count) as $i) {
            Carbon::setTestNow(now()->subMinutes($count - $i + 60));
            $this->entry('settings.updated', $this->owner, null, '192.0.2.'.$i);
        }
        Carbon::setTestNow();
    }

    private function entry(string $action, PlatformAdmin $actor, ?string $target, string $ip): void
    {
        (new PlatformAuditLog)->forceFill([
            'platform_admin_id' => $actor->id,
            'actor_name' => $actor->name,
            'actor_email' => $actor->email,
            'action' => $action,
            'target_type' => $target ? 'Business' : null,
            'target_id' => $target ? 999 : null,
            'target_label' => $target,
            'ip_address' => $ip,
            'created_at' => now(),
        ])->save();
    }

    /** @return array<string, array{0: string, 1: string}> card label => [value, href] */
    private function cards(string $html): array
    {
        preg_match_all('#<a href="([^"]+)" class="sa-card sa-metric sa-metric-link">\s*<span class="sa-metric-label">([^<]+)</span>\s*<strong class="sa-metric-value">([^<]+)</strong>#', $html, $matches, PREG_SET_ORDER);

        $cards = [];
        foreach ($matches as [, $href, $label, $value]) {
            $cards[html_entity_decode($label)] = [str_replace(',', '', $value), html_entity_decode($href)];
        }

        return $cards;
    }

    /** @return array<int, array<int, string>> the activity table's cell text, row by row */
    private function rows(string $html): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $rows = [];

        foreach ((new \DOMXPath($dom))->query('//table[contains(@class, "sa-table-stack")]/tbody/tr') as $tr) {
            $rows[] = array_map(fn ($td) => trim(preg_replace('/\s+/', ' ', $td->textContent)), iterator_to_array($tr->getElementsByTagName('td')));
        }

        return $rows;
    }

    private function nextLink(string $html): string
    {
        preg_match('#<a class="sa-page" href="([^"]+)" rel="next">#', $html, $match);

        return html_entity_decode($match[1] ?? '');
    }

    private function jarReset(): void
    {
        $this->jar = [];
    }
}
