<?php

declare(strict_types=1);

namespace Igne\Auth\Contexts\Listeners;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Contexts\ContextSwitch;
use Illuminate\Routing\Events\RouteMatched;

/**
 * Switches to the context of the matched route.
 */
final readonly class SwitchContext
{
    public function __construct(
        private Contexts $contexts,
        private ContextSwitch $switch,
    ) {}

    public function handle(RouteMatched $event): void
    {
        $this->switch->switchTo($this->contexts->forRoute($event->route));
    }
}
