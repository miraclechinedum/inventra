<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\AccountPhone;
use App\Support\UnavailableIdentifier;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Public signup: who the owner is and what their Business is called — nothing more.
 *
 * Email and phone are login identifiers, unique across every Business, and are canonicalised
 * before they are checked; the phone is stored in E.164 for whichever country it belongs to. An
 * unavailable one is refused with the same wording staff forms use, which never says an account
 * exists. Role, status, Business and every other server-assigned field
 * are refused outright rather than ignored.
 */
class RegisterBusinessRequest extends FormRequest
{
    public const INVALID_PHONE = 'Enter a valid mobile number for the country you chose.';

    private bool $phoneWasInvalid = false;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['owner_name', 'business_name'] as $field) {
            if (is_string($this->input($field))) {
                $normalized[$field] = trim($this->input($field));
            }
        }

        if (is_string($this->input('email'))) {
            $normalized['email'] = Str::lower(trim($this->input('email')));
        }

        // The country only decides how a number without a `+` prefix is read; an unknown one falls
        // back to Nigeria for normalising and is refused by its own rule.
        if (is_string($this->input('phone'))) {
            $phone = trim($this->input('phone'));
            $country = $this->input('phone_country');
            $canonical = $phone === '' ? null : AccountPhone::normalize($phone, is_string($country) ? $country : null);
            $this->phoneWasInvalid = $phone !== '' && $canonical === null;
            // An unusable number stays as typed so it is reported as invalid, never as missing.
            $normalized['phone'] = $canonical ?? $phone;
        }

        $this->merge($normalized);
    }

    public function rules(): array
    {
        return [
            'owner_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'phone_country' => ['nullable', 'string', Rule::in(array_keys(AccountPhone::regions()))],
            'phone' => ['bail', 'required', 'string', $this->rejectUnusablePhone(...), 'max:17', Rule::unique(User::class, 'phone')],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->mixedCase()->numbers()],
            'business_name' => ['required', 'string', 'max:150'],
            // Assigned by the server alone.
            'business_id' => ['prohibited'],
            'role' => ['prohibited'],
            'status' => ['prohibited'],
            'plan' => ['prohibited'],
            'plan_id' => ['prohibited'],
            'subscription_status' => ['prohibited'],
            'trial_ends_at' => ['prohibited'],
            'business_status' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'owner_name.required' => 'Enter your full name.',
            'business_name.required' => 'Enter your business name.',
            'phone.required' => 'Enter your mobile number.',
            'phone_country.in' => 'Choose the country your number is from.',
            'email.unique' => UnavailableIdentifier::EMAIL,
            'phone.unique' => UnavailableIdentifier::PHONE,
        ];
    }

    private function rejectUnusablePhone(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->phoneWasInvalid) {
            $fail(self::INVALID_PHONE);
        }
    }

    /** @return array{business_name: string, owner_name: string, email: string, phone: string|null, password: string} */
    public function provisioning(): array
    {
        $validated = $this->validated();

        return [
            'business_name' => $validated['business_name'],
            'owner_name' => $validated['owner_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'password' => $validated['password'],
        ];
    }
}
