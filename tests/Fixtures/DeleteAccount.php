<?php

declare(strict_types=1);

namespace Igne\Auth\Tests\Fixtures;

use Igne\Auth\AccountDeletion\Contracts\DeletesAccounts;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * The test app's account deletion: it deletes the user row.
 */
final class DeleteAccount implements DeletesAccounts
{
    public function delete(Authenticatable $user): void
    {
        if (! $user instanceof Model) {
            throw new LogicException(\sprintf('The test app can only delete Eloquent users, not [%s].', $user::class));
        }

        $user->delete();
    }
}
