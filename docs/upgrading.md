# Upgrading

## From 0.2 to 0.3

0.3 is a breaking release. Work through these steps in order.

### 1. Config

The config is regrouped by what it sets: contexts with their features and mail links, `rate_limiting` and `expiration`. Republish it and carry your changes over; [Configuration](configuration.md#key-reference) lists every key:

```sh
php artisan vendor:publish --tag=authentication-config --force
```

The new features are off by default: `registration`, `email_verification`, `email_change` and `account_deletion`. Turn on the ones you want per context.

### 2. Migrations

Publish the new migrations and run them:

```sh
php artisan vendor:publish --tag=authentication-migrations
php artisan migrate
```

- `email_tokens` replaces `login_codes`. The package never drops a table of yours, so drop `login_codes` by hand once no login code is on its way (they last ten minutes), in a migration of your own: `Schema::dropIfExists('login_codes');`.
- `account_suspensions` is new.
- With integer keys nothing else changes. Apps with UUID or ULID keys set `morph_key_type` first: the morph columns of `trusted_devices` and `audit_logs` follow it, so change those columns by hand in a migration of your own.

### 3. Renamed classes

Login codes are magic links now. Replace in your code:

| 0.2 | 0.3 |
|---|---|
| `LoginCodes\Contracts\LoginCodeAuthenticatable`, `LoginCodes\AuthenticatesWithLoginCode` | `MagicLinks\Contracts\MagicLinkAuthenticatable`, `MagicLinks\AuthenticatesWithMagicLink` |
| `LoginCodes\Notifications\LoginCodeNotification` | `MagicLinks\Notifications\MagicLinkNotification` |
| `LoginCodes\Actions\CreateLoginCodeAction` | `MagicLinks\Actions\CreateMagicLinkAction` |
| `LoginCodes\Generators\*LoginCodeGenerator` | `MagicLinks\Generators\*MagicLinkCodeGenerator` |
| `LoginCodes\Actions\ConsumeLoginCodeAction`, `LoginCodes\Models\LoginCode` | none: `EmailTokens\Models\EmailToken`, consumed by the package |
| `Events\LoginCodeRequested` | `Events\MagicLinkRequested` |
| route `POST auth/login-code` | `POST auth/magic-link` |
| `TwoFactor\Exceptions\InvalidConfigurationException` | `Exceptions\InvalidConfigurationException`, which the lockout settings throw too |

### 4. Error codes and answers

Frontends that map `code` must know:

| Code | Status | Since |
|---|---|---|
| `magic_link_unavailable` | 403 | Replaces `login_code_unavailable`. |
| `identity_confirmation_required` | 423 | The package's own, on every route behind `authentication.confirmed`. A login within `auth.password_timeout` counts as a confirmation. |
| `email_unverified` | 403 | With `email_verification`: right credentials, unverified address; a new link was emailed. |
| `account_suspended` | 403 | Right credentials, suspended account; `ends_at` says until when. |

### 5. Frontend flows

See [Frontend](frontend.md) for each:

- The magic link mail links to a page of the frontend (`mail_links.magic_link.url`, by default `/login/{token}`), which posts `{ "token": "…" }` to `POST auth/login`. The typed code still works as the `password`.
- Sign-up (`POST auth/register`) always answers 202; the verification link logs the user in.
- Email change, its confirmation page and the "this wasn't me" page.
- Account deletion (`DELETE user`).
- A password reset logs the user out everywhere; a password change logs out every other session.

### 6. Nova

The package now hides Nova's main menu, global search, notification center and password panel while a user still has to set up two-factor authentication, and puts them back after every request (see [Nova](nova.md#during-the-two-factor-setup)). Remove the app code that did this:

- digizo: the `Nova::serving` closure in `app/Providers/NovaServiceProvider.php` that hides the menu, search and notifications, and `app/Nova/Middleware/RequireTwoFactorBeforePasswordUpdate.php` with its registration.
- Onbezorgd Ontslag: `RefreshNovaUserSecurityResponse`, which the package's reload of User Security replaces.

Add the new account actions to the user resource if you want them: `SuspendAccount`, `LiftSuspension` and `LogOutEverywhere`, with the `suspendAccount` and `logOutEverywhere` gates (see [Account suspension](account-suspension.md#nova)).
