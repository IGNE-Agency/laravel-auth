# Sign-up and email verification

Both are features of a context, and both are off by default. Turn them on together:

```php
// config/authentication.php
'contexts' => [
    'default' => [
        'features' => [
            // ...
            'registration' => true,
            'email_verification' => true,
        ],
    ],
],
```

## Sign-up

`POST auth/register` signs a user up with the app's own `CreatesNewUsers` action, bound with `Fortify::createUsersUsing()`. The package checks the email address; the action validates everything else (such as the password) and creates the user. Its validation errors answer 422.

The route always answers 202 with the same body, so it never reveals whether an address has an account:

- An address that already has an account never reaches the action. That account gets the `AccountExistsNotification` mail instead (the context's `registration.account_exists_notification`; `null` sends none).
- A sign-up that loses a race on the unique email column answers the same 202.
- A rate-limited sign-up (`rate_limiting.registration`) answers the same 202.

A new user gets no session. Laravel's `Registered` event fires, and the user gets a verification link, which logs them in. Laravel's own `SendEmailVerificationNotification` listener sends it in most apps; when no listener did, the package sends it, so the user always gets exactly one.

## Email verification

Users that implement `Igne\Auth\EmailVerification\Contracts\VerifiesEmail` (Laravel's `MustVerifyEmail` plus the package's emailed tokens) verify their email address with a link. The `InteractsWithEmailVerification` trait implements the contract; it is Laravel's `MustVerifyEmail` trait, with `sendEmailVerificationNotification()` sending the package's link instead of Laravel's signed URL. The model needs an `email_verified_at` column.

```php
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use Igne\Auth\EmailVerification\InteractsWithEmailVerification;

final class User extends Authenticatable implements VerifiesEmail
{
    use InteractsWithEmailVerification;
}
```

- The mail (`VerifyEmailNotification`, the context's `email_verification.notification`) links to `mail_links.email_verification.url`, by default `APP_URL/verify-email/{token}`. The link holds a 64-character token, stored as a hash in `email_tokens`; it expires after `expiration.email_verification.minutes` (a day) and works once. Verifying is link-only: the mail has no code. A new mail makes the earlier link stop working.
- The frontend page posts `{ "token": "<token>" }` to `POST auth/verify-email`. It verifies the address, fires Laravel's `Verified` event and logs the user in as `POST auth/login` does: a user with two-factor authentication gets the challenge first.
- Until then, a login with the right password answers 403 `email_unverified` and sends a new link. A wrong password answers as any wrong password. A magic link proves the address, so a magic-link login verifies it instead.
- `POST auth/verify-email/resend` with `{ "email" }` sends a new link to an account that still needs one, and always answers 202 with the same body (`rate_limiting.email_verification`).
- `GET user` tells it in `email_verified` (true for users that don't verify).

In a context without `email_verification`, users log in without a verified address.
