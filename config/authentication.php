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
    | The parts of the app users log in to, keyed by name. Each context gets
    | its own routes under "prefix", with "middleware": the "default" context
    | keeps the "authentication.*" route names, others get
    | "authentication.{context}.*". On a context's routes Fortify logs in on
    | "session_guard" and resets passwords with "password_broker" (null keeps
    | Fortify's broker), Sanctum checks the session of "session_guard", and
    | "session_cookie" (null keeps the app's session cookie) names the cookie.
    |
    | "features" lists the features a context offers, with their options; a
    | feature that is false or left out is off. Other contexts start from the
    | default context's options and override what they list.
    |
    | "magic_link": users that implement MagicLinkAuthenticatable log in with
    | an emailed one-time code or link instead of a password, and users
    | without a password confirm their identity with an emailed code. A code
    | takes "code.max_attempts" wrong attempts. With "device_binding.enabled"
    | the link and the code only log in on the device that asked for them, so
    | a forwarded mail is of no use: that device keeps a secret in the
    | "device_binding.cookie" (session mode) or sends it back in the
    | "device_binding.header" (token mode).
    |
    | "two_factor": TOTP two-factor authentication for users that implement
    | TwoFactorAuthenticatable. Users who set it up always pass the challenge
    | when they log in, also in a context without the feature. With
    | "required", users must set it up before they can use the app.
    | "confirm" and "confirm_password" are Fortify's options of the same
    | name. A trusted device sends its device token back in the
    | "device_trust.cookie" (session mode) or "device_trust.header" (token
    | mode); "device_trust.extend_on_use" extends its expiry on every use.
    | "except" lists route names or URI patterns that skip every check, and
    | "except_setup" those that only skip the setup check. "recovery_codes"
    | sets the "length" and "generator" of new recovery codes; codes made
    | before keep working.
    |
    | "password_reset", "password_update" and "sessions": resetting a
    | forgotten password, changing the password, and listing and ending
    | sessions.
    |
    | "registration": signs a user up with the app's CreatesNewUsers action
    | (Fortify::createUsersUsing()). An address that already has an account
    | gets the "account_exists_notification" mail (null sends none) instead.
    | Pair it with "email_verification".
    |
    | "email_verification": users that implement VerifiesEmail verify their
    | address with an emailed link (the "notification" mail) instead of
    | Laravel's signed URL, and can't log in until they do. A magic link
    | verifies the address too.
    |
    | "email_change": users change their email address behind identity
    | confirmation. The new address gets a confirmation link (the
    | "confirm_notification" mail), and the old one a "this wasn't me" link
    | that stops or undoes the change (the "requested_notification" mail).
    |
    | "account_deletion": users delete their own account behind identity
    | confirmation, with the app's DeletesAccounts binding, which the package
    | needs at boot.
    |
    | "new_device_notification": a login on a device the account didn't log
    | in on before (see "lockout") mails the user the "notification". Turn it
    | on with true, or with ['notification' => YourNotification::class].
    |
    | "mail_links" holds the frontend pages the mails link to, keyed by
    | feature. The package fills in the "{name}" placeholders that
    | "placeholders" lists; leave one out of the list to keep that value out
    | of the URL. "magic_link" offers "{token}" and "{email}" and needs
    | "{token}"; it may not hold the typed code, which the mail shows apart.
    | "password_reset" offers "{token}" and "{email}"; without a "url", the
    | reset mail links to Laravel's own "password.reset" route.
    | "email_verification" offers "{token}" and "{email}" and needs a "url".
    | "email_change" offers "{token}" and needs a "url" (the confirmation)
    | and a "revert_url".
    |
    */

    'contexts' => [
        'default' => [
            'prefix' => 'api',
            'middleware' => ['api'],
            'session_guard' => 'web',
            'api_guard' => 'sanctum',
            'password_broker' => null,
            'session_cookie' => null,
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
                    'url' => env('AUTH_PASSWORD_RESET_URL'),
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
    | The key type of the models that log in ("int", "uuid" or "ulid"), for
    | the morph columns of the package's migrations. Contexts that log in
    | more than one model need UUID or ULID keys. Sanctum's own "tokenable"
    | column follows Laravel's Schema::morphUsingUuids().
    |
    */

    'morph_key_type' => 'int',

    /*
    |--------------------------------------------------------------------------
    | Rate limiting
    |--------------------------------------------------------------------------
    |
    | The package's limits, keyed by feature and then by what a limit counts
    | per: at most "max" requests (or failures) per "per_seconds" seconds.
    | Where the answer would reveal whether an account exists, a throttled
    | request gets the same answer as any other.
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
    | How long things last, keyed by feature; the key names the unit.
    |
    | "trusted_device": without "remember device", trust lasts the session
    | ("session": the cookie session or the access token) or a number of days
    | up to "max_days"; with it, "remembered_days". No device stays trusted
    | longer than "max_days" after its last challenge.
    |
    | "access_token": "minutes" is an absolute lifetime and "idle_minutes"
    | rejects a token that was not used for that long; null means no limit.
    |
    | The "prune_after_*" values tell "model:prune" and "sanctum:prune-expired"
    | when to delete what is expired, used or over (null keeps audit entries
    | and account suspensions).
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
            'days' => 'session',
            'remembered_days' => 30,
            'max_days' => 365,
        ],
        'access_token' => [
            'minutes' => 60 * 24 * 30,
            'idle_minutes' => null,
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
    | Bearer-token clients get an access token from the issuer after login.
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
    | Bearer-token clients get a server-side session that is identified by a
    | header instead of a cookie, so Fortify's challenge and password
    | confirmation flows run unchanged. Before login, the "challenge_header"
    | carries the session's ID.
    |
    */

    'header_sessions' => [
        'challenge_header' => 'X-Auth-Challenge',
        'cache_store' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Lockout
    |--------------------------------------------------------------------------
    |
    | Typed emailed codes, two-factor codes (authenticator and recovery codes
    | together) and passwords each lock for an account after "max_failures"
    | wrong ones in a row, across codes, challenges and logins: the first
    | lock lasts "minutes", each further one twice as long. A correct one
    | starts over, and so does time: wrong ones count for
    | "reset_after_minutes" after the first one, and the doubling is
    | forgotten that long after a lock ends. The "notification" mail (null
    | sends none) tells the user.
    |
    | The password lock only stops new devices, so nobody can lock the owner
    | out. Every completed login gives the device a token, kept in the
    | "known_device.cookie" (session mode) or sent back in the
    | "known_device.header" (token mode). Such a device neither counts nor
    | gets stopped, and it skips the "login.per_email" limit. Its token lasts
    | "expiration.known_device.days" and ends when the password changes.
    |
    | The counters live in "cache_store" (null is the default store), which
    | must survive a deploy and be shared by every server: not "array".
    |
    */

    'lockout' => [
        'max_failures' => 10,
        'minutes' => 15,
        'reset_after_minutes' => 1440,
        'cache_store' => null,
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
    | The package writes security events to the append-only audit log.
    | Entries never hold credentials. Extend the "record_audit_log" action to
    | send entries elsewhere too, such as to a SIEM.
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
