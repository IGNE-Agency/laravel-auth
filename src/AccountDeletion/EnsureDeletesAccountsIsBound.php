<?php

declare(strict_types=1);

namespace Igne\Auth\AccountDeletion;

use Igne\Auth\AccountDeletion\Contracts\DeletesAccounts;
use Igne\Auth\Contexts\Context;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * A context that deletes accounts needs the app's DeletesAccounts. Checking
 * it at boot fails early, instead of on the first request.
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

        $context = collect($this->contexts->all())->first(fn (Context $context): bool => $context->hasFeature(Feature::AccountDeletion));

        if ($context !== null) {
            throw new LogicException("The [{$context->name}] authentication context deletes accounts, so the app must bind [".DeletesAccounts::class.'].');
        }
    }
}
