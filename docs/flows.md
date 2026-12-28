# Flows

- [Introduction](#introduction)
- [Getting in](#getting-in)
- [While using the app](#while-using-the-app)
- [Behind every login](#behind-every-login)
- [Logging out everywhere](#logging-out-everywhere)

## Introduction

This page shows how the features connect, from signing up to losing access. The feature docs hold the requests and options; this page is the map between them.

In the diagrams, a box with a plain border is always there. A box with a dashed, coloured border belongs to the feature in italics under its name. Leave it out, with the arrows into it, when the [context](contexts.md) doesn't turn the feature on. With no feature on, what is left is Login, `GET user`, the app and Confirm identity.

## Getting in

```mermaid
flowchart TD
    signUp["Sign up<br/><i>registration</i>"]
    verify["Verify the email address<br/><i>email verification</i>"]
    login[Login]
    requestCode["Request a magic link<br/><i>magic links</i>"]
    enterCode["Enter the emailed code<br/><i>magic links</i>"]
    openLink["Open the magic link<br/><i>magic links</i>"]
    forgot["Forgot password<br/><i>password reset</i>"]
    reset["Reset password<br/><i>password reset</i>"]
    answer{"two_factor?"}
    challenge["Two-factor challenge<br/><i>two-factor</i>"]
    user{GET user}
    setup["Two-factor setup<br/><i>two-factor</i>"]
    app[The app]

    signUp -.->|mail link| verify
    login -->|"403 email_unverified, mails a new link"| verify
    login -->|Forgot password| forgot
    forgot -.->|mail link| reset
    reset -->|log in again| login
    login -->|Email me a code| requestCode
    requestCode --> enterCode
    requestCode -.->|mail link| openLink

    login & enterCode & openLink & verify -->|logged in| answer
    answer -->|true| challenge
    answer -->|false| user
    challenge --> user
    user -->|"required, not set up"| setup
    user -->|otherwise| app
    setup --> app

    classDef registration stroke:#a855f7,stroke-width:2px,stroke-dasharray:6 4
    classDef verification stroke:#ec4899,stroke-width:2px,stroke-dasharray:6 4
    classDef magicLinks stroke:#3b82f6,stroke-width:2px,stroke-dasharray:6 4
    classDef twoFactor stroke:#f59e0b,stroke-width:2px,stroke-dasharray:6 4
    classDef passwordReset stroke:#22c55e,stroke-width:2px,stroke-dasharray:6 4
    class signUp registration
    class verify verification
    class requestCode,enterCode,openLink magicLinks
    class challenge,setup twoFactor
    class forgot,reset passwordReset
```

- **Signing up** gives no session. The [verification](features/email-verification.md) link logs the user in, so pair [registration](features/registration.md) with email verification.
- **Every way in answers alike:** a login with a password, the emailed code, the magic link and the verification link all answer `two_factor: true` when the device must pass the [challenge](features/two-factor-authentication.md#passing-the-challenge), else `two_factor: false` with the session or token. A magic link also verifies the address.
- **After every login, call `GET user`** and route on it. With [required](features/two-factor-authentication.md#enforcement) two-factor authentication, a user who hasn't set it up goes to the setup before the app.
- **A [suspended](features/account-suspension.md) account** answers 403 `account_suspended` with `ends_at` on every way in, after the credentials, so a wrong password still answers as a wrong password. The challenge checks it again.
- **A [password reset](features/password-reset.md)** never logs the user in. It logs them out everywhere, and they log in again.
- **Requests that send a mail** (sign up, magic link, forgot password, resend verification) answer the same for every address, so none reveals whether an account exists.

## While using the app

```mermaid
flowchart LR
    app[The app]
    login[Login]
    confirm[Confirm identity]
    stepUp["Step-up challenge<br/><i>two-factor</i>"]
    setup["Two-factor setup<br/><i>two-factor</i>"]

    app -->|401| login
    app -->|"423 identity_confirmation_required"| confirm
    app -->|"403 two_factor_required"| stepUp
    app -->|"403 two_factor_setup_required"| setup
    confirm & stepUp & setup -->|retry the request| app

    classDef twoFactor stroke:#f59e0b,stroke-width:2px,stroke-dasharray:6 4
    class stepUp,setup twoFactor
```

Any request of the app can answer these; handle them in one place in the HTTP client.

- **401:** the session or token ended, for example because the user was [logged out everywhere](#logging-out-everywhere). Go to the login.
- **423:** the route needs a recent [identity confirmation](features/identity-confirmation.md). Ask for what `confirmation_method` on `GET user` says, then retry. [Email change](features/email-change.md) and [account deletion](features/account-deletion.md) sit behind it.
- **403 `two_factor_required`:** the device's trust ended. The user [steps up](features/two-factor-authentication.md#stepping-up) with a code on the challenge route, then retries.
- **403 `two_factor_setup_required`:** two-factor authentication became required for this user. Show only the setup and logout.

## Behind every login

A completed login, whichever way in, also does this:

```mermaid
flowchart TD
    credentials{Credentials right?}
    count["Count the failure; lock and mail after too many<br/><i>lockout</i>"]
    suspended{Suspended?}
    refused[403 account_suspended]
    trusted{"Two-factor set up<br/>and device not trusted?"}
    challenge["Two-factor challenge<br/><i>two-factor</i>"]
    done[Login completed]
    known{Known device?}
    mail["New-device mail<br/><i>new device notification</i>"]

    credentials -->|no| count
    credentials -->|yes| suspended
    suspended -->|yes| refused
    suspended -->|no| trusted
    trusted -->|yes| challenge
    trusted -->|no| done
    challenge -->|"right code: trusts the device"| done
    done --> known
    known -->|"no: fires LoggedInOnNewDevice"| mail

    classDef lockoutClass stroke:#ef4444,stroke-width:2px,stroke-dasharray:6 4
    classDef twoFactor stroke:#f59e0b,stroke-width:2px,stroke-dasharray:6 4
    classDef newDevice stroke:#14b8a6,stroke-width:2px,stroke-dasharray:6 4
    class count lockoutClass
    class challenge twoFactor
    class mail newDevice
```

- **[Lockout](features/lockout.md)** counts wrong passwords, emailed codes and two-factor codes per account, from every IP address. A lock mails the user. The password lock only stops devices that never logged in to the account.
- **[Trusted devices](features/two-factor-authentication.md#trusted-devices)** skip the challenge for a while after passing it.
- **[Known devices](features/lockout.md#known-devices)** get a token when a login completes. A login without one fires `LoggedInOnNewDevice`, and the [new device notification](features/new-device-notification.md) mails about it when the context turns it on.
- **The login counts as an [identity confirmation](features/identity-confirmation.md),** so the user isn't asked again right away.
- Laravel's, Fortify's and the package's [events](events.md) fire along the way, and the [audit log](features/audit-log.md) records them.

## Logging out everywhere

Some moments mean someone else may have had the account. They [log the user out everywhere](features/sessions-and-devices.md#logging-out-everywhere): every cookie session, access token and trusted device ends, and the remember token cycles.

| Moment | Ends | Also |
|---|---|---|
| [Password reset](features/password-reset.md) | Everything. | |
| "This wasn't me" link of an [email change](features/email-change.md) | Everything. | Mails a password user a reset link; resets two-factor authentication that changed since the request. |
| [Two-factor reset](features/two-factor-authentication.md#resetting-a-users-two-factor-authentication) by an admin | Everything. | Mails the user; they set it up again at their next login. |
| [Suspension](features/account-suspension.md) | Everything. | Every login answers 403 until it ends or is lifted. |
| Admin logs the user out everywhere | Everything. | |
| [Account deletion](features/account-deletion.md) | Everything. | Runs the app's deletion in the same transaction. |
| [Password change](features/password-update.md) | Every other session, token and trusted device. | The one the change was made with stays logged in. |
| Turning two-factor authentication off | Every trusted device. | |

Each ending fires a revocation [event](events.md#the-packages-events) whose `reason` names the moment.
