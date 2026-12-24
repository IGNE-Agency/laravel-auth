# Sessions and devices

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)
    - [Listing and revoking](#listing-and-revoking)
    - [Logging out everywhere](#logging-out-everywhere)

## Introduction

Users see where they are logged in and end it themselves: their cookie sessions, their access tokens and the [trusted devices](two-factor-authentication.md#trusted-devices) that skip the two-factor challenge. Revoking needs a recent [identity confirmation](identity-confirmation.md). The session or token of the request itself can't be revoked there (403 `current_session`): logging out ends it.

Revoking a cookie session also cycles the user's remember token, so a "remember me" cookie can't log the browser back in.

## Configuration

Turn the session routes on with `features.sessions` in a [context](../contexts.md). The device routes come with `features.two_factor`.

Cookie sessions can only be listed and deleted with Laravel's `database` session driver. With another driver, only access tokens, trusted devices and the remember token are ended.

## Usage

### Listing and revoking

```http
GET    /api/user/sessions
DELETE /api/user/sessions/{id}
DELETE /api/user/sessions            (every other session)
GET    /api/user/devices
DELETE /api/user/devices/{id}
```

Each list marks the request's own row with `is_current`; hide its revoke button.

### Logging out everywhere

`LogOutEverywhere` ends every cookie session, access token and trusted device of a user, cycles the remember token, and ends the request's own session when it belongs to that user. The package uses it after a password reset, an email change revert, a two-factor reset, a suspension and an account deletion. Use it from your own code too:

```php
use Igne\Auth\Sessions\Actions\LogOutEverywhere;

app(LogOutEverywhere::class)->execute($user, 'admin_logout');
```

The reason ends up on the revocation [events](../events.md) and in the [audit log](audit-log.md).
