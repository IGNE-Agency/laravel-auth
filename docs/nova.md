# Nova

With [Laravel Nova](https://nova.laravel.com) 5 installed, `Igne\Auth\Nova\NovaIntegration` lets Nova's own screens handle authentication:

- Nova's login, logout, challenge, password reset pages and assets skip the two-factor enforcement, and its User Security page skips the setup check;
- a Nova user without two-factor authentication goes to User Security, and one on an untrusted device is logged out of the session (which stays) and sent to Nova's challenge;
- for a user who requires two-factor authentication, confirming or disabling it on User Security reloads that page, so Nova renders what depends on the setup again, such as a main menu the app hides until it is done; the API keeps its own response;
- a route named `password.confirm` redirects to Nova's password confirmation page, unless the app defines one.

Nova is a [context](contexts.md) of its own, named `nova`, on Nova's guard and password broker. It offers the features Nova's own Fortify setup (`Nova::fortify()`) turns on, and the package never changes Fortify's config on Nova's routes: Nova sets it up itself. The Nova context starts from the default context's feature options; `authentication.nova.features` overrides them (for example `two_factor.required` for Nova users only) and turns on `magic_link` or `sessions`, which Fortify doesn't have. A Nova user without a password logs in with a magic link only when `authentication.nova.features.magic_link` is set.

Nova logs in through `Fortify::authenticateUsing`, so the credential check and the per-device challenge apply to it. In the app:

- enable the `updatePasswords` and `twoFactorAuthentication` features in `NovaServiceProvider::fortify()` that Nova users should have;
- set Fortify's `limiters.two-factor` to `authentication-two-factor`, so Nova's challenge uses the package limiter;
- add the action `Igne\Auth\Nova\Actions\ResetTwoFactorAuthentication` to the user resource, and define the `resetTwoFactorAuthentication` gate (the package's default denies everyone);
- for suspension, add `SuspendAccount`, `LiftSuspension` and `LogOutEverywhere` and define the `suspendAccount` and `logOutEverywhere` gates (see [Account suspension](account-suspension.md#nova)).

## During the two-factor setup

While a Nova user still has to set up two-factor authentication, Nova shows only User Security: `HideChromeDuringTwoFactorSetup` hides the main menu, global search, notification center and the password panel, and a password change (`PUT user-security/password`) is sent to User Security like any other request that needs the setup first. Nova keeps these settings in static properties, which outlive a request on Octane and other long-lived workers, so the package saves them before it changes them and puts them back once the request is handled (on `RequestHandled`, and on Octane's `RequestTerminated`). Apps drop their own code for this; see [Upgrading](upgrading.md#6-nova).

Nova's challenge has no "remember" checkbox, so Nova logins trust a device for `expiration.trusted_device.days`.

Nova is paid, so the package only suggests it. The package's own CI covers the adapter in its `nova` job when the repository has the `COMPOSER_AUTH` secret: it installs Nova, runs Larastan with `phpstan-nova.neon.dist` (which includes `src/Nova`) and runs the tests in `tests/Nova` on a Testbench Nova setup (`tests/Fixtures/Nova`). Without the secret, such as on pull requests from forks, the job skips those steps. [Development](development.md#run-the-nova-checks-locally) shows how to run them locally.
