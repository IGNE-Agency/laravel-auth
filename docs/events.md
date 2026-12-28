# Events

- [Introduction](#introduction)
- [The package's events](#the-packages-events)
- [Laravel's and Fortify's events](#laravels-and-fortifys-events)
- [Listening](#listening)

## Introduction

Every security moment fires an event the app can listen to, to send a mail of its own, sync another system or alert on suspicious activity. The package fires its own events for what Laravel and Fortify don't cover. The [audit log](features/audit-log.md) is written from these same events. Credentials never appear in an event.

## The package's events

Each event lives in the `Events` namespace of its feature, under `Igne\Auth\`. Their properties are public and read-only.

| Event | Fired when | Properties |
|---|---|---|
| `MagicLinks\Events\MagicLinkRequested` | A [magic link](features/magic-links.md) or confirmation code was created and sent. Not fired when nothing was sent, such as for an unknown address or a rate-limited request. | `user`, `purpose` (`EmailTokenPurpose::MagicLink` or `::Confirmation`) |
| `Lockout\Events\AuthenticationMethodLockedOut` | Emailed codes, two-factor codes or the password [locked](features/lockout.md) for an account after too many wrong ones in a row. Fired once per lock. | `user`, `method` (`LockoutMethod::EmailCode`, `::TwoFactor` or `::Password`), `lockedUntil` |
| `KnownDevices\Events\LoggedInOnNewDevice` | A login completed on a device the account didn't log in on before. Not fired for a "remember me" login, a two-factor step-up or the login of the verification link. Fired whether the context [mails about it](features/new-device-notification.md) or not. | `user`, `deviceName`, `loggedInAt` |
| `Tokens\Events\AccessTokenIssued` | A token client logged in and got an [access token](features/login.md#access-tokens). | `user`, `tokenId`, `name`, `expiresAt` (null when tokens don't expire) |
| `Tokens\Events\AccessTokenRevoked` | An access token was revoked. | `user`, `tokenId`, `reason` |
| `Sessions\Events\SessionRevoked` | A cookie session of a user was revoked (only with the `database` session driver). | `user`, `sessionHash` (SHA-256 of the session id), `reason` |
| `TwoFactor\Events\DeviceTrusted` | A user passed the [two-factor](features/two-factor-authentication.md) challenge or confirmed their setup, so their device is trusted. | `user`, `deviceId` (null when only the cookie session is trusted), `remembered`, `expiresAt` |
| `TwoFactor\Events\DeviceTrustRevoked` | A trusted device was revoked. | `user`, `deviceId`, `reason` |
| `TwoFactor\Events\TwoFactorAuthenticationReset` | The two-factor authentication of a user was reset from the console or the Nova action. | `user`, `resetBy` (null from the console), `resetAt` |
| `EmailChange\Events\EmailChangeRequested` | A [change of a user's email address](features/email-change.md) was requested. | `user`, `newEmail`, `requestedBy` (the admin, or null when the user asked) |
| `EmailChange\Events\EmailChanged` | The new address confirmed the change. | `user`, `oldEmail`, `newEmail` |
| `EmailChange\Events\EmailChangeCancelled` | A "this wasn't me" link stopped a change before the new address confirmed it. | `user` |
| `EmailChange\Events\EmailChangeReverted` | A "this wasn't me" link put the old address back. | `user`, `restoredEmail`, `revertedEmail` |
| `Suspension\Events\AccountSuspended` | An account was [suspended](features/account-suspension.md) and logged out everywhere. | `user`, `suspension` (the `AccountSuspension`), `suspendedBy` (null from code without an admin) |
| `Suspension\Events\AccountSuspensionLifted` | The suspension of an account was lifted. | `user`, `liftedBy` (null from code without an admin) |
| `AccountDeletion\Events\AccountDeleted` | A user [deleted their own account](features/account-deletion.md). The user may no longer exist. | `user` |

The `reason` tells what caused a revocation:

| Reason | `AccessTokenRevoked` | `SessionRevoked` | `DeviceTrustRevoked` |
|---|---|---|---|
| `logout` | The token client logged out. | | |
| `revoked` | The user revoked it on the sessions endpoint. | The same. | The user revoked it on the devices endpoint. |
| `two_factor_disabled` | | | The user disabled two-factor authentication. |
| `password_updated` | The user changed their password; every token but the one they changed it with ends. | The same, for every cookie session but the current one. | The same, for every device but the current one. |
| `password_reset` | The user reset their password, which [logs them out everywhere](features/sessions-and-devices.md#logging-out-everywhere). | The same. | The same. |
| `two_factor_reset` | The user's two-factor authentication was reset, which logs them out everywhere. | The same. | The same. |
| `suspended` | The account was suspended, which logs it out everywhere. | The same. | The same. |
| `admin_logout` | An admin logged the user out everywhere. | The same. | The same. |
| `account_deleted` | The user deleted their account, which logs them out everywhere. | The same. | The same. |
| `email_change_reverted` | The user used a "this wasn't me" link, which logs them out everywhere. | The same. | The same. |

Your own calls to `LogOutEverywhere` pass their own reason. Trust that ends with its session or access token (when that is logged out, revoked or expires) fires no `DeviceTrustRevoked`; listen to the token or session event instead. Sessions are identified by a hash, and a magic link event doesn't hold the code.

## Laravel's and Fortify's events

The package's routes run Laravel's and Fortify's own code, so their events fire as usual:

| Event | Fired when |
|---|---|
| `Illuminate\Auth\Events\Login` | A user logged in, in both modes, also after the two-factor challenge and from a "remember me" cookie. |
| `Illuminate\Auth\Events\Failed` | A login attempt failed. |
| `Illuminate\Auth\Events\Lockout` | Login was throttled. |
| `Illuminate\Auth\Events\Logout` | A user logged out. For a token client it carries no user; listen to `AccessTokenRevoked` with reason `logout` for those. |
| `Illuminate\Auth\Events\Registered` | A user signed up on `POST auth/register`. |
| `Illuminate\Auth\Events\Verified` | A user verified their email address, with the link or by logging in with a magic link. |
| `Illuminate\Auth\Events\PasswordResetLinkSent` | A password reset mail was sent. |
| `Illuminate\Auth\Events\PasswordReset` | A user reset their password. |
| `Laravel\Fortify\Events\PasswordUpdatedViaController` | A logged-in user changed their password. |
| `Laravel\Fortify\Events\TwoFactorAuthenticationEnabled`, `TwoFactorAuthenticationConfirmed`, `TwoFactorAuthenticationDisabled` | A user started, finished or removed their two-factor setup. |
| `Laravel\Fortify\Events\TwoFactorAuthenticationChallenged`, `ValidTwoFactorAuthenticationCodeProvided`, `TwoFactorAuthenticationFailed` | A login was sent to the challenge, and the challenge passed or failed. |
| `Laravel\Fortify\Events\RecoveryCodeReplaced`, `RecoveryCodesGenerated` | A user passed the challenge with a recovery code, or got new recovery codes. |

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
