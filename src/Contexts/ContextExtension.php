<?php

declare(strict_types=1);

namespace Igne\Auth\Contexts;

use Closure;
use Illuminate\Routing\Route;

/**
 * A context whose routes an integration registers, such as Nova.
 */
final readonly class ContextExtension
{
    /**
     * @param  Closure(): Context  $factory
     * @param  Closure(Route): bool  $matcher  whether a route belongs to the context
     */
    public function __construct(
        public Closure $factory,
        public Closure $matcher,
    ) {}
}
