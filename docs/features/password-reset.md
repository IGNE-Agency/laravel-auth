# Password reset

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)

## Introduction

Users who forgot their password request a reset link by email and set a new password on a frontend page. The request answers the same for every valid address, so it never reveals whether an account exists. Users without a password get no mail, so a reset can't turn a passwordless user into a password user.

A reset doesn't log the user in, and it [logs them out everywhere](sessions-and-devices.md#logging-out-everywhere): someone else may know the old password.

## Configuration

Turn it on with `features.password_reset` in a [context](../contexts.md). Its `notification` option swaps the mail. Its limits live under `rate_limiting.password_reset`: `per_ip` and `per_email` for link requests, `resets_per_ip` and `resets_per_email` for new passwords.

`mail_links.password_reset.url` is the frontend page the mail links to, with the `{token}` and `{email}` placeholders. Without it, the mail links to Laravel's `password.reset` route. `ResetPassword::createUrlUsing()` and `toMailUsing()` callbacks still win. The mail is queued, except one from a `toMailUsing()` callback: that is sent within the request, because Nova only sets its callback there. Swap the `notification` instead of using `toMailUsing()` to keep the mail queued.

The new password's strength comes from the app's `Password::defaults()`. Apps replace the action that saves it with `Fortify::resetUserPasswordsUsing()`.

## Usage

```dotenv
AUTH_PASSWORD_RESET_URL="https://app.example.com/reset-password?token={token}&email={email}"
```

```http
POST /api/auth/forgot-password
{ "email": "sam@example.com" }
```

The reset page reads the token and email from its URL and posts:

```http
POST /api/auth/reset-password
{ "token": "…", "email": "sam@example.com", "password": "…", "password_confirmation": "…" }
```

Then send the user to the login.
