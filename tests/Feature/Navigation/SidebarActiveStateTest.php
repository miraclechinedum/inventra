<?php

namespace Tests\Feature\Navigation;

use App\Enums\UserRole;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The sidebar highlights exactly the item for the current route, and an icon's colour comes from
 * that state rather than from the colour its image file was exported with. Several items share an
 * icon, so a colour baked into the image would highlight all of them at once.
 */
class SidebarActiveStateTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function pages(): array
    {
        return [
            'dashboard' => ['dashboard', 'Dashboard'],
            'reports' => ['reports.index', 'Reports'],
            'audit trail' => ['audit.index', 'Audit Trail'],
            'subscription' => ['subscription.show', 'Subscription'],
        ];
    }

    #[DataProvider('pages')]
    public function test_only_the_current_route_is_highlighted(string $route, string $label): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $html = $this->actingAs($admin)->get(route($route))->assertOk()->getContent();
        $nav = new DOMXPath($this->document($html));

        $active = $nav->query('//nav[@aria-label="Primary navigation"]//a[contains(concat(" ", normalize-space(@class), " "), " is-active ")]');
        $this->assertSame(1, $active->length, "Exactly one sidebar item should be active on {$route}.");
        $this->assertSame($label, trim($active->item(0)->textContent));
        $this->assertSame('page', $active->item(0)->getAttribute('aria-current'));

        // Every item shares the inventra-nav-icon element, so colour is decided by CSS state.
        $items = $nav->query('//nav[@aria-label="Primary navigation"]//a[contains(@class, "inventra-nav-item")]');
        $icons = $nav->query('//nav[@aria-label="Primary navigation"]//a[contains(@class, "inventra-nav-item")]/span[contains(@class, "inventra-nav-icon")]');
        $this->assertGreaterThan(1, $items->length);
        $this->assertSame($items->length, $icons->length);
        $this->assertSame(0, $nav->query('//nav[@aria-label="Primary navigation"]//img')->length);
        $this->assertSame(0, $nav->query('//nav[@aria-label="Primary navigation"]//*[@style]')->length);
    }

    public function test_icon_colour_follows_the_active_state_in_css(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression('/\.inventra-nav-icon \{[^}]*background-color:var\(--inventra-secondary\)/', $css);
        // The active icon takes the active label's themed brand colour, in light and dark alike.
        $this->assertMatchesRegularExpression('/\.inventra-nav-item\.is-active \{[^}]*color:var\(--brand-ink\)/', $css);
        $this->assertMatchesRegularExpression('/\.inventra-nav-item\.is-active \.inventra-nav-icon \{[^}]*background-color:var\(--brand-ink\)/', $css);
        $this->assertDoesNotMatchRegularExpression('/\.inventra-nav-item:(hover|focus)[^{]*\.inventra-nav-icon/', $css);
    }

    private function document(string $html): DOMDocument
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();

        return $document;
    }
}
