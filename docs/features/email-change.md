# Email change

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)
    - [Requesting a change](#requesting-a-change)
    - [Confirming](#confirming)
    - [This wasn't me](#this-wasnt-me)
    - [Starting a change as an admin](#starting-a-change-as-an-admin)

## Introduction

Users change their email address behind an [identity confirmation](identity-confirmation.md). The new address gets a link that confirms the change; until then nothing changes. The old address gets a mail with a "this wasn't me" link. An address that another account uses gets no link, but the answer is the same, so it never reveals the account.

The "this wasn't me" link stops the change, or puts the old address back. Someone else may have had the account, so it also [logs the user out everywhere](sessions-and-devices.md#logging-out-everywhere), mails a password user a reset link, and resets two-factor authentication that changed since the request.

## Configuration

Turn it on with `features.email_change` in a [context](../contexts.md). `confirm_notification` and `requested_notification` swap the mail to the new address and the one to the old address.

`mail_links.email_change.url` (the confirmation page) and `revert_url` (the "this wasn't me" page) are required with the feature; both offer `{token}`. How long the links work is set under `expiration.email_change`.

The model needs the package's emailed tokens:

```php
use Igne\Auth\EmailTokens\Contracts\HasEmailTokens;
use Igne\Auth\EmailTokens\InteractsWithEmailTokens;

final class User extends Authenticatable implements HasEmailTokens
{
    use InteractsWithEmailTokens;
}
```

## Usage

### Requesting a change

```http
PATCH /api/user/email
{ "email": "new@example.com" }
```

It answers 202. Show "Check the inbox of the new address".

### Confirming

The confirmation page posts the token when the user presses a button. It logs no one in:

```http
POST /api/auth/email-change/confirm
{ "token": "<token from the URL>" }
```

### This wasn't me

The revert page does the same, then sends the user to the login:

```http
POST /api/auth/email-change/revert
{ "token": "<token from the URL>" }
```

### Starting a change as an admin

The mail to the old address then says an administrator asked for it:

```php
app(\Igne\Auth\EmailChange\Actions\RequestEmailChange::class)->execute($user, 'new@example.com', $admin);
```
