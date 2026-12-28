# Account suspension

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)
    - [Preparing the user model](#preparing-the-user-model)
    - [Suspending and lifting](#suspending-and-lifting)
    - [Authorizing admins](#authorizing-admins)

## Introduction

Admins suspend an account for a while or until they lift it. A suspended user is [logged out everywhere](sessions-and-devices.md#logging-out-everywhere) and can't log in, in any context. Every login path checks the suspension after the credentials, so a wrong password still answers as usual. A suspended login answers 403 `account_suspended` with `ends_at`; the reason is for admins only and never shown.

## Configuration

`expiration.account_suspension.prune_after_days` sets when the scheduled `model:prune` removes suspensions that were lifted or ended; `null` keeps them as history.

## Usage

### Preparing the user model

Publish and run the package migrations, then:

```php
use Igne\Auth\Suspension\Contracts\CanBeSuspended;
use Igne\Auth\Suspension\InteractsWithSuspensions;

final class User extends Authenticatable implements CanBeSuspended
{
    use InteractsWithSuspensions;
}
```

### Suspending and lifting

```php
use Igne\Auth\Suspension\Actions\LiftSuspension;
use Igne\Auth\Suspension\Actions\SuspendAccount;

app(SuspendAccount::class)->execute($user, now()->addWeek(), 'Chargeback on order 1234', $admin);
app(LiftSuspension::class)->execute($user, $admin);
```

Pass `null` as the end to suspend until lifted. A suspension also ends by itself at its end. `$user->activeSuspension()` returns the suspension in force, or `null`.

### Authorizing admins

The `suspendAccount` and `logOutEverywhere` gates decide which admin may act on which user. The package defines them to deny everyone; define your own:

```php
// AppServiceProvider::boot()
Gate::define('suspendAccount', fn (User $admin, User $target): bool => $admin->can('manage users') && ! $admin->is($target));
Gate::define('logOutEverywhere', fn (User $admin, User $target): bool => $admin->can('manage users'));
```

Every gate of the package is listed in [Gates and guards](../gates-and-guards.md#gates). Nova actions that suspend an account and lift a suspension come with [igne-agency/laravel-nova-auth](https://github.com/IGNE-Agency/laravel-nova-auth).
