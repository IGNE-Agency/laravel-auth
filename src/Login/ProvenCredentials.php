<?php

declare(strict_types=1);

namespace Igne\Auth\Login;

use Igne\Auth\Authentication\AuthenticationMethod;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The user a login's credentials belong to, and the factor they proved.
 */
final readonly class ProvenCredentials
{
    public function __construct(
        public Authenticatable $user,
        public AuthenticationMethod $method,
    ) {}
}
