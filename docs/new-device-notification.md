# New-device notification

A context can mail the user when their account logs in on a device it didn't log in on before. The mail names the device and the time, and tells the user to change their password if it wasn't them. It is off by default; turn it on per context:

```php
'contexts' => [
    'default' => [
        'features' => [
            'new_device_notification' => true,
            // or, with a mail of your own:
            'new_device_notification' => ['notification' => App\Notifications\NewLogin::class],
        ],
    ],
],
```

Nova turns it on in `nova.features.new_device_notification`.

## What counts as a new device

The package already remembers the devices an account logged in on, for the [password lockout](password-lockout.md#known-devices): every completed login gives the device a known-device token, the `known_device` cookie in session mode or `known_device` in the login answer in token mode, sent back as `X-Known-Device`. A login on a device without a valid token for the account is a login on a new device. So:

- a token client that doesn't store and send `known_device` gets a mail at every login;
- after a password change every device is new once more, because the token is signed over the password hash;
- the token lasts `expiration.known_device.days` (180); a device that didn't log in for longer is new again;
- one browser holds the token of the account that last logged in there.

These logins never count: one restored from a "remember me" cookie, a two-factor step-up of an access token, and the login of the verification link after sign-up (the device is new by definition). With two-factor authentication the mail goes once the challenge is passed, not after the password.

## The event and the mail

Every login on a new device fires `Igne\Auth\Events\LoggedInOnNewDevice` (`user`, `deviceName`, `loggedInAt`), whether the feature is on or not, so the app can react to it on its own. With the feature on, the user gets `Igne\Auth\NewDeviceNotification\Notifications\NewDeviceNotification`, queued. A notification of your own is constructed as `(string $deviceName, CarbonInterface $loggedInAt)`. The device name is the login's `device_name`, or else the user agent.
