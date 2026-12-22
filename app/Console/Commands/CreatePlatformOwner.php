<?php

namespace App\Console\Commands;

use App\Models\PlatformAdmin;
use App\Platform\PlatformAuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Creates the platform owner: the single active administrator of the Inventra platform portal.
 *
 * Interactive only, so a password can never arrive through arguments, shell history or a script.
 * There are no defaults. While an active platform administrator exists the command changes nothing.
 * The new account has no second factor yet: the owner enrols an authenticator app at their first
 * sign-in, before any portal page is reachable.
 */
class CreatePlatformOwner extends Command
{
    protected $signature = 'super-admin:create-owner';

    protected $description = 'Interactively create the platform owner account for the Super Admin portal';

    public function handle(PlatformAuditLogger $audit): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('This command must be run interactively.');

            return self::FAILURE;
        }

        if ($this->activeOwnerExists()) {
            $this->error('A platform owner already exists. Nothing was changed.');

            return self::FAILURE;
        }

        $data = [
            'name' => trim((string) $this->ask('Full name')),
            'email' => Str::lower(trim((string) $this->ask('Email address'))),
            'password' => (string) $this->secret('Password (at least 12 characters, with upper and lower case, a number and a symbol)'),
            'password_confirmation' => (string) $this->secret('Confirm password'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:platform_admins,email'],
            'password' => ['required', 'string', 'confirmed', 'max:255', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $admin = DB::transaction(function () use ($data, $audit): ?PlatformAdmin {
            // Checked again under a lock, so two runs at once cannot both create an owner.
            if (PlatformAdmin::query()->where('is_active', true)->lockForUpdate()->exists()) {
                return null;
            }

            $admin = new PlatformAdmin;
            $admin->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'is_active' => true,
            ])->save();

            $audit->record('owner.created', $admin, $admin, after: [
                'name' => $admin->name,
                'email' => $admin->email,
                'is_active' => true,
            ], metadata: ['via' => 'console']);

            return $admin;
        });

        if ($admin === null) {
            $this->error('A platform owner already exists. Nothing was changed.');

            return self::FAILURE;
        }

        $this->info("Platform owner created for {$admin->email}.");
        $this->line('Sign in at '.route('super-admin.login').' to set up two-factor authentication.');

        return self::SUCCESS;
    }

    private function activeOwnerExists(): bool
    {
        return PlatformAdmin::query()->where('is_active', true)->exists();
    }
}
