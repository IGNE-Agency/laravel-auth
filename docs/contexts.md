# Contexts

- [Introduction](#introduction)
- [Configuring a context](#configuring-a-context)
- [More than one model](#more-than-one-model)
- [The app's own routes](#the-apps-own-routes)
- [Reading the current context](#reading-the-current-context)

## Introduction

A context is a part of the app users log in to, such as the SPA or an admin panel. Each context has its own routes, guards, password broker, features and mail links. Every app has a `default` context. Packages can add contexts of their own, as [igne-agency/laravel-nova-auth](https://github.com/IGNE-Agency/laravel-nova-auth) does for Nova. [Extending](extending.md) lists what such a package may rely on.

## Configuring a context

`config/authentication.php` lists the contexts under `contexts`, keyed by name:

```php
'contexts' => [
    'default' => [/* … */],
    'admin' => [
        'prefix' => 'api/admin',
        'middleware' => ['api'],
        'features' => [
            'two_factor' => ['required' => true],
            'password_update' => true,
        ],
    ],
],
```

- **Routes.** The package registers its routes once per context, under its `prefix` and `middleware`. The default context's route names start with `authentication.`, the others' with `authentication.{context}.`, such as `authentication.admin.login`.
- **Guards and session.** On a context's routes Fortify logs in on `session_guard` and resets passwords with `password_broker` (`null` keeps Fortify's broker). Sanctum checks the session of `session_guard` and authenticates with `api_guard`; [Gates and guards](gates-and-guards.md#guards) explains each. `session_cookie` names the session cookie (`null` keeps the app's).
- **Features.** A context offers a feature when `features` lists it, with its options or `true`. A feature that is `false` or left out is off, and its routes don't exist. Other contexts start from the default context's feature options and override what they list. Each feature is explained in [its own doc](../README.md#features).
- **Mail links** are not inherited, so a context's mails never link to another context's pages.
- **Rate limits and identity confirmations** count per context.

The package checks the contexts once the app booted and throws on a missing `default` context, a duplicate prefix, or a guard or password broker that doesn't exist.

## More than one model

A context's guards pick the model it logs in, so a `patient` context can log in a `Patient` next to the default `User`:

```php
// config/auth.php
'guards' => [
    'patient' => ['driver' => 'session', 'provider' => 'patients'],
    'patient-api' => ['driver' => 'sanctum', 'provider' => 'patients'],
],

// config/authentication.php
'morph_key_type' => 'uuid',
'contexts' => [
    'patient' => [
        'prefix' => 'api/patient',
        'middleware' => ['api'],
        'session_guard' => 'patient',
        'api_guard' => 'patient-api',
        'password_broker' => 'patients',
        'features' => ['two_factor' => true],
    ],
],
```

With more than one model, every model needs UUID or ULID keys, every API guard needs a user provider, and contexts of different models can't share a password reset table. Set `morph_key_type` (`int`, `uuid` or `ulid`) before migrating: the package's migrations use it for their morph columns. Sanctum's own `tokenable` column follows Laravel's `Schema::morphUsingUuids()`.

## The app's own routes

The app's own routes run in the `default` context. Put routes that belong to another context in it with `Route::authenticationContext()`, and guard them with that context's `api_guard`:

```php
Route::authenticationContext('patient')
    ->middleware(['auth:patient-api', 'authentication.confirmed'])
    ->group(function (): void {
        Route::post('payouts', StorePayoutController::class);
    });
```

In it, Sanctum accepts the cookie session of the context's `session_guard`, and [identity confirmation](features/identity-confirmation.md) and [two-factor enforcement](features/two-factor-authentication.md#enforcement) check that context. Without it, a patient's cookie session is not accepted there (401), and a confirmation in the patient context doesn't count.

Write the guard's name: a routes file is loaded once, before any request, so `app(Contexts::class)->current()` there is always the default context.

## Reading the current context

On a context's routes the package points Fortify, Sanctum and the session at that context, and puts the app's own config back after the request. Code that reads a feature option asks the current context:

```php
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;

$context = app(Contexts::class)->current();

if ($context->hasFeature(Feature::MagicLink)) {
    // ...
}
```

Outside a context's routes, such as in a queued job or a command, that is the default context. Console commands of the package take a `--context` option.
