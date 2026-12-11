# Contexts

A context is a part of the app users log in to, such as the SPA or Nova. Each context has its own routes, guards, password broker, features and mail links. Most apps have one, `default`, plus Nova's when Nova is installed.

## Configure a context

`config/authentication.php` lists the contexts under `contexts`, keyed by name. The `default` context is required:

```php
'contexts' => [
    'default' => [
        'prefix' => 'api',
        'middleware' => ['api'],
        'session_guard' => 'web',
        'api_guard' => 'sanctum',
        'password_broker' => null,
        'session_cookie' => null,
        'features' => [
            'magic_link' => [/* options */],
            'two_factor' => [/* options */],
            'password_reset' => [/* options */],
            'password_update' => true,
            'sessions' => true,
        ],
        'mail_links' => [/* by feature */],
    ],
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

- **Routes.** The package registers its routes once per context, under the context's `prefix` and `middleware`. The default context's routes are named `authentication.*`; the others' `authentication.{context}.*`, such as `authentication.admin.login`.
- **Features.** A context offers a feature when `features` lists it with its options, or `true`. `false`, or leaving it out, turns it off, and its routes aren't registered (nor documented in the OpenAPI document). Other contexts start from the default context's feature options and override what they list. See [Configuration](configuration.md) for every option.
- **Two-factor authentication** can't be switched off for users who set it up: they pass the challenge in every context. The `two_factor` feature switches the setup and management routes and the `required` rule.
- **Mail links** are per context and aren't inherited, so a context's mails never link to another context's pages.
- **Rate limits** count per context.

The package checks the contexts once the app booted: a `default` context exists, prefixes are unique, and every guard and password broker a context names exists.

## On a request

When the router matches a route of a context, the package points Fortify, Sanctum and the session at it: Fortify's `guard`, `passwords`, `features`, two-factor options and login limiter, Sanctum's `guard`, the session cookie and the default guard. It does so on Laravel's `RouteMatched` event rather than in a middleware, since the router builds Fortify's controllers, which capture the guard, before route middleware runs. After the request, and on any route outside a context, the app's own config is back.

Code that reads a feature option asks the current context: `app(Igne\Auth\Contexts\Contexts::class)->current()`. Outside a context's routes, such as on the app's own routes, in a queued job or a command, that is the default context.

## Nova

Nova is a context the package adds when Nova is installed. See [Nova](nova.md).

## Commands

`php artisan authentication:two-factor:reset {user} --context=admin` looks the user up through the context's session guard. Without `--context`, it uses the default context.
