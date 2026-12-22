<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;

/**
 * The phone number an owner signs up with, and so a login identifier: unique platform-wide and
 * stored in E.164. Sign-in and the account's own profile accept the same numbers; staff management
 * and the create-admin command still take Nigerian numbers only.
 *
 * Nigerian numbers keep the exact canonical form every existing account already holds, through the
 * same normaliser customers and suppliers use, so no stored identifier changes meaning. Numbers from
 * any other country are validated against the phone-number metadata and must be mobile numbers.
 *
 * Customer, supplier and WhatsApp numbers are deliberately not account phones and stay Nigerian.
 */
final class AccountPhone
{
    public const DEFAULT_REGION = 'NG';

    /** For the profile form, which has no country choice: anything but Nigerian needs its `+`. */
    public const INVALID_MESSAGE = 'Enter a valid mobile number. Start numbers from outside Nigeria with + and the country code.';

    private const NIGERIA_CALLING_CODE = '234';

    /** @var array<string, array{name: string, dial: string}>|null */
    private static ?array $regions = null;

    public static function normalize(string $phone, ?string $region = null): ?string
    {
        $region = self::isSupportedRegion($region) ? $region : self::DEFAULT_REGION;
        $phone = self::stripFormatting($phone);

        if ($phone === '' || ! preg_match('/^\+?[0-9 ().\-\/]+$/', $phone)) {
            return null;
        }

        // `+234 (0) 803…` writes the national trunk zero in brackets; it is not part of the number.
        $digits = (string) preg_replace('/\D/', '', str_replace('(0)', '', $phone));
        $international = str_starts_with($phone, '+');

        // `00` is the international call prefix Nigerian and most other dialling plans use.
        if (! $international && str_starts_with($digits, '00')) {
            $international = true;
            $digits = substr($digits, 2);
        }

        $nigerian = $international
            ? str_starts_with($digits, self::NIGERIA_CALLING_CODE)
            : $region === self::DEFAULT_REGION;

        if ($nigerian) {
            return CanonicalLoginIdentifier::normalizeNigerianPhone(($international ? '+' : '').$digits);
        }

        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse(($international ? '+' : '').$digits, $international ? null : $region);
        } catch (NumberParseException) {
            return null;
        }

        if (! $util->isValidNumber($number) || ! in_array($util->getNumberType($number), [PhoneNumberType::MOBILE, PhoneNumberType::FIXED_LINE_OR_MOBILE], true)) {
            return null;
        }

        return $util->format($number, PhoneNumberFormat::E164);
    }

    /**
     * Every region a number can be entered for, ordered by display name.
     *
     * @return array<string, array{name: string, dial: string}>
     */
    public static function regions(): array
    {
        if (self::$regions !== null) {
            return self::$regions;
        }

        $util = PhoneNumberUtil::getInstance();
        $names = trans('countries');
        $regions = [];

        foreach ($util->getSupportedRegions() as $code) {
            $regions[$code] = [
                'name' => is_array($names) && is_string($names[$code] ?? null) ? $names[$code] : $code,
                'dial' => '+'.$util->getCountryCodeForRegion($code),
            ];
        }

        uasort($regions, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return self::$regions = $regions;
    }

    public static function isSupportedRegion(mixed $region): bool
    {
        return is_string($region) && array_key_exists($region, self::regions());
    }

    /**
     * Autofill and copy-paste carry invisible direction marks and non-breaking or narrow spaces
     * that a person cannot see and should never be refused for.
     */
    private static function stripFormatting(string $phone): string
    {
        if (! mb_check_encoding($phone, 'UTF-8')) {
            return '';
        }

        return trim((string) preg_replace(['/\p{Cf}+/u', '/\p{Z}+/u'], ['', ' '], $phone));
    }
}
