# Magic links

Users that implement `MagicLinkAuthenticatable` can log in with an emailed magic link instead of a password. `POST auth/magic-link` sends a mail with two ways in: a 6-digit code to type, and a link to the frontend with a 64-character token. Using either one uses up the other.

- The login route takes the code in the `password` field, next to `email`. A user logs in with their password when they can use one, and else (or when it doesn't match) with a code when `canAuthenticateWithMagicLink()` allows it. Override that method to limit magic links, e.g. to users without a password, so password users can't skip their password with a code.
- The link opens a frontend page (`contexts.default.mail_links.magic_link.url`, by default `APP_URL/login/{token}`). The page posts `{ "token": "<token>" }` to the login route, without `email` and `password`. Following the link doesn't log in by itself.

Users with two-factor authentication pass the challenge after either one, as after a password.

The request route always answers 202 with the same body, also for unknown addresses and when it is rate-limited, so it never reveals whether an account exists.

## Device binding

A magic link only logs in on the device that asked for it, so a forwarded mail is of no use to whoever gets it. It is on by default; turn it off per context with `contexts.{name}.features.magic_link.device_binding.enabled`.

- Every answer of `POST auth/magic-link` gives the device a random secret, also for unknown addresses and throttled requests, so the answer still reveals nothing. In session mode it is the `device_binding.cookie` cookie (`magic_link_device`, lasting as long as the link). In token mode it is `device` in the answer, which the client sends back as the `device_binding.header` header (`X-Magic-Link-Device`) when it logs in with the code or the link.
- The email token stores the secret's HMAC (`device_hash`), keyed with the app key like the code and the link token.
- **The link** opened on another device answers 403 `magic_link_other_device` ("Open this link on the device where you asked for it, or type the code from the mail there.") and stays unused, so it still works on the right device. Whoever holds a link knows it is valid, so the answer gives nothing away.
- **The code** typed on another device fails like a wrong code (422), without checking it and without counting an attempt or towards the lockout. That way the answer can't tell anyone whether a guessed code was right.
- The mail says the link and the code only work on the device that asked for them, and not to forward it.

Someone who reads their mail on a phone but asked on a laptop types the code on the laptop. A device that asks again gets a new secret, and with `only_one_active_per_user` its earlier link stops working anyway. Confirmation codes for logged-in users (`POST user/confirm-password/code`) are not bound: they only work in the session that is already logged in.

Device binding stops a forwarded or intercepted mail from logging someone in. It can't stop a user who wants to share their account: they can ask for a link on the other person's device. That is a matter of policy, with the [audit log](audit-log.md) and [account suspension](account-suspension.md) to act on it.

## Emailed tokens

Codes and link tokens are rows of the `email_tokens` table (`Igne\Auth\EmailTokens\Models\EmailToken`, swap it in `email_tokens.model`). A row has a `purpose` (`magic_link` or `confirmation` here) and holds an HMAC of its code and of its link token, keyed with the app key; tokens made under a key in `app.previous_keys` keep working. A token expires (`expiration.magic_link.minutes`) and works once.

Using a token is safe under concurrent requests: every typed code first reserves one of the token's attempts (`code.max_attempts`) with a conditional update, and the token is used up with another, so two requests can never both use a token or pass its attempts.

## Lockout

Wrong emailed codes count per account, across codes (two-factor codes and passwords lock apart; see [Two-factor authentication](two-factor-authentication.md#lockout) and [Password lockout](password-lockout.md)): `lockout.max_failures` (10) wrong codes in a row lock typed codes for the account for `lockout.minutes` (15), and each further lock lasts twice as long. A correct code starts over, and so does time: wrong codes count for `lockout.reset_after_minutes` (1440, a day) after the first one, and the doubling is forgotten that long after a lock ends. A new code does not start over. The user gets `Igne\Auth\Lockout\Notifications\LockoutNotification` (swap it in `lockout.notification`, or set it to `null` to send none), and the audit log records `method.locked_out`. A locked login answers as any wrong code, so it doesn't reveal the account.

The link token doesn't count, and keeps working while codes are locked: it is too long to guess, and it lets the real user in while someone else guesses codes.

The counters live in the cache (`lockout.cache_store`, null for the default store). Use a store that survives a deploy and that every server shares, such as Redis or the database; the `array` store forgets every lock at the end of the request.

## Confirming the identity

Logged-in users confirm their identity (Fortify's confirm-password route, checked by the package's `authentication.confirmed` middleware) with the strongest factor they have: their password, else a code from their authenticator app, or else an emailed code from `POST user/confirm-password/code`. That mail holds a code only, no link. `GET user` tells which one in `confirmation_method`. Confirmation codes count towards the same lockout.

## The mail

The mail is `Igne\Auth\MagicLinks\Notifications\MagicLinkNotification`, a queued `MailMessage`. Swap it in `contexts.default.features.magic_link.notification` for a notification with the same constructor (`string $code, CarbonInterface $expiresAt, ?string $url, EmailTokenPurpose $purpose`). The URL may use the `{token}` and `{email}` placeholders; it can't hold the code (`{code}` fails at boot), because a link ends up in browser history and server logs, and a code in it would skip the lockout.
