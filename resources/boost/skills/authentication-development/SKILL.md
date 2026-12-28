---
name: authentication-development
description: 'ACTIVATE when the user works on authentication through igne-agency/laravel-auth: login (password or emailed magic links), the two-factor challenge, trusted devices, two-factor enforcement and its 403 codes, password confirmation, password reset, access tokens and their lifetimes, header sessions (X-Auth-Challenge, X-Two-Factor-Device), the devices and sessions endpoints, the security audit log, or the auth OpenAPI schemas. Activate when the user mentions PasswordAuthenticatable, MagicLinkAuthenticatable, TwoFactorAuthenticatable, AuthenticateCredentials, ConfirmIdentity, EnsureTwoFactorAuthenticated, TwoFactorEnforcement, DeviceTrust, IssuesAccessTokens, AuditLog, config/authentication.php, or routes named authentication.*. Also activate when adding protected routes, choosing names for auth or authorization concepts (identity, provider, space, role, permission, scope), or sending auth mails. Do NOT activate for Socialite or non-auth Laravel features.'
license: MIT
metadata:
  author: igne-agency
---

# IGNE Authentication Development

`igne-agency/laravel-auth` is a headless authentication package on Fortify and Sanctum. It registers JSON routes (prefix `api`) that run Fortify's own controllers for two kinds of clients:

- **Session mode:** an SPA whose requests run through Sanctum's stateful stack logs in to its cookie session.
- **Token mode:** every other client gets an access token from the same login route. A header session (keyed by the token, or by `X-Auth-Challenge` before login) lets Fortify's session-based flows run unchanged.

The middleware stack decides the mode (`Igne\Auth\Http\Channel`), never a header the client sends.

## Documentation

- `vendor/igne-agency/laravel-auth/README.md` covers install and links the docs. Each feature has its own doc in `vendor/igne-agency/laravel-auth/docs/features`: what it does, its configuration and an implementation example. Rare cases are in `docs/edge-cases.md`.
- `vendor/igne-agency/laravel-auth/docs/glossary.md` defines the concepts, and `docs/concepts.md` explains what the package builds of them, naming and authorization layers.
- `vendor/igne-agency/laravel-auth/docs/frontend.md` is the guide for frontend developers; request and response shapes come from the OpenAPI document.
- `config/authentication.php` holds the defaults; each section points to its doc in `vendor/igne-agency/laravel-auth/docs/`. Fortify's own options stay in `config/fortify.php`.
- Use `search-docs` for Fortify and Sanctum behaviour the package builds on.

## Usage

- **Routes:** run `php artisan route:list --name=authentication` to see the package routes.
- **Authenticatable contracts:** `Igne\Auth\Passwords\Contracts\PasswordAuthenticatable`, `Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable`, `Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable`.
- **Credential check:** `Igne\Auth\Login\AuthenticateCredentials`, registered with `Fortify::authenticateUsing`. It checks the password, else consumes a magic link, and records the factors in the `authentication.methods` request attribute.
- **Identity confirmation:** `Igne\Auth\IdentityConfirmation\ConfirmIdentity`, registered with `Fortify::confirmPasswordsUsing`, takes the strongest factor the user has: password, else TOTP code, else an emailed code. Every explicit login (password, emailed code, the two-factor challenge or a step-up) also records a confirmation; the `authentication.confirmed` middleware (`EnsureIdentityConfirmed`) checks it against `auth.password_timeout`.
- **Two-factor enforcement:** `Igne\Auth\TwoFactor\Http\Middleware\EnsureTwoFactorAuthenticated` is appended to the `web` and `api` groups. Exemptions and responders live on `Igne\Auth\TwoFactor\TwoFactorEnforcement`.
- **Tokens:** `Igne\Auth\Tokens\Contracts\IssuesAccessTokens` (default `SanctumAccessTokenIssuer`), set in `tokens.issuer`.
- **Audit:** `Igne\Auth\Audit\Listeners\AuditEventSubscriber` writes `Igne\Auth\Audit\AuditEvent` entries through `audit.actions.record_audit_log` to `Igne\Auth\Audit\Models\AuditLog`.
- **Errors:** package errors are `{message, code}` with a code from `Igne\Auth\Http\ErrorCode`; a missing identity confirmation answers 423 `identity_confirmation_required`.
- **Logging out everywhere:** `Igne\Auth\Sessions\Actions\LogOutEverywhere` ends every session, access token and trusted device of a user.
- **OpenAPI:** with Scramble installed, `Igne\Auth\OpenApi\Scramble\ScrambleIntegration` documents the package routes in the app's default API, from the explicit schemas in `Igne\Auth\OpenApi\Schemas\AuthenticationOperations` (keyed by route name).

## Workflows

### Let an authenticatable model log in

```
- [ ] Implement PasswordAuthenticatable with the AuthenticatesWithPassword trait, and use Sanctum's HasApiTokens
- [ ] For emailed codes, implement MagicLinkAuthenticatable with the AuthenticatesWithMagicLink trait (the model must be Notifiable)
- [ ] Override canAuthenticateWithMagicLink() when only some users may use codes (e.g. `return $this->password === null;`)
- [ ] For 2FA, enable Fortify's twoFactorAuthentication feature, implement TwoFactorAuthenticatable with the InteractsWithTwoFactorAuthentication trait, which includes Fortify's TwoFactorAuthenticatable
- [ ] Override requiresTwoFactorAuthentication() when not every user must set 2FA up (default: two_factor.required)
- [ ] Publish and run the package migrations (authentication-migrations) and Sanctum's
```

