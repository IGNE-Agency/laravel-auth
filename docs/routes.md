# Routes

With the default prefix `api`:

| Method | URI | Name |
|---|---|---|
| POST | `auth/login` | `authentication.login` |
| POST | `auth/logout` | `authentication.logout` |
| POST | `auth/magic-link` | `authentication.magic-link` |
| POST | `auth/register` | `authentication.register` |
| POST | `auth/verify-email` | `authentication.verification.verify` |
| POST | `auth/verify-email/resend` | `authentication.verification.send` |
| POST | `auth/email-change/confirm` | `authentication.email-change.confirm` |
| POST | `auth/email-change/revert` | `authentication.email-change.revert` |
| POST | `auth/two-factor-challenge` | `authentication.two-factor.challenge` |
| POST | `auth/forgot-password` | `authentication.password.email` |
| POST | `auth/reset-password` | `authentication.password.update` |
| GET | `user` | `authentication.user` |
| DELETE | `user` | `authentication.user.destroy` |
| PUT | `user/password` | `authentication.user-password.update` |
| PATCH | `user/email` | `authentication.user-email.update` |
| POST | `user/confirm-password` | `authentication.password.confirm.store` |
| GET | `user/confirmed-password-status` | `authentication.password.confirmation` |
| POST | `user/confirm-password/code` | `authentication.password.confirm.code` |
| POST, DELETE | `user/two-factor-authentication` | `authentication.two-factor.enable`, `.disable` |
| POST | `user/confirmed-two-factor-authentication` | `authentication.two-factor.confirm` |
| GET | `user/two-factor-qr-code`, `user/two-factor-secret-key` | `authentication.two-factor.qr-code`, `.secret-key` |
| GET, POST | `user/two-factor-recovery-codes` | `authentication.two-factor.recovery-codes`, `.regenerate-recovery-codes` |
| GET | `user/devices` | `authentication.devices.index` |
| DELETE | `user/devices/{trustedDevice}` | `authentication.devices.destroy` |
| GET | `user/sessions` | `authentication.sessions.index` |
| DELETE | `user/sessions/{session}`, `user/sessions` | `authentication.sessions.destroy`, `.destroy-others` |

The routes above are the default context's. Every other [context](contexts.md) gets the same routes under its own prefix, named `authentication.{context}.*`. A route exists only when its context offers its feature: the magic link and confirmation code routes `magic_link`, the sign-up route `registration`, the verification routes `email_verification`, the email change routes `email_change`, the account deletion route `account_deletion`, the password routes `password_reset` and `password_update`, the two-factor setup and device routes `two_factor`, and the session routes `sessions`. The two-factor challenge is always there, since a user who set two-factor authentication up is challenged in every context. The password reset and change routes run thin subclasses of Fortify's controllers that validate the input with `ResetPasswordRequest` and `UpdatePasswordRequest` first; the strength of a new password comes from the app's `Password::defaults()`.

The package throttles its own routes with its own named limiters, whatever Fortify's `limiters` config says:

| Limiter | Route | Limit |
|---|---|---|
| `authentication.login` | `auth/login`, `auth/verify-email` | `rate_limiting.login.per_email_and_ip` (5 a minute) and `per_email` (100 an hour, skipped by a [known device](password-lockout.md#known-devices)), the email address hashed; fires Laravel's `Lockout` event when hit |
| `authentication.password-confirmation` | `user/confirm-password` | `rate_limiting.password_confirmation.per_user` (5 a minute) |
| `authentication.password-update` | `user/password` | `rate_limiting.password_update.per_user` (5 a minute) |
| `authentication-magic-link` | `auth/magic-link` | `rate_limiting.magic_link.requests_per_email` and `requests_per_ip` |
| `authentication-registration` | `auth/register` | `rate_limiting.registration.per_ip` (5 a minute) and `per_email` (3 a minute); answers 202 like any sign-up |
| `authentication-email-verification` | `auth/verify-email/resend` | `rate_limiting.email_verification.resends_per_ip` and `resends_per_email`; answers 202 like any request |
| `authentication-email-change` | `user/email` | `rate_limiting.email_change.requests_per_user` (3 a minute) |
| `authentication-email-change-link` | `auth/email-change/confirm`, `auth/email-change/revert` | `rate_limiting.email_change.links_per_ip` (10 a minute) |
| `authentication-confirmation-code` | `user/confirm-password/code` | `rate_limiting.confirmation_code.requests_per_user` and `requests_per_ip` |
| `authentication-two-factor` | `auth/two-factor-challenge` | `rate_limiting.two_factor.per_challenge` (5 a minute) |
| `authentication-password-reset` | `auth/forgot-password` | `rate_limiting.password_reset.per_ip` (5 a minute) and `per_email` (3 a minute) |

A throttled request answers 429 with a `Retry-After` header. An app redefines a limiter with `RateLimiter::for()` in its own provider, which boots after the package's.

Protected routes of the app belong in the `web` or `api` middleware group, so the two-factor enforcement applies to them. Exempt a route only deliberately, through `contexts.default.features.two_factor.except` or `contexts.default.features.two_factor.except_setup`, `TwoFactorEnforcement::except()` or `exceptSetup()`, or `->withoutMiddleware(EnsureTwoFactorAuthenticated::class)`.
