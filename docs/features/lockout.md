# Lockout

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Known devices](#known-devices)
    - [Session mode](#session-mode)
    - [Token mode](#token-mode)
- [What the user sees](#what-the-user-sees)

## Introduction

Guessing at an account is stopped per account, from every IP address. Emailed codes, two-factor codes (authenticator and recovery codes together) and passwords each lock after too many wrong ones in a row. Each further lock lasts longer. A correct one starts the count over, and so does time. The user gets a mail when a lock starts, and the [audit log](audit-log.md) records it.

The password lock and the per-email login limit only stop **new devices**, so nobody can lock the owner out of the devices they already use.

## Configuration

After `lockout.max_failures` wrong ones in a row, the method locks for `minutes`; each further lock lasts twice as long. Wrong ones count for `reset_after_minutes` after the first one, and the doubling is forgotten that long after a lock ends. `notification` is the mail when a lock starts (`null` sends none). The counters live in `lockout.cache_store`: use a store that survives a deploy and that every server shares, such as Redis or the database, never `array`. The same store holds the lock that checks one two-factor code of an account at a time, so it must support locks.

## Known devices

A device becomes known once the account completes a login on it. It then holds a known-device token. Where it keeps it depends on the [mode](../authentication-modes.md).

A known device neither counts towards the password lock nor gets stopped by it, and it skips the per-email limit. The token ends when the password changes, and after `expiration.known_device`. The same tokens drive the [new device notification](new-device-notification.md).

### Session mode

Nothing to build. The browser gets the token as the `lockout.known_device.cookie` cookie and sends it with every login.

### Token mode

The answer that completes the login holds the token in `known_device`: the login's, or the [two-factor challenge](two-factor-authentication.md#token-mode)'s. Store the latest one and send it back as the `lockout.known_device.header` header with every next login:

```ts
const { data } = await http.post('/api/auth/login', credentials, {
  headers: { 'X-Known-Device': await secureStorage.get('known_device') },
});

if (!data.two_factor) {
  await secureStorage.set('known_device', data.known_device);
}
```

## What the user sees

- **Password:** on a new device, a locked login fails like a wrong password, also with the right one. The user can still log in on a known device, with a [magic link](magic-links.md), after a [reset](password-reset.md) or once the lock ends.
- **Emailed codes:** a locked code fails like a wrong one. The link in the mail keeps working.
- **Two-factor codes:** the challenge answers 429 with `Retry-After`.
