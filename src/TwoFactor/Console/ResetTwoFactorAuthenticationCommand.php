<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Console;

use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\TwoFactor\Actions\ResetTwoFactorAuthentication;
use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Illuminate\Console\Command;
use LogicException;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Resets the two-factor authentication of a user who lost their
 * authenticator, and logs them out everywhere.
 */
#[AsCommand(name: 'authentication:two-factor:reset')]
final class ResetTwoFactorAuthenticationCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'authentication:two-factor:reset
        {user : The id or the username (email) of the user}
        {--context=default : The authentication context whose users to search}';

    /**
     * @var string
     */
    protected $description = 'Reset the two-factor authentication of a user and log them out everywhere';

    public function handle(UserProviderResolver $users, Contexts $contexts, ResetTwoFactorAuthentication $reset): int
    {
        $identifier = $this->argument('user');
        $contextName = $this->option('context');

        if (! is_string($identifier) || ! is_string($contextName)) {
            throw new LogicException('The [user] argument and the [--context] option must be single values.');
        }

        $context = $contexts->get($contextName);
        $contexts->use($context->name);

        $user = $users->findByUsername($identifier, $context) ?? $users->resolve($context)->retrieveById($identifier);

        if (! $user instanceof TwoFactorAuthenticatable) {
            $this->components->error("No user with two-factor authentication matches [{$identifier}].");

            return self::FAILURE;
        }

        $reset($user);

        $this->components->info("The two-factor authentication of [{$identifier}] was reset.");

        return self::SUCCESS;
    }
}
