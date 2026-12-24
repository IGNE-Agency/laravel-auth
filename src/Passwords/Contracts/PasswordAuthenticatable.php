<?php

declare(strict_types=1);

namespace Igne\Auth\Passwords\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

interface PasswordAuthenticatable extends Authenticatable
{
    public function canAuthenticateWithPassword(): bool;
}
