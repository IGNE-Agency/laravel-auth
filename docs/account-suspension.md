# Account suspension

Admins can suspend an account, for a while or until they lift it. A suspended user can't log in, in any context; the suspension history stays in the `account_suspensions` table.

## Setup

Publish and run the migration (`php artisan vendor:publish --tag=authentication-migrations`), then let the user model implement the contract with its trait:

```php
use Igne\Auth\Suspension\Contracts\CanBeSuspended;
use Igne\Auth\Suspension\InteractsWithSuspensions;

final class User extends Authenticatable implements CanBeSuspended
{
    use InteractsWithSuspensions;
}
```

## Suspending and lifting

```php
use Igne\Auth\Suspension\Actions\LiftSuspension;
use Igne\Auth\Suspension\Actions\SuspendAccount;

app(SuspendAccount::class)->execute($user, now()->addWeek(), 'Chargeback on order 1234', $admin);
app(LiftSuspension::class)->execute($user, $admin);
```

- `SuspendAccount` takes an optional end (`null`: until lifted), a reason for admins and the admin. It logs the user out everywhere: every web session (with the `database` session driver), access token and trusted device ends, and the remember token cycles. It fires `AccountSuspended`.
- `LiftSuspension` lifts every suspension in force and fires `AccountSuspensionLifted`. A suspension also ends by itself at its end.
- `$user->activeSuspension()` returns the suspension in force (the one that ends last), or `null`.

## Logging in

Every login path checks the suspension after the credentials, so a wrong password answers as usual and never reveals it: the password and magic link login on `POST auth/login`, Nova's login, and the verification link on `POST auth/verify-email` (which still verifies the address). A suspended account gets:

```json
{ "message": "This account is suspended until Mon, Dec 14, 2026 9:00 AM.", "code": "account_suspended", "ends_at": "2026-12-14T09:00:00+00:00" }
```

with status 403, and `ends_at` `null` for a suspension without an end. The reason is never shown. A form login, such as Nova's, gets the message as an error on the email field instead.

## Nova

Add the actions to the user resource and define their gates; the package's defaults deny everyone:

```php
use Igne\Auth\Nova\Actions\LiftSuspension;
use Igne\Auth\Nova\Actions\LogOutEverywhere;
use Igne\Auth\Nova\Actions\SuspendAccount;

public function actions(NovaRequest $request): array
{
    return [new SuspendAccount, new LiftSuspension, new LogOutEverywhere];
}

// AppServiceProvider::boot()
Gate::define('suspendAccount', fn (User $admin, User $target): bool => $admin->can('manage users') && ! $admin->is($target));
Gate::define('logOutEverywhere', fn (User $admin, User $target): bool => $admin->can('manage users'));
```

- **Suspend account** (destructive) asks for an optional end and reason.
- **Lift suspension** lifts it. Both follow the `suspendAccount` gate.
- **Log out everywhere** (destructive) ends every session, access token and trusted device of the user, who can log in again. It follows the `logOutEverywhere` gate.
