<?php

namespace App\Platform;

use App\Models\PlatformAdmin;
use App\Models\PlatformAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * The only writer of the platform audit trail.
 *
 * A password, MFA secret, recovery code, token or hash must never reach a row, whoever passes it in
 * and under whatever name. Two layers make sure of that:
 *
 *  - metadata is an explicit allowlist: keys not listed in METADATA_KEYS are dropped;
 *  - before/after values, and the allowed metadata, are redacted recursively, by field name (in any
 *    case style, including compound names such as `userPassword` or `X-Api-Key`) and by value
 *    (hash, token, TOTP secret and recovery-code shapes, wherever they appear in a string).
 *
 * Redaction fails closed: a field that merely looks sensitive is replaced, never guessed at. A
 * failure to write is never swallowed.
 */
class PlatformAuditLogger
{
    public const REDACTED = '[redacted]';

    public const TRUNCATED = '[truncated]';

    /** Metadata keys any platform event may record. Values are still redacted by shape. */
    public const METADATA_KEYS = ['reason', 'method', 'remaining', 'attempts', 'count', 'via', 'operator', 'note', 'recovered'];

    private const MAX_DEPTH = 3;

    private const MAX_ITEMS = 50;

    private const MAX_STRING = 255;

    /** Whole words in a field name that mark it as sensitive. */
    private const SENSITIVE_WORDS = [
        'password', 'passwd', 'pwd', 'pass', 'passphrase', 'secret', 'token', 'otp', 'totp', 'mfa', '2fa', 'pin',
        'key', 'code', 'codes', 'recovery', 'hash', 'salt', 'signature', 'sig', 'session', 'cookie', 'auth',
        'authorization', 'bearer', 'credential', 'credentials', 'private', 'cvv', 'iban',
    ];

    /** Fragments that mark a field as sensitive wherever they appear in its name. */
    private const SENSITIVE_FRAGMENTS = ['password', 'passwd', 'secret', 'token', 'credential', 'authoriz', 'apikey', 'privatekey', 'recovery', 'cookie'];

    /** Secret shapes, matched anywhere in a string value. */
    private const SECRET_PATTERNS = [
        '/\$(?:2[abxy]|argon2(?:id|i|d))\$/i',               // password hashes
        '/eyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}/',         // JWTs and encrypted Laravel payloads
        '/otpauth:\/\//i',                                    // authenticator enrolment links
        '/\b[A-Z2-9]{5}-?[A-Z2-9]{5}\b/',                     // recovery codes
        '/\b(?:bearer|basic)\s+[A-Za-z0-9._~+\/=-]{8,}/i',    // authorization headers
        '/(?:password|passwd|pwd|secret|token|api[_-]?key)\s*[:=]/i', // "password=..." in free text
        '/^\s*\d{6,8}\s*$/',                                  // a bare one-time code
        '/^\s*[A-Z2-7]{16,}=*\s*$/',                          // a base32 TOTP secret
    ];

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $action,
        ?PlatformAdmin $actor = null,
        ?Model $target = null,
        array $before = [],
        array $after = [],
        array $metadata = [],
    ): PlatformAuditLog {
        $request = app()->bound('request') ? request() : null;
        $changes = array_filter(['before' => $this->sanitize($before), 'after' => $this->sanitize($after)]);
        $metadata = $this->sanitize(array_intersect_key($metadata, array_flip(self::METADATA_KEYS)));

        $entry = (new PlatformAuditLog)->forceFill([
            'platform_admin_id' => $actor?->getKey(),
            'actor_name' => $actor?->name,
            'actor_email' => $actor?->email,
            'action' => $action,
            'target_type' => $target === null ? null : class_basename($target),
            'target_id' => $target?->getKey(),
            'target_label' => $target === null ? null : $this->labelFor($target),
            'changes' => $changes === [] ? null : $changes,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => $request instanceof Request ? $request->ip() : null,
            'user_agent' => $request instanceof Request ? mb_substr((string) $request->userAgent(), 0, 512) : null,
        ]);
        $entry->save();

        return $entry;
    }

    /**
     * Recursively redacts a payload: sensitive names and secret-shaped values are replaced, strings
     * are shortened, and anything deeper, longer or less plain than an audit row needs is cut off.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    public function sanitize(array $values, int $depth = 0): array
    {
        $clean = [];
        $count = 0;

        foreach ($values as $key => $value) {
            if (++$count > self::MAX_ITEMS) {
                $clean[self::TRUNCATED] = true;
                break;
            }

            if (is_string($key) && $this->isSensitiveName($key)) {
                $clean[$key] = self::REDACTED;

                continue;
            }

            $sanitized = $this->sanitizeValue($value, $depth);

            if ($sanitized !== null || $value === null) {
                $clean[$key] = $sanitized;
            }
        }

        return $clean;
    }

    private function sanitizeValue(mixed $value, int $depth): mixed
    {
        return match (true) {
            $value === null, is_bool($value), is_int($value), is_float($value) => $value,
            is_string($value) => $this->looksSecret($value) ? self::REDACTED : mb_substr($value, 0, self::MAX_STRING),
            $value instanceof \DateTimeInterface => $value->format(DATE_ATOM),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            is_array($value) => $depth + 1 >= self::MAX_DEPTH ? self::TRUNCATED : $this->sanitize($value, $depth + 1),
            // Models, collections and other objects are not serialised: they are where hidden
            // attributes and secrets would slip through.
            default => null,
        };
    }

    public function isSensitiveName(string $key): bool
    {
        // userPassword, X-Api-Key and mfa_secret all split into lower-case words.
        $words = preg_split('/[^a-z0-9]+/', strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $key))) ?: [];
        $joined = implode('', $words);

        if (array_intersect($words, self::SENSITIVE_WORDS) !== []) {
            return true;
        }

        foreach (self::SENSITIVE_FRAGMENTS as $fragment) {
            if (str_contains($joined, $fragment)) {
                return true;
            }
        }

        return false;
    }

    public function looksSecret(string $value): bool
    {
        foreach (self::SECRET_PATTERNS as $pattern) {
            if (preg_match($pattern, $value) === 1) {
                return true;
            }
        }

        // A long, unbroken run of mixed letters and digits is a token or key, wherever it appears.
        foreach (preg_split('/\s+/', $value) ?: [] as $word) {
            if (strlen($word) >= 32 && preg_match('/^[A-Za-z0-9+\/=_.-]+$/', $word) === 1
                && preg_match('/[A-Za-z]/', $word) === 1 && preg_match('/\d/', $word) === 1) {
                return true;
            }
        }

        return false;
    }

    private function labelFor(Model $target): ?string
    {
        foreach (['name', 'email'] as $attribute) {
            $value = $target->getAttribute($attribute);

            if (is_string($value) && $value !== '') {
                return mb_substr($value, 0, self::MAX_STRING);
            }
        }

        return null;
    }
}
