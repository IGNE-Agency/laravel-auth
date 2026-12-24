<?php

declare(strict_types=1);

namespace Igne\Auth\Authentication;

use Closure;
use Illuminate\Config\Repository;
use Illuminate\Support\Timebox;

/**
 * A failed check of a secret takes a minimum time, like Laravel's own guard,
 * so the response time doesn't reveal whether the user or the secret exists.
 */
final class TimeboxedCheck
{
    public function __construct(
        private readonly Timebox $timebox,
        private readonly Repository $config,
    ) {}

    /**
     * @template TResult
     *
     * @param  Closure(): (TResult|null)  $check  null when the check fails
     * @return TResult|null
     */
    public function run(Closure $check): mixed
    {
        return $this->timebox->call(static function (Timebox $timebox) use ($check): mixed {
            $result = $check();

            if ($result !== null) {
                $timebox->returnEarly();
            }

            return $result;
        }, $this->config->integer('auth.timebox_duration', 200000));
    }
}
