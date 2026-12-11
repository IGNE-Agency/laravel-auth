# Configuration

`config/authentication.php` groups its keys by what they set: the parts of the app users log in to (`contexts`), each with the features it offers and where its mails link to, how often something may happen (`rate_limiting`) and how long things last (`expiration`). Inside each group, the keys are the features. See [Contexts](contexts.md).

## Key reference

| Key | Default | Sets |
|---|---|---|
| `routes.enabled` | `true` | Whether the package registers its routes. |
| `contexts.{name}.prefix` | `'api'` | The prefix of the context's routes. |
| `contexts.{name}.middleware` | `['api']` | The middleware of the context's routes, next to `AcceptJson`. |
| `contexts.{name}.session_guard`, `.api_guard` | `'web'`, `'sanctum'` | The guard Fortify logs in on (and Sanctum's session guard), and the guard of API requests. |
| `contexts.{name}.password_broker` | `null` | The password broker of resets; `null` keeps `fortify.passwords`. |
| `contexts.{name}.session_cookie` | `null` | The session cookie on the context's routes; `null` keeps `session.cookie`. |
| `contexts.{name}.features.{feature}` | all on in `default` | Whether the context offers the feature (`true` or its options) or not (`false` or left out): `magic_link`, `two_factor`, `password_reset`, `password_update`, `sessions`. |
| `contexts.{name}.features.two_factor.confirm`, `.confirm_password` | `true`, `true` | Fortify's `confirm` and `confirmPassword` options of its two-factor feature. |
| `auth_resource` | `AuthenticatableResource` | The resource `GET user` answers with. |
| `contexts.{name}.features.magic_link.code.length` | `6` | The number of characters of an emailed code. |
| `contexts.{name}.features.magic_link.code.generator` | `NumericMagicLinkCodeGenerator` | The class that generates the codes (`MagicLinkCodeGenerator`). |
| `contexts.{name}.features.magic_link.code.max_attempts` | `5` | Attempts one code takes before it stops working. |
| `contexts.{name}.features.magic_link.only_one_active_per_user` | `true` | Whether a new code ends the user's earlier ones. |
| `contexts.{name}.features.magic_link.notification`, `.actions.create_magic_link` | the package's | The mail and the action that creates and sends a magic link or confirmation code. |
| `contexts.{name}.features.two_factor.required` | `true` | Whether users must set up two-factor authentication before they can use the app. |
| `contexts.{name}.features.two_factor.device_trust.extend_on_use` | `false` | Whether each use of a remembered device extends its trust, up to `expiration.trusted_device.max_days` after the last challenge. |
| `contexts.{name}.features.two_factor.device_trust.cookie`, `.header` | `two_factor_device`, `X-Two-Factor-Device` | Where a remembered device sends its device token in session and token mode. |
| `contexts.{name}.features.two_factor.except`, `.except_setup` | `[]` | Route names or URI patterns that skip every two-factor check, or only the setup check. |
| `contexts.{name}.features.two_factor.reset_notification`, `.model` | the package's | The mail after a two-factor reset (`null` sends none) and the trusted device model. |
| `contexts.{name}.features.password_reset.notification` | `ResetPasswordNotification` | The password reset mail. |
| `contexts.{name}.features.registration` | off | Sign-up on `POST auth/register`; see [Sign-up and email verification](registration-and-email-verification.md). |
| `contexts.{name}.features.registration.account_exists_notification` | `AccountExistsNotification` | The mail to an address that signs up but has an account; `null` sends none. |
| `contexts.{name}.features.email_verification` | off | Email verification by link for `VerifiesEmail` users; unverified logins answer 403 `email_unverified`. |
| `contexts.{name}.features.email_verification.notification` | `VerifyEmailNotification` | The verification mail, constructed as `(string $url, CarbonInterface $expiresAt)`. |
| `contexts.{name}.features.email_change` | off | Email change with a confirmation link to the new address and a "this wasn't me" link to the old one; see [Email change](email-change.md). |
| `contexts.{name}.features.email_change.confirm_notification`, `.requested_notification` | `ConfirmEmailChangeNotification`, `EmailChangeRequestedNotification` | The mail to the new address and the one to the old address. |
| `contexts.{name}.features.account_deletion` | off | `DELETE user`, with the app's `DeletesAccounts` binding; see [Account deletion](account-deletion.md). |
| `contexts.{name}.mail_links.magic_link.url` | `AUTH_MAGIC_LINK_URL`, else `APP_URL/login/{token}` | The frontend page the magic link mail links to; without it the mail holds the code only. It can't hold `{code}`. |
| `contexts.{name}.mail_links.magic_link.placeholders` | `['token']` | The placeholders filled in; the feature offers `{token}` and `{email}`. |
| `contexts.{name}.mail_links.email_verification.url` | `AUTH_EMAIL_VERIFICATION_URL`, else `APP_URL/verify-email/{token}` | The frontend page the verification mail links to. Needed with `email_verification`. |
| `contexts.{name}.mail_links.email_verification.placeholders` | `['token']` | The placeholders filled in; the feature offers `{token}` and `{email}`. |
| `contexts.{name}.mail_links.email_change.url`, `.revert_url` | `AUTH_EMAIL_CHANGE_URL`, else `APP_URL/email-change/confirm/{token}`; `AUTH_EMAIL_CHANGE_REVERT_URL`, else `APP_URL/email-change/revert/{token}` | The frontend pages the confirmation and "this wasn't me" links open. Needed with `email_change`; the feature offers `{token}`. |
| `contexts.{name}.mail_links.password_reset.url` | `AUTH_PASSWORD_RESET_URL` | The frontend page the reset mail links to; without it, Laravel's `password.reset` route. |
| `contexts.{name}.mail_links.password_reset.placeholders` | `['token', 'email']` | The placeholders filled in; the feature offers `{token}` and `{email}`. |
| `morph_key_type` | `'int'` | The key type of the models that log in (`'int'`, `'uuid'` or `'ulid'`), for the morph columns of the package's migrations. Contexts of more than one model need `'uuid'` or `'ulid'`. |
| `nova.features`, `nova.mail_links` | `[]` | The Nova context's feature options, over the default context's, and its mail links. Nova's own Fortify setup turns `two_factor`, `password_reset` and `password_update` on; listing `magic_link` or `sessions` turns those on. |
| `rate_limiting.login.per_email_and_ip` | 5 per 60 s | Login attempts per email address and IP address. |
| `rate_limiting.password_confirmation.per_user` | 5 per 60 s | Identity confirmations per user. |
| `rate_limiting.password_update.per_user` | 5 per 60 s | Password changes per user. |
| `rate_limiting.password_reset.per_ip`, `.per_email` | 5 and 3 per 60 s | Reset link requests per IP address and per email address. |
| `rate_limiting.magic_link.requests_per_email`, `.requests_per_ip` | 3 and 10 per 60 s | Magic link requests per email address and per IP address. |
| `rate_limiting.registration.per_ip`, `.per_email` | 5 and 3 per 60 s | Sign-ups per IP address and per email address. |
| `rate_limiting.email_verification.resends_per_ip`, `.resends_per_email` | 10 and 3 per 60 s | Verification link requests per IP address and per email address. |
| `rate_limiting.email_change.requests_per_user`, `.links_per_ip` | 3 and 10 per 60 s | Email change requests per user, and confirmation and revert links per IP address. |
| `rate_limiting.confirmation_code.requests_per_user`, `.requests_per_ip` | 3 and 10 per 60 s | Confirmation code requests per user and per IP address. |
| `rate_limiting.two_factor.per_challenge` | 5 per 60 s | Two-factor codes per pending challenge. |
| `expiration.magic_link.minutes` | `10` | How long a magic link or confirmation code works. |
| `expiration.email_verification.minutes` | `1440` (a day) | How long a verification link works. |
| `expiration.email_change.minutes`, `.revert_days` | `1440` (a day), `7` | How long the confirmation link and the "this wasn't me" link work. |
| `expiration.email_token.prune_after_days` | `1` | When `model:prune` deletes expired and used emailed tokens. |
| `expiration.trusted_device.days` | `'session'` | How long a device stays trusted after the challenge: the cookie session or access token, or 1 to `max_days` days. |
| `expiration.trusted_device.remembered_days` | `30` | The same, when the user ticks "remember device". |
| `expiration.trusted_device.max_days` | `365` | The most days a device stays trusted after its last challenge. |
| `expiration.access_token.minutes` | `43200` (30 days) | The absolute lifetime of an access token; `null` for none. |
| `expiration.access_token.idle_minutes` | `null` | Rejects an access token unused for that long; `null` for no idle limit. |
| `expiration.access_token.prune_after_hours` | `24` | The `--hours` of the scheduled `sanctum:prune-expired`. |
| `expiration.header_session.minutes` | `SESSION_LIFETIME` (120) | The lifetime of a token client's header session, which holds state such as an identity confirmation. |
| `expiration.header_session.challenge_minutes` | `10` | How long a token client's two-factor challenge stays open. |
| `expiration.audit_log.prune_after_days` | `365` | How long audit entries are kept; `null` keeps them. |
| `tokens.issuer` | `SanctumAccessTokenIssuer` | The class that issues and revokes access tokens. |
| `header_sessions.challenge_header`, `.cache_store` | `X-Auth-Challenge`, `null` | The header of a pending challenge and the cache store of header sessions. |
| `lockout.max_failures`, `.minutes` | `10`, `15` | Wrong codes in a row that lock the method for the account (emailed codes, and two-factor codes with recovery codes), and the minutes of the first lock; each further lock doubles. |
| `lockout.cache_store` | `null` | The cache store of the lockout counters; it must survive a deploy and be shared by every server. |
| `lockout.notification` | `LockoutNotification` | The mail when a lock starts; `null` sends none. |
| `email_tokens.model` | `EmailToken` | The model of emailed codes and link tokens. |
| `audit.enabled`, `.model`, `.actions.record_audit_log` | `true`, the package's | Whether the audit log is on, its model and the action that records an entry. |
| `openapi.session_cookie` | `null` | The session cookie name in the OpenAPI document. |
| `schedule` | `true` | Whether the package schedules its daily pruning. |

Each `rate_limiting` entry is `['max' => …, 'per_seconds' => …]`, and every context counts apart. A cookie session lasts Laravel's own `session.lifetime` (`SESSION_LIFETIME`), and the identity confirmation window is Laravel's `auth.password_timeout`.

The provider validates `expiration.trusted_device` at boot and throws `InvalidConfigurationException` for a lifetime that isn't `'session'` or 1 to `max_days` days. Once the app booted it checks the contexts and throws a `LogicException` without a `default` context, for two contexts with the same prefix, for a guard or password broker that isn't defined, for a context whose guards use different models, and, when the contexts log in more than one model, for integer keys, an API guard without a user provider or two models sharing a password reset table, and for a magic link URL that holds `{code}`. A `mail_links` entry that lists a placeholder its feature doesn't offer throws a `LogicException` when the mail is built. On the package's routes the context sets Fortify's `guard`, `passwords`, `features`, two-factor options and login limiter; the rest of `config/fortify.php` (such as `username` and `lowercase_usernames`), and Fortify's features on the app's own routes, stay the app's.

Everything the package sends to users is a notification named in the config (the context's `features.magic_link.notification`, `features.two_factor.reset_notification` and `features.password_reset.notification`, and `lockout.notification`). Swap one for a notification of your own with the same constructor. The strings are in the `authentication::messages` translations (publish tag `authentication-lang`). See [Mails](mails.md).

## Upgrading from 0.2

0.3 regrouped the keys. Republish the config (`php artisan vendor:publish --tag=authentication-config --force`) and carry your changes over:

| 0.2 key | 0.3 key |
|---|---|
| `login_codes.default_expires_in_minutes` | `expiration.magic_link.minutes` |
| `login_codes.code_length`, `.code_generator`, `.max_attempts_per_code` | `contexts.{name}.features.magic_link.code.length`, `.generator`, `.max_attempts` |
| `login_codes.only_one_active_login_code_per_user` | `contexts.{name}.features.magic_link.only_one_active_per_user` |
| `login_codes.rate_limit_attempts` | `lockout.max_failures`, `.minutes` (a lockout now, not a rate limit) |
| `login_codes.rate_limit_requests` | `rate_limiting.magic_link.requests_per_email`, `.requests_per_ip` and `rate_limiting.confirmation_code.*` |
| `login_codes.link_url` (`AUTH_LOGIN_CODE_URL`) | `contexts.{name}.mail_links.magic_link.url` (`AUTH_MAGIC_LINK_URL`) |
| `login_codes.model` | `email_tokens.model` (the `login_codes` table is now `email_tokens`) |
| `login_codes.notification`, `.actions.create_login_code` | `contexts.{name}.features.magic_link.notification`, `.actions.create_magic_link` |
| `login_codes.actions.consume_login_code` | none: the package consumes emailed tokens itself |
| `two_factor.device_trust.expires_in_days`, `.remember_expires_in_days` | `expiration.trusted_device.days`, `.remembered_days` |
| other `two_factor.*` | `contexts.{name}.features.two_factor.*` |
| `tokens.expires_in_minutes`, `.idle_expires_in_minutes` | `expiration.access_token.minutes`, `.idle_minutes` |
| `header_sessions.lifetime_minutes`, `.challenge_lifetime_minutes` | `expiration.header_session.minutes`, `.challenge_minutes` |
| `passwords.reset_url` | `contexts.{name}.mail_links.password_reset.url` |
| `passwords.reset_notification` | `contexts.{name}.features.password_reset.notification` |
| `audit.prune_after_days` | `expiration.audit_log.prune_after_days` |
| `routes.prefix`, `routes.middleware` | `contexts.default.prefix`, `.middleware` |
| Fortify's `resetPasswords`, `updatePasswords` and `twoFactorAuthentication` features and options, for the package's routes | `contexts.default.features.password_reset`, `.password_update`, `.two_factor` (with `confirm` and `confirm_password`) |
