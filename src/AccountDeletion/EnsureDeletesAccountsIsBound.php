<?php

declare(strict_types=1);

namespace Igne\Auth\AccountDeletion;

use Igne\Auth\AccountDeletion\Contracts\DeletesAccounts;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * The boot check of the "account_deletion" feature: a context that deletes
 * accounts needs the app's DeletesAccounts, or the route would fail on the
 * first request instead.
 */
final class EnsureDeletesAccountsIsBound
{
    public function __construct(
        private readonly Contexts $contexts,
        private readonly Container $container,
    ) {}

    /**
     * @throws LogicException
     */
    public function __invoke(): void
    {
        if ($this->container->bound(DeletesAccounts::class)) {
            return;
        }

        foreach ($this->contexts->all() as $context) {
            if ($context->hasFeature(Feature::AccountDeletion)) {
                throw new LogicException("The [{$context->name}] authentication context deletes accounts, so the app must bind [".DeletesAccounts::class.'].');
            }
        }
    }
}
