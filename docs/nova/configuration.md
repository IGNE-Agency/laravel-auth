# Configuration

Nova is a [context](../contexts.md) of its own, named `nova`, on Nova's guard and password broker. It offers the features Nova's own Fortify setup (`Nova::fortify()`) turns on, and the package never changes Fortify's config on Nova's routes: Nova sets it up itself.

The Nova context starts from the default context's feature options. `config/authentication-nova.php` changes them:

- `features` overrides options for Nova users only, and turns on features Fortify doesn't have, such as `magic_link`, `sessions` or `new_device_notification`;
- `mail_links` sets where the Nova context's mails link to.

```php
// config/authentication-nova.php
return [
    'features' => [
        'two_factor' => ['required' => true],
        'magic_link' => true,
    ],
    'mail_links' => [],
];
```

A Nova user without a password only logs in with a magic link when `features.magic_link` is set here.
