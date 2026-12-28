# Session mode and token mode

- [Introduction](#introduction)
- [How the mode is decided](#how-the-mode-is-decided)
- [What differs per mode](#what-differs-per-mode)
- [What is the same](#what-is-the-same)

## Introduction

The same routes serve two kinds of clients. A client uses one of the two modes, never both:

| | Session mode | Token mode |
|---|---|---|
| For | A browser SPA on the same site as the API | Mobile apps, apps on other domains, other clients |
| Logged in by | An HTTP-only session cookie | `Authorization: Bearer <token>` |
| The client stores | Nothing: the browser keeps the cookies | The access token and every device token the API returns |

Prefer session mode for a browser app. [Login and logout](features/login.md) shows the setup of each.

In the feature docs, an example that only applies to one mode sits under a **Session mode** or **Token mode** heading. An example without one works in both modes.

## How the mode is decided

The API decides the mode per request, from the middleware stack, never from a header the client sends. A request that runs through Sanctum's stateful stack, so from a host in `SANCTUM_STATEFUL_DOMAINS`, is in session mode. Every other request is in token mode.

If a session-mode SPA gets a `token` back from the login, the API didn't recognise it as stateful: register its host.

## What differs per mode

Wherever the API gives a device something to keep, session mode sets a cookie and token mode returns a value that the client stores and sends back as a header:

| | Session mode | Token mode |
|---|---|---|
| [Login](features/login.md) | Starts a cookie session. First call `GET /sanctum/csrf-cookie`; send `X-XSRF-TOKEN` with every request. | Answers with `token`; send it as a bearer token. |
| [Logout](features/login.md) | Ends the cookie session. | Revokes the current access token. |
| [Two-factor challenge](features/two-factor-authentication.md#passing-the-challenge) after login | The session cookie carries the waiting login. | The login answers with `challenge`; send it in the `header_sessions.challenge_header` header. |
| [Trusted device](features/two-factor-authentication.md#trusted-devices) | A cookie, when the trust outlasts the session. | `device_token` in the challenge answer; send it in the `features.two_factor.device_trust.header` header with every login. |
| [Known device](features/lockout.md#known-devices) | A cookie. | `known_device` in the answer that completes the login (the login, or the two-factor challenge); send it in the `lockout.known_device.header` header with every login. |
| [Magic link device binding](features/magic-links.md#device-binding) | A cookie. | `device` in the request's answer; send it in the `features.magic_link.device_binding.header` header when logging in. |
| [Identity confirmation](features/identity-confirmation.md) | Kept in the cookie session. | Kept per access token: another token of the same user isn't confirmed. |
| Expired CSRF token | 419: call `GET /sanctum/csrf-cookie` and retry. | Doesn't apply. |

The [OpenAPI document](openapi.md) marks every field, header and response that belongs to one mode, and can be exported once per mode.

## What is the same

Every other request is the same in both modes: send it with the session cookie or the bearer token. That includes password reset and update, registration, email verification, email change, account deletion, and the sessions and devices routes. The [email verification](features/email-verification.md) link logs the user in, so its answer differs per mode like a login's.
