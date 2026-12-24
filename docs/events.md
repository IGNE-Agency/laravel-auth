# Events

- [Introduction](#introduction)
- [The package's events](#the-packages-events)
- [Laravel's and Fortify's events](#laravels-and-fortifys-events)
- [Listening](#listening)

## Introduction

Every security moment fires an event the app can listen to, to send a mail of its own, sync another system or alert on suspicious activity. The package fires its own events for what Laravel and Fortify don't cover. The [audit log](features/audit-log.md) is written from these same events. Credentials never appear in an event.

## The package's events

Each event lives in the `Events` namespace of its feature, under `Igne\Auth\`. Their properties are public and read-only.

| Feature | Events |
|---|---|
| [Magic links](features/magic-links.md) | `MagicLinks\Events\MagicLinkRequested` |
| [Lockout](features/lockout.md) | `Lockout\Events\AuthenticationMethodLockedOut` |
| [New device notification](features/new-device-notification.md) | `KnownDevices\Events\LoggedInOnNewDevice` |
| [Login](features/login.md#access-tokens) | `Tokens\Events\AccessTokenIssued`, `Tokens\Events\AccessTokenRevoked` |
| [Sessions and devices](features/sessions-and-devices.md) | `Sessions\Events\SessionRevoked` |
| [Two-factor authentication](features/two-factor-authentication.md) | `TwoFactor\Events\DeviceTrusted`, `TwoFactor\Events\DeviceTrustRevoked`, `TwoFactor\Events\TwoFactorAuthenticationReset` |
| [Email change](features/email-change.md) | `EmailChange\Events\EmailChangeRequested`, `EmailChanged`, `EmailChangeCancelled`, `EmailChangeReverted` |
| [Account suspension](features/account-suspension.md) | `Suspension\Events\AccountSuspended`, `AccountSuspensionLifted` |
| [Account deletion](features/account-deletion.md) | `AccountDeletion\Events\AccountDeleted` |

The revocation events (`AccessTokenRevoked`, `SessionRevoked`, `DeviceTrustRevoked`) carry a `reason`, such as `logout`, `revoked`, `password_reset` or `suspended`, that tells what caused them.

## Laravel's and Fortify's events

The package's routes run Laravel's and Fortify's own code, so their events fire as usual: `Login`, `Failed`, `Lockout`, `Logout`, `Registered`, `Verified`, `PasswordReset` and the rest of `Illuminate\Auth\Events`, and Fortify's two-factor and password events. A token client's logout carries no user; listen to `AccessTokenRevoked` with reason `logout` for those.

## Listening

```php
namespace App\Listeners;

use App\Notifications\NewTrustedDeviceNotification;
use Igne\Auth\TwoFactor\Events\DeviceTrusted;

final class NotifyNewTrustedDevice
{
    public function handle(DeviceTrusted $event): void
    {
        if (! $event->remembered) {
            return;
        }

        $event->user->notify(new NewTrustedDeviceNotification($event->expiresAt));
    }
}
```

Keep in mind:

- **Listeners run inside the request.** An exception in a synchronous listener fails the login or revocation that fired it. Queue slow or fallible work.
- **Some events fire inside a transaction**, such as the revocations of [logging out everywhere](features/sessions-and-devices.md#logging-out-everywhere). Queued listeners for them should implement `ShouldQueueAfterCommit`.
- **The user is typed `Authenticatable`.** Check it against the app's model before using app-specific methods.
- **Add listeners next to the package's,** never replace them. To change what the package's listeners do, use the config.
- To send every security event to one place, [extend the audit log action](features/audit-log.md#sending-entries-elsewhere) instead of listening to each event.
