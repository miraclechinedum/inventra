<?php

namespace Database\Factories;

use App\Models\PlatformAdmin;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

/** @extends Factory<PlatformAdmin> */
class PlatformAdminFactory extends Factory
{
    protected $model = PlatformAdmin::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'Platform-Pass-123',
            'is_active' => true,
            'email_verified_at' => null,
            'mfa_secret' => null,
            'mfa_recovery_codes' => null,
            'mfa_confirmed_at' => null,
            'mfa_last_used_timestep' => null,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => null,
            'last_login_ip' => null,
        ];
    }

    /** Enrolled in MFA with a known secret and the given plaintext recovery codes. */
    public function withMfa(?string $secret = null, array $recoveryCodes = ['ABCDE23456', 'FGHJK78923']): static
    {
        return $this->state(fn (): array => [
            'mfa_secret' => $secret ?? (new Google2FA)->generateSecretKey(32),
            'mfa_confirmed_at' => now(),
            'mfa_recovery_codes' => array_map(fn (string $code): string => Hash::make($code), $recoveryCodes),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function locked(): static
    {
        return $this->state(['failed_login_attempts' => 5, 'locked_until' => now()->addMinutes(15)]);
    }
}
