# Edge cases

Cases that rarely happen, grouped by feature. The feature docs cover the normal flow.

## Login

- Fortify calls the credential check twice for one login. The outcome is remembered on the request, so a code is used and counted only once.
- A token client's `remember` is ignored.
- One browser holds one known-device cookie: the one of the account that last logged in there.
- Tokens, codes and email addresses take at most 255 characters, passwords at most 1024. Longer input answers 422, and a longer password never confirms an identity.

## Magic links

- A device that asks again gets a new device secret. With `only_one_active_per_user`, its earlier link stops working anyway.
- Device binding stops a forwarded or intercepted mail, not a user who wants to share their account: they can ask for a link on the other person's device.
- Confirmation codes for logged-in users aren't device-bound: they only work in a session that is already logged in.
- Emailed tokens made under a key in `app.previous_keys` keep working after a key rotation.
- Two requests typing a code at the same moment can never both use it, nor pass its attempts.

## Two-factor authentication

- With trust for the session only, a cookie session's trust is a flag in that session, so it never appears in the device list.
- Trust that ends with its session or access token fires no `DeviceTrustRevoked`; listen to the session or token event instead.
- A pending challenge remembers its context; another context's challenge route drops it, so a login never resolves to another model's user with the same id.
- A token-mode challenge works once and expires; after that the client starts again at the login.
- One two-factor code of an account is checked at a time. A second challenge or confirmation that arrives while one is checked gets 429 with `Retry-After: 1`, so the same code can't be used twice at once.

## Lockout

- A login on a known device neither counts nor starts the count over, so it doesn't open the lock for new devices.
- A known-device token stays valid across an app key rotation while the old key is in `app.previous_keys`.

## Sessions and devices

- The new-device mail drops Markdown characters (`` \ ` * _ [ ] < > | ~ ``) and line breaks from the device name, which the client chooses, so a crafted name can't put a link in the mail. The stored name keeps them.
- With a session driver other than `database`, cookie sessions can't be listed or ended. Sanctum's `AuthenticateSession` middleware ends them after a password change.

## Registration

- A sign-up that loses a race on the unique email column answers the same 202.
- When no listener of `Registered` sent the verification mail, the package sends it, so the user always gets one.

## Email change

- A newer request replaces the confirmation link; revert links never replace each other.
- Using a revert link stops the revert links of later requests, which went to an address that may not be the user's.
- An address another account took since the request answers 422 on `token`, for both the confirmation and the revert.

## Audit log

- After a two-factor challenge, `login.succeeded` holds only the second factor; the first one is on the earlier `two_factor.challenged` entry.
- The channel, factors, IP address, user agent and request id are only set for HTTP requests.
- Logins restored from a "remember me" cookie aren't logged.
