# Development

Nova is paid, so the package only suggests it, and the Nova code is left out of the main checks. Its code, config and translations live in `nova/`, its tests in `tests/Nova/`.

CI runs the Nova checks when the repository has the `COMPOSER_AUTH` secret. To run them locally with Nova credentials in your Composer auth, then revert `composer.json`:

```bash
composer config repositories.nova composer https://nova.laravel.com
composer require --dev laravel/nova:^5.11
vendor/bin/phpstan analyse -c phpstan-nova.neon.dist --memory-limit=1G
vendor/bin/pest tests/Nova
```

Without Nova installed, the Nova tests are skipped.
