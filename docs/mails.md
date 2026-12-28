# Mails

- [Introduction](#introduction)
- [Linking to the frontend](#linking-to-the-frontend)
- [Changing the text](#changing-the-text)
- [Replacing a mail](#replacing-a-mail)
- [Adding mails of your own](#adding-mails-of-your-own)

## Introduction

Every mail the package sends is a Laravel notification named in `config/authentication.php`, next to the feature it belongs to (such as `features.magic_link.notification` or `lockout.notification`). The app changes its text, replaces it or, where the config allows `null`, turns it off. Each mail is explained in its [feature doc](../README.md#features).

The package never mails an address it doesn't know.

## Linking to the frontend

Mails with a link open a page of the frontend, set per context under `mail_links`, keyed by feature. Each `url` takes `{placeholders}`; `placeholders` lists which ones are filled in, so leave one out to keep that value out of the URL:

```dotenv
AUTH_MAGIC_LINK_URL="https://app.example.com/login/{token}"
AUTH_PASSWORD_RESET_URL="https://app.example.com/reset-password?token={token}&email={email}"
```

## Changing the text

Publish the translations and edit `lang/vendor/authentication/{locale}/mails.php`:

```bash
php artisan vendor:publish --tag=authentication-lang
```

The password reset mail uses Laravel's own strings; translate them in the app's `lang/{locale}.json`. Mails go out in the user's language when the model implements `HasLocalePreference`.

## Replacing a mail

The package constructs the notification itself, so a replacement takes the same constructor. Extending the default keeps it right:

```php
namespace App\Notifications;

use Igne\Auth\MagicLinks\Notifications\MagicLinkNotification;
use Illuminate\Notifications\Messages\MailMessage;

final class MagicLinkMail extends MagicLinkNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.magic_link.subject'))
            ->markdown('mail.magic-link', ['code' => $this->code, 'url' => $this->url]);
    }
}
```

```php
'magic_link' => [
    'notification' => App\Notifications\MagicLinkMail::class,
],
```

Keep mails queued. A mail sent inline makes a known address slower to answer than an unknown one, which reveals which accounts exist. Codes and URLs are secrets: never log them, and let a mail that holds one implement `ShouldBeEncrypted` too, so the queue doesn't store them readable. The package's own mails do both.

## Adding mails of your own

For a mail the package doesn't send, such as "your password was changed", listen to the [event](events.md) of that moment and send a queued notification from the listener:

```php
use Laravel\Fortify\Events\PasswordUpdatedViaController;

final class SendPasswordChangedNotification
{
    public function handle(PasswordUpdatedViaController $event): void
    {
        $event->user->notify(new PasswordChangedNotification);
    }
}
```
