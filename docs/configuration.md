# Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag=authentication-config
```

`config/authentication.php` documents every key and its default in its comments; read it there. It is grouped by what a key sets:

- `contexts`: the parts of the app users log in to, the [features](../README.md#features) each offers and where its mails link to. See [Contexts](contexts.md).
- `rate_limiting`: how often something may happen, keyed by feature.
- `expiration`: how long things last, keyed by feature.
- The other top-level keys set shared parts: the access token issuer, header sessions, the [lockout](features/lockout.md), emailed tokens, the [audit log](features/audit-log.md), the OpenAPI document and the scheduled pruning.

On the package's routes, the context sets Fortify's guard, password broker, features, two-factor options and login limiter. The rest of `config/fortify.php` stays the app's.

## Translations

```bash
php artisan vendor:publish --tag=authentication-lang
```

The strings live in `lang/vendor/authentication/{locale}/`, in one file per kind:

| File | Holds |
|---|---|
| `messages.php` | The messages of successful responses. |
| `errors.php` | The messages of error responses with a `code`. |
| `validation.php` | Validation messages. |
| `mails.php` | The text of the mails, keyed by mail. |
| `auth.php` | The package's version of Laravel's `auth` strings, used unless the app has its own `lang/{locale}/auth.php`. |

## Scheduled pruning

With `schedule` on, the package schedules `sanctum:prune-expired` and `model:prune` for its prunable models daily. The `prune_after_*` keys under `expiration` set when each is pruned.
