<?php

namespace App\Console\Commands;

use App\Models\PlatformAdmin;
use App\Platform\PlatformAuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Restores access for a platform administrator who has lost their password or second factor.
 *
 * This is the only recovery path; the portal has no password-reset route. It runs on the server, so
 * it assumes an operator who already has shell access to the application. Even so, every change must
 * be asked for explicitly, explained and confirmed by retyping the account's email address. Every
 * platform session the account has open ends, and the attempt is audited, including refusals.
 */
class RecoverPlatformOwner extends Command
{
    protected $signature = 'super-admin:recover-owner
        {email : The email address of the platform administrator to recover}
        {--password : Set a new password}
        {--mfa : Remove two-factor authentication so it is set up again at the next sign-in}';

    protected $description = 'Interactively restore access to a platform administrator account';

    public function handle(PlatformAuditLogger $audit): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('This command must be run interactively.');

            return self::FAILURE;
        }

        $resetPassword = (bool) $this->option('password');
        $resetMfa = (bool) $this->option('mfa');

        if (! $resetPassword && ! $resetMfa) {
            $this->error('Choose what to recover: --password, --mfa or both.');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->argument('email')));
        $admin = PlatformAdmin::query()->where('email', $email)->first();

        if ($admin === null) {
            $this->error('No platform administrator has that email address.');

            return self::FAILURE;
        }

        if (! $admin->is_active) {
            $this->error('That platform administrator is deactivated. Recovery does not reactivate accounts.');

            return self::FAILURE;
        }

        $this->warn("Recovering {$admin->name} <{$admin->email}>.");
        $this->line($resetPassword ? ' - A new password will be set.' : ' - The password will not change.');
        $this->line($resetMfa ? ' - Two-factor authentication and all recovery codes will be removed; it must be set up again at the next sign-in.' : ' - Two-factor authentication will not change.');
        $this->line(' - Every platform session this account has open will end.');

        $note = trim((string) $this->ask('Why is this recovery needed? (recorded in the platform audit trail)'));

        if ($note === '' || mb_strlen($note) > 255) {
            $this->error('Give a reason of up to 255 characters.');

            return self::FAILURE;
        }

        if (Str::lower(trim((string) $this->ask('Type the account\'s email address to confirm'))) !== $admin->email) {
            $audit->record('owner.recovery_refused', target: $admin, metadata: ['reason' => 'confirmation_mismatch', 'via' => 'console', 'operator' => $this->operator()]);
            $this->error('The email address did not match. Nothing was changed.');

            return self::FAILURE;
        }

        $password = null;

        if ($resetPassword) {
            $data = [
                'password' => (string) $this->secret('New password (at least 12 characters, with upper and lower case, a number and a symbol)'),
                'password_confirmation' => (string) $this->secret('Confirm new password'),
            ];
            $validator = Validator::make($data, ['password' => ['required', 'string', 'confirmed', 'max:255', Password::min(12)->mixedCase()->numbers()->symbols()]]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $error) {
                    $this->error($error);
                }

                return self::FAILURE;
            }

            if (Hash::check($data['password'], $admin->getAuthPassword())) {
                $this->error('The new password must be different from the current one.');

                return self::FAILURE;
            }

            $password = $data['password'];
        }

        DB::transaction(function () use ($admin, $password, $resetMfa, $note, $audit): void {
            $locked = PlatformAdmin::query()->lockForUpdate()->findOrFail($admin->getKey());
            $attributes = ['failed_login_attempts' => 0, 'locked_until' => null];

            if ($password !== null) {
                $attributes['password'] = $password;
            }

            if ($resetMfa) {
                $attributes += ['mfa_secret' => null, 'mfa_recovery_codes' => null, 'mfa_confirmed_at' => null, 'mfa_last_used_timestep' => null];
            }

            $locked->forceFill($attributes)->save();

            $audit->record('owner.recovered', target: $locked, metadata: [
                'recovered' => implode('_and_', array_keys(array_filter(['password' => $password !== null, 'mfa' => $resetMfa]))),
                'note' => $note,
                'via' => 'console',
                'operator' => $this->operator(),
            ]);
        });

        $this->info("Access restored for {$admin->email}. Their open platform sessions have ended.");
        $this->line($resetMfa
            ? 'At the next sign-in they will set up two-factor authentication again.'
            : 'They sign in with the new password and their existing authenticator app.');

        return self::SUCCESS;
    }

    /** The server account that ran the command, so the audit trail says who acted. */
    private function operator(): string
    {
        return (string) (get_current_user() ?: 'unknown');
    }
}
