<?php

namespace App\Platform;

use App\Models\PlatformSetting;

/**
 * Platform settings the Super Admin portal can change, with their defaults.
 *
 * The keys are a closed list: anything not named here is neither read nor written. A setting with no
 * stored row reads as its default, so a fresh installation behaves exactly as before the portal
 * existed: registration open and no support contact shown.
 */
class PlatformSettings
{
    public const REGISTRATION_OPEN = 'registration_open';

    public const SUPPORT_EMAIL = 'support_email';

    public const SUPPORT_PHONE = 'support_phone';

    public const DEFAULTS = [
        self::REGISTRATION_OPEN => true,
        self::SUPPORT_EMAIL => null,
        self::SUPPORT_PHONE => null,
    ];

    public function registrationOpen(): bool
    {
        return (bool) $this->value(self::REGISTRATION_OPEN);
    }

    public function supportEmail(): ?string
    {
        $value = $this->value(self::SUPPORT_EMAIL);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function supportPhone(): ?string
    {
        $value = $this->value(self::SUPPORT_PHONE);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @return array<string, mixed> every setting, stored or default */
    public function all(): array
    {
        $stored = PlatformSetting::query()->whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key');

        return array_map(
            fn (string $key): mixed => $stored->has($key) ? $stored[$key] : self::DEFAULTS[$key],
            array_combine(array_keys(self::DEFAULTS), array_keys(self::DEFAULTS)),
        );
    }

    public function lastChange(): ?PlatformSetting
    {
        return PlatformSetting::query()->whereNotNull('updated_by')->latest('updated_at')->latest('id')->first();
    }

    private function value(string $key): mixed
    {
        $setting = PlatformSetting::query()->where('key', $key)->first(['value']);

        return $setting === null ? self::DEFAULTS[$key] : $setting->value;
    }
}
