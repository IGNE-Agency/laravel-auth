# Devices and sessions

Users manage where they are logged in themselves. `GET user/devices` lists the devices they passed the two-factor challenge on; `GET user/sessions` lists their cookie sessions (only with the `database` session driver) and access tokens, with ids such as `session:{sha256 of the session id}` and `token:{id}`, never a raw session id. Both mark the one the request comes from with `is_current`. Revoking a device, a session or all other sessions needs a recent identity confirmation (`authentication.confirmed`, 423 `identity_confirmation_required`). The current session or access token can't be revoked there (403 `current_session`): logging out ends it. Revoking a cookie session also cycles the user's remember token, so a "remember me" cookie can't log the browser back in.

Password events end sessions without the user asking:

- a **password reset** (`POST auth/reset-password`) ends every cookie session (with the `database` session driver), every access token and every trusted device, and cycles the remember token, in one transaction;
- a **password change** (`PUT user/password`) ends every other cookie session and access token, and every other trusted device. The session or access token the change was made with stays logged in.

With another session driver, cookie sessions can't be listed or deleted, so only the access tokens, the trusted devices and the remember token end. Use the `database` driver, or Sanctum's `AuthenticateSession` middleware, to end the cookie sessions too.

With `two_factor.device_trust.expires_in_days` set to `'session'`, a cookie session's trust is a flag in that session, so it never appears in `GET user/devices`; ending the session ends the trust. A token client's trust for `'session'` is a device bound to its access token, listed until the token goes.
