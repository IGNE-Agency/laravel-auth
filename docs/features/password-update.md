# Password update

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)

## Introduction

Logged-in users change their password with their current one. The change ends every other session, access token and trusted device of the user; the session or token the change was made with stays logged in.

Users without a password get 403 `password_unavailable`.

## Configuration

Turn it on with `features.password_update` in a [context](../contexts.md). Its limits live under `rate_limiting.password_update`. The new password's strength comes from the app's `Password::defaults()`. Apps replace the action that saves it with `Fortify::updateUserPasswordsUsing()`.

## Usage

```http
PUT /api/user/password
{ "current_password": "…", "password": "…", "password_confirmation": "…" }
```

Show the password section only when `confirmation_method` on `GET user` is `password`.
