# Screens

The package ships no views: every authentication screen belongs to the frontend. This page lists the screens an app needs, when each is needed, which endpoints it calls and what it must and must not show. The [frontend guide](frontend.md) has the requests and responses of every flow; this page links to it rather than repeating them.

With [Nova](nova.md) installed, Nova's own login, challenge, password reset and User Security screens cover the Nova panel. The app's own frontend still needs the screens below.

## Which screens to build

Only a few screens are always needed. The rest belong to a feature, and an app builds them only when it turns that feature on.

| Feature | Turned on by | Default |
|---|---|---|
| Magic links | `MagicLinkAuthenticatable` (with the `AuthenticatesWithMagicLink` trait) on the user model. See [Magic links](magic-links.md). | Off |
| The link in the magic link mail | `contexts.default.mail_links.magic_link.url` (`AUTH_MAGIC_LINK_URL`), on top of magic links. | Off |
| Two-factor authentication | `TwoFactorAuthenticatable` on the user model, and the context's `two_factor` feature for the setup screens. See [Two-factor authentication](two-factor-authentication.md). | Off until the model implements the contract; the default context offers the feature |
| Required two-factor authentication | `contexts.default.features.two_factor.required`, on top of two-factor authentication. | On once two-factor authentication is on |
| Sign-up | The context's `registration` feature, with the app's `CreatesNewUsers` action. See [Sign-up and email verification](registration-and-email-verification.md). | Off |
| Email verification | The context's `email_verification` feature, and `VerifiesEmail` on the user model. | Off |
| Email change | The context's `email_change` feature. See [Email change](email-change.md). | Off |
| Account deletion | The context's `account_deletion` feature, with the app's `DeletesAccounts`. See [Account deletion](account-deletion.md). | Off |
| Password reset | The context's `password_reset` feature. | On in the default context |
| Password change | The context's `password_update` feature. | On in the default context |

