# Password lockout

Two things stop someone from guessing an account's password, on top of the login's limit per email and IP address (`rate_limiting.login.per_email_and_ip`, 5 a minute):

- **The password lockout.** Wrong passwords count per account, from every IP address: `lockout.max_failures` (10) in a row lock the password for the account for `lockout.minutes` (15), and each further lock lasts twice as long. A login with the password starts the count over, and so does time: wrong passwords count for `lockout.reset_after_minutes` (1440, a day) after the first one, and the doubling is forgotten that long after a lock ends.
- **The per-email limit.** `rate_limiting.login.per_email` (100 an hour) caps the logins for one email address from every IP address together, also for addresses without an account. Past it, the login answers 429 with `Retry-After` and Laravel's `Lockout` event fires. It is the ceiling OWASP ASVS sets: at most 100 failed attempts an hour per account.

## Known devices

Both only stop **new devices**, so someone who guesses at an account can't lock its owner out of the devices they already use. A device becomes known when the account completes a login on it, with any method (with two-factor authentication: once the challenge is passed):

- in session mode it gets the `lockout.known_device.cookie` cookie (`known_device`);
- in token mode the login answers `known_device`, a device token the client stores and sends as the `lockout.known_device.header` header (`X-Known-Device`) with every next login. With two-factor authentication it comes with the answer of the challenge, not with the login answer that asks for it.

A known device neither counts towards the lockout nor gets stopped by it, and it skips the per-email limit. A login on it doesn't start the count over, so it doesn't open the lock for new devices either. The per-email-and-IP limit still applies.

The device token is `{expires}.{signature}`: the app key signs the user and their current password hash. It lasts `expiration.known_device.days` (180) and stops working as soon as the password changes, so a device that logged in with a leaked password loses its place after a reset. The token holds nothing about the user. Rotating the app key keeps devices known while the old key is in `app.previous_keys`.

One browser holds one known-device cookie, of the account that last logged in there.

The same tokens tell whether a login is on a new device, for the opt-in [new-device notification](new-device-notification.md).

## While the password is locked

On a new device the password isn't checked, and the login answers 422 like a wrong password, also for the right one. That doesn't reveal the account, and the guesses during the lock tell nothing. The user gets the lockout mail (`lockout.notification`) with the `password` line, and the audit log records `method.locked_out` with `"method": "password"`.

The user can still log in:

- on a device they logged in on before;
- with a magic link (the code or the link), when the context offers them; the code counts towards its own lockout ([Magic links](magic-links.md#lockout));
- anywhere once the lock ends, or after a password reset.

Users without a password (`canAuthenticateWithPassword()` false) never count. Nova's login goes through the same check, so the lockout covers it.

The counters live in `lockout.cache_store`; see [Magic links](magic-links.md#lockout) for what that store needs.
