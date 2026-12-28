# New device notification

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)

## Introduction

A context can mail users when their account logs in on a device it didn't log in on before. The mail names the device and the time, and tells the user what to do if it wasn't them.

A new device is one without a valid [known-device token](lockout.md#known-devices) for the account. A token client that doesn't send its token back gets a mail at every login. Logins restored from "remember me", two-factor step-ups and the login of the verification link never count.

## Configuration

Turn it on with `features.new_device_notification` in a [context](../contexts.md). Its `notification` option swaps the mail.

## Usage

```php
'features' => [
    'new_device_notification' => true,
    // or, with a mail of your own:
    'new_device_notification' => ['notification' => App\Notifications\NewLogin::class],
],
```

Every login on a new device fires `LoggedInOnNewDevice`, whether the feature is on or not, so the app can react to it its own way:

```php
use Igne\Auth\KnownDevices\Events\LoggedInOnNewDevice;

final class AlertSecurityTeam
{
    public function handle(LoggedInOnNewDevice $event): void
    {
        // ...
    }
}
```
