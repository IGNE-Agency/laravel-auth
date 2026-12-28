# Magic links

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)
    - [Preparing the user model](#preparing-the-user-model)
    - [Requesting a magic link](#requesting-a-magic-link)
    - [Logging in with the code or the link](#logging-in-with-the-code-or-the-link)
- [Device binding](#device-binding)
    - [Session mode](#session-mode)
    - [Token mode](#token-mode)
- [Customizing the mail](#customizing-the-mail)

## Introduction

Magic links let users log in with an emailed one-time code or link instead of a password. The mail holds both: a short code to type, and a link to a page of the frontend. Using one uses up the other. Users with two-factor authentication still pass the challenge afterwards.

Users without a password also [confirm their identity](identity-confirmation.md) with an emailed code.

The request route answers the same for every address, also unknown ones and throttled requests, so it never reveals whether an account exists.

## Configuration

Turn the feature on with `features.magic_link` in a [context](../contexts.md). Options that need some context:

- `code.generator` and `code.length`: the class that makes the codes (a `MagicLinkCodeGenerator`) and their length.
- `code.max_attempts`: wrong attempts one code takes before it stops working. Wrong codes also count towards the account's [lockout](lockout.md).
- `only_one_active_per_user`: whether a new code ends the user's earlier ones.
- `device_binding`: see [Device binding](#device-binding).
- `notification` and `actions.create_magic_link`: swap the mail or the action that creates and sends a magic link.

`mail_links.magic_link.url` is the frontend page the link opens. It offers the `{token}` and `{email}` placeholders and may never hold the code: a link ends up in browser history and logs, and a code in it would skip the lockout. The package refuses to boot when it holds `{code}`.

## Usage

### Preparing the user model

```php
use Igne\Auth\MagicLinks\AuthenticatesWithMagicLink;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;

final class User extends Authenticatable implements MagicLinkAuthenticatable
{
    use AuthenticatesWithMagicLink, Notifiable;

    // Only users without a password log in with a code.
    public function canAuthenticateWithMagicLink(): bool
    {
        return $this->password === null;
    }
}
```

The login checks the password first for users who can use one, and the code otherwise. Narrow `canAuthenticateWithMagicLink()` when password users may not skip their password with a code.

### Requesting a magic link

```http
POST /api/auth/magic-link
{ "email": "sam@example.com" }
```

It always answers 202. Show "If the address is known, we sent a code" and go to the code screen.

### Logging in with the code or the link

The code goes in the `password` field of the login:

```http
POST /api/auth/login
{ "email": "sam@example.com", "password": "483920" }
```

The link opens the frontend page from `mail_links.magic_link.url`. That page posts the token alone, when the user presses a button (mail scanners open links):

```http
POST /api/auth/login
{ "token": "<token from the URL>" }
```

Both answer like a password login, which differs per [mode](../authentication-modes.md): see [Login](login.md).

## Device binding

With `device_binding.enabled`, the code and the link only log in on the device that asked for them, so a forwarded mail is of no use. The request's answer gives the device a secret. Where it keeps it depends on the [mode](../authentication-modes.md).

The link opened on another device answers 403 `magic_link_other_device` and stays usable on the right device. A code typed on another device fails like a wrong code.

### Session mode

Nothing to build. The browser gets the secret as the `device_binding.cookie` cookie and sends it with the login.

### Token mode

The 202 answer holds the secret in `device`. Store it and send it back as the `device_binding.header` header when logging in with the code or the link:

```ts
const { data } = await http.post('/api/auth/magic-link', { email });
await secureStorage.set('magic_link_device', data.device);

// later, with the code or the token from the link
await http.post('/api/auth/login', { email, password: code }, {
  headers: { 'X-Magic-Link-Device': await secureStorage.get('magic_link_device') },
});
```

## Customizing the mail

Extend `MagicLinkNotification` and set it in `features.magic_link.notification`. See [Mails](../mails.md).
