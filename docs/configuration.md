# Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag=authentication-config
```

The defaults live in `config/authentication.php`. Each section's comment says in short what it sets and points to the doc that explains it. The sections:

- `contexts`: the parts of the app users log in to, the [features](../README.md#features) each offers and where its [mails link to](mails.md#linking-to-the-frontend). See [Contexts](contexts.md).
- `rate_limiting`: at most `max` requests per `per_seconds` seconds, keyed by feature and then by what a limit counts per. Where the answer would reveal whether an account exists, a throttled request gets the same answer as any other.
- `expiration`: how long things last, keyed by feature; each key names its unit. The `prune_after_*` keys set when the [scheduled pruning](#scheduled-pruning) deletes what is expired, used or over.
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
