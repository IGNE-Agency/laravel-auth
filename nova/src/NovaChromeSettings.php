<?php

declare(strict_types=1);

namespace Igne\Auth\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Menu\Menu;

/**
 * Nova's menu, search, notification center and Fortify features, as they
 * were before the two-factor setup hid them.
 */
final readonly class NovaChromeSettings
{
    /**
     * @param  (callable(Request, Menu): (iterable<mixed>|Menu))|null  $mainMenuCallback
     */
    public function __construct(
        public mixed $mainMenuCallback,
        public bool $withGlobalSearch,
        public bool $withNotificationCenter,
        public mixed $fortifyFeatures,
    ) {}
}
