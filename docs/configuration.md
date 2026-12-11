# Configuration

`config/authentication.php` groups its keys by what they set: how each feature behaves (`features`), where the mails link to (`mail_links`), how often something may happen (`rate_limiting`) and how long things last (`expiration`). Inside each group, the keys are the features.

## Key reference

| Key | Default | Sets |
|---|---|---|
| `routes.enabled` | `true` | Whether the package registers its routes. |
| `routes.prefix` | `'api'` | The prefix of every package route. |
| `routes.middleware` | `['api']` | The middleware of every package route, next to `AcceptJson`. |
| `auth_resource` | `AuthenticatableResource` | The resource `GET user` answers with. |
| `features.magic_link.code.length` | `6` | The number of characters of an emailed code. |
| `features.magic_link.code.generator` | `NumericMagicLinkCodeGenerator` | The class that generates the codes (`MagicLinkCodeGenerator`). |
| `features.magic_link.code.max_attempts` | `5` | Wrong attempts one code takes before it stops working. |
| `features.magic_link.only_one_active_per_user` | `true` | Whether a new code ends the user's earlier ones. |
| `features.magic_link.model`, `.notification`, `.actions` | the package's | The model, the mail and the create and consume actions. |
| `features.two_factor.required` | `true` | Whether users must set up two-factor authentication before they can use the app. |
| `features.two_factor.device_trust.extend_on_use` | `false` | Whether each use of a remembered device extends its trust, up to `expiration.trusted_device.max_days` after the last challenge. |
| `features.two_factor.device_trust.cookie`, `.header` | `two_factor_device`, `X-Two-Factor-Device` | Where a remembered device sends its device token in session and token mode. |
| `features.two_factor.except`, `.except_setup` | `[]` | Route names or URI patterns that skip every two-factor check, or only the setup check. |
| `features.two_factor.reset_notification`, `.model` | the package's | The mail after a two-factor reset (`null` sends none) and the trusted device model. |
| `features.password_reset.notification` | `ResetPasswordNotification` | The password reset mail. |
| `mail_links.magic_link.url` | `AUTH_MAGIC_LINK_URL` | The frontend page the magic link mail links to; without it the mail holds the code only. |
| `mail_links.magic_link.placeholders` | `['email', 'code']` | The placeholders filled in; the feature offers `{email}` and `{code}`. |
| `mail_links.password_reset.url` | `AUTH_PASSWORD_RESET_URL` | The frontend page the reset mail links to; without it, Laravel's `password.reset` route. |
| `mail_links.password_reset.placeholders` | `['token', 'email']` | The placeholders filled in; the feature offers `{token}` and `{email}`. |
| `rate_limiting.login.per_email_and_ip` | 5 per 60 s | Login attempts per email address and IP address. |
| `rate_limiting.password_confirmation.per_user` | 5 per 60 s | Identity confirmations per user. |
| `rate_limiting.password_update.per_user` | 5 per 60 s | Password changes per user. |
| `rate_limiting.password_reset.per_ip`, `.per_email` | 5 and 3 per 60 s | Reset link requests per IP address and per email address. |
| `rate_limiting.magic_link.requests_per_email`, `.requests_per_ip` | 3 and 10 per 60 s | Magic link requests per email address and per IP address. |
| `rate_limiting.magic_link.failures_per_user` | 20 per 3600 s | Wrong codes per user, across codes. |
| `rate_limiting.confirmation_code.requests_per_user`, `.requests_per_ip` | 3 and 10 per 60 s | Confirmation code requests per user and per IP address. |
| `rate_limiting.two_factor.per_challenge` | 5 per 60 s | Two-factor codes per pending challenge. |
| `expiration.magic_link.minutes` | `10` | How long an emailed code works. |
| `expiration.magic_link.prune_after_days` | `1` | When `model:prune` deletes expired and used codes. |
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
| `audit.enabled`, `.model`, `.actions.record_audit_log` | `true`, the package's | Whether the audit log is on, its model and the action that records an entry. |
| `openapi.session_cookie` | `null` | The session cookie name in the OpenAPI document. |
| `schedule` | `true` | Whether the package schedules its daily pruning. |

Each `rate_limiting` entry is `['max' => …, 'per_seconds' => …]`. A cookie session lasts Laravel's own `session.lifetime` (`SESSION_LIFETIME`), and the identity confirmation window is Laravel's `auth.password_timeout`.

The provider validates `expiration.trusted_device` at boot and throws `InvalidConfigurationException` for a lifetime that isn't `'session'` or 1 to `max_days` days. A `mail_links` entry that lists a placeholder its feature doesn't offer throws a `LogicException` when the mail is built. Fortify's own options stay in `config/fortify.php`.

Everything the package sends to users is a notification named in the config (`features.magic_link.notification`, `features.two_factor.reset_notification`, `features.password_reset.notification`). Swap one for a notification of your own with the same constructor. The strings are in the `authentication::messages` translations (publish tag `authentication-lang`). See [Mails](mails.md).

## Upgrading from 0.2

0.3 regrouped the keys. Republish the config (`php artisan vendor:publish --tag=authentication-config --force`) and carry your changes over:

| 0.2 key | 0.3 key |
|---|---|
| `login_codes.default_expires_in_minutes` | `expiration.magic_link.minutes` |
| `login_codes.code_length`, `.code_generator`, `.max_attempts_per_code` | `features.magic_link.code.length`, `.generator`, `.max_attempts` |
| `login_codes.only_one_active_login_code_per_user` | `features.magic_link.only_one_active_per_user` |
| `login_codes.rate_limit_attempts` | `rate_limiting.magic_link.failures_per_user` |
| `login_codes.rate_limit_requests` | `rate_limiting.magic_link.requests_per_email`, `.requests_per_ip` and `rate_limiting.confirmation_code.*` |
| `login_codes.link_url` (`AUTH_LOGIN_CODE_URL`) | `mail_links.magic_link.url` (`AUTH_MAGIC_LINK_URL`) |
| `login_codes.model`, `.notification`, `.actions` | `features.magic_link.model`, `.notification`, `.actions` |
| `two_factor.device_trust.expires_in_days`, `.remember_expires_in_days` | `expiration.trusted_device.days`, `.remembered_days` |
| other `two_factor.*` | `features.two_factor.*` |
| `tokens.expires_in_minutes`, `.idle_expires_in_minutes` | `expiration.access_token.minutes`, `.idle_minutes` |
| `header_sessions.lifetime_minutes`, `.challenge_lifetime_minutes` | `expiration.header_session.minutes`, `.challenge_minutes` |
| `passwords.reset_url` | `mail_links.password_reset.url` |
| `passwords.reset_notification` | `features.password_reset.notification` |
| `audit.prune_after_days` | `expiration.audit_log.prune_after_days` |
