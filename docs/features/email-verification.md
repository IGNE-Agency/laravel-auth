# Email verification

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)

## Introduction

Users verify their email address with an emailed link. Opening it verifies the address and logs the user in, like a login (with the two-factor challenge when they set it up). Until then, a login with the right password answers 403 `email_unverified` and sends a new link. A [magic link](magic-links.md) proves the address, so it verifies it instead.

In a context without the feature, users log in without a verified address.

## Configuration

Turn it on with `features.email_verification` in a [context](../contexts.md). Its `notification` option swaps the mail. `mail_links.email_verification.url` is the frontend page the link opens; it offers `{token}` and `{email}` and is required with the feature. How long a link works is set under `expiration.email_verification`.

## Usage

The model needs an `email_verified_at` column:

```php
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use Igne\Auth\EmailVerification\InteractsWithEmailVerification;

final class User extends Authenticatable implements VerifiesEmail
{
    use InteractsWithEmailVerification;
}
```

The trait is Laravel's `MustVerifyEmail`, sending the package's link instead of Laravel's signed URL.

The page the link opens posts the token when the user presses a button (mail scanners open links):

```http
POST /api/auth/verify-email
{ "token": "<token from the URL>" }
```

It verifies the address and logs the user in, answering like a password login, which differs per [mode](../authentication-modes.md): see [Login](login.md).

"Send a new link" posts the address; it always answers 202:

```http
POST /api/auth/verify-email/resend
{ "email": "sam@example.com" }
```

`GET user` tells it in `email_verified`.
