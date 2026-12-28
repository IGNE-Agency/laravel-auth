# Extending

A package can add to this one, for an admin panel or another part of the app, without changing it. [igne-agency/laravel-nova-auth](https://github.com/IGNE-Agency/laravel-nova-auth) does so for Laravel Nova and is the reference add-on.

## What an add-on may rely on

An add-on uses only the classes marked `@api`, and the gates and conventions below. Changing any of them is a breaking change: before 1.0 it bumps the minor version, and the add-ons that require this package release a version that raises their constraint. Everything else is internal and can change in any release.

### Two-factor enforcement

- `TwoFactor\TwoFactorEnforcement`: `except()` skips routes, `exceptSetup()` skips only the setup check, `respondUsing()` registers a responder.
- `TwoFactor\Contracts\RespondsToMissingTwoFactor`: answers a request whose user must set up or pass two-factor authentication.
- `TwoFactor\Exceptions\MissingTwoFactorAuthenticationException`, `TwoFactorRequiredException` and `TwoFactorSetupRequiredException`.
- `TwoFactor\PendingTwoFactorChallenge`: starts a login that waits for the challenge.
- `TwoFactor\Http\Controllers\Concerns\LocksTwoFactorChallenge`: checks one challenge of an account at a time and locks it after wrong codes, for a challenge controller the add-on swaps in.
- `TwoFactor\DeviceTrust` and `TwoFactor\TwoFactorCodeLock`.

### Contexts

- `Contexts\Contexts`: `extend()` adds a context whose routes the add-on registers. Call it in the add-on provider's `boot()`, not in a `booted` callback: the package checks the contexts once the app booted.
- `Contexts\Context`: `fromConfig()` builds one, `featureOptions` holds its options.
- `Feature`: the features by their config key.

### Users and account actions

- `TwoFactor\Contracts\TwoFactorAuthenticatable` and `Suspension\Contracts\CanBeSuspended`.
- `TwoFactor\Actions\ResetTwoFactorAuthentication`, `Suspension\Actions\SuspendAccount`, `Suspension\Actions\LiftSuspension` and `Sessions\Actions\LogOutEverywhere`. An add-on checks the gate before it calls them.
- `TwoFactor\Notifications\TwoFactorAuthenticationResetNotification`.
- The contracts and traits a user model implements, such as `Passwords\Contracts\PasswordAuthenticatable` with `Passwords\AuthenticatesWithPassword`, which each feature doc names. They bind add-ons as they bind every app.

### For an add-on's tests

- `AuthenticationServiceProvider`, whose folder holds the package migrations at `../database/migrations`.
- `EmailTokens\Models\EmailToken` and `Suspension\Models\AccountSuspension`, with their factories `EmailTokens\Database\Factories\EmailTokenFactory` and `Suspension\Database\Factories\AccountSuspensionFactory`.

## Gates

The admin gates `resetTwoFactorAuthentication`, `suspendAccount` and `logOutEverywhere` belong to this package, whichever admin screens are installed. Each gets the admin and the target user and denies everyone until the app defines it; see [Gates and guards](gates-and-guards.md#gates). An add-on checks them and never defines them.

## The `password.confirm` route

The package's own routes use `authentication.confirmed`, not a route named `password.confirm`. An add-on whose screens send a lapsed password confirmation to `password.confirm` may register that route when the app has none.
