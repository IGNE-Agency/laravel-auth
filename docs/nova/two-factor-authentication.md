# Two-factor authentication

Nova's own screens handle [two-factor authentication](../features/two-factor-authentication.md):

- Nova's login, logout, challenge, password reset pages and assets skip the enforcement, and User Security skips the setup check;
- a Nova user without two-factor authentication is sent to User Security, and one on an untrusted device to Nova's challenge, instead of getting a JSON 403;
- for a user who must have it, confirming or disabling it on User Security reloads the page, so Nova renders again what depends on it;
- a route named `password.confirm` redirects to Nova's password confirmation page, unless the app defines one.

While a Nova user still has to set it up, Nova shows only User Security: the main menu, global search, notifications and the password panel are hidden. The settings are put back after every request, Octane included.

Nova's challenge has no "remember" option, so Nova logins trust a device for the default trust lifetime.

## Resetting a user's two-factor authentication

Add the action to the user resource and define its gate; the package's default denies everyone:

```php
use Igne\Auth\Nova\Actions\ResetTwoFactorAuthentication;

public function actions(NovaRequest $request): array
{
    return [new ResetTwoFactorAuthentication];
}

// AppServiceProvider::boot()
Gate::define('resetTwoFactorAuthentication', fn (User $admin, User $target): bool => $admin->can('manage users'));
```

The admin confirms the action with their own password. It does what the [reset](../features/two-factor-authentication.md#resetting-a-users-two-factor-authentication) does.
