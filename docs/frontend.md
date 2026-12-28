# Frontend guide

- [Introduction](#introduction)
- [Reading the API](#reading-the-api)
- [Choosing a mode](#choosing-a-mode)
- [Handling responses in one place](#handling-responses-in-one-place)
- [Features](#features)

## Introduction

This guide is for developers who connect a web app, mobile app or other client to an API that uses this package. The package is headless: every screen is yours to build. [Screens](screens.md) lists which ones, and [Flows](flows.md) shows how they connect.

## Reading the API

The API describes every endpoint in an OpenAPI document: request bodies, responses, errors and which authentication each route needs. The package tests its responses against it, so rely on it rather than on prose. Ask the backend team for the committed `api.json` and generate a typed client from it:

```bash
npx openapi-typescript ./api.json -o ./src/api/schema.d.ts
```

```ts
import createClient from 'openapi-fetch';
import type { paths } from './api/schema';

export const api = createClient<paths>({ baseUrl: 'https://api.example.com/api' });
```

Paths in the document are relative to the API prefix: `/auth/login` is `https://api.example.com/api/auth/login`.

## Choosing a mode

A browser SPA on the same site as the API uses session mode; every other client uses token mode. Pick one before you build anything: login, the two-factor challenge and the device tokens work differently per mode. [Session mode and token mode](authentication-modes.md) lists every difference; [Login](features/login.md) shows the setup of each.

In the feature docs, an example under a **Session mode** or **Token mode** heading only applies to that mode.

## Handling responses in one place

Every protected route, also the app's own, can answer with these. Handle them in your HTTP client's response interceptor, then retry the request:

| Answer | Do |
|---|---|
| 401 | Clear the stored token and go to the login. |
| 419 (session mode) | Call `GET /sanctum/csrf-cookie` and retry once. |
| 403 `two_factor_setup_required` | Go to the [two-factor setup](features/two-factor-authentication.md#setting-it-up). |
| 403 `two_factor_required` | Open the [step-up challenge](features/two-factor-authentication.md#stepping-up). |
| 423 `identity_confirmation_required` | Open the [identity confirmation](features/identity-confirmation.md#confirming-from-the-frontend). |
| 429 | Wait the `Retry-After` seconds. |

Errors of the package have a stable `code`. Act on `code` and on the field names of a 422, never on `message`, which is translated.

Every answer of the package is sent with `Cache-Control: no-store, private`. Don't cache it yourself either, for example in a service worker: it can hold tokens and codes.

## Features

Each feature doc has the flow and a request example:

- [Login and logout](features/login.md), with the current user
- [Magic links](features/magic-links.md)
- [Two-factor authentication](features/two-factor-authentication.md)
- [Identity confirmation](features/identity-confirmation.md)
- [Password reset](features/password-reset.md) and [password update](features/password-update.md)
- [Sessions and devices](features/sessions-and-devices.md)
- [Registration](features/registration.md) and [email verification](features/email-verification.md)
- [Email change](features/email-change.md)
- [Account deletion](features/account-deletion.md)
- [Lockout](features/lockout.md#known-devices), for the known-device token

Rare cases are collected in [Edge cases](edge-cases.md).
