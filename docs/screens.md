# Screens

The package ships no views. These are the screens an app builds. How they connect is in [Flows](flows.md), and the requests are in the feature docs; this page only says what each screen must and must not show.

## Always

| Screen | Notes |
|---|---|
| Login | One generic message for a wrong email or password. The password field also takes an emailed code when [magic links](features/magic-links.md) are on. Show the message of 403 `account_suspended` or `email_unverified`. |
| Confirm identity (dialog) | Variant per `confirmation_method`; see [Identity confirmation](features/identity-confirmation.md#confirming-from-the-frontend). |
| Security settings | Sessions always; password, two-factor and devices per feature. Hide the revoke button on the row with `is_current`. See [Sessions and devices](features/sessions-and-devices.md). |

## Per feature

| Screen | Feature |
|---|---|
| Request a magic link, enter the code, open the link | [Magic links](features/magic-links.md) |
| Two-factor challenge, setup, step-up (dialog) | [Two-factor authentication](features/two-factor-authentication.md) |
| Forgot password, reset password | [Password reset](features/password-reset.md) |
| Sign up | [Registration](features/registration.md) |
| Verify the email address | [Email verification](features/email-verification.md) |
| Change email address, confirm it, "this wasn't me" | [Email change](features/email-change.md) |
| Delete account | [Account deletion](features/account-deletion.md) |

## Rules for every screen

- **Never reveal whether an account exists.** Requests for a code, a reset link, a sign-up or an email change answer the same for every address; show their message as it is.
- **Pages a mail link opens post on a button press,** never on page load: mail scanners open links and would use them up.
- **While two-factor setup is required,** show only the setup and logout, not the app's navigation.
- **Code fields** get `inputmode="numeric"` and `autocomplete="one-time-code"`.
- **Texts:** show `message` as it is, or map `code` and field names to your own texts. Never parse `message`.
