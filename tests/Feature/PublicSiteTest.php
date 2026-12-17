<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The public company and legal pages, and the footer that links them.
 *
 * Business verification depends on these being reachable by anyone, signed in or not, and on every
 * page naming the operating company with its registered contact details.
 */
class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(
            'inventra_test',
            DB::connection()->getDatabaseName(),
            'Refusing to run: these tests write, and this is not the test database.'
        );
    }

    public static function publicPages(): array
    {
        return [
            'home' => ['home', 'Inventra — Run your business with clarity'],
            'about' => ['about', 'About us · Inventra'],
            'privacy' => ['privacy', 'Privacy Policy · Inventra'],
            'terms' => ['terms', 'Terms of Service · Inventra'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_guests_can_open_every_public_page_with_operator_details(string $route, string $title): void
    {
        $this->get(route($route))
            ->assertOk()
            ->assertSee("<title>{$title}", false)
            ->assertSee('<meta name="description"', false)
            ->assertSee('Inventra is a product owned and operated by')
            ->assertSee('DANCHO RESOURCE LTD')
            ->assertSee('No. 20, Safety Covenant Estate')
            ->assertSee('Festac, Amuwo-Odofin')
            ->assertSee('Lagos State 102102')
            ->assertSee('href="mailto:info@getinventra.app"', false)
            ->assertSee('href="tel:+2348131695846"', false)
            ->assertSee('href="'.route('privacy').'"', false)
            ->assertSee('href="'.route('terms').'"', false)
            ->assertSee('href="'.route('about').'"', false);
    }

    #[DataProvider('publicPages')]
    public function test_signed_in_users_can_open_every_public_page(string $route, string $title): void
    {
        $user = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($user)->get(route($route))
            ->assertOk()
            ->assertSee("<title>{$title}", false)
            ->assertSee('DANCHO RESOURCE LTD');
    }

    public function test_public_pages_use_stable_paths(): void
    {
        $this->assertSame(url('/about'), route('about'));
        $this->assertSame(url('/privacy'), route('privacy'));
        $this->assertSame(url('/terms'), route('terms'));
    }

    public function test_common_alternative_paths_redirect_permanently(): void
    {
        $this->get('/about-us')->assertStatus(301)->assertRedirect('/about');
        $this->get('/privacy-policy')->assertStatus(301)->assertRedirect('/privacy');
        $this->get('/terms-of-service')->assertStatus(301)->assertRedirect('/terms');
    }

    public function test_legal_pages_cover_the_required_topics(): void
    {
        $privacy = $this->get(route('privacy'))->assertOk();
        foreach (['Information we collect', 'How we use information', 'Who we share information with', 'How long we keep information', 'How we protect information', 'Your rights', 'Nigeria Data Protection Act 2023', 'Nigeria Data Protection Commission', 'Last updated'] as $topic) {
            $privacy->assertSee($topic);
        }

        $terms = $this->get(route('terms'))->assertOk();
        foreach (['Accounts and responsibilities', 'Plans, trials and payment', 'Acceptable use', 'Intellectual property', 'Service availability', 'Suspension and termination', 'Limitation of liability', 'Governing law and disputes', 'Last updated'] as $topic) {
            $terms->assertSee($topic);
        }
    }

    public function test_homepage_introduces_the_operating_company(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('id="about"', false)
            ->assertSee('developed, owned and operated by DANCHO RESOURCE LTD');
    }

    public function test_registration_links_to_the_terms_and_privacy_policy(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('href="'.route('terms').'"', false)
            ->assertSee('href="'.route('privacy').'"', false);
    }
}
