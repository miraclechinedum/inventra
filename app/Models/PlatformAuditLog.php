<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One entry in the platform audit trail. Written only by PlatformAuditLogger and never changed.
 *
 * Instance updates and deletes are refused here; like `audit_logs`, the query builder could still
 * bypass that, so normal application code must never issue update or delete queries against this
 * table.
 */
class PlatformAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Platform audit entries are append-only.'));
        static::deleting(fn (): never => throw new LogicException('Platform audit entries are append-only.'));
    }

    private const LABELS = [
        'owner.created' => 'Platform owner created',
        'auth.password_verified' => 'Password accepted',
        'auth.login_succeeded' => 'Signed in',
        'auth.login_failed' => 'Sign-in refused',
        'auth.account_locked' => 'Account locked',
        'auth.mfa_enrolled' => 'Two-factor authentication enrolled',
        'auth.mfa_failed' => 'Second factor refused',
        'auth.recovery_code_used' => 'Recovery code used',
        'auth.logout' => 'Signed out',
        'auth.session_expired' => 'Session expired',
        'auth.session_revoked' => 'Session ended',
        'auth.reauthentication_failed' => 'Confirmation refused',
        'auth.recovery_codes_regenerated' => 'Recovery codes replaced',
        'owner.recovered' => 'Account recovered from the server',
        'owner.recovery_refused' => 'Account recovery refused',
        'business.suspended' => 'Business suspended',
        'business.activated' => 'Business reactivated',
        'business.renamed' => 'Business renamed',
        'settings.updated' => 'Platform settings changed',
    ];

    public function label(): string
    {
        return self::labelFor($this->action);
    }

    public static function labelFor(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }

    /** @return array<string, string> every action the platform records, keyed by action */
    public static function labels(): array
    {
        return self::LABELS;
    }

    public function isFailure(): bool
    {
        return in_array($this->action, ['auth.login_failed', 'auth.mfa_failed', 'auth.account_locked', 'auth.reauthentication_failed', 'owner.recovered'], true);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
