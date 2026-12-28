# Identity confirmation

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)
    - [Protecting a route](#protecting-a-route)
    - [Confirming from the frontend](#confirming-from-the-frontend)

## Introduction

Sensitive actions need a recent identity confirmation. The user confirms with the strongest factor they have: their password, else a code from their authenticator app, else an emailed code (with [magic links](magic-links.md)). An explicit login counts as a confirmation too, so a user who just logged in isn't asked again. A session restored from a "remember me" cookie doesn't count.

Confirmations are kept per [context](../contexts.md), so one in one context never counts in another.

## Configuration

The window is Laravel's `auth.password_timeout`. The `authentication.confirmed` middleware takes a shorter window in seconds as a parameter.

## Usage

### Protecting a route

```php
Route::delete('projects/{project}', DestroyProjectController::class)
    ->middleware(['auth:sanctum', 'authentication.confirmed']);

// A shorter window, in seconds:
Route::post('payouts', StorePayoutController::class)
    ->middleware(['auth:sanctum', 'authentication.confirmed:300']);
```

`auth:sanctum` is the default context's `api_guard`. Routes of another context use its `api_guard` and [`Route::authenticationContext()`](../contexts.md#the-apps-own-routes), because a confirmation counts only in the context it happened in.

Without a recent confirmation the route answers 423 `identity_confirmation_required`.

### Confirming from the frontend

Pick the screen from `confirmation_method` on `GET user`:

| `confirmation_method` | Ask for |
|---|---|
| `password` | The password. |
| `totp` | A code from the authenticator app. |
| `magic_link` | An emailed code: first `POST user/confirm-password/code`, then the code. |
| `null` | Nothing: the user can't confirm, so the action isn't available. |

Post the value as `password`, then retry the request that answered 423:

```http
POST /api/user/confirm-password
{ "password": "<password or code>" }
```

`GET user/confirmed-password-status` tells up front whether the user confirmed recently.

This works the same in both [modes](../authentication-modes.md). In session mode the confirmation is kept in the cookie session; in token mode it is kept per access token, so another token of the same user isn't confirmed.
