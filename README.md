# igne-agency/laravel-auth

Headless authentication for Laravel apps, on top of [Laravel Fortify](https://github.com/laravel/fortify) and [Sanctum](https://github.com/laravel/sanctum). One set of JSON routes serves a browser SPA on a cookie session and every other client on an access token. Two-factor authentication is enforced on every route of the app, users manage their own sessions and devices, and every security event is written to an audit log. The package ships no views: screens belong to the frontends.

## Requirements

- PHP 8.4
- Laravel 13
- Laravel Fortify and Laravel Sanctum, in the versions `composer.json` allows

## Install

```bash
composer require igne-agency/laravel-auth
php artisan vendor:publish --tag=authentication-config
php artisan vendor:publish --tag=authentication-migrations
php artisan vendor:publish --tag=sanctum-migrations
php artisan vendor:publish --tag=fortify-config
php artisan migrate
```

Then set `views` to `false` in `config/fortify.php`, and prepare the user model and the client as [Login and logout](docs/features/login.md) shows.

## Features

Most features are turned on per [context](docs/contexts.md). Each doc says what the feature does, how to configure it and how to implement it.

- [Login and logout](docs/features/login.md), in session and token mode
- [Magic links](docs/features/magic-links.md)
- [Two-factor authentication](docs/features/two-factor-authentication.md)
- [Identity confirmation](docs/features/identity-confirmation.md)
- [Password reset](docs/features/password-reset.md)
- [Password update](docs/features/password-update.md)
- [Sessions and devices](docs/features/sessions-and-devices.md)
- [Registration](docs/features/registration.md)
- [Email verification](docs/features/email-verification.md)
- [Email change](docs/features/email-change.md)
- [Account deletion](docs/features/account-deletion.md)
- [Account suspension](docs/features/account-suspension.md)
- [Lockout](docs/features/lockout.md)
- [New device notification](docs/features/new-device-notification.md)
- [Audit log](docs/features/audit-log.md)

## Documentation

- [Configuration](docs/configuration.md): the config file and the translations
- [Session mode and token mode](docs/authentication-modes.md): what a browser SPA and other clients do differently
- [Contexts](docs/contexts.md): more than one part of the app to log in to
- [Gates and guards](docs/gates-and-guards.md): the admin gates to define, and the guards each context uses
- [Flows](docs/flows.md): how the features connect, from signing up to logging out everywhere
- [Events](docs/events.md)
- [Mails](docs/mails.md)
- [Frontend guide](docs/frontend.md) and [Screens](docs/screens.md)
- [Edge cases](docs/edge-cases.md)
- [OpenAPI](docs/openapi.md)
- [Glossary](docs/glossary.md): the shared words for authentication and authorization
- [Concepts](docs/concepts.md): what the package builds of them, naming and authorization layers
- [AI guidelines](docs/ai-guidelines.md)
- [Extending](docs/extending.md): what a package that adds to this one, such as [igne-agency/laravel-nova-auth](https://github.com/IGNE-Agency/laravel-nova-auth) for Nova, may rely on
- [Development](docs/development.md)
