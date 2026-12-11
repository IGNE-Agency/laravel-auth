# Email change

A feature of a context, off by default:

```php
// config/authentication.php
'contexts' => [
    'default' => [
        'features' => [
            // ...
            'email_change' => true,
        ],
    ],
],
```

The user model needs the package's emailed tokens (`HasEmailTokens`, with the `InteractsWithEmailTokens` trait). The address lives in Fortify's `email` field.

## Requesting a change

`PATCH user/email` with `{ "email": "…" }` needs a recent [identity confirmation](frontend.md#confirm-identity) (423 without one). It answers 202, and the address doesn't change yet:

- The new address gets a link that confirms the change (`ConfirmEmailChangeNotification`), valid for `expiration.email_change.minutes` (a day). A newer request replaces it.
- The old address gets a mail that the change was asked for (`EmailChangeRequestedNotification`), with a "this wasn't me" link valid for `expiration.email_change.revert_days` (7 days). Revert links never replace each other.
- An address that another account uses gets no link, but the answer and the mail to the old address are the same, so the request never reveals that the address has an account.

The current address answers 422 `email`. The route is throttled per user (`rate_limiting.email_change.requests_per_user`).

An admin can start a change for a user with the action; the mail to the old address then says an administrator asked for it:

```php
app(\Igne\Auth\EmailChange\Actions\RequestEmailChange::class)->execute($user, 'new@example.com', $admin);
```

## Confirming

The confirmation link opens a frontend page (`mail_links.email_change.url`, by default `APP_URL/email-change/confirm/{token}`), which posts `POST auth/email-change/confirm` with `{ "token": "…" }`. The address changes and counts as verified (`email_verified_at` for `VerifiesEmail` users). It logs no one in. A used, expired or replaced link answers 422 on `token`, and so does an address another account took since the request.

## "This wasn't me"

The revert link opens `mail_links.email_change.revert_url` (by default `APP_URL/email-change/revert/{token}`), which posts `POST auth/email-change/revert` with `{ "token": "…" }`. Someone else may have had the account, so it:

1. stops the change when the new address didn't confirm yet, or puts the old address back when it did;
2. stops the revert links of later requests, which went to an address that may not be the user's;
3. logs the user out everywhere: every cookie session (with the `database` driver), access token and trusted device;
4. resets two-factor authentication when it was set up, confirmed, turned off or got new recovery codes after the request;
5. mails a password reset link to the old address, for users that log in with a password in a context with `password_reset`.

It logs no one in. A used or expired link answers 422 on `token`, and so does an old address that another account took since.

Both token routes are throttled per IP address (`rate_limiting.email_change.links_per_ip`).

## Mails and events

The two mails are swappable per context with `email_change.confirm_notification` (constructed as `(string $url, CarbonInterface $expiresAt)`) and `email_change.requested_notification` (`(string $newEmail, ?Authenticatable $requestedBy, string $revertUrl, CarbonInterface $revertExpiresAt)`).

The flow fires `EmailChangeRequested`, `EmailChanged`, `EmailChangeCancelled` and `EmailChangeReverted` (see [Events](events.md)); the audit log records them without the addresses.
