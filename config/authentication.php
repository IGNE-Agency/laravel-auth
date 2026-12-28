<?php

declare(strict_types=1);

use Igne\Auth\Audit\Actions\RecordAuditLogAction;
use Igne\Auth\Audit\Models\AuditLog;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Http\Resources\AuthenticatableResource;
use Igne\Auth\Lockout\Notifications\LockoutNotification;
use Igne\Auth\MagicLinks\Actions\CreateMagicLinkAction;
use Igne\Auth\MagicLinks\Generators\NumericMagicLinkCodeGenerator;
use Igne\Auth\MagicLinks\Notifications\MagicLinkNotification;
use Igne\Auth\Passwords\Notifications\ResetPasswordNotification;
use Igne\Auth\Tokens\SanctumAccessTokenIssuer;
use Igne\Auth\TwoFactor\Generators\ReadableRecoveryCodeGenerator;
use Igne\Auth\TwoFactor\Models\TrustedDevice;
use Igne\Auth\TwoFactor\Notifications\TwoFactorAuthenticationResetNotification;

return [

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | Whether the package registers its JSON routes for every context.
    |
    | See vendor/igne-agency/laravel-auth/docs/features/login.md.
    |
    */

    'routes' => [
        'enabled' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Authenticatable resource
    |--------------------------------------------------------------------------
    |
    | The JSON resource that returns the authenticated user. Extend the
    | default resource to add project fields.
    |
    */

    'auth_resource' => AuthenticatableResource::class,

    /*
    |--------------------------------------------------------------------------
    | Contexts
    |--------------------------------------------------------------------------
    |
    | The parts of the app users log in to, keyed by name: each with its own
    | routes, guards, password broker, features and mail links. A feature that
    | is false or left out is off. Other contexts start from the default
    | context's feature options and override what they list.
    |
    | Contexts: vendor/igne-agency/laravel-auth/docs/contexts.md
    | Each feature: vendor/igne-agency/laravel-auth/docs/features/
    | Mail links: vendor/igne-agency/laravel-auth/docs/mails.md
    |
    */

    'contexts' => [
        'default' => [
            'prefix' => 'api',
            'middleware' => ['api'],
            'session_guard' => 'web',
            'api_guard' => 'sanctum',
            'password_broker' => null, // null: Fortify's broker
            'session_cookie' => null, // null: the app's session cookie
            'features' => [
                'magic_link' => [
                    'code' => [
                        'length' => 6,
                        'generator' => NumericMagicLinkCodeGenerator::class,
                        'max_attempts' => 5,
                    ],
                    'only_one_active_per_user' => true,
                    'device_binding' => [
                        'enabled' => true,
                        'cookie' => 'magic_link_device',
                        'header' => 'X-Magic-Link-Device',
                    ],
                    'notification' => MagicLinkNotification::class,
                    'actions' => [
                        'create_magic_link' => CreateMagicLinkAction::class,
                    ],
                ],
                'two_factor' => [
                    'required' => true,
                    'confirm' => true,
                    'confirm_password' => true,
                    'device_trust' => [
                        'extend_on_use' => false,
                        'cookie' => 'two_factor_device',
                        'header' => 'X-Two-Factor-Device',
                    ],
                    'except' => [],
                    'except_setup' => [],
                    'recovery_codes' => [
                        'length' => 8,
                        'generator' => ReadableRecoveryCodeGenerator::class,
                    ],
                    'reset_notification' => TwoFactorAuthenticationResetNotification::class,
                    'model' => TrustedDevice::class,
                ],
                'password_reset' => [
                    'notification' => ResetPasswordNotification::class,
                ],
                'password_update' => true,
                'sessions' => true,
                'registration' => false,
                'email_verification' => false,
                'email_change' => false,
                'account_deletion' => false,
                'new_device_notification' => false,
            ],
            'mail_links' => [
                'magic_link' => [
                    'url' => env('AUTH_MAGIC_LINK_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/login/{token}'),
                    'placeholders' => ['token'],
                ],
                'email_verification' => [
                    'url' => env('AUTH_EMAIL_VERIFICATION_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/verify-email/{token}'),
                    'placeholders' => ['token'],
                ],
                'email_change' => [
                    'url' => env('AUTH_EMAIL_CHANGE_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/email-change/confirm/{token}'),
                    'revert_url' => env('AUTH_EMAIL_CHANGE_REVERT_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/email-change/revert/{token}'),
                    'placeholders' => ['token'],
                ],
                'password_reset' => [
                    'url' => env('AUTH_PASSWORD_RESET_URL'), // null: Laravel's password.reset route
                    'placeholders' => ['token', 'email'],
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Morph key type
    |--------------------------------------------------------------------------
    |
    | The key type of the models that log in ("int", "uuid" or "ulid"),
    | for the morph columns of the package's migrations. Set it before
    | migrating.
    |
    | See vendor/igne-agency/laravel-auth/docs/contexts.md.
    |
    */

    'morph_key_type' => 'int',

    /*
    |--------------------------------------------------------------------------
    | Rate limiting
    |--------------------------------------------------------------------------
    |
    | At most "max" requests per "per_seconds" seconds, keyed by feature and
    | then by what a limit counts per.
    |
    | See vendor/igne-agency/laravel-auth/docs/configuration.md.
    |
    */

    'rate_limiting' => [
        'login' => [
            'per_email_and_ip' => ['max' => 5, 'per_seconds' => 60],
            'per_email' => ['max' => 100, 'per_seconds' => 3600],
        ],
        'password_confirmation' => [
            'per_user' => ['max' => 5, 'per_seconds' => 60],
        ],
        'password_update' => [
            'per_user' => ['max' => 5, 'per_seconds' => 60],
        ],
        'password_reset' => [
            'per_ip' => ['max' => 5, 'per_seconds' => 60],
            'per_email' => ['max' => 3, 'per_seconds' => 60],
            'resets_per_ip' => ['max' => 10, 'per_seconds' => 60],
            'resets_per_email' => ['max' => 5, 'per_seconds' => 60],
        ],
        'magic_link' => [
            'requests_per_email' => ['max' => 3, 'per_seconds' => 60],
            'requests_per_ip' => ['max' => 10, 'per_seconds' => 60],
        ],
        'registration' => [
            'per_ip' => ['max' => 5, 'per_seconds' => 60],
            'per_email' => ['max' => 3, 'per_seconds' => 60],
        ],
        'email_verification' => [
            'resends_per_ip' => ['max' => 10, 'per_seconds' => 60],
            'resends_per_email' => ['max' => 3, 'per_seconds' => 60],
        ],
        'email_change' => [
            'requests_per_user' => ['max' => 3, 'per_seconds' => 60],
            'links_per_ip' => ['max' => 10, 'per_seconds' => 60],
        ],
        'confirmation_code' => [
            'requests_per_user' => ['max' => 3, 'per_seconds' => 60],
            'requests_per_ip' => ['max' => 10, 'per_seconds' => 60],
        ],
        'two_factor' => [
            'per_challenge' => ['max' => 5, 'per_seconds' => 60],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Expiration
    |--------------------------------------------------------------------------
    |
    | How long things last, keyed by feature; each key names its unit. The
    | "prune_after_*" keys set when expired or used rows are deleted.
    |
    | See vendor/igne-agency/laravel-auth/docs/configuration.md.
    |
    */

    'expiration' => [
        'magic_link' => [
            'minutes' => 10,
        ],
        'email_verification' => [
            'minutes' => 60 * 24,
        ],
        'email_change' => [
            'minutes' => 60 * 24,
            'revert_days' => 7,
        ],
        'email_token' => [
            'prune_after_days' => 1,
        ],
        'known_device' => [
            'days' => 180,
        ],
        'trusted_device' => [
            'days' => 'session', // the session or access token, or days up to max_days
            'remembered_days' => 30,
            'max_days' => 365,
        ],
        'access_token' => [
            'minutes' => 60 * 24 * 30,
            'idle_minutes' => null, // null: no idle limit
            'prune_after_hours' => 24,
        ],
        'header_session' => [
            'minutes' => (int) env('SESSION_LIFETIME', 120),
            'challenge_minutes' => 10,
        ],
        'audit_log' => [
            'prune_after_days' => 365,
        ],
        'account_suspension' => [
            'prune_after_days' => 365,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Access tokens
    |--------------------------------------------------------------------------
    |
    | The issuer that gives bearer-token clients an access token after login.
    |
    | See vendor/igne-agency/laravel-auth/docs/features/login.md.
    |
    */

    'tokens' => [
        'issuer' => SanctumAccessTokenIssuer::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Header sessions
    |--------------------------------------------------------------------------
    |
    | The server-side sessions of bearer-token clients, identified by a
    | header instead of a cookie.
    |
    | See vendor/igne-agency/laravel-auth/docs/features/login.md.
    |
    */

    'header_sessions' => [
        'challenge_header' => 'X-Auth-Challenge',
        'cache_store' => null, // null: the default store
    ],

    /*
    |--------------------------------------------------------------------------
    | Lockout
    |--------------------------------------------------------------------------
    |
    | Locks typed emailed codes, two-factor codes and passwords for an
    | account after too many wrong ones in a row. The cache store must
    | survive a deploy and be shared by every server: never "array".
    |
    | See vendor/igne-agency/laravel-auth/docs/features/lockout.md.
    |
    */

    'lockout' => [
        'max_failures' => 10,
        'minutes' => 15,
        'reset_after_minutes' => 1440,
        'cache_store' => null, // null: the default store
        'notification' => LockoutNotification::class,
        'known_device' => [
            'cookie' => 'known_device',
            'header' => 'X-Known-Device',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Emailed tokens
    |--------------------------------------------------------------------------
    |
    | The model of the codes and links the package emails. Extend it to
    | customize it.
    |
    */

    'email_tokens' => [
        'model' => EmailToken::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit log
    |--------------------------------------------------------------------------
    |
    | The append-only log of security events. Extend the "record_audit_log"
    | action to send entries elsewhere too, such as to a SIEM.
    |
    | See vendor/igne-agency/laravel-auth/docs/features/audit-log.md.
    |
    */

    'audit' => [
        'enabled' => true,
        'model' => AuditLog::class,
        'actions' => [
            'record_audit_log' => RecordAuditLogAction::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | OpenAPI
    |--------------------------------------------------------------------------
    |
    | The session cookie name in the generated OpenAPI document. Null uses
    | the app's session cookie. Pin it when the document is committed, so
    | every environment generates the same one.
    |
    */

    'openapi' => [
        'session_cookie' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Schedule
    |--------------------------------------------------------------------------
    |
    | When enabled, the package schedules "sanctum:prune-expired" and
    | "model:prune" for its prunable models to run daily.
    |
    */

    'schedule' => true,

];
