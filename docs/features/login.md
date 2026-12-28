# Login and logout

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)
    - [Preparing the user model](#preparing-the-user-model)
    - [Session mode](#session-mode)
    - [Token mode](#token-mode)
    - [The current user](#the-current-user)
- [Access tokens](#access-tokens)
    - [Header sessions](#header-sessions)

## Introduction

The package registers JSON routes for login, logout and the current user, and runs Fortify's own controllers behind them. Every login goes through one credential check, registered with `Fortify::authenticateUsing`, so throttling, the [two-factor challenge](two-factor-authentication.md), the [lockout](lockout.md) and the [audit log](audit-log.md) always apply.

The same routes serve two kinds of clients, explained in [Session mode and token mode](../authentication-modes.md). The middleware stack decides which one a request is, never a header the client sends:

- **Session mode:** an SPA whose requests run through Sanctum's stateful stack logs in to a cookie session.
- **Token mode:** every other client gets an access token and sends it as a bearer token. A header session, keyed by the token (or by the `X-Auth-Challenge` header before login), lets Fortify's session-based flows run unchanged.

## Configuration

The routes are registered per [context](../contexts.md). `routes.enabled` turns them all off. `auth_resource` names the JSON resource `GET user` answers with; extend `AuthenticatableResource` to add fields of your own.

The login throttle is the package's own limiter, whatever Fortify's `limiters.login` says. Its limits live under `rate_limiting.login`.

## Usage

### Preparing the user model

A user logs in with a password when the model implements `PasswordAuthenticatable`. Use Sanctum's `HasApiTokens` for token mode:

```php
use Igne\Auth\Passwords\AuthenticatesWithPassword;
use Igne\Auth\Passwords\Contracts\PasswordAuthenticatable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

final class User extends Authenticatable implements PasswordAuthenticatable
{
    use AuthenticatesWithPassword, HasApiTokens;
}
```

Override `canAuthenticateWithPassword()` to narrow who may use a password. A user without one never can. Other ways in are [magic links](magic-links.md) and the [verification link](email-verification.md).

Never add a login route of your own: it would skip the throttle, the challenge and the audit log.

### Session mode

For an SPA on the same site as the API:

- call `$middleware->statefulApi()` in `bootstrap/app.php`;
- list the SPA's host and port in `SANCTUM_STATEFUL_DOMAINS`;
- set `SESSION_DOMAIN`, e.g. `.example.com`;
- publish the CORS config, set `supports_credentials` to `true` and allow the SPA's origin.

The SPA calls `GET /sanctum/csrf-cookie` first and sends every request with credentials and the `X-XSRF-TOKEN` header:

```ts
await http.get('/sanctum/csrf-cookie');

const { data } = await http.post('/api/auth/login', { email, password, remember: true });

if (data.two_factor) {
  // show the two-factor challenge
}
```

The browser keeps the session cookie and every device cookie the API sets; the SPA stores nothing. `POST auth/logout` ends the session.

### Token mode

```ts
const { data } = await http.post('/api/auth/login', {
  email,
  password,
  device_name: 'iPhone of Sam',
});

if (data.two_factor) {
  // post a code to /api/auth/two-factor-challenge with the X-Auth-Challenge: data.challenge header
} else {
  await secureStorage.set('token', data.token);
  await secureStorage.set('known_device', data.known_device);
}
```

Send `Authorization: Bearer <token>` from then on. Store the `known_device` token and send it back as `X-Known-Device` with every next login (see [Lockout](lockout.md#known-devices)). `POST auth/logout` revokes the current token.

### The current user

`GET user` returns the logged-in user. It always works for a logged-in user, also before the two-factor setup, so call it after login to decide where to go. Its fields drive the frontend; see the OpenAPI document for their values. A feature's fields are only there when the context offers it: `two_factor_enabled` and `two_factor_required` with two-factor authentication, `email_verified` with email verification.

## Access tokens

Access tokens come from the issuer in `tokens.issuer`, which implements `IssuesAccessTokens`. `expiration.access_token.minutes` is an absolute lifetime, and `idle_minutes` rejects a token that wasn't used for that long; `null` turns either off.

Passport isn't supported yet. A Passport issuer would implement `IssuesAccessTokens`, and would need its own equivalent of the idle lifetime and of the trust bound to an access token, which hook into Sanctum's token model.

### Header sessions

A token client gets a server-side session identified by a header instead of a cookie, so Fortify's challenge and password confirmation flows run unchanged. After login it is keyed by the access token; before login, `header_sessions.challenge_header` carries its ID. The sessions live in `header_sessions.cache_store` (`null` is the default store), and `expiration.header_session` sets how long they last.

