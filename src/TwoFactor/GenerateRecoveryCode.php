<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\TwoFactor\Generators\ReadableRecoveryCodeGenerator;
use Igne\Auth\TwoFactor\Generators\RecoveryCodeGenerator;
use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * Generates one recovery code for Fortify, with the current context's
 * "two_factor.recovery_codes" generator and length.
 */
final class GenerateRecoveryCode
{
    public function __construct(
        private readonly Contexts $contexts,
        private readonly Container $container,
    ) {}

    /**
     * @throws LogicException when the generator doesn't implement RecoveryCodeGenerator
     */
    public function __invoke(): string
    {
        $context = $this->contexts->current();
        $generatorClass = $context->stringOption(Feature::TwoFactor, 'recovery_codes.generator', ReadableRecoveryCodeGenerator::class);
        $generator = $this->container->make($generatorClass);

        if (! $generator instanceof RecoveryCodeGenerator) {
            throw new LogicException("The recovery code generator [{$generatorClass}] must implement [".RecoveryCodeGenerator::class.'].');
        }

        return $generator->generate($context->integerOption(Feature::TwoFactor, 'recovery_codes.length', 8));
    }
}
