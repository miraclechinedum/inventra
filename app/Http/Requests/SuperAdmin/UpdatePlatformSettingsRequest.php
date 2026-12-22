<?php

namespace App\Http\Requests\SuperAdmin;

use App\Platform\PlatformSettings;
use App\Support\AccountPhone;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Platform settings. Opening or closing public registration is the sensitive change here: it needs
 * an explicit confirmation and a reason, checked on the server against the stored value.
 */
class UpdatePlatformSettingsRequest extends PlatformRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('support_email'))) {
            $this->merge(['support_email' => mb_strtolower(trim($this->input('support_email')))]);
        }

        if (is_string($this->input('support_phone'))) {
            $this->merge(['support_phone' => trim($this->input('support_phone'))]);
        }
    }

    public function rules(): array
    {
        return [
            'registration' => ['required', 'string', Rule::in(['open', 'closed'])],
            'support_email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:24'],
            'reason' => ['nullable', 'string', 'max:255'],
            'confirm' => ['nullable', 'string', Rule::in(['1'])],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $phone = $this->input('support_phone');

                if (is_string($phone) && $phone !== '' && AccountPhone::normalize($phone) === null) {
                    $validator->errors()->add('support_phone', AccountPhone::INVALID_MESSAGE);
                }

                if ($validator->errors()->has('registration') || ! $this->registrationChanges()) {
                    return;
                }

                if (mb_strlen(trim((string) $this->input('reason'))) < 5) {
                    $validator->errors()->add('reason', 'Give a reason for opening or closing registration.');
                }

                if ($this->input('confirm') !== '1') {
                    $validator->errors()->add('confirm', 'Confirm the change to public registration.');
                }
            },
        ];
    }

    private function registrationChanges(): bool
    {
        return ($this->input('registration') === 'open') !== app(PlatformSettings::class)->registrationOpen();
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $email = (string) $this->validated('support_email');
        $phone = (string) $this->validated('support_phone');

        return [
            PlatformSettings::REGISTRATION_OPEN => $this->validated('registration') === 'open',
            PlatformSettings::SUPPORT_EMAIL => $email === '' ? null : $email,
            PlatformSettings::SUPPORT_PHONE => $phone === '' ? null : AccountPhone::normalize($phone),
        ];
    }

    public function reason(): ?string
    {
        $reason = trim((string) $this->validated('reason'));

        return $reason === '' ? null : $reason;
    }
}
