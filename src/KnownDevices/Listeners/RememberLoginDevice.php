<?php

declare(strict_types=1);

namespace Igne\Auth\KnownDevices\Listeners;

use Igne\Auth\Authentication\AuthenticationMethod;
use Igne\Auth\Http\DeviceName;
use Igne\Auth\KnownDevices\Events\LoggedInOnNewDevice;
use Igne\Auth\KnownDevices\KnownDevices;
use Igne\Auth\Login\AuthenticateCredentials;
use Igne\Auth\TwoFactor\Http\Middleware\PrepareTwoFactorStepUp;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

/**
 * Remembers the device of every completed login, so the password lockout
 * spares it and later logins on it aren't new, and fires LoggedInOnNewDevice
 * when the device wasn't known yet.
 *
 * A login restored from a "remember me" cookie and a two-factor step-up of
 * an access token are no new logins. The first login after verifying an
 * email address is on a new device by definition, so it fires nothing.
 */
final class RememberLoginDevice
{
    public function __construct(
        private readonly Container $container,
        private readonly KnownDevices $knownDevices,
        private readonly Dispatcher $events,
    ) {}

    public function handle(Login $event): void
    {
        $guard = $this->container->make(AuthFactory::class)->guard($event->guard);
        $request = $this->container->make(Request::class);

        if ($guard instanceof StatefulGuard && $guard->viaRemember()) {
            return;
        }

        if ($request->attributes->has(PrepareTwoFactorStepUp::USER_ATTRIBUTE)) {
            return;
        }

        $isNewDevice = ! $this->knownDevices->isKnown($request, $event->user);

        $this->knownDevices->remember($request, $event->user);

        if (! $isNewDevice || $this->verifiedEmailAddress($request)) {
            return;
        }

        $this->events->dispatch(new LoggedInOnNewDevice($event->user, DeviceName::of($request), Date::now()));
    }

    private function verifiedEmailAddress(Request $request): bool
    {
        $methods = $request->attributes->get(AuthenticateCredentials::METHODS_ATTRIBUTE, []);

        return is_array($methods) && in_array(AuthenticationMethod::VerificationLink, $methods, true);
    }
}
