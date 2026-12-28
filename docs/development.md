# Development

The package runs on its own, on Orchestra Testbench with Fortify, Sanctum and Scramble:

```bash
composer install
composer lint      # Pint
composer analyse   # Larastan
composer test      # Pest
```

`tests/TestCase.php` sets up the app the suite needs, with the fixture models in `tests/Fixtures`. Without Scramble or `opis/json-schema` installed, the OpenAPI snapshot test is skipped and `assertMatchesOpenApi` asserts nothing; CI also runs the suite that way. [OpenAPI](openapi.md#in-this-package) explains the snapshot and the assertion.

Each feature folder in `src` wires itself up in its own service provider, such as `TwoFactor/TwoFactorServiceProvider`. `AuthenticationServiceProvider` only registers them, in the order they must boot; its `PROVIDERS` list explains the order. A new feature adds its provider to that list.

The Nova checks are described in [Nova development](nova/development.md).
