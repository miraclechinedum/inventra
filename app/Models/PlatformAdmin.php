<?php

namespace App\Models;

use Database\Factories\PlatformAdminFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * An operator of the Inventra platform itself, signing in through the `super_admin` guard.
 *
 * Shares nothing with business accounts: no Business, no role, no tenant scope. Only the name and
 * email are mass assignable; the password, status, MFA and login bookkeeping are written explicitly
 * by the code that owns each of them.
 */
#[Fillable(['name', 'email'])]
#[Hidden(['password', 'mfa_secret', 'mfa_recovery_codes', 'mfa_last_used_timestep'])]
class PlatformAdmin extends Authenticatable
{
    /** @use HasFactory<PlatformAdminFactory> */
    use HasFactory;

    /** No remember-me: a platform session ends with the browser session or the idle timeout. */
    protected $rememberTokenName = '';

    public function hasConfirmedMfa(): bool
    {
        return $this->mfa_confirmed_at !== null && filled($this->mfa_secret);
    }

    public function isLocked(): bool
    {
        return $this->locked_until?->isFuture() ?? false;
    }

    public function remainingRecoveryCodes(): int
    {
        return count($this->mfa_recovery_codes ?? []);
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_confirmed_at' => 'datetime',
            'mfa_last_used_timestep' => 'integer',
            'failed_login_attempts' => 'integer',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }
}
