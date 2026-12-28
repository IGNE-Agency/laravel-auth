# Registration

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)

## Introduction

`POST auth/register` signs a user up with the app's own `CreatesNewUsers` action. It always answers 202 with the same body, so it never reveals whether an address has an account: an address that already has one never reaches the action and gets a mail that says so instead.

A new user gets no session. They verify their address with the link from [email verification](email-verification.md), which logs them in. Pair the two features.

## Configuration

Turn it on with `features.registration` in a [context](../contexts.md). Its `account_exists_notification` option swaps the mail to an address that already has an account; `null` sends none. Its limits live under `rate_limiting.registration`.

## Usage

```php
// config/authentication.php
'features' => [
    'registration' => true,
    'email_verification' => true,
],
```

```php
// App\Providers\FortifyServiceProvider::boot()
Fortify::createUsersUsing(CreateNewUser::class);
```

The action validates the other fields, such as the password; its validation errors answer 422. The package checks the email address.

```http
POST /api/auth/register
{ "email": "sam@example.com", "password": "…", "password_confirmation": "…" }
```

Show "Check your inbox".
