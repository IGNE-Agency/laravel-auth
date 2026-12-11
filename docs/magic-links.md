# Magic links

Users that implement `MagicLinkAuthenticatable` can log in with an emailed one-time code instead of a password. `POST auth/magic-link` sends one; the login route takes it in the `password` field. A user logs in with their password when they can use one, and else (or when it doesn't match) with a code when `canAuthenticateWithMagicLink()` allows it. Override that method to limit codes, e.g. to users without a password, so password users can't skip their password with a code.

The request route always answers 202 with the same body, also for unknown addresses and when it is rate-limited, so it never reveals whether an account exists. Only an HMAC of a code is stored (keyed with the app key; codes made under a key in `app.previous_keys` keep working). A code expires, works once and takes a few wrong attempts; a user's wrong attempts across codes are rate-limited too, and a new code does not reset that.

Logged-in users confirm their identity (Fortify's confirm-password route, checked by the package's `authentication.confirmed` middleware) with the strongest factor they have: their password, else a code from their authenticator app, or else an emailed code from `POST user/confirm-password/code`. `GET user` tells which one in `confirmation_method`.

The mail is `Igne\Auth\MagicLinks\Notifications\MagicLinkNotification`, a queued `MailMessage`. Swap it in `contexts.default.features.magic_link.notification` for a notification with the same constructor (`string $code, CarbonInterface $expiresAt, ?string $url, MagicLinkPurpose $purpose`). With `contexts.default.mail_links.magic_link.url` set, the login mail also links to that frontend page, with the `{email}` and `{code}` placeholders filled in; the page posts the code to the login route.
