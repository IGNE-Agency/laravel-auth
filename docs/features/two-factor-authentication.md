# Two-factor authentication

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)
    - [Preparing the user model](#preparing-the-user-model)
    - [Passing the challenge](#passing-the-challenge)
        - [Session mode](#session-mode)
        - [Token mode](#token-mode)
    - [Setting it up](#setting-it-up)
    - [Stepping up](#stepping-up)
- [Enforcement](#enforcement)
- [Trusted devices](#trusted-devices)
- [Recovery codes](#recovery-codes)
- [Resetting a user's two-factor authentication](#resetting-a-users-two-factor-authentication)

## Introduction

Users can protect their account with Fortify's TOTP two-factor authentication. The challenge is asked per device: a device that passed it is trusted for a while and skips it. A user who set it up is challenged in every context, also one without the feature.

## Configuration

`features.two_factor` in a [context](../contexts.md) offers the setup and management routes. Options that need some context:

- `required`: users must set up two-factor authentication before they can use the app. Override `requiresTwoFactorAuthentication()` on the model to decide per user.
- `confirm` and `confirm_password`: Fortify's options of the same name.
- `device_trust`: where a remembered device sends its device token (`cookie` in session mode, `header` in token mode), and whether each use extends its trust (`extend_on_use`).
- `except` and `except_setup`: route names or URI patterns that skip every check, or only the setup check.
- `recovery_codes`: the generator and length of the recovery codes.
- `reset_notification`: the mail after a [reset](#resetting-a-users-two-factor-authentication); `null` sends none.

How long a device stays trusted is set under `expiration.trusted_device`.

## Usage

### Preparing the user model

Publish Fortify's migrations for the two-factor columns, unless the users table has them:

```bash
php artisan vendor:publish --tag=fortify-migrations
php artisan migrate
```

```php
use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Igne\Auth\TwoFactor\InteractsWithTwoFactorAuthentication;

final class User extends Authenticatable implements TwoFactorAuthenticatable
{
    use InteractsWithTwoFactorAuthentication;
}
```

The trait includes Fortify's own `TwoFactorAuthenticatable` trait.

### Passing the challenge

A login on an untrusted device answers `"two_factor": true`. Post a code from the authenticator app, or a `recovery_code`. How the challenge finds the waiting login, and where the device keeps its trust, depends on the [mode](../authentication-modes.md).

#### Session mode

The session cookie carries the waiting login:

```http
POST /api/auth/two-factor-challenge
{ "code": "123456", "remember_device": true }
```

It answers 204. When the trust outlasts the session, the browser gets the `device_trust.cookie` cookie and sends it with every next login. Nothing to build.

#### Token mode

The login answer holds a `challenge`. Send it in the `X-Auth-Challenge` header:

```ts
const { data } = await http.post('/api/auth/two-factor-challenge', { code, remember_device: true }, {
  headers: { 'X-Auth-Challenge': challenge },
});

await secureStorage.set('token', data.token);
await secureStorage.set('known_device', data.known_device);

if (data.device_token) {
  await secureStorage.set('two_factor_device', data.device_token);
}
```

When the trust outlasts the access token, the answer holds a `device_token`. Send it back as the `device_trust.header` header with every next login to skip the challenge.

### Setting it up

The setup routes are Fortify's: enable, show the QR code and secret key, confirm with a code, then show the recovery codes once. They need a recent [identity confirmation](identity-confirmation.md). The OpenAPI document lists them.

### Stepping up

A logged-in user on a device whose trust ended gets 403 `two_factor_required`. They post a code to the same challenge route, with their session cookie or bearer token and without `X-Auth-Challenge`, in both modes. Then retry the request.

## Enforcement

`EnsureTwoFactorAuthenticated` runs in the `web` and `api` middleware groups, right after authentication, on the app's own routes too. It answers 403 `two_factor_setup_required` or `two_factor_required`. Keep protected routes in those groups, and exempt a route only on purpose:

```php
use Igne\Auth\TwoFactor\TwoFactorEnforcement;

// AppServiceProvider::boot()
app(TwoFactorEnforcement::class)->except('health');
app(TwoFactorEnforcement::class)->exceptSetup('billing.*');
```

`TwoFactorEnforcement::respondUsing()` registers a `RespondsToMissingTwoFactor` responder, for screens of your own that should redirect instead of answering JSON.

## Trusted devices

Without "remember device", trust lasts `expiration.trusted_device.days`: `'session'` (the cookie session or the access token) or a number of days. With it, trust lasts `remembered_days`. A device never stays trusted longer than `max_days` after its last challenge. Users list and remove their devices on the [sessions and devices](sessions-and-devices.md) routes.

## Recovery codes

Each code works once instead of a code from the app. The default generator makes readable codes in two halves, without characters that look alike, such as `K7MX-Q2PR`. The challenge accepts them in any case and with spaces around them. A generator of your own implements `RecoveryCodeGenerator`. Codes made earlier keep working until the user replaces them.

## Resetting a user's two-factor authentication

When a user lost their authenticator:

```bash
php artisan authentication:two-factor:reset {user} --context=admin
```

Or from code:

```php
app(\Igne\Auth\TwoFactor\Actions\ResetTwoFactorAuthentication::class)($user, $admin);
```

It turns two-factor authentication off, [logs the user out everywhere](sessions-and-devices.md#logging-out-everywhere) and sends the `reset_notification` mail. The user sets it up again at their next login.
