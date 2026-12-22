<?php

namespace Tests\Feature\Auth;

use App\Http\Requests\Auth\RegisterBusinessRequest;
use App\Models\User;
use App\Support\AccountPhone;
use App\Support\CanonicalLoginIdentifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The owner's phone at signup: Nigerian numbers in every way people write them, numbers from other
 * countries through the country selector, and errors that describe what is actually wrong.
 */
class SignupPhoneTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: ?string, 2: string}> */
    public static function acceptedPhones(): array
    {
        return [
            'Nigerian international' => ['+2349036718022', null, '+2349036718022'],
            'Nigerian international, spaced' => ['+234 903 671 8022', 'NG', '+2349036718022'],
            'Nigerian local' => ['09036718022', 'NG', '+2349036718022'],
            'Nigerian local, spaced' => ['0903 671 8022', 'NG', '+2349036718022'],
            'Nigerian with a bracketed trunk zero' => ['+234 (0) 903 671 8022', 'NG', '+2349036718022'],
            'Nigerian with the 00 prefix' => ['00234 903 671 8022', 'NG', '+2349036718022'],
            // Phone autofill wraps numbers in invisible direction marks and non-breaking spaces.
            'Nigerian from autofill' => ["\u{202A}+234\u{00A0}903\u{00A0}671\u{00A0}8022\u{202C}", 'NG', '+2349036718022'],
            'typed + overrides the selected country' => ['+234 903 671 8022', 'GB', '+2349036718022'],
            'United Kingdom local' => ['07911 123456', 'GB', '+447911123456'],
            'United Kingdom international' => ['+44 7911 123456', 'NG', '+447911123456'],
            'United States' => ['(415) 555-2671', 'US', '+14155552671'],
            'Ghana' => ['024 123 4567', 'GH', '+233241234567'],
        ];
    }

    #[DataProvider('acceptedPhones')]
    public function test_a_valid_mobile_number_is_stored_in_e164(string $phone, ?string $country, string $stored): void
    {
        Notification::fake();

        $this->post(route('register.store'), $this->signup(array_filter(['phone' => $phone, 'phone_country' => $country])))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('verification.notice'));

        $this->assertSame($stored, User::query()->where('email', 'ada@obi-auto.test')->sole()->phone);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function refusedPhones(): array
    {
        return [
            'too short' => ['12345', 'NG'],
            'Nigerian prefix that is not mobile' => ['0602 555 0190', 'NG'],
            'Nigerian international, too short' => ['+234 903 671', 'NG'],
            'United Kingdom landline' => ['+44 20 7946 0958', 'NG'],
            'local number read as the wrong country' => ['07911 123456', 'US'],
            'letters' => ['call me', 'NG'],
        ];
    }

    #[DataProvider('refusedPhones')]
    public function test_an_unusable_number_is_reported_as_invalid_not_missing(string $phone, string $country): void
    {
        $this->post(route('register.store'), $this->signup(['phone' => $phone, 'phone_country' => $country]))
            ->assertSessionHasErrors(['phone' => RegisterBusinessRequest::INVALID_PHONE])
            ->assertSessionDoesntHaveErrors(['password', 'business_name', 'owner_name', 'email']);

        $this->assertSame(0, User::query()->count());
    }

    public function test_every_filled_field_reaches_validation_and_only_empty_ones_are_required(): void
    {
        $this->post(route('register.store'), $this->signup(['phone' => '', 'business_name' => '   ']))
            ->assertSessionHasErrors(['phone' => 'Enter your mobile number.', 'business_name' => 'Enter your business name.'])
            ->assertSessionDoesntHaveErrors(['password', 'owner_name', 'email']);

        $this->post(route('register.store'), array_fill_keys(['owner_name', 'email', 'phone', 'password', 'password_confirmation', 'business_name'], ''))
            ->assertSessionHasErrors(['owner_name', 'email', 'phone', 'password', 'business_name']);
    }

    public function test_the_country_must_be_a_known_region_and_a_string(): void
    {
        $this->post(route('register.store'), $this->signup(['phone_country' => 'XX']))
            ->assertSessionHasErrors(['phone_country' => 'Choose the country your number is from.']);

        $this->post(route('register.store'), $this->signup(['phone_country' => ['NG']]))
            ->assertSessionHasErrors('phone_country');

        $this->assertSame(0, User::query()->count());
    }

    public function test_the_same_number_written_two_ways_is_one_identity(): void
    {
        Notification::fake();
        $this->post(route('register.store'), $this->signup(['phone' => '+44 7911 123456']))->assertRedirect(route('verification.notice'));
        auth()->logout();

        $this->post(route('register.store'), $this->signup(['email' => 'second@obi-auto.test', 'phone' => '07911 123456', 'phone_country' => 'GB']))
            ->assertSessionHasErrors('phone');

        $this->assertSame(1, User::query()->count());
    }

    public function test_the_signup_page_offers_countries_with_nigeria_preselected(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('name="phone_country"', false)
            ->assertSee('<option value="NG" data-dial="+234" selected>Nigeria (+234)</option>', false)
            ->assertSee('<option value="GB" data-dial="+44" >United Kingdom (+44)</option>', false)
            ->assertSee('NG +234');
    }

    public function test_an_owner_with_an_international_number_can_sign_in_with_it(): void
    {
        User::factory()->create(['email' => 'abroad@example.com', 'phone' => '+447911123456', 'password' => 'Secret123']);

        $this->assertSame('+447911123456', CanonicalLoginIdentifier::from('+44 7911 123456')?->value);

        $this->post('/login', ['identifier' => '+44 7911 123456', 'password' => 'Secret123'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_nigerian_identifiers_keep_their_existing_canonical_form(): void
    {
        foreach (['0803 555 0101', '+234 803 555 0101', '2348035550101', '(0803) 555-0101'] as $input) {
            $this->assertSame('+2348035550101', AccountPhone::normalize($input), $input);
            $this->assertSame(CanonicalLoginIdentifier::normalizeNigerianPhone($input), AccountPhone::normalize($input), $input);
        }
    }

    public function test_staff_and_command_line_phones_stay_nigerian(): void
    {
        $this->assertSame('+2348035550101', User::normalizePhone('0803 555 0101'));
        $this->assertNull(User::normalizePhone('+44 7911 123456'));
    }

    /** @param array<string, mixed> $overrides */
    private function signup(array $overrides = []): array
    {
        return array_merge([
            'owner_name' => 'Ada Obi', 'email' => 'ada@obi-auto.test', 'phone' => '0803 555 0101',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'business_name' => 'Obi Auto Parts',
        ], $overrides);
    }
}
