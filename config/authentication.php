<?php

declare(strict_types=1);

use Igne\Auth\Audit\Actions\RecordAuditLogAction;
use Igne\Auth\Audit\Models\AuditLog;
use Igne\Auth\Authentication\Notifications\ResetPasswordNotification;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Http\Resources\AuthenticatableResource;
use Igne\Auth\Lockout\Notifications\LockoutNotification;
use Igne\Auth\MagicLinks\Actions\CreateMagicLinkAction;
use Igne\Auth\MagicLinks\Generators\NumericMagicLinkCodeGenerator;
use Igne\Auth\MagicLinks\Notifications\MagicLinkNotification;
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
    | The package registers its own JSON routes for every context and points
    | them at Fortify's controllers. Every route also gets the AcceptJson
    | middleware, so Fortify always answers with its JSON responses.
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
    | The JSON resource that GET /api/user returns. Extend the default
    | resource to add project fields.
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
    | Fortify's "passwords"), Sanctum checks the session of "session_guard",
    | and "session_cookie" (null keeps "session.cookie") names the cookie.
    | Nova is a context of its own, which the package adds when Nova is
    | installed (see "nova" below).
    |
    | "features" lists the features a context offers, with their options; a
    | feature that is false or left out is off. Other contexts start from the
    | default context's options and override what they list.
    |
    | "magic_link": users that implement MagicLinkAuthenticatable log in with an
    | emailed one-time code or link instead of a password (POST
    | /auth/magic-link sends both; the login route takes the code in the
    | "password" field or the link's token as "token"), and users without a
    | password confirm their identity with an emailed code. Only HMACs are
    | stored; a code takes "code.max_attempts" wrong attempts, and wrong codes
    | lock the account's codes (see "lockout"). With "device_binding.enabled"
    | (on by default) the link and the code only log in on the device that
    | asked for them, so a forwarded mail is of no use: that device gets a
    | secret as the "device_binding.cookie" (session mode) or as "device" in
    | the answer, sent back as the "device_binding.header" (token mode).
    |
    | "two_factor": the routes that set up and manage TOTP two-factor
    | authentication for users that implement TwoFactorAuthenticatable. Users
    | who set it up always pass the challenge when they log in, also in a
    | context without the feature. With "required", users must set it up
    | before they can use the app ("two_factor_setup_required"), and a
    | logged-in user on a device that did not pass the challenge gets
    | "two_factor_required" on every route in the "web" and "api" groups.
    | "confirm" and "confirm_password" are Fortify's options of the same
    | name. A trusted device sends its device token back as the
    | "device_trust.cookie" (session mode) or "device_trust.header" (token
    | mode); "device_trust.extend_on_use" extends its expiry on every use.
    | "except" lists route names or URI patterns that skip every check, and
    | "except_setup" those that only skip the setup check. "recovery_codes"
    | sets the recovery codes: "length" characters (at least 8) from the
    | "generator", by default capitals and digits in two halves ("K7MX-Q2PR").
    | Codes made before keep working.
    |
    | "password_reset", "password_update" and "sessions": the routes that
    | reset a forgotten password, change the password, and list and end
    | sessions.
    |
    | "registration" (off by default): POST /auth/register signs a user up
    | with the app's CreatesNewUsers action (Fortify::createUsersUsing()). It
    | always answers 202; an address that has an account gets the
    | "account_exists_notification" mail (null sends none) instead, and never
    | reaches the action. Pair it with "email_verification".
    |
    | "email_verification" (off by default): users that implement
    | VerifiesEmail get a link instead of Laravel's signed URL (the
    | "notification" mail); POST /auth/verify-email with its token verifies
    | the address and logs them in. Until then their login answers 403
    | "email_unverified" and sends a new link; a magic link verifies the
    | address instead. POST /auth/verify-email/resend sends a new link.
    |
    | "email_change" (off by default): PATCH /user/email, behind identity
    | confirmation, mails a confirmation link to the new address and a "this
    | wasn't me" link to the old one; the address changes once the new one
    | confirms (POST /auth/email-change/confirm). The revert link
    | (POST /auth/email-change/revert) stops or undoes the change, logs the
    | user out everywhere, sends a password user a reset link, and resets
    | two-factor authentication that changed since. "confirm_notification"
    | and "requested_notification" swap the two mails.
    |
    | "account_deletion" (off by default): DELETE /user, behind identity
    | confirmation, logs the user out everywhere and deletes the account with
    | the app's DeletesAccounts binding, which the package needs at boot.
    |
    | "new_device_notification" (off by default): a login on a device the
    | account didn't log in on before (see "lockout") mails the user the
    | "notification" (NewDeviceNotification unless set). The first login
    | after verifying an email address doesn't count. Turn it on with true,
    | or with ['notification' => YourNotification::class].
    |
    | "mail_links" holds the frontend pages the mails link to, keyed by
    | feature. The package fills in the "{name}" placeholders that
    | "placeholders" lists; leave one out of the list to keep that value out
    | of the URL. Without a "url", the reset mail links to Laravel's own
    | "password.reset" route. "magic_link" offers "{token}" and "{email}" and
    | needs "{token}"; it may not hold the typed code, which the mail shows
    | apart. "password_reset" offers "{token}" and "{email}".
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
    | the morph columns of the package's migrations, such as the trusted
    | device's "authenticatable". Contexts that log in more than one model
    | need UUID or ULID keys; the package checks that at boot. Sanctum's own
    | "tokenable" column follows Laravel's Schema::morphUsingUuids().
    |
    */

    'morph_key_type' => 'int',

    /*
    |--------------------------------------------------------------------------
    | Nova
    |--------------------------------------------------------------------------
    |
    | The Nova context, when Nova is installed. It offers the features Nova's
    | own Fortify setup (Nova::fortify()) turns on, with the default
    | context's options; "features" overrides those options and turns on
    | "magic_link", "sessions" or "new_device_notification", which Fortify
    | doesn't have. "mail_links"
    | sets its mail links.
    |
    */

    'nova' => [
        'features' => [],
        'mail_links' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate limiting
    |--------------------------------------------------------------------------
    |
    | The package's limits, keyed by feature and then by what a limit counts
    | per: at most "max" requests (or failures) per "per_seconds" seconds. A
    | throttled request answers 429 with Retry-After, except a magic link
    | request, which answers as any other so it never reveals an account.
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
    | ("session", the cookie session or the access token) or a number of days
    | (1 up to "max_days"); with it, "remembered_days". No device stays
    | trusted longer than "max_days" after its last challenge.
    |
    | "access_token": "minutes" is an absolute lifetime (null = no limit) and
    | "idle_minutes" rejects a token that was not used for that long (null =
    | no idle limit).
    |
    | The "prune_after_*" values tell "model:prune" and "sanctum:prune-expired"
    | when to delete what is expired or used (null keeps audit entries).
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
    | header instead of a cookie: the bearer token after login, or the
    | challenge header before login. Fortify's challenge and password
    | confirmation flows run on it unchanged.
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
    | starts over. The "notification" mail (null sends none) tells the user.
    | The link in a magic link mail keeps working; a locked two-factor
    | challenge answers 429 with Retry-After.
    |
    | The password lock only stops new devices. Every completed login gives
    | the device a token, the "known_device.cookie" in session mode or
    | "known_device" in the answer, sent back as the "known_device.header",
    | in token mode. Such a device neither counts nor gets stopped, and it
    | skips the "login.per_email" limit, so nobody can lock the owner out.
    | Its token lasts "expiration.known_device.days" and ends when the
    | password changes. While the lock lasts, a login with the password from
    | a new device fails like a wrong password.
    |
    | Without a correct one, time starts over too: wrong ones count for
    | "reset_after_minutes" after the first one, and the doubling is
    | forgotten that long after a lock ends.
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
    | The model of the codes and links the package emails (magic links and
    | confirmation codes). Extend it to customize it.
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
    | The package writes security events (logins, two-factor authentication,
    | trusted devices, access tokens, sessions and passwords) to the
    | append-only "audit_logs" table. Entries never hold credentials. Extend
    | the "record_audit_log" action to send entries elsewhere too, such as to
    | a SIEM.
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
    | "session.cookie", which usually derives from APP_NAME. Pin it when the
    | document is committed, so every environment generates the same one.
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
    | "model:prune" for its prunable models (the emailed token, trusted device
    | and audit log models) to run daily.
    |
    */

    'schedule' => true,

];
