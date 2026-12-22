<?php

/*
 * The platform administration portal at /super-admin. Defaults are the intended production values;
 * the environment may tighten them, and nothing here is a secret.
 */
return [
    'login' => [
        // Failed password or MFA attempts before the account is locked, and for how long.
        'max_attempts' => (int) env('SUPER_ADMIN_LOGIN_MAX_ATTEMPTS', 5),
        'lock_minutes' => (int) env('SUPER_ADMIN_LOCK_MINUTES', 15),
        // Request rate limits, per email address and per client address.
        'identifier_max_attempts' => (int) env('SUPER_ADMIN_LOGIN_IDENTIFIER_MAX_ATTEMPTS', 5),
        'ip_max_attempts' => (int) env('SUPER_ADMIN_LOGIN_IP_MAX_ATTEMPTS', 10),
        'decay_seconds' => (int) env('SUPER_ADMIN_LOGIN_DECAY_SECONDS', 300),
    ],

    'mfa' => [
        // Shown in the authenticator app beside the account.
        'issuer' => env('SUPER_ADMIN_MFA_ISSUER', 'Inventra Platform'),
        // How long a correct password stays good for completing the second step.
        'pending_minutes' => (int) env('SUPER_ADMIN_MFA_PENDING_MINUTES', 5),
        // One 30-second step either side of the server clock.
        'window' => 1,
        'recovery_codes' => 8,
    ],

    // Minutes without a request before a signed-in platform session is ended.
    'idle_timeout_minutes' => (int) env('SUPER_ADMIN_IDLE_TIMEOUT_MINUTES', 15),

    // The portal's own session cookie (see App\Http\Middleware\UsePlatformSession). It must differ
    // from the business session cookie, SESSION_COOKIE.
    'session' => [
        'cookie' => env('SUPER_ADMIN_SESSION_COOKIE', 'inventra_platform_session'),
    ],
];
