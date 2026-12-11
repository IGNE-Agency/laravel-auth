<?php

declare(strict_types=1);

namespace Igne\Auth\Contexts\Listeners;

use Igne\Auth\Contexts\ContextSwitch;

/**
 * Puts the config back once a request is handled, so the next request on a
 * long-lived worker starts from the app's own config.
 */
final readonly class ResetContext
{
    public function __construct(private ContextSwitch $switch) {}

    public function handle(): void
    {
        $this->switch->reset();
    }
}