### Add a protected route

```
- [ ] Register it in the api (or web) group, behind auth:sanctum, so EnsureTwoFactorAuthenticated applies
- [ ] Authorize the general action on the route (can: middleware or Gate), the model in a Policy, and filter lists with a query scope
- [ ] Only exempt it from 2FA on purpose: TwoFactorEnforcement::except()/exceptSetup(), two_factor.except/except_setup, or ->withoutMiddleware(EnsureTwoFactorAuthenticated::class)
- [ ] Put sensitive changes behind authentication.confirmed (423 identity_confirmation_required until the user logged in or confirmed recently)
- [ ] Test the 403 two_factor_setup_required and two_factor_required answers, not only the happy path
```

### Change what users receive

```
- [ ] Extend or replace the notification named next to its feature in config/authentication.php
- [ ] Keep the constructor of the notification it replaces
- [ ] Set the context's mail_links to link to frontend pages
- [ ] Override strings in lang/vendor/authentication (tag authentication-lang): messages.php, errors.php, validation.php, mails.php, auth.php
```

### Record a security event

```
- [ ] Dispatch the matching event from the feature's Events namespace (e.g. Igne\Auth\Sessions\Events\SessionRevoked) (or let Laravel's or Fortify's auth event fire); the subscriber writes the entry
- [ ] Never store credentials, raw session ids or tokens; identify sessions and tokens by AuditEventSubscriber::hashCredential()
- [ ] Never update or delete audit_logs rows; model:prune removes old ones
- [ ] To send entries elsewhere too (e.g. a SIEM), extend RecordAuditLogAction and set audit.actions.record_audit_log
```

### Change a package route

Package routes change in the package's own repository (`IGNE-Agency/laravel-auth`), never in `vendor`.

```
- [ ] Keep it pointed at Fortify's controller when Fortify has one
- [ ] Give it an explicit schema in src/OpenApi/Schemas (AuthenticationOperations, keyed by route name); code that calls Scramble stays in src/OpenApi/Scramble
- [ ] End every HTTP test of the route with ->assertMatchesOpenApi('<route name>'); when it fails, fix the schema or the response, not the assertion
- [ ] Refresh the spec snapshot of tests/OpenApi/SpecTest.php with composer openapi and review its diff
- [ ] Run composer lint, composer analyse and composer test
```

### Update the package in an app

```
- [ ] composer update igne-agency/laravel-auth; while the package is 0.x, a new minor version can break, so read its release notes before raising the constraint
- [ ] Export the app's committed OpenAPI document again (php artisan scramble:export, or the app's composer script for it), so its stale-check test passes
- [ ] Let php artisan boost:update run (IGNE apps run it in Composer's post-update-cmd), so this guideline and skill follow the package
```

## Client flows

**Session mode (SPA):** `GET /sanctum/csrf-cookie`, then `POST /api/auth/login` with `email` and `password` (the password or the code from a magic link mail). The answer is `{two_factor: false}`, or `{two_factor: true}` followed by `POST /api/auth/two-factor-challenge` with `code` or `recovery_code` and optionally `remember_device`. A remembered device gets the `two_factor_device` cookie.

**Token mode:** `POST /api/auth/login` (optionally `device_name`) answers `{two_factor: false, token, expires_at, known_device}`, or `{two_factor: true, challenge}`. Send the challenge back in `X-Auth-Challenge` to `POST /api/auth/two-factor-challenge`, which answers `{token, expires_at, device_token, known_device}`. Send `Authorization: Bearer <token>` afterwards, the device token in `X-Two-Factor-Device` at the next login to skip the challenge, and the latest `known_device` in `X-Known-Device` so a password lockout only stops new devices and, with the opt-in `new_device_notification` feature, the login doesn't mail the user about a new device. A magic link's code and link only log in on the device that asked for them: send `device` from the `POST /api/auth/magic-link` answer as `X-Magic-Link-Device` (session mode uses a cookie); another device gets 403 `magic_link_other_device`.

**Step-up:** a logged-in user who gets 403 `two_factor_required` posts a code to the challenge route with their session or bearer token; token mode answers `{device_token}`.

## Testing

- A user who must set up 2FA gets 403 `two_factor_setup_required` on almost every route. For tests not about 2FA, give the user confirmed 2FA and trust the session with `DeviceTrust::trustSession()`, or set `authentication.contexts.default.features.two_factor.required` to `false`.
- Assert audit entries through `AuditLog` (`event`, actor, subject, `channel`, `auth_methods`), or swap `audit.actions.record_audit_log` for a recording fake.

## Gotchas

- `Fortify::authenticateUsing` runs twice per login for users without 2FA; `AuthenticateCredentials` memoizes, so never consume codes or count attempts outside it.
- Sessions are only listed with the `database` session driver. Revoking a cookie session cycles the remember token.
- Device trust for `'session'` lives in the cookie session in session mode and never shows in `GET /api/user/devices`.
- The audit actor is the request's authenticated user, else the event's user for their own actions, else null (system actions).
- After a challenge, `login.succeeded` shows only `["totp"]` (or `["recovery_code"]`); the first factor is on the earlier `two_factor.challenged` entry.
- Bulk query updates and deletes bypass the audit log's immutability guard. `request_id` is only set for HTTP requests.
- A Composer `conflict` blocks Scramble versions the package doesn't support, because Scramble's extension API changes between 0.x releases.
