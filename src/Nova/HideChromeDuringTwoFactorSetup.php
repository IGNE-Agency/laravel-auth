<?php

declare(strict_types=1);

namespace Igne\Auth\Nova;

use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Igne\Auth\TwoFactor\Exceptions\TwoFactorSetupRequiredException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Laravel\Fortify\Features;
use Laravel\Nova\Menu\Menu;
use Laravel\Nova\Nova;
use Laravel\Nova\Util;

/**
 * While a Nova user still has to set up two-factor authentication, Nova shows
 * only User Security: the main menu, global search, notification center and
 * the password panel are hidden, and a password change is refused like any
 * other request that needs the setup first: Nova sends it to User Security.
 *
 * Nova keeps these settings in static properties, which outlive the request
 * on Octane and other long-lived workers. So the values are saved before
 * they change and put back once the request is handled.
 */
final class HideChromeDuringTwoFactorSetup
{
    /**
     * Nova's values before this request changed them, or null when it didn't.
     *
     * @var array{mainMenuCallback: (callable(Request, Menu): (iterable<mixed>|Menu))|null, withGlobalSearch: bool, withNotificationCenter: bool, fortifyFeatures: mixed}|null
     */
    private ?array $saved = null;

    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Repository $config,
    ) {}

    /**
     * @throws TwoFactorSetupRequiredException when the user changes their password before setting up two-factor authentication
     */
    public function apply(Request $request): void
    {
        $user = $this->auth->guard(Util::userGuard())->user();

        if (! $user instanceof TwoFactorAuthenticatable || ! $user->mustSetUpTwoFactorAuthentication()) {
            return;
        }

        if ($request->isMethod('PUT') && $request->is(trim(Nova::path(), '/').'/user-security/password')) {
            throw new TwoFactorSetupRequiredException;
        }

        $this->saved ??= [
            'mainMenuCallback' => Nova::$mainMenuCallback,
            'withGlobalSearch' => Nova::$withGlobalSearch,
            'withNotificationCenter' => Nova::$withNotificationCenter,
            'fortifyFeatures' => $this->config->get('fortify.features'),
        ];

        Nova::mainMenu(static fn (): array => []);
        Nova::withoutGlobalSearch();
        Nova::withoutNotificationCenter();

        // Nova's User Security page shows the password panel when Fortify's
        // features, which it reads as it renders, include password updates.
        $features = $this->config->get('fortify.features', []);
        $this->config->set('fortify.features', array_values(array_filter(
            is_array($features) ? $features : [],
            static fn (mixed $feature): bool => $feature !== Features::updatePasswords(),
        )));
    }

    /**
     * Put Nova's values back, so the next request starts from the app's own.
     */
    public function restore(): void
    {
        if ($this->saved === null) {
            return;
        }

        Nova::$mainMenuCallback = $this->saved['mainMenuCallback'];
        Nova::$withGlobalSearch = $this->saved['withGlobalSearch'];
        Nova::$withNotificationCenter = $this->saved['withNotificationCenter'];
        $this->config->set('fortify.features', $this->saved['fortifyFeatures']);

        $this->saved = null;
    }
}
