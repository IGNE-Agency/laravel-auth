# Mails

The package sends nine mails. Each is a Laravel notification named in `config/authentication.php`, so the app can change its text, replace it, or turn it off without touching the package.

| Mail | Default notification | Config key | Sent when | Queued |
|---|---|---|---|---|
| Magic link and confirmation code | `Igne\Auth\MagicLinks\Notifications\MagicLinkNotification` | `contexts.default.features.magic_link.notification` | A user requests a magic link on `POST auth/magic-link` (purpose `magic_link`) or a code on `POST user/confirm-password/code` (purpose `confirmation`). | Yes |
| Password reset | `Igne\Auth\Authentication\Notifications\ResetPasswordNotification` | `contexts.default.features.password_reset.notification` | A user requests a reset link on Fortify's forgot-password route. | No (extends Laravel's `ResetPassword`) |
| Two-factor authentication reset | `Igne\Auth\TwoFactor\Notifications\TwoFactorAuthenticationResetNotification` | `contexts.default.features.two_factor.reset_notification` | The two-factor authentication of a user is reset with `authentication:two-factor:reset` or the Nova action. | Yes |
| Email verification | `Igne\Auth\EmailVerification\Notifications\VerifyEmailNotification` | `contexts.default.features.email_verification.notification` | A user signs up, logs in unverified, or asks for a new link (see [Sign-up and email verification](registration-and-email-verification.md)). | Yes |
| Email change confirmation | `Igne\Auth\EmailChange\Notifications\ConfirmEmailChangeNotification` | `contexts.default.features.email_change.confirm_notification` | A user asks to change their email address; sent to the new address (see [Email change](email-change.md)). | Yes |
| Email change requested | `Igne\Auth\EmailChange\Notifications\EmailChangeRequestedNotification` | `contexts.default.features.email_change.requested_notification` | The same request; sent to the old address with a "this wasn't me" link. | Yes |
| Account exists | `Igne\Auth\Registration\Notifications\AccountExistsNotification` | `contexts.default.features.registration.account_exists_notification` | Someone signs up with an address that has an account. | Yes |
| Lockout | `Igne\Auth\Lockout\Notifications\LockoutNotification` | `lockout.notification` | Emailed codes, two-factor codes or the password lock for an account after too many wrong ones in a row (see [Magic links](magic-links.md#lockout), [Two-factor authentication](two-factor-authentication.md#lockout) and [Password lockout](password-lockout.md)). | Yes |
| New device | `Igne\Auth\NewDeviceNotification\Notifications\NewDeviceNotification` | `contexts.default.features.new_device_notification.notification` | The account logged in on a device it didn't log in on before, in a context with the `new_device_notification` feature (off by default; see [New-device notification](new-device-notification.md)). | Yes |

The package never mails an address it doesn't know: a code request or reset request for an unknown address sends nothing and answers the same as a known one.

## The links in the mails

The magic link mail and the password reset mail link to a page of the frontend, not to a package route:

- `contexts.default.mail_links.magic_link.url` (`AUTH_MAGIC_LINK_URL`, by default `APP_URL/login/{token}`), with the `{token}` placeholder filled in, and `{email}` when `placeholders` lists it. The URL can't hold the code: `{code}` fails at boot. Confirmation codes never get a link. The page posts the token to the login route; following the link doesn't log in by itself.
- `contexts.default.mail_links.password_reset.url` (`AUTH_PASSWORD_RESET_URL`), with the `{token}` and `{email}` placeholders filled in. Without it, the mail falls back to Laravel's `password.reset` route. Each entry's `placeholders` lists the placeholders that are filled in; leave one out to keep that value out of the URL. Callbacks registered with `ResetPassword::createUrlUsing()` or `ResetPassword::toMailUsing()` win over both, which keeps Nova's own reset mail working.

```dotenv
AUTH_MAGIC_LINK_URL="https://app.example.com/login/{token}"
AUTH_PASSWORD_RESET_URL="https://app.example.com/reset-password?token={token}&email={email}"
```

## Changing the text

The magic link, two-factor reset and lockout mails take their text from the `authentication::messages` translations (`magic_link_mail`, `confirmation_code_mail`, `code_mail`, `two_factor_reset_mail`, `lockout_mail`, `email_verification_mail` and `account_exists_mail`), in English and Dutch. Publish them and edit the copy in `lang/vendor/authentication/{locale}/messages.php`:

```bash
php artisan vendor:publish --tag=authentication-lang
```

The password reset mail uses Laravel's own strings (`Reset Password Notification`, `Reset Password`, …); translate them in the app's `lang/{locale}.json`.

Mails go out in the user's language when the model implements Laravel's `HasLocalePreference`. The layout is Laravel's mail template; `php artisan vendor:publish --tag=laravel-mail` publishes it for the app's branding.

## Replacing a mail

Set the config key to a notification of your own. The package constructs it itself, so it must take the same constructor arguments as the default:

| Config key | Constructor |
|---|---|
| `contexts.default.features.magic_link.notification` | `(string $code, CarbonInterface $expiresAt, ?string $url, EmailTokenPurpose $purpose, bool $boundToDevice)`; `$boundToDevice` says the link and the code only work on the device that asked for them |
| `contexts.default.features.password_reset.notification` | `(string $token)` |
| `contexts.default.features.two_factor.reset_notification` | `(?Authenticatable $resetBy, CarbonInterface $resetAt)` |
| `lockout.notification` | `(LockoutMethod $method, CarbonInterface $lockedUntil)` |
| `contexts.default.features.email_verification.notification` | `(string $url, CarbonInterface $expiresAt)` |
| `contexts.default.features.registration.account_exists_notification` | `()` |

The defaults aren't final, so extending one and overriding `toMail()` (or `via()`, to send over another channel too) keeps the constructor right:

```php
<?php

declare(strict_types=1);

namespace App\Notifications;

use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\MagicLinks\Notifications\MagicLinkNotification;
use Illuminate\Notifications\Messages\MailMessage;

final class MagicLinkMail extends MagicLinkNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__($this->purpose === EmailTokenPurpose::Confirmation ? 'mail.confirmation_code.subject' : 'mail.magic_link.subject'))
            ->markdown('mail.magic-link', [
                'code' => $this->code,
                'url' => $this->url,
                'minutes' => $this->minutesLeft(),
            ]);
    }
}
```

```php
// config/authentication.php
'features' => [
    'magic_link' => [
        // ...
        'notification' => App\Notifications\MagicLinkMail::class,
    ],
],
```

A class that isn't a notification throws a `LogicException` when the mail is sent. The code and the URL are secrets: don't log them, and keep it out of anything but the mail.

Keep your mails queued (`ShouldQueue`), and add it when you replace the password reset mail, which Laravel doesn't queue. Both request routes answer the same for every address; a mail sent inline makes a known address slower to answer than an unknown one, and that gives away which accounts exist.

## Turning a mail off

Set `contexts.default.features.two_factor.reset_notification` to `null` to send no mail after a two-factor reset. Set `lockout.notification` to `null` to send no lockout mail. The magic link and password reset mails can't be turned off, since their flows don't work without them; switch the feature off instead (drop `MagicLinkAuthenticatable` from the model, or Fortify's `resetPasswords` feature).

## Adding mails of your own

For a mail the package doesn't send, such as "a new device was trusted" or "your password was changed", listen to the event of that moment and send a notification from the listener. [Events](events.md) lists every event and what it carries.

```php
<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Notifications\PasswordChangedNotification;
use Laravel\Fortify\Events\PasswordUpdatedViaController;

final class SendPasswordChangedNotification
{
    public function handle(PasswordUpdatedViaController $event): void
    {
        $event->user->notify(new PasswordChangedNotification);
    }
}
```

```php
<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PasswordChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.password_changed.subject'))
            ->line(__('mail.password_changed.introduction'))
            ->line(__('mail.password_changed.unexpected'));
    }
}
```

Laravel discovers the listener in `app/Listeners` from the type of its `handle()` argument. Queue the notification rather than the listener when the listener does nothing else, so a slow mail server never slows down the request.