| Screen | Needed | Endpoints |
|---|---|---|
| [Login](#login) | Always | `POST auth/login` |
| [Confirm identity](#confirm-identity) (dialog) | Always | `POST user/confirm-password`, `POST user/confirm-password/code` |
| [Security settings](#security-settings) | Always, with sections per feature | `user/sessions`, plus the endpoints of its feature sections |
| [Request a magic link](#request-a-magic-link) | With magic links | `POST auth/magic-link` |
| [Enter the emailed code](#enter-the-emailed-code) | With magic links | `POST auth/login` |
| [Open the magic link](#open-the-magic-link) | With magic links; where the mail's link lands | `POST auth/login` |
| [Two-factor challenge](#two-factor-challenge) | With two-factor authentication | `POST auth/two-factor-challenge` |
| [Two-factor setup](#two-factor-setup) | With two-factor authentication; right after login only when it is required | `user/two-factor-*`, `user/confirmed-two-factor-authentication` |
| [Step-up challenge](#step-up-challenge) (dialog) | With two-factor authentication | `POST auth/two-factor-challenge` |
| [Sign up](#sign-up) | With sign-up | `POST auth/register` |
| [Verify the email address](#verify-the-email-address) | With email verification; where the verification mail's link lands | `POST auth/verify-email`, `POST auth/verify-email/resend` |
| [Change email address](#change-email-address) | With email change | `PATCH user/email` |
| [Confirm the new email address](#confirm-the-new-email-address) | With email change; where the mail to the new address lands | `POST auth/email-change/confirm` |
| [This wasn't me](#this-wasnt-me) | With email change; where the mail to the old address lands | `POST auth/email-change/revert` |
| [Forgot password](#forgot-password) | With password reset | `POST auth/forgot-password` |
| [Reset password](#reset-password) | With password reset | `POST auth/reset-password` |

Ask the backend which features are on. A frontend that serves several apps can't read them from the API up front; it can only infer some of them from `GET user` (`two_factor_required`, `confirmation_method`) after login.

## How the screens connect

The diagram shows every screen in one flow. A screen with a plain border is always there. A screen with a dashed, coloured border belongs to the feature in italics under its name (blue: magic links, orange: two-factor authentication, green: password reset). Leave those screens out, with the arrows into them, when the feature is off. With no feature on, what is left is Login, `GET user`, the app and Confirm identity.

```mermaid
flowchart TD
    login[Login]
    requestCode["Request a magic link<br/><i>magic links</i>"]
    enterCode["Enter the emailed code<br/><i>magic links</i>"]
    openLink["Open the magic link<br/><i>magic links</i>"]
    forgot["Forgot password<br/><i>password reset</i>"]
    reset["Reset password<br/><i>password reset</i>"]
    challenge["Two-factor challenge<br/><i>two-factor</i>"]
    user{GET user}
    setup["Two-factor setup<br/><i>two-factor</i>"]
    app[The app]
    confirm[Confirm identity]
    stepUp["Step-up challenge<br/><i>two-factor</i>"]

    login -->|Forgot password| forgot
    forgot -.->|mail link| reset
    login -->|Email me a code| requestCode
    requestCode --> enterCode
    requestCode -.->|mail link| openLink
    login -->|"two_factor: true"| challenge
    enterCode -->|"two_factor: true"| challenge
    openLink -->|"two_factor: true"| challenge
    login -->|"two_factor: false"| user
    enterCode -->|"two_factor: false"| user
    openLink -->|"two_factor: false"| user
    challenge --> user
    user -->|"required, not set up"| setup
    user -->|otherwise| app
    setup --> app
    app -.->|423| confirm
    app -.->|"403 two_factor_required"| stepUp
    app -.->|"403 two_factor_setup_required"| setup

    classDef magicLinks stroke:#3b82f6,stroke-width:2px,stroke-dasharray:6 4
    classDef twoFactor stroke:#f59e0b,stroke-width:2px,stroke-dasharray:6 4
    classDef passwordReset stroke:#22c55e,stroke-width:2px,stroke-dasharray:6 4
    class requestCode,enterCode,openLink magicLinks
    class challenge,setup,stepUp twoFactor
    class forgot,reset passwordReset
```

- **Logging in.** The login (with a password, or with a code from the magic links screens) answers `two_factor: true` when the device must pass the two-factor challenge, else `two_factor: false`. After both, call `GET user` and route on it: with required two-factor authentication, a user who hasn't set it up goes to the setup screen before the app.
- **Password reset.** The reset mail opens the reset page; after the reset, the user goes back to the login.
- **While using the app** (dotted arrows). Any request of the app can answer 423, and with two-factor authentication also 403 `two_factor_required` or 403 `two_factor_setup_required`. Handle them in one place in the HTTP client: open the dialog or screen, then retry the request.

## Login

Fields: email, password, "remember me" (session mode only). Links: "Forgot password" with password reset, and "Email me a code" with magic links. Flow: [Log in with a password](frontend.md#log-in-with-a-password).

- Show one generic message for a wrong email or password (the 422 on `errors.email`). Never say which of the two was wrong.
- On 429, disable the button for the `Retry-After` seconds.
- The password field also accepts the code from a magic link mail: the backend decides per user which works. A user without a password can type the code from their mail here.
- Token mode: send the stored device token as `X-Two-Factor-Device`, and a recognisable `device_name`.
- A 403 `account_suspended` means the account is suspended. Show the message, which says until when; there is nothing the user can do on this screen.
- With email verification: a 403 `email_unverified` means the password was right but the address isn't verified. Say a new link is on its way, and offer "Send a new link".

## Request a magic link

Field: email. Flow: [Log in with an emailed code](frontend.md#log-in-with-an-emailed-code).

- The route answers 202 with the same message for every address, also for unknown ones and when it is rate-limited. Show that message, or "If the address is known, we sent a code", and go to the code screen. Never show anything that tells whether the account exists.

## Enter the emailed code

Fields: email (prefilled from the previous screen), code. It posts the code as the `password` of `POST auth/login`, so its answers are the login's, including the two-factor challenge.

- Offer "Send a new code", back to the request screen.
- A wrong code answers 422. After ten in a row, codes stop working for the account for a while, also correct ones; say the code didn't work and point the user to the link in the mail.
- The code only works on the device that asked for it, unless the backend turned device binding off. A code typed elsewhere also answers 422; say the code works on the device where the user asked for it.

## Open the magic link

The page the mail's link lands on (`contexts.default.mail_links.magic_link.url`, by default `/login/{token}`). It posts `{ "token": "<token>" }` to `POST auth/login`, so its answers are the login's, including the two-factor challenge.

- Show a "Log in" button and post when it is pressed, not on page load. Mail scanners open links in mails, and an automatic post would use up the link before the user does.
- A 422 means the link was used, expired or replaced by a newer one. Offer "Send a new link", back to the request screen.
- A 403 `magic_link_other_device` means the link was opened on another device than the one that asked for it (or the browser lost its cookie). Show the message: open the link on the device where you asked for it, or type the code from the mail there. Offer "Send a new link" too, for a user who wants to log in on this device.

## Two-factor challenge

Field: a six-digit code from the authenticator app, with a switch to a recovery code. Checkbox: "Remember this device". Flow: [Pass the two-factor challenge](frontend.md#pass-the-two-factor-challenge).

- Send `code` or `recovery_code`, never both. Tell the user a recovery code works once.
- Token mode: send the `challenge` id from the login as `X-Auth-Challenge`, and store the `device_token` from the answer when it isn't `null`.
- A 422 is a wrong code or an expired challenge. After an expired token-mode challenge (about ten minutes), send the user back to the login.
- Use `inputmode="numeric"` and `autocomplete="one-time-code"` on the code field.

## Sign up

Fields: email, password and whatever else the app's sign-up action asks for. Flow: [Sign up and verify the email address](frontend.md#sign-up-and-verify-the-email-address).

- The route answers 202 with the same message for every address, also one that already has an account. Show "Check your inbox" and never say whether the address was known.
- A 422 lists the fields to fix, such as a password that is too weak.

## Verify the email address

The page the verification mail's link lands on (`contexts.default.mail_links.email_verification.url`, by default `/verify-email/{token}`). It posts `{ "token": "<token>" }` to `POST auth/verify-email`, so its answers are the login's, including the two-factor challenge.

- Show a button and post when it is pressed, not on page load: mail scanners open links in mails.
- A 422 on `errors.token` means the link was used, expired or replaced. Offer "Send a new link", which posts the email address to `POST auth/verify-email/resend`.

## Change email address

Field: the new email address. Flow: [Change the email address](frontend.md#change-the-email-address).

- A 423 opens [Confirm identity](#confirm-identity); retry after it.
- The route answers 202 for every new address. Show "Check the inbox of the new address" and never say whether the address was known.

## Confirm the new email address

The page the mail to the new address lands on (`contexts.default.mail_links.email_change.url`, by default `/email-change/confirm/{token}`). It posts `{ "token": "<token>" }` to `POST auth/email-change/confirm` and shows the message; it doesn't log in.

- Show a button and post when it is pressed, not on page load: mail scanners open links in mails.
- A 422 on `errors.token` means the link was used, expired or replaced, or the address can't be used.

## This wasn't me

The page the mail to the old address lands on (`contexts.default.mail_links.email_change.revert_url`, by default `/email-change/revert/{token}`). It posts `{ "token": "<token>" }` to `POST auth/email-change/revert` and shows the message, then sends the user to the login.

- Show a button and post when it is pressed, not on page load.
- Say what happens: the change stops or is undone, the user is logged out everywhere, and a password user gets a reset link.

## Forgot password

Field: email. Flow: [Forgot and reset password](frontend.md#forgot-and-reset-password).

- The route answers the same for every valid address. Show its message; never say whether a mail was sent.

## Reset password

Opened from the reset mail's link, at the URL the backend sets in `contexts.default.mail_links.password_reset.url` (`AUTH_PASSWORD_RESET_URL`), with `token` and `email` in the query string. Fields: new password, confirmation; the token and email come from the URL.

- 422 `errors.email` means the link is invalid or expired: offer "Request a new link".
- 422 `errors.password` lists the password rules that failed; show them next to the field.
- The reset doesn't log the user in. Send them to the login with a success message.

## Two-factor setup

A screen with steps, reached right after login when two-factor authentication is required, and from the security settings. Flow: [Set up two-factor authentication](frontend.md#set-up-two-factor-authentication).

1. Enable: `POST user/two-factor-authentication`. It needs a recent identity confirmation, so it can open the [confirm identity](#confirm-identity) dialog first.
2. Scan: show the QR code (`svg`), a link with the `otpauth://` URL for an app on the same device, and the secret key to type in.
3. Confirm: a code from the app. Until this succeeds, two-factor authentication isn't on.
4. Recovery codes: show them once, with copy and download, and ask the user to store them before leaving the screen.

While two-factor authentication is required and not set up, every other route of the app answers 403 `two_factor_setup_required`: don't show the app's navigation on this screen, only the setup and logout.

## Confirm identity

A dialog, opened when a request answers 423, or up front when `GET user/confirmed-password-status` returns `confirmed: false`. Flow: [Confirm the user's identity](frontend.md#confirm-the-users-identity).

Pick the variant from `confirmation_method` on `GET user`. The password variant is always needed; build the others for the features that are on:

| `confirmation_method` | The dialog asks for |
|---|---|
| `password` | The password. |
| `totp` | A code from the authenticator app. Only with two-factor authentication. |
| `magic_link` | An emailed code: a "Send code" button (`POST user/confirm-password/code`), then the code. Only with magic links. |
| `null` | Nothing: the user can't confirm. Explain that the action isn't available. |

After a 201, close the dialog and retry the request that answered 423.

## Step-up challenge

A dialog, opened when a request answers 403 `two_factor_required`: the user is logged in, but this device's two-factor trust ended. It is the [two-factor challenge](#two-factor-challenge) without `X-Auth-Challenge`, sent with the session or bearer token. Flow: [Handle required two-factor authentication](frontend.md#handle-required-two-factor-authentication).

After it passes, store the `device_token` (token mode) and retry the request.

## Security settings

One page, or one per section, inside the app. Only the sessions section is always there; the others belong to a feature. Every change here needs a recent identity confirmation, so expect 423 and open the [confirm identity](#confirm-identity) dialog.

- **Password** (with password change). Current password, new password and confirmation. Flow: [Change password](frontend.md#change-password). Show this section only when `confirmation_method` is `password`; a user without a password gets 403 `password_unavailable`.
- **Two-factor authentication** (with two-factor authentication). Whether it is on (`two_factor_enabled`); set up opens the [setup screen](#two-factor-setup). When it is on: show and regenerate the recovery codes, and turn it off. Hide "turn off" when `two_factor_required` is `true`.
- **Devices** (with two-factor authentication). The devices that skip the challenge (`GET user/devices`), each with a remove button. Mark the row with `is_current`.
- **Sessions** (always). The browser sessions and access tokens (`GET user/sessions`), each with a revoke button, and "Log out everywhere else". Hide the revoke button on the row with `is_current`; that one is ended with logout, and revoking it answers 403 `current_session`.

Flow: [Manage devices and sessions](frontend.md#manage-devices-and-sessions).

## Texts

The `message` of every error is translated in the app's language and can be shown as it is. To use your own texts, map the 403 `code` and the 422 field names; never parse `message`. The full list is in [Errors](frontend.md#errors). The texts of the mails that lead to these screens are in [Mails](mails.md).
