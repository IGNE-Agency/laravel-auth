# Gates and guards

- [Introduction](#introduction)
- [Gates](#gates)
    - [Defining them](#defining-them)
    - [Where they are checked](#where-they-are-checked)
- [Guards](#guards)
    - [Per context](#per-context)
    - [On the app's own routes](#on-the-apps-own-routes)
    - [More than one model](#more-than-one-model)

## Introduction

Guards decide **who** a request is; gates decide what an admin may do to **another** user. The package defines no policies: a user acting on their own account (sessions, devices, password, two-factor setup) needs nothing but to be logged in. [Concepts](concepts.md#authorization-layers) shows where both sit among the app's authorization layers.

## Gates

The package defines three gates for admin actions on another user. Each gets the admin and the target user, and **denies everyone** until the app defines it.

| Gate | Allows the admin to | Checked by |
|---|---|---|
| `resetTwoFactorAuthentication` | [Reset the two-factor authentication](features/two-factor-authentication.md#resetting-a-users-two-factor-authentication) of the target, after they lost their authenticator. | The Nova action of [igne-agency/laravel-nova-auth](https://github.com/IGNE-Agency/laravel-nova-auth) |
| `suspendAccount` | [Suspend](features/account-suspension.md) the target, and lift their suspension. | The Nova actions of [igne-agency/laravel-nova-auth](https://github.com/IGNE-Agency/laravel-nova-auth) |
| `logOutEverywhere` | [Log the target out everywhere](features/sessions-and-devices.md#logging-out-everywhere). | The Nova action of [igne-agency/laravel-nova-auth](https://github.com/IGNE-Agency/laravel-nova-auth) |

### Defining them

Define them in a service provider of the app. The app's providers boot after the package's, so these replace the defaults. Check a permission, never a role name:

```php
// AppServiceProvider::boot()
Gate::define('resetTwoFactorAuthentication', fn (User $admin, User $target): bool => $admin->can('manage users'));
Gate::define('suspendAccount', fn (User $admin, User $target): bool => $admin->can('manage users') && ! $admin->is($target));
Gate::define('logOutEverywhere', fn (User $admin, User $target): bool => $admin->can('manage users'));
```

### Where they are checked

- **The Nova actions** of [igne-agency/laravel-nova-auth](https://github.com/IGNE-Agency/laravel-nova-auth) check the gate for every selected user, to show the action and to run it.
- **The actions in PHP** (`SuspendAccount`, `LiftSuspension`, `LogOutEverywhere`, `ResetTwoFactorAuthentication`) don't check a gate; the admin they take, where they take one, only records who acted. A route or screen of the app that calls them authorizes first:

  ```php
  Gate::authorize('suspendAccount', [$target]);

  app(SuspendAccount::class)->execute($target, now()->addWeek(), $reason, $request->user());
  ```

- **The console command** `authentication:two-factor:reset` checks no gate: whoever runs commands on the server is trusted.

## Guards

### Per context

Each [context](contexts.md) names two guards. Both must exist in `config/auth.php`, or the package throws once the app booted.

| Setting | Default | What the package does with it | Needs |
|---|---|---|---|
| `session_guard` | `web` | Fortify logs in on it, and it is the default guard on the context's routes. Sanctum accepts the cookie session of this guard. | A `session` guard |
| `api_guard` | `sanctum` | The context's routes that need a logged-in user use `auth:{api_guard}`. It accepts the cookie session in [session mode](authentication-modes.md) and the access token in token mode. A password update checks the current password on it. | A `sanctum` guard |

`password_broker` names the broker for password resets on the context's routes; `null` keeps Fortify's.

The Nova context of [igne-agency/laravel-nova-auth](https://github.com/IGNE-Agency/laravel-nova-auth) uses Nova's guard for both, and Nova's password broker.

### On the app's own routes

Put `auth:sanctum`, the default context's `api_guard`, on the app's own routes in the `web` or `api` group. Routes of another context use its `api_guard` inside [`Route::authenticationContext()`](contexts.md#the-apps-own-routes). The package's `EnsureTwoFactorAuthenticated` runs right after it there, so the app's routes enforce two-factor authentication too; see [Enforcement](features/two-factor-authentication.md#enforcement).

Outside the package's routes and `Route::authenticationContext()`, the app's own guard config applies: the default guard and the guards in `sanctum.guard` are the app's.

### More than one model

The guards pick the model a context logs in. A context's two guards must log in the same model. With more than one model, every API guard needs a user provider, because Sanctum otherwise accepts the access token of any model. [More than one model](contexts.md#more-than-one-model) has the full setup.
