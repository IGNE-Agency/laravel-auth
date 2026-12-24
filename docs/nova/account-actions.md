# Account actions

Actions for the user resource, on top of [account suspension](../features/account-suspension.md) and [logging out everywhere](../features/sessions-and-devices.md#logging-out-everywhere):

| Action | Gate |
|---|---|
| `SuspendAccount` (asks for an optional end and reason) | `suspendAccount` |
| `LiftSuspension` | `suspendAccount` |
| `LogOutEverywhere` | `logOutEverywhere` |
| `ResetTwoFactorAuthentication` ([details](two-factor-authentication.md#resetting-a-users-two-factor-authentication)) | `resetTwoFactorAuthentication` |

Each gate gets the admin and the target user. The package defines them to deny everyone; define your own:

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

The action texts live in `lang/vendor/authentication-nova/{locale}/actions.php` once published.
