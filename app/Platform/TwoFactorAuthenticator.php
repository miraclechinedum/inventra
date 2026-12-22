<?php

namespace App\Platform;

use App\Models\PlatformAdmin;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Throwable;

/**
 * Time-based one-time passwords (RFC 6238) for platform administrators, through pragmarx/google2fa.
 *
 * Nothing cryptographic is implemented here: the library generates secrets and checks codes; this
 * class decides where they are stored and that each is used once. The secret lives encrypted on the
 * administrator's row from the moment enrolment starts, so it never passes through the session.
 * Recovery codes are shown once and kept only as hashes.
 */
class TwoFactorAuthenticator
{
    public function __construct(private readonly Google2FA $google2fa) {}

    /** The administrator's pending secret, created on first use and kept until enrolment completes. */
    public function pendingSecret(PlatformAdmin $admin): string
    {
        if ($admin->hasConfirmedMfa()) {
            throw new \LogicException('Multi-factor authentication is already enrolled.');
        }

        if (! filled($admin->mfa_secret)) {
            $admin->forceFill(['mfa_secret' => $this->google2fa->generateSecretKey(32)])->save();
        }

        return $admin->mfa_secret;
    }

    public function otpauthUrl(PlatformAdmin $admin, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl((string) config('super_admin.mfa.issuer'), $admin->email, $secret);
    }

    public function qrCodeSvg(string $otpauthUrl): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd));

        // The library's XML declaration is not valid inside an HTML document.
        return trim((string) preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString($otpauthUrl)));
    }

    /**
     * Checks a code against the administrator's secret and records its time step, under a row lock,
     * so the same code (or an older one) is refused if it is presented again.
     */
    public function verify(PlatformAdmin $admin, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        return DB::transaction(function () use ($admin, $code): bool {
            $locked = PlatformAdmin::query()->lockForUpdate()->findOrFail($admin->getKey());

            if (! filled($locked->mfa_secret)) {
                return false;
            }

            try {
                $timestep = $this->google2fa->verifyKeyNewer(
                    $locked->mfa_secret,
                    $code,
                    $locked->mfa_last_used_timestep ?? 0,
                    (int) config('super_admin.mfa.window'),
                );
            } catch (Throwable) {
                return false;
            }

            if (! is_int($timestep) || $timestep <= 0) {
                return false;
            }

            $locked->forceFill(['mfa_last_used_timestep' => $timestep])->save();
            $admin->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /**
     * Completes enrolment and returns the recovery codes, in plain text, for one display only.
     *
     * @return list<string>
     */
    public function confirm(PlatformAdmin $admin): array
    {
        $codes = $this->newRecoveryCodes();

        $admin->forceFill([
            'mfa_confirmed_at' => now(),
            'mfa_recovery_codes' => $this->hashed($codes),
        ])->save();

        return $codes;
    }

    /**
     * Replaces every recovery code at once, under the account's row lock, so no earlier code works
     * after this returns. Only the hashes are stored; the plaintext codes are returned once, for
     * display.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(PlatformAdmin $admin): array
    {
        $codes = $this->newRecoveryCodes();

        DB::transaction(function () use ($admin, $codes): void {
            $locked = PlatformAdmin::query()->lockForUpdate()->findOrFail($admin->getKey());
            $locked->forceFill(['mfa_recovery_codes' => $this->hashed($codes)])->save();
            $admin->setRawAttributes($locked->getAttributes(), true);
        });

        return $codes;
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function hashed(array $codes): array
    {
        return array_map(fn (string $code): string => Hash::make($code), $codes);
    }

    /** Uses up one recovery code if it matches; each code works once. */
    public function consumeRecoveryCode(PlatformAdmin $admin, string $code): bool
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');

        if (strlen($code) !== 10) {
            return false;
        }

        return DB::transaction(function () use ($admin, $code): bool {
            $locked = PlatformAdmin::query()->lockForUpdate()->findOrFail($admin->getKey());
            $hashes = $locked->mfa_recovery_codes ?? [];

            foreach ($hashes as $index => $hash) {
                if (is_string($hash) && Hash::check($code, $hash)) {
                    unset($hashes[$index]);
                    $locked->forceFill(['mfa_recovery_codes' => array_values($hashes)])->save();
                    $admin->setRawAttributes($locked->getAttributes(), true);

                    return true;
                }
            }

            return false;
        });
    }

    /** @return list<string> */
    private function newRecoveryCodes(): array
    {
        // Thirty-one unambiguous characters; ten of them carry about 49 bits per code.
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $codes = [];

        for ($i = 0; $i < (int) config('super_admin.mfa.recovery_codes'); $i++) {
            $code = '';

            for ($j = 0; $j < 10; $j++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }

            $codes[] = $code;
        }

        return $codes;
    }

    /** Recovery codes as people read them: two groups of five. */
    public static function format(string $code): string
    {
        return substr($code, 0, 5).'-'.substr($code, 5);
    }
}
