<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification\Actions;

use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Marks a user's email address verified and fires Laravel's Verified event,
 * unless it already was.
 */
final class MarkEmailVerified
{
    public function __construct(private readonly Dispatcher $events) {}

    public function execute(MustVerifyEmail $user): void
    {
        if ($user->hasVerifiedEmail() || ! $user->markEmailAsVerified()) {
            return;
        }

        $this->events->dispatch(new Verified($user));
    }
}
