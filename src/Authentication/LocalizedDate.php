<?php

declare(strict_types=1);

namespace Igne\Auth\Authentication;

use Carbon\CarbonInterface;
use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;

/**
 * Writes a date and time for users in the language the app runs in, which for
 * a mail is the user's own.
 */
final class LocalizedDate
{
    public static function format(CarbonInterface $date): string
    {
        return $date->copy()
            ->locale(Container::getInstance()->make(Application::class)->getLocale())
            ->isoFormat('llll');
    }
}
