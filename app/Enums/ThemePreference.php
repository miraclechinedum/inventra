<?php

namespace App\Enums;

use Illuminate\Http\Request;

/**
 * The colour theme a visitor chose for this browser.
 *
 * Stored in a plain first-party cookie written by the theme picker, so the choice survives sign-out
 * and applies to the sign-in pages too, needs no request to save, and is readable while the page
 * shell renders — the first paint is already in the right theme. It is a display preference only:
 * the value is matched against this allowlist and never written anywhere else.
 */
enum ThemePreference: string
{
    case Light = 'light';
    case Dark = 'dark';
    case System = 'system';

    public const COOKIE = 'inventra_theme';

    public static function fromRequest(Request $request): self
    {
        $value = $request->cookie(self::COOKIE);

        return is_string($value) ? (self::tryFrom($value) ?? self::Light) : self::Light;
    }

    public function label(): string
    {
        return match ($this) {
            self::Light => 'Light',
            self::Dark => 'Dark',
            self::System => 'System',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Light => 'Bright surfaces',
            self::Dark => 'Easy on the eyes',
            self::System => 'Match this device',
        };
    }
}
