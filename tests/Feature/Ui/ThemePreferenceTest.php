<?php

namespace Tests\Feature\Ui;

use App\Enums\ThemePreference;
use App\Enums\UserRole;
use App\Models\Sale;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The colour theme is a browser-level display preference: a plain cookie the theme picker writes and
 * every page shell reads while rendering <html data-theme>, so a saved choice is painted from the first
 * frame. Only allowlisted values are ever rendered.
 */
class ThemePreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_are_light_until_a_theme_is_chosen(): void
    {
        $this->assertSame('light', $this->themeOf($this->get(route('login'))->getContent()));

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->assertSame('light', $this->themeOf($this->actingAs($admin)->get(route('dashboard'))->getContent()));
    }

    /** @return array<string, array{string}> */
    public static function choices(): array
    {
        return ['dark' => ['dark'], 'system' => ['system'], 'light' => ['light']];
    }

    #[DataProvider('choices')]
    public function test_a_saved_choice_reaches_every_page_shell(string $choice): void
    {
        $this->assertSame($choice, $this->themeOf($this->withTheme($choice)->get(route('login'))->getContent()));
        $this->assertSame($choice, $this->themeOf($this->withTheme($choice)->get(route('password.request'))->getContent()));
        $this->assertSame($choice, $this->themeOf($this->withTheme($choice)->get('/no-such-page')->assertNotFound()->getContent()));

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin);
        $this->assertSame($choice, $this->themeOf($this->withTheme($choice)->get(route('dashboard'))->getContent()));
        $this->assertSame($choice, $this->themeOf($this->withTheme($choice)->get(route('reports.index'))->getContent()));
        $this->assertSame($choice, $this->themeOf($this->withTheme($choice)->get('/no-such-page')->assertNotFound()->getContent()));
    }

    /** @return array<string, array{string}> */
    public static function untrustedValues(): array
    {
        return [
            'markup' => ['"><script>alert(1)</script>'],
            'wrong case' => ['DARK'],
            'unknown theme' => ['sepia'],
            'empty' => [''],
        ];
    }

    #[DataProvider('untrustedValues')]
    public function test_values_outside_the_allowlist_fall_back_to_light(string $value): void
    {
        $html = $this->withTheme($value)->get(route('login'))->assertOk()->getContent();

        $this->assertSame('light', $this->themeOf($html));
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_an_array_shaped_cookie_is_not_read_as_a_theme(): void
    {
        $request = Request::create('/', cookies: [ThemePreference::COOKIE => ['dark']]);

        $this->assertSame(ThemePreference::Light, ThemePreference::fromRequest($request));
    }

    public function test_the_cookie_is_readable_without_framework_encryption(): void
    {
        // The picker writes the cookie in the browser, so the framework must not expect to decrypt it.
        $this->assertTrue($this->app->make(EncryptCookies::class)->isDisabled(ThemePreference::COOKIE));
    }

    public function test_the_profile_offers_light_dark_and_system_with_the_saved_choice_selected(): void
    {
        $user = User::factory()->create(['role' => UserRole::SalesRep]);

        $html = $this->actingAs($user)->withTheme('dark')->get(route('profile.edit'))->assertOk()->getContent();
        $xpath = new DOMXPath($this->document($html));

        $this->assertSame('Appearance', trim($xpath->query('//fieldset[contains(@class, "pf-theme")]/legend')->item(0)?->textContent ?? ''));
        $radios = $xpath->query('//input[@type="radio"][@name="theme"][@data-theme-choice]');
        $this->assertSame(['light', 'dark', 'system'], array_map(fn ($radio) => $radio->getAttribute('value'), iterator_to_array($radios)));
        $checked = $xpath->query('//input[@data-theme-choice][@checked]');
        $this->assertSame(1, $checked->length);
        $this->assertSame('dark', $checked->item(0)->getAttribute('value'));

        foreach (['Light', 'Dark', 'System'] as $label) {
            $this->assertSame(1, $xpath->query('//label[contains(@class, "pf-theme-option")][.//strong[normalize-space()="'.$label.'"]]')->length);
        }
    }

    public function test_receipts_stay_light_paper_inside_a_dark_page(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $sale = Sale::factory()->create(['sold_by' => $admin->id]);

        $html = $this->actingAs($admin)->withTheme('dark')->get(route('sales.receipt', $sale))->assertOk()->getContent();

        $this->assertSame('dark', $this->themeOf($html));
        $xpath = new DOMXPath($this->document($html));
        $this->assertSame(1, $xpath->query('//body//*[@data-theme="light"][.//*[contains(normalize-space(), "Sale Receipt")]]')->length);
    }

    public function test_the_picker_script_and_stylesheet_agree_with_the_server(): void
    {
        $script = file_get_contents(resource_path('js/app.js'));
        $css = file_get_contents(resource_path('css/theme.css'));

        // The picker writes the cookie the server reads, with only the values the server accepts.
        $this->assertStringContainsString('inventra_theme=${choice.value}', $script);
        $this->assertSame('inventra_theme', ThemePreference::COOKIE);
        $this->assertStringContainsString("const THEME_CHOICES = ['light', 'dark', 'system'];", $script);

        // "system" follows the device through CSS alone, and printing is always light.
        $this->assertMatchesRegularExpression("/@media \\(prefers-color-scheme: dark\\) \\{\\s*\\[data-theme='system'\\] \\{[^}]*--when-dark: initial;/", $css);
        $this->assertMatchesRegularExpression('/@media print \\{\\s*:root,\\s*\\[data-theme\\] \\{[^}]*--when-light: initial;/', $css);
    }

    private function withTheme(string $value): static
    {
        return $this->withUnencryptedCookie(ThemePreference::COOKIE, $value);
    }

    private function themeOf(string $html): ?string
    {
        $html = $this->document($html)->documentElement;

        return $html?->hasAttribute('data-theme') ? $html->getAttribute('data-theme') : null;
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
