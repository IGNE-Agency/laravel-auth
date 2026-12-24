# Installation

The integration turns itself on when Nova is installed; its `NovaAuthenticationServiceProvider` is discovered with the package. Nova logs in through `Fortify::authenticateUsing`, so the package's credential check, [lockout](../features/lockout.md), [suspension](../features/account-suspension.md) check and two-factor challenge apply to Nova's login too.

In the app's `NovaServiceProvider`:

```php
public function fortify(): void
{
    Nova::fortify()
        ->features([
            Features::updatePasswords(),
            Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
        ])
        ->register();
}
```

In `config/fortify.php`, point Nova's challenge at the package's limiter:

```php
'limiters' => [
    'two-factor' => 'authentication.two-factor',
],
```

Publish the config and translations when you want to change them:

```bash
php artisan vendor:publish --tag=authentication-nova-config
php artisan vendor:publish --tag=authentication-nova-lang
```
