<?php

declare(strict_types=1);

namespace Igne\Auth\IdentityConfirmation;

use Igne\Auth\Contexts\Contexts;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Date;

/**
 * When the user last confirmed their identity, kept in their session per
 * context, so a confirmation in one context never counts in another.
 */
final class IdentityConfirmation
{
    public const string SESSION_KEY = 'authentication.identity_confirmed_at';

    public function __construct(
        private readonly Repository $config,
        private readonly Contexts $contexts,
    ) {}

    public function record(Session $session): void
    {
        $session->put($this->key(), Date::now()->getTimestamp());
    }

    public function isRecent(Session $session, ?int $seconds = null): bool
    {
        $confirmedAt = $session->get($this->key());

        if (! is_numeric($confirmedAt)) {
            return false;
        }

        $seconds ??= $this->config->integer('auth.password_timeout', 10800);

        return Date::now()->getTimestamp() - (int) $confirmedAt < $seconds;
    }

    private function key(): string
    {
        return self::SESSION_KEY.'.'.$this->contexts->current()->name;
    }
}
